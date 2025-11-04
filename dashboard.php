<?php
session_start();
include 'config.php';
include 'funzioni.php'; 

// Verifica il login
if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}
check_permission('utente'); // Livello base (tutti gli utenti possono vedere la dashboard)

if (!isset($conn) || $conn->connect_error) {
    die("<h1>❌ Errore critico: Connessione al DB non disponibile.</h1>");
}

$title = "Dashboard - Riepilogo Attività";
$oggi = date('Y-m-d');

// === QUERY PER IL RIEPILOGO STATISTICHE ===

// 1. Totale Scadenze Da Pagare (Importo)
$query_residuo = "SELECT SUM(importo_rata) FROM scadenze WHERE stato_pagamento = 'Da pagare'";
$result_residuo = $conn->query($query_residuo);
$totale_residuo = $result_residuo->fetch_row()[0] ?? 0.00;

// 2. Conteggio Scadenze in Ritardo (Numero)
$query_ritardo_count = "SELECT COUNT(*) FROM scadenze WHERE stato_pagamento = 'Da pagare' AND data_scadenza < '{$oggi}'";
$result_ritardo_count = $conn->query($query_ritardo_count);
$count_ritardo = $result_ritardo_count->fetch_row()[0] ?? 0;

// 3. Importo Scadenze in Ritardo (Importo)
$query_ritardo_importo = "SELECT SUM(importo_rata) FROM scadenze WHERE stato_pagamento = 'Da pagare' AND data_scadenza < '{$oggi}'";
$result_ritardo_importo = $conn->query($query_ritardo_importo);
$importo_ritardo = $result_ritardo_importo->fetch_row()[0] ?? 0.00;

// 4. Prossime Scadenze (Top 5)
$query_prossime_scadenze = "
    SELECT s.*, f.ragione_sociale, f.numero_fattura
    FROM scadenze s 
    JOIN fatture f ON s.id_fattura_fk = f.id_fattura
    WHERE s.stato_pagamento = 'Da pagare'
    ORDER BY s.data_scadenza ASC
    LIMIT 5";
$result_prossime_scadenze = $conn->query($query_prossime_scadenze);

// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
        <h2 class="mb-4 text-dark">Dashboard</h2>
        
        <div class="row mb-5">
            <div class="col-md-4">
                <div class="card p-3 border-start border-5 border-primary shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="text-uppercase text-primary mb-2">Totale Scadenze Residue</h6>
                        <h4 class="mb-0 fw-bold">€ <?php echo number_format($totale_residuo, 2, ',', '.'); ?></h4>
                        <a href="assegna_scadenze.php?filter_mode=pending" class="small text-muted text-decoration-none">Visualizza tutte le scadenze aperte</a>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card p-3 border-start border-5 border-danger shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="text-uppercase text-danger mb-2">Scadenze in Ritardo (N.)</h6>
                        <h4 class="mb-0 fw-bold"><?php echo $count_ritardo; ?> Rate</h4>
                        <small class="text-muted">Totale Importo Ritardo: € <?php echo number_format($importo_ritardo, 2, ',', '.'); ?></small>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="card p-3 border-start border-5 border-success shadow-sm h-100">
                    <div class="card-body">
                        <h6 class="text-uppercase text-success mb-2">Azioni Pendenti</h6>
                        <?php 
                        $query_non_assegnate = "SELECT COUNT(f.id_fattura) FROM fatture f LEFT JOIN scadenze s ON f.id_fattura = s.id_fattura_fk WHERE s.id_fattura_fk IS NULL";
                        $count_non_assegnate = $conn->query($query_non_assegnate)->fetch_row()[0] ?? 0;
                        ?>
                        <h4 class="mb-0 fw-bold"><?php echo $count_non_assegnate; ?> Fatture da Assegnare</h4>
                        <a href="assegna_scadenze.php" class="small text-muted text-decoration-none">Assegna subito le scadenze mancanti</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="card p-4 shadow-sm">
            <h4 class="mb-3">Prossime Scadenze (Top 5)</h4>
            
            <?php if ($result_prossime_scadenze->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover table-sm">
                        <thead class="table-dark">
                            <tr>
                                <th>Data Scadenza</th>
                                <th>Importo Rata (€)</th>
                                <th>Cliente</th>
                                <th>Fattura N.</th>
                                <th>Modalità</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($scad = $result_prossime_scadenze->fetch_assoc()): ?>
                                <?php 
                                    $is_late = $scad['data_scadenza'] < $oggi;
                                    $class = $is_late ? 'table-danger fw-bold' : '';
                                ?>
                                <tr class="<?php echo $class; ?>">
                                    <td><?php echo date('d/m/Y', strtotime($scad['data_scadenza'])); ?></td>
                                    <td>€ <?php echo number_format($scad['importo_rata'], 2, ',', '.'); ?></td>
                                    <td><?php echo htmlspecialchars($scad['ragione_sociale']); ?></td>
                                    <td>
                                        <a href="modifica_scadenze.php?id_fattura=<?php echo $scad['id_fattura_fk']; ?>" class="text-decoration-none">
                                            <?php echo htmlspecialchars($scad['numero_fattura']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo htmlspecialchars($scad['modalita_pagamento']); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="alert alert-success">Ottimo! Nessuna scadenza "Da pagare" trovata.</div>
            <?php endif; ?>
        </div>

    </div>

<?php include 'end_page.php'; ?>