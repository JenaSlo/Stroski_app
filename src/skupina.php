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

// Preveri, ali je prijavljeni uporabnik član skupine in pridobi podatke skupine
$stmt = $pdo->prepare(
    "SELECT s.id, s.naziv, s.opis, s.ustvaril_uporabnik_id
     FROM Skupina s
     INNER JOIN Clanstvo c ON c.skupina_id = s.id
     WHERE s.id = :sid AND c.uporabnik_id = :uid"
);
$stmt->execute([
    'sid' => $skupina_id,
    'uid' => $uporabnik_id
]);
$skupina = $stmt->fetch();

if (!$skupina) {
    $_SESSION['napaka'] = "Nimaš dostopa do te skupine.";
    header("Location: domov.php");
    exit;
}

$je_lastnik = ((int) $skupina['ustvaril_uporabnik_id'] === $uporabnik_id);

$sporocilo = $_SESSION['sporocilo'] ?? '';
$napaka = $_SESSION['napaka'] ?? '';
unset($_SESSION['sporocilo'], $_SESSION['napaka']);

// Pridobi člane skupine
$stmt = $pdo->prepare(
    "SELECT u.id, u.ime, u.priimek, u.eposta
     FROM Clanstvo c
     INNER JOIN Uporabnik u ON u.id = c.uporabnik_id
     WHERE c.skupina_id = :sid
     ORDER BY u.ime, u.priimek"
);
$stmt->execute(['sid' => $skupina_id]);
$clani = $stmt->fetchAll();
$clani_idji = array_map(fn($c) => (int) $c['id'], $clani);

// Pridobi kategorije stroškov
$kategorije = $pdo->query("SELECT id, naziv FROM Kategorija ORDER BY id")->fetchAll();
$kategorije_idji = array_map(fn($k) => (int) $k['id'], $kategorije);

// Obdelava obrazcev (CREATE/DELETE stroškov in dodajanje/odstranjevanje članov)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = $_POST['akcija'] ?? '';

    if ($akcija === 'dodaj_strosek') {
        $naziv = trim($_POST['naziv'] ?? '');
        $znesek_raw = str_replace(',', '.', trim($_POST['znesek'] ?? ''));
        $datum = trim($_POST['datum'] ?? '');
        $kategorija_id = filter_input(INPUT_POST, 'kategorija_id', FILTER_VALIDATE_INT);
        $placnik_id = filter_input(INPUT_POST, 'placnik_id', FILTER_VALIDATE_INT);
        $datum_obj = DateTime::createFromFormat('Y-m-d', $datum);

        if ($naziv === '' || mb_strlen($naziv) > 100) {
            $_SESSION['napaka'] = "Naziv stroška je obvezen (največ 100 znakov).";
        } elseif (!is_numeric($znesek_raw) || (float) $znesek_raw <= 0) {
            $_SESSION['napaka'] = "Znesek mora biti pozitivno število.";
        } elseif (!$datum_obj || $datum_obj->format('Y-m-d') !== $datum) {
            $_SESSION['napaka'] = "Datum ni veljaven.";
        } elseif (!$kategorija_id || !in_array($kategorija_id, $kategorije_idji, true)) {
            $_SESSION['napaka'] = "Izberi veljavno kategorijo.";
        } elseif (!$placnik_id || !in_array($placnik_id, $clani_idji, true)) {
            $_SESSION['napaka'] = "Plačnik mora biti član skupine.";
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO Strosek (skupina_id, placnik_id, kategorija_id, naziv, znesek, datum)
                 VALUES (:sid, :pid, :kid, :naziv, :znesek, :datum)"
            );
            $stmt->execute([
                'sid' => $skupina_id,
                'pid' => $placnik_id,
                'kid' => $kategorija_id,
                'naziv' => $naziv,
                'znesek' => round((float) $znesek_raw, 2),
                'datum' => $datum
            ]);
            $_SESSION['sporocilo'] = "Strošek je bil uspešno dodan.";
        }
        header("Location: skupina.php?id=" . $skupina_id);
        exit;
    }

    if ($akcija === 'izbrisi_strosek') {
        $strosek_id = filter_input(INPUT_POST, 'strosek_id', FILTER_VALIDATE_INT);

        if (!$strosek_id) {
            $_SESSION['napaka'] = "Neveljaven strošek.";
        } else {
            $stmt = $pdo->prepare(
                "DELETE FROM Strosek
                 WHERE id = :stid AND skupina_id = :sid"
            );
            $stmt->execute([
                'stid' => $strosek_id,
                'sid' => $skupina_id
            ]);

            if ($stmt->rowCount() > 0) {
                $_SESSION['sporocilo'] = "Strošek je bil izbrisan.";
            } else {
                $_SESSION['napaka'] = "Stroška ni bilo mogoče izbrisati.";
            }
        }
        header("Location: skupina.php?id=" . $skupina_id);
        exit;
    }

    if ($akcija === 'dodaj_clana') {
        $eposta = trim($_POST['eposta'] ?? '');

        if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['napaka'] = "Vnesi veljaven e-poštni naslov.";
        } else {
            $stmt = $pdo->prepare("SELECT id, ime, priimek FROM Uporabnik WHERE eposta = :eposta");
            $stmt->execute(['eposta' => $eposta]);
            $nov_uporabnik = $stmt->fetch();

            if (!$nov_uporabnik) {
                $_SESSION['napaka'] = "Uporabnik s to e-pošto ne obstaja.";
            } elseif (in_array((int) $nov_uporabnik['id'], $clani_idji, true)) {
                $_SESSION['napaka'] = "Ta uporabnik je že član skupine.";
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO Clanstvo (uporabnik_id, skupina_id)
                     VALUES (:uid, :sid)"
                );
                $stmt->execute([
                    'uid' => (int) $nov_uporabnik['id'],
                    'sid' => $skupina_id
                ]);
                $_SESSION['sporocilo'] = "Uporabnik " . $nov_uporabnik['ime'] . " " . $nov_uporabnik['priimek'] . " je bil dodan v skupino.";
            }
        }
        header("Location: skupina.php?id=" . $skupina_id);
        exit;
    }

    if ($akcija === 'odstrani_clana' && $je_lastnik) {
        $clan_id = filter_input(INPUT_POST, 'clan_id', FILTER_VALIDATE_INT);

        if (!$clan_id || $clan_id === $uporabnik_id) {
            $_SESSION['napaka'] = "Lastnika skupine ni mogoče odstraniti.";
        } else {
            $stmt = $pdo->prepare(
                "DELETE FROM Clanstvo
                 WHERE skupina_id = :sid AND uporabnik_id = :uid"
            );
            $stmt->execute([
                'sid' => $skupina_id,
                'uid' => $clan_id
            ]);
            $_SESSION['sporocilo'] = "Član je bil odstranjen iz skupine.";
        }
        header("Location: skupina.php?id=" . $skupina_id);
        exit;
    }
}

