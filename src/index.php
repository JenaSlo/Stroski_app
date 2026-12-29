<?php
session_start();
require 'db.php';
$napaka = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email']);
    $geslo = $_POST['geslo'];

    $stmt = $pdo->prepare("SELECT * FROM Uporabnik WHERE eposta = :email");
    $stmt->execute(['email' => $email]);
    $uporabnik = $stmt->fetch();

    if ($uporabnik && password_verify($geslo, $uporabnik['geslo_hash'])) {
        $_SESSION['uporabnik_id'] = $uporabnik['id'];
        $_SESSION['ime'] = $uporabnik['ime'];
        header("Location: domov.php");
        exit;
    } else {
        $napaka = "Napačna e-pošta ali geslo!";
    }
}
?>

<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prijava – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="avtentikacija-stran">
    <main class="kontejner">
        <h1>Skupinski stroški</h1>
        <h2>Prijava</h2>
        <?php if ($napaka): ?>
            <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form method="POST">
            <input type="email" name="email" placeholder="E-pošta" required>
            <input type="password" name="geslo" placeholder="Geslo" required>
            <button type="submit" class="gumb gumb-primarni gumb-poln">Prijava</button>
        </form>
        <div class="kontejner-noga">
            <p class="podnaslov">Nimaš računa?</p>
            <a href="registracija.php" class="gumb gumb-sekundarni gumb-poln">Registriraj se</a>
        </div>
    </main>
</body>
</html>
