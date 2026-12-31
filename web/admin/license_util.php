<?php
require_once __DIR__ . "/../../code/tools.php";
require_once __DIR__ . "/../../code/common.php";
require_once __DIR__ . "/../../code/lmtools.php";
require_once __DIR__ . "/../../code/ui.php";
require_once __DIR__ . "/../../code/collect.php";

require_cli();

db_connect($db);
$servers = db_get_servers($db, array('id', 'name', 'license_manager', 'lm_default_usage_reporting'));
$configured = count($servers);
try {
    update_servers($db, $servers);
    if ($configured === 0) {
        fwrite(STDOUT, "No active license server: add one in the administration pages.\n");
    } elseif (count($servers) === 0) {
        fwrite(STDERR, "No license server answered: check the server names, the license manager binary and the firewall.\n");
    }
    update_licenses($db, $servers);
} catch (Exception $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
$db->close();

// Expiration dates shown by the overview and expiration pages.
if (!write_expiration_cache($servers)) {
    fwrite(STDERR, "Expiration cache not written: check \$cache_dir in config.php and its permissions.\n");
}
exit;
?>
