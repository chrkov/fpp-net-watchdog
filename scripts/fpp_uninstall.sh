#!/bin/bash
set -e

FPPDIR="${FPPDIR:-/opt/fpp}"
. "${FPPDIR}/scripts/common"

PLUGIN_NAME="fpp-net-watchdog"
SCRIPT_PATH="${MEDIADIR}/plugins/${PLUGIN_NAME}/scripts/net-watchdog.sh"
WATCHDOG_LOG="${LOGDIR}/plugin-${PLUGIN_NAME}.log"

# Clear the retained status only when FPP has a broker configured.
# The MQTT command is not registered by FPP until a broker host is configured;
# calling it without one creates a transient "No command found" warning.
# Cleanup is best-effort and must never block uninstall.
MQTT_HOST="$(getSetting MQTTHost 2>/dev/null || true)"
MQTT_PREFIX="$(getSetting MQTTPrefix 2>/dev/null || true)"
HOST_NAME="$(getSetting HostName 2>/dev/null || true)"
[ -n "${HOST_NAME}" ] || HOST_NAME="$(hostname)"
HOST_NAME="$(printf '%s' "${HOST_NAME}" | sed 's/[^A-Za-z0-9_.-]/_/g')"

MQTT_PREFIX="$(printf '%s' "${MQTT_PREFIX}" | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//')"
while [ "${MQTT_PREFIX#/}" != "${MQTT_PREFIX}" ]; do
    MQTT_PREFIX="${MQTT_PREFIX#/}"
done
while [ "${MQTT_PREFIX%/}" != "${MQTT_PREFIX}" ]; do
    MQTT_PREFIX="${MQTT_PREFIX%/}"
done

if [ -n "${MQTT_PREFIX}" ]; then
    MQTT_TOPIC="${MQTT_PREFIX}/falcon/player/${HOST_NAME}/watchdog/status"
else
    MQTT_TOPIC="falcon/player/${HOST_NAME}/watchdog/status"
fi

# An empty payload with retain=true removes the retained MQTT message.
# Do not call the command at all when MQTTHost is unset.
if [ -n "$(printf '%s' "${MQTT_HOST}" | tr -d '[:space:]')" ] && command -v curl >/dev/null 2>&1; then
    curl --silent --show-error --fail --max-time 5 \
        --request POST "http://127.0.0.1/api/command/MQTT" \
        --header "Content-Type: application/json" \
        --data-binary "[\"\${MQTT_TOPIC}\",\"\",\"true\"]" \
        >/dev/null 2>&1 || true
fi

# Remove only this plugin's scheduled task. Safe to run repeatedly.
if command -v crontab >/dev/null 2>&1; then
    # Remove the exact marker used by scripts/fpp_install.sh from root's crontab.
    (crontab -l 2>/dev/null | grep -vF '# fpp-net-watchdog' || true) | crontab -
fi

# FPP sets FPP_PLUGIN_REINSTALL=1 for its Reinstall action (10.4+).
# Preserve operator settings only for that action. A normal uninstall removes
# the config so a later fresh install cannot inherit an old enabled watchdog
# or target. On FPP 10.3 the variable is not set, so Reinstall clears settings.
if [ "${FPP_PLUGIN_REINSTALL:-}" != "1" ]; then
    rm -f "${CFGDIR}/plugin.${PLUGIN_NAME}"
fi

# Runtime state/history and the log are safe to recreate and are removed.
rm -rf "${MEDIADIR}/plugindata/${PLUGIN_NAME}"
rm -f "${WATCHDOG_LOG}"

exit 0
