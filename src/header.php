<?php
// Skupna zgornja navigacijska vrstica za prijavljene strani
$trenutna_stran = basename($_SERVER['PHP_SELF']);
?>
<header class="glavna-navigacija">
    <div class="nav-vsebina">
        <a href="domov.php" class="nav-znamka">Skupinski stroški</a>
        <nav class="nav-povezave" aria-label="Glavna navigacija">
            <a href="domov.php" class="nav-gumb <?= $trenutna_stran === 'domov.php' ? 'aktiven' : '' ?>" <?= $trenutna_stran === 'domov.php' ? 'aria-current="page"' : '' ?>>Domov</a>
            <span class="nav-uporabnik" aria-label="Prijavljeni uporabnik"><?= htmlspecialchars($_SESSION['ime'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
            <a href="odjava.php" class="nav-gumb nav-odjava">Odjava</a>
        </nav>
    </div>
</header>
