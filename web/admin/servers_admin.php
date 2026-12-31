<?php
require_once __DIR__ . "/../../code/common.php";
require_once __DIR__ . "/../../code/tools.php";
require_once __DIR__ . "/../../code/html_table.php";
require_once __DIR__ . "/../../code/lmtools.php";
require_once __DIR__ . "/../../code/servers_admin_db.php";

require_admin();

switch(true) {
case isset($_POST['submit_id']):
    $msg = db_process();
    main_form($msg);
    break;
case isset($_POST['edit_id']):
    edit_form();
    break;
case isset($_POST['delete_id']):
    $msg = db_delete_server();
    main_form($msg);
    break;
case isset($_POST['export_servers']) && $_POST['export_servers'] === "1":
    $json = db_get_servers_json();
    ajax_send_data($json, "application/json");  // q.v. common.php
    break;
case isset($_FILES['server_import']):
    $json = validate_uploaded_json();
    if ($json === false) {
        $msg = array('msg' => "Fichier JSON de serveurs non valide.", 'lvl' => "failure");
    } else {
        $msg = db_import_servers_json($json);
    }
    main_form($msg);
    break;
case isset($_POST['cancel']):
default:
    main_form();
}

exit;

/**
 * Display server list and controls to add or edit a server.
 *
 * @param string $response Print any error/success messages from a add or edit.
 */
function main_form($alert=null) {
    db_connect($db);
    $server_list = db_get_servers($db, array(), array(), "label", false);
    $db->close();

    $table = new html_table(array('class' => "table alt-rows-bgcolor"));
    $headers = array("Nom", "Libellé", "Type", "Actif", "Comptage par défaut", "État", "Version", "Mis à jour", "");
    $table->add_row($headers, array(), "th");

    // Don't display "no servers polled" notice when there are no servers in DB.
    // Otherwise, assume all servers aren't polled until shown otherwise.
    $display_notice = count($server_list) > 0 ? true : false;
    foreach($server_list as $i => $server) {
        $row = array(
            format_server_names($server['name']),
            h($server['label']),
            h(ucwords($server['license_manager'])),
            $server['is_active'] === "1" ? "Oui" : "Non",
            $server['lm_default_usage_reporting'] === "1" ? "Oui" : "Non",
            status_badge($server['status']),
            h($server['version']),
            format_datetime($server['last_updated']),
            "<button type='submit' form='server_list' name='edit_id' class='btn btn-link' value='{$server['id']}' aria-label='modifier " . h($server['name']) . "'>Modifier</button>"
        );
        $table->add_row($row);

        $last_row = $table->get_rows_count() - 1;
        $table->update_cell($last_row, 0, null, null, "th");
        if ($server['status'] !== null) $display_notice = false;
    }

    // Get alert HTML based on message/properties.
    switch(true) {
    case is_string($alert):
        $alert_html = get_alert_html($alert);
        break;
    case isset($alert['msg']) && isset($alert['lvl']):
        $alert_html = get_alert_html($alert['msg'], $alert['lvl']);
        break;
    case is_null($alert):
    default:
        $alert_html = "";
        break;
    }

    if ($display_notice) {
        $alert_html .= get_not_polled_notice();
    }

    $csrf_field = csrf_field();

    // Control Panel
    $control_panel_html = <<<HTML
    <div id='control_panel'>
        <button type='submit' form='server_list' name='edit_id' class='btn servers-control-panel' value='new'>Nouveau serveur</button>
        <button type='button' id='export' class='btn servers-control-panel'>Exporter</button>
        <button type='button' id='import' class='btn servers-control-panel'>Importer</button>
        <form method="post" action="" enctype="multipart/form-data" id='upload-form' class='inline-block'>
            {$csrf_field}
            <input type='file' accept='application/json' id='upload' name='server_import' class='servers-control-panel'>
        </form>
    </div>

    HTML;

    // Print view.
    print_header();

    print <<<HTML
    <script src="../assets/js/servers_admin_jquery.js"></script>
    <h1>Serveurs</h1>
    <p>Modifiez le nom, le libellé ou l'activation d'un serveur, ou ajoutez-en un.<br>
    Les noms doivent être uniques, au format <code>port@domaine.tld</code>, <code>port@machine</code> ou <code>port@ipv4</code>.  Le port est facultatif mais non privilégié.  Plusieurs serveurs peuvent être indiqués avec <code>port@domain1.tld,port@domain2.tld,port@domain3.tld</code>.
    {$alert_html}
    {$control_panel_html}
    <form id='server_list' action='servers_admin.php' method='POST'>
    {$csrf_field}
    {$table->get_html()}
    </form>
    HTML;

    print_footer();
} // END function main_form()

