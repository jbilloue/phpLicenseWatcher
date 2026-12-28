<?php

require_once __DIR__ . "/../code/common.php";
require_once __DIR__ . "/../code/tools.php";
require_once __DIR__ . "/../code/html_table.php";
require_once __DIR__ . "/../code/lmtools.php";

$refresh = positive_int(input_string($_GET, 'refresh'));
if ($refresh !== null && empty($disable_autorefresh)) {
    // Refresh no more than every 30 seconds: each load queries the license server.
    echo('<meta http-equiv="refresh" content="' . max(30, $refresh) . '"/>');
}

// This is a hack so we can support both specifying multiple servers as comma
// separated arguments or multiple_servers array.
if (isset($_GET['multiple_servers']) && is_array($_GET['multiple_servers'])) {
    $ids = $_GET['multiple_servers'];
} else {
    $ids = explode(",", input_string($_GET, 'server'));
}

$ids = array_filter(array_map('positive_int', $ids));
if (empty($ids)) deny_request(400, "Missing or invalid server.");

db_connect($db);
$servers = db_get_servers($db, array('name', 'label', 'id', 'lm_default_usage_reporting', 'license_manager'), $ids);
$db->close();
$html_body = ""; // To be filled by the process function called below.

if (empty($servers)) deny_request(404, "Unknown server.");

switch(input_string($_GET, 'listing')) {
case "0":
    list_licenses_in_use($servers, $html_body);
    break;
case "1":
    list_features_and_expirations($servers, $html_body);
    break;
default:
    deny_request(400, "Invalid listing.");
}

// Show view.
print_header();
print "<div class='toolbar'><h1>Détail des licences</h1><label>Filtrer <input type='search' data-filter='table.filterable' placeholder='fonctionnalité, utilisateur, poste'></label></div>";
print $html_body;
print_footer();
exit;

// List available features and their expiration dates
function list_features_and_expirations($servers, &$html_body) {
    global $lead_time; // from config.php

    // Only one server is used, here.  Assume it's index [0].
    $server = $servers[0];
    unset ($servers);

    $html_body .= <<<HTML
    <p>Licences (fonctionnalités) disponibles sur ce serveur.
    Une ligne en orange signale une expiration sous {$lead_time} jours, en rouge une licence expirée.</p>
    HTML;

    $today = mktime(0,0,0,date("m"),date("d"),date("Y"));

    // Create a new table object
    $table = new html_table(array('class'=>"table filterable"));

    // First row should be the name of the license server and it's description
    $colHeaders = array("Serveur : " . h($server['name']) . " (" . h($server['label']) . ")");
    $table->add_row($colHeaders, array(), "th");
    $table->update_cell(0, 0, array('colspan'=>"4"));

    $expiration_array = array();
    build_license_expiration_array($server, $expiration_array);

    // Define a table header
    $colHeaders = array("Fonctionnalité", "Démon vendeur", "Total", "Nombre de licences et expiration");
    $table->add_row($colHeaders, array(), "th");

    // We should have gotten an array with features
    // their expiration dates etc.
    foreach ($expiration_array as $key => $feature_array) {
        $total_licenses = 0;

        for ($p = 0; $p < count($feature_array); $p++) {
            // Keep track of total number of licenses for a particular feature
            // this is since you can have licenses with different expiration
            $total_licenses += (int) ($feature_array[$p]["num_licenses"]);
            $row_attributes = array();
            $expiration_date = h($feature_array[$p]['expiration_date']);
            $num_licenses = h($feature_array[$p]['num_licenses']);
            if ($feature_array[$p]['expiration_date'] === "permanent") {
                $license_msg = "{$num_licenses} licence(s) permanente(s).";
            } else {
                $license_msg = <<<MSG
                {$num_licenses} licence(s) : expiration dans {$feature_array[$p]['days_to_expiration']} jour(s),
                le {$expiration_date}.
                MSG;

                // Set row class if license is close to the expiration date.
                $dte = $feature_array[$p]["days_to_expiration"];
                if (is_numeric($dte) && $dte <= $lead_time && $dte >= 0) {
                    $row_attributes['class'] = "warning"; //bootstrap class
                } else if (is_numeric($dte) && $dte < 0) {
                    $row_attributes['class'] = "danger"; //bootstrap class
                    $days_expired = abs($feature_array[$p]['days_to_expiration']);
                    $license_msg = <<<MSG
                    {$num_licenses} licence(s) expirée(s) depuis {$days_expired} jour(s),
                    le {$expiration_date}.
                    MSG;
                }
            }
        }

        $row_attributes['class'] = trim("group " . ($row_attributes['class'] ?? ""));
        $table->add_row(array(h($key), h($feature_array[0]["vendor_daemon"]), $total_licenses, $license_msg), $row_attributes);
        $table->update_cell(($table->get_rows_count()-1), 1, array('style'=>"text-align:center;"));
    }

    // Center columns 2. Columns start with 0 index
    $html_body .= $table->get_html();
} // END function list_features_and_expirations()

