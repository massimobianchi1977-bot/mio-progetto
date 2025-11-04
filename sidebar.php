<?php 
// Questo file è lo scheletro della pagina. Deve essere incluso DOPO la logica PHP.

// Verifica e definisce le variabili di sessione necessarie per il layout
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

$username = $_SESSION['username'] ?? 'Utente';
$current_page = basename($_SERVER['PHP_SELF']);
$title = $title ?? 'Gestionale Scadenze';
?>
<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $title; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="print.css"> 
    <style>
        /* NUOVI COLORI AZIENDALI PROFESSIONALI */
        :root {
            --sidebar-width: 250px;
            --main-bg: #2c3e50; /* Blu Antracite Scuro */
            --header-bg: #212f3d; /* Blu Scuro */
            --accent-color: #3498db; /* Azzurro per hover/accento */
            --content-bg: #f8f9fa; /* Grigio chiaro per lo sfondo generale */
        }
        body { background-color: var(--content-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        
        /* Layout Sidebar */
        .wrapper { display: flex; width: 100%; min-height: 100vh; }
        #sidebar {
            width: var(--sidebar-width);
            min-width: var(--sidebar-width);
            background: var(--main-bg);
            color: #fff;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            box-shadow: 2px 0 5px rgba(0, 0, 0, 0.2);
            z-index: 1000;
        }
        .sidebar-header { padding: 20px; text-align: center; background: var(--header-bg); border-bottom: 1px solid rgba(255, 255, 255, 0.15); }
        .sidebar-header img { max-height: 40px; }
        
        /* Menu di Navigazione */
        #sidebar ul li a {
            padding: 12px 20px;
            font-size: 1em;
            display: block;
            color: #ecf0f1;
            text-decoration: none;
            transition: all 0.3s;
        }
        #sidebar ul li a i { margin-right: 10px; width: 15px; text-align: center; }

        #sidebar ul li a:hover, #sidebar ul li a.active {
            color: var(--main-bg); 
            background: var(--accent-color); 
            text-decoration: none;
            font-weight: bold;
        }
        
        /* Contenuto Principale */
        #content {
            width: 100%;
            padding: 30px;
            margin-left: var(--sidebar-width);
        }
        .container-fluid { background-color: #ffffff; border-radius: 8px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); }
        h2, h4 { color: #34495e; }
        .ritardo { color: #e74c3c !important; font-weight: 600; }
        .table-dark { background-color: var(--header-bg) !important; border-color: var(--header-bg); color: #fff; }
    </style>
</head>
<body>
    <div class="wrapper">
        <nav id="sidebar">
            <div class="sidebar-header">
                <img src="MMLOGO1.jpg" alt="Logo" class="img-fluid mb-2">
                <h5 class="mb-0">Gestionale Scadenze</h5>
            </div>

            <ul class="list-unstyled components">
                <li><a href="dashboard.php" class="<?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>"><i class="fa-solid fa-home"></i>Dashboard</a></li>
                <p class="text-uppercase text-light px-3 pt-3 pb-1 mb-0 mt-3 small">Anagrafica & Inserimento</p>
                <li><a href="gestisci_clienti.php" class="<?php echo ($current_page == 'gestisci_clienti.php') ? 'active' : ''; ?>"><i class="fa-solid fa-users"></i>1. Gestisci Anagrafica</a></li>
                <li><a href="inserisci_fattura.php" class="<?php echo ($current_page == 'inserisci_fattura.php') ? 'active' : ''; ?>"><i class="fa-solid fa-file-circle-plus"></i>2. Inserisci Nuova Fattura</a></li>
                <p class="text-uppercase text-light px-3 pt-3 pb-1 mb-0 mt-3 small">Report & Controllo</p>
                <li><a href="assegna_scadenze.php" class="<?php echo ($current_page == 'assegna_scadenze.php') ? 'active' : ''; ?>"><i class="fa-solid fa-calendar-check"></i>3. Visualizza Scadenze</a></li>
                <li><a href="report_clienti.php" class="<?php echo ($current_page == 'report_clienti.php') ? 'active' : ''; ?>"><i class="fa-solid fa-chart-line"></i>Report Finanziario</a></li>
                
                <?php if (isset($_SESSION['livello']) && $_SESSION['livello'] === 'admin'): ?>
                <p class="text-uppercase text-light px-3 pt-3 pb-1 mb-0 mt-3 small">Amministrazione</p>
                <li><a href="gestisci_utenti.php" class="<?php echo ($current_page == 'gestisci_utenti.php') ? 'active' : ''; ?>"><i class="fa-solid fa-user-lock"></i>Gestione Utenti</a></li>
                <?php endif; ?>
            </ul>
            
            <div style="position: absolute; bottom: 15px; width: 100%; text-align: center;">
                <p class="text-white small mb-2">Utente: <?php echo htmlspecialchars($username); ?></p>
                <a href="logout.php" class="btn btn-sm btn-light btn-outline-dark">Esci (Logout)</a>
            </div>
        </nav>

        <div id="content" class="min-vh-100"> 
            <div class="container-fluid bg-white p-4 rounded shadow-sm">