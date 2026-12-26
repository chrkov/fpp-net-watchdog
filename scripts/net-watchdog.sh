#!/bin/bash
set -u

FPPDIR="${FPPDIR:-/opt/fpp}"
# FPP common references optional environment variables without defaults.
# Source it with nounset disabled, then restore strict checking.
set +u
. "${FPPDIR}/scripts/common"
set -u

PLUGIN_NAME="fpp-net-watchdog"
PLUGIN_DIR="${MEDIADIR}/plugins/${PLUGIN_NAME}"
PLUGIN_CONFIG="${CFGDIR}/plugin.${PLUGIN_NAME}"
PYTHON_SCRIPT="${PLUGIN_DIR}/scripts/net-watchdog.py"

# Read only this plugin's own config file. Do not source it as shell code:
# values are operator input and must never be evaluated by the shell.
read_plugin_setting() {
    local key="$1"
    if [ -f "${PLUGIN_CONFIG}" ]; then
        grep -m 1 -E "^${key}[[:space:]]*=" "${PLUGIN_CONFIG}" 2>/dev/null |
            sed -E 's/^[^=]*=[[:space:]]*"?//; s/"[[:space:]]*$//'
    fi
}

ENABLED="$(read_plugin_setting ENABLED)"
ENABLE_MQTT="$(read_plugin_setting ENABLE_MQTT)"
DEBUG_LOGGING="$(read_plugin_setting DEBUG_LOGGING)"
TARGET_IP="$(read_plugin_setting TARGET_IP)"
MAX_FAILS="$(read_plugin_setting MAX_FAILS)"
MIN_UPTIME="$(read_plugin_setting MIN_UPTIME)"

[ -n "${ENABLED}" ] || ENABLED="0"
[ -n "${ENABLE_MQTT}" ] || ENABLE_MQTT="0"
[ "${ENABLE_MQTT}" = "1" ] || ENABLE_MQTT="0"
[ -n "${DEBUG_LOGGING}" ] || DEBUG_LOGGING="0"
[ "${DEBUG_LOGGING}" = "1" ] || DEBUG_LOGGING="0"
[ -n "${TARGET_IP}" ] || TARGET_IP=""
# Never treat the legacy implicit default as an operator-selected target.
if [ "${TARGET_IP}" = "192.168.153.62" ]; then TARGET_IP=""; ENABLED="0"; fi
[ -n "${MAX_FAILS}" ] || MAX_FAILS="3"
[ -n "${MIN_UPTIME}" ] || MIN_UPTIME="300"

# Validate and bound values even if the plugin config was edited outside FPP.
case "${TARGET_IP}" in
    *[!A-Za-z0-9.:-]*) TARGET_IP="" ;;
esac
case "${MAX_FAILS}" in
    *[!0-9]*|"") MAX_FAILS=3 ;;
esac
case "${MIN_UPTIME}" in
    *[!0-9]*|"") MIN_UPTIME=300 ;;
esac
[ "${MAX_FAILS}" -lt 2 ] && MAX_FAILS=2
[ "${MAX_FAILS}" -gt 60 ] && MAX_FAILS=60
[ "${MIN_UPTIME}" -lt 60 ] && MIN_UPTIME=60
[ "${MIN_UPTIME}" -gt 3600 ] && MIN_UPTIME=3600

# FPP's common helper reads core settings using FPP's supported accessor.
MQTT_HOST="$(getSetting MQTTHost)"
MQTT_PORT="$(getSetting MQTTPort)"
MQTT_USER="$(getSetting MQTTUsername)"
MQTT_PASS="$(getSetting MQTTPassword)"
MQTT_PREFIX="$(getSetting MQTTPrefix)"
HOST_NAME="$(getSetting HostName)"

[ -n "${MQTT_PORT}" ] || MQTT_PORT="1883"
[ -n "${HOST_NAME}" ] || HOST_NAME="$(hostname)"

export ENABLED ENABLE_MQTT DEBUG_LOGGING TARGET_IP MAX_FAILS MIN_UPTIME
export MQTT_HOST MQTT_PORT MQTT_USER MQTT_PASSWORD="${MQTT_PASS}"
export MQTT_PREFIX HOST_NAME LOGDIR MEDIADIR

set +e
python3 "${PYTHON_SCRIPT}"
RESULT=$?
set -e

# Set FPP's reboot-required indicator, then use FPP's supported system
# reboot API to actually initiate the operating-system reboot. rebootFlag
# alone only displays a warning in the UI; it does not reboot the player.
if [ "${RESULT}" -eq 10 ]; then
    if ! setSetting rebootFlag 1; then
        printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "ERROR: Unable to set FPP rebootFlag." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
        exit 1
    fi

    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "Requesting operating-system reboot through FPP API." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"

    if curl --silent --show-error --fail --max-time 5 --request POST "http://127.0.0.1/api/system/reboot" >/dev/null 2>&1; then
        printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "FPP accepted the reboot request." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
    else
        CURL_RESULT=$?
        printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "ERROR: FPP reboot API request failed (curl exit ${CURL_RESULT})." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
        exit 1
    fi
elif [ "${RESULT}" -ne 0 ]; then
    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "Watchdog check failed (exit ${RESULT})." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
fi

exit 0
