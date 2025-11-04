<?php
// DATI DI CONNESSIONE AL DATABASE SU HOSTING ARUBA
define('DB_HOST', '89.46.111.192');      
define('DB_USER', 'Sql1699041'); 
define('DB_PASS', 'Massimo1977!');    
define('DB_NAME', 'Sql1699041_1');               

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    die("Connessione al Database fallita: " . $conn->connect_error);
}
$conn->set_charset("utf8");

// Funzione di reindirizzamento anti-loop
function redirect($url) {
    $base_path = 'https://www.memsc.it/gestionale_scadenze/'; 
    
    if (strpos($url, 'http') === 0 || strpos($url, '/') === 0) {
        $final_url = $url;
    } else {
        $final_url = $base_path . $url;
    }
    
    header("Location: " . $final_url);
    exit();
}
?>