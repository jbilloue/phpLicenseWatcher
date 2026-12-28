<?php
require_once __DIR__ . "/../code/common.php";
require_once __DIR__ . "/../code/html_table.php";

$table = new html_table(['class' => "table alt-rows-bgcolor"]);
$heading = ["Fonctionnalité", "Nom du serveur", "Libellé du serveur"];
$table->add_row($heading, [], "th");

$sql = <<<SQL
SELECT `licenses`.`id`, COALESCE(`features`.`label`, `features`.`name`) AS `feature`, `servers`.`name`, `servers`.`label`
FROM `licenses`
JOIN `features` ON `licenses`.`feature_id`=`features`.`id`
JOIN `servers` ON `licenses`.`server_id`=`servers`.`id`
WHERE `features`.`show_in_lists`=1
GROUP BY `licenses`.`id`
ORDER BY `feature`, `servers`.`label`, `servers`.`name`
SQL;

db_connect($db);
$result = $db->query($sql);
if (!$result) {
    deny_request(500, "DB Error.");
}

// Build a list of licenses to display in view.
// $row[0] = license ID
// $row[1] = feature label (feature name when label is null)
// $row[2] = server name
// $row[3] = server label
while ($row = $result->fetch_row()) {
    $license_id = $row[0];
    $feature = h($row[1]);
    $server_name = h($row[2]);
    $server_label = h($row[3]);

    $link = "<a href='monitor_detail.php?license={$license_id}'>{$feature}</a>";
    $html_row = [$link, $server_name, $server_label];
    $table->add_row($html_row, ['class' => 'group']);
}

$result->free();
$db->close();

// Print View
$interval = h($collection_interval ?? "");
print_header();

print <<< HTML
<h1>Utilisation des licences</h1>

<hr/>
<p>Cliquez sur une fonctionnalité pour voir ses courbes d'utilisation.  Les données sont collectées toutes les {$interval} minutes.
<p>Une fonctionnalité présente sur plusieurs serveurs est suivie séparément pour chacun.
<p><label>Filtrer <input type="search" data-filter="#usage table" placeholder="fonctionnalité ou serveur"></label>
<div class="table-wrap" id="usage">{$table->get_html()}</div>
HTML;

print_footer();
?>
