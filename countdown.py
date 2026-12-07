#!/usr/bin/env python3
"""fpp-show-countdown daemon.

Draws "Next show starts at ..." / "Next song in ..." on an FPP Pixel Overlay
model while nothing is playing, and gets out of the way the moment sequence
data is (or is about to be) on the wire.

Talks to FPP only through its HTTP API (status, schedule, running effects,
pixel overlay text/state).  Works on FPP 9.x and 10.x.  Python 3 stdlib only.
"""
import errno
import fcntl
import json
import logging
import logging.handlers
import math
import os
import re
import signal
import sys
import time
import urllib.error
import urllib.parse
import urllib.request

REPO = 'fpp-show-countdown'
MEDIADIR = os.environ.get('MEDIADIR', '/home/fpp/media')
LOGDIR = os.environ.get('LOGDIR', os.path.join(MEDIADIR, 'logs'))
CFG_FILE = os.path.join(MEDIADIR, 'config', 'plugin.' + REPO)
DATA_DIR = os.path.join(MEDIADIR, 'plugindata', REPO)
STATUS_FILE = os.path.join(DATA_DIR, 'status.json')
TEST_FILE = os.path.join(DATA_DIR, 'test.json')
PID_FILE = os.path.join(DATA_DIR, 'daemon.pid')
LOCAL_API = 'http://127.0.0.1/api'

POLL_SECONDS = 0.25          # how often fppd status is read
SCHEDULE_REFRESH = 60        # seconds between full schedule reads
EFFECTS_REFRESH = 1.0        # seconds between running-effect checks

DEFAULTS = {
    'enabled': '0',
    'host': '',                       # '' = this FPP
    'model': '',
    'overlayMode': 'Enabled',         # Enabled | Transparent | TransparentRGB
    'font': 'DejaVuSans-Bold',
    'fontSize': '12',
    'color': '#FF0000',
    'antiAlias': '0',
    'clearSeconds': '2',
    'yieldToEffects': '1',
    'showDuringMedia': '0',
    'playlistFilter': '',             # comma list; '' = any scheduled playlist
    'maxHoursAhead': '0',             # 0 = no limit
    'timeFormat': '12s',              # 12s | 12 | 24s | 24
    'songTemplate': 'Next song in|{countdown}',
    'showTemplate': 'Next show starts at|{time}',
    'showTemplateOtherDay': 'Next show|{day} {time}',
    'noShowTemplate': '',
}

OVERLAY_STATES = {'Enabled': 1, 'Transparent': 2, 'TransparentRGB': 3}
HOST_RE = re.compile(r'^[A-Za-z0-9.\-]+(:[0-9]{1,5})?$')

log = logging.getLogger(REPO)


# --------------------------------------------------------------------------
# helpers

def setup_logging():
    os.makedirs(LOGDIR, exist_ok=True)
    handler = logging.handlers.WatchedFileHandler(os.path.join(LOGDIR, 'plugin-' + REPO + '.log'))
    handler.setFormatter(logging.Formatter('%(asctime)s %(levelname)s %(message)s'))
    log.addHandler(handler)
    log.setLevel(logging.INFO)


def load_config(path=CFG_FILE):
    """Parse FPP's plugin settings file (key = "value" lines)."""
    cfg = dict(DEFAULTS)
    try:
        with open(path, encoding='utf-8', errors='replace') as f:
            for line in f:
                m = re.match(r'\s*([A-Za-z0-9_]+)\s*=\s*(.*?)\s*$', line)
                if not m:
                    continue
                v = m.group(2)
                if len(v) >= 2 and v[0] == '"' and v[-1] == '"':
                    v = v[1:-1]
                cfg[m.group(1)] = v
    except FileNotFoundError:
        pass
    return cfg


def as_bool(v):
    return str(v).strip().lower() in ('1', 'true', 'yes', 'on')


def as_float(v, default):
    try:
        return float(v)
    except (TypeError, ValueError):
        return default


def api_base(host):
    host = (host or '').strip()
    if not host or host in ('localhost', '127.0.0.1') or not HOST_RE.match(host):
        return LOCAL_API
    return 'http://' + host + '/api'