// Pridobi VSE stroške skupine za točen izračun povzetka in bilance
$stmt = $pdo->prepare(
    "SELECT placnik_id, znesek
     FROM Strosek
     WHERE skupina_id = :sid"
);
$stmt->execute(['sid' => $skupina_id]);
$vsi_stroski = $stmt->fetchAll();

// Osnovni izračun skupnih stroškov in bilance po članih
$skupni_znesek = 0.0;
$placano_po_clanu = [];
foreach ($clani as $c) {
    $placano_po_clanu[(int) $c['id']] = 0.0;
}
foreach ($vsi_stroski as $vs) {
    $znesek = (float) $vs['znesek'];
    $skupni_znesek += $znesek;
    $pid = (int) $vs['placnik_id'];
    if (!isset($placano_po_clanu[$pid])) {
        $placano_po_clanu[$pid] = 0.0;
    }
    $placano_po_clanu[$pid] += $znesek;
}
$stevilo_vseh_stroskov = count($vsi_stroski);
$stevilo_clanov = count($clani);
$delez_na_clana = $stevilo_clanov > 0 ? $skupni_znesek / $stevilo_clanov : 0.0;

// Iskanje, filtriranje in sortiranje stroškov (GET parametri + whitelist)
$iskanje = trim($_GET['iskanje'] ?? '');
$filter_kategorija = filter_input(INPUT_GET, 'kategorija', FILTER_VALIDATE_INT) ?: 0;
if ($filter_kategorija && !in_array($filter_kategorija, $kategorije_idji, true)) {
    $filter_kategorija = 0;
}
$filter_placnik = filter_input(INPUT_GET, 'placnik', FILTER_VALIDATE_INT) ?: 0;
if ($filter_placnik && !in_array($filter_placnik, $clani_idji, true)) {
    $filter_placnik = 0;
}

