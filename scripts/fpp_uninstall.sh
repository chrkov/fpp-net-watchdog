#!/bin/bash

PLUGIN_NAME="fpp-net-watchdog"
PLUGIN_CONFIG="/home/fpp/media/config/plugin.${PLUGIN_NAME}"

# Remove cron entry
(crontab -l 2>/dev/null | grep -v "net-watchdog.sh") | crontab -
rm -f /tmp/net_watchdog_fails

# Preserve settings during plugin reinstall/upgrade; remove only on full uninstall
if [ "${FPP_PLUGIN_REINSTALL}" != "1" ]; then
    rm -f "${PLUGIN_CONFIG}"
fi
