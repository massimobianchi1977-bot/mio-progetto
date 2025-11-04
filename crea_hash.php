<?php
// Sostituisci "LaMiaPasswordSegreta" con la password che hai scelto!
$password_in_chiaro = 'Mael2012!'; 

// Genera l'hash criptato
$hash_generato = password_hash($password_in_chiaro, PASSWORD_DEFAULT);

echo "<h2>COPIA QUESTO HASH:</h2>";
echo "<textarea rows='3' cols='60'>" . htmlspecialchars($hash_generato) . "</textarea>";
echo "<p>Ora puoi eliminare questo file.</p>";
?>