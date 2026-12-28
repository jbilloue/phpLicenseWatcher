<?php
// Strongly inspired by https://developers.google.com/chart/interactive/docs/gallery/vegachart_examples?hl=ja
// select your own colour scheme: https://vega.github.io/vega/docs/schemes/
require_once __DIR__ . "/../code/common.php";

// URL arg check.  Halt immediately if either $_GET['license'] or $_GET['days'] is not all numeric.
$license_id = positive_int(input_string($_GET, 'license'));
$days = positive_int(input_string($_GET, 'days'));
if ($license_id === null || $days === null || $days > 3650) deny_request(400, "Invalid license or number of days.");

$sql = <<<SQL
SELECT `time`, `num_users`
FROM `usage`
WHERE `license_id` = ? AND DATE_SUB(NOW(), INTERVAL ? DAY) <= DATE(`time`)
GROUP BY `license_id`, `time`
ORDER BY `time` ASC
SQL;

db_connect($db);
// Get feature and server name/labels by license ID
$license = db_get_license_params($db, $license_id);
$feature = h($license['feature_label'] ?? $license['feature_name']);
$server_name = h($license['server_name']);
$server_label = "(" . h($license['server_label']) . ")";

// Highest number of users per day and hour.
$query = $db->prepare($sql);
$query->bind_param("ii", $license_id, $days);
$query->execute();
$query->bind_result($time, $usage);

$values = array();
$highest = 0;
while ($query->fetch()) {
    $stamp = strtotime($time);
    $day = date('Y-m-d', $stamp);
    $hour = (int) date('G', $stamp);
    $values[$day][$hour] = max((int) $usage, $values[$day][$hour] ?? 0);
    $highest = max($highest, (int) $usage);
}

$query->close();
$db->close();
// END of DB operations.

// One column per day, one line per hour.
$column = max(3, min(24, intdiv(1000, $days)));
$cells = "";
$months = "";
for ($i = 0; $i < $days; $i++) {
    $date = new DateTimeImmutable("-" . ($days - 1 - $i) . " days");
    $x = 44 + $i * $column;
    if ($date->format('j') === "1") $months .= "<text x='{$x}' y='400'>" . $date->format('m/Y') . "</text>";
    foreach ($values[$date->format('Y-m-d')] ?? array() as $hour => $users) {
        $ratio = $highest > 0 ? $users / $highest : 0;
        $colour = sprintf("#%02x%02x%02x", 35 + (int) (105 * $ratio), 49 + (int) (155 * $ratio), 66 + (int) (189 * $ratio));
        $y = $hour * 16;
        $cells .= "<rect x='{$x}' y='{$y}' width='{$column}' height='15' fill='{$colour}'><title>" . $date->format('d/m/Y') . " {$hour} h : {$users}</title></rect>";
    }
}

$hours = "";
for ($hour = 0; $hour < 24; $hour += 3) {
    $y = $hour * 16 + 12;
    $hours .= "<text x='0' y='{$y}'>{$hour} h</text>";
}

$width = 60 + $days * $column;
$title = $days === 365 ? "sur un an" : "sur {$days} jours";

print_header();
print <<<HTML
<h1>Carte de chaleur {$title}</h1>
<p class="large-text"><span class="bold-text">Fonctionnalité :</span> {$feature}<br>
<span class="bold-text">Serveur :</span> {$server_name} {$server_label}</p>
<p>Nombre maximal d'utilisateurs par heure ; plus la case est claire, plus il est élevé (maximum : {$highest}).
Le paramètre <em>days</em> de l'adresse règle la profondeur de l'historique.</p>
<div class="heatmap"><svg width="{$width}" height="408" viewBox="0 0 {$width} 408" role="img" aria-label="Carte de chaleur d'utilisation">
<rect x="44" y="0" width="{$width}" height="383" fill="#1b2330"/>
{$hours}{$months}{$cells}
</svg></div>
HTML;
print_footer();
?>
