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
MANUAL_CHECK="${MANUAL_CHECK:-0}"
TARGET_IP="$(read_plugin_setting TARGET_IP)"
MAX_FAILS="$(read_plugin_setting MAX_FAILS)"
MIN_UPTIME="$(read_plugin_setting MIN_UPTIME)"

[ -n "${ENABLED}" ] || ENABLED="0"
[ -n "${ENABLE_MQTT}" ] || ENABLE_MQTT="0"
[ "${ENABLE_MQTT}" = "1" ] || ENABLE_MQTT="0"
[ -n "${DEBUG_LOGGING}" ] || DEBUG_LOGGING="0"
[ "${DEBUG_LOGGING}" = "1" ] || DEBUG_LOGGING="0"
[ -n "${TARGET_IP}" ] || TARGET_IP=""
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

# Read only the non-secret settings needed to construct the status topic.
# FPP itself handles the broker connection, credentials, and TLS configuration.
MQTT_PREFIX="$(getSetting MQTTPrefix)"
HOST_NAME="$(getSetting HostName)"
[ -n "${HOST_NAME}" ] || HOST_NAME="$(hostname)"

export ENABLED ENABLE_MQTT DEBUG_LOGGING MANUAL_CHECK TARGET_IP MAX_FAILS MIN_UPTIME
export MQTT_PREFIX HOST_NAME LOGDIR MEDIADIR

set +e
python3 "${PYTHON_SCRIPT}"
RESULT=$?
set -e

# A reboot is only permitted after the Python check confirms idle. Recheck
# immediately before the reboot API call to reduce the chance of interrupting
# a playlist that started in the meantime. Unknown status fails closed.
if [ "${RESULT}" -eq 10 ]; then
    PLAYER_STATUS_JSON="$(curl --silent --show-error --fail --max-time 3 "http://127.0.0.1/api/fppd/status" 2>/dev/null || true)"
    if ! printf '%s' "${PLAYER_STATUS_JSON}" | python3 -c 'import json,sys; data=json.load(sys.stdin); sys.exit(0 if str(data.get("status_name", "")).strip().lower() == "idle" else 1)' >/dev/null 2>&1; then
        printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "Reboot cancelled: FPP is not confirmed idle; playback will not be interrupted." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
        exit 0
    fi

    if ! setSetting rebootFlag 1; then
        printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "ERROR: Unable to set FPP rebootFlag." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"
        exit 1
    fi

    printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "Requesting operating-system reboot through FPP API (player confirmed idle; bounded attempt)." >> "${LOGDIR}/plugin-${PLUGIN_NAME}.log"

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
