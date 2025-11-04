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

$title = "Report Finanziario per Cliente";
$print_mode = isset($_GET['mode']) && $_GET['mode'] === 'print';

// Query per ottenere i totali per cliente:
$query_report = "
    SELECT 
        c.id_cliente, /* Aggiunto ID cliente per il link */
        c.ragione_sociale, 
        COUNT(f.id_fattura) AS num_fatture,
        SUM(f.importo_totale) AS totale_fatturato,
        SUM(f.importo_acconto) AS totale_acconti,
        (SUM(f.importo_totale) - SUM(f.importo_acconto)) AS totale_residuo
    FROM clienti c
    JOIN fatture f ON c.id_cliente = f.id_cliente_fk
    GROUP BY c.id_cliente, c.ragione_sociale
    ORDER BY c.ragione_sociale ASC";

$result_report = $conn->query($query_report);
$report_dati = $result_report ? $result_report->fetch_all(MYSQLI_ASSOC) : [];


// --- INCLUSIONE LAYOUT ---
include 'sidebar.php'; 
?>
    <h2 class="mb-4 text-dark">?? Report Clienti - Riepilogo Finanziario</h2>
    
    <div class="card p-4 mb-4 shadow-sm">
        <h5 class="mb-3">Totali per Cliente (Fatturato Netto di Acconti)</h5>
        
        <?php if (!empty($report_dati)): ?>
            <div class="table-responsive">
            <table class="table table-striped table-hover table-sm table-bordered">
                <thead class="table-dark">
                    <tr>
                        <th>Ragione Sociale</th>
                        <th>N° Fatture</th>
                        <th>Totale Fatturato (€)</th>
                        <th>Acconti Detratti (€)</th>
                        <th>Totale Residuo Scadenze (€)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $grand_total = 0;
                    foreach ($report_dati as $dati): 
                        $grand_total += $dati['totale_residuo'];
                    ?>
                    <tr>
                        <td>
                            <a href="dettaglio_cliente.php?id=<?php echo $dati['id_cliente']; ?>" class="text-decoration-none fw-bold text-primary">
                                <?php echo htmlspecialchars($dati['ragione_sociale']); ?>
                            </a>
                        </td>
                        <td><?php echo $dati['num_fatture']; ?></td>
                        <td>€ <?php echo number_format($dati['totale_fatturato'], 2, ',', '.'); ?></td>
                        <td>€ <?php echo number_format($dati['totale_acconti'], 2, ',', '.'); ?></td>
                        <td class="fw-bold">€ <?php echo number_format($dati['totale_residuo'], 2, ',', '.'); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-info">
                    <tr>
                        <td colspan="4" class="text-end fw-bold">TOTALE RESIDUO COMPLESSIVO:</td>
                        <td class="fw-bold fs-5">€ <?php echo number_format($grand_total, 2, ',', '.'); ?></td>
                    </tr>
                </tfoot>
            </table>
            </div>
            
            <div class="text-end mt-3 no-print">
                <button class="btn btn-sm btn-info" onclick="window.print()">
                    Stampa Report Generale
                </button>
            </div>

        <?php else: ?>
            <div class="alert alert-warning">Nessun dato fatturato trovato per i clienti.</div>
        <?php endif; ?>
    </div>

<?php include 'end_page.php'; ?>