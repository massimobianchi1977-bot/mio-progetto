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

$id_cliente = (int)$_GET['id'] ?? 0;
if ($id_cliente === 0) {
    redirect('report_clienti.php');
}

$title = "Dettaglio Fatture Cliente";
$oggi = date('Y-m-d');
$ragione_sociale = '';

// 1. Query per recuperare tutti i dati aggregati del cliente
$query_cliente_dettagli = "
    SELECT 
        c.ragione_sociale, 
        SUM(f.importo_totale) AS totale_fatturato,
        SUM(f.importo_acconto) AS totale_acconti,
        (SUM(f.importo_totale) - SUM(f.importo_acconto)) AS totale_residuo
    FROM clienti c
    JOIN fatture f ON c.id_cliente = f.id_cliente_fk
    WHERE c.id_cliente = ?
    GROUP BY c.id_cliente";

$stmt_dettagli = $conn->prepare($query_cliente_dettagli);
$stmt_dettagli->bind_param("i", $id_cliente);
$stmt_dettagli->execute();
$cliente_dati = $stmt_dettagli->get_result()->fetch_assoc();
$stmt_dettagli->close();

if (!$cliente_dati) {
    die("<div class='alert alert-warning'>Cliente non trovato o senza fatture.</div>");
}
$ragione_sociale = $cliente_dati['ragione_sociale'];


// 2. Query per recuperare le singole fatture con le scadenze aggregate
$query_fatture = "
    SELECT 
        f.numero_fattura, 
        f.data_fattura, 
        f.importo_totale, 
        f.importo_acconto,
        (f.importo_totale - f.importo_acconto) AS importo_residuo,
        SUM(s.importo_rata) AS totale_rate_saldate,
        MAX(CASE WHEN s.stato_pagamento = 'Da pagare' THEN 1 ELSE 0 END) AS has_pending
    FROM fatture f
    LEFT JOIN scadenze s ON f.id_fattura = s.id_fattura_fk
    WHERE f.id_cliente_fk = ?
    GROUP BY f.id_fattura
    ORDER BY f.data_fattura DESC";

$stmt_fatture = $conn->prepare($query_fatture);
$stmt_fatture->bind_param("i", $id_cliente);
$stmt_fatture->execute();
$result_fatture = $stmt_fatture->get_result();
$stmt_fatture->close();


// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
    <h2 class="mb-4 text-dark">?? Dettaglio Cliente: <?php echo htmlspecialchars($ragione_sociale); ?></h2>
    
    <div class="card p-3 mb-4 shadow-sm" style="border-left: 5px solid #3498db;">
        <div class="row">
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Totale Fatturato</p>
                <p class="fw-bold fs-4 text-dark">€ <?php echo number_format($cliente_dati['totale_fatturato'], 2, ',', '.'); ?></p>
            </div>
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Acconti / Pagati Totali</p>
                <p class="fw-bold fs-4 text-success">€ <?php echo number_format($cliente_dati['totale_acconti'], 2, ',', '.'); ?></p>
            </div>
            <div class="col-md-4">
                <p class="mb-1 text-muted small">Importo Residuo Scadenze</p>
                <p class="fw-bold fs-4 text-danger">€ <?php echo number_format($cliente_dati['totale_residuo'], 2, ',', '.'); ?></p>
            </div>
        </div>
    </div>
    
    <h4 class="mt-4 mb-3">Elenco Fatture Emesse</h4>
    
    <?php if ($result_fatture->num_rows > 0): ?>
        <div class="table-responsive">
            <table class="table table-striped table-hover table-sm table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>N. Fattura</th>
                        <th>Data Fattura</th>
                        <th>Totale Fattura (€)</th>
                        <th>Acconto (€)</th>
                        <th>Importo Residuo (€)</th>
                        <th>Rate Saldate/Totali (€)</th>
                        <th>Stato Rate</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($fattura = $result_fatture->fetch_assoc()): 
                        $status_class = $fattura['has_pending'] ? 'table-warning' : 'table-success';
                        $status_text = $fattura['has_pending'] ? 'In Sospeso/Aperto' : 'Completato';
                    ?>
                    <tr class="<?php echo $status_class; ?>">
                        <td><?php echo htmlspecialchars($fattura['numero_fattura']); ?></td>
                        <td><?php echo date('d/m/Y', strtotime($fattura['data_fattura'])); ?></td>
                        <td><?php echo number_format($fattura['importo_totale'], 2, ',', '.'); ?></td>
                        <td><?php echo number_format($fattura['importo_acconto'], 2, ',', '.'); ?></td>
                        <td class="fw-bold"><?php echo number_format($fattura['importo_residuo'], 2, ',', '.'); ?></td>
                        <td><?php echo number_format($fattura['totale_rate_saldate'], 2, ',', '.'); ?></td>
                        <td><?php echo $status_text; ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="alert alert-info">Nessuna fattura trovata per questo cliente.</div>
    <?php endif; ?>

    <hr class="my-4 no-print">
    <div class="no-print">
        <a href="report_clienti.php" class="btn btn-outline-secondary">Torna ai Report Generali</a>
        <button class="btn btn-info ms-2" onclick="window.print()">Stampa Dettaglio Cliente</button>
    </div>

<?php include 'end_page.php'; ?>