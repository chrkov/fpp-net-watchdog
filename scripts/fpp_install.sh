#!/bin/bash
set -e

FPPDIR="${FPPDIR:-/opt/fpp}"
. "${FPPDIR}/scripts/common"

PLUGIN_NAME="fpp-net-watchdog"
PLUGIN_DIR="${MEDIADIR}/plugins/${PLUGIN_NAME}"
PLUGIN_DATA_DIR="${MEDIADIR}/plugindata/${PLUGIN_NAME}"
SCRIPT_PATH="${PLUGIN_DIR}/scripts/net-watchdog.sh"

# FPP 10+ installs python3-paho-mqtt from dependencies.packages before this script runs.
python3 -c 'import paho.mqtt.client' || {
    echo "Required dependency python3-paho-mqtt is missing; verify pluginInfo.json dependencies."
    exit 1
}

# Migrate the old built-in target safely. Before this release, a fresh install
# could save 192.168.153.62 as an implicit default and leave the watchdog on.
# Treat that legacy value as unconfigured and disabled; the operator must
# choose a target and explicitly enable the watchdog again.
PLUGIN_CONFIG="${CFGDIR}/plugin.${PLUGIN_NAME}"
if [ -f "${PLUGIN_CONFIG}" ] && grep -Eq '^[[:space:]]*TARGET_IP[[:space:]]*=[[:space:]]*"?192\\.168\\.153\\.62"?[[:space:]]*
# runs as fpp. Share only this plugin's state and log files with the fpp group.
# The setgid bit keeps newly-created state files in the fpp group.
install -d -m 2775 "${PLUGIN_DATA_DIR}"
chgrp fpp "${PLUGIN_DATA_DIR}"
chmod 2775 "${PLUGIN_DATA_DIR}"

for DATA_FILE in state.json history.json history.json.lock; do
    if [ -f "${PLUGIN_DATA_DIR}/${DATA_FILE}" ]; then
        chgrp fpp "${PLUGIN_DATA_DIR}/${DATA_FILE}"
        chmod 0664 "${PLUGIN_DATA_DIR}/${DATA_FILE}"
    fi
done

# Pre-create the log as fpp-group writable so root-run cron and the fpp web
# worker can both append to it without changing permissions on the shared
# FPP logs directory.
WATCHDOG_LOG="${LOGDIR}/plugin-${PLUGIN_NAME}.log"
touch "${WATCHDOG_LOG}"
chgrp fpp "${WATCHDOG_LOG}"
chmod 0664 "${WATCHDOG_LOG}"

chmod 0755 "${SCRIPT_PATH}"

if ! command -v crontab >/dev/null 2>&1; then
    echo "The crontab command is required by FPP Network Watchdog."
    exit 1
fi

CRON_LINE="* * * * * ${SCRIPT_PATH} >/dev/null 2>&1 # fpp-net-watchdog"
(
    crontab -l 2>/dev/null | grep -Fv '# fpp-net-watchdog' || true
    printf '%s\n' "${CRON_LINE}"
) | crontab -

echo "FPP Network Watchdog installed."
 "${PLUGIN_CONFIG}"; then
    if grep -Eq '^[[:space:]]*ENABLED[[:space:]]*=' "${PLUGIN_CONFIG}"; then
        sed -i -E 's/^[[:space:]]*ENABLED[[:space:]]*=.*/ENABLED="0"/' "${PLUGIN_CONFIG}"
    else
        printf '\\nENABLED="0"\\n' >> "${PLUGIN_CONFIG}"
    fi
    sed -i -E 's/^[[:space:]]*TARGET_IP[[:space:]]*=.*/TARGET_IP=""/' "${PLUGIN_CONFIG}"
fi

# The scheduled watchdog check may run as root while the FPP web/API worker
# runs as fpp. Share only this plugin's state and log files with the fpp group.
# The setgid bit keeps newly-created state files in the fpp group.
install -d -m 2775 "${PLUGIN_DATA_DIR}"
chgrp fpp "${PLUGIN_DATA_DIR}"
chmod 2775 "${PLUGIN_DATA_DIR}"

for DATA_FILE in state.json history.json history.json.lock; do
    if [ -f "${PLUGIN_DATA_DIR}/${DATA_FILE}" ]; then
        chgrp fpp "${PLUGIN_DATA_DIR}/${DATA_FILE}"
        chmod 0664 "${PLUGIN_DATA_DIR}/${DATA_FILE}"
    fi
done

# Pre-create the log as fpp-group writable so root-run cron and the fpp web
# worker can both append to it without changing permissions on the shared
# FPP logs directory.
WATCHDOG_LOG="${LOGDIR}/plugin-${PLUGIN_NAME}.log"
touch "${WATCHDOG_LOG}"
chgrp fpp "${WATCHDOG_LOG}"
chmod 0664 "${WATCHDOG_LOG}"

chmod 0755 "${SCRIPT_PATH}"

if ! command -v crontab >/dev/null 2>&1; then
    echo "The crontab command is required by FPP Network Watchdog."
    exit 1
fi

CRON_LINE="* * * * * ${SCRIPT_PATH} >/dev/null 2>&1 # fpp-net-watchdog"
(
    crontab -l 2>/dev/null | grep -Fv '# fpp-net-watchdog' || true
    printf '%s\n' "${CRON_LINE}"
) | crontab -

echo "FPP Network Watchdog installed."
