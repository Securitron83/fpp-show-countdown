#!/bin/bash
# Start the countdown daemon in the background (no-op if it is already running).
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common"
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
PIDFILE="${MEDIADIR}/plugindata/fpp-show-countdown/daemon.pid"
mkdir -p "${MEDIADIR}/plugindata/fpp-show-countdown"
if [ -f "$PIDFILE" ] && kill -0 "$(cat "$PIDFILE" 2>/dev/null)" 2>/dev/null; then
    exit 0
fi
MEDIADIR="$MEDIADIR" LOGDIR="$LOGDIR" setsid nohup python3 "${PLUGIN_DIR}/countdown.py" >/dev/null 2>&1 < /dev/null &
exit 0
