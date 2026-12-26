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

# Preserve the plugin configuration across uninstall/install cycles. FPP may
# invoke this script during Reinstall; deleting the settings here would reset
# the watchdog to its defaults and could silently re-enable recovery.
# Runtime state/history and the log are safe to recreate and are removed.
rm -rf "${MEDIADIR}/plugindata/${PLUGIN_NAME}"
rm -f "${WATCHDOG_LOG}"

exit 0
