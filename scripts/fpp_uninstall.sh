#!/bin/bash
set -e
# fpp-show-countdown uninstall script (safe to run more than once)
: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common"
PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
"${PLUGIN_DIR}/scripts/stop_daemon.sh" || true
if [ "${FPP_PLUGIN_REINSTALL:-0}" != "1" ]; then
    rm -rf "${MEDIADIR}/plugindata/fpp-show-countdown"
    rm -f "${MEDIADIR}/config/plugin.fpp-show-countdown"
fi
exit 0
