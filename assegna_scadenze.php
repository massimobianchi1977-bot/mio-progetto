<?php
session_start();
include 'config.php';
include 'funzioni.php'; 

if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

if (!isset($conn) || $conn->connect_error) {
    die("<h1>❌ Errore critico: Connessione al DB non disponibile.</h1>");
}

// === LOGICA: Filtri di Ricerca e Stampa ===
$search_fattura = trim($_GET['search_fattura'] ?? '');
$search_cliente = trim($_GET['search_cliente'] ?? '');
$search_date_from = trim($_GET['search_date_from'] ?? ''); 
$search_date_to = trim($_GET['search_date_to'] ?? '');     
$filter_mode = isset($_GET['filter_mode']) ? $_GET['filter_mode'] : 'pending'; // all, pending, paid
$print_mode = isset($_GET['mode']) && $_GET['mode'] === 'print'; 

$message = '';
$error = '';
$conn = $GLOBALS['conn']; 
$oggi = date('Y-m-d'); 

// --- GESTIONE AGGIORNAMENTO STATO DI PAGAMENTO (mark_paid) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_paid') {
    $id_scadenza = (int)$_POST['id_scadenza'];
    $data_pagamento = date('Y-m-d'); 

    $stmt = $conn->prepare("UPDATE scadenze SET stato_pagamento = 'Pagato', data_effettivo_pagamento = ? WHERE id_scadenza = ?");
    $stmt->bind_param("si", $data_pagamento, $id_scadenza);

    if ($stmt->execute()) {
        $message = "✅ Scadenza N. $id_scadenza marcata come PAGATA in data $data_pagamento.";
    } else {
        $error = "❌ Errore durante l'aggiornamento dello stato.";
    }
    $stmt->close();
}

// === NUOVA LOGICA: ELIMINAZIONE FATTURA E SCADENZE ===
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_fattura') {
    $id_fattura = (int)$_POST['id_fattura'];
    
    if ($id_fattura > 0) {
        // 1. Elimina TUTTE le scadenze collegate (necessario per chiave esterna)
        $stmt_del_scad = $conn->prepare("DELETE FROM scadenze WHERE id_fattura_fk = ?");
        $stmt_del_scad->bind_param("i", $id_fattura);
        $stmt_del_scad->execute();
        $stmt_del_scad->close();
        
        // 2. Elimina la fattura
        $stmt_del_fattura = $conn->prepare("DELETE FROM fatture WHERE id_fattura = ?");
        $stmt_del_fattura->bind_param("i", $id_fattura);
        
        if ($stmt_del_fattura->execute()) {
            $message = "✅ Fattura N. {$id_fattura} eliminata con successo (incluse tutte le scadenze collegate).";
        } else {
            $error = "❌ Errore durante l'eliminazione della fattura: " . $conn->error;
        }
        $stmt_del_fattura->close();
    } else {
        $error = "ID Fattura non valido per l'eliminazione.";
    }
}
// --- FINE NUOVA LOGICA DI ELIMINAZIONE ---


// === COSTRUZIONE QUERY PRINCIPALE (Per Visualizzazione e Stampa) ===

$sql_conditions = [];
$sql_types = '';
$sql_params = [];

// 1. Filtro per Stato 
if ($filter_mode === 'pending') {
    $sql_conditions[] = "s.stato_pagamento = 'Da pagare'";
} elseif ($filter_mode === 'paid') {
    $sql_conditions[] = "s.stato_pagamento = 'Pagato'";
}

// 2. Filtro per Numero Fattura
if (!empty($search_fattura)) {
    $sql_conditions[] = "f.numero_fattura LIKE ?";
    $sql_types .= 's';
    $sql_params[] = '%' . $search_fattura . '%';
}

// 3. Filtro per Cliente/Ragione Sociale
if (!empty($search_cliente)) {
    $sql_conditions[] = "f.ragione_sociale LIKE ?";
    $sql_types .= 's';
    $sql_params[] = '%' . $search_cliente . '%';
}

// 4. Filtro per Data Fattura (DA)
if (!empty($search_date_from)) {
    $sql_conditions[] = "f.data_fattura >= ?";
    $sql_types .= 's';
    $sql_params[] = $search_date_from;
}

// 5. Filtro per Data Fattura (A)
if (!empty($search_date_to)) {
    $sql_conditions[] = "f.data_fattura <= ?";
    $sql_types .= 's';
    $sql_params[] = $search_date_to;
}

$where_clause = !empty($sql_conditions) ? ' WHERE ' . implode(' AND ', $sql_conditions) : '';

// Query principale per recuperare le scadenze filtrate
$query_scadenze_list = "
    SELECT s.*, f.ragione_sociale, f.numero_fattura, f.data_fattura, f.importo_totale, f.importo_acconto
    FROM scadenze s 
    JOIN fatture f ON s.id_fattura_fk = f.id_fattura
    {$where_clause}
    ORDER BY f.data_fattura DESC, s.data_scadenza ASC";

