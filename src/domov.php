<?php
session_start();
if (!isset($_SESSION['uporabnik_id'])) {
    header("Location: index.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <title>Domov</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="kontejner">
        <h2>Pozdravljen, <?= htmlspecialchars($_SESSION['ime']) ?>!</h2>
        <p>Uspešno si prijavljen v sistem za vodenje skupnih stroškov.</p>
        <a href="odjava.php"><button>Odjava</button></a>
    </div>
</body>
</html>