<?php
require_once __DIR__ . "/../code/common.php";

// URL arg check -- only numeric chars are allowed in $_GET['license']
// Halt immediately if arg check fails.
$license_id = positive_int(input_string($_GET, 'license'));
if ($license_id === null) deny_request(400, "Invalid license.");

// Retrieve license details by license ID
db_connect($db);
$license = db_get_license_params($db, $license_id);
$db->close();

$feature = h($license['feature_label'] ?? $license['feature_name']);
$server_name = h($license['server_name']);
$server_label = "(" . h($license['server_label']) . ")";
$interval = h($collection_interval ?? "");

// Print view
$charts = "";
foreach (array("day" => "Aujourd'hui", "week" => "7 derniers jours", "month" => "30 derniers jours", "year" => "12 derniers mois", "yearly" => "Par année") as $range => $title) {
    $charts .= "<section class='panel'><h2>{$title}</h2><div class='chart tall'><canvas id='chart_{$range}' data-license='{$license_id}' data-range='{$range}' role='img' aria-label='Courbe : {$title}'></canvas></div></section>\n";
}

$version = UI_VERSION;
$base = h(app_base());
print_header();
print <<<HTML
<h1>Courbes d'utilisation</h1>
<p class="large-text"><span class="bold-text">Fonctionnalité :</span> {$feature}<br>
<span class="bold-text">Serveur :</span> {$server_name} {$server_label}</p>
<p>Données collectées toutes les {$interval} minutes.  Voir aussi la <a href="overview_detail.php?license={$license_id}&amp;days=365">carte de chaleur</a> heure par heure.</p>
{$charts}
<script src='{$base}/assets/vendor/chart.umd.min.js'></script>
<script src='{$base}/assets/js/charts.js?v={$version}'></script>
HTML;
print_footer();
?>
