# FPP Network Watchdog

**Current repository version: 1.0.13**

See [CHANGELOG.md](CHANGELOG.md) for release history. The plugin's release version is tracked in the repository's `VERSION` file; FPP compatibility is declared separately in `pluginInfo.json`.

When enabled, FPP Network Watchdog reboots the player if its configured network target stops responding after repeated failures, but only while FPP confirms the player is idle (maximum three attempts per outage). Optional retained MQTT status reporting uses FPP's configured broker and is disabled by default.

## Features

- Enable or disable the watchdog, MQTT reporting, and optional debug logging independently from the FPP status menu.
- Configure the ping target, consecutive failure threshold, and boot grace period.
- Publishes retained JSON status to `[MQTTPrefix/]falcon/player/<HostName>/watchdog/status`.
- Publishes the configured `target_ip` in the retained MQTT status payload, alongside `status`, `fails`, `last_run`, and `last_reboot_request`.
- Uses FPP's `POST /api/command/MQTT` command to publish retained status through FPP's existing MQTT connection.
- Requests recovery only when FPP confirms the player is idle; it checks again immediately before calling FPP's supported system reboot API and fails closed if playback status is unavailable. It does not interrupt an active playlist or sequence.
- Limits recovery to **3 reboot attempts** during an outage. After the limit is reached, it continues ping checks but makes no further reboot requests until a successful ping resets the counter.
- Stores watchdog state in `plugindata/fpp-net-watchdog/` and writes runtime messages to FPP's managed `plugin-fpp-net-watchdog.log`.
- Keeps a persistent history of the most recent 100 ping failures, recovery events, and FPP-managed reboot requests, including outage duration when connectivity returns.
- Provides three plugin API actions from the status page: **Run Check Now**, **Clear Log**, and **Clear History**. Run Check Now is an isolated reachability test; it records a separate manual result without changing scheduled failure counters, clearing an outage, or requesting a reboot.

## Recovery behavior

1. The watchdog waits for the configured boot grace period (default: 300 seconds).
2. It pings the configured target.
3. A successful ping clears the consecutive failure count.
4. A failed ping increments the count and publishes `degraded`.
5. When the count reaches `MAX_FAILS` (default: 3), the plugin checks `GET /api/fppd/status`. It only proceeds when `status_name` is exactly `idle`; active playback, any other state, or an unavailable status endpoint defers recovery.
6. Immediately before the reboot request, the shell wrapper checks FPP playback status again. If it is no longer confirmed idle, the reboot is cancelled.
7. Recovery is limited to 3 reboot attempts per outage. The attempt counter survives system reboots, which are detected using Linux's /proc/sys/kernel/random/boot_id, and resets only after the configured target responds to a ping. A reboot request is never replayed from saved state: each request is generated only in the same check cycle as a failed ping. Once the limit is reached, the watchdog keeps checking but does not request further reboots until connectivity returns.

Each scheduled failed ping is recorded as an individual event. When connectivity returns, a recovery event includes the estimated outage duration. Manual checks record separate reachable/unreachable events and never change the scheduled watchdog's failure count or recovery state. The history is stored separately in `plugindata/fpp-net-watchdog/history.json`, survives plugin updates and log clearing, and can be cleared from the status page. It is independent of the current status and MQTT payload.

There is no default target and the watchdog is disabled on a fresh installation. A target must be selected or entered and the watchdog must be explicitly enabled before any ping checks or reboot recovery can occur. FPP Reinstall preserves the plugin configuration on FPP 10.4 and later, so the watchdog's enabled state and selected target are not reset. A normal uninstall deletes the configuration file; on FPP 10.3, where the reinstall indicator is unavailable, Reinstall also deletes it. This ensures a later fresh installation cannot inherit an old enabled watchdog or target. Runtime state and failure history are removed by the uninstall script.

## MQTT

The plugin publishes retained status messages to:

```
[MQTTPrefix/]falcon/player/<HostName>/watchdog/status
```

When FPP's MQTT prefix is empty, the topic is `falcon/player/<HostName>/watchdog/status`. The hostname is included in both cases, so each player publishes to its own topic. Uninstall clears the retained message from that same topic.

Example payload:

```json
{
  "status": "ok",
  "fails": 0,
  "last_run": "2026-12-21T12:00:00-06:00",
  "last_reboot_request": "2026-12-20T12:00:00-06:00",
  "target_ip": "192.168.1.1"
}
```

