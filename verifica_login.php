<?php
include 'config.php'; // Include la connessione al DB

// 1. LA TUA PASSWORD IN CHIARO (QUELLA CHE DIGITI)
$password_che_hai_digitato = 'Mael2012!'; 

// 2. RECUPERA L'HASH ESATTO DAL DATABASE
$query = "SELECT password_hash FROM utenti WHERE username = 'admin'";
$result = $conn->query($query);
$utente = $result->fetch_assoc();

if ($utente) {
    $hash_dal_db = $utente['password_hash'];

    echo "<h1>TEST DI VERIFICA HASH</h1>";
    echo "Password in Chiaro Usata: " . $password_che_hai_digitato . "<br>";
    echo "Hash letto dal DB: " . $hash_dal_db . "<br><hr>";

    // 3. ESEGUI IL CONFRONTO CRITICO
    if (password_verify($password_che_hai_digitato, $hash_dal_db)) {
        echo "<h2 style='color: green;'>✅ CONFRONTO RIUSCITO! La password è corretta.</h2>";
        echo "<p>Se il confronto riesce ma l'accesso fallisce, il problema è nel file login.php.</p>";
    } else {
        echo "<h2 style='color: red;'>❌ CONFRONTO FALLITO. L'hash nel DB NON CORRISPONDE alla password digitata.</h2>";
        echo "<p>Ciò significa che l'hash è stato copiato male, troncato o generato in modo errato.</p>";
    }
} else {
    echo "Errore: Utente 'admin' non trovato nel database. Controlla la tabella 'utenti'.";
}
?>