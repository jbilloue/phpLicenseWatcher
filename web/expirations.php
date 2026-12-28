<?php

require_once __DIR__ . "/../code/common.php";

db_connect($db);
$servers = db_get_servers($db, array('id', 'label'), array(), "label");
$db->close();

$labels = array_column($servers, 'label', 'id');
$list = array();
foreach (read_expiration_cache() as $server_id => $features) {
    if (!isset($labels[$server_id])) continue;  // Removed or inactive server.
    foreach ($features as $feature => $entries) {
        foreach ($entries as $entry) {
            $list[] = array($entry[0], $labels[$server_id], (string) $feature, $entry[1]);
        }
    }
}

// Closest dates first, permanent licenses last.
usort($list, fn($a, $b) => array($a[0], $a[1], $a[2]) <=> array($b[0], $b[1], $b[2]));

$rows = "";
foreach ($list as list($date, $server, $feature, $number)) {
    $rows .= "<tr class='group'><td>" . expiration_html($date) . "</td><td>" . h($server) . "</td><td>" . h($feature) . "</td><td>" . h($number) . "</td></tr>\n";
}

if ($rows === "") {
    $table = get_alert_html("Aucune date d'expiration collectée. Elles sont enregistrées par <code>license_util.php</code> dans <code>\$cache_dir</code>.");
} else {
    $table = "<div class='table-wrap'><table id='expirations'>\n<tr><th>Expire le</th><th>Serveur</th><th>Fonctionnalité</th><th>Licences</th></tr>\n{$rows}</table></div>";
}

print_header();
print <<<HTML
<div class='toolbar'>
    <h1>Expirations</h1>
    <label>Filtrer <input type='search' data-filter='#expirations' placeholder='fonctionnalité, serveur, date'></label>
</div>
{$table}
HTML;
print_footer();
