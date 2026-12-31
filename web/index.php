<?php

require_once __DIR__ . "/../code/common.php";

// Retrieve server list and the latest collected figures.
db_connect($db);
$servers = db_get_servers($db, array(), array(), "label");
$features = db_get_live_features($db);
$db->close();

$expirations = read_expiration_cache();
$stale_after = stale_delay();

// Problems first.
$severity = array("down" => 0, "vendor" => 1, "stale" => 2, "unknown" => 3, "up" => 4);
usort($servers, fn($a, $b) => $severity[server_state($a['status'], $a['last_updated'], $stale_after)[0]]
    <=> $severity[server_state($b['status'], $b['last_updated'], $stale_after)[0]]);

// Server cards and state counters.
$cards = "";
$counts = array();
$labels = array();
$not_polled = count($servers) > 0;
foreach ($servers as $server) {
    list($state, $state_label) = server_state($server['status'], $server['last_updated'], $stale_after);
    if (!empty($server['status'])) $not_polled = false;
    $counts[$state] = ($counts[$state] ?? 0) + 1;
    $labels[$state] = $state_label;

    $id = (int) $server['id'];
    $label = h($server['label']);
    $icon = status_icon($state);
    $names = format_server_names($server['name']);
    $version = h($server['version']);
    $version = $version === "" ? "" : " · {$version}";
    $updated = empty($server['status']) ? "" : "Vu le " . h(format_datetime($server['last_updated']));
    $links = in_array($server['status'], array(SERVER_UP, SERVER_VENDOR_DOWN), true)
        ? "<p><a href='details.php?listing=0&amp;server={$id}' aria-label='utilisateurs de {$label}'>Utilisateurs</a> · <a href='details.php?listing=1&amp;server={$id}' aria-label='expirations de {$label}'>Expirations</a></p>"
        : "";

    $button = "<button type='button' class='btn poll' data-server='{$id}' aria-label='interroger {$label}'>Interroger</button>";

    $cards .= <<<HTML
    <section class='server-card {$state}'>
        {$icon}
        <div>
            <h3>{$label}</h3>
            <span class='status status-{$state}'>{$state_label}</span>
            <p>{$names}{$version}</p>
            <p>{$updated}</p>
            {$links}
            <p>{$button} <span class='muted poll-result' data-server='{$id}' role='status'></span></p>
        </div>
    </section>

    HTML;
}

$summary = "";
foreach (array("down", "vendor", "stale", "unknown", "up") as $state) {
    if (empty($counts[$state])) continue;
    $icon = status_icon($state);
    $label = h($labels[$state]);
    $summary .= "<span class='status status-{$state}'>{$icon}{$counts[$state]} · {$label}</span>";
}

// Feature rows.
$rows = "";
foreach ($features as $feature) {
    list($state, $state_label) = server_state($feature['status'], $feature['last_updated'], $stale_after);
    $icon = status_icon($state);
    $server_label = h($feature['server_label']);
    $name = h($feature['feature_label']);
    $title = h($feature['server_label'] . " · " . $feature['feature_label']);
    $license_id = (int) $feature['license_id'];
    $total = $feature['total'] === null ? null : (int) $feature['total'];
    // Figures of a server that is not up are unknown, whatever the database holds.
    $used = in_array($state, array("up", "vendor"), true) && $feature['used'] !== null ? (int) $feature['used'] : null;

    $bar = "";
    if ($used !== null && $total !== null && $total > 0) {
        $percent = min(100, (int) round(100 * $used / $total));
        $full = $used >= $total ? " full" : "";
        $bar = "<div class='bar{$full}' role='img' aria-label='{$percent} % utilisé'><span style='width:{$percent}%'></span></div>";
    }

    $numbers = ($used === null ? "—" : $used) . " / " . ($total === null ? "—" : $total);
    if ($used !== null && $total !== null && $total > 0 && $used >= $total) $numbers .= " · saturé";
    if (!$feature['is_tracked']) $numbers = "<span class='muted'>non suivie</span>";
    $expiry = expiration_html(earliest_expiration($expirations[$feature['server_id']][$feature['feature']] ?? array()));
    $offline = $state === "down" ? " offline" : "";
    $max = $total ?? 0;

    $rows .= <<<HTML
    <tr class='group selectable{$offline}' tabindex='0' data-license='{$license_id}' data-max='{$max}' data-title='{$title}'>
        <td><span class='status status-{$state}' title='{$state_label}'>{$icon}<span class='muted'>{$server_label}</span></span></td>
        <td>{$name}</td>
        <td>{$bar}</td>
        <td>{$numbers}</td>
        <td>{$expiry}</td>
    </tr>

    HTML;
}

if (count($servers) === 0) {
    $body = get_alert_html("Aucun serveur configuré. Ajoutez-en un dans <a href='admin/servers_admin.php'>Administration, Serveurs</a>.");
} else {
    $body = ($not_polled ? get_not_polled_notice() : "")
        . "<div class='summary'>{$summary}</div>\n<div class='servers'>\n{$cards}</div>\n";
}

if ($rows === "") {
    $table = "<p class='muted'>Aucune fonctionnalité collectée pour le moment.</p>";
} else {
    $table = <<<HTML
    <div class='table-wrap'>
    <table id='features'>
        <tr><th>Serveur</th><th>Fonctionnalité</th><th>Occupation</th><th>Utilisées</th><th>Expire le</th></tr>
        {$rows}
    </table>
    </div>
    HTML;
}

$refresh = empty($disable_autorefresh) ? 120 : 0;
$version = UI_VERSION;
$base = h(app_base());

csrf_token(); // session needed by the query buttons
print_header();
print <<<HTML
<div id='overview' data-refresh='{$refresh}'>
<h1>Vue d'ensemble</h1>
{$body}
<div class='toolbar'>
    <h2>Fonctionnalités</h2>
    <label>Filtrer <input type='search' data-filter='#features' placeholder='fonctionnalité ou serveur'></label>
</div>
{$table}
<section class='panel' id='chart-panel' hidden>
    <div class='toolbar'><h2 id='chart-title'></h2><a id='chart-link' href='usage.php'>Historique complet</a></div>
    <div class='chart'><canvas id='overview-chart' role='img' aria-label="Courbe d'utilisation sur 24 heures"></canvas></div>
</section>
</div>
<script src='{$base}/assets/vendor/chart.umd.min.js'></script>
<script src='{$base}/assets/js/charts.js?v={$version}'></script>
<script src='{$base}/assets/js/overview.js?v={$version}'></script>
HTML;
print_footer();
