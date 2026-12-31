<?php
// Presentation helpers: navigation, server state pictograms and the data shown
// by the overview and expiration pages.

const UI_VERSION = "5";  // change to make browsers reload CSS and JS files

/**
 * URL prefix of the application, without a trailing slash: "" when web/ is the
 * root of the site, "/phplw" when served through an Apache alias.
 */
function app_base() : string {
    $dir = str_replace("\\", "/", dirname((string) ($_SERVER['SCRIPT_NAME'] ?? "/index.php")));
    if (substr($dir, -6) === "/admin") $dir = substr($dir, 0, -6);
    return rtrim($dir, "/.");
}

/** Sidebar, with the current page highlighted. */
function get_nav_html() : string {
    $current = (string) ($_SERVER['SCRIPT_NAME'] ?? "");
    $items = array(
        "/index.php"                    => "Vue d'ensemble",
        "/usage.php"                    => "Utilisation",
        "/expirations.php"              => "Expirations",
        "#"                             => "Administration",
        "/admin/servers_admin.php"      => "Serveurs",
        "/admin/features_admin.php"     => "Fonctionnalités",
        "/admin/license_alert.php"      => "Alertes",
        "/admin/check_installation.php" => "Vérification"
    );

    $html = "<nav class='sidebar' aria-label='Navigation'>\n<span class='brand'>PHP License Watcher</span>\n";
    foreach ($items as $url => $title) {
        if ($url === "#") {
            $html .= "<span class='group'>{$title}</span>\n";
            continue;
        }

        $url = h(app_base()) . $url;
        $active = h($current) === $url ? " class='active' aria-current='page'" : "";
        $html .= "<a href='{$url}'{$active}>{$title}</a>\n";
    }

    return $html . "</nav>";
}

/**
 * State of a server: key used by CSS and French label.
 *
 * $stale_after (minutes) flags data that the collector stopped refreshing.
 */
function server_state(?string $status, ?string $last_updated=null, int $stale_after=0) : array {
    if (!empty($status) && $stale_after > 0 && !empty($last_updated) && time() - strtotime($last_updated) > $stale_after * 60) {
        return array("stale", "Données anciennes");
    }

    switch ($status) {
    case SERVER_UP:
        return array("up", "En ligne");
    case SERVER_VENDOR_DOWN:
        return array("vendor", "Démon vendeur arrêté");
    case null:
    case "":
        return array("unknown", "Pas encore interrogé");
    default:
        return array("down", "Hors ligne");
    }
}

/** Pictogram: shape and colour both differ from one state to the other. */
function status_icon(string $state) : string {
    $shapes = array(
        "up"      => "<circle cx='12' cy='12' r='11' fill='#35c46a'/><path d='M6.5 12.5l3.5 3.5 7.5-8' stroke='#0c1f14' stroke-width='3' fill='none'/>",
        "vendor"  => "<path d='M12 1.5L23.5 22H.5z' fill='#f0a04b'/><path d='M12 8.5v6.5M12 17.5v2.5' stroke='#2a1a05' stroke-width='3'/>",
        "down"    => "<path d='M7.3 1h9.4L23 7.3v9.4L16.7 23H7.3L1 16.7V7.3z' fill='#ff6b6b'/><path d='M8 8l8 8M16 8l-8 8' stroke='#2b0b10' stroke-width='3'/>",
        "unknown" => "<circle cx='12' cy='12' r='11' fill='#8a97a8'/><path d='M8.8 9.3a3.3 3.3 0 1 1 4.7 3c-1 .5-1.5 1.1-1.5 2.2M12 16.5v2.5' stroke='#111821' stroke-width='2.6' fill='none'/>",
        "stale"   => "<circle cx='12' cy='12' r='11' fill='#8a97a8'/><path d='M12 6v6.5l4 2.5' stroke='#111821' stroke-width='2.6' fill='none'/>"
    );

    return "<svg viewBox='0 0 24 24' aria-hidden='true' focusable='false'>{$shapes[$state]}</svg>";
}

/** Pictogram followed by its label. */
function status_badge(?string $status, ?string $last_updated=null, int $stale_after=0) : string {
    list($state, $label) = server_state($status, $last_updated, $stale_after);
    return "<span class='status status-{$state}'>" . status_icon($state) . h($label) . "</span>";
}

