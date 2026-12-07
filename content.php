<?php
// fpp-show-countdown settings page
$pluginName = 'fpp-show-countdown';

$defaults = array(
    'enabled' => '0',
    'host' => '',
    'model' => '',
    'overlayMode' => 'Enabled',
    'font' => 'DejaVuSans-Bold',
    'fontSize' => '12',
    'color' => '#FF0000',
    'antiAlias' => '0',
    'clearSeconds' => '2',
    'yieldToEffects' => '1',
    'showDuringMedia' => '0',
    'playlistFilter' => '',
    'maxHoursAhead' => '0',
    'timeFormat' => '12s',
    'songTemplate' => 'Next song in|{countdown}',
    'showTemplate' => 'Next show starts at|{time}',
    'showTemplateOtherDay' => 'Next show|{day} {time}',
    'noShowTemplate' => '',
);
$cfg = array();
foreach ($defaults as $k => $v) {
    $saved = ReadSettingFromFile($k, $pluginName);
    $cfg[$k] = ($saved === false || $saved === null) ? $v : $saved;
}
function scdEsc($s)
{
    return htmlspecialchars(strval($s), ENT_QUOTES);
}
function scdSel($a, $b)
{
    return strval($a) === strval($b) ? ' selected' : '';
}
?>
<div id="scdPage" class="container-fluid">
  <h2>Show Countdown</h2>
  <p class="text-body-secondary">
    Shows a countdown on a Pixel Overlay model while nothing is playing:
    <em>Next show starts at 6:00:00 PM</em> before a scheduled show, and <em>Next song in 0:42</em>
    during a Pause item between songs. Sequence data always wins: the text is cleared while any sequence
    plays, whether or not it uses this model, and a few seconds before the next song or show starts.
  </p>

  <div class="border rounded p-3 mb-3">
    <div class="d-flex flex-wrap align-items-center gap-3">
      <strong>Now:</strong>
      <span id="scdState" class="badge text-bg-secondary">...</span>
      <span id="scdText" class="font-monospace"></span>
      <span id="scdReason" class="text-body-secondary small"></span>
    </div>
  </div>

  <form id="scdForm" onsubmit="return false;">
    <div class="border rounded p-3 mb-3">
      <h4>Display</h4>
      <div class="row g-3">
        <div class="col-12 col-md-4">
          <div class="form-check form-switch mt-md-4">
            <input class="form-check-input" type="checkbox" id="enabled" <?php echo $cfg['enabled'] == '1' ? 'checked' : ''; ?>>
            <label class="form-check-label" for="enabled">Countdown enabled</label>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="host">Overlay FPP (blank = this FPP)</label>
          <input class="form-control" id="host" placeholder="e.g. 192.168.1.50" value="<?php echo scdEsc($cfg['host']); ?>">
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="model">Overlay model</label>
          <div class="input-group">
            <select class="form-select form-control" id="model" data-saved="<?php echo scdEsc($cfg['model']); ?>"></select>
            <button class="btn btn-outline-secondary" type="button" id="scdReload" title="Reload models and fonts">&#x21bb;</button>
          </div>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="overlayMode">Overlay mode</label>
          <select class="form-select form-control" id="overlayMode">
            <option value="Enabled"<?php echo scdSel($cfg['overlayMode'], 'Enabled'); ?>>Enabled (solid)</option>
            <option value="Transparent"<?php echo scdSel($cfg['overlayMode'], 'Transparent'); ?>>Transparent</option>
            <option value="TransparentRGB"<?php echo scdSel($cfg['overlayMode'], 'TransparentRGB'); ?>>Transparent RGB</option>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="font">Font</label>
          <select class="form-select form-control" id="font" data-saved="<?php echo scdEsc($cfg['font']); ?>"></select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="fontSize">Font size</label>
          <input class="form-control" type="number" min="4" max="100" id="fontSize" value="<?php echo scdEsc($cfg['fontSize']); ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label" for="color">Colour</label>
          <input class="form-control form-control-color w-100" type="color" id="color" value="<?php echo scdEsc($cfg['color']); ?>">
        </div>
        <div class="col-12 col-md-4">
          <div class="form-check mt-md-4">
            <input class="form-check-input" type="checkbox" id="antiAlias" <?php echo $cfg['antiAlias'] == '1' ? 'checked' : ''; ?>>
            <label class="form-check-label" for="antiAlias">Anti-aliased text</label>
          </div>
        </div>
      </div>
    </div>

    <div class="border rounded p-3 mb-3">
      <h4>Messages</h4>
      <p class="small text-body-secondary mb-2">
        Use <code>|</code> for a new line. Tokens:
        <code>{countdown}</code> (0:42 or 1:05:09),
        <code>{mm:ss}</code>, <code>{hh:mm:ss}</code>, <code>{minutes}</code>, <code>{seconds}</code>,
        <code>{time}</code> (start time), <code>{day}</code> (Today / Tomorrow / Friday),
        <code>{date}</code>, <code>{playlist}</code>.
      </p>
      <div class="row g-3">
        <div class="col-12 col-lg-6">
          <label class="form-label" for="showTemplate">Before a show (same day)</label>
          <input class="form-control" id="showTemplate" value="<?php echo scdEsc($cfg['showTemplate']); ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="showTemplateOtherDay">Before a show on a later day (blank = same as above)</label>
          <input class="form-control" id="showTemplateOtherDay" value="<?php echo scdEsc($cfg['showTemplateOtherDay']); ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="songTemplate">Between songs (during a Pause item)</label>
          <input class="form-control" id="songTemplate" value="<?php echo scdEsc($cfg['songTemplate']); ?>">
        </div>
        <div class="col-12 col-lg-6">
          <label class="form-label" for="noShowTemplate">When no show is scheduled (blank = dark)</label>
          <input class="form-control" id="noShowTemplate" value="<?php echo scdEsc($cfg['noShowTemplate']); ?>">
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label" for="timeFormat">{time} format</label>
          <select class="form-select form-control" id="timeFormat">
            <option value="12s"<?php echo scdSel($cfg['timeFormat'], '12s'); ?>>06:00:00 PM</option>
            <option value="12"<?php echo scdSel($cfg['timeFormat'], '12'); ?>>6:00 PM</option>
            <option value="24s"<?php echo scdSel($cfg['timeFormat'], '24s'); ?>>18:00:00</option>
            <option value="24"<?php echo scdSel($cfg['timeFormat'], '24'); ?>>18:00</option>
          </select>
        </div>
      </div>
    </div>

    <div class="border rounded p-3 mb-3">
      <h4>Timing</h4>
      <div class="row g-3">
        <div class="col-6 col-md-3">
          <label class="form-label" for="clearSeconds">Clear before start (s)</label>
          <input class="form-control" type="number" min="0" max="60" step="0.5" id="clearSeconds" value="<?php echo scdEsc($cfg['clearSeconds']); ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label" for="maxHoursAhead">Only when show is within (h, 0 = always)</label>
          <input class="form-control" type="number" min="0" max="168" step="0.5" id="maxHoursAhead" value="<?php echo scdEsc($cfg['maxHoursAhead']); ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label" for="playlistFilter">Count these playlists as shows (comma separated, blank = any)</label>
          <input class="form-control" id="playlistFilter" placeholder="Christmas Sun-Thur, Christmas Fri-Sat" value="<?php echo scdEsc($cfg['playlistFilter']); ?>">
        </div>
        <div class="col-12 col-md-6">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="yieldToEffects" <?php echo $cfg['yieldToEffects'] == '1' ? 'checked' : ''; ?>>
            <label class="form-check-label" for="yieldToEffects">Stay dark while an FSEQ effect is running (background sequences count as sequence data)</label>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" id="showDuringMedia" <?php echo $cfg['showDuringMedia'] == '1' ? 'checked' : ''; ?>>
            <label class="form-check-label" for="showDuringMedia">Also count down during audio-only playlist items</label>
          </div>
        </div>
      </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4">
      <button class="btn btn-success" type="button" id="scdSave">Save</button>
      <input class="form-control w-auto" id="scdTestText" value="Next show starts at|06:00:00 PM" aria-label="Test text">
      <button class="btn btn-outline-primary" type="button" id="scdTest">Show test text for 10 s</button>
    </div>
  </form>
