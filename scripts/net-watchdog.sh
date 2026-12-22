#!/bin/bash

PLUGIN_NAME="fpp-net-watchdog"
PLUGIN_CONFIG="/home/fpp/media/config/plugin.${PLUGIN_NAME}"
FPP_SETTINGS="/home/fpp/media/settings"
STATE_FILE="/tmp/net_watchdog_fails"
LOG_FILE="/home/fpp/media/logs/net-watchdog.log"

# Defaults
ENABLED="1"
TARGET_IP="192.168.153.62"
MAX_FAILS=3
MIN_UPTIME=300

read_kv() {
    local key="$1"
    local file="$2"
    grep -E "^${key}[[:space:]]*=" "$file" 2>/dev/null | head -n 1 | cut -d'=' -f2- | sed -e 's/^[[:space:]]*"//' -e 's/"[[:space:]]*$//' -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//'
}

# Load plugin configuration if present
if [ -f "$PLUGIN_CONFIG" ]; then
    VAL=$(read_kv "ENABLED" "$PLUGIN_CONFIG"); [ -n "$VAL" ] && ENABLED="$VAL"
    VAL=$(read_kv "TARGET_IP" "$PLUGIN_CONFIG"); [ -n "$VAL" ] && TARGET_IP="$VAL"
    VAL=$(read_kv "MAX_FAILS" "$PLUGIN_CONFIG"); [ -n "$VAL" ] && MAX_FAILS="$VAL"
    VAL=$(read_kv "MIN_UPTIME" "$PLUGIN_CONFIG"); [ -n "$VAL" ] && MIN_UPTIME="$VAL"
fi

[ "$MAX_FAILS" -lt 2 ] 2>/dev/null && MAX_FAILS=2

# Read FPP MQTT configuration
MQTT_HOST=$(read_kv "MQTTHost" "$FPP_SETTINGS")
MQTT_PORT=$(read_kv "MQTTPort" "$FPP_SETTINGS")
MQTT_USER=$(read_kv "MQTTUsername" "$FPP_SETTINGS")
MQTT_PASS=$(read_kv "MQTTPassword" "$FPP_SETTINGS")
MQTT_PREFIX=$(read_kv "MQTTPrefix" "$FPP_SETTINGS")
HOST_NAME=$(read_kv "HostName" "$FPP_SETTINGS")

[ -z "$MQTT_PORT" ] && MQTT_PORT="1883"
[ -z "$HOST_NAME" ] && HOST_NAME=$(hostname)
MQTT_PREFIX="${MQTT_PREFIX#/}"
MQTT_PREFIX="${MQTT_PREFIX%/}"

if [ -n "$MQTT_PREFIX" ]; then
    MQTT_TOPIC="${MQTT_PREFIX}/falcon/player/${HOST_NAME}/watchdog/status"
else
    MQTT_TOPIC="falcon/player/${HOST_NAME}/watchdog/status"
fi

publish_mqtt() {
    [ -z "$MQTT_HOST" ] && return 0
    command -v mosquitto_pub >/dev/null 2>&1 || return 0
    local status="$1"
    local fails="$2"
    local uptime="$3"
    local last_run
    last_run=$(date -Iseconds)
    local msg="{\"status\":\"${status}\",\"fails\":${fails},\"uptime\":${uptime},\"last_run\":\"${last_run}\"}"
    local auth_args=()
    [ -n "$MQTT_USER" ] && auth_args+=(-u "$MQTT_USER")
    [ -n "$MQTT_PASS" ] && auth_args+=(-P "$MQTT_PASS")
    mosquitto_pub -h "$MQTT_HOST" -p "$MQTT_PORT" "${auth_args[@]}" -t "$MQTT_TOPIC" -m "$msg" -r >/dev/null 2>&1
}

UPTIME=$(awk '{print int($1)}' /proc/uptime)

if [ "$ENABLED" != "1" ]; then
    publish_mqtt "disabled" 0 "$UPTIME"
    exit 0
fi

# 1. Boot grace period check
if [ "$UPTIME" -lt "$MIN_UPTIME" ]; then
    publish_mqtt "boot_grace" 0 "$UPTIME"
    exit 0
fi

# 2. Ping check
if ping -c 3 -W 2 "$TARGET_IP" > /dev/null 2>&1; then
    if [ -f "$STATE_FILE" ]; then
        rm -f "$STATE_FILE"
        echo "$(date '+%Y-%m-%d %H:%M:%S') - Connectivity restored to $TARGET_IP" >> "$LOG_FILE"
        publish_mqtt "recovered" 0 "$UPTIME"
    else
        publish_mqtt "ok" 0 "$UPTIME"
    fi
    exit 0
fi

# 3. Increment failure counter
FAILS=0
[ -f "$STATE_FILE" ] && FAILS=$(cat "$STATE_FILE")
FAILS=$((FAILS + 1))
echo "$FAILS" > "$STATE_FILE"

echo "$(date '+%Y-%m-%d %H:%M:%S') - Ping to $TARGET_IP failed ($FAILS/$MAX_FAILS)" >> "$LOG_FILE"
publish_mqtt "degraded" "$FAILS" "$UPTIME"

# 4. Action on threshold
if [ "$FAILS" -eq $((MAX_FAILS - 1)) ]; then
    echo "$(date '+%Y-%m-%d %H:%M:%S') - Restarting network services..." >> "$LOG_FILE"
    sudo systemctl restart NetworkManager 2>/dev/null || sudo systemctl restart networking 2>/dev/null
elif [ "$FAILS" -ge "$MAX_FAILS" ]; then
    echo "$(date '+%Y-%m-%d %H:%M:%S') - Max failures reached. Rebooting..." >> "$LOG_FILE"
    publish_mqtt "rebooting" "$FAILS" "$UPTIME"
    rm -f "$STATE_FILE"
    sudo /sbin/reboot
fi
