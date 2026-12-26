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
        ),
        array(
            'method' => 'POST',
            'endpoint' => 'clear-history',
            'callback' => 'fppnetwatchdogClearHistory'
        )
    );
}

/**
 * Run an isolated manual reachability check. It never changes watchdog
 * counters or requests recovery.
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
    exec('MANUAL_CHECK=1 /bin/bash ' . escapeshellarg($script) . ' 2>&1', $output, $exitCode);
    $manualResult = json_decode(implode("\n", $output), true);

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
        'message' => ($exitCode === 0 && is_array($manualResult))
            ? ($manualResult['message'] ?? 'Manual check completed.')
            : 'Manual check failed to run.',
        'manual_result' => is_array($manualResult) ? $manualResult : null,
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


/** Clear only the structured failure/recovery history. */
function fppnetwatchdogClearHistory() {
    global $settings;

    $mediaDir = dirname($settings['configDirectory']);
    $historyFile = $mediaDir . '/plugindata/fpp-net-watchdog/history.json';
    $lockFile = $historyFile . '.lock';
    $lockHandle = fopen($lockFile, 'c');
    if ($lockHandle === false || !flock($lockHandle, LOCK_EX)) {
        if (is_resource($lockHandle)) {
            fclose($lockHandle);
        }
        return json(array('success' => false, 'message' => 'Unable to lock watchdog history.'));
    }

    $success = file_put_contents($historyFile, "[]\n") !== false;
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);

    return json(array(
        'success' => $success,
        'message' => $success ? 'Failure history cleared.' : 'Unable to clear failure history.'
    ));
}
