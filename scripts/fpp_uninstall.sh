#!/bin/bash
set -e

: "${FPPDIR:=/opt/fpp}"
. "${FPPDIR}/scripts/common"

PLUGIN_NAME="fpp-net-watchdog"
SCRIPT_PATH="${MEDIADIR}/plugins/${PLUGIN_NAME}/scripts/net-watchdog.sh"
WATCHDOG_LOG="${LOGDIR}/plugin-${PLUGIN_NAME}.log"

# Remove only this plugin's scheduled task. Safe to run repeatedly.
if command -v crontab >/dev/null 2>&1; then
    (crontab -l 2>/dev/null | grep -Fv '# fpp-net-watchdog' || true) | crontab -
fi

# Reinstall preserves operator configuration and watchdog state.
if [ "${FPP_PLUGIN_REINSTALL:-0}" != "1" ]; then
    rm -f "${CFGDIR}/plugin.${PLUGIN_NAME}"
    rm -rf "${MEDIADIR}/plugindata/${PLUGIN_NAME}"
    rm -f "${WATCHDOG_LOG}"
fi

exit 0