/** Minutes after which collected data is considered outdated. */
function stale_delay() : int {
    global $collection_interval; // from config.php
    return max(30, 3 * (int) ($collection_interval ?? 10));
}

/**
 * Latest collected figures of every listed feature of every active server.
 *
 * "used" is null when the last collection has no figure for the feature.
 */
function db_get_live_features(object &$db) : array {
    $sql = <<<SQL
    SELECT l.`id` AS license_id, s.`id` AS server_id, s.`label` AS server_label, s.`status`, s.`last_updated`,
        f.`name` AS feature, COALESCE(NULLIF(f.`label`, ''), f.`name`) AS feature_label, f.`is_tracked`,
        (SELECT u.`num_users` FROM `usage` u WHERE u.`license_id` = l.`id`
            AND u.`time` >= s.`last_updated` - INTERVAL 2 MINUTE ORDER BY u.`time` DESC LIMIT 1) AS used,
        (SELECT a.`num_licenses` FROM `available` a WHERE a.`license_id` = l.`id`
            ORDER BY a.`date` DESC LIMIT 1) AS total
    FROM `licenses` l
    JOIN `servers` s ON l.`server_id` = s.`id`
    JOIN `features` f ON l.`feature_id` = f.`id`
    WHERE s.`is_active` = 1 AND f.`show_in_lists` = 1
    ORDER BY s.`label`, feature_label
    SQL;

    $result = $db->query($sql, MYSQLI_STORE_RESULT);
    $rows = $result->fetch_all(MYSQLI_ASSOC);
    $result->free();
    return $rows;
}

/** File holding the expiration dates gathered by license_util.php. */
function expiration_cache_file() : ?string {
    global $cache_dir; // from config.php
    return empty($cache_dir) ? null : rtrim($cache_dir, "/\\") . "/expirations.json";
}

/**
 * Query expiration dates and store them so web pages don't have to.
 *
 * @param array $servers rows with 'id', 'name' and 'license_manager'.
 * @return bool false when the cache file can't be written.
 */
function write_expiration_cache(array $servers) : bool {
    $file = expiration_cache_file();
    if ($file === null) return false;

    // Keep the last known dates of servers that can't be queried right now.
    $data = read_expiration_cache();
    foreach ($servers as $server) {
        $features = array();
        build_license_expiration_array($server, $features);
        if (!empty($features)) unset($data[$server['id']]);
        foreach ($features as $feature => $entries) {
            foreach ($entries as $entry) {
                $date = $entry['expiration_date'];
                if ($date !== "permanent") {
                    $time = strtotime($date);
                    if ($time === false) continue;
                    $date = date("Y-m-d", $time);
                }

                $data[$server['id']][$feature][] = array($date, (string) $entry['num_licenses']);
            }
        }
    }

    // Write then rename, so a page never reads a partial file.
    $tmp = $file . "." . uniqid("", true) . ".tmp";
    if (@file_put_contents($tmp, json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE)) === false) return false;
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }

    return true;
}

/** [server id => [feature => [[date or "permanent", number of licenses]]]] */
function read_expiration_cache() : array {
    $file = expiration_cache_file();
    if ($file === null || !is_readable($file)) return array();

    $data = json_decode((string) file_get_contents($file), true);
    return is_array($data) ? $data : array();
}

/** Earliest date of a list of [date, number] entries: "permanent" sorts last. */
function earliest_expiration(array $entries) : ?string {
    $dates = array_column($entries, 0);
    sort($dates, SORT_STRING);  // "Y-m-d" sorts before "permanent"
    return $dates[0] ?? null;
}

/** HTML of an expiration date, highlighted when close or past. */
function expiration_html(?string $date) : string {
    global $lead_time; // from config.php
    if ($date === null) return "<span class='muted'>—</span>";
    if ($date === "permanent") return "Permanente";

    $days = (int) floor((strtotime($date) - strtotime("today")) / 86400);
    $text = h(date("d/m/Y", strtotime($date)));
    if ($days < 0) return "<span class='expired'>✕ Expirée le {$text}</span>";
    if ($days <= (int) ($lead_time ?? 30)) return "<span class='expiring'>▲ {$text} ({$days} j)</span>";
    return $text;
}
