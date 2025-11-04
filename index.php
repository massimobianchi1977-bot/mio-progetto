<?php
session_start();

// Se l'utente è già loggato, reindirizza direttamente alla dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html lang="it">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benvenuto nel Gestionale</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { 
            background-color: #f8f9fa; 
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
        }
        .welcome-container {
            max-width: 600px;
            padding: 40px;
            background-color: #ffffff;
            border-radius: 12px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, 0.15);
            text-align: center;
        }
        .logo-area {
            margin-bottom: 20px;
        }
        .logo-area img {
            max-height: 100px; 
            width: auto;
        }
    </style>
</head>
<body>
    <div class="welcome-container">
        
        <div class="logo-area">
            <img src="MMLOGO1.jpg" alt="Logo Aziendale" class="img-fluid">
        </div>
        
        <p class="lead mb-4">
            Sistema Gestionale Aziendale per il tracciamento delle scadenze.
        </p>
        
        <a href="/gestionale_scadenze/login.php" class="btn btn-primary btn-lg px-5 shadow">
            Accedi al Programma
        </a>
        
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>