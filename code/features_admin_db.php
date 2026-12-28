<?php
require_once __DIR__ . "/common.php";

/* ----------------------------------------------------------------------------
 * Notes
 * Some functions will return an alert message, but it could be a string or
 * array of strings depending on where the DB lookup result was requested.
 *
 * Alerts responding to Ajax requests should be a string message that will be
 * printed via JS.  There are no green/red/blue alert designations.
 *
 * Any alerts responding to the feature edit form (via POST) can be either a
 * "success" alert or "failure" alert.  This is sent via array with
 * ['msg'] being the alert message, and ['lvl'] being "success" (green alert),
 * "failure' (red alert), or "info" (blue alert).  Alternatively, the feature
 * edit page alert can be a string message (not in an array), and it will be
 * assumed to be a blue info alert.
 * ------------------------------------------------------------------------- */

/**
 * Retrieve feature details by feature ID.
 *
 * This query is used by the feature edit form to pre-fill input elements.
 *
 * @param int $id Feature ID to lookup
 * @return mixed either a feature's details in associative array or error message string on failure.
 */
function db_get_feature_details_by_id($id) {
    if (positive_int($id) === null) {
        return false;
    }

    db_connect($db);
    $sql = "SELECT `name`, `label`, `show_in_lists`, `is_tracked` FROM `features` WHERE `id`=?";
    $params = array('i', $id);
    $query = $db->prepare($sql);
    $query->bind_param(...$params);
    $query->execute();
    $query->bind_result($feature['name'], $feature['label'], $feature['show_in_lists'], $feature['is_tracked']);
    $found = $query->fetch();
    $query->close();
    $db->close();

    // Return error message when no feature has this ID.
    return $found ? $feature : "DB returned empty set during feature lookup.";
} // END function db_get_feature_details_by_id()

/**
 * Change the status of either 'show_in_lists' or is_tracked' for all features.
 *
 * Used via POST/AJAX.
 *
 * @return string alert message to display.  Or empty string for no alert.
 */
/**
 * WHERE clause and ordering shared by the features view and "check/uncheck all",
 * so that both always apply to the same rows.
 *
 * @return array [where clause, order by clause, list of bound parameters]
 */
function features_search_clause(string $search_token) : array {
    if ($search_token === "") {
        return array("", "ORDER BY `name` ASC", array());
    }

    // REGEXP is not utf8 safe, so we are using LIKE to pattern match.
    // Wildcard chars ('%' and '_') and '\' need to be escaped.
    $pattern = "%" . addcslashes($search_token, "%_\\") . "%";

    // ORDER BY `label` IS NULL ensures that NULL cols are sorted last.
    // This works because 0 (false) is lower than 1 (true).
    return array("WHERE `name` LIKE ? OR `label` LIKE ?", "ORDER BY `label` IS NULL, `label` ASC, `name` ASC", array($pattern, $pattern));
}

function db_change_column() {
    clean_post();

    // validate
    switch (false) {
    case isset($_POST['val']) && in_array($_POST['val'], array("0", "1"), true):
    case isset($_POST['col']) && in_array($_POST['col'], array("show_in_lists", "is_tracked"), true):
    case isset($_POST['page']) && positive_int($_POST['page']) !== null:
    case isset($_POST['search']):
        // Return to main form.  No DB process.
        return "Demande de cochage de colonne non valide";
    }

    // extract values from POST
    $col = $_POST['col'];
    $val = (int) $_POST['val'];
    $page = positive_int($_POST['page']);
    $search_token = $_POST['search'];

    $rows_per_page = ROWS_PER_PAGE;  // defined in common.php
    $first_row = ($page-1) * $rows_per_page;  // starting row, zero based.

    list($where, $order_by, $params) = features_search_clause($search_token);
    $types = str_repeat("s", count($params)) . "iii";
    array_push($params, $first_row, $rows_per_page, $val);

    // DB query.
    $sql = <<<SQL
    UPDATE `features` f, (
        SELECT `id`
        FROM `features`
        {$where}
        {$order_by}
        LIMIT ?,?
    ) AS ftmp
    SET f.`{$col}`=?
    WHERE f.`id`=ftmp.`id`;
    SQL;

    db_connect($db);
    try {
        $query = $db->prepare($sql);
        $query->bind_param($types, ...$params);
        $query->execute();
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        return "Erreur de base de données.";
    }

    $query->close();
    $db->close();
    return "OK";
} // END function db_change_column()

/**
 * Change a single feature's 'show_in_lists' or 'is_tracked' column.
 *
 * Used via POST/AJAX.
 *
 * @return string response message to indicate success or error.
 */
function db_change_single() {
    //validate
    clean_post();
    switch(false) {
    case isset($_POST['id']) && positive_int($_POST['id']) !== null:
    case isset($_POST['col']) && in_array($_POST['col'], array("show_in_lists", "is_tracked"), true):
    case isset($_POST['state']) && in_array($_POST['state'], array("0", "1"), true):
        // Return to main form.  No DB process.
        return "Demande de cochage non valide.";
    }

    $id = $_POST['id'];
    $new_state = $_POST['state'] === "0" ? 1 : 0;
    $col = $_POST['col'];

    $sql = "UPDATE `features` SET `{$col}`=? WHERE `id`=?";
    $params = array("ii", $new_state, $id);

    db_connect($db);
    try {
        $query = $db->prepare($sql);
        $query->bind_param(...$params);
        $query->execute();
        $response_msg = "OK";  // indicate success.
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        return "Erreur de base de données.";
    }

    $query->close();
    $db->close();
    return $response_msg;
} // END function db_change_single()

/**
 * DB operation to either add or edit a feature, based on $_POST['id']
 *
 * @return string response message from operation (either success or error message).
 */
