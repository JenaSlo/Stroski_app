<?php
session_start();
require 'db.php';

if (!isset($_SESSION['uporabnik_id'])) {
    header("Location: index.php");
    exit;
}

$uporabnik_id = (int) $_SESSION['uporabnik_id'];
$strosek_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$strosek_id) {
    $_SESSION['napaka'] = "Neveljaven strošek.";
    header("Location: domov.php");
    exit;
}

// Pridobi strošek in hkrati preveri, da je uporabnik član njegove skupine
$stmt = $pdo->prepare(
    "SELECT st.id, st.skupina_id, st.placnik_id, st.kategorija_id, st.naziv, st.znesek, st.datum, s.naziv AS skupina_naziv
     FROM Strosek st
     INNER JOIN Skupina s ON s.id = st.skupina_id
     INNER JOIN Clanstvo c ON c.skupina_id = st.skupina_id
     WHERE st.id = :stid AND c.uporabnik_id = :uid"
);
$stmt->execute([
    'stid' => $strosek_id,
    'uid' => $uporabnik_id
]);
$strosek = $stmt->fetch();

if (!$strosek) {
    $_SESSION['napaka'] = "Strošek ne obstaja ali nimaš dostopa.";
    header("Location: domov.php");
    exit;
}

$skupina_id = (int) $strosek['skupina_id'];

// Člani skupine in kategorije za izbirne sezname
$stmt = $pdo->prepare(
    "SELECT u.id, u.ime, u.priimek
     FROM Clanstvo c
     INNER JOIN Uporabnik u ON u.id = c.uporabnik_id
     WHERE c.skupina_id = :sid
     ORDER BY u.ime, u.priimek"
);
$stmt->execute(['sid' => $skupina_id]);
$clani = $stmt->fetchAll();
$clani_idji = array_map(fn($c) => (int) $c['id'], $clani);

$kategorije = $pdo->query("SELECT id, naziv FROM Kategorija ORDER BY id")->fetchAll();
$kategorije_idji = array_map(fn($k) => (int) $k['id'], $kategorije);

$napaka = '';

// UPDATE stroška
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $naziv = trim($_POST['naziv'] ?? '');
    $znesek_raw = str_replace(',', '.', trim($_POST['znesek'] ?? ''));
    $datum = trim($_POST['datum'] ?? '');
    $kategorija_id = filter_input(INPUT_POST, 'kategorija_id', FILTER_VALIDATE_INT);
    $placnik_id = filter_input(INPUT_POST, 'placnik_id', FILTER_VALIDATE_INT);
    $datum_obj = DateTime::createFromFormat('Y-m-d', $datum);

    if ($naziv === '' || mb_strlen($naziv) > 100) {
        $napaka = "Naziv stroška je obvezen (največ 100 znakov).";
    } elseif (!is_numeric($znesek_raw) || (float) $znesek_raw <= 0) {
        $napaka = "Znesek mora biti pozitivno število.";
    } elseif (!$datum_obj || $datum_obj->format('Y-m-d') !== $datum) {
        $napaka = "Datum ni veljaven.";
    } elseif (!$kategorija_id || !in_array($kategorija_id, $kategorije_idji, true)) {
        $napaka = "Izberi veljavno kategorijo.";
    } elseif (!$placnik_id || !in_array($placnik_id, $clani_idji, true)) {
        $napaka = "Plačnik mora biti član skupine.";
    } else {
        $stmt = $pdo->prepare(
            "UPDATE Strosek
             SET naziv = :naziv,
                 znesek = :znesek,
                 datum = :datum,
                 kategorija_id = :kid,
                 placnik_id = :pid
             WHERE id = :stid AND skupina_id = :sid"
        );
        $stmt->execute([
            'naziv' => $naziv,
            'znesek' => round((float) $znesek_raw, 2),
            'datum' => $datum,
            'kid' => $kategorija_id,
            'pid' => $placnik_id,
            'stid' => $strosek_id,
            'sid' => $skupina_id
        ]);

        $_SESSION['sporocilo'] = "Strošek je bil posodobljen.";
        header("Location: skupina.php?id=" . $skupina_id);
        exit;
    }

    // Ohrani vnesene vrednosti ob napaki
    $strosek['naziv'] = $naziv;
    $strosek['znesek'] = $znesek_raw;
    $strosek['datum'] = $datum;
    $strosek['kategorija_id'] = $kategorija_id;
    $strosek['placnik_id'] = $placnik_id;
}
?>
<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Uredi strošek – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php require 'header.php'; ?>
    <main class="glavni-kontejner ozek-kontejner">
        <div class="stran-naslov">
            <h1>Uredi strošek</h1>
            <p class="podnaslov">Skupina: <strong><?= htmlspecialchars($strosek['skupina_naziv'], ENT_QUOTES, 'UTF-8') ?></strong></p>
        </div>

        <section class="kartica">
            <?php if ($napaka): ?>
                <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>

            <form method="POST" class="obrazec-stolpec">
                <div class="polje">
                    <label for="naziv">Naziv stroška</label>
                    <input type="text" id="naziv" name="naziv" maxlength="100" value="<?= htmlspecialchars($strosek['naziv'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="polje">
                    <label for="znesek">Znesek (€)</label>
                    <input type="number" id="znesek" name="znesek" step="0.01" min="0.01" value="<?= htmlspecialchars((string) $strosek['znesek'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="polje">
                    <label for="datum">Datum</label>
                    <input type="date" id="datum" name="datum" value="<?= htmlspecialchars($strosek['datum'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="polje">
                    <label for="kategorija_id">Kategorija</label>
                    <select id="kategorija_id" name="kategorija_id" required>
                        <?php foreach ($kategorije as $k): ?>
                            <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === (int) $strosek['kategorija_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['naziv'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="polje">
                    <label for="placnik_id">Plačnik</label>
                    <select id="placnik_id" name="placnik_id" required>
                        <?php foreach ($clani as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $strosek['placnik_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['ime'] . ' ' . $c['priimek'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="akcije-obrazca">
                    <button type="submit" class="gumb gumb-primarni">Shrani spremembe</button>
                    <a href="skupina.php?id=<?= $skupina_id ?>" class="gumb gumb-sekundarni">Prekliči</a>
                </div>
            </form>
        </section>
    </main>
</body>
</html>
