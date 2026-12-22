<?php
/*
 * Plugin-specific API endpoints.
 * FPP registers these under /api/plugin/fpp-net-watchdog/.
 */

function getEndpointsfppnetwatchdog() {
    return array(
        array(
            'method' => 'POST',
            'endpoint' => 'run-check',
            'callback' => 'fppnetwatchdogRunCheck'
        ),
        array(
            'method' => 'POST',
            'endpoint' => 'clear-log',
            'callback' => 'fppnetwatchdogClearLog'
        )
    );
}

/**
 * Run the same watchdog entry point used by cron. If the configured
 * failure threshold is met, the wrapper requests recovery through
 * FPP's rebootFlag setting.
 */
function fppnetwatchdogRunCheck() {
    global $settings;

    $pluginDir = __DIR__;
    $script = $pluginDir . '/scripts/net-watchdog.sh';
    if (!is_file($script)) {
        return json(array('success' => false, 'message' => 'Watchdog script was not found.'));
    }

    $output = array();
    $exitCode = 0;
    exec('/bin/bash ' . escapeshellarg($script) . ' 2>&1', $output, $exitCode);

    $mediaDir = dirname($settings['configDirectory']);
    $stateFile = $mediaDir . '/plugindata/fpp-net-watchdog/state.json';
    $state = array();
    if (is_file($stateFile)) {
        $decoded = json_decode(file_get_contents($stateFile), true);
        if (is_array($decoded)) {
            $state = $decoded;
        }
    }

    return json(array(
        'success' => ($exitCode === 0),
        'message' => ($exitCode === 0) ? 'Watchdog check completed.' : 'Watchdog script returned an error.',
        'state' => $state,
        'output' => implode("\n", $output)
    ));
}

/** Clear only this plugin's managed log file. */
function fppnetwatchdogClearLog() {
    global $settings;

    $logFile = $settings['logDirectory'] . '/plugin-fpp-net-watchdog.log';
    if (file_exists($logFile) && !is_writable($logFile)) {
        return json(array('success' => false, 'message' => 'The watchdog log is not writable by the FPP web process.'));
    }

    if (file_put_contents($logFile, '') === false) {
        return json(array('success' => false, 'message' => 'Unable to clear the watchdog log.'));
    }

    return json(array('success' => true, 'message' => 'Watchdog log cleared.'));
}
