<?php
require 'db.php';
$sporocilo = "";
$napaka = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $ime = trim($_POST['ime']);
    $priimek = trim($_POST['priimek']);
    $email = trim($_POST['email']);
    $geslo = password_hash($_POST['geslo'], PASSWORD_DEFAULT);

    $sql = "INSERT INTO Uporabnik (ime, priimek, eposta, geslo_hash) VALUES (:ime, :priimek, :email, :geslo_hash)";
    $stmt = $pdo->prepare($sql);

    try {
        $stmt->execute([
            'ime' => $ime,
            'priimek' => $priimek,
            'email' => $email,
            'geslo_hash' => $geslo
        ]);
        $sporocilo = "Registracija uspešna! Zdaj se lahko prijaviš.";
    } catch (PDOException $e) {
        $napaka = "Napaka: E-pošta morda že obstaja.";
    }
}
?>

<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registracija – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="avtentikacija-stran">
    <main class="kontejner">
        <h1>Skupinski stroški</h1>
        <h2>Registracija</h2>
        <?php if ($sporocilo): ?>
            <p class="obvestilo"><?= htmlspecialchars($sporocilo, ENT_QUOTES, 'UTF-8') ?></p>
            <a href="index.php" class="gumb gumb-primarni gumb-poln">Pojdi na prijavo</a>
        <?php endif; ?>
        <?php if ($napaka): ?>
            <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if (!$sporocilo): ?>
            <form method="POST">
                <input type="text" name="ime" placeholder="Ime" required>
                <input type="text" name="priimek" placeholder="Priimek" required>
                <input type="email" name="email" placeholder="E-pošta" required>
                <input type="password" name="geslo" placeholder="Geslo" required>
                <button type="submit" class="gumb gumb-primarni gumb-poln">Registriraj se</button>
            </form>
        <?php endif; ?>
        <div class="kontejner-noga">
            <p class="podnaslov">Že imaš račun?</p>
            <a href="index.php" class="gumb gumb-sekundarni gumb-poln">Prijavi se</a>
        </div>
    </main>
</body>
</html>
