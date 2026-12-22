#!/bin/bash

PLUGIN_NAME="fpp-net-watchdog"
PLUGIN_DIR="/home/fpp/media/plugins/${PLUGIN_NAME}"
PLUGIN_CONFIG="/home/fpp/media/config/plugin.${PLUGIN_NAME}"
SCRIPT_PATH="${PLUGIN_DIR}/scripts/net-watchdog.sh"

# Ensure mosquitto_pub is installed for MQTT status reporting
if ! command -v mosquitto_pub >/dev/null 2>&1; then
    sudo apt-get update && sudo apt-get install -y mosquitto-clients
fi

chmod +x "${SCRIPT_PATH}"

# Create default config if one does not already exist
if [ ! -f "${PLUGIN_CONFIG}" ]; then
    cat << 'EOF' > "${PLUGIN_CONFIG}"
ENABLED="1"
TARGET_IP="192.168.153.62"
MAX_FAILS="3"
MIN_UPTIME="300"
EOF
fi

# Register 1-minute cron job (replacing any legacy standalone net-watchdog.sh entry)
(crontab -l 2>/dev/null | grep -v "net-watchdog.sh"; echo "* * * * * ${SCRIPT_PATH}") | crontab -
