# Changelog

## 1.0.0 - 2026-12-22

Initial versioned release of FPP Network Watchdog.

- Checks a configurable network target once per minute.
- Supports optional retained MQTT status reporting through FPP's configured broker.
- Requests recovery through FPP's supported reboot API after repeated failures.
- Includes configurable watchdog behavior, debug logging, status-page actions, and persistent failure history.
