<?php
$pluginName = isset($plugin) ? $plugin : (isset($pluginName) ? $pluginName : basename(__DIR__));
$pluginConfigFile = $settings['configDirectory'] . "/plugin." . $pluginName;
$logFile = "/home/fpp/media/logs/net-watchdog.log";
$stateFile = "/tmp/net_watchdog_fails";
$scriptPath = "/home/fpp/media/plugins/" . $pluginName . "/scripts/net-watchdog.sh";

$message = "";

if (isset($_POST['save_settings'])) {
    $enabled = isset($_POST['ENABLED']) ? "1" : "0";
    $target_ip = trim($_POST['TARGET_IP']);
    if (!filter_var($target_ip, FILTER_VALIDATE_IP) && !preg_match('/^[a-zA-Z0-9.-]+$/', $target_ip)) {
        $target_ip = "192.168.153.62";
    }
    $max_fails = max(2, min(60, intval($_POST['MAX_FAILS'])));
    $min_uptime = max(60, min(3600, intval($_POST['MIN_UPTIME'])));

    $cfg  = "ENABLED=\"" . $enabled . "\"\n";
    $cfg .= "TARGET_IP=\"" . $target_ip . "\"\n";
    $cfg .= "MAX_FAILS=\"" . $max_fails . "\"\n";
    $cfg .= "MIN_UPTIME=\"" . $min_uptime . "\"\n";

    file_put_contents($pluginConfigFile, $cfg);
    $message = "Watchdog settings saved.";
} elseif (isset($_POST['run_now'])) {
    if (file_exists($scriptPath)) {
        shell_exec(escapeshellcmd($scriptPath) . " >/dev/null 2>&1");
        $message = "Watchdog check executed manually.";
    }
} elseif (isset($_POST['clear_log'])) {
    if (file_exists($logFile)) {
        file_put_contents($logFile, "");
        $message = "Watchdog log cleared.";
    }
}

$pluginSettings = array();
if (file_exists($pluginConfigFile)) {
    $pluginSettings = parse_ini_file($pluginConfigFile);
}

$enabled = isset($pluginSettings['ENABLED']) ? $pluginSettings['ENABLED'] : "1";
$target_ip = isset($pluginSettings['TARGET_IP']) ? $pluginSettings['TARGET_IP'] : "192.168.153.62";
$max_fails = isset($pluginSettings['MAX_FAILS']) ? $pluginSettings['MAX_FAILS'] : "3";
$min_uptime = isset($pluginSettings['MIN_UPTIME']) ? $pluginSettings['MIN_UPTIME'] : "300";

$currentFails = file_exists($stateFile) ? trim(file_get_contents($stateFile)) : "0";
$logContent = file_exists($logFile) ? file_get_contents($logFile) : "No log entries yet.";
if (strlen($logContent) > 8000) {
    $logContent = substr($logContent, -8000);
}
?>

<div id="global" class="settings">
  <fieldset>
    <legend>Network &amp; MQTT Watchdog Settings</legend>

    <?php if ($message !== ""): ?>
      <div class="alert alert-success" style="margin-bottom: 12px; padding: 8px 12px; background: #d1fae5; color: #065f46; border-radius: 4px;">
        <?php echo htmlspecialchars($message); ?>
      </div>
    <?php endif; ?>

    <form method="post" action="">
      <table class="tblSchedule" style="width: 100%; max-width: 650px;">
        <tr>
          <td style="width: 220px;"><b>Enable Watchdog:</b></td>
          <td>
            <input type="checkbox" name="ENABLED" value="1" <?php echo ($enabled == "1") ? "checked" : ""; ?>>
            <span>Run ping &amp; MQTT heartbeat checks every minute</span>
          </td>
        </tr>
        <tr>
          <td><b>Target IP / Host:</b></td>
          <td>
            <input type="text" name="TARGET_IP" value="<?php echo htmlspecialchars($target_ip); ?>" size="24">
            <small style="display:block; color:#666;">Gateway, router, or main FPP player IP to monitor.</small>
          </td>
        </tr>
        <tr>
          <td><b>Max Consecutive Failures:</b></td>
          <td>
            <input type="number" name="MAX_FAILS" value="<?php echo htmlspecialchars($max_fails); ?>" min="2" max="60" style="width: 80px;">
            <small style="display:block; color:#666;">Restarts networking at (Max - 1), reboots at Max (minimum 2).</small>
          </td>
        </tr>
        <tr>
          <td><b>Boot Grace Period (seconds):</b></td>
          <td>
            <input type="number" name="MIN_UPTIME" value="<?php echo htmlspecialchars($min_uptime); ?>" min="60" max="3600" style="width: 80px;">
            <small style="display:block; color:#666;">Minimum uptime after boot before reboots are permitted (default 300s).</small>
          </td>
        </tr>
        <tr>
          <td><b>Current Consecutive Fails:</b></td>
          <td><b><?php echo htmlspecialchars($currentFails); ?></b> / <?php echo htmlspecialchars($max_fails); ?></td>
        </tr>
        <tr>
          <td><b>MQTT Status Topic:</b></td>
          <td><code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code> <small>(uses FPP MQTT settings)</small></td>
        </tr>
      </table>

      <div style="margin-top: 12px;">
        <input type="submit" name="save_settings" value="Save Settings" class="buttons btn-success">
        <input type="submit" name="run_now" value="Run Check Now" class="buttons">
        <input type="submit" name="clear_log" value="Clear Log" class="buttons">
      </div>
    </form>
  </fieldset>

  <fieldset style="margin-top: 16px;">
    <legend>Watchdog Log (<code>/home/fpp/media/logs/net-watchdog.log</code>)</legend>
    <pre style="background: #111827; color: #f3f4f6; padding: 10px; border-radius: 4px; max-height: 280px; overflow-y: auto; font-size: 12px;"><?php echo htmlspecialchars($logContent); ?></pre>
  </fieldset>
</div>
