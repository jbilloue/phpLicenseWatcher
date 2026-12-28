<?php

// License managers known by lmtools_lib.
define("SUPPORTED_LICENSE_MANAGERS", array("flexlm", "mathematica"));

/** DB operation to either add or edit a form, based on $_POST['id'] */
function db_process() {
    $id = input_string($_POST, 'submit_id');
    $name = trim(input_string($_POST, 'name'));
    $label = trim(input_string($_POST, 'label'));
    // The select box only offers installed license managers.
    $license_manager = input_string($_POST, 'license_manager');
    // checkboxes are not included in POST when unchecked.
    $is_active = input_string($_POST, 'is_active') === "on" ? 1 : 0;
    $count_reserved = input_string($_POST, 'count_reserved') === "on" ? 1 : 0;
    // The checkbox is disabled (not sent) for anything but flexlm.
    if ($license_manager !== "flexlm") $count_reserved = 1;

    // Error check.  On error, stop and return error message.
    switch(false) {
    // $id must be all numbers or the word "new"
    case $id === "new" || positive_int($id) !== null:
        return array('msg' => "Identifiant de serveur non valide \"" . h($id) . "\"", 'lvl' => "failure");
    case validate_server_name($name):
        return array('msg' => "Le nom doit être au format <code>port@domaine.tld</code>, <code>port@machine</code> ou <code>port@ipv4</code>. Le port est facultatif. Plusieurs serveurs : <code>port@domaine1.tld,port@domaine2.tld</code>.", 'lvl' => "failure");
    // $label cannot be blank
    case $label !== "":
        return array('msg' => "Le libellé du serveur est obligatoire", 'lvl' => "failure");
    case in_array($license_manager, SUPPORTED_LICENSE_MANAGERS, true):
        return array('msg' => "Type de serveur inconnu.", 'lvl' => "failure");
    }
    // END error check

    if ($id === "new") {
        // Adding a new server
        $sql = "INSERT INTO `servers` (`name`, `label`, `is_active`, `lm_default_usage_reporting`, `license_manager`) VALUES (?, ?, ?, ?, ?)";
        $params = array("ssiis", $name, $label, $is_active, $count_reserved, $license_manager);
        $op = "ajouté";
    } else {
        // Editing an existing server
        $sql = "UPDATE `servers` SET `name`=?, `label`=?, `is_active`=?, `lm_default_usage_reporting`=?, `license_manager`=? WHERE `ID`=?";
        $params = array("ssiisi", $name, $label, $is_active, $count_reserved, $license_manager, $id);
        $op = "mis à jour";
    }

    db_connect($db);
    $safe_name = h($name);
    $safe_label = h($label);
    try {
        $query = $db->prepare($sql);
        $query->bind_param(...$params);
        $query->execute();
        $query->close();
        $response_msg = array('msg' => "{$safe_name} ({$safe_label}) : serveur {$op}.", 'lvl' => "success");
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $response_msg = array('msg' => "({$safe_name}) Erreur de base de données.  Vérifiez que le nom est unique et pas trop long.", 'lvl' => "failure");
    }

    $db->close();
    return $response_msg;
} // END function db_process()

/**
 * Retrieve server details by server ID.
 *
 * @param int $id
 * @return array server's name, label and active status.
 */
function db_server_details_by_getid($id) {
    db_connect($db);
    $server_details = db_get_servers($db, array("name", "label", "is_active", "lm_default_usage_reporting", "license_manager"), array($id), "", false);
    $db->close();
    return !empty($server_details) ? $server_details[0] : false;
} // END function db_server_details_by_getid()

