<?php
session_start();
include 'config.php';
include 'funzioni.php'; 

if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

if (!isset($conn) || $conn->connect_error) {
    die("<h1>? Errore critico: Connessione al DB non disponibile.</h1>");
}

$message = '';
$error = '';
$title = "Gestione Anagrafica Clienti";

// Array delle opzioni di pagamento (per validazione e select)
$modalita_opzioni = [
    'Bonifico 30', 'Bonifico 60', 'Bonifico 90',
    'Contanti', 'RIBA 30', 'RIBA 60', 'RIBA 90', 
    'RIBA 30-60', 'RIBA 30-60-90', 'Cambiale', 'Assegno', 
    'Rimessa Diretta'
];


// === 1. LOGICA IMPORTAZIONE CSV (NUOVA) ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_csv') {
    if (!isset($_FILES['clienti_csv']) || $_FILES['clienti_csv']['error'] != UPLOAD_ERR_OK) {
        $error = "Errore durante il caricamento del file CSV.";
    } else {
        $inputFileName = $_FILES['clienti_csv']['tmp_name'];
        $fileHandle = fopen($inputFileName, 'r');
        $importate_successo = 0;
        $importate_fallite = 0;
        
        $delimiter = ';'; // Delimitatore punto e virgola
        $enclosure = '"';
        $escape = '\\';

        // Salta l'intestazione (Riga 1)
        fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape); 

        $stmt = $conn->prepare("INSERT INTO clienti (ragione_sociale, partita_iva, telefono, email, modalita_pagamento_default, note_contatti) VALUES (?, ?, ?, ?, ?, ?)");

        while (($data = fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape)) !== FALSE) {
            
            // Mappatura colonnes (Ordine: 0: Ragione Sociale, 1: P.IVA, 2: Telefono, 3: Email, 4: Modalita Default, 5: Note)
            $ragione_sociale = trim($data[0] ?? '');
            $p_iva = trim($data[1] ?? '');
            $telefono = trim($data[2] ?? '');
            $email = trim($data[3] ?? '');
            $modalita_default = trim($data[4] ?? 'Rimessa Diretta'); // Default se non specificato
            $note_contatti = trim($data[5] ?? '');
            
            // Validazione minima (Ragione Sociale e Modalità devono essere presenti e Modalità deve essere valida)
            if (empty($ragione_sociale) || !in_array($modalita_default, $modalita_opzioni)) {
                $importate_fallite++;
                continue; 
            }
            
            // Inserimento (se fallisce, è probabilmente un 'Duplicate Entry' - Ragione Sociale UNIQUE)
            $stmt->bind_param("ssssss", $ragione_sociale, $p_iva, $telefono, $email, $modalita_default, $note_contatti); 
            
            if ($stmt->execute()) {
                $importate_successo++;
            } else {
                $importate_fallite++;
            }
        }
        
        fclose($fileHandle);
        $message = "? Importazione CSV completata. Inseriti: {$importate_successo}. Falliti/Saltati (Duplicati): {$importate_fallite}.";
        $stmt->close();
    }
}


// === 2. LOGICA INSERIMENTO MANUALE/MODIFICA/ELIMINAZIONE (POST) ===

// Logica Inserimento Manuale (add)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $ragione_sociale = trim($_POST['ragione_sociale'] ?? '');
    $p_iva = trim($_POST['partita_iva'] ?? '');
    $telefono = trim($_POST['telefono'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $note_contatti = trim($_POST['note_contatti'] ?? '');
    $modalita_default = trim($_POST['modalita_pagamento_default'] ?? 'Rimessa Diretta');

    if (empty($ragione_sociale) || empty($modalita_default)) {
        $error = "Ragione Sociale e Modalità di Pagamento predefinita sono obbligatorie.";
    } else {
        $stmt = $conn->prepare("INSERT INTO clienti (ragione_sociale, partita_iva, telefono, email, note_contatti, modalita_pagamento_default) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssss", $ragione_sociale, $p_iva, $telefono, $email, $note_contatti, $modalita_default); 
        
        if ($stmt->execute()) {
            $message = "? Cliente '{$ragione_sociale}' inserito con successo!";
        } else {
            $error = "? Errore: Cliente già esistente o problema nel DB. (" . $conn->error . ")";
        }
        $stmt->close();
    }
}

// Logica Eliminazione Cliente (delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id_cliente = (int)$_POST['id_cliente'];
    
    $check_stmt = $conn->prepare("SELECT COUNT(*) FROM fatture WHERE id_cliente_fk = ?");
    $check_stmt->bind_param("i", $id_cliente);
    $check_stmt->execute();
    $check_stmt->bind_result($count);
    $check_stmt->fetch();
    $check_stmt->close();

    if ($count > 0) {
        $error = "? Impossibile eliminare: Ci sono {$count} fatture collegate a questo cliente.";
    } else {
        $delete_stmt = $conn->prepare("DELETE FROM clienti WHERE id_cliente = ?");
        $delete_stmt->bind_param("i", $id_cliente);
        if ($delete_stmt->execute()) {
            $message = "? Cliente eliminato con successo!";
        } else {
            $error = "? Errore durante l'eliminazione: " . $conn->error;
        }
        $delete_stmt->close();
    }
}


