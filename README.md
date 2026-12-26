# FPP Network Watchdog

**Current release: 1.0.0**

See [CHANGELOG.md](CHANGELOG.md) for release history. The plugin's release version is tracked in the repository's `VERSION` file; FPP compatibility is declared separately in `pluginInfo.json`.

A Falcon Player (FPP) plugin that checks a configurable network target once per minute, publishes retained status messages to the MQTT broker configured in FPP, and asks FPP to reboot the player after repeated consecutive failures.

## Features

- Enable or disable the watchdog, MQTT reporting, and optional debug logging independently from the FPP status menu.
- Configure the ping target, consecutive failure threshold, and boot grace period.
- Publishes retained JSON status to `[MQTTPrefix/]falcon/player/<HostName>/watchdog/status`.
- Publishes `last_reboot_request` in the retained MQTT status payload, alongside `status`, `fails`, and `last_run`.
- Uses FPP's `getSetting` helper to read the configured MQTT host, port, username, password, prefix, and hostname.
- Sets FPP's `rebootFlag` indicator and invokes FPP's supported system reboot API to initiate recovery; it does not issue a direct Linux reboot command.
- Stores watchdog state in `plugindata/fpp-net-watchdog/` and writes runtime messages to FPP's managed `plugin-fpp-net-watchdog.log`.
- Keeps a persistent history of the most recent 100 ping failures, recovery events, and FPP-managed reboot requests, including outage duration when connectivity returns.
- Provides plugin API actions for **Run Check Now** and **Clear Log** from the status page.

## Recovery behavior

1. The watchdog waits for the configured boot grace period (default: 300 seconds).
2. It pings the configured target.
3. A successful ping clears the consecutive failure count.
4. A failed ping increments the count and publishes `degraded`.
5. When the count reaches `MAX_FAILS` (default: 3), the plugin publishes `rebooting`, sets FPP's `rebootFlag` indicator, and calls FPP's supported `POST /api/system/reboot` endpoint to initiate the operating-system reboot. The flag by itself only indicates that a reboot is required; it does not initiate one.

Each failed ping is recorded as an individual event. When connectivity returns, a recovery event includes the estimated outage duration. The history is stored separately in `plugindata/fpp-net-watchdog/history.json`, survives plugin updates and log clearing, and can be cleared from the status page. It is independent of the current status and MQTT payload.\n\nThere is no default target and the watchdog is disabled on a fresh installation. A target must be selected or entered and the watchdog must be explicitly enabled before any ping checks or reboot recovery can occur. Existing plugin settings are preserved during reinstall, including a disabled state and a previously selected target.

## MQTT

The plugin publishes retained status messages to:

```
[MQTTPrefix/]falcon/player/<HostName>/watchdog/status
```

Example payload:

```json
{
  "status": "ok",
  "fails": 0,
  "last_run": "2026-12-21T12:00:00-06:00",
  "last_reboot_request": "2026-12-20T12:00:00-06:00"
}
```

`last_reboot_request` is the local date/time when the plugin most recently attempted to send an FPP-managed reboot request. It is stored in persistent watchdog state, survives the resulting reboot, and remains null until the plugin requests a reboot. If FPP's reboot API call fails, the timestamp still records the attempt. Uptime is still tracked internally for boot-grace and reboot-detection logic, but it is not included in MQTT messages. The MQTT username and password are passed to the Python MQTT client through its process environment, not as command-line arguments, and are never written to the plugin log.

## Installation

Install from FPP's Plugin Manager using this repository's `pluginInfo.json`, or use the FPP plugin installer:

```bash
/opt/fpp/scripts/install_plugin https://raw.githubusercontent.com/chrkov/fpp-net-watchdog/main/pluginInfo.json
```

The plugin adds two POST endpoints under FPP's plugin API: `/api/plugin/fpp-net-watchdog/run-check` and `/api/plugin/fpp-net-watchdog/clear-log`. FPP's REST API does not provide authentication by default; restrict access to the FPP web interface/API to trusted networks. The Run Check Now endpoint can lead to a reboot when the configured failure threshold is already met.

The plugin uses Debian's `python3-paho-mqtt` package, declared in `pluginInfo.json` under `dependencies.packages` so FPP can track and reference-count the dependency. The installer verifies that FPP installed the package before continuing. The installer also grants the `fpp` group write access to the plugin-owned state directory and log so the FPP web worker can display and manage watchdog data.

## Updating

When installed from this GitHub repository, FPP tracks the branch declared in `pluginInfo.json` (currently `main`). Use **Check for Updates** in FPP's Plugins page to refresh the available-commit check, then use the plugin's **Update** action if FPP reports an update. A successful check with no available updates means the installed commit already matches the selected branch; a new repository commit is required before another update can be offered.

## Configuration

Open **Status/Control → Network Watchdog**.

| Setting | Default | Description |
|---|---:|---|
| Enable Watchdog | Disabled | Must be explicitly enabled before monitoring or reboot recovery can occur |
| Enable MQTT Reporting | Disabled | Publishes retained status to FPP-configured MQTT; disabling it does not affect watchdog checks or recovery |
| Debug Logging | Disabled | Adds diagnostic details, including successful MQTT publish messages, to the plugin log; errors and warnings remain logged regardless |
| Target IP / Host | Not configured | Select a detected static or DHCP default gateway, or enter a custom IP address/hostname; no target is preselected |
| Max Consecutive Failures | 3 | Requests an FPP-managed reboot at this count |
| Boot Grace Period | 300 seconds | Minimum uptime before a reboot can be requested |

The MQTT broker settings are taken from FPP's own configuration. No separate MQTT credentials are stored by this plugin. MQTT reporting is disabled by default and can be enabled independently of the watchdog. Existing saved MQTT settings are preserved; only new or unset configurations default to disabled.

## Uninstall

The uninstall script removes the watchdog's cron entry. A full uninstall also removes the plugin configuration file, all watchdog state and history under `plugindata/fpp-net-watchdog/`, and the dedicated `plugin-fpp-net-watchdog.log` file. The uninstall script preserves the plugin configuration so FPP Reinstall cannot reset a user-disabled watchdog or erase the selected target. It removes runtime state, history, and the dedicated log. A fresh installation starts disabled with no target configured.

## Compatibility

The plugin supports **FPP 10.0 and later**. FPP 10.0+ is required because the plugin declares its `python3-paho-mqtt` dependency through FPP's plugin metadata. Test on the specific FPP release and hardware before deploying to a production show controller.