/**
 * Determine licenses in use and build a data view for display.
 *
 * @param $servers list of servers to poll
 * @param &$html_body data view to build
 */
function list_licenses_in_use($servers, &$html_body) {
    global $license_details_show_user, $license_details_show_computer;
    
    //Setup default values if settings were not specificied in the config file
    if( !isset($license_details_show_user) ){
        $license_details_show_user = Visibility::Show;
    }
    
    if( !isset($license_details_show_computer) ){
        $license_details_show_computer = Visibility::Show;
    }   
    
    $html_body .= "<p>Licences actuellement utilisées.";

    // If person is filtering for certain features
    $filter_feature = isset($_GET['filter_feature'])
        ? array_filter((array) $_GET['filter_feature'], 'is_string')
        : null;
    if ($filter_feature !== null) {
        $html_body .= "<p>Affichage limité aux fonctionnalités : <span class='bold-text'>";
        foreach ($filter_feature as $key) {
            $html_body .= "(" . h(str_replace(":","", $key)) . ") ";
        }

        $html_body .= "</span>";
    }

    db_connect($db);
    $show_features = get_feature_to_list($db);
    $db->close();
    
    // For looking up license_id based on server/feature provided by lmtools object.
    $license_id_sql = <<<SQL
    SELECT `licenses`.`id`
    FROM `licenses`
    JOIN `features` ON `licenses`.`feature_id` = `features`.`id`
    JOIN `servers` ON `licenses`.`server_id` = `servers`.`id`
    WHERE `features`.`name` = ? AND `servers`.`id` = ?
    SQL;

    db_connect($db);
    $license_id_query = $db->prepare($license_id_sql);
    $license_id_query->bind_result($license_id);

    // Loop through the available servers
    foreach ($servers as $server) {
        $used_licenses = lmtools::get_license_usage_array($server['license_manager'], $server['name'], 2);
        if (!is_array($used_licenses)) {
            $html_body .= get_alert_html("Impossible d'interroger " . h($server['name']) . " (" . h($server['label']) . ")", "failure");
            continue;
        }
        
        
        if (!array_key_exists('force_show_all', $_GET) ){
            //Skip any feature that is not set to "Show In Lists"
            foreach($used_licenses as $key=>$value) {
                if( !in_array( $value['feature_name'] , $show_features)   ){
                    unset($used_licenses[$key]);
                }
            }
        }
        
        if (empty($used_licenses)) {
            // when $used_licenses is empty, no licenses are in use
            $html_body .= get_alert_html("Aucune licence utilisée actuellement sur " . h($server['name']) . " (" . h($server['label']) . ")", "info");
        } else {
            usort($used_licenses, function($a, $b) {
                return strcasecmp($a['feature_name'], $b['feature_name']);
            });
        }

        $unused_licenses = array_udiff(get_features_and_licenses($server['id']), $used_licenses, function($a, $b) {
            return strcasecmp($a['feature_name'], $b['feature_name']);
        });

        // This table shows a color guide
        $color_guide = new html_table(array('class'=>"table", 'aria-hidden'=>"true"));
        $col_headers = array("Légende des couleurs");
        $color_guide->add_row($col_headers, array(), "th");
        $color_guide->update_cell(0, 0, array('colspan'=>"3"));
        $table_row = array(
            "<div class='color-box alt-odd-blue-bgcolor'></div> / <div class='color-box alt-even-blue-bgcolor'></div> Licence utilisée",
            "<div class='color-box alt-odd-yellow-bgcolor'></div> / <div class='color-box alt-even-yellow-bgcolor'></div> Licence réservée, non utilisée",
            "<div class='color-box'></div> / <div class='color-box alt-bgcolor'></div> Licence libre"
        );
        $color_guide->add_row($table_row, array(), "td");
        $html_body .= $color_guide->get_html();

        // Create a new table
        $table = new html_table(array('class'=>"table filterable"));

        // Show a banner with the name of the port@server plus description
        $col_headers = array("Serveur : " . h($server['name']) . " (" . h($server['label']) . ")");
        $table->add_row($col_headers, array(), "th");
        $table->update_cell(0, 0, array('colspan'=>"4"));

        $col_headers = array("Fonctionnalité", "Disponibles", "Détails", "Durée d'emprunt");
        $table->add_row($col_headers, array(), "th");

        foreach(array_merge($used_licenses, $unused_licenses) as $i => $license) {
            if ($filter_feature === null || in_array($license['feature_name'], $filter_feature, true)) {
                // Get license ID of server/feature.  We do not get this from lmtools object.
                $license_id_query->bind_param("si", $license['feature_name'], $server['id']);
                $license_id_query->execute();
                $license_id = null;  // Don't keep the previous feature's ID.
                $license_id_query->fetch();
                $license_id_query->free_result();
                // $license_id now has a license ID number for this feature name and server ID

                $graph_url = "monitor_detail.php?license={$license_id}";

                // $license['num_licenses_used'] is the value reported by the license manager, which can include reserved tokens.
                // $license['num_checkouts'] is the accumulated count of licenses reported to be checked out by all individual users.
                // 'num_checkouts' will not include reserved tokens.
                $licenses_used = $server['lm_default_usage_reporting'] === "1"
                    ? $license['num_licenses_used']
                    : $license['num_checkouts'];

                $licenses_reserved = array_key_exists('num_reservations', $license)
                    ? $license['num_reservations']
                    : 0;

                $licenses_available = $license['num_licenses'] !== "uncounted" && $licenses_used !== "uncounted"
                    ? (int) $license['num_licenses'] - (int) $licenses_used
                    : "uncounted";

                $license_info = "{$license['num_licenses']} licences au total, {$licenses_used} utilisées, ";
                $license_info .= array_key_exists('num_queued', $license) ? "{$license['num_queued']} en attente, " : "";
                $license_info .= $licenses_reserved > 0 ? "{$license['num_reservations']} réservées, " : "";
                $license_info .= "<br><span class='bold-text'>{$licenses_available} disponibles</span><br><a href='{$graph_url}'>Historique</a>";

                // Used licenses have a blue tinted background to differentiate from unused licenses.
                if ($licenses_used > 0) {
                    $class = $i % 2 === 0 ? array('class'=>"alt-even-blue-bgcolor") : array('class'=>"alt-odd-blue-bgcolor");
                } else if ($licenses_reserved > 0) {
                    $class = $i % 2 === 0 ? array('class'=>"alt-even-yellow-bgcolor") : array('class'=>"alt-odd-yellow-bgcolor");
                } else {
                    $class = $i % 2 === 0 ? array('class'=>"alt-bgcolor") : array();
                }

                $head = $class;
                $head['class'] = trim("group " . ($head['class'] ?? ""));
                $table->add_row(array(h($license['feature_name']), $licenses_available, $license_info, ""), $head);

                // Not all used features have checkout data.  Skip over those that don't.
                if (array_key_exists('checkouts', $license) && is_countable($license['checkouts'])) {
                    foreach ($license['checkouts'] as $checkout) {
                        /* --------------------------------------------------------
                         * I want to know how long a license has been checked out.
                         * This helps in case some people forgot to close an
                         * application and have licenses checked out for too long.
                         * ----------------------------------------------------- */
                        $time_difference = get_readable_timespan($checkout['timespan']);

                        // Output the user line
                        $html = "";
                        if($license_details_show_user != Visibility::Hide ){
                            $html .= "Utilisateur : ".h(format_user_name($checkout['user']))."<br>";
                        }
                        if($license_details_show_computer != Visibility::Hide ){
                            $html .= "Poste : ".h(format_computer_name($checkout['host']))."<br>";
                        }
                        $html .= "Licences : " . h($checkout['num_licenses']);
                        $table->add_row(array("", "", $html, $time_difference), $class);
                    } // END foreach ($license['checkouts'] as $checkout)
                } // END if (array_key_exists('checkouts', $license) && is_countable($license['checkouts']))

                if (array_key_exists('queued', $license) && is_countable($license['queued'])) {
                    foreach ($license['queued'] as $queued) {
                        $html = "";
                        if( $license_details_show_user != Visibility::Hide ){
                            $html .= "Utilisateur : ".h(format_user_name($queued['user']))."<br>";
                        }
                        if( $license_details_show_computer != Visibility::Hide ){
                            $html .= "Poste : ".h(format_computer_name($queued['host']))."<br>";
                        }
                        $html .= "Licences en attente : " . h($queued['num_queued']);
                        $table->add_row(array("", "", $html, ""), $class);
                    } // END foreach ($license['queued'] as $queued)
                } // END if (array_key_exists('queued', $license) && is_countable($license['queued']))

                if (array_key_exists('reservations', $license) && is_countable($license['reservations'])) {
                    foreach ($license['reservations'] as $reservation) {
                        $html = h(format_reserved_for($reservation['reserved_for'])) . "<br>";
                        $html .= "Jetons réservés : " . h($reservation['num_reserved']);
                        $table->add_row(array("", "", $html, ""), $class);
                    } // END foreach ($license['reservations'] as $reservation)
                } // END if (array_key_exists('reservations', $license) && is_countable($license['reservations']))
            } // END if (!array_key_exists('filter_feature', $_GET) || in_array($license['feature_name'], $_GET['filter_feature']))
        } // END foreach(array_merge($used_licenses, $unused_licenses) as $i => $license)

        // Display the table
        $html_body .= $table->get_html();

    } // END foreach ($servers as $server)

    // Cleanup DB connection.
    $license_id_query->close();
    $db->close();
} // END function list_licenses_for_use()

