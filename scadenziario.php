<?php
session_start();
include 'config.php';
include 'funzioni.php'; // Serve per check_auth()

check_auth();

$message = '';

// 1. GESTIONE AGGIORNAMENTO STATO DI PAGAMENTO
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_paid') {
    $id_scadenza = (int)$_POST['id_scadenza'];
    $data_pagamento = date('Y-m-d'); // Data odierna

    $stmt = $conn->prepare("UPDATE scadenze SET stato_pagamento = 'Pagato', data_effettivo_pagamento = ? WHERE id_scadenza = ?");
    $stmt->bind_param("si", $data_pagamento, $id_scadenza);

    if ($stmt->execute()) {
        $message = "✅ Scadenza N. $id_scadenza marcata come PAGATA in data $data_pagamento.";
    } else {
        $message = "❌ Errore durante l'aggiornamento dello stato.";
    }
    $stmt->close();
}

// 2. LOGICA FILTRI E QUERY
$filtro_stato = $_GET['stato'] ?? 'Da pagare'; // Filtro predefinito
$oggi = date('Y-m-d');

$condizioni_sql = [];
$tipi_param = "";
$valori_param = [];

// Aggiungi condizione basata sul filtro utente
if ($filtro_stato === 'Da pagare') {
    $condizioni_sql[] = "s.stato_pagamento = 'Da pagare'";
} else if ($filtro_stato === 'Pagato') {
    $condizioni_sql[] = "s.stato_pagamento = 'Pagato'";
} else if ($filtro_stato === 'In ritardo') {
    // Filtro per scadenze non pagate e con data_scadenza nel passato
    $condizioni_sql[] = "s.stato_pagamento = 'Da pagare'";
    $condizioni_sql[] = "s.data_scadenza < ?";
    $tipi_param .= "s";
    $valori_param[] = $oggi;
}

$where_clause = '';
if (!empty($condizioni_sql)) {
    $where_clause = "WHERE " . implode(' AND ', $condizioni_sql);
}


// Query principale per recuperare i dati
$query = "
    SELECT s.*, f.ragione_sociale, f.numero_fattura, f.data_fattura, f.importo_totale
    FROM scadenze s
    JOIN fatture f ON s.id_fattura_fk = f.id_fattura
    {$where_clause}
    ORDER BY s.data_scadenza ASC
";

$stmt_scadenze = $conn->prepare($query);

// Esegui il bind se ci sono parametri (solo per 'In ritardo')
if ($tipi_param) {
    $stmt_scadenze->bind_param($tipi_param, ...$valori_param);
}

$stmt_scadenze->execute();
$result_scadenze = $stmt_scadenze->get_result();

?>

<!DOCTYPE html>
<html lang="it">
<head>
    <title>Scadenziario</title>
    <style>
        .ritardo { color: red; font-weight: bold; }
        .pagato { color: green; }
        .da-pagare { color: orange; }
    </style>
</head>
<body>
    <?php include 'dashboard.php'; // Usa l'intestazione della dashboard ?>
    
    <h2>📅 Scadenziario Attivo/Passivo</h2>
    
    <?php if ($message): ?>
        <p style="color: green;"><?php echo $message; ?></p>
    <?php endif; ?>
    
    <hr>
    
    <div>
        **Visualizza:**
        <a href="scadenziario.php?stato=Da pagare" style="font-weight: <?php echo ($filtro_stato === 'Da pagare' ? 'bold' : 'normal'); ?>">Da Pagare</a> |
        <a href="scadenziario.php?stato=In ritardo" style="font-weight: <?php echo ($filtro_stato === 'In ritardo' ? 'bold' : 'normal'); ?>">In Ritardo</a> |
        <a href="scadenziario.php?stato=Pagato" style="font-weight: <?php echo ($filtro_stato === 'Pagato' ? 'bold' : 'normal'); ?>">Pagato</a>
    </div>
    
    <hr>
    
    <?php if ($result_scadenze->num_rows > 0): ?>
        <table border="1" style="width: 100%;">
            <tr>
                <th>Fattura N.</th>
                <th>Ragione Sociale</th>
                <th>Data Fattura</th>
                <th>Modalità</th>
                <th>Importo Rata</th>
                <th>Data Scadenza</th>
                <th>Stato</th>
                <th>Azione</th>
            </tr>
            
            <?php while ($riga = $result_scadenze->fetch_assoc()): 
                $stato_class = '';
                if ($riga['stato_pagamento'] === 'Pagato') {
                    $stato_class = 'pagato';
                } else if ($riga['data_scadenza'] < $oggi) {
                    $stato_class = 'ritardo';
                } else {
                    $stato_class = 'da-pagare';
                }
            ?>
            <tr>
                <td><?php echo htmlspecialchars($riga['numero_fattura']); ?></td>
                <td><?php echo htmlspecialchars($riga['ragione_sociale']); ?></td>
                <td><?php echo date('d/m/Y', strtotime($riga['data_fattura'])); ?></td>
                <td><?php echo htmlspecialchars($riga['modalita_pagamento']); ?></td>
                <td>€ **<?php echo number_format($riga['importo_rata'], 2, ',', '.'); ?>**</td>
                <td class="<?php echo $stato_class; ?>"><?php echo date('d/m/Y', strtotime($riga['data_scadenza'])); ?></td>
                <td class="<?php echo $stato_class; ?>">
                    <?php 
                        if ($riga['stato_pagamento'] === 'Pagato') {
                            echo "Pagato (" . date('d/m/Y', strtotime($riga['data_effettivo_pagamento'])) . ")";
                        } else {
                            echo $riga['stato_pagamento'];
                        }
                    ?>
                </td>
                <td>
                    <?php if ($riga['stato_pagamento'] === 'Da pagare'): ?>
                        <form method="POST" style="margin: 0;">
                            <input type="hidden" name="action" value="mark_paid">
                            <input type="hidden" name="id_scadenza" value="<?php echo $riga['id_scadenza']; ?>">
                            <button type="submit" onclick="return confirm('Confermi il pagamento?')" style="background-color: #d4edda;">PAGA ORA</button>
                        </form>
                    <?php else: ?>
                        -
                    <?php endif; ?>
                </td>
            </tr>
            <?php endwhile; ?>
        </table>
    <?php else: ?>
        <p>Nessuna scadenza trovata con il filtro: **<?php echo $filtro_stato; ?>**.</p>
    <?php endif; ?>
    
    <hr>
    <a href="dashboard.php">Torna alla Dashboard</a>
</body>
</html>