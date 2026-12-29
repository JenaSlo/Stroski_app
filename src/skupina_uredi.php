<?php
session_start();
require 'db.php';

if (!isset($_SESSION['uporabnik_id'])) {
    header("Location: index.php");
    exit;
}

$uporabnik_id = (int) $_SESSION['uporabnik_id'];
$skupina_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$skupina_id) {
    $_SESSION['napaka'] = "Neveljavna skupina.";
    header("Location: domov.php");
    exit;
}

// Preveri, ali je prijavljeni uporabnik lastnik te skupine
$stmt = $pdo->prepare(
    "SELECT id, naziv, opis, ustvaril_uporabnik_id
     FROM Skupina
     WHERE id = :sid AND ustvaril_uporabnik_id = :uid"
);
$stmt->execute([
    'sid' => $skupina_id,
    'uid' => $uporabnik_id
]);
$skupina = $stmt->fetch();

if (!$skupina) {
    $_SESSION['napaka'] = "Skupine ni mogoče urejati (nisi lastnik ali ne obstaja).";
    header("Location: domov.php");
    exit;
}

$napaka = '';

// UPDATE skupine
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $naziv = trim($_POST['naziv'] ?? '');
    $opis = trim($_POST['opis'] ?? '');

    if ($naziv === '') {
        $napaka = "Naziv skupine je obvezen.";
    } elseif (mb_strlen($naziv) > 100) {
        $napaka = "Naziv skupine je lahko dolg največ 100 znakov.";
    } else {
        $stmt = $pdo->prepare(
            "UPDATE Skupina
             SET naziv = :naziv, opis = :opis
             WHERE id = :sid AND ustvaril_uporabnik_id = :uid"
        );
        $stmt->execute([
            'naziv' => $naziv,
            'opis' => $opis !== '' ? $opis : null,
            'sid' => $skupina_id,
            'uid' => $uporabnik_id
        ]);

        $_SESSION['sporocilo'] = "Skupina je bila posodobljena.";
        header("Location: domov.php");
        exit;
    }

    $skupina['naziv'] = $naziv;
    $skupina['opis'] = $opis;
}
?>
<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uredi skupino – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php require 'header.php'; ?>
    <main class="glavni-kontejner ozek-kontejner">
        <div class="stran-naslov">
            <h1>Uredi skupino</h1>
            <p class="podnaslov">Posodobi naziv ali opis izbrane skupine.</p>
        </div>

        <section class="kartica">
            <?php if ($napaka): ?>
                <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form method="POST" class="obrazec-stolpec">
                <div class="polje">
                    <label for="naziv">Naziv skupine</label>
                    <input type="text" id="naziv" name="naziv" maxlength="100" value="<?= htmlspecialchars($skupina['naziv'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="polje">
                    <label for="opis">Opis (neobvezno)</label>
                    <textarea id="opis" name="opis" rows="3"><?= htmlspecialchars($skupina['opis'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div class="akcije-obrazca">
                    <button type="submit" class="gumb gumb-primarni">Shrani spremembe</button>
                    <a href="domov.php" class="gumb gumb-sekundarni">Prekliči</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