function get_features_and_licenses($server_id) {
    // The left outer join ensures that every feature in the result is its most
    // recent entry.  Otherwise, there would be very many rows per feature.
    // (one for every date of entry)
    $sql = <<<SQL
    SELECT f.`name`, a1.`num_licenses` FROM `available` a1
    JOIN `licenses` l ON a1.`license_id` = l.`id`
    JOIN `features` f ON l.`feature_id` = f.`id`
    LEFT OUTER JOIN `available` a2 ON a1.`license_id` = a2.`license_id` AND a1.`date` < a2.`date`
    WHERE a2.`license_id` IS NULL AND l.`server_id` = ?
    ORDER BY f.`name` ASC
    SQL;

    $params = array('i', $server_id);
    $results = array();

    db_connect($db);
    $query = $db->prepare($sql);
    $query->bind_param(...$params);
    $query->execute();
    $query->bind_result($feature_name, $num_licenses);

    for ($i = 0; $query->fetch(); $i++) {
        $results[$i]['feature_name'] = $feature_name;
        $results[$i]['num_licenses'] = $num_licenses;
        $results[$i]['num_licenses_used'] = "0";  // needed by function caller
        $results[$i]['num_checkouts'] = "0";      // needed by function caller
        $results[$i]['num_queued'] = "0";         // needed by function caller
        $results[$i]['num_reservations'] = "0";   // needed by function caller
    }

    $query->close();
    $db->close();

    return $results;
}

