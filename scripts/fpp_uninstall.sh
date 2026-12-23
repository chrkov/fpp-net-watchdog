#!/bin/bash
set -e

FPPDIR="${FPPDIR:-/opt/fpp}"
. "${FPPDIR}/scripts/common"

PLUGIN_NAME="fpp-net-watchdog"
SCRIPT_PATH="${MEDIADIR}/plugins/${PLUGIN_NAME}/scripts/net-watchdog.sh"
WATCHDOG_LOG="${LOGDIR}/plugin-${PLUGIN_NAME}.log"

# Remove only this plugin's scheduled task. Safe to run repeatedly.
if command -v crontab >/dev/null 2>&1; then
    # Remove the exact marker used by scripts/fpp_install.sh from root's crontab.
    (crontab -l 2>/dev/null | grep -vF '# fpp-net-watchdog' || true) | crontab -
fi

# Always remove all plugin-owned configuration, state, history, and logs.
# This applies to every uninstall invocation, including reinstall workflows.
rm -f "${CFGDIR}/plugin.${PLUGIN_NAME}"
rm -rf "${MEDIADIR}/plugindata/${PLUGIN_NAME}"
rm -f "${WATCHDOG_LOG}"

exit 0
