# Falcon Player (FPP): Network & MQTT Watchdog Plugin

A native Falcon Player (FPP) plugin that monitors network reachability via ICMP ping, attempts a soft network service restart on transient drops, reboots FPP if connectivity cannot be restored, and publishes retained JSON status updates (including `last_run` timestamps) to FPP's configured MQTT broker.

## Features
- **Web UI Configuration (`Status/Control -> Network Watchdog`):** Enable/disable the watchdog, set `TARGET_IP`, `MAX_FAILS`, and `MIN_UPTIME`, trigger manual checks, and inspect logs directly in FPP.
- **Boot Loop Protection:** Waits for `MIN_UPTIME` (default `300s`) after boot and requires `MAX_FAILS` (default `3`) consecutive failed checks before rebooting.
- **Dynamic FPP MQTT Integration:** Automatically reads `MQTTHost`, `MQTTPort`, `MQTTUsername`, `MQTTPassword`, `MQTTPrefix`, and `HostName` from `/home/fpp/media/settings` and publishes to `[MQTTPrefix/]falcon/player/<HostName>/watchdog/status`.
- **Upgrade Persistence:** Stores configuration in `/home/fpp/media/config/plugin.fpp-net-watchdog` and preserves settings across FPP upgrades and plugin reinstalls.

## Installing on FPP
Once pushed to GitHub, install the plugin on any FPP controller via SSH using the FPP CLI (or paste the raw `pluginInfo.json` URL into FPP's Plugin Manager):
```bash
sudo /opt/fpp/scripts/install_plugin https://raw.githubusercontent.com/YOUR_GITHUB_USERNAME/fpp-net-watchdog/main/pluginInfo.json
```
