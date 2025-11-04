<?php
// Assicurati che config.php sia incluso qui, altrimenti il codice fallirà
if (!isset($conn)) {
    include 'config.php';
}

/**
 * Verifica se l'utente loggato ha il livello di accesso richiesto.
 */
function check_permission($required_level) {
    if (!isset($_SESSION['user_id'])) {
        redirect('login.php');
    }

    $user_level = $_SESSION['livello'];

    // Se è richiesto 'admin' ma l'utente è solo 'utente'
    if ($required_level === 'admin' && $user_level === 'utente') {
        redirect('dashboard.php?error=access_denied'); 
    }
    
    return true; 
}

/**
 * Genera le scadenze (rate) in base alla modalità di pagamento.
 * NOTA: $importo_residuo è l'importo su cui si basa il calcolo delle rate.
 * @return bool True se le scadenze sono state inserite con successo.
 */
function genera_scadenze($conn, $id_fattura, $importo_residuo, $data_fattura, $modalita, $num_rate_manuale = 1, $rate_manuali = []) {
    
    // Se il residuo è zero (acconto = totale), non crea scadenze e ritorna true.
    if ($importo_residuo <= 0) return true; 

    $date_scadenza = [];
    $importi_rata = [];
    $risultato = true;
    
    try {
        // --- CALCOLO AUTOMATICO (Bonifici, Contanti, Rimessa Diretta) ---
        if (strpos($modalita, 'Bonifico') !== false || $modalita === 'Contanti' || $modalita === 'Rimessa Diretta' || (strpos($modalita, 'RIBA') !== false && strpos($modalita, '-') === false)) {
            
            $giorni = 0;
            if ($modalita === 'Bonifico 30' || $modalita === 'RIBA 30') $giorni = 30;
            else if ($modalita === 'Bonifico 60' || $modalita === 'RIBA 60') $giorni = 60;
            else if ($modalita === 'Bonifico 90' || $modalita === 'RIBA 90') $giorni = 90;
            
            $data_obj = new DateTime($data_fattura);
            $data_obj->modify("+{$giorni} days");
            
            $date_scadenza[] = $data_obj->format('Y-m-d');
            $importi_rata[] = $importo_residuo;

        } 
        
        // --- CALCOLO RIBA MULTIPLO (30-60 o 30-60-90) ---
        else if (strpos($modalita, 'RIBA') !== false && strpos($modalita, '-') !== false) {
            
            $giorni_rate = [];
            if ($modalita === 'RIBA 30-60') $giorni_rate = [30, 60];
            else if ($modalita === 'RIBA 30-60-90') $giorni_rate = [30, 60, 90];
            
            $num_rate = count($giorni_rate);
            $importo_per_rata = round($importo_residuo / $num_rate, 2);
            $totale_assegnato = 0.00; // Usa float per i totali
            
            for ($i = 0; $i < $num_rate; $i++) {
                $data_obj = new DateTime($data_fattura);
                $data_obj->modify("+" . $giorni_rate[$i] . " days");
                $date_scadenza[] = $data_obj->format('Y-m-d');
                
                $importo_corrente = $importo_per_rata;
                
                // Assegna la differenza (arrotondamento) all'ultima rata
                if ($i === $num_rate - 1) {
                    // Calcola la differenza esatta per compensare gli arrotondamenti precedenti
                    $importo_corrente = round($importo_residuo - $totale_assegnato, 2); 
                }
                
                $importi_rata[] = $importo_corrente;
                $totale_assegnato += $importo_corrente; 
            }
        
        // --- LOGICA DI ASSEGNAZIONE MANUALE (Cambiale / Assegno) ---
        } else if (($modalita === 'Cambiale' || $modalita === 'Assegno')) {
            // Placeholder: Scadenza unica con Importo Residuo a 30 giorni
            // L'utente dovrà MODIFICARE/SPLITTARE questa scadenza in assegna_scadenze.php
            $data_obj = new DateTime($data_fattura);
            $date_scadenza[] = $data_obj->modify("+30 days")->format('Y-m-d'); 
            $importi_rata[] = $importo_residuo;

        } else {
            return false;
        }

        // --- INSERIMENTO NEL DATABASE ---
        $stmt_insert = $conn->prepare("INSERT INTO scadenze (id_fattura_fk, data_scadenza, importo_rata, modalita_pagamento) VALUES (?, ?, ?, ?)");
        
        for ($i = 0; $i < count($date_scadenza); $i++) {
            // Usa il bind corretto: integer, string (data), double (importo), string (modalità)
            $stmt_insert->bind_param("isds", $id_fattura, $date_scadenza[$i], $importi_rata[$i], $modalita);
            
            if (!$stmt_insert->execute()) {
                $risultato = false;
            }
        }
        $stmt_insert->close();
        
        return $risultato;

    } catch (Exception $e) {
        // Logga l'errore se il server lo permette, altrimenti restituisce false
        error_log("Errore FATALE nella generazione scadenze (ID Fattura {$id_fattura}): " . $e->getMessage());
        return false;
    }
}
?>