# Changelog

## 1.0.0 - 2026-12-22

Initial versioned release of FPP Network Watchdog.

- Checks a configurable network target once per minute.
- Supports optional retained MQTT status reporting through FPP's configured broker.
- Requests recovery through FPP's supported reboot API after repeated failures.
- Includes configurable watchdog behavior, debug logging, status-page actions, and persistent failure history.

## 1.0.1 - 2026-12-26

- Disable the watchdog by default and require an explicitly configured target before checks or reboot recovery can run.
- Remove the built-in target address.
- Preserve plugin settings during uninstall/install cycles so reinstall cannot silently re-enable the watchdog.
- Migrate the previous implicit default target to unconfigured/disabled during upgrade.
