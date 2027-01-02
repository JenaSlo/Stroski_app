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

// Iskanje in sortiranje skupin (GET parametri + whitelist proti SQL injection)
$iskanje = trim($_GET['iskanje'] ?? '');
$sort_dovoljeni = [
    'datum' => 's.ustvarjeno_ob',
    'naziv' => 's.naziv',
    'clani' => 'st_clanov',
    'stroski' => 'st_stroskov',
    'znesek' => 'skupni_znesek'
];
$sort_kljuc = $_GET['sort'] ?? 'datum';
if (!array_key_exists($sort_kljuc, $sort_dovoljeni)) {
    $sort_kljuc = 'datum';
}
$smer = strtolower($_GET['smer'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$sql_sort = $sort_dovoljeni[$sort_kljuc];
$sql_smer = $smer === 'asc' ? 'ASC' : 'DESC';

$pogoji = ['c.uporabnik_id = :uid'];
$parametri = ['uid' => $uporabnik_id];

if ($iskanje !== '') {
    $vzorec = '%' . $iskanje . '%';
    $pogoji[] = "(s.naziv ILIKE :iskanje_naziv OR COALESCE(s.opis, '') ILIKE :iskanje_opis)";
    $parametri['iskanje_naziv'] = $vzorec;
    $parametri['iskanje_opis'] = $vzorec;
}

$where_sql = implode(' AND ', $pogoji);

// READ: pridobi skupine, katerih član je prijavljeni uporabnik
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
     WHERE $where_sql
     ORDER BY $sql_sort $sql_smer, s.id DESC"
);
$stmt->execute($parametri);
$skupine = $stmt->fetchAll();

$je_filtrirano = ($iskanje !== '' || $sort_kljuc !== 'datum' || $smer !== 'desc');

// Pomožna funkcija za povezave sortiranja v glavi tabele
function povezava_sort_skupine(string $stolpec, string $trenutni_sort, string $trenutna_smer, string $iskanje): string {
    $nova_smer = ($trenutni_sort === $stolpec && $trenutna_smer === 'asc') ? 'desc' : 'asc';
    $params = ['sort' => $stolpec, 'smer' => $nova_smer];
    if ($iskanje !== '') {
        $params['iskanje'] = $iskanje;
    }
    return 'domov.php?' . http_build_query($params);
}

function puscica_sort(string $stolpec, string $trenutni_sort, string $trenutna_smer): string {
    if ($trenutni_sort !== $stolpec) {
        return '';
    }
    return $trenutna_smer === 'asc' ? ' ▲' : ' ▼';
}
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
            <form method="GET" action="domov.php" class="obrazec-vrsta filter-vrsta" aria-label="Iskanje in sortiranje skupin">
                <div class="polje polje-siroko">
                    <label for="iskanje">Iskanje</label>
                    <input type="text" id="iskanje" name="iskanje" value="<?= htmlspecialchars($iskanje, ENT_QUOTES, 'UTF-8') ?>" placeholder="Išči po nazivu ali opisu...">
                </div>
                <div class="polje">
                    <label for="sort">Sortiraj po</label>
                    <select id="sort" name="sort">
                        <option value="datum" <?= $sort_kljuc === 'datum' ? 'selected' : '' ?>>Datumu nastanka</option>
                        <option value="naziv" <?= $sort_kljuc === 'naziv' ? 'selected' : '' ?>>Nazivu</option>
                        <option value="clani" <?= $sort_kljuc === 'clani' ? 'selected' : '' ?>>Številu članov</option>
                        <option value="stroski" <?= $sort_kljuc === 'stroski' ? 'selected' : '' ?>>Številu stroškov</option>
                        <option value="znesek" <?= $sort_kljuc === 'znesek' ? 'selected' : '' ?>>Skupnem znesku</option>
                    </select>
                </div>
                <div class="polje">
                    <label for="smer">Smer</label>
                    <select id="smer" name="smer">
                        <option value="desc" <?= $smer === 'desc' ? 'selected' : '' ?>>Padajoče</option>
                        <option value="asc" <?= $smer === 'asc' ? 'selected' : '' ?>>Naraščajoče</option>
                    </select>
                </div>
                <?php if ($je_filtrirano): ?>
                    <div class="polje-gumb akcije">
                        <a href="domov.php" class="gumb gumb-sekundarni">Počisti filtre</a>
                    </div>
                <?php endif; ?>
            </form>

            <?php if (empty($skupine)): ?>
                <p class="prazno-stanje">
                    <?= $iskanje !== '' ? 'Nobena skupina ne ustreza iskanju.' : 'Trenutno nisi član nobene skupine. Ustvari prvo skupino zgoraj.' ?>
                </p>
            <?php else: ?>
                <div class="tabela-ovoj">
                    <table class="tabela">
                        <thead>
                            <tr>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_skupine('naziv', $sort_kljuc, $smer, $iskanje), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Naziv<?= puscica_sort('naziv', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>Opis</th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_skupine('clani', $sort_kljuc, $smer, $iskanje), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Člani<?= puscica_sort('clani', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_skupine('stroski', $sort_kljuc, $smer, $iskanje), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Stroški<?= puscica_sort('stroski', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_skupine('znesek', $sort_kljuc, $smer, $iskanje), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Skupaj<?= puscica_sort('znesek', $sort_kljuc, $smer) ?></a>
                                </th>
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
    <script src="filtri.js"></script>
</body>
</html>