def http(method, url, body=None, timeout=2.0):
    data = None
    headers = {}
    if body is not None:
        data = json.dumps(body).encode('utf-8')
        headers['Content-Type'] = 'application/json'
    req = urllib.request.Request(url, data=data, method=method, headers=headers)
    with urllib.request.urlopen(req, timeout=timeout) as resp:
        raw = resp.read().decode('utf-8', 'replace')
    try:
        return json.loads(raw)
    except ValueError:
        return raw


def write_json_atomic(path, obj):
    tmp = path + '.tmp'
    with open(tmp, 'w', encoding='utf-8') as f:
        json.dump(obj, f)
    os.replace(tmp, path)


# --------------------------------------------------------------------------
# text formatting

def fmt_countdown(secs):
    secs = max(0, int(secs))
    h, rem = divmod(secs, 3600)
    m, s = divmod(rem, 60)
    return '%d:%02d:%02d' % (h, m, s) if h else '%d:%02d' % (m, s)


def fmt_clock(epoch, style):
    t = time.localtime(epoch)
    if style == '24':
        return time.strftime('%H:%M', t)
    if style == '24s':
        return time.strftime('%H:%M:%S', t)
    if style == '12':
        return time.strftime('%I:%M %p', t).lstrip('0')
    return time.strftime('%I:%M:%S %p', t)          # '12s' (default)


def day_label(epoch, now):
    d0 = time.localtime(now)
    d1 = time.localtime(epoch)
    days = (time.mktime((d1.tm_year, d1.tm_mon, d1.tm_mday, 12, 0, 0, 0, 0, -1)) -
            time.mktime((d0.tm_year, d0.tm_mon, d0.tm_mday, 12, 0, 0, 0, 0, -1))) / 86400.0
    days = int(round(days))
    if days == 0:
        return 'Today'
    if days == 1:
        return 'Tomorrow'
    return time.strftime('%A', d1)


