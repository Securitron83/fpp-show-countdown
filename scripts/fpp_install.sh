#!/bin/bash
set -e
# fpp-show-countdown install script (safe to run more than once)
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common"

# FPP 10+ installs python3 from the dependencies block; FPP 9 needs it here.
if ! command -v python3 >/dev/null 2>&1; then
    apt-get -y install python3
fi

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
chmod +x "${PLUGIN_DIR}"/scripts/*.sh "${PLUGIN_DIR}/countdown.py"
mkdir -p "${MEDIADIR}/plugindata/fpp-show-countdown"
chown -R fpp:fpp "${MEDIADIR}/plugindata/fpp-show-countdown" 2>/dev/null || true

# Restart a running daemon so an update takes effect without restarting fppd.
"${PLUGIN_DIR}/scripts/stop_daemon.sh"
if pgrep -x fppd >/dev/null 2>&1; then
    "${PLUGIN_DIR}/scripts/start_daemon.sh"
fi
exit 0
