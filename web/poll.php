<?php
// Query one license server now, on request of the overview page.

require_once __DIR__ . "/../code/tools.php";
require_once __DIR__ . "/../code/common.php";
require_once __DIR__ . "/../code/ui.php";
require_once __DIR__ . "/../code/collect.php";

// Minimum delay between two queries of the same server.
const POLL_DELAY = 15; // seconds

function poll_reply(int $status, string $message) : never {
    http_response_code($status);
    ajax_send_data(json_encode(array('message' => $message), JSON_INVALID_UTF8_SUBSTITUTE), "application/json");
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? "GET") !== "POST") poll_reply(405, "Méthode non autorisée.");

$token = csrf_token();
session_write_close(); // don't hold the session while the license server answers
if (!hash_equals($token, input_string($_SERVER, 'HTTP_X_CSRF_TOKEN'))) {
    poll_reply(403, "Session expirée : rechargez la page.");
}

$id = positive_int($_POST['server'] ?? null);
if ($id === null) poll_reply(400, "Serveur inconnu.");

db_connect($db);
$servers = db_get_servers($db, array('id', 'name', 'license_manager', 'lm_default_usage_reporting'), array($id));
if (count($servers) !== 1) poll_reply(404, "Serveur inconnu ou inactif.");

$query = $db->prepare("SELECT TIMESTAMPDIFF(SECOND, `last_updated`, NOW()) FROM `servers` WHERE `id`=? AND `status` IS NOT NULL");
$query->bind_param("i", $id);
$query->execute();
$age = $query->get_result()->fetch_row()[0] ?? null;
$query->close();
if ($age !== null && $age >= 0 && $age < POLL_DELAY) {
    poll_reply(429, "Serveur interrogé il y a moins de " . POLL_DELAY . " secondes.");
}

set_time_limit(120);
$server = $servers[0];
try {
    update_servers($db, $servers); // drops the server from the list when down
    if (count($servers) > 0) {
        update_licenses($db, $servers);
        update_available($db, $server);
        write_expiration_cache($servers);
    }
} catch (Exception $e) {
    error_log("poll.php: " . $e->getMessage());
    poll_reply(500, "Échec de l'interrogation.  Voir le journal d'erreurs PHP.");
}

$db->close();
poll_reply(200, count($servers) > 0 ? "Serveur interrogé." : "Le serveur ne répond pas.");