function db_delete_server() {
    // validate
    $id = positive_int(input_string($_POST, 'delete_id'));
    if ($id === null) {
        return array('msg' => "Demande de suppression non valide.", 'lvl' => "failure");
    }

    db_connect($db);
    $details = db_get_servers($db, array('name', 'label'), array($id), "", false)[0] ?? null;
    if ($details === null) {
        $db->close();
        return array('msg' => "Ce serveur n'existe pas.", 'lvl' => "failure");
    }

    $name = h($details['name']);
    $label = h($details['label']);
    try {
        $query = $db->prepare("DELETE FROM `servers` WHERE `id`=?");
        $query->bind_param("i", $id);
        $query->execute();
        $query->close();
        $response = array('msg' => "\"{$name}\" ({$label}) supprimé", 'lvl' => "success");
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $response = array('msg' => "\"{$name}\" ({$label}) : erreur de base de données.", 'lvl' => "failure");
    }

    $db->close();

    return $response;
} // END function db_delete_server()

/**
 * Retrieve server list and return json encoded.
 *
 * @return string json encoded server list
 */
function db_get_servers_json() {
    db_connect($db);
    $res = $db->query("SELECT `name`, `label`, `is_active`, `license_manager` FROM `servers` ORDER BY `label`;");
    $data = $res->fetch_all(MYSQLI_ASSOC);
    $res->free();
    $db->close();
    return json_encode($data);
} // END Function db_get_servers_json()

function db_import_servers_json($json) {
    db_connect($db);
    try {
        $query = $db->prepare("INSERT IGNORE INTO `servers` (`name`, `label`, `is_active`, `license_manager`) VALUES (?, ?, ?, ?);");
        $db->begin_transaction();
        foreach($json as $row) {
            $is_active = (int) $row['is_active'];
            $query->bind_param("ssis", $row['name'], $row['label'], $is_active, $row['license_manager']);
            $query->execute();
        }

        $db->commit();
        $query->close();
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $db->rollback();
        $db->close();
        return array('msg' => "Erreur de base de données : importation annulée.", 'lvl' => "failure");
    }

    $db->close();
    return array('msg' => "Importation réussie.", 'lvl' => "success");
} // END Function db_import_servers_json()

/**
 *  Sanity check on server $name.
 *
 *  Port is optional as Mathematica doesn't require a specified port number.
 *  First checks are by regular expression.  Port/IPv4 values are then checked
 *  for numerical range.
 *
 * @param string $name
 * @return bool TRUE when $name is valid, FALSE otherwise.
 */
function validate_server_name(string $name) : bool {
    if (strlen($name) > 160) return false;  // DB column size
    $name_arr = explode(",", $name);
    foreach ($name_arr as $name) {
        // Regex checks are order of: (1) port@domain.tld  (2) port@hostname  (3) port@ipv4
        switch (true) {
        case preg_match("/^(?:(?<port>\d{1,5})@)?(?:(?!\-)[a-z0-9\-]+(?<!\-)\.)+[a-z\-]{2,}\z/i", $name, $matches, PREG_UNMATCHED_AS_NULL) === 1:
        case preg_match("/^(?:(?<port>\d{1,5})@)?(?!\-)[a-z0-9\-]+(?<!\-)\z/i", $name, $matches, PREG_UNMATCHED_AS_NULL) === 1:
        case preg_match("/^(?:(?<port>\d{1,5})@)?(?<octet1>\d{1,3})\.(?<octet2>\d{1,3})\.(?<octet3>\d{1,3})\.(?<octet4>\d{1,3})\z/", $name, $matches, PREG_UNMATCHED_AS_NULL) === 1:
            // Port is optional since Mathematica doesn't specify a port.
            if (!is_null($matches['port']) && ((int) $matches['port'] < 1024 || (int) $matches['port'] > 65535)) {
                return false;
            }
            // Octets only exist in third regex check (for valid ipv4).
            // $octet array keys only exist when matching the third regex.
            foreach (array('octet1', 'octet2', 'octet3', 'octet4') as $octet) {
                if (array_key_exists($octet, $matches) && ((int) $matches[$octet] < 0 || (int) $matches[$octet] > 255)) {
                    return false;
                }
            }
            break;  // This entry is valid: check the next one.
        default:
            // No regex matches mean $name is definitely invalid.
            return false;
        }
    }
    return true;
} // END function validate_server_name()
?>