$stmt_list = $conn->prepare($query_scadenze_list);

// Esegue il bind dei parametri
if (!empty($sql_params)) {
    $stmt_list->bind_param($sql_types, ...$sql_params);
}

// Esecuzione delle query
$stmt_list->execute();
$result_scadenze = $stmt_list->get_result();


// Query per fatture SENZA scadenze (Solo per modalità Assegnazione - non-stampa)
if (!$print_mode) {
    $query_fatture_assegna = "
        SELECT f.*
        FROM fatture f
        LEFT JOIN scadenze s ON f.id_fattura = s.id_fattura_fk
        WHERE s.id_fattura_fk IS NULL
        ORDER BY f.data_fattura DESC";
    $result_fatture_assegna = $conn->query($query_fatture_assegna);
}

$title = $print_mode ? "Report Scadenze Filtrate" : "Assegna Scadenze / Visualizza Report";

// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
        <h2 class="mb-4 text-dark">3. Visualizza Scadenze</h2>
        
        <div class="mb-3 no-print d-flex justify-content-between align-items-center">
            <div>
                <a href="dashboard.php" class="btn btn-sm btn-outline-secondary me-2">Torna al Menu</a>
                <a href="assegna_scadenze.php?mode=print&search_fattura=<?php echo urlencode($search_fattura); ?>&search_cliente=<?php echo urlencode($search_cliente); ?>&search_date_from=<?php echo urlencode($search_date_from); ?>&search_date_to=<?php echo urlencode($search_date_to); ?>&filter_mode=<?php echo urlencode($filter_mode); ?>" 
                   class="btn btn-sm btn-info" 
                   onclick="window.open(this.href, 'print_window', 'height=600,width=800'); return false;">
                    Stampa Ricerca
                </a>
            </div>
            <div>
                <a href="assegna_scadenze.php?filter_mode=all" class="btn btn-sm btn-<?php echo ($filter_mode === 'all' ? 'primary' : 'outline-primary'); ?> me-1">Tutte</a>
                <a href="assegna_scadenze.php?filter_mode=pending" class="btn btn-sm btn-<?php echo ($filter_mode === 'pending' ? 'primary' : 'outline-primary'); ?> me-1">Da Pagare</a>
                <a href="assegna_scadenze.php?filter_mode=paid" class="btn btn-sm btn-<?php echo ($filter_mode === 'paid' ? 'primary' : 'outline-primary'); ?>">Pagate</a>
            </div>
        </div>
        
        <?php if ($message): ?><div class="alert alert-success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?php echo $error; ?></div><?php endif; ?>


        <?php if (!$print_mode): ?>
        <div class="card p-3 mb-4 no-print">
            <h5 class="card-title">🔍 Filtri Ricerca</h5>
            <form method="GET" action="assegna_scadenze.php">
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <input type="text" name="search_fattura" class="form-control form-control-sm" placeholder="Cerca per N. Fattura" value="<?php echo htmlspecialchars($search_fattura); ?>">
                    </div>
                    <div class="col-md-6">
                        <input type="text" name="search_cliente" class="form-control form-control-sm" placeholder="Cerca per Cliente/Ragione Sociale" value="<?php echo htmlspecialchars($search_cliente); ?>">
                    </div>
                </div>
                
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label form-label-sm d-block">Data Fattura DA:</label>
                        <input type="date" name="search_date_from" class="form-control form-control-sm" value="<?php echo htmlspecialchars($search_date_from); ?>">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label form-label-sm d-block">Data Fattura A:</label>
                        <input type="date" name="search_date_to" class="form-control form-control-sm" value="<?php echo htmlspecialchars($search_date_to); ?>">
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-sm btn-secondary w-100">Applica Filtri</button>
                    </div>
                </div>
                <input type="hidden" name="filter_mode" value="<?php echo htmlspecialchars($filter_mode); ?>">
            </form>
        </div>
        
        
        <?php if (empty($search_fattura) && empty($search_cliente) && empty($search_date_from) && empty($search_date_to)): ?>
            <?php if ($result_fatture_assegna && $result_fatture_assegna->num_rows > 0): ?>
                
                <h4 class="mt-4 mb-3">Fatture da Assegnare (<?php echo $result_fatture_assegna->num_rows; ?>)</h4>
                
                <form method="POST"> 
                    <div class="table-responsive">
                    <table class="table table-striped table-bordered table-sm">
                        <thead class="table-dark">
                            <tr>
                                <th>N. Fattura</th>
                                <th>Ragione Sociale</th>
                                <th>Data</th>
                                <th>Importo Totale (€)</th>
                                <th>Acconto (€)</th>
                                <th>Residuo (€)</th>
                                <th>Mod. Pagamento</th>
                                <th>Azione</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php while ($f = $result_fatture_assegna->fetch_assoc()): 
                            $importo_residuo = $f['importo_totale'] - $f['importo_acconto'];
                        ?>
                            <tr>
                                <td><?php echo htmlspecialchars($f['numero_fattura']); ?></td>
                                <td><?php echo htmlspecialchars($f['ragione_sociale']); ?></td>
                                <td><?php echo date('d/m/Y', strtotime($f['data_fattura'])); ?></td>
                                <td>€ <?php echo number_format($f['importo_totale'], 2, ',', '.'); ?></td>
                                <td>€ <?php echo number_format($f['importo_acconto'], 2, ',', '.'); ?></td>
                                <td class="fw-bold">€ <?php echo number_format($importo_residuo, 2, ',', '.'); ?></td>
                                
                                <td id="cella_<?php echo $f['id_fattura']; ?>">
                                    <input type="hidden" name="id_fattura" value="<?php echo $f['id_fattura']; ?>">
                                    
                                    <select name="modalita" class="form-select form-select-sm" required>
                                        <option value="">-- Seleziona --</option>
                                        <option value="Contanti">Contanti</option>
                                        <option value="Bonifico 30">Bonifico (30 gg)</option>
                                        <option value="Bonifico 60">Bonifico (60 gg)</option>
                                        <option value="Bonifico 90">Bonifico (90 gg)</option>
                                        <option value="RIBA 30-60">RIBA (30-60 gg)</option>
                                        <option value="RIBA 30-60-90">RIBA (30-60-90 gg)</option>
                                        <option value="Cambiale">Cambiale (Manuale)</option>
                                        <option value="Assegno">Assegno (Manuale)</option>
                                        <option value="Rimessa Diretta">Rimessa Diretta</option>
                                    </select>
                                </td>
                                
                                <td>
                                    <button type="submit" name="assegna_submit" class="btn btn-primary btn-sm">Assegna</button>
                                    
                                    <form method="POST" onsubmit="return confirm('ATTENZIONE! Sei sicuro di voler ELIMINARE la Fattura <?php echo $f['numero_fattura']; ?> e TUTTE le sue scadenze?');" class="mt-1">
                                        <input type="hidden" name="action" value="delete_fattura">
                                        <input type="hidden" name="id_fattura" value="<?php echo $f['id_fattura']; ?>">
                                        <button type="submit" class="btn btn-danger btn-sm">Elimina Fattura</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                        </tbody>
                    </table>
                    </div>
                </form>
                
            <?php else: ?>
                <div class="alert alert-info mt-4">Nessuna fattura in attesa di assegnazione scadenze. Inserisci una nuova fattura.</div>
            <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
        
        <h4 class="mt-4 mb-3">Dettaglio Scadenze (<?php echo $result_scadenze->num_rows; ?> righe)</h4>

        <?php if ($result_scadenze && $result_scadenze->num_rows > 0): ?>
            <div class="table-responsive">
            <table class="table table-bordered table-sm">
                <thead class="table-dark">
                    <tr>
                        <th>Fattura N.</th>
                        <th>Ragione Sociale</th>
                        <th>Data Fattura</th>
                        <th>Mod. Pagamento</th>
                        <th>Importo Rata (€)</th>
                        <th>Data Scadenza</th>
                        <th>Stato</th>
                        <th class="no-print">Aggiorna</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($riga = $result_scadenze->fetch_assoc()): ?>
                        <?php 
                            $is_paid = $riga['stato_pagamento'] === 'Pagato';
                            $is_late = !$is_paid && $riga['data_scadenza'] < $oggi;
                            $class = $is_paid ? 'table-success' : ($is_late ? 'table-danger ritardo' : '');
                        ?>
                        <tr class="<?php echo $class; ?>">
                            <td>
                                <a href="modifica_scadenze.php?id_fattura=<?php echo $riga['id_fattura_fk']; ?>" class="fw-bold text-decoration-none">
                                    <?php echo htmlspecialchars($riga['numero_fattura']); ?>
                                </a>
                            </td>
                            <td><?php echo htmlspecialchars($riga['ragione_sociale']); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($riga['data_fattura'])); ?></td>
                            <td><?php echo htmlspecialchars($riga['modalita_pagamento']); ?></td>
                            <td><?php echo number_format($riga['importo_rata'], 2, ',', '.'); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($riga['data_scadenza'])); ?></td>
                            <td>
                                <?php echo $riga['stato_pagamento']; ?>
                                <?php if ($is_paid) echo " (" . date('d/m/Y', strtotime($riga['data_effettivo_pagamento'])) . ")"; ?>
                            </td>
                            <td class="no-print">
                                <form method="POST" style="margin: 0;">
                                    <input type="hidden" name="action" value="mark_paid">
                                    <input type="hidden" name="id_scadenza" value="<?php echo $riga['id_scadenza']; ?>">
                                    <?php if (!$is_paid): ?>
                                        <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('Confermi il pagamento?');">PAGA</button>
                                    <?php else: ?>
                                        -
                                    <?php endif; ?>
                                </form>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
            </div>
        <?php else: ?>
            <div class="alert alert-warning">Nessuna scadenza trovata con i filtri attuali.</div>
        <?php endif; ?>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>