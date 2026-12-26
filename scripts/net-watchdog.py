#!/usr/bin/env python3
"""FPP Network Watchdog runtime."""

import datetime
import json
import os
import re
import subprocess
import sys

PLUGIN_NAME = "fpp-net-watchdog"
DATA_DIR = os.path.join(os.environ.get("MEDIADIR", "/home/fpp/media"), "plugindata", PLUGIN_NAME)
STATE_FILE = os.path.join(DATA_DIR, "state.json")
LOG_FILE = os.path.join(os.environ.get("LOGDIR", "/home/fpp/media/logs"), "plugin-" + PLUGIN_NAME + ".log")


def log(message):
    timestamp = datetime.datetime.now().astimezone().isoformat(timespec="seconds")
    try:
        with open(LOG_FILE, "a", encoding="utf-8") as handle:
            handle.write("{} {}\n".format(timestamp, message))
    except OSError:
        pass


def debug_log(message):
    """Write verbose diagnostic details only when DEBUG_LOGGING is enabled."""
    if os.environ.get("DEBUG_LOGGING", "0") == "1":
        log("DEBUG: " + message)


def read_state():
    try:
        with open(STATE_FILE, "r", encoding="utf-8") as handle:
            state = json.load(handle)
        if isinstance(state, dict):
            return state
    except (OSError, ValueError):
        pass
    return {}


def write_state(state):
    os.makedirs(DATA_DIR, mode=0o755, exist_ok=True)
    temporary = STATE_FILE + ".tmp"
    with open(temporary, "w", encoding="utf-8") as handle:
        json.dump(state, handle, separators=(",", ":"))
        handle.write("\n")
    os.chmod(temporary, 0o664)
    os.replace(temporary, STATE_FILE)



def record_history(event_type, target, fails, timestamp, duration=None):
    """Append a bounded event history without disturbing current watchdog state."""
    history_file = os.path.join(DATA_DIR, "history.json")
    lock_file = history_file + ".lock"
    os.makedirs(DATA_DIR, mode=0o755, exist_ok=True)
    try:
        import fcntl
        with open(lock_file, "a", encoding="utf-8") as lock_handle:
            os.chmod(lock_file, 0o664)
            fcntl.flock(lock_handle.fileno(), fcntl.LOCK_EX)
            try:
                try:
                    with open(history_file, "r", encoding="utf-8") as handle:
                        events = json.load(handle)
                    if not isinstance(events, list):
                        events = []
                except (OSError, ValueError):
                    events = []
                event = {"timestamp": timestamp, "type": event_type,
                         "target": target, "fails": int(fails)}
                if duration is not None:
                    event["duration_seconds"] = max(0, int(duration))
                events = (events + [event])[-100:]
                temporary = history_file + ".tmp"
                with open(temporary, "w", encoding="utf-8") as handle:
                    json.dump(events, handle, separators=(",", ":"))
                    handle.write("\n")
                os.chmod(temporary, 0o664)
                os.replace(temporary, history_file)
            finally:
                fcntl.flock(lock_handle.fileno(), fcntl.LOCK_UN)
    except OSError as exc:
        log("Unable to record history event: {}".format(type(exc).__name__))


def publish_status(status, fails, uptime, last_run, last_reboot_request):
    if os.environ.get("ENABLE_MQTT", "0") != "1":
        return

    host = os.environ.get("MQTT_HOST", "").strip()
    if not host:
        return

    try:
        import paho.mqtt.client as mqtt
    except ImportError:
        log("MQTT publish skipped: python3-paho-mqtt is not installed.")
        return

    port_text = os.environ.get("MQTT_PORT", "1883")
    try:
        port = int(port_text)
        if port < 1 or port > 65535:
            port = 1883
    except ValueError:
        port = 1883

    prefix = os.environ.get("MQTT_PREFIX", "").strip().strip("/")
    hostname = os.environ.get("HOST_NAME", "").strip() or "fpp"
    hostname = re.sub(r"[^A-Za-z0-9_.-]", "_", hostname)
    topic = "{}/falcon/player/{}/watchdog/status".format(prefix, hostname) if prefix else "falcon/player/{}/watchdog/status".format(hostname)

    payload = json.dumps({
        "status": status,
        "fails": int(fails),
        "last_run": last_run,
        "last_reboot_request": last_reboot_request
    }, separators=(",", ":"))

    client = None
    connected = __import__("threading").Event()
    connection_result = {"code": None}

    def on_connect(client, userdata, flags, reason_code, properties=None):
        # Paho 2.x supplies a ReasonCode object; Paho 1.x supplies an int.
        # Normalize both forms to the numeric MQTT reason code.
        code = getattr(reason_code, "value", reason_code)
        connection_result["code"] = int(code)
        connected.set()

    try:
        # Use Paho 2.x callback API v2 when available to avoid deprecation
        # warnings. Fall back to the legacy constructor for Paho 1.x.
        callback_api = getattr(mqtt, "CallbackAPIVersion", None)
        if callback_api is not None:
            callback_version = getattr(callback_api, "VERSION2", callback_api.VERSION1)
            client = mqtt.Client(
                callback_api_version=callback_version,
                client_id="{}-{}".format(PLUGIN_NAME, hostname),
                protocol=mqtt.MQTTv311
            )
        else:
            client = mqtt.Client(
                client_id="{}-{}".format(PLUGIN_NAME, hostname),
                protocol=mqtt.MQTTv311
            )

        client.on_connect = on_connect
        username = os.environ.get("MQTT_USER", "")
        password = os.environ.get("MQTT_PASSWORD", "")
        if username or password:
            client.username_pw_set(username or None, password or None)

        debug_log("Connecting to MQTT broker {}:{}.".format(host, port))
        client.connect(host, port, keepalive=10)
        client.loop_start()

        if not connected.wait(timeout=10):
            raise TimeoutError("MQTT connection acknowledgement timed out")
        if connection_result["code"] != 0:
            raise RuntimeError(
                "MQTT broker rejected connection (code {})".format(
                    connection_result["code"]
                )
            )

        result = client.publish(topic, payload, qos=0, retain=True)
        result.wait_for_publish(timeout=5)
        if not result.is_published():
            raise TimeoutError("MQTT publish acknowledgement timed out")

        debug_log("MQTT status published successfully to {}.".format(topic))

    except Exception as exc:
        # Include the failure reason, but never expose configured credentials.
        detail = str(exc)
        for secret in (os.environ.get("MQTT_PASSWORD", ""), os.environ.get("MQTT_USER", "")):
            if secret:
                detail = detail.replace(secret, "[redacted]")
        log("MQTT publish failed: {}{}".format(
            type(exc).__name__,
            ": {}".format(detail) if detail else ""
        ))
    finally:
        if client is not None:
            try:
                client.disconnect()
            except Exception:
                pass
            try:
                client.loop_stop()
            except Exception:
                pass


