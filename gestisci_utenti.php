<?php
session_start();
include 'config.php';
include 'funzioni.php'; 

// === CONTROLLO PERMESSI: SOLO L'ADMIN PUÒ ACCEDERE ===
check_permission('admin'); 
// ====================================================

if (!isset($conn) || $conn->connect_error) {
    die("<h1>? Errore critico: Connessione al DB non disponibile.</h1>");
}

$message = '';
$error = '';
$title = "Gestione Utenti (Admin)";

// --- GESTIONE CAMBIO LIVELLO UTENTE (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_level') {
    $id_utente = (int)$_POST['id_utente'];
    $nuovo_livello = trim($_POST['livello'] ?? '');

    // Impedisci all'admin di modificare il proprio livello (sicurezza)
    if ($id_utente === $_SESSION['user_id']) {
        $error = "Non puoi modificare il tuo livello di accesso corrente.";
    } elseif ($nuovo_livello !== 'admin' && $nuovo_livello !== 'utente') {
        $error = "Livello non valido.";
    } else {
        $stmt = $conn->prepare("UPDATE utenti SET livello_accesso = ? WHERE id_utente = ?");
        $stmt->bind_param("si", $nuovo_livello, $id_utente);
        
        if ($stmt->execute()) {
            $message = "? Livello utente aggiornato a '{$nuovo_livello}'.";
        } else {
            $error = "? Errore durante l'aggiornamento: " . $conn->error;
        }
        $stmt->close();
    }
}


// --- RECUPERO TUTTI GLI UTENTI (Escluso l'utente loggato) ---
$stmt_utenti = $conn->prepare("SELECT id_utente, username, livello_accesso FROM utenti WHERE id_utente != ? ORDER BY username ASC");
$stmt_utenti->bind_param("i", $_SESSION['user_id']);
$stmt_utenti->execute();
$result_utenti = $stmt_utenti->get_result();
$utenti = $result_utenti->fetch_all(MYSQLI_ASSOC);

// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
        <h2 class="mb-4 text-dark">?? Gestione Utenti (Area Admin)</h2>
        
        <?php if ($message): ?><div class="alert alert-success" role="alert"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo $error; ?></div><?php endif; ?>

        <div class="card p-4 shadow-sm">
            <h5 class="card-title">Elenco Utenti Registrati (<?php echo count($utenti); ?>)</h5>
            
            <?php if (!empty($utenti)): ?>
                <div class="table-responsive">
                <table class="table table-striped table-sm">
                    <thead class="table-dark">
                        <tr>
                            <th>Username</th>
                            <th>Livello Corrente</th>
                            <th>Modifica Livello</th>
                            <th>Azione</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($utenti as $utente): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($utente['username']); ?></td>
                            <td><span class="badge bg-<?php echo ($utente['livello_accesso'] === 'admin' ? 'danger' : 'success'); ?>"><?php echo htmlspecialchars($utente['livello_accesso']); ?></span></td>
                            <td>
                                <form method="POST" class="d-flex">
                                    <input type="hidden" name="action" value="update_level">
                                    <input type="hidden" name="id_utente" value="<?php echo $utente['id_utente']; ?>">
                                    <select name="livello" class="form-select form-select-sm me-2" required>
                                        <option value="utente" <?php echo ($utente['livello_accesso'] === 'utente' ? 'selected' : ''); ?>>Utente Standard</option>
                                        <option value="admin" <?php echo ($utente['livello_accesso'] === 'admin' ? 'selected' : ''); ?>>Amministratore</option>
                                    </select>
                            </td>
                            <td>
                                    <button type="submit" class="btn btn-warning btn-sm" onclick="return confirm('Confermi l\'aggiornamento del permesso per <?php echo $utente['username']; ?>?');">Aggiorna</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php else: ?>
                <div class="alert alert-info">Nessun altro utente registrato.</div>
            <?php endif; ?>
        </div>

<?php include 'end_page.php'; ?>