</div>

<script>
(function () {
    var API = 'api/plugin/fpp-show-countdown';
    var KEYS = ['enabled', 'host', 'model', 'overlayMode', 'font', 'fontSize', 'color', 'antiAlias',
                'clearSeconds', 'yieldToEffects', 'showDuringMedia', 'playlistFilter', 'maxHoursAhead',
                'timeFormat', 'songTemplate', 'showTemplate', 'showTemplateOtherDay', 'noShowTemplate'];
    var CHECKS = ['enabled', 'antiAlias', 'yieldToEffects', 'showDuringMedia'];

    function el(id) { return document.getElementById(id); }
    function toast(msg, ok) {
        if (window.jQuery && jQuery.jGrowl) { jQuery.jGrowl(msg, { themeState: ok ? 'success' : 'danger' }); }
        else { alert(msg); }
    }
    function fill(select, items, saved, label) {
        select.innerHTML = '';
        var found = false;
        items.forEach(function (it) {
            var o = document.createElement('option');
            o.value = it.value; o.textContent = it.text;
            if (it.value === saved) { o.selected = true; found = true; }
            select.appendChild(o);
        });
        if (saved && !found) {
            var o = document.createElement('option');
            o.value = saved; o.textContent = saved + ' (' + label + ')'; o.selected = true;
            select.insertBefore(o, select.firstChild);
        }
    }
    function loadLists() {
        var host = encodeURIComponent(el('host').value.trim());
        var model = el('model'), font = el('font');
        var savedModel = model.value || model.getAttribute('data-saved') || '';
        var savedFont = font.value || font.getAttribute('data-saved') || '';
        fetch(API + '/models?host=' + host).then(function (r) { return r.json(); }).then(function (d) {
            var items = [{ value: '', text: d.ok ? (d.models.length ? '-- choose a model --' : '(no overlay models on that FPP)') : '(could not reach that FPP)' }];
            d.models.forEach(function (m) {
                items.push({ value: m.name, text: m.name + (m.width ? ' (' + m.width + 'x' + m.height + ')' : '') });
            });
            fill(model, items, savedModel, 'not found');
        }).catch(function () { fill(model, [{ value: '', text: '(error loading models)' }], savedModel, 'not found'); });
        fetch(API + '/fonts?host=' + host).then(function (r) { return r.json(); }).then(function (d) {
            fill(font, d.fonts.map(function (f) { return { value: f, text: f }; }), savedFont, 'not found');
        }).catch(function () { fill(font, [], savedFont, 'not found'); });
    }
    function value(k) {
        if (CHECKS.indexOf(k) >= 0) { return el(k).checked ? '1' : '0'; }
        return String(el(k).value).replace(/"/g, "'").trim();
    }
    function save() {
        var jobs = KEYS.map(function (k) {
            return fetch(API + '/settings/' + k, {
                method: 'PUT', body: value(k)
            }).then(function (r) { if (!r.ok) { throw new Error(k); } });
        });
        Promise.all(jobs).then(function () { toast('Show Countdown settings saved', true); })
            .catch(function (e) { toast('Could not save ' + e.message, false); });
    }
    function test() {
        fetch(API + '/test', { method: 'POST', body: JSON.stringify({ text: el('scdTestText').value, seconds: 10 }) })
            .then(function (r) { return r.json(); })
            .then(function (d) { toast(d.ok ? 'Test text sent (save a model first)' : 'Could not start test', d.ok); });
    }
    function poll() {
        fetch(API + '/status').then(function (r) { return r.json(); }).then(function (s) {
            var cls = { show: 'text-bg-success', song: 'text-bg-success', test: 'text-bg-info', dark: 'text-bg-secondary',
                        error: 'text-bg-danger', stopped: 'text-bg-warning' }[s.state] || 'text-bg-secondary';
            el('scdState').className = 'badge ' + cls;
            el('scdState').textContent = s.state;
            el('scdText').textContent = s.text ? String(s.text).replace(/\n/g, ' / ') : '';
            el('scdReason').textContent = s.reason || '';
        }).catch(function () {});
    }
    el('scdReload').addEventListener('click', loadLists);
    el('host').addEventListener('change', function () { el('model').setAttribute('data-saved', ''); loadLists(); });
    el('scdSave').addEventListener('click', save);
    el('scdTest').addEventListener('click', test);
    loadLists();
    poll();
    setInterval(poll, 2000);
})();
</script>