$sort_dovoljeni = [
    'datum' => 'st.datum',
    'naziv' => 'st.naziv',
    'kategorija' => 'k.naziv',
    'placnik' => 'u.ime',
    'znesek' => 'st.znesek'
];
$sort_kljuc = $_GET['sort'] ?? 'datum';
if (!array_key_exists($sort_kljuc, $sort_dovoljeni)) {
    $sort_kljuc = 'datum';
}
$smer = strtolower($_GET['smer'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
$sql_sort = $sort_dovoljeni[$sort_kljuc];
$sql_smer = $smer === 'asc' ? 'ASC' : 'DESC';

$pogoji = ['st.skupina_id = :sid'];
$parametri = ['sid' => $skupina_id];

if ($iskanje !== '') {
    $vzorec = '%' . $iskanje . '%';
    $pogoji[] = "(st.naziv ILIKE :iskanje_naziv OR k.naziv ILIKE :iskanje_kategorija OR (u.ime || ' ' || u.priimek) ILIKE :iskanje_placnik)";
    $parametri['iskanje_naziv'] = $vzorec;
    $parametri['iskanje_kategorija'] = $vzorec;
    $parametri['iskanje_placnik'] = $vzorec;
}
if ($filter_kategorija > 0) {
    $pogoji[] = 'st.kategorija_id = :filter_kid';
    $parametri['filter_kid'] = $filter_kategorija;
}
if ($filter_placnik > 0) {
    $pogoji[] = 'st.placnik_id = :filter_pid';
    $parametri['filter_pid'] = $filter_placnik;
}

$where_sql = implode(' AND ', $pogoji);

// READ: pridobi filtrirane in sortirane stroške skupine
$stmt = $pdo->prepare(
    "SELECT
        st.id,
        st.naziv,
        st.znesek,
        st.datum,
        st.placnik_id,
        u.ime AS placnik_ime,
        u.priimek AS placnik_priimek,
        k.naziv AS kategorija_naziv
     FROM Strosek st
     INNER JOIN Uporabnik u ON u.id = st.placnik_id
     INNER JOIN Kategorija k ON k.id = st.kategorija_id
     WHERE $where_sql
     ORDER BY $sql_sort $sql_smer, st.id DESC"
);
$stmt->execute($parametri);
$stroski = $stmt->fetchAll();

$je_filtrirano = ($iskanje !== '' || $filter_kategorija > 0 || $filter_placnik > 0 || $sort_kljuc !== 'datum' || $smer !== 'desc');

// Pomožne funkcije za povezave sortiranja v glavi tabele
function povezava_sort_stroski(
    int $skupina_id,
    string $stolpec,
    string $trenutni_sort,
    string $trenutna_smer,
    string $iskanje,
    int $filter_kategorija,
    int $filter_placnik
): string {
    $nova_smer = ($trenutni_sort === $stolpec && $trenutna_smer === 'asc') ? 'desc' : 'asc';
    $params = ['id' => $skupina_id, 'sort' => $stolpec, 'smer' => $nova_smer];
    if ($iskanje !== '') {
        $params['iskanje'] = $iskanje;
    }
    if ($filter_kategorija > 0) {
        $params['kategorija'] = $filter_kategorija;
    }
    if ($filter_placnik > 0) {
        $params['placnik'] = $filter_placnik;
    }
    return 'skupina.php?' . http_build_query($params);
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
    <title><?= htmlspecialchars($skupina['naziv'], ENT_QUOTES, 'UTF-8') ?> – Skupinski stroški</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <?php require 'header.php'; ?>
    <main class="glavni-kontejner">
        <div class="stran-naslov">
            <h1><?= htmlspecialchars($skupina['naziv'], ENT_QUOTES, 'UTF-8') ?></h1>
            <?php if (!empty($skupina['opis'])): ?>
                <p class="podnaslov"><?= htmlspecialchars($skupina['opis'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
        </div>

        <?php if ($sporocilo): ?>
            <p class="obvestilo"><?= htmlspecialchars($sporocilo, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <?php if ($napaka): ?>
            <p class="napaka"><?= htmlspecialchars($napaka, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>

        <section class="povzetek-vrsta">
            <div class="stat-kartica">
                <span class="stat-label">Skupaj stroškov</span>
                <strong class="stat-vrednost"><?= number_format($skupni_znesek, 2, ',', '.') ?> €</strong>
            </div>
            <div class="stat-kartica">
                <span class="stat-label">Število stroškov</span>
                <strong class="stat-vrednost"><?= $stevilo_vseh_stroskov ?></strong>
            </div>
            <div class="stat-kartica">
                <span class="stat-label">Delež na člana</span>
                <strong class="stat-vrednost"><?= number_format($delez_na_clana, 2, ',', '.') ?> €</strong>
            </div>
        </section>

        <section class="kartica">
            <h2>Dodaj strošek</h2>
            <form method="POST" class="obrazec-vrsta">
                <input type="hidden" name="akcija" value="dodaj_strosek">
                <div class="polje polje-siroko">
                    <label for="naziv">Naziv stroška</label>
                    <input type="text" id="naziv" name="naziv" maxlength="100" placeholder="npr. Trgovina Mercator" required>
                </div>
                <div class="polje">
                    <label for="znesek">Znesek (€)</label>
                    <input type="number" id="znesek" name="znesek" step="0.01" min="0.01" placeholder="0.00" required>
                </div>
                <div class="polje">
                    <label for="datum">Datum</label>
                    <input type="date" id="datum" name="datum" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="polje">
                    <label for="kategorija_id">Kategorija</label>
                    <select id="kategorija_id" name="kategorija_id" required>
                        <?php foreach ($kategorije as $k): ?>
                            <option value="<?= (int) $k['id'] ?>"><?= htmlspecialchars($k['naziv'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="polje">
                    <label for="placnik_id">Plačnik</label>
                    <select id="placnik_id" name="placnik_id" required>
                        <?php foreach ($clani as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $uporabnik_id ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['ime'] . ' ' . $c['priimek'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="polje-gumb">
                    <button type="submit" class="gumb gumb-primarni">Dodaj strošek</button>
                </div>
            </form>
        </section>

        <section class="kartica">
            <div class="sekcija-glava">
                <h2>Seznam stroškov</h2>
                <?php if ($iskanje !== '' || $filter_kategorija > 0 || $filter_placnik > 0): ?>
                    <span class="rezultat-stevec">Prikazanih <?= count($stroski) ?> od <?= $stevilo_vseh_stroskov ?></span>
                <?php endif; ?>
            </div>

            <form method="GET" action="skupina.php" class="obrazec-vrsta filter-vrsta" aria-label="Iskanje in sortiranje stroškov">
                <input type="hidden" name="id" value="<?= $skupina_id ?>">
                <div class="polje polje-siroko">
                    <label for="iskanje">Iskanje</label>
                    <input type="text" id="iskanje" name="iskanje" value="<?= htmlspecialchars($iskanje, ENT_QUOTES, 'UTF-8') ?>" placeholder="Naziv, kategorija ali plačnik...">
                </div>
                <div class="polje">
                    <label for="filter_kategorija">Kategorija</label>
                    <select id="filter_kategorija" name="kategorija">
                        <option value="">Vse</option>
                        <?php foreach ($kategorije as $k): ?>
                            <option value="<?= (int) $k['id'] ?>" <?= (int) $k['id'] === $filter_kategorija ? 'selected' : '' ?>>
                                <?= htmlspecialchars($k['naziv'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="polje">
                    <label for="filter_placnik">Plačnik</label>
                    <select id="filter_placnik" name="placnik">
                        <option value="">Vsi</option>
                        <?php foreach ($clani as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $filter_placnik ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['ime'] . ' ' . $c['priimek'], ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="polje">
                    <label for="sort">Sortiraj po</label>
                    <select id="sort" name="sort">
                        <option value="datum" <?= $sort_kljuc === 'datum' ? 'selected' : '' ?>>Datumu</option>
                        <option value="naziv" <?= $sort_kljuc === 'naziv' ? 'selected' : '' ?>>Nazivu</option>
                        <option value="kategorija" <?= $sort_kljuc === 'kategorija' ? 'selected' : '' ?>>Kategoriji</option>
                        <option value="placnik" <?= $sort_kljuc === 'placnik' ? 'selected' : '' ?>>Plačniku</option>
                        <option value="znesek" <?= $sort_kljuc === 'znesek' ? 'selected' : '' ?>>Znesku</option>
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
                        <a href="skupina.php?id=<?= $skupina_id ?>" class="gumb gumb-sekundarni">Počisti filtre</a>
                    </div>
                <?php endif; ?>
            </form>

            <?php if (empty($stroski)): ?>
                <p class="prazno-stanje">
                    <?= ($iskanje !== '' || $filter_kategorija > 0 || $filter_placnik > 0) ? 'Noben strošek ne ustreza izbranim filtrom.' : 'V tej skupini še ni zabeleženih stroškov.' ?>
                </p>
            <?php else: ?>
                <div class="tabela-ovoj">
                    <table class="tabela">
                        <thead>
                            <tr>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_stroski($skupina_id, 'datum', $sort_kljuc, $smer, $iskanje, $filter_kategorija, $filter_placnik), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Datum<?= puscica_sort('datum', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_stroski($skupina_id, 'naziv', $sort_kljuc, $smer, $iskanje, $filter_kategorija, $filter_placnik), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Naziv<?= puscica_sort('naziv', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_stroski($skupina_id, 'kategorija', $sort_kljuc, $smer, $iskanje, $filter_kategorija, $filter_placnik), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Kategorija<?= puscica_sort('kategorija', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_stroski($skupina_id, 'placnik', $sort_kljuc, $smer, $iskanje, $filter_kategorija, $filter_placnik), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Plačnik<?= puscica_sort('placnik', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>
                                    <a href="<?= htmlspecialchars(povezava_sort_stroski($skupina_id, 'znesek', $sort_kljuc, $smer, $iskanje, $filter_kategorija, $filter_placnik), ENT_QUOTES, 'UTF-8') ?>" class="sort-povezava">Znesek<?= puscica_sort('znesek', $sort_kljuc, $smer) ?></a>
                                </th>
                                <th>Akcije</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($stroski as $st): ?>
                                <tr>
                                    <td><?= htmlspecialchars(date('d. m. Y', strtotime($st['datum'])), ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><strong><?= htmlspecialchars($st['naziv'], ENT_QUOTES, 'UTF-8') ?></strong></td>
                                    <td><?= htmlspecialchars($st['kategorija_naziv'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($st['placnik_ime'] . ' ' . $st['placnik_priimek'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= number_format((float) $st['znesek'], 2, ',', '.') ?> €</td>
                                    <td class="akcije">
                                        <a href="strosek_uredi.php?id=<?= (int) $st['id'] ?>" class="gumb gumb-uredi gumb-mali">Uredi</a>
                                        <form method="POST" class="inline-obrazec" onsubmit="return confirm('Res želiš izbrisati ta strošek?');">
                                            <input type="hidden" name="akcija" value="izbrisi_strosek">
                                            <input type="hidden" name="strosek_id" value="<?= (int) $st['id'] ?>">
                                            <button type="submit" class="gumb gumb-izbrisi gumb-mali">Izbriši</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="kartica">
            <h2>Člani in bilanca</h2>
            <div class="tabela-ovoj">
                <table class="tabela">
                    <thead>
                        <tr>
                            <th>Član</th>
                            <th>E-pošta</th>
                            <th>Plačal/a</th>
                            <th>Bilanca (plačal − delež)</th>
                            <?php if ($je_lastnik): ?>
                                <th>Akcije</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($clani as $c): ?>
                            <?php
                            $cid = (int) $c['id'];
                            $placano = $placano_po_clanu[$cid] ?? 0.0;
                            $bilanca = $placano - $delez_na_clana;
                            $razred_bilance = $bilanca > 0.004 ? 'pozitivno' : ($bilanca < -0.004 ? 'negativno' : '');
                            ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($c['ime'] . ' ' . $c['priimek'], ENT_QUOTES, 'UTF-8') ?>
                                    <?php if ($cid === (int) $skupina['ustvaril_uporabnik_id']): ?>
                                        <span class="znacka">Lastnik</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($c['eposta'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= number_format($placano, 2, ',', '.') ?> €</td>
                                <td class="<?= $razred_bilance ?>">
                                    <?= ($bilanca > 0.004 ? '+' : '') . number_format($bilanca, 2, ',', '.') ?> €
                                </td>
                                <?php if ($je_lastnik): ?>
                                    <td class="akcije">
                                        <?php if ($cid !== $uporabnik_id): ?>
                                            <form method="POST" class="inline-obrazec" onsubmit="return confirm('Odstranim člana iz skupine?');">
                                                <input type="hidden" name="akcija" value="odstrani_clana">
                                                <input type="hidden" name="clan_id" value="<?= $cid ?>">
                                                <button type="submit" class="gumb gumb-izbrisi gumb-mali">Odstrani</button>
                                            </form>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <form method="POST" class="obrazec-vrsta dodaj-clana-obrazec">
                <input type="hidden" name="akcija" value="dodaj_clana">
                <div class="polje polje-siroko">
                    <label for="eposta">Dodaj obstoječega uporabnika (e-pošta)</label>
                    <input type="email" id="eposta" name="eposta" placeholder="npr. maja@example.com" required>
                </div>
                <div class="polje-gumb">
                    <button type="submit" class="gumb gumb-primarni">Dodaj člana</button>
                </div>
            </form>
        </section>
    </main>
    <script src="filtri.js"></script>
</body>
</html>