// === RECUPERO CLIENTI ESISTENTI PER LA TABELLA ===
$clienti_result = $conn->query("SELECT * FROM clienti ORDER BY ragione_sociale ASC");
$clienti = $clienti_result ? $clienti_result->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        /* ... (CSS omesso per brevità) ... */
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    
    <h2 class="mb-4 text-dark">?? <?php echo $title; ?></h2>
    
    <?php if ($message): ?><div class="alert alert-success" role="alert"><?php echo $message; ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo $error; ?></div><?php endif; ?>

    <div class="card p-4 mb-4 border-info">
        <h5 class="card-title text-info">?? Importa Clienti da CSV</h5>
        <p class="small text-muted">Il file CSV (delimitato da ;) deve seguire l'ordine: **Ragione Sociale; P.IVA; Telefono; Email; Modalità Default; Note**.</p>
        <form method="POST" enctype="multipart/form-data" class="row g-3">
            <input type="hidden" name="action" value="import_csv">
            
            <div class="col-md-9">
                <input type="file" class="form-control" name="clienti_csv" accept=".csv" required>
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-info w-100">Carica e Importa</button>
            </div>
        </form>
    </div>

    <div class="card p-4 mb-4 border-primary">
        <h5 class="card-title text-dark">? Inserisci Nuovo Cliente (Manuale)</h5>
        <form method="POST" class="row g-3">
            <input type="hidden" name="action" value="add">
            
            <div class="col-md-6">
                <label for="ragione_sociale" class="form-label">Ragione Sociale <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="ragione_sociale" name="ragione_sociale" required>
            </div>
            
            <div class="col-md-3">
                <label for="partita_iva" class="form-label">Partita IVA</label>
                <input type="text" class="form-control" id="partita_iva" name="partita_iva">
            </div>
            
            <div class="col-md-3">
                <label for="telefono" class="form-label">Telefono</label>
                <input type="text" class="form-control" id="telefono" name="telefono">
            </div>
            
            <div class="col-md-6">
                <label for="email" class="form-label">Email</label>
                <input type="email" class="form-control" id="email" name="email">
            </div>
            
            <div class="col-md-3">
                <label for="modalita_pagamento_default" class="form-label">Modalità Pagamento Default <span class="text-danger">*</span></label>
                <select class="form-select" id="modalita_pagamento_default" name="modalita_pagamento_default" required>
                    <option value="">Seleziona...</option>
                    <?php foreach ($modalita_opzioni as $opt): ?>
                        <option value="<?php echo $opt; ?>"><?php echo $opt; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label for="note_contatti" class="form-label">Note/Riferimenti Vari</label>
                <textarea class="form-control" id="note_contatti" name="note_contatti" rows="1"></textarea>
            </div>

            
            <div class="col-12 text-end">
                <button type="submit" class="btn btn-primary mt-3">Salva Cliente</button>
            </div>
        </form>
    </div>

    <h4 class="mb-3">Elenco Clienti Registrati (<?php echo count($clienti); ?>)</h4>
    
    <?php if (!empty($clienti)): ?>
        <div class="table-responsive">
        <table class="table table-striped table-hover table-sm">
            <thead class="table-dark">
                <tr>
                    <th>Ragione Sociale</th>
                    <th>P.IVA</th>
                    <th>Telefono</th>
                    <th>Email</th>
                    <th>Modalità Default</th>
                    <th>Note</th>
                    <th>Azione</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($clienti as $cliente): ?>
                <tr>
                    <td><?php echo htmlspecialchars($cliente['ragione_sociale']); ?></td>
                    <td><?php echo htmlspecialchars($cliente['partita_iva']); ?></td>
                    <td><?php echo htmlspecialchars($cliente['telefono']); ?></td>
                    <td><?php echo htmlspecialchars($cliente['email']); ?></td>
                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($cliente['modalita_pagamento_default']); ?></span></td>
                    <td><?php echo htmlspecialchars($cliente['note_contatti']); ?></td>
                    <td>
                        <form method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo cliente?');">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id_cliente" value="<?php echo $cliente['id_cliente']; ?>">
                            <button type="submit" class="btn btn-danger btn-sm" title="Elimina">
                                Elimina
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php else: ?>
        <div class="alert alert-warning">Nessun cliente registrato. Inserisci il primo cliente per procedere.</div>
    <?php endif; ?>

    <hr class="my-4">
    <a href="dashboard.php" class="btn btn-outline-secondary">Torna alla Dashboard</a>
    <a href="inserisci_fattura.php" class="btn btn-primary">Vai a Inserisci Fattura</a>

<?php include 'end_page.php'; ?>