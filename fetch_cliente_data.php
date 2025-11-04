<?php
include 'config.php';
header('Content-Type: application/json');

// Verifica che l'ID cliente sia stato inviato
if (!isset($_GET['id_cliente']) || !is_numeric($_GET['id_cliente'])) {
    echo json_encode(['error' => 'ID cliente non valido.']);
    exit;
}

$id_cliente = (int)$_GET['id_cliente'];

// Query per recuperare i dati del cliente, inclusa la modalità di pagamento
$stmt = $conn->prepare("SELECT ragione_sociale, modalita_pagamento_default FROM clienti WHERE id_cliente = ?");
$stmt->bind_param("i", $id_cliente);
$stmt->execute();
$result = $stmt->get_result();

if ($cliente = $result->fetch_assoc()) {
    // Restituisce i dati del cliente
    echo json_encode([
        'ragione_sociale' => $cliente['ragione_sociale'],
        'modalita_pagamento' => $cliente['modalita_pagamento_default']
    ]);
} else {
    echo json_encode(['error' => 'Cliente non trovato.']);
}

$stmt->close();
$conn->close();
?>