<?php
session_start();
include 'config.php';
include 'funzioni.php'; 

// Disattiva la visualizzazione degli errori dopo il debug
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
$title = "Modifica Scadenze Fattura";
$id_fattura = (int)$_GET['id_fattura'] ?? 0;

if ($id_fattura === 0) {
    die("<div class='alert alert-danger'>ID Fattura non specificato.</div>");
}


// --- GESTIONE AGGIORNAMENTO SCADENZE (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id_fattura > 0) {
    $scadenze_raw = $_POST['scadenze'] ?? [];
    $rows_inserted = 0;

    try {
        // 1. Elimina le vecchie scadenze per quella fattura (FIX STABILITÀ: Usa prepared statement)
        $stmt_del = $conn->prepare("DELETE FROM scadenze WHERE id_fattura_fk = ?");
        $stmt_del->bind_param("i", $id_fattura);
        $stmt_del->execute();
        $stmt_del->close();
    
        // 2. Inserisci le nuove scadenze (modificate/splittate)
        if (!empty($scadenze_raw)) {
            $stmt = $conn->prepare("INSERT INTO scadenze (id_fattura_fk, data_scadenza, importo_rata, modalita_pagamento) VALUES (?, ?, ?, ?)");
            
            foreach ($scadenze_raw as $scadenza) {
                $data_scadenza = trim($scadenza['data'] ?? '');
                $importo_rata = (float)str_replace(',', '.', $scadenza['importo'] ?? 0); 
                $modalita = trim($scadenza['modalita'] ?? ''); 
                
                // === FIX CAMBIALE/ASSEGNO: Se il campo è vuoto, usa un ENUM valido come fallback ===
                // Questo previene l'errore 'Data truncated' se l'utente lascia il campo vuoto.
                if (empty($modalita)) {
                     $modalita = 'Cambiale'; 
                }

                if (!empty($data_scadenza) && $importo_rata > 0) {
                    $stmt->bind_param("isds", $id_fattura, $data_scadenza, $importo_rata, $modalita);
                    if ($stmt->execute()) {
                        $rows_inserted++;
                    } else {
                        error_log("SQL Error on INSERT: " . $conn->error);
                    }
                }
            }
            $stmt->close();
        }
        
        $message = "? Scadenze aggiornate con successo! {$rows_inserted} rate salvate.";
        
        // Ricarichiamo la pagina per aggiornare i dati dopo il POST
        header("Location: modifica_scadenze.php?id_fattura={$id_fattura}&message=" . urlencode($message));
        exit;

    } catch (Exception $e) {
        $error = "? Errore critico durante l'aggiornamento: " . $e->getMessage();
    }
}


// --- RECUPERO DATI FATTURA E SCADENZE ATTUALI ---
$fattura = null;
$importo_residuo = 0.00;
$totale_scadenze_assegnate = 0.00;