function format_computer_name( $string ){
        global  $license_details_show_computer;
        $result = "";
            
        switch ($license_details_show_computer) {
            case Visibility::Hide :
                $result = "";
                break;
            case Visibility::Obfuscate:
                $result = format_obfuscate($string);
                break;
            case Visibility::Show :
            case '' :
            case null: 
            default:
                $result = $string;
                break;
        }
        return $result;
}

function format_user_name( $string ){
        global $license_details_show_user;
        
          $result = "";
            
        switch ($license_details_show_user) {
            case Visibility::Hide :
                $result = "";
                break;
            case Visibility::Obfuscate:
                $result = format_obfuscate($string);
                break;
            case Visibility::Show :
            case '' :
            case null: 
            default:
                $result = $string;
                break;
        }
        return $result;  
}

/**
 * 
 * @param string $string
 * @return string
 */
function format_obfuscate( $string ){
    // Keyed hash: a plain encoding such as base64 could be reversed.
    global $obfuscation_key, $db_password; // from config.php
    $key = !empty($obfuscation_key) ? $obfuscation_key : "phplw|{$db_password}";

    return strtoupper(substr(hash_hmac('sha256', (string) $string, $key), 0, 10));
}

/** Apply the visibility settings to a reservation, e.g. "USER jdoe". */
function format_reserved_for($string) {
    list($type, $name) = array_pad(explode(" ", (string) $string, 2), 2, "");
    switch (strtoupper($type)) {
    case "USER":
        return "{$type} " . format_user_name($name);
    case "HOST":
        return "{$type} " . format_computer_name($name);
    default:
        return (string) $string;
    }
}
