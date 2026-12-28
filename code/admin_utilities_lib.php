<?php


function suggest_common_features() {
    db_connect($db);
    $sql = <<<SQL
    SELECT servers.name as `server_name`, servers.id, features.name , max( num_users ) as `max` FROM `usage` 
        LEFT JOIN licenses ON `usage`.license_id = licenses.id 
        LEFT JOIN servers ON licenses.server_id = servers.id
        LEFT JOIN features ON licenses.feature_id = features.id
    WHERE servers.id = ?
    GROUP BY servers.name, servers.id, features.name  ORDER BY servers.name, features.name;
    SQL;
    
    $num_users = (int) input_string($_GET, 'min_users', "0");
    $server_id = positive_int(input_string($_GET, 'server')) ?? 0;

    $stmt = $db->prepare($sql); 
    $stmt->bind_param("i", $server_id ); 
    $stmt->execute();
    $result = $stmt->get_result();
    
    
    // Start a new html_table
    $table = new html_table(array('class'=>"table alt-rows-bgcolor"));
    $config_string = "";
    
    // Define the table header
    $col_headers = array("Serveur", "Fonctionnalité", "Maximum utilisé");
    $table->add_row($col_headers, array(), "th");

    
    while ($row = $result->fetch_assoc()) {
        if( $row['max'] >= $num_users  ){
            $table->add_row(array(
                h($row['server_name']),
                h($row['name']),
                h($row['max'])
            ));
            
            $config_string .= "\t" . var_export($row['name'], true) . " => [ \"show\" => true, \"track\"=>true ]," . PHP_EOL ;
            
        }else{
            $config_string .= "\t" . var_export($row['name'], true) . " => [ \"show\" => false, \"track\"=>true ]," . PHP_EOL ;
        }
        
        
    }

    $stmt->close();
    $db->close();
    

    $config_string = h($config_string);

    print <<< HTML
    <h1>Fonctionnalités utilisées</h1>
    <hr />
    <p>Fonctionnalités déjà utilisées et maximum d'utilisations simultanées, avec un bloc à recopier dans la liste commune des fonctionnalités.</p>
    
    {$table->get_html()}
    <pre>""=>[
    {$config_string}],</pre>
    HTML;


    
}