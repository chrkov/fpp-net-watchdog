<div class="container-fluid px-0">
    <fieldset class="border rounded p-3 mb-3">
        <legend class="float-none w-auto px-2">FPP Network Watchdog Help</legend>
        <p>This plugin checks a configured network target once per minute when the watchdog is enabled. MQTT status reporting can be enabled or disabled independently in the plugin settings.</p>
        <h5>Recovery sequence</h5>
        <ol>
            <li>Wait for the configured boot grace period.</li>
            <li>Ping the configured target and track consecutive failures.</li>
            <li>When the failure threshold is reached, query FPP's playback status. Recovery proceeds only when FPP reports that the player is exactly <code>idle</code>; active playback or an unavailable status endpoint prevents a reboot.</li>
            <li>Immediately before rebooting, check playback status again. If the player is no longer confirmed idle, cancel the reboot.</li>
            <li>Set FPP's <code>rebootFlag</code> and call FPP's <code>POST /api/system/reboot</code> endpoint to request the operating-system reboot.</li>
        </ol>
        <p>Recovery is limited to three reboot attempts per outage. The attempt counter survives system reboots and resets after the configured target responds to a ping. The plugin does not restart NetworkManager, networking, or fppd directly; it requests the reboot through FPP's supported API.</p>
        <p>A fresh installation has no default target and the watchdog is disabled. Select or enter a target and explicitly enable the watchdog before checks or recovery can occur.</p>
        <p><strong>Run Check Now</strong> performs an independent reachability test. It records a separate manual result but does not change scheduled failure counters, reset an outage, or request a reboot.</p>
    </fieldset>
    <fieldset class="border rounded p-3">
        <legend class="float-none w-auto px-2">MQTT Status</legend>
        <p>When MQTT reporting is enabled, messages are published with the retain flag to:</p>
        <p><code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code></p>
        <p>The topic is <code>[MQTTPrefix/]falcon/player/&lt;HostName&gt;/watchdog/status</code>. If FPP has no MQTT prefix configured, the topic is <code>falcon/player/&lt;HostName&gt;/watchdog/status</code>; the hostname is retained so each player has its own topic. Uninstall clears the retained status from this same topic.</p>
        <p>The JSON payload contains <code>status</code>, <code>fails</code>, <code>last_run</code>, <code>last_reboot_request</code>, and <code>target_ip</code> (the configured ping target; an empty string if no target is configured). It does not include uptime.</p>
        <p>The plugin reads only FPP's MQTT topic prefix and player hostname to build the topic. FPP itself manages the broker host, port, credentials, authentication, and TLS settings; the plugin does not read or store broker credentials.</p>
    </fieldset>
    <fieldset class="border rounded p-3 mt-3">
        <legend class="float-none w-auto px-2">Project Information</legend>
        <p>Developed by chrkov.</p>
        <p><a href="https://github.com/chrkov/fpp-net-watchdog" target="_blank" rel="noopener">Git repository</a></p>
        <p><a href="https://github.com/chrkov/fpp-net-watchdog/issues" target="_blank" rel="noopener">Report a bug</a></p>
    </fieldset>
</div>
