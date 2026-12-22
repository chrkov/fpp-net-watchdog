<?php
$pluginName = !empty($plugin) ? $plugin : 'fpp-net-watchdog';
$mediaDir = dirname(__DIR__, 2);
$stateFile = $mediaDir . '/plugindata/' . $pluginName . '/state.json';
$logFile = $settings['logDirectory'] . '/plugin-' . $pluginName . '.log';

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
            <?php PrintSettingCheckbox('Enable Watchdog', 'ENABLED', 0, 0, '1', '0', $pluginName, '', 1, ''); ?>
            <div class="form-text">Run network and MQTT status checks once per minute.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="ENABLE_MQTT">Enable MQTT Reporting</label>
            <?php PrintSettingCheckbox('Enable MQTT Reporting', 'ENABLE_MQTT', 0, 0, '1', '0', $pluginName, '', 1, ''); ?>
            <div class="form-text">Publish retained watchdog status messages to the MQTT broker configured in FPP.</div>
            <div class="form-text">When disabled, watchdog checks and FPP-managed recovery continue normally; only MQTT publishing is skipped.</div>
        </div>
        <div class="mb-3">
            <label class="form-label" for="TARGET_IP">Target IP / Host</label>
            <?php PrintSettingTextSaved('TARGET_IP', 0, 0, 253, 32, $pluginName, '192.168.153.62', '', '', 'text', array('regex' => '^[A-Za-z0-9][A-Za-z0-9.:-]*$|^[0-9A-Fa-f:]+$', 'regexDesc' => 'Enter an IP address or hostname using letters, numbers, dots and hyphens.')); ?>
            <div class="form-text">Gateway, router, or another reliable network target.</div>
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
        <div class="form-text">Run Check Now performs the same check as the scheduled task. If the configured consecutive-failure threshold is reached, FPP recovery may be requested. Clear Log only clears this plugin's log.</div>
    </fieldset>

    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">Watchdog Log</legend>
        <pre id="watchdogLog" class="bg-body-tertiary border rounded p-2 small text-body" style="max-height: 18rem; overflow-y: auto; white-space: pre-wrap;"><?php echo htmlspecialchars($logContent); ?></pre>
        <div class="form-text">FPP manages rotation of plugin-fpp-net-watchdog.log.</div>
    </fieldset>
</div>

<script>
(function () {
    const message = document.getElementById('watchdogActionMessage');
    const runButton = document.getElementById('watchdogRunCheck');
    const clearButton = document.getElementById('watchdogClearLog');
    const logView = document.getElementById('watchdogLog');
    const apiBase = window.location.origin + '/api/plugin/fpp-net-watchdog/';

    async function postAction(action) {
        message.textContent = 'Working...';
        runButton.disabled = true;
        clearButton.disabled = true;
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
            if (action === 'clear-log') {
                logView.textContent = 'No watchdog log entries yet.';
            } else {
                window.setTimeout(function () { window.location.reload(); }, 1200);
            }
        } catch (error) {
            message.textContent = 'Error: ' + error.message;
        } finally {
            runButton.disabled = false;
            clearButton.disabled = false;
        }
    }

    runButton.addEventListener('click', function () {
        if (window.confirm('Run the watchdog check now? If the failure threshold is met, FPP may initiate a reboot.')) {
            postAction('run-check');
        }
    });

    clearButton.addEventListener('click', function () {
        if (window.confirm('Clear the Network Watchdog log?')) {
            postAction('clear-log');
        }
    });
})();
</script>
