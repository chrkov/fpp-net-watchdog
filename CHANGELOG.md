# Changelog

## 1.0.0 - 2026-12-22

Initial versioned release of FPP Network Watchdog.

- Checks a configurable network target once per minute.
- Supports optional retained MQTT status reporting through FPP's configured broker.
- Requests recovery through FPP's supported reboot API after repeated failures.
- Includes configurable watchdog behavior, debug logging, status-page actions, and persistent failure history.

## 1.0.1 - 2026-12-26

### Safety and configuration

- Fresh installations now leave the watchdog disabled until the user explicitly enables it.
- Removed the built-in default target address; no network checks or reboot requests occur until the user configures a target and enables the watchdog.
- Added an unconfigured status for an enabled watchdog with no target, preventing accidental recovery actions.
- Updated the status page and configuration defaults to reflect the disabled, no-target starting state.
- Preserve the plugin configuration file during uninstall/reinstall so an FPP reinstall cannot silently restore defaults, erase a custom target, or re-enable the watchdog.
- Added an upgrade migration that clears the previous implicit default target and disables the watchdog for existing installations.