function db_edit_feature() {
    // Validate and set.
    clean_post();
    $id = input_string($_POST, 'id');
    $name = input_string($_POST, 'name');
    $label = input_string($_POST, 'label') !== "" ? input_string($_POST, 'label') : null;
    $show_in_lists = input_string($_POST, 'show_in_lists') === "on" ? 1 : 0;
    $is_tracked = input_string($_POST, 'is_tracked') === "on" ? 1 : 0;

    // Further validate.  On error, stop and return error message.
    switch(false) {
    // $id must be all numbers or the word "new"
    case $id === "new" || positive_int($id) !== null:
        return array('msg'=>"Identifiant de fonctionnalité non valide \"" . h($id) . "\"", 'lvl'=>"failure");
    // $name cannot be blank
    case $name !== "":
        return array('msg'=>"Le nom de la fonctionnalité est obligatoire", 'lvl'=>"failure");
    }
    // $label can be blank.
    // END error check

    if ($id === "new") {
        // Adding a new server
        $sql = "INSERT INTO `features` (`name`, `label`, `show_in_lists`, `is_tracked`) VALUES (?, ?, ?, ?)";
        $params = array("ssii", $name, $label, $show_in_lists, $is_tracked);
        $op = "ajoutée";
    } else {
        // Editing an existing server
        $sql = "UPDATE `features` SET `name`=?, `label`=?, `show_in_lists`=?, `is_tracked`=? WHERE `ID`=?";
        $params = array("ssiii", $name, $label, $show_in_lists, $is_tracked, $id);
        $op = "mise à jour";
    }

    db_connect($db);
    $safe_name = h($name);
    try {
        $query = $db->prepare($sql);
        $query->bind_param(...$params);
        $query->execute();
        $query->close();
        $safe_label = $label !== null ? " (" . h($label) . ")" : "";
        $response_msg = array('msg' => "{$safe_name}{$safe_label} : fonctionnalité {$op}.", 'lvl' => "success");
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $response_msg = array('msg' => "({$safe_name}) Erreur de base de données.  Vérifiez que le nom est unique et pas trop long.", 'lvl' => "failure");
    }

    $db->close();

    return $response_msg;
} // END function db_process()

/**
 * Delete feature from DB by feature's ID.
 *
 * @return array success/error message and page to return to.
 */
function db_delete_feature() {
    // validate
    clean_post();
    switch (false) {
    case isset($_POST['name']):
    case isset($_POST['id']) && positive_int($_POST['id']) !== null:
        // Do not process
        return array('msg' => "Demande de suppression non valide.", 'lvl' => "failure");
    }

    $name = h($_POST['name']);
    $id = $_POST['id'];

    db_connect($db);
    $sql = "DELETE FROM `features` WHERE `id`=?";
    $params = array("i", $id);
    try {
        $query = $db->prepare($sql);
        $query->bind_param(...$params);
        $query->execute();
        $query->close();
        $response_msg = array('msg' => "{$name} supprimée", 'lvl' => "success");
    } catch (mysqli_sql_exception $e) {
        error_log($e->getMessage());
        $response_msg = array('msg' => "({$name}) Erreur de base de données.", 'lvl' => "failure");
    }

    $db->close();

    return $response_msg;
} //END function delete_feature()

/**
 * Get features table results from DB based on $page and $search_token.
 *
 * Used via POST/AJAX.  Page depends on constant ROWS_PER_PAGE, defined in common.php
 * Result set is a single page subset of the Features table.
 *
 * @param string $page Page number of result subset.
 * @param string $search_token Feature's `name` column search string for DB lookup.
 * @return array ['alert'] => alert to display, ['features'] => DB result set, ['last_page'] => final page number in DB result set.
 */
function db_get_page_data($page, $search_token="") {
    $rows_per_page = ROWS_PER_PAGE;  // defined in common.php
    $first_row = ($page-1) * $rows_per_page;  // starting row, zero based.
    $results = array();

    // Used in 'feature_list' query.  Constrain query by search token or select entire table.
    list($where, $order_by, $search) = features_search_clause($search_token);
    $types = str_repeat("s", count($search));
    $params['feature_list'] = array($types . "ii", ...$search, ...array($first_row, $rows_per_page));
    $params['feature_count'] = empty($search) ? null : array($types, ...$search);

    // Query to get current page of features
    $sql['feature_list'] = <<<SQL
    SELECT * FROM `features`
    {$where}
    {$order_by}
    LIMIT ?, ?
    SQL;

    // Query for how many features are in the DB. (to determine how many pages there are)
    $sql['feature_count'] = "SELECT COUNT(*) FROM `features` {$where}";

    db_connect($db);
    // Run query to get features for current page
    $query = $db->prepare($sql['feature_list']);
    $query->bind_param(...$params['feature_list']);
    $query->execute();
    $query->bind_result($r_id, $r_name, $r_label, $r_lists, $r_tracked);
    while ($query->fetch()) {
        $results[] = array(
            'id' => $r_id,
            'name' => $r_name,
            'label' => $r_label,
            'show_in_lists' => $r_lists,
            'is_tracked' => $r_tracked
        );
    }
    $query->close();

    // Run query to get feature count and determine how many pages there are.
    $query = $db->prepare($sql['feature_count']);
    if (!is_null($params['feature_count'])) $query->bind_param(...$params['feature_count']);
    $query->execute();
    $query->bind_result($r_count);
    $query->fetch();

    $total_pages = intval(ceil($r_count / $rows_per_page));

    $alert = "";  // mysqli throws an exception on errors.

    $query->close();
    $db->close();

    return array('alert' => $alert, 'features' => $results, 'last_page' => $total_pages);
} //END function db_get_page_data()
?>
