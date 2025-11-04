<?php
include 'config.php';
if ($conn->connect_error) {
    die("❌ ERRORE DI CONNESSIONE DB: " . $conn->connect_error);
}
// Esegue una scrittura di test
$test_insert = $conn->query("INSERT INTO utenti (username, password_hash, livello_accesso) VALUES ('test_finale', 'HASH_TEST', 'utente')");

if ($test_insert) {
    echo "<h1>✅ TEST CONFERMATO: SCRITTURA E CONNESSIONE OK!</h1>";
    echo "<p>Il problema è solo nei file di login. Elimina l'utente 'test_finale' dal DB ora.</p>";
} else {
    echo "❌ ERRORE DI SCRITTURA: La connessione è attiva, ma l'utente DB non ha permessi per scrivere. Controlla i permessi.";
}
?>