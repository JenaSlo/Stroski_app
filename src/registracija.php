<?php
require 'db.php';
$sporocilo = "";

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
        $sporocilo = "Registracija uspešna! Lahko se <a href='index.php'>prijaviš</a>.";
    } catch (PDOException $e) {
        $sporocilo = "Napaka: E-pošta morda že obstaja.";
    }
}
?>

<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <title>Registracija</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <div class="kontejner">
        <h2>Registracija</h2>
        <?php if ($sporocilo) echo "<p class='obvestilo'>$sporocilo</p>"; ?>
        <form method="POST">
            <input type="text" name="ime" placeholder="Ime" required>
            <input type="text" name="priimek" placeholder="Priimek" required>
            <input type="email" name="email" placeholder="E-pošta" required>
            <input type="password" name="geslo" placeholder="Geslo" required>
            <button type="submit">Registriraj se</button>
        </form>
        <p>Že imaš račun? <a href="index.php">Prijavi se</a></p>
    </div>
</body>
</html>