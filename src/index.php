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
    <title>Prijava</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="kontejner">
        <h2>Prijava</h2>
        <?php if ($napaka) echo "<p class='napaka'>$napaka</p>"; ?>
        <form method="POST">
            <input type="email" name="email" placeholder="E-pošta" required>
            <input type="password" name="geslo" placeholder="Geslo" required>
            <button type="submit">Prijava</button>
        </form>
        <p>Nimaš računa? <a href="registracija.php">Registriraj se</a></p>
    </div>
</body>
</html>