// Query per recuperare la fattura e il totale rate assegnate
$fattura_stmt = $conn->prepare("SELECT f.*, 
                                COALESCE(SUM(s.importo_rata), 0.00) as totale_scadenze_assegnate
                                FROM fatture f 
                                LEFT JOIN scadenze s ON f.id_fattura = s.id_fattura_fk
                                WHERE f.id_fattura = ?
                                GROUP BY f.id_fattura");
$fattura_stmt->bind_param("i", $id_fattura);
$fattura_stmt->execute();
$result_fattura = $fattura_stmt->get_result();
$fattura = $result_fattura->fetch_assoc();
$fattura_stmt->close();

if ($fattura) {
    $importo_residuo = $fattura['importo_totale'] - $fattura['importo_acconto'];
    $totale_scadenze_assegnate = $fattura['totale_scadenze_assegnate'];
}


// Recupera le singole rate esistenti
$scadenze_result = $conn->query("SELECT * FROM scadenze WHERE id_fattura_fk = {$id_fattura} ORDER BY data_scadenza ASC");
$scadenze_attuali = $scadenze_result ? $scadenze_result->fetch_all(MYSQLI_ASSOC) : [];


// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
    <h2 class="mb-4 text-dark">?? Modifica Scadenze</h2>
    
    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?php echo $error; ?></div><?php endif; ?>
    <?php if (isset($_GET['message'])): ?><div class="alert alert-success" role="alert"><?php echo htmlspecialchars($_GET['message']); ?></div><?php endif; ?>

    <?php if ($fattura): ?>
        <div class="card p-3 mb-4 border-start border-primary shadow-sm">
            <h5 class="card-title text-primary">Dettagli Fattura N. <?php echo htmlspecialchars($fattura['numero_fattura']); ?></h5>
            <div class="row small">
                <div class="col-md-4">
                    **Cliente:** <?php echo htmlspecialchars($fattura['ragione_sociale']); ?><br>
                    **Data Fattura:** <?php echo date('d/m/Y', strtotime($fattura['data_fattura'])); ?>
                </div>
                <div class="col-md-4">
                    **Importo Totale:** € <?php echo number_format($fattura['importo_totale'], 2, ',', '.'); ?><br>
                    **Acconto Pagato:** € <?php echo number_format($fattura['importo_acconto'], 2, ',', '.'); ?>
                </div>
                <div class="col-md-4">
                    **Importo Residuo:** <span class="fw-bold fs-5 text-success">€ <?php echo number_format($importo_residuo, 2, ',', '.'); ?></span><br>
                    <span class="text-danger">Totale Rate Assegnate: € <?php echo number_format($totale_scadenze_assegnate, 2, ',', '.'); ?></span>
                </div>
            </div>
        </div>

        <h4 class="mt-4">Definisci Rate (Cambiali/Assegni/Manuali)</h4>
        <p class="text-muted small">Modifica le date e gli importi manualmente. La somma deve essere pari all'Importo Residuo.</p>

        <form method="POST">
            <div id="rate-container">
                <?php 
                $rateIndex = 0;
                if (!empty($scadenze_attuali)): 
                ?>
                    <?php foreach ($scadenze_attuali as $scad): 
                        // RIBA Multple e Bonifici Automatici NON sono modificabili qui
                        $is_automatic = (strpos($scad['modalita_pagamento'], 'RIBA') !== false && strpos($scad['modalita_pagamento'], '-') !== false) || strpos($scad['modalita_pagamento'], 'Bonifico') !== false;
                        $readonly_attr = $is_automatic ? 'readonly' : '';
                        $rateIndex++;
                    ?>
                    <div class="row g-2 mb-2 rate-item" data-index="<?php echo $rateIndex; ?>">
                        <div class="col-md-3">
                            <input type="text" class="form-control form-control-sm" name="scadenze[<?php echo $rateIndex; ?>][modalita]" value="<?php echo htmlspecialchars($scad['modalita_pagamento']); ?>" <?php echo $readonly_attr; ?> required>
                        </div>
                        <div class="col-md-3">
                            <input type="date" class="form-control form-control-sm" name="scadenze[<?php echo $rateIndex; ?>][data]" value="<?php echo htmlspecialchars($scad['data_scadenza']); ?>" <?php echo $readonly_attr; ?> required>
                        </div>
                        <div class="col-md-3">
                            <input type="number" step="0.01" class="form-control form-control-sm rate-importo" name="scadenze[<?php echo $rateIndex; ?>][importo]" value="<?php echo number_format($scad['importo_rata'], 2, '.', ''); ?>" <?php echo $readonly_attr; ?> required>
                        </div>
                        <div class="col-md-3">
                            <?php if (empty($readonly_attr)): ?>
                                <button type="button" class="btn btn-sm btn-danger remove-rate">Rimuovi</button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-secondary" disabled>Automatica</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="alert alert-warning">Nessuna scadenza predefinita trovata. Aggiungi le rate manualmente.</div>
                <?php endif; ?>
            </div>
            
            <div class="mt-4 no-print">
                <button type="button" class="btn btn-sm btn-outline-success" id="add-rate-btn">? Aggiungi Rata Manuale</button>
                <button type="submit" class="btn btn-primary ms-3">Salva e Aggiorna Scadenze</button>
            </div>
        </form>

    <?php else: ?>
        <div class="alert alert-warning">Fattura non trovata. Torna alla Lista Scadenze.</div>
    <?php endif; ?>

    <hr class="my-4">
    <a href="assegna_scadenze.php" class="btn btn-outline-secondary">Torna alla Lista Scadenze</a>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Inizializza l'indice dal numero di rate esistenti
        let rateIndex = <?php echo $rateIndex ?? 0; ?>; 
        const container = document.getElementById('rate-container');

        document.getElementById('add-rate-btn').addEventListener('click', function() {
            rateIndex++;
            const newRow = document.createElement('div');
            newRow.className = 'row g-2 mb-2 rate-item';
            newRow.innerHTML = `
                <div class="col-md-3">
                    <input type="text" class="form-control form-control-sm" name="scadenze[${rateIndex}][modalita]" value="" placeholder="Es: Cambiale 60gg" required>
                </div>
                <div class="col-md-3">
                    <input type="date" class="form-control form-control-sm" name="scadenze[${rateIndex}][data]" required>
                </div>
                <div class="col-md-3">
                    <input type="number" step="0.01" class="form-control form-control-sm rate-importo" name="scadenze[${rateIndex}][importo]" value="0.00" required>
                </div>
                <div class="col-md-3">
                    <button type="button" class="btn btn-sm btn-danger remove-rate">Rimuovi</button>
                </div>
            `;
            container.appendChild(newRow);
            attachRemoveEvents();
        });

        function attachRemoveEvents() {
            document.querySelectorAll('.remove-rate').forEach(button => {
                button.onclick = function() {
                    if (confirm('Sei sicuro di rimuovere questa rata?')) {
                        this.closest('.rate-item').remove();
                    }
                };
            });
        }
        attachRemoveEvents(); 
    });
</script>

<?php include 'end_page.php'; ?>