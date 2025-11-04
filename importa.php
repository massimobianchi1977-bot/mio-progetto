<?php
// === 1. IMPOSTAZIONI DI DEBUG E RISORSE ===
// Manteniamo le impostazioni aggressive per la massima compatibilità
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
ini_set('memory_limit', '512M'); 
ini_set('max_execution_time', 300); 
// ===========================================

session_start();
include 'config.php';

// Controllo di sicurezza
if (!isset($_SESSION['user_id'])) {
    redirect('login.php');
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['file_csv'])) {
    $inputFileName = $_FILES['file_csv']['tmp_name'];
    
    $fileHandle = fopen($inputFileName, 'r');
    if ($fileHandle === FALSE) {
        $message = "❌ Errore: Impossibile aprire il file caricato.";
    } else {
        $importate_con_successo = 0;
        $righe_saltate = 0;
        
        $delimiter = ';'; 
        $enclosure = '"';
        $escape = '\\';
        
        // === SALTO RIGHE INTESTAZIONE CORRETTO (3 righe totali) ===
fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape); // Riga 1 (Titolo)
fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape); // Riga 2 (vuota)
fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape); // Riga 3 (vuota)
// =========================================================

        try {
            while (($data = fgetcsv($fileHandle, 1000, $delimiter, $enclosure, $escape)) !== FALSE) {
                
                // Legge la colonna [0] (Tipo doc. es. FT, FD, o vuoto)
                $tipo_documento = trim(isset($data[0]) ? $data[0] : '');
                
                // === LOGICA DI INTERRUZIONE: Si ferma su righe di riepilogo vuote ===
                if (empty($tipo_documento) && empty($data[14] ?? '')) {
                    break;
                }
                
                // Validazione per righe di riepilogo (non importiamo righe che non sono FT o FD)
                if ($tipo_documento !== 'FT' && $tipo_documento !== 'FD') {
                    $righe_saltate++;
                    continue; 
                }
                // ===========================================================================
                
                // MAPPATURA COLONNE FINALE: [3]=N. Fattura; [4]=Data; [6]=Cliente; [14]=Totale
                $ragione_sociale = trim(isset($data[6]) ? $data[6] : '');
                $numero_fattura = trim(isset($data[3]) ? $data[3] : '');
                $data_fattura_raw = trim(isset($data[4]) ? $data[4] : '');
                $importo_raw = trim(isset($data[14]) ? $data[14] : '');

                // Validazione minima essenziale
                if (empty($numero_fattura) || empty($ragione_sociale) || empty($importo_raw)) {
                    $righe_saltate++;
                    continue; 
                }
                
                // === LOGICA PER LA DATA ITALIANA (GG/MM/AAAA) ===
                $timestamp = false;
                $date_parts = explode('/', $data_fattura_raw);
                
                if (count($date_parts) === 3) {
                    $data_italiana = $date_parts[2] . '-' . $date_parts[1] . '-' . $date_parts[0];
                    $timestamp = strtotime($data_italiana);
                } else {
                    $timestamp = strtotime($data_fattura_raw);
                }

                if ($timestamp === false) {
                    $righe_saltate++;
                    continue; 
                }
                $data_fattura_mysql = date('Y-m-d', $timestamp);
                // ===============================================
                
                // === PULIZIA IMPORTI DEFINITIVA ===
                $importo_clean = str_replace(['€', ' ', '.'], '', $importo_raw); 
                $importo_clean = str_replace(',', '.', $importo_clean); 
                $importo_clean = (float)$importo_clean; 

                // Controllo di validità del numero
                if ($importo_clean <= 0) {
                    $righe_saltate++;
                    continue;
                }
                // =========================================================================================

                // Inserimento nel Database
                $stmt = $conn->prepare("INSERT INTO fatture (ragione_sociale, numero_fattura, data_fattura, importo_totale) VALUES (?, ?, ?, ?)");
                $stmt->bind_param("sssd", $ragione_sociale, $numero_fattura, $data_fattura_mysql, $importo_clean); 
                
                if ($stmt->execute()) {
                    $importate_con_successo++;
                } else {
                    $righe_saltate++; 
                }
                $stmt->close();
            }
            
            fclose($fileHandle);
            $message = "✅ Importazione CSV completata. **" . $importate_con_successo . " fatture importate**. Righe saltate/fallite: " . $righe_saltate . ".";

        } catch (Exception $e) {
            $message = '❌ Errore critico durante l\'elaborazione del file CSV: ' . htmlspecialchars($e->getMessage());
            if ($fileHandle) fclose($fileHandle);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <title>Importa Fatture (CSV)</title>
</head>
<body>
    
    <h2>🚀 Importa File CSV Fatture</h2>
    
    <?php if ($message): ?>
        <p style="padding: 10px; border: 1px solid #ccc; background-color: #f9f9f9;"><?php echo $message; ?></p>
    <?php endif; ?>
    
    <form method="POST" enctype="multipart/form-data">
        <label for="file_csv">Seleziona il file .csv:</label><br>
        <input type="file" id="file_csv" name="file_csv" accept=".csv" required><br><br>
        
        <button type="submit" style="background-color: #4CAF50; color: white; padding: 10px 15px; border: none; cursor: pointer;">Carica e Importa Dati</button>
    </form>
    
    <p style="margin-top: 20px;">
        **Nota:** Il sistema usa il punto e virgola (`;`) come separatore e ora gestisce la tua struttura specifica di colonne.
    </p>
    
    <hr>
    <a href="dashboard.php">Torna alla Dashboard</a>
</body>
</html>