# Changelog

## 1.0.13 - 2026-12-28

### Numeric setting validation

- Clamp Max Consecutive Failures to 2–60 and Boot Grace Period to 60–3600 seconds on the settings page before FPP saves the values.
- Set matching HTML number-input bounds and whole-number steps so the page displays the same values enforced by the watchdog script.

## 1.0.12 - 2026-12-28

### Uninstall MQTT cleanup

- Check FPP's `MQTTHost` setting before calling the MQTT command during uninstall.
- Skip retained-message cleanup entirely when no broker host is configured, avoiding FPP's transient "No command found" warning.
- Continue treating MQTT cleanup as best-effort when a broker is configured.

## 1.0.11 - 2026-12-28

### Uninstall and reinstall

- Preserve `config/plugin.fpp-net-watchdog` only when FPP sets `FPP_PLUGIN_REINSTALL` to exactly `1` during Reinstall (FPP 10.4+).
- Delete the plugin settings during a normal uninstall so a later fresh installation cannot inherit an old enabled watchdog or target.
- On FPP 10.3, where the reinstall indicator is unavailable, Reinstall also deletes the settings.

# Changelog

## 1.0.10 - 2026-12-28

### MQTT topic

- Fix the no-prefix MQTT topic so it includes the sanitized FPP hostname; each player now publishes to its own `falcon/player/<HostName>/watchdog/status` topic when no MQTT prefix is configured.
- Confirm uninstall clears the retained status from the same prefixed or unprefixed player-specific topic.

## 1.0.9 - 2026-12-26

### MQTT status

- Include the configured ping target as `target_ip` in retained MQTT status payloads; use an empty string when no target is configured.

## 1.0.8 - 2026-12-26

### Manual checks and history reliability

- Make **Run Check Now** an isolated reachability test that records a separate result without changing scheduled failure counters, clearing an outage, or requesting a reboot.
- Make shared history locking work for both root-run cron checks and checks launched by the FPP web worker; do not attempt to change permissions on a lock file owned by the other user.

## 1.0.7 - 2026-12-26

### Compatibility

- Raise the minimum supported FPP version from 10.0 to 10.3 because recovery uses `POST /api/system/reboot`, which is not available before FPP 10.3.
- Align the declared Plugin Manager compatibility with the actual reboot API requirement so unsupported versions are not offered the plugin.

## 1.0.6 - 2026-12-26

### Recovery reliability

- Detect operating-system restarts by comparing Linux `/proc/sys/kernel/random/boot_id` values instead of relying on an uptime-difference threshold.
- Make reboot requests strictly per-check transient actions: a request can be generated only immediately after that check observes a failed target ping.
- Stop persisting/replaying the `reboot_requested` flag, so stale state cannot trigger a reboot on a later check after network recovery.
- Preserve the bounded reboot-attempt counter across detected boots; reset it only after a successful target ping.

## 1.0.5 - 2026-12-26

### Recovery safety

- Defer reboot recovery whenever FPP reports active playback or the player status cannot be confirmed; require an idle status before proceeding and recheck immediately before the reboot API call.
- Limit recovery to 3 reboot attempts per outage, preserving the counter across system reboots and resetting it only after the target responds to a ping.
- Keep checking the target after the reboot limit is reached, without requesting further reboots until connectivity is restored.
- Display a clear reboot warning directly below the Enable Watchdog switch and document the playback guard and retry limit.

## 1.0.4 - 2026-12-26

### Fixes

- Clear the retained MQTT watchdog status during uninstall by publishing an empty retained message through FPP's configured MQTT connection.
- Treat MQTT cleanup as best-effort so an unavailable FPP API or broker does not prevent uninstall from completing.

## 1.0.3 - 2026-12-26

### Fixes

- Fix over-escaped PHP regular expressions that prevented the status page from detecting saved `ENABLED` and `TARGET_IP` settings after upgrades or reinstalls.
- Stop treating `192.168.153.62` as inherently unconfigured; it is valid when explicitly selected by the user.

## 1.0.2 - 2026-12-26

### MQTT reporting

- Route retained watchdog status publishing through FPP's `POST /api/command/MQTT` command using the topic, JSON payload, and retain arguments.
- Reuse FPP's existing MQTT connection so broker authentication, TLS, and CA certificate validation follow FPP's MQTT settings.
- Stop reading FPP's MQTT username and password; the plugin now reads only the non-secret topic prefix and hostname needed to build the status topic.
- Remove the `python3-paho-mqtt` package dependency and installer check.
- Remove the `reads-core-credentials` privacy declaration; the MQTT broker remains listed as a destination for status messages.

## 1.0.1 - 2026-12-26

### Safety and configuration

- Fresh installations now leave the watchdog disabled until the user explicitly enables it.
- Removed the built-in default target address; no network checks or reboot requests occur until the user configures a target and enables the watchdog.
- Added an unconfigured status for an enabled watchdog with no target, preventing accidental recovery actions.
- Updated the status page and configuration defaults to reflect the disabled, no-target starting state.
- Preserve the plugin configuration file during uninstall/reinstall so an FPP reinstall cannot silently restore defaults, erase a custom target, or re-enable the watchdog.
- Added an upgrade migration that clears the previous implicit default target and disables the watchdog for existing installations.

## 1.0.0 - 2026-12-22

Initial versioned release of FPP Network Watchdog.

- Checks a configurable network target once per minute.
- Supports optional retained MQTT status reporting through FPP's configured broker.
- Requests recovery through FPP's supported reboot API after repeated failures.
- Includes configurable watchdog behavior, debug logging, status-page actions, and persistent failure history.
