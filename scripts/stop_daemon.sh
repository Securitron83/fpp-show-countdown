#!/bin/bash
# Stop the countdown daemon. It switches its overlay model off on the way out.
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common"
PIDFILE="${MEDIADIR}/plugindata/fpp-show-countdown/daemon.pid"
if [ -f "$PIDFILE" ]; then
    PID="$(cat "$PIDFILE" 2>/dev/null)"
    if [ -n "$PID" ] && kill -0 "$PID" 2>/dev/null; then
        kill "$PID" 2>/dev/null
        for i in 1 2 3 4 5 6 7 8 9 10; do
            kill -0 "$PID" 2>/dev/null || break
            sleep 0.2
        done
        kill -9 "$PID" 2>/dev/null || true
    fi
    rm -f "$PIDFILE"
fi
exit 0
