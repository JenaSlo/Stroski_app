<?php
$host = 'db';
$db   = 'skupinski_stroski';
$user = 'anejDSR';
$pass = 'DSR123';
$port = "5432";

$dsn = "pgsql:host=$host;port=$port;dbname=$db;";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Napaka pri povezavi z bazo: " . $e->getMessage());
}
?>