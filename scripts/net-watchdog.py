#!/usr/bin/env python3
"""FPP Network Watchdog runtime."""

import datetime
import json
import os
import re
import subprocess
import sys
from urllib.request import Request, urlopen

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
        # Create the shared lock with group-write permissions. If it already
        # exists and belongs to the other runner (root cron or the fpp web
        # worker), never chmod it: take the lock using a readable descriptor.
        try:
            lock_fd = os.open(lock_file, os.O_CREAT | os.O_EXCL | os.O_RDWR, 0o666)
            os.fchmod(lock_fd, 0o664)
        except FileExistsError:
            try:
                lock_fd = os.open(lock_file, os.O_RDWR)
            except PermissionError:
                lock_fd = os.open(lock_file, os.O_RDONLY)
        with os.fdopen(lock_fd, "r") as lock_handle:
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
                # A per-process temporary avoids reusing a stale file that
                # may have been created by the other runner and have a different owner.
                temporary = history_file + ".tmp.{}".format(os.getpid())
                with open(temporary, "w", encoding="utf-8") as handle:
                    json.dump(events, handle, separators=(",", ":"))
                    handle.write("\n")
                os.chmod(temporary, 0o664)
                os.replace(temporary, history_file)
            finally:
                fcntl.flock(lock_handle.fileno(), fcntl.LOCK_UN)
    except OSError as exc:
        log("Unable to record history event: {}".format(type(exc).__name__))


def player_is_idle():
    """Return (is_idle, status_name); fail closed if FPP status is unavailable."""
    request = Request("http://127.0.0.1/api/fppd/status", method="GET")
    try:
        with urlopen(request, timeout=3) as response:
            status_data = json.loads(response.read().decode("utf-8"))
        status_name = str(status_data.get("status_name", "")).strip().lower()
        return status_name == "idle", status_name or "unknown"
    except Exception as exc:
        debug_log("Unable to confirm FPP playback status: {}: {}".format(type(exc).__name__, str(exc)))
        return False, "unknown"


MAX_REBOOT_ATTEMPTS = 3


def publish_status(status, fails, uptime, last_run, last_reboot_request, target_ip):
    if os.environ.get("ENABLE_MQTT", "0") != "1":
        return

    prefix = os.environ.get("MQTT_PREFIX", "").strip().strip("/")
    hostname = os.environ.get("HOST_NAME", "").strip() or "fpp"
    hostname = re.sub(r"[^A-Za-z0-9_.-]", "_", hostname)
    topic = "{}/falcon/player/{}/watchdog/status".format(prefix, hostname) if prefix else "falcon/player/{}/watchdog/status".format(hostname)

    payload = json.dumps({
        "status": status,
        "fails": int(fails),
        "last_run": last_run,
        "last_reboot_request": last_reboot_request,
        "target_ip": target_ip
    }, separators=(",", ":"))

    # Ask FPP to publish through its already-configured MQTT connection.
    # This keeps broker authentication and TLS/CA handling inside FPP.
    request_data = json.dumps([topic, payload, "true"]).encode("utf-8")
    request = Request(
        "http://127.0.0.1/api/command/MQTT",
        data=request_data,
        headers={"Content-Type": "application/json"},
        method="POST"
    )

    try:
        with urlopen(request, timeout=10) as response:
            response_body = response.read().decode("utf-8", errors="replace").strip()
            if response.status < 200 or response.status >= 300:
                raise RuntimeError("FPP MQTT command returned HTTP {}".format(response.status))
        debug_log("MQTT status handed to FPP for retained publish to {}. Response: {}".format(topic, response_body or "OK"))
    except Exception as exc:
        log("FPP MQTT publish command failed: {}: {}".format(type(exc).__name__, str(exc)))


