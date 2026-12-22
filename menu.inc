<?php
$menuEntries = Array(
    Array(
        'text' => 'Network Watchdog',
        'type' => 'status',
        'page' => 'status.php',
        'wrap' => 1
    )
);

foreach ($menuEntries as $entry) {
    if ($entry['type'] == $menu) {
        printf("<li><a href='plugin.php?plugin=%s&page=%s'>%s</a></li>\n",
            $pluginName, $entry['page'], $entry['text']);
    }
}
?>