`target_ip` contains the configured ping target (an empty string when no target is configured). `last_reboot_request` is the local date/time when the plugin most recently attempted to send an FPP-managed reboot request. It is stored in persistent watchdog state, survives the resulting reboot, and remains null until the plugin requests a reboot. If FPP's reboot API call fails, the timestamp still records the attempt. Uptime is still tracked internally for the boot-grace period, while boot detection uses Linux's boot ID; uptime is not included in MQTT messages. The plugin does not read or store MQTT broker credentials. FPP handles broker authentication, TLS, and CA certificate validation using its own MQTT configuration.

## Installation

Install **FPP Network Watchdog** through **FPP's Plugin Manager**. Open the Plugins page, find the plugin in the available plugins list, and select its install action. 

The plugin adds three POST endpoints under FPP's plugin API: `/api/plugin/fpp-net-watchdog/run-check`, `/api/plugin/fpp-net-watchdog/clear-log`, and `/api/plugin/fpp-net-watchdog/clear-history`. FPP's REST API does not provide authentication by default; restrict access to the FPP web interface/API to trusted networks. The Run Check Now endpoint performs an isolated reachability test and cannot request a reboot or change the scheduled watchdog counters.

The plugin has no third-party Python MQTT dependency; it delegates publishing to FPP's built-in MQTT command. The installer also grants the `fpp` group write access to the plugin-owned state directory and log so the FPP web worker can display and manage watchdog data.

## Updating

When installed from this GitHub repository, FPP tracks the branch declared in `pluginInfo.json` (currently `main`). Use **Check for Updates** in FPP's Plugins page to refresh the available-commit check, then use the plugin's **Update** action if FPP reports an update. A successful check with no available updates means the installed commit already matches the selected branch; a new repository commit is required before another update can be offered.

## Configuration

Open **Status/Control → Network Watchdog**.

| Setting | Default | Description |
|---|---:|---|
| Enable Watchdog | Disabled | Must be explicitly enabled before monitoring or reboot recovery can occur. Recovery may reboot the player only when FPP confirms it is idle; it stops after 3 reboot attempts until the target responds |
| Enable MQTT Reporting | Disabled | Publishes retained status to FPP-configured MQTT; disabling it does not affect watchdog checks or recovery |
| Debug Logging | Disabled | Adds diagnostic details, including successful MQTT publish messages, to the plugin log; errors and warnings remain logged regardless |
| Target IP / Host | Not configured | Select a detected static or DHCP default gateway, or enter a custom IP address/hostname; no target is preselected |
| Max Consecutive Failures | 3 | Requests an FPP-managed reboot at this count; allowed range 2–60 |
| Boot Grace Period | 300 seconds | Minimum uptime before a reboot can be requested; allowed range 60–3600 seconds |

The settings page enforces these same numeric limits as the watchdog script. When a value is entered outside the allowed range, the page rounds it to the nearest whole number and clamps it to the nearest allowed value before FPP saves it.

The MQTT broker settings are taken from FPP's own configuration. No separate MQTT credentials are stored by this plugin. MQTT reporting is disabled by default and can be enabled independently of the watchdog. Existing saved MQTT settings are preserved; only new or unset configurations default to disabled.

## Uninstall

The uninstall script checks FPP's `MQTTHost` setting before attempting MQTT cleanup. If no broker host is configured, it skips the MQTT command entirely because FPP has not registered that command; this avoids a transient “No command found” warning. When a broker host is configured, it attempts to clear the retained MQTT status by publishing an empty retained message to the same player status topic through FPP's MQTT command. This is best-effort; an unavailable FPP API or broker does not block uninstall. It then removes the watchdog's cron entry, runtime state, history, and dedicated `plugin-fpp-net-watchdog.log` file. It preserves the plugin configuration file only when FPP sets `FPP_PLUGIN_REINSTALL` to exactly `1` for its Reinstall action (FPP 10.4 and later). For a normal uninstall, it deletes `config/plugin.fpp-net-watchdog`, including the saved enabled state and target. On FPP 10.3 the reinstall indicator is not available, so Reinstall also deletes the settings. This prevents a later fresh installation from inheriting an old enabled watchdog or target. Runtime state and failure history are always deleted and recreated as needed. A fresh installation starts disabled with no target configured.

## Compatibility

The plugin declares support for **FPP 10.3 and later**. FPP 10.3 introduced the `POST /api/system/reboot` endpoint used by recovery; earlier releases cannot complete the reboot request. Test on the specific FPP release and hardware before deploying to a production show controller.
