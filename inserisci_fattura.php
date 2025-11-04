<?php
session_start();
include 'config.php';
if (!function_exists('genera_scadenze')) {
    include 'funzioni.php'; 
}

// Configurazione base per sicurezza e gestione errori
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);


if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

if (!isset($conn) || $conn->connect_error) {
    die("<h1>? Errore critico: Connessione al DB non disponibile.</h1>");
}

$message = '';
$error = '';
$title = "Inserisci Nuova Fattura";

// --- RECUPERO CLIENTI ESISTENTI ---
$clienti_result = $conn->query("SELECT id_cliente, ragione_sociale, modalita_pagamento_default FROM clienti ORDER BY ragione_sociale ASC");
$clienti = $clienti_result ? $clienti_result->fetch_all(MYSQLI_ASSOC) : [];
$no_clienti_found = empty($clienti);

// Variabili per mantenere i valori del form in caso di errore
$id_cliente_fk = $numero_fattura = $data_fattura = $importo_totale = $importo_acconto = $modalita_pagamento = '';
$ragione_sociale_cliente = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$no_clienti_found) {
    // Recupera i dati
    $id_cliente_fk = (int)$_POST['id_cliente_fk'] ?? NULL;
    $numero_fattura = trim($_POST['numero_fattura'] ?? '');
    $data_fattura = trim($_POST['data_fattura'] ?? '');
    $importo_totale = (float)str_replace(',', '.', $_POST['importo_totale'] ?? 0);
    $importo_acconto = (float)str_replace(',', '.', $_POST['importo_acconto'] ?? 0);
    $modalita_pagamento = trim($_POST['modalita_pagamento'] ?? '');

    // CALCOLO IMPORTANTE: Importo su cui basare le scadenze
    $importo_residuo = $importo_totale - $importo_acconto;

    // VALIDAZIONE
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $data_fattura)) {
        $error = "Formato Data Fattura non valido. Utilizzare il selettore del calendario.";
    } elseif (empty($id_cliente_fk) || empty($numero_fattura) || empty($data_fattura) || $importo_totale <= 0 || $importo_residuo < 0 || empty($modalita_pagamento)) {
        $error = "Tutti i campi (incluso Cliente/Modalità) sono obbligatori. L'acconto non può superare l'importo totale.";
    } else {
        
        // 1. RECUPERA NOME CLIENTE (Correzione bug 500)
        $stmt_cliente = $conn->prepare("SELECT ragione_sociale FROM clienti WHERE id_cliente = ?");
        $stmt_cliente->bind_param("i", $id_cliente_fk);
        $stmt_cliente->execute();
        $stmt_cliente->bind_result($ragione_sociale_cliente);
        $stmt_cliente->fetch();
        $stmt_cliente->close();

        if (empty($ragione_sociale_cliente)) {
            $error = "? Errore: Ragione Sociale cliente non trovata.";
        } else {
            // 2. INSERIMENTO FATTURA
            $stmt = $conn->prepare("INSERT INTO fatture (id_cliente_fk, ragione_sociale, numero_fattura, data_fattura, importo_totale, importo_acconto) 
                                    VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("isdsdd", $id_cliente_fk, $ragione_sociale_cliente, $numero_fattura, $data_fattura, $importo_totale, $importo_acconto); 
            
            if ($stmt->execute()) {
                $last_id = $stmt->insert_id;
                
                // 3. GENERAZIONE SCADENZA
                if (!genera_scadenze($conn, $last_id, $importo_residuo, $data_fattura, $modalita_pagamento)) {
                     $error = "ERRORE: La fattura è stata salvata (ID: {$last_id}), ma la scadenza non è stata generata correttamente.";
                } else {
                     // SUCCESSO: Manteniamo l'utente sulla pagina e resettiamo i campi
                     $message = "? Fattura N. **{$numero_fattura}** salvata e scadenza generata con successo!";
                     // Reset dei campi per un nuovo inserimento rapido
                     $id_cliente_fk = $numero_fattura = $data_fattura = $importo_totale = $importo_acconto = $modalita_pagamento = '';
                }
                
            } else {
                $error = "? Errore durante l'inserimento nel DB: La fattura potrebbe essere già esistente. Dettaglio: " . $conn->error;
            }
            $stmt->close();
        }
    }
}

// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
        <h2 class="mb-4 text-dark">?? <?php echo $title; ?></h2>
        
        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <?php echo $message; ?>
                <hr>
                Vuoi inserire un'altra fattura o **modificare le scadenze manuali**?<br>
                <a href="inserisci_fattura.php" class="btn btn-sm btn-success me-2">? Inserisci Nuova</a>
                <a href="assegna_scadenze.php" class="btn btn-sm btn-outline-success">?? Vai alle Scadenze (Modifica Cambiali/Assegni)</a>
            </div>
        <?php endif; ?>
        <?php if ($error): ?>
            <div class="alert alert-danger" role="alert"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($no_clienti_found): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <strong>Attenzione!</strong> Non ci sono clienti registrati. <br>
                Per inserire una fattura, devi prima <a href="gestisci_clienti.php" class="alert-link fw-bold">Gestire l'Anagrafica Clienti (Passo 1)</a>.
            </div>
            <a href="dashboard.php" class="btn btn-outline-secondary">Torna alla Dashboard</a>

        <?php else: ?>
        
        <form method="POST">
            <div class="row">
                <div class="col-md-9 mb-3">
                    <label for="id_cliente_fk" class="form-label">Cliente (Ragione Sociale):</label>
                    <select class="form-select" id="id_cliente_fk" name="id_cliente_fk" required onchange="fetchClienteData(this.value)">
                        <option value="">-- Seleziona un Cliente --</option>
                        <?php foreach ($clienti as $cliente): ?>
                            <option value="<?php echo $cliente['id_cliente']; ?>">
                                <?php echo htmlspecialchars($cliente['ragione_sociale']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 mb-3 d-flex align-items-end">
                    <a href="gestisci_clienti.php" class="btn btn-outline-secondary w-100">Nuovo Cliente</a>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="modalita_pagamento" class="form-label">Modalità di Pagamento (Pre-compilata):</label>
                    <select class="form-select" id="modalita_pagamento" name="modalita_pagamento" required>
                        <option value="">Seleziona un Cliente per caricare</option>
                        <?php 
                        $modalita_opzioni = [
                            'Bonifico 30', 'Bonifico 60', 'Bonifico 90',
                            'Contanti', 'RIBA 30', 'RIBA 60', 'RIBA 90', 
                            'RIBA 30-60', 'RIBA 30-60-90', 'Cambiale', 'Assegno', 
                            'Rimessa Diretta'
                        ];
                        foreach ($modalita_opzioni as $opt): ?>
                            <option value="<?php echo $opt; ?>"><?php echo $opt; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="data_fattura" class="form-label">Data Fattura:</label>
                    <input type="date" class="form-control" id="data_fattura" name="data_fattura" value="<?php echo htmlspecialchars($data_fattura); ?>" required>
                </div>
            </div>

            <div class="row">
                 <div class="col-md-4 mb-3">
                    <label for="numero_fattura" class="form-label">Numero Fattura:</label>
                    <input type="text" class="form-control" id="numero_fattura" name="numero_fattura" value="<?php echo htmlspecialchars($numero_fattura); ?>" required>
                </div>
                
                <div class="col-md-4 mb-3">
                    <label for="importo_totale" class="form-label">Importo Totale (€):</label>
                    <input type="number" step="0.01" class="form-control" id="importo_totale" name="importo_totale" value="<?php echo htmlspecialchars($importo_totale); ?>" required>
                </div>

                <div class="col-md-4 mb-3">
                    <label for="importo_acconto" class="form-label">Importo Acconto (€):</label>
                    <input type="number" step="0.01" class="form-control" id="importo_acconto" name="importo_acconto" value="<?php echo htmlspecialchars($importo_acconto ?: '0.00'); ?>">
                </div>

            </div>
            
            <button type="submit" class="btn btn-success w-100 mt-3">Salva e Genera Scadenza</button>
        </form>
        
        <hr class="my-4">
        <a href="dashboard.php" class="btn btn-outline-secondary">Torna alla Dashboard</a>

        <?php endif; ?>
    </div>

    <script>
        function fetchClienteData(idCliente) {
            if (!idCliente) {
                document.getElementById('modalita_pagamento').value = '';
                return;
            }

            fetch('fetch_cliente_data.php?id_cliente=' + idCliente)
                .then(response => response.json())
                .then(data => {
                    if (data.modalita_pagamento) {
                        document.getElementById('modalita_pagamento').value = data.modalita_pagamento;
                    } else {
                        document.getElementById('modalita_pagamento').value = 'Rimessa Diretta';
                    }
                })
                .catch(error => {
                    console.error('Errore nel recupero dati del cliente:', error);
                    alert('Impossibile caricare i dati predefiniti del cliente.');
                });
        }
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>