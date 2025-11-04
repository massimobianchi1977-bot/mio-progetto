<?php
session_start();
include 'config.php'; 

if (!isset($conn) || $conn->connect_error) {
    die("<h1>? Errore critico: Connessione al DB non disponibile.</h1>");
}

$message = '';
$error = '';
$username = '';

// CHIAVE DI INVITO SEGRETA: Gestional-Mm-X7zK-25P
$CHIAVE_SEGRETA = "Gestionale-Mm-X7zK-25P"; 

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username_raw = trim($_POST['username'] ?? '');
    $password_raw = $_POST['password'] ?? '';
    $invite_code = $_POST['invite_code'] ?? ''; 
    
    // Controlli di validazione
    if (empty($username_raw) || empty($password_raw) || empty($invite_code)) {
        $error = "Tutti i campi (incluso il Codice di Invito) sono obbligatori.";
    } elseif (strlen($password_raw) < 6) {
        $error = "La password deve contenere almeno 6 caratteri.";
    } 
    // CONTROLLO CODICE SEGRETO
    elseif ($invite_code !== $CHIAVE_SEGRETA) {
        $error = "Codice di Invito non valido. La registrazione è riservata.";
    } 
    else {
        // Se la chiave è corretta, procedi
        $password_hash = SHA1($password_raw); 
        $livello_default = 'utente'; 

        // Inserimento nel database
        $stmt = $conn->prepare("INSERT INTO utenti (username, password_hash, livello_accesso) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $username_raw, $password_hash, $livello_default); 
        
        if ($stmt->execute()) {
            $message = "? Registrazione completata! Puoi accedere ora.";
            $username = '';
        } else {
            if ($conn->errno === 1062) {
                $error = "? Errore: L'username '{$username_raw}' è già in uso.";
            } else {
                $error = "? Errore durante la registrazione: " . $conn->error;
            }
        }
        $stmt->close();
    }
    if (isset($username_raw)) {
        $username = $username_raw;
    }
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrazione Nuovo Utente</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background-color: #e9ecef; 
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .register-container {
            max-width: 450px;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body>
    <div class="register-container">
        <h2 class="mb-4 text-center text-success">Registra Nuovo Utente</h2>
        
        <?php if ($message): ?>
            <div class="alert alert-success" role="alert"><?php echo $message; ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" 
                       value="<?php echo htmlspecialchars($username); ?>" required>
            </div>
            
            <div class="mb-3">
                <label for="password" class="form-label">Password (min. 6 caratteri)</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>

            <div class="mb-4">
                <label for="invite_code" class="form-label">Codice di Invito</label>
                <input type="text" class="form-control" id="invite_code" name="invite_code" required>
            </div>
            
            <button type="submit" class="btn btn-success w-100 mb-3">Registrati</button>
            <hr>
            <a href="login.php" class="btn btn-outline-primary w-100">Torna al Login</a>
        </form>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>