def manual_check(target):
    """Run an on-demand reachability test without touching watchdog state."""
    if not target:
        result = {"reachable": False, "status": "not_configured",
                  "message": "Choose a target before running a manual check."}
    else:
        try:
            ping = subprocess.run(
                ["ping", "-c", "3", "-W", "2", target],
                stdout=subprocess.DEVNULL,
                stderr=subprocess.DEVNULL,
                timeout=10,
                check=False
            )
            reachable = ping.returncode == 0
        except (OSError, subprocess.TimeoutExpired):
            reachable = False
        timestamp = datetime.datetime.now().astimezone().isoformat(timespec="seconds")
        event_type = "manual_success" if reachable else "manual_failure"
        # Manual test events are recorded separately; they never increment or
        # clear the scheduled watchdog's consecutive-failure counter.
        record_history(event_type, target, 0, timestamp)
        result = {
            "reachable": reachable,
            "status": "reachable" if reachable else "unreachable",
            "message": ("Manual check: {} is reachable.".format(target)
                        if reachable else "Manual check: {} is unreachable.".format(target))
        }
    print(json.dumps(result, separators=(",", ":")))
    return 0


def main():
    enabled = os.environ.get("ENABLED", "0") == "1"
    target = os.environ.get("TARGET_IP", "").strip()
    if os.environ.get("MANUAL_CHECK", "0") == "1":
        return manual_check(target)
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
    fails = int(state.get("fails", 0) or 0)
    reboot_attempts = max(0, int(state.get("reboot_attempts", 0) or 0))

    # Linux boot_id changes on every kernel boot and avoids timing-sensitive
    # uptime comparisons (which can miss a reboot between scheduled checks).
    try:
        with open("/proc/sys/kernel/random/boot_id", "r", encoding="ascii") as handle:
            current_boot_id = handle.read().strip()
    except OSError:
        current_boot_id = ""
    previous_boot_id = str(state.get("boot_id", "") or "")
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

    # A changed boot ID proves the operating system restarted, regardless of
    # the interval between checks or the configured boot-grace period.
    if previous_boot_id and current_boot_id and current_boot_id != previous_boot_id:
        log("Detected a system reboot (boot ID changed); preserving outage and reboot-attempt counters.")

    # Reboot requests are transient: set only in the same execution that has
    # just observed a failed target ping. Never replay a saved request later.
    status = "ok"
    request_reboot = False

    if not enabled:
        status = "disabled"
    elif not target:
        status = "not_configured"
        if previous_status != "not_configured":
            log("Watchdog not configured; choose a target and enable the watchdog before monitoring can begin.")
        fails = 0
        outage_started_at = None
    elif uptime < min_uptime:
        status = "boot_grace"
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
            if reboot_attempts:
                log("Target reachable again; resetting reboot-attempt counter (was {}).".format(reboot_attempts))
            reboot_attempts = 0
            outage_started_at = None
        else:
            if not outage_started_at:
                outage_started_at = now
            fails += 1
            status = "degraded"
            record_history("failure", target, fails, now)
            log("Ping to {} failed ({}/{}).".format(target, fails, max_fails))
            if fails >= max_fails:
                if reboot_attempts >= MAX_REBOOT_ATTEMPTS:
                    status = "reboot_limit_reached"
                    if previous_status != status:
                        log("Reboot limit reached ({} attempts). No more reboots will be requested until the target responds.".format(MAX_REBOOT_ATTEMPTS))
                else:
                    idle, player_status = player_is_idle()
                    if idle:
                        status = "rebooting"
                        request_reboot = True
                        reboot_attempts += 1
                        record_history("reboot_requested", target, fails, now)
                        log("Failure threshold reached; requesting FPP-managed reboot attempt {}/{}.".format(reboot_attempts, MAX_REBOOT_ATTEMPTS))
                    else:
                        status = "deferred_playing" if player_status != "unknown" else "playback_status_unavailable"
                        if previous_status != status:
                            if player_status == "unknown":
                                log("Reboot deferred: unable to confirm that the player is idle. No reboot will be requested.")
                            else:
                                log("Reboot deferred: FPP player status is '{}'. The show will not be interrupted.".format(player_status))

    if request_reboot:
        # The shell wrapper rechecks playback status immediately before asking
        # FPP to reboot. Persist this timestamp and attempt count across boots.
        last_reboot_request = now

    state = {
        "status": status,
        "fails": fails,
        "uptime": uptime,
        "last_run": now,
        "last_reboot_request": last_reboot_request,
        "boot_id": current_boot_id or previous_boot_id,
        "reboot_attempts": reboot_attempts,
        "outage_started_at": outage_started_at
    }
    write_state(state)
    publish_status(status, fails, uptime, now, last_reboot_request, target)

    return 10 if request_reboot else 0


if __name__ == "__main__":
    sys.exit(main())
