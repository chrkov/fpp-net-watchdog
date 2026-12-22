<div class="container-fluid px-0">
    <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">Network &amp; MQTT Watchdog Help</legend>
        <p>This plugin checks a network target once per minute. MQTT status reporting can be enabled or disabled independently in the plugin settings.</p>
        <h5>Recovery sequence</h5>
        <ol>
            <li>Wait for the configured boot grace period.</li>
            <li>Ping the configured target.</li>
            <li>Clear the consecutive failure count when connectivity returns.</li>
            <li>After the configured number of consecutive failures, publish <code>rebooting</code> and set FPP's <code>rebootFlag</code>.</li>
        </ol>
        <p>The plugin does not restart NetworkManager, networking, fppd, or the operating system directly. FPP handles the reboot request.</p>
    </fieldset>
    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">MQTT Status</legend>
        <p>When MQTT reporting is enabled, messages are published with the retain flag to:</p>
        <p><code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code></p>
        <p>The JSON payload retains the fields <code>status</code>, <code>fails</code>, <code>uptime</code>, and <code>last_run</code>.</p>
        <p>Broker host, port, username, password, prefix, and player hostname are read from FPP's configured settings. Credentials are not stored in the plugin configuration or written to its log.</p>
    </fieldset>
    <fieldset class="border rounded p-3 mt-3">
        <legend class="float-none w-auto px-2">Project Information</legend>
        <p>Developed by chrkov.</p>
        <p><a href="https://github.com/chrkov/fpp-net-watchdog" target="_blank" rel="noopener">Git repository</a></p>
        <p><a href="https://github.com/chrkov/fpp-net-watchdog/issues" target="_blank" rel="noopener">Report a bug</a></p>
    </fieldset>
</div>