def render(template, secs, start=None, playlist='', now=None, time_style='12s'):
    """Fill a template.  '|' is a line break."""
    secs = max(0, int(secs))
    h, rem = divmod(secs, 3600)
    m, s = divmod(rem, 60)
    tokens = {
        'countdown': fmt_countdown(secs),
        'hh:mm:ss': '%02d:%02d:%02d' % (h, m, s),
        'mm:ss': '%02d:%02d' % (secs // 60, s),
        'seconds': str(secs),
        'minutes': str(int(math.ceil(secs / 60.0))),
        'playlist': playlist or '',
        'time': '', 'day': '', 'date': '',
    }
    if start:
        tokens['time'] = fmt_clock(start, time_style)
        tokens['day'] = day_label(start, now if now is not None else time.time())
        tokens['date'] = time.strftime('%b %d', time.localtime(start)).replace(' 0', ' ')
    out = template
    for k, v in tokens.items():
        out = out.replace('{' + k + '}', v)
    return out.replace('|', '\n').strip()


# --------------------------------------------------------------------------
# what should be on the matrix right now?

def next_show(cfg, schedule_items, status, now):
    """(playlistName, startEpoch) of the next scheduled show, or (None, None)."""
    wanted = [p.strip().lower() for p in cfg.get('playlistFilter', '').split(',') if p.strip()]
    best = None
    for it in schedule_items or []:
        if it.get('command') != 'Start Playlist':
            continue
        args = it.get('args') or []
        name = args[0] if args else ''
        start = it.get('startTime') or 0
        if not name or start <= now:
            continue
        if wanted and name.lower() not in wanted:
            continue
        if best is None or start < best[1]:
            best = (name, start)
    if best:
        return best
    # Fallback: fppd's own idea of the next playlist (no filter possible
    # beyond the single name it reports).
    nxt = ((status or {}).get('scheduler') or {}).get('nextPlaylist') or {}
    name = nxt.get('playlistName') or ''
    start = nxt.get('scheduledStartTime') or 0
    if name and start and start > now and name != 'No playlist scheduled.':
        if not wanted or name.lower() in wanted:
            return name, start
    return None, None


def decide(cfg, status, effects_running, schedule_items, now, test=None):
    """Return (state, text, reason).  state is 'dark', 'song', 'show' or 'test'."""
    if not isinstance(status, dict):
        return 'dark', None, 'fppd status unavailable'
    if status.get('fppd', 'running') != 'running':
        return 'dark', None, 'fppd not running'
    if status.get('mode_name', 'player') not in ('player', 'master'):
        return 'dark', None, 'not in player mode'

    # Sequence data always wins.
    if status.get('current_sequence'):
        return 'dark', None, 'sequence playing'
    if effects_running and as_bool(cfg.get('yieldToEffects', '1')):
        return 'dark', None, 'FSEQ effect running'

    if test and test.get('until', 0) > now:
        return 'test', test.get('text', 'Test'), 'test message'

    clear = as_float(cfg.get('clearSeconds'), 2.0)
    status_name = status.get('status_name', 'idle')
    ptype = (status.get('current_playlist') or {}).get('type', '')

    if status_name != 'idle':
        if ptype == 'pause' or (ptype == 'media' and as_bool(cfg.get('showDuringMedia'))):
            try:
                rem = int(float(status.get('seconds_remaining', 0)))
            except (TypeError, ValueError):
                rem = 0
            if rem <= clear:
                return 'dark', None, 'next song about to start'
            text = render(cfg.get('songTemplate', ''), rem, playlist=(status.get('current_playlist') or {}).get('playlist', ''),
                          now=now, time_style=cfg.get('timeFormat', '12s'))
            return ('song', text, 'between songs') if text else ('dark', None, 'empty song template')
        return 'dark', None, 'playlist running (%s)' % (ptype or status_name)

    name, start = next_show(cfg, schedule_items, status, now)
    if not name:
        text = render(cfg.get('noShowTemplate', ''), 0, now=now)
        return ('show', text, 'no show scheduled') if text else ('dark', None, 'no show scheduled')
    remaining = start - now
    if remaining <= clear:
        return 'dark', None, 'show about to start'
    max_h = as_float(cfg.get('maxHoursAhead'), 0)
    if max_h > 0 and remaining > max_h * 3600:
        return 'dark', None, 'next show more than %g h away' % max_h
    same_day = time.localtime(start)[:3] == time.localtime(now)[:3]
    tmpl = cfg.get('showTemplate', '')
    if not same_day and cfg.get('showTemplateOtherDay', '').strip():
        tmpl = cfg.get('showTemplateOtherDay')
    text = render(tmpl, math.ceil(remaining), start=start, playlist=name, now=now,
                  time_style=cfg.get('timeFormat', '12s'))
    return ('show', text, 'waiting for ' + name) if text else ('dark', None, 'empty show template')


# --------------------------------------------------------------------------
# overlay output

class Overlay:
    def __init__(self):
        self.active = None      # (base, model) that this daemon switched on
        self.last = None        # last text request sent

    @staticmethod
    def _url(base, model, what):
        return '%s/overlays/model/%s/%s' % (base, urllib.parse.quote(model, safe=''), what)

    def show(self, cfg, text):
        base = api_base(cfg.get('host'))
        model = cfg.get('model', '').strip()
        if not model:
            raise RuntimeError('no overlay model selected')
        if self.active and self.active != (base, model):
            self.release()
        state = OVERLAY_STATES.get(cfg.get('overlayMode', 'Enabled'), 1)
        req = {
            'Message': text,
            'Color': cfg.get('color', '#FF0000'),
            'Font': cfg.get('font', 'DejaVuSans-Bold'),
            'FontSize': int(as_float(cfg.get('fontSize'), 12)),
            'AntiAlias': as_bool(cfg.get('antiAlias')),
            'Position': 'Center',
            'PixelsPerSecond': 0,
            'AutoEnable': False,
        }
        if self.active is None:
            http('PUT', self._url(base, model, 'state'), {'State': state})
            self.active = (base, model)
            self.last = None
            log.info('overlay on: %s', model)
        key = (state, json.dumps(req, sort_keys=True))
        if key != self.last:
            if self.last is not None and self.last[0] != state:
                http('PUT', self._url(base, model, 'state'), {'State': state})
            http('PUT', self._url(base, model, 'text'), req)
            self.last = key

    def release(self):
        if not self.active:
            return
        base, model = self.active
        self.active = None
        self.last = None
        try:
            http('PUT', self._url(base, model, 'fill'), {'RGB': [0, 0, 0]})
        except Exception:
            pass
        try:
            http('PUT', self._url(base, model, 'state'), {'State': 0})
            log.info('overlay off: %s', model)
        except Exception as e:
            log.warning('could not switch overlay %s off: %s', model, e)


# --------------------------------------------------------------------------
# main loop

RUNNING = True


def _stop(signum, frame):
    global RUNNING
    RUNNING = False


def acquire_pidfile():
    os.makedirs(DATA_DIR, exist_ok=True)
    fd = os.open(PID_FILE, os.O_RDWR | os.O_CREAT, 0o644)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except OSError as e:
        if e.errno in (errno.EAGAIN, errno.EACCES):
            return None
        raise
    os.ftruncate(fd, 0)
    os.write(fd, str(os.getpid()).encode())
    return fd


def main():
    setup_logging()
    lock = acquire_pidfile()
    if lock is None:
        print('fpp-show-countdown already running', file=sys.stderr)
        return 0
    signal.signal(signal.SIGTERM, _stop)
    signal.signal(signal.SIGINT, _stop)
    log.info('daemon started (pid %d)', os.getpid())

    overlay = Overlay()
    cfg, cfg_mtime = dict(DEFAULTS), None
    schedule, schedule_at = [], 0.0
    effects, effects_at = False, 0.0
    last_status_write, last_published = 0.0, None
    last_error, last_error_at = None, 0.0

    while RUNNING:
        loop_start = time.time()
        try:
            mtime = os.path.getmtime(CFG_FILE) if os.path.exists(CFG_FILE) else None
            if mtime != cfg_mtime:
                cfg, cfg_mtime = load_config(), mtime
                overlay.last = None             # re-render with new look
                log.info('settings loaded: enabled=%s model=%s host=%s',
                         cfg.get('enabled'), cfg.get('model'), cfg.get('host') or 'local')

            test = None
            try:
                if os.path.exists(TEST_FILE):
                    with open(TEST_FILE, encoding='utf-8') as f:
                        test = json.load(f)
            except (OSError, ValueError):
                test = None

            if not as_bool(cfg.get('enabled')) and not (test and test.get('until', 0) > loop_start):
                overlay.release()
                state, text, reason = 'dark', None, 'disabled'
            else:
                try:
                    status = http('GET', LOCAL_API + '/fppd/status')
                except Exception as e:
                    status = None
                    reason = 'status error: %s' % e
                now = time.time()
                if as_bool(cfg.get('yieldToEffects', '1')) and now - effects_at >= EFFECTS_REFRESH:
                    try:
                        eff = http('GET', LOCAL_API + '/fppd/effects')
                        effects = bool((eff or {}).get('runningEffects')) if isinstance(eff, dict) else False
                    except Exception:
                        effects = False
                    effects_at = now
                if now - schedule_at >= SCHEDULE_REFRESH:
                    try:
                        sch = http('GET', LOCAL_API + '/fppd/schedule', timeout=5.0)
                        schedule = ((sch or {}).get('schedule') or {}).get('items') or [] if isinstance(sch, dict) else []
                    except Exception:
                        pass
                    schedule_at = now

                state, text, reason = decide(cfg, status, effects, schedule, now, test)
                if state == 'dark':
                    overlay.release()
                else:
                    overlay.show(cfg, text)
            last_error = None
        except Exception as e:
            state, text, reason = 'error', None, str(e)
            msg = str(e)
            if msg != last_error or loop_start - last_error_at > 60:
                log.warning('%s', msg)
                last_error, last_error_at = msg, loop_start
            try:
                overlay.release()
            except Exception:
                pass

        pub = (state, text, reason)
        if pub != last_published or loop_start - last_status_write > 5:
            try:
                write_json_atomic(STATUS_FILE, {
                    'updated': int(time.time()), 'state': state, 'text': text, 'reason': reason,
                    'model': cfg.get('model', ''), 'host': cfg.get('host', '') or 'local',
                    'enabled': as_bool(cfg.get('enabled')),
                })
            except OSError:
                pass
            last_published, last_status_write = pub, loop_start

        time.sleep(max(0.05, POLL_SECONDS - (time.time() - loop_start)))

    overlay.release()
    log.info('daemon stopped')
    try:
        os.remove(PID_FILE)
    except OSError:
        pass
    return 0


if __name__ == '__main__':
    sys.exit(main())