/** Add/Edit server form.  No DB operations. */
function edit_form() {
    $id = input_string($_POST, 'edit_id');

    // Validate adding a new server or editing an existing server.
    // Skip back to the main_form() if something is wrong.
    $err_msg = array('msg' => "Impossible d'ouvrir le formulaire de ce serveur.", 'lvl' => "failure");
    switch(true) {
    case positive_int($id) !== null:
        $server_details = db_server_details_by_getid($id);
        $delete_button = "<button type='button' class='btn edit-form' id='delete-button'>Supprimer</button>";
        if ($server_details === false) {
            main_form($err_msg);
            return null;
        }
        break;
    case $id === "new":
        $server_details = array('name'=>"", 'label'=>"", 'is_active'=>"1", 'lm_default_usage_reporting'=>"1");
        $delete_button = "";
        break;
    default:
        main_form($err_msg);
        return null;
    }

    // get supported license managers
    $lmtools = new lmtools();
    $lm_supported = $lmtools->list_all_available();

    // print view
    $is_active_checked = $server_details['is_active'] === "1" ? " CHECKED" : "";
    $count_reserved_checked = $server_details['lm_default_usage_reporting'] === "1" ? " CHECKED" : "";
    $server_select_box = build_select_box($lm_supported, array('name' => "license_manager", 'id' => "license_manager"),
        array_key_exists('license_manager', $server_details) ? $server_details['license_manager'] : "");
    $name = h($server_details['name']);
    $label = h($server_details['label']);
    $safe_id = h($id);
    $csrf_field = csrf_field();
    print_header();

    print <<<HTML
    <h1>Fiche serveur</h1>
    <form action='servers_admin.php' method='post' class='edit-form'>
        {$csrf_field}
        <div class='edit-form block'>
            <input type='hidden' id='server_id' value='{$safe_id}'>
            <input type='hidden' id='server_name' value='{$name}'>
            <input type='hidden' id='server_label' value='{$label}'>
        </div><div class='edit-form block'>
            <label for='name'>Nom (format <code>port@domaine</code>, <code>port@machine</code> ou <code>port@ipv4</code>, port facultatif)</label><br>
            <input type='text' name='name' id='name' class='edit-form' value='{$name}'>
        </div><div class='edit-form block'>
            <label for='label'>Libellé</label><br>
            <input type='text' name='label' id='label' class='edit-form' value='{$label}'>
        </div><div class='edit-form block'>
            <label for='license_manager'>Type de serveur :</label>
            {$server_select_box}
        </div><div class='edit-form block'>
            <input type='checkbox' name='count_reserved' id='count_reserved' class='edit-form'{$count_reserved_checked}>
            <label for='count_reserved' id='count_reserved_label'>Comptage par défaut du gestionnaire de licences (flexlm uniquement)</label>
        </div><div class='edit-form inline-block'>
            <input type='checkbox' name='is_active' id='is_active' class='edit-form'{$is_active_checked}>
            <label for='is_active'>Serveur actif</label>
        </div><div class='edit-form inline-block float-right'>
            <input type='hidden' id='delete-server'>
            <button type='submit' class='btn btn-cancel edit-form' name='cancel' value='1'>Annuler</button>
            <button type='submit' class='btn btn-primary edit-form' name='submit_id' value='{$safe_id}'>Enregistrer</button>
            {$delete_button}
        </div>
        <script src="../assets/js/servers_edit_jquery.js"></script>
    </form>
    HTML;

    print_footer();
} // END function edit_form()

function validate_uploaded_json() {
    $file_info = $_FILES['server_import'];
    $tmp_name = $file_info['tmp_name'] ?? null;
    $error    = $file_info['error'] ?? null;

    // The MIME type sent by the browser is not trustworthy: the content is
    // validated below instead.
    switch(false) {
    case $error === UPLOAD_ERR_OK:
    case is_string($tmp_name) && is_uploaded_file($tmp_name):
    case filesize($tmp_name) <= 1048576:  // 1 MiB
        return false;
    }

    $file = file_get_contents($tmp_name);
    if ($file === false) {
        return false;
    }

    $json = json_decode($file, true, 8);
    if (!is_array($json)) {
        return false;
    }

    foreach ($json as $row) {
        // validate_server_name() is defined in servers_admin_db.php
        switch (false) {
        case is_array($row):
        case isset($row['license_manager']) && in_array($row['license_manager'], SUPPORTED_LICENSE_MANAGERS, true):
        case isset($row['name']) && is_string($row['name']) && validate_server_name($row['name']):
        case isset($row['label']) && is_string($row['label']) && $row['label'] !== "" && strlen($row['label']) <= 400:
        case isset($row['is_active']) && in_array($row['is_active'], array("0", "1", 0, 1), true):
            return false;
        }
    }

    return $json;
} // END Function validate_uploaded_file()

?>
