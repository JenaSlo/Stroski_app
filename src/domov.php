<?php
session_start();
require 'db.php';

if (!isset($_SESSION['uporabnik_id'])) {
    header("Location: index.php");
    exit;
}

$uporabnik_id = (int) $_SESSION['uporabnik_id'];
$sporocilo = $_SESSION['sporocilo'] ?? '';
$napaka = $_SESSION['napaka'] ?? '';
unset($_SESSION['sporocilo'], $_SESSION['napaka']);

// Obdelava obrazcev (CREATE in DELETE za skupine)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = $_POST['akcija'] ?? '';

    if ($akcija === 'dodaj_skupino') {
        $naziv = trim($_POST['naziv'] ?? '');
        $opis = trim($_POST['opis'] ?? '');

        if ($naziv === '') {
            $_SESSION['napaka'] = "Naziv skupine je obvezen.";
        } elseif (mb_strlen($naziv) > 100) {
            $_SESSION['napaka'] = "Naziv skupine je lahko dolg največ 100 znakov.";
        } else {
            try {
                // Transakcija: ustvari skupino in takoj dodaj ustvarjalca kot člana
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "INSERT INTO Skupina (naziv, opis, ustvaril_uporabnik_id)
                     VALUES (:naziv, :opis, :uid)
                     RETURNING id"
                );
                $stmt->execute([
                    'naziv' => $naziv,
                    'opis' => $opis !== '' ? $opis : null,
                    'uid' => $uporabnik_id
                ]);
                $nova_skupina_id = (int) $stmt->fetchColumn();

                $stmt = $pdo->prepare(
                    "INSERT INTO Clanstvo (uporabnik_id, skupina_id)
                     VALUES (:uid, :sid)"
                );
                $stmt->execute([
                    'uid' => $uporabnik_id,
                    'sid' => $nova_skupina_id
                ]);

                $pdo->commit();
                $_SESSION['sporocilo'] = "Skupina je bila uspešno ustvarjena.";
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_SESSION['napaka'] = "Napaka pri ustvarjanju skupine.";
            }
        }
        header("Location: domov.php");
        exit;
    }

    if ($akcija === 'izbrisi_skupino') {
        $skupina_id = filter_input(INPUT_POST, 'skupina_id', FILTER_VALIDATE_INT);

        if (!$skupina_id) {
            $_SESSION['napaka'] = "Neveljavna skupina.";
        } else {
            // Skupino lahko izbriše samo uporabnik, ki jo je ustvaril
            $stmt = $pdo->prepare(
                "DELETE FROM Skupina
                 WHERE id = :sid AND ustvaril_uporabnik_id = :uid"
            );
            $stmt->execute([
                'sid' => $skupina_id,
                'uid' => $uporabnik_id
            ]);

            if ($stmt->rowCount() > 0) {
                $_SESSION['sporocilo'] = "Skupina in vsi njeni stroški so bili izbrisani.";
            } else {
                $_SESSION['napaka'] = "Skupine ni mogoče izbrisati (nisi lastnik ali ne obstaja).";
            }
        }
        header("Location: domov.php");
        exit;
    }
}

// READ: pridobi vse skupine, katerih član je prijavljeni uporabnik
$stmt = $pdo->prepare(
    "SELECT
        s.id,
        s.naziv,
        s.opis,
        s.ustvaril_uporabnik_id,
        s.ustvarjeno_ob,
        (SELECT COUNT(*) FROM Clanstvo c2 WHERE c2.skupina_id = s.id) AS st_clanov,
        (SELECT COUNT(*) FROM Strosek st WHERE st.skupina_id = s.id) AS st_stroskov,
        (SELECT COALESCE(SUM(st.znesek), 0) FROM Strosek st WHERE st.skupina_id = s.id) AS skupni_znesek
     FROM Skupina s
     INNER JOIN Clanstvo c ON c.skupina_id = s.id
     WHERE c.uporabnik_id = :uid
     ORDER BY s.ustvarjeno_ob DESC"
);
$stmt->execute(['uid' => $uporabnik_id]);
$skupine = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="sl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Domov – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php require 'header.php'; ?>
    <main class="glavni-kontejner">
        <div class="stran-naslov">
            <h1>Moje skupine</h1>
            <p class="podnaslov">Ustvari novo skupino ali odpri obstoječo za pregled stroškov.</p>
        </div>

        <?php if ($sporocilo): ?>
            <p class="obvestilo"><?= htmlspecialchars($sporocilo, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if ($napaka): ?>
            <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <section class="kartica">
            <h2>Nova skupina</h2>
            <form method="POST" class="obrazec-vrsta">
                <input type="hidden" name="akcija" value="dodaj_skupino">
                <div class="polje">
                    <label for="naziv">Naziv skupine</label>
                    <input type="text" id="naziv" name="naziv" maxlength="100" placeholder="npr. Izlet v London" required>
                </div>
                <div class="polje polje-siroko">
                    <label for="opis">Opis (neobvezno)</label>
                    <input type="text" id="opis" name="opis" placeholder="Kratek opis skupnih stroškov">
                </div>
                <div class="polje-gumb">
                    <button type="submit" class="gumb gumb-primarni">Ustvari skupino</button>
                </div>
            </form>
        </section>

        <section class="kartica">
            <h2>Moje skupine</h2>
            <?php if (empty($skupine)): ?>
                <p class="prazno-stanje">Trenutno nisi član nobene skupine. Ustvari prvo skupino zgoraj.</p>
            <?php else: ?>
                <div class="tabela-ovoj">
                    <table class="tabela">
                        <thead>
                            <tr>
                                <th>Naziv</th>
                                <th>Opis</th>
                                <th>Člani</th>
                                <th>Stroški</th>
                                <th>Skupaj</th>
                                <th>Akcije</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($skupine as $s): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($s['naziv'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($s['opis'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= (int) $s['st_clanov'] ?></td>
                                    <td><?= (int) $s['st_stroskov'] ?></td>
                                    <td><?= number_format((float) $s['skupni_znesek'], 2, ',', '.') ?> €</td>
                                    <td class="akcije">
                                        <a href="skupina.php?id=<?= (int) $s['id'] ?>" class="gumb gumb-primarni gumb-mali">Odpri</a>
                                        <?php if ((int) $s['ustvaril_uporabnik_id'] === $uporabnik_id): ?>
                                            <a href="skupina_uredi.php?id=<?= (int) $s['id'] ?>" class="gumb gumb-uredi gumb-mali">Uredi</a>
                                            <form method="POST" class="inline-obrazec" onsubmit="return confirm('Res želiš izbrisati skupino in vse njene stroške?');">
                                                <input type="hidden" name="akcija" value="izbrisi_skupino">
                                                <input type="hidden" name="skupina_id" value="<?= (int) $s['id'] ?>">
                                                <button type="submit" class="gumb gumb-izbrisi gumb-mali">Izbriši</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