def main():
    enabled = os.environ.get("ENABLED", "0") == "1"
    target = os.environ.get("TARGET_IP", "").strip()
    try:
        max_fails = max(2, min(60, int(os.environ.get("MAX_FAILS", "3"))))
    except ValueError:
        max_fails = 3
    try:
        min_uptime = max(60, min(3600, int(os.environ.get("MIN_UPTIME", "300"))))
    except ValueError:
        min_uptime = 300

    try:
        with open("/proc/uptime", "r", encoding="ascii") as handle:
            uptime = int(float(handle.read().split()[0]))
    except (OSError, ValueError, IndexError):
        uptime = 0

    now_datetime = datetime.datetime.now().astimezone()
    now = now_datetime.isoformat(timespec="seconds")
    debug_log("Starting watchdog check for target {}.".format(target))
    state = read_state()
    previous_uptime = int(state.get("uptime", 0) or 0)
    fails = int(state.get("fails", 0) or 0)
    reboot_requested = bool(state.get("reboot_requested", False))
    outage_started_at = state.get("outage_started_at")
    previous_status = state.get("status")
    # This records when the plugin last attempted to request an FPP-managed
    # reboot, not when the operating system last booted.
    last_reboot_request = state.get("last_reboot_request")

    # Log enable/disable transitions once, rather than on every scheduled run.
    if not enabled and previous_status != "disabled":
        log("Watchdog disabled.")
    elif enabled and previous_status == "disabled":
        log("Watchdog enabled.")

    # A lower uptime means the device rebooted since the previous check.
    if previous_uptime and uptime + 60 < previous_uptime:
        fails = 0
        reboot_requested = False

    status = "ok"
    request_reboot = False

    if not enabled:
        status = "disabled"
    elif not target:
        status = "not_configured"
        if previous_status != "not_configured":
            log("Watchdog not configured; choose a target and enable the watchdog before monitoring can begin.")
        fails = 0
        reboot_requested = False
        outage_started_at = None
    elif uptime < min_uptime:
        status = "boot_grace"
    elif reboot_requested:
        status = "rebooting"
        request_reboot = True
    else:
        try:
            result = subprocess.run(
                ["ping", "-c", "3", "-W", "2", target],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                timeout=10,
                check=False
            )
            reachable = result.returncode == 0
            debug_log("Ping check for {} returned exit code {}.".format(target, result.returncode))
        except (OSError, subprocess.TimeoutExpired) as exc:
            reachable = False
            debug_log("Ping check for {} raised {}.".format(target, type(exc).__name__))

        if reachable:
            if fails or outage_started_at:
                status = "recovered"
                duration = None
                if outage_started_at:
                    try:
                        started = datetime.datetime.fromisoformat(outage_started_at)
                        duration = int((datetime.datetime.now(started.tzinfo) - started).total_seconds())
                    except (TypeError, ValueError):
                        duration = None
                record_history("recovery", target, 0, now, duration)
                log("Connectivity restored to {}.".format(target))
            fails = 0
            reboot_requested = False
            outage_started_at = None
        else:
            if not outage_started_at:
                outage_started_at = now
            fails += 1
            status = "degraded"
            record_history("failure", target, fails, now)
            log("Ping to {} failed ({}/{}).".format(target, fails, max_fails))
            if fails >= max_fails:
                status = "rebooting"
                reboot_requested = True
                request_reboot = True
                record_history("reboot_requested", target, fails, now)
                log("Failure threshold reached; requesting an FPP-managed reboot.")

    if request_reboot:
        # The shell wrapper immediately sends the FPP reboot API request.
        # Persist this timestamp so it survives the resulting reboot.
        last_reboot_request = now

    state = {
        "status": status,
        "fails": fails,
        "uptime": uptime,
        "last_run": now,
        "last_reboot_request": last_reboot_request,
        "reboot_requested": reboot_requested,
        "outage_started_at": outage_started_at
    }
    write_state(state)
    publish_status(status, fails, uptime, now, last_reboot_request)

    return 10 if request_reboot else 0


if __name__ == "__main__":
    sys.exit(main())
