<?php
session_start();
include 'config.php';

ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

if (isset($_SESSION['user_id'])) {
    redirect('dashboard.php');
}

if (!isset($conn) || $conn->connect_error) {
    die("<h1>❌ Errore critico: Connessione al DB non disponibile.</h1>");
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $conn->prepare("SELECT id_utente, password_hash, livello_accesso FROM utenti WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($user = $result->fetch_assoc()) {
        $hash_dal_db = $user['password_hash'];

        // VERIFICA SHA1
        if (sha1($password) === $hash_dal_db) { 
            
            $_SESSION['user_id'] = $user['id_utente'];
            $_SESSION['username'] = $username;
            $_SESSION['livello'] = $user['livello_accesso'];
            
            redirect('dashboard.php');
            
        } else {
            $error = "Password non corretta.";
        }
    } else {
        $error = "Nome utente non trovato.";
    }
    $stmt->close();
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accedi al Gestionale</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background-color: #e9ecef; 
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .login-container {
            max-width: 400px;
            padding: 30px;
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body>
    <div class="login-container">
        <h2 class="mb-4 text-center text-primary">Accesso Gestione Scadenze</h2>
        
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <input type="text" class="form-control" id="username" name="username" 
                        value="<?php echo htmlspecialchars($username ?? 'admin'); ?>" required>
            </div>
            
            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            
            <button type="submit" class="btn btn-primary w-100">Accedi</button>
            
            <hr class="my-4">
            <p class="text-center">Non hai un account? <a href="registra.php">Registrati ora</a></p>

        </form>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>