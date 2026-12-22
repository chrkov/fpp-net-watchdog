<?php
$pluginName = isset($plugin) ? $plugin : 'fpp-net-watchdog';
$mediaDir = dirname($settings['configDirectory']);
$stateFile = $mediaDir . '/plugindata/' . $pluginName . '/state.json';
$logFile = $settings['logDirectory'] . '/plugin-' . $pluginName . '.log';

$watchdogState = array();
if (file_exists($stateFile)) {
    $decoded = json_decode(file_get_contents($stateFile), true);
    if (is_array($decoded)) {
        $watchdogState = $decoded;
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
        <legend class="float-none w-auto px-2">Network &amp; MQTT Watchdog Settings</legend>
        <div class="mb-3">
            <label class="form-label" for="ENABLED">Enable Watchdog</label>
            <?php PrintSettingCheckbox('Enable Watchdog', 'ENABLED', 0, 0, '1', '0', $pluginName, '', 1, 'Run network and MQTT status checks once per minute.'); ?>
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
                    <tr><th scope="row">Last Check</th><td><?php echo htmlspecialchars((string)($watchdogState['last_run'] ?? 'Not yet run')); ?></td></tr>
                    <tr><th scope="row">MQTT Topic</th><td><code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code></td></tr>
                </tbody>
            </table>
        </div>
    </fieldset>

    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">Watchdog Log</legend>
        <pre class="bg-body-tertiary border rounded p-2 small text-body" style="max-height: 18rem; overflow-y: auto; white-space: pre-wrap;"><?php echo htmlspecialchars($logContent); ?></pre>
        <div class="form-text">FPP manages rotation of plugin-fpp-net-watchdog.log.</div>
    </fieldset>
</div>
