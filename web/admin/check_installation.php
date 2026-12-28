<?php

require_once __DIR__ . "/../../code/common.php";
include_once __DIR__ . "/../../code/html_table.php";

require_admin();

if (file_exists(__DIR__ . "/../../code/vendor/autoload.php")) {
    require_once __DIR__ . "/../../code/vendor/autoload.php";
}
use PHPMailer\PHPMailer\PHPMailer;

define("PASS_MARK", "<span class='green-text'>&#10004; OK</span>");  // green heavy checkmark
define("FAIL_MARK", "<span class='red-text'>&#10006; ÉCHEC</span>");    // red cross mark
define("REQUIRED_PHP", "8.1.0");

$table = new html_table(array('class'=>"table alt-rows-bgcolor"));
$table->add_row(array("Test", "Valeur", "Résultat"), array(), "th");

// Calculate minimum php version id for first test.
$ver = explode(".", REQUIRED_PHP);
$minimum_php_version_id = $ver[0] * 10000 + $ver[1] * 100 + $ver[2];

$test         = PHP_VERSION_ID >= $minimum_php_version_id;
$test_names   = "Version de PHP au moins " . REQUIRED_PHP;
$test_values  = phpversion();
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

// Check for 64-bit Unix timestamp
$test         = strtotime("9999-12-31") !== false;
$test_names   = "Horodatage Unix 64 bits";
$test_values  = $test ? "64-bit" : "32-bit";
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

// TO DO: Expand this test to validate config.php values.
$test         = is_readable(__DIR__ . "/../../config.php");
$test_names   = "config.php";
$test_values  = $test ? "Lisible" : "Illisible";
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

clearstatcache();
$test         = isset($lmutil_binary) && is_executable($lmutil_binary);
$test_names   = "Programme lmutil";
$test_values  = $test ? "Exécutable" : "Non exécutable (vérifiez le chemin et les droits)";
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

$test         = isset($monitorlm_binary) && is_executable($monitorlm_binary);
$test_names   = "Programme monitorlm";
$test_values  = $test ? "Exécutable" : "Non exécutable (vérifiez le chemin et les droits)";
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

$test = call_user_func(function() {
    global $db_hostname, $db_username, $db_password, $db_database; // from config.php

    $err = array();
    if (!isset($db_hostname) || empty($db_hostname)) $err[] = '$db_hostname';
    if (!isset($db_username) || empty($db_username)) $err[] = '$db_username';
    if (!isset($db_password) || empty($db_password)) $err[] = '$db_password';
    if (!isset($db_database) || empty($db_database)) $err[] = '$db_database';
    if (!empty($err)) {
        $err = implode(", ", $err);
        return array(false, "{$err} absent de config.php");
    }

    // Using persistent connection as denoted by 'p:' in host string.
    try {
        $db = new mysqli("p:{$db_hostname}", $db_username, $db_password, $db_database);
    } catch (mysqli_sql_exception $e) {
        error_log("DB Connection Error: {$e->getMessage()}");
        return array(false, "Échec de connexion.  Voir le journal d'erreurs de PHP.");
    }

    $db->close();
    return array(true);
});

$test_names   = "Connexion à la base";
$test_values  = $test[0] ? "Connexion établie" : $test[1];
$test_results = $test[0] ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

// Test to see if PHPMailer exists via composer
$test         = class_exists("PHPMailer\PHPMailer\PHPMailer", true);
$test_names   = "Bibliothèque PHPMailer (via Composer)";
$test_values  = $test ? "Présente" : "Absente";
$test_results = $test ? PASS_MARK : FAIL_MARK;
$table->add_row(array($test_names, $test_values, $test_results));

// Display view.
print_header();

print <<< HTML
<h1>Vérification de l'installation</h1>
<hr/>

<p>Contrôle des problèmes d'installation et de configuration les plus courants (liste non exhaustive).</p>
{$table->get_html()}

HTML;

print_footer();
?>
