<?php
$pluginName = !empty($plugin) ? $plugin : 'fpp-net-watchdog';
$mediaDir = dirname(__DIR__, 2);
$stateFile = $mediaDir . '/plugindata/' . $pluginName . '/state.json';
$logFile = $settings['logDirectory'] . '/plugin-' . $pluginName . '.log';

// Read the saved enable setting so the UI reflects Disabled immediately,
// even before the next once-per-minute watchdog run updates state.json.
$pluginConfigDir = $settings['configDirectory'] ?? ($mediaDir . '/config');
$pluginConfigFile = rtrim($pluginConfigDir, '/') . '/plugin.' . $pluginName;
$watchdogEnabled = false;
$watchdogTargetConfigured = false;
if (is_readable($pluginConfigFile)) {
    $pluginConfigLines = file($pluginConfigFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($pluginConfigLines as $configLine) {
        if (preg_match('/^\s*ENABLED\s*=\s*"?([01])"?\s*$/', $configLine, $matches)) {
            $watchdogEnabled = ($matches[1] === '1');
        } elseif (preg_match('/^\s*TARGET_IP\s*=\s*"?([^"]*)"?\s*$/', $configLine, $matches)) {
            $watchdogTargetConfigured = (trim($matches[1]) !== '' && trim($matches[1]) !== '');
        }
    }
}

$watchdogState = array();
if (file_exists($stateFile)) {
    $decoded = json_decode(file_get_contents($stateFile), true);
    if (is_array($decoded)) {
        $watchdogState = $decoded;
    }
}

// Format the stored ISO-8601 timestamp for the status page only.
// Keep the original value in state.json and MQTT unchanged.
$lastCheckRaw = (string)($watchdogState['last_run'] ?? '');
if (!$watchdogEnabled) {
    $watchdogState['status'] = 'disabled';
} elseif (!$watchdogTargetConfigured) {
    $watchdogState['status'] = 'not_configured';
}
$lastCheckDisplay = 'Not yet run';
if ($lastCheckRaw !== '') {
    try {
        $lastCheckDate = new DateTimeImmutable($lastCheckRaw);
        $lastCheckDisplay = $lastCheckDate->format('M j, Y \\a\\t g:i:s A');
    } catch (Exception $e) {
        // Show the original value if an older or unexpected timestamp cannot be parsed.
        $lastCheckDisplay = $lastCheckRaw;
    }
}

$historyFile = $mediaDir . '/plugindata/' . $pluginName . '/history.json';
$watchdogHistory = array();
if (file_exists($historyFile)) {
    $decodedHistory = json_decode(file_get_contents($historyFile), true);
    if (is_array($decodedHistory)) {
        $watchdogHistory = array_reverse(array_slice($decodedHistory, -100));
    }
}

$logContent = 'No watchdog log entries yet.';
if (file_exists($logFile)) {
    $logContent = file_get_contents($logFile);
    if (strlen($logContent) > 8000) {
        $logContent = substr($logContent, -8000);
    }
}
?>

<div class="container-fluid px-0">
    <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">FPP Network Watchdog Settings</legend>
        <div class="mb-3">
            <label class="form-label" for="ENABLED">Enable Watchdog</label>
            <?php PrintSettingCheckbox('Enable Watchdog', 'ENABLED', 0, 0, '1', '0', $pluginName, '', 0, ''); ?>
            <div class="form-text">Run network status checks once per minute.</div>
            <div class="form-text text-warning">Important: Recovery can reboot this player. It will never request a reboot while FPP reports that playback is active, or when playback status cannot be confirmed. It stops after 3 reboot attempts and will not try again until the target responds.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="ENABLE_MQTT">Enable MQTT Reporting</label>
            <?php PrintSettingCheckbox('Enable MQTT Reporting', 'ENABLE_MQTT', 0, 0, '1', '0', $pluginName, '', 0, ''); ?>
            <div class="form-text">Publish retained watchdog status messages to the MQTT broker configured in FPP.</div>
            <div class="form-text">When disabled, watchdog checks and FPP-managed recovery continue normally; only MQTT publishing is skipped.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="DEBUG_LOGGING">Debug Logging</label>
            <?php PrintSettingCheckbox('Debug Logging', 'DEBUG_LOGGING', 0, 0, '1', '0', $pluginName, '', 0, ''); ?>
            <div class="form-text">When enabled, record diagnostic details and successful MQTT publish messages. Errors and warnings are always logged.</div>
        </div>
        <?php
        // Discover IPv4 default gateways and identify DHCP-provided routes.
        $detectedGateways = array();
        $routeLines = array();
        exec('ip -4 route show default 2>/dev/null', $routeLines);
        foreach ($routeLines as $routeLine) {
            if (preg_match('/(?:^|\s)via\s+(\\d{1,3}(?:\\.\\d{1,3}){3})(?:\s|$)/', $routeLine, $gatewayMatch)) {
                $gatewayIp = $gatewayMatch[1];
                if (filter_var($gatewayIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $interface = 'unknown';
                    $routeType = 'Static';
                    if (preg_match('/(?:^|\s)dev\s+(\\S+)/', $routeLine, $interfaceMatch)) $interface = $interfaceMatch[1];
                    if (preg_match('/(?:^|\s)proto\s+(\\S+)/', $routeLine, $protocolMatch) && strtolower($protocolMatch[1]) === 'dhcp') $routeType = 'DHCP';
                    $detectedGateways[$gatewayIp] = $gatewayIp . ' (' . $interface . ' - ' . $routeType . ')';
                }
            }
        }
        ?>
        <div class="mb-3">
            <label class="form-label" for="TARGET_IP_SELECT">Target IP / Host</label>
            <select class="form-select mb-2" id="TARGET_IP_SELECT" style="width: auto; max-width: 100%;">
                <?php if (empty($detectedGateways)) { ?>
                    <option value="" disabled>No active default gateways detected</option>
                <?php } else { foreach ($detectedGateways as $gatewayIp => $gatewayLabel) { ?>
                    <option value="<?php echo htmlspecialchars($gatewayIp, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($gatewayLabel, ENT_QUOTES, 'UTF-8'); ?></option>
                <?php } } ?>
                <option value="__custom__">Custom IP / Host...</option>
            </select>
            <div id="watchdogCustomTarget" class="mt-2">
                <?php PrintSettingTextSaved('TARGET_IP', 0, 0, 253, 32, $pluginName, '', '', '', 'text', array('regex' => '^[A-Za-z0-9][A-Za-z0-9.:-]*$|^[0-9A-Fa-f:]+$', 'regexDesc' => 'Enter an IP address or hostname using letters, numbers, dots and hyphens.')); ?>
            </div>
            <div class="form-text">No target is preselected. Choose a detected default gateway or enter a custom IP address/hostname, then explicitly enable the watchdog. The player cannot be rebooted until both steps are completed.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="MAX_FAILS">Max Consecutive Failures</label>
            <?php PrintSettingTextSaved('MAX_FAILS', 0, 0, 60, 2, $pluginName, '3', '', '', 'number', array('step' => 1)); ?>
            <div class="form-text">FPP-managed reboot is requested when this many checks fail (2–60).</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="MIN_UPTIME">Boot Grace Period (seconds)</label>
            <?php PrintSettingTextSaved('MIN_UPTIME', 0, 0, 3600, 60, $pluginName, '300', '', '', 'number', array('step' => 1)); ?>
            <div class="form-text">Wait this long after boot before a reboot can be requested (60–3600 seconds).</div>
        </div>
        <p class="text-body-secondary mb-0">Settings save automatically when changed.</p>
    </fieldset>

    <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">Current Watchdog Status</legend>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <tbody>
                    <tr><th scope="row">Status</th><td><?php echo htmlspecialchars((string)($watchdogState['status'] ?? 'Waiting for first check')); ?></td></tr>
                    <tr><th scope="row">Consecutive Failures</th><td><?php echo htmlspecialchars((string)($watchdogState['fails'] ?? '0')); ?></td></tr>
                    <tr><th scope="row">Last Check</th><td><?php if ($lastCheckRaw !== '' && isset($lastCheckDate)) { ?><time datetime="<?php echo htmlspecialchars($lastCheckRaw, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($lastCheckDisplay, ENT_QUOTES, 'UTF-8'); ?></time><?php } else { echo htmlspecialchars($lastCheckDisplay, ENT_QUOTES, 'UTF-8'); } ?></td></tr>
                    <tr><th scope="row">MQTT Topic</th><td><code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code></td></tr>
                </tbody>
            </table>
        </div>
    </fieldset>

    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">Watchdog Actions</legend>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-primary" id="watchdogRunCheck">Run Check Now</button>
            <button type="button" class="btn btn-outline-secondary" id="watchdogClearLog">Clear Log</button>
        </div>
        <div id="watchdogActionMessage" class="small mt-2" role="status" aria-live="polite"></div>
        <div class="form-text">Run Check Now performs an independent reachability test. It does not change the watchdog failure counter, reset an outage, or request a reboot. Its result is recorded separately in the event history. Clear Log only clears this plugin's log.</div>
    </fieldset>

    <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">Previous Failures &amp; Recoveries</legend>
        <div class="d-flex flex-wrap gap-2 mb-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="watchdogClearHistory">Clear History</button>
            <span class="form-text align-self-center">Most recent 100 events are retained.</span>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-striped align-middle mb-0">
                <thead><tr><th>When</th><th>Event</th><th>Target</th><th>Failures</th><th>Duration</th></tr></thead>
                <tbody>
                    <?php if (empty($watchdogHistory)) { ?>
                        <tr><td colspan="5" class="text-body-secondary">No previous failures or recoveries recorded.</td></tr>
                    <?php } else { foreach ($watchdogHistory as $event) {
                        $eventTime = (string)($event['timestamp'] ?? '');
                        $eventDisplay = $eventTime;
                        try {
                            if ($eventTime !== '') {
                                $eventDisplay = (new DateTimeImmutable($eventTime))->format('M j, Y g:i:s A');
                            }
                        } catch (Exception $e) {
                            // Keep the stored timestamp if it cannot be parsed.
                        }
                        $eventType = (string)($event['type'] ?? 'event');
                        $eventLabels = array('failure' => 'Ping failure', 'recovery' => 'Recovered', 'reboot_requested' => 'Reboot requested', 'manual_success' => 'Manual check: reachable', 'manual_failure' => 'Manual check: unreachable');
                        $duration = isset($event['duration_seconds']) ? (int)$event['duration_seconds'] : null;
                        $durationText = '';
                        if ($duration !== null) {
                            $hours = intdiv($duration, 3600);
                            $minutes = intdiv($duration % 3600, 60);
                            $durationText = $hours ? ($hours . 'h ' . $minutes . 'm') : ($minutes ? ($minutes . 'm') : ($duration . 's'));
                        }
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($eventDisplay, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($eventLabels[$eventType] ?? $eventType, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)($event['target'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars((string)($event['fails'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($durationText, ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php } } ?>
                </tbody>
            </table>
        </div>
    </fieldset>

    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">Watchdog Log</legend>
        <pre id="watchdogLog" class="bg-body-tertiary border rounded p-2 small text-body" style="max-height: 18rem; overflow-y: auto; white-space: pre-wrap;"><?php echo htmlspecialchars($logContent); ?></pre>
        <div class="form-text">FPP manages rotation of plugin-fpp-net-watchdog.log.</div>
    </fieldset>
</div>

<script>
(function () {
    // Keep the saved/displayed values within the same bounds enforced by
    // scripts/net-watchdog.sh. Normalize before FPP's setting-save handlers run.
    [
        { id: 'MAX_FAILS', min: 2, max: 60 },
        { id: 'MIN_UPTIME', min: 60, max: 3600 }
    ].forEach(function (rule) {
        const field = document.getElementById(rule.id);
        if (!field) return;

        field.min = String(rule.min);
        field.max = String(rule.max);
        field.step = '1';

        function normalizeAndSave() {
            if (field.value.trim() === '') return;
            const parsed = Number(field.value);
            if (!Number.isFinite(parsed)) return;

            const normalized = Math.min(rule.max, Math.max(rule.min, Math.round(parsed)));
            if (String(normalized) !== field.value) {
                field.value = String(normalized);
                field.dispatchEvent(new Event('input', { bubbles: true }));
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // Capture phase ensures FPP's own autosave listeners see the bounded value.
        field.addEventListener('change', normalizeAndSave, true);
        field.addEventListener('blur', normalizeAndSave, true);
    });

    const targetSelect = document.getElementById('TARGET_IP_SELECT');
    const customTarget = document.getElementById('watchdogCustomTarget');
    const targetInput = customTarget ? customTarget.querySelector('input') : null;
    if (targetSelect && targetInput && customTarget) {
        const savedTarget = targetInput.value.trim();
        const gatewayOption = Array.from(targetSelect.options).find(option => option.value !== '__custom__' && option.value === savedTarget);
        function updateTargetSelection(saveSelection) {
            const useCustom = targetSelect.value === '__custom__';
            customTarget.style.display = useCustom ? '' : 'none';
            // Only write/dispatch setting events after an explicit user selection.
            // Page-load initialization must not trigger FPP's "setting saved" popup.
            if (saveSelection && !useCustom) {
                targetInput.value = targetSelect.value;
                targetInput.dispatchEvent(new Event('input', { bubbles: true }));
                targetInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        targetSelect.value = gatewayOption ? savedTarget : '__custom__';
        updateTargetSelection(false);
        targetSelect.addEventListener('change', function () {
            updateTargetSelection(true);
        });
    }

    const message = document.getElementById('watchdogActionMessage');
    const runButton = document.getElementById('watchdogRunCheck');
    const clearButton = document.getElementById('watchdogClearLog');
    const clearHistoryButton = document.getElementById('watchdogClearHistory');
    const logView = document.getElementById('watchdogLog');
    const apiBase = window.location.origin + '/api/plugin/fpp-net-watchdog/';

    async function postAction(action) {
        message.textContent = 'Working...';
        runButton.disabled = true;
        clearButton.disabled = true;
        if (clearHistoryButton) clearHistoryButton.disabled = true;
        try {
            const response = await fetch(apiBase + action, {
                method: 'POST',
                headers: { 'Accept': 'application/json' }
            });
            const data = await response.json();
            if (!response.ok || data.success !== true) {
                throw new Error(data.message || 'The request failed.');
            }
            message.textContent = data.message || 'Completed.';
            if (action === 'clear-history') {
                window.setTimeout(function () { window.location.reload(); }, 1200);
            } else if (action === 'clear-log') {
                logView.textContent = 'No watchdog log entries yet.';
            } else {
                window.setTimeout(function () { window.location.reload(); }, 1200);
            }
        } catch (error) {
            message.textContent = 'Error: ' + error.message;
        } finally {
            runButton.disabled = false;
            clearButton.disabled = false;
            if (clearHistoryButton) clearHistoryButton.disabled = false;
        }
    }

    runButton.addEventListener('click', function () {
        postAction('run-check');
    });

    if (clearHistoryButton) {
        clearHistoryButton.addEventListener('click', function () {
            if (window.confirm('Clear the watchdog failure and recovery history?')) {
                postAction('clear-history');
            }
        });
    }

    clearButton.addEventListener('click', function () {
        if (window.confirm('Clear the Network Watchdog log?')) {
            postAction('clear-log');
        }
    });
})();
</script>
