<?php
$pdo = new PDO(
    'mysql:host=database;dbname=organisatie_app;charset=utf8mb4',
    'teamproject',
    'teamproject',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$pagina = $_GET['pagina'] ?? 'dashboard';
$weergave = $_GET['weergave'] ?? 'week';
$datum = $_GET['datum'] ?? date('Y-m-d');
$zoek = trim($_GET['zoek'] ?? '');
$status = $_GET['status'] ?? 'alles';
$categorie = $_GET['categorie'] ?? 'alles';
$bewerken = isset($_GET['bewerken']) ? (int) $_GET['bewerken'] : 0;

function h($waarde) {
    return htmlspecialchars((string) $waarde, ENT_QUOTES, 'UTF-8');
}

function doorsturen($pagina, $extra = []) {
    header('Location: index.php?' . http_build_query(array_merge(['pagina' => $pagina], $extra)));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actie = $_POST['actie'] ?? '';

    if ($actie === 'taak_toevoegen') {
        $stmt = $pdo->prepare('INSERT INTO taken (titel, deadline, categorie, vak, prioriteit) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([
            trim($_POST['titel']),
            $_POST['deadline'] ?: null,
            $_POST['categorie'],
            trim($_POST['vak']) ?: null,
            $_POST['prioriteit']
        ]);
        doorsturen('school');
    }

    if ($actie === 'taak_status') {
        $stmt = $pdo->prepare('UPDATE taken SET voltooid = NOT voltooid WHERE id = ?');
        $stmt->execute([(int) $_POST['id']]);
        doorsturen($_POST['terug'] ?? 'school');
    }

    if ($actie === 'taak_verwijderen') {
        $stmt = $pdo->prepare('DELETE FROM taken WHERE id = ?');
        $stmt->execute([(int) $_POST['id']]);
        doorsturen($_POST['terug'] ?? 'school');
    }

    if ($actie === 'afspraak_opslaan') {
        $id = (int) ($_POST['id'] ?? 0);
        $gegevens = [
            trim($_POST['titel']),
            $_POST['datum'],
            $_POST['begintijd'],
            $_POST['eindtijd'] ?: null,
            trim($_POST['omschrijving']) ?: null
        ];

        if ($id) {
            $stmt = $pdo->prepare('UPDATE afspraken SET titel=?, datum=?, begintijd=?, eindtijd=?, omschrijving=? WHERE id=?');
            $stmt->execute([...$gegevens, $id]);
        } else {
            $stmt = $pdo->prepare('INSERT INTO afspraken (titel, datum, begintijd, eindtijd, omschrijving) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute($gegevens);
        }
        doorsturen('agenda', ['datum' => $_POST['datum'], 'weergave' => $weergave]);
    }

    if ($actie === 'afspraak_verwijderen') {
        $stmt = $pdo->prepare('DELETE FROM afspraken WHERE id = ?');
        $stmt->execute([(int) $_POST['id']]);
        doorsturen('agenda', ['datum' => $datum, 'weergave' => $weergave]);
    }
}

$taakQuery = 'SELECT * FROM taken WHERE 1=1';
$taakParams = [];

if ($zoek !== '') {
    $taakQuery .= ' AND (titel LIKE ? OR vak LIKE ?)';
    $taakParams[] = "%$zoek%";
    $taakParams[] = "%$zoek%";
}
if ($status === 'open') $taakQuery .= ' AND voltooid = 0';
if ($status === 'klaar') $taakQuery .= ' AND voltooid = 1';
if ($categorie !== 'alles') {
    $taakQuery .= ' AND categorie = ?';
    $taakParams[] = $categorie;
}
$taakQuery .= ' ORDER BY deadline IS NULL, deadline ASC, prioriteit ASC';
$stmt = $pdo->prepare($taakQuery);
$stmt->execute($taakParams);
$taken = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totaalTaken = (int) $pdo->query('SELECT COUNT(*) FROM taken')->fetchColumn();
$openTaken = (int) $pdo->query('SELECT COUNT(*) FROM taken WHERE voltooid = 0')->fetchColumn();
$afgerondeTaken = (int) $pdo->query('SELECT COUNT(*) FROM taken WHERE voltooid = 1')->fetchColumn();

$afspraakBewerken = null;
if ($bewerken) {
    $stmt = $pdo->prepare('SELECT * FROM afspraken WHERE id = ?');
    $stmt->execute([$bewerken]);
    $afspraakBewerken = $stmt->fetch(PDO::FETCH_ASSOC);
}

$start = new DateTime($datum);
$einde = clone $start;

if ($weergave === 'dag') {
    $van = $start->format('Y-m-d');
    $tot = $van;
} elseif ($weergave === 'maand') {
    $start->modify('first day of this month');
    $einde = clone $start;
    $einde->modify('last day of this month');
    $van = $start->format('Y-m-d');
    $tot = $einde->format('Y-m-d');
} else {
    $start->modify('monday this week');
    $einde = clone $start;
    $einde->modify('+6 days');
    $van = $start->format('Y-m-d');
    $tot = $einde->format('Y-m-d');
}

$stmt = $pdo->prepare('SELECT * FROM afspraken WHERE datum BETWEEN ? AND ? ORDER BY datum, begintijd');
$stmt->execute([$van, $tot]);
$afspraken = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare('SELECT * FROM taken WHERE deadline BETWEEN ? AND ? ORDER BY deadline');
$stmt->execute([$van, $tot]);
$agendaTaken = $stmt->fetchAll(PDO::FETCH_ASSOC);

$afsprakenPerDag = [];
foreach ($afspraken as $afspraak) $afsprakenPerDag[$afspraak['datum']][] = $afspraak;
$takenPerDag = [];
foreach ($agendaTaken as $taak) $takenPerDag[$taak['deadline']][] = $taak;

$dagen = [];
$dag = new DateTime($van);
$laatsteDag = new DateTime($tot);
while ($dag <= $laatsteDag) {
    $dagen[] = $dag->format('Y-m-d');
    $dag->modify('+1 day');
}

$vorige = new DateTime($datum);
$volgende = new DateTime($datum);
if ($weergave === 'dag') {
    $vorige->modify('-1 day');
    $volgende->modify('+1 day');
} elseif ($weergave === 'maand') {
    $vorige->modify('first day of this month')->modify('-1 month');
    $volgende->modify('first day of this month')->modify('+1 month');
} else {
    $vorige->modify('monday this week')->modify('-1 week');
    $volgende->modify('monday this week')->modify('+1 week');
}

$maandStart = new DateTime($datum);
$maandStart->modify('first day of this month');
$kalenderStart = clone $maandStart;
$kalenderStart->modify('monday this week');
$kalenderEinde = clone $kalenderStart;
$kalenderEinde->modify('+41 days');
?>
<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planning</title>
    <link rel="stylesheet" href="styles.css?v=2">
</head>
<body>
<header>
    <h1>Mijn planning</h1>
    <nav>
        <a href="index.php?pagina=dashboard">Dashboard</a>
        <a href="index.php?pagina=agenda">Agenda</a>
        <a href="index.php?pagina=school">School</a>
    </nav>
</header>

<main>
<?php if ($pagina === 'dashboard'): ?>
    <h2>Dashboard</h2>
    <section class="dashboard">
        <div class="dashboard-kaart"><h3>Totaal</h3><p><?= $totaalTaken ?></p></div>
        <div class="dashboard-kaart"><h3>Openstaand</h3><p><?= $openTaken ?></p></div>
        <div class="dashboard-kaart"><h3>Afgerond</h3><p><?= $afgerondeTaken ?></p></div>
    </section>

    <h3>Openstaande taken</h3>
    <?php foreach ($taken as $taak): ?>
        <?php if (!$taak['voltooid']): ?>
            <p><?= h($taak['titel']) ?> — <?= h($taak['deadline'] ?: 'Geen datum') ?></p>
        <?php endif; ?>
    <?php endforeach; ?>

    <h3>Komende afspraken</h3>
    <?php
    $komend = $pdo->query('SELECT * FROM afspraken WHERE datum >= CURDATE() ORDER BY datum, begintijd LIMIT 5')->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <?php foreach ($komend as $afspraak): ?>
        <p><?= h($afspraak['datum']) ?> om <?= h(substr($afspraak['begintijd'], 0, 5)) ?> — <?= h($afspraak['titel']) ?></p>
    <?php endforeach; ?>

<?php elseif ($pagina === 'agenda'): ?>
    <h2>Agenda</h2>
    <div class="agenda-knoppen">
        <a href="index.php?pagina=agenda&weergave=dag&datum=<?= h($datum) ?>">Dag</a>
        <a href="index.php?pagina=agenda&weergave=week&datum=<?= h($datum) ?>">Week</a>
        <a href="index.php?pagina=agenda&weergave=maand&datum=<?= h($datum) ?>">Maand</a>
    </div>

    <div class="agenda-navigatie">
        <a href="index.php?pagina=agenda&weergave=<?= h($weergave) ?>&datum=<?= $vorige->format('Y-m-d') ?>">Vorige</a>
        <strong><?= h($van) ?> t/m <?= h($tot) ?></strong>
        <a href="index.php?pagina=agenda&weergave=<?= h($weergave) ?>&datum=<?= $volgende->format('Y-m-d') ?>">Volgende</a>
        <form method="get">
            <input type="hidden" name="pagina" value="agenda">
            <input type="hidden" name="weergave" value="<?= h($weergave) ?>">
            <input type="date" name="datum" value="<?= h($datum) ?>">
            <button type="submit">Ga naar datum</button>
        </form>
    </div>

    <?php if ($weergave === 'maand'): ?>
        <div class="maand-grid">
            <?php foreach (['Ma','Di','Wo','Do','Vr','Za','Zo'] as $naam): ?>
                <strong><?= $naam ?></strong>
            <?php endforeach; ?>
            <?php
            $kalenderDag = clone $kalenderStart;
            while ($kalenderDag <= $kalenderEinde):
                $dagDatum = $kalenderDag->format('Y-m-d');
            ?>
                <div class="maand-dag">
                    <strong><?= $kalenderDag->format('j') ?></strong>
                    <?php foreach ($afsprakenPerDag[$dagDatum] ?? [] as $item): ?>
                        <p><?= h(substr($item['begintijd'], 0, 5)) ?> <?= h($item['titel']) ?></p>
                    <?php endforeach; ?>
                    <?php foreach ($takenPerDag[$dagDatum] ?? [] as $item): ?>
                        <p>Taak: <?= h($item['titel']) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php
                $kalenderDag->modify('+1 day');
            endwhile;
            ?>
        </div>
    <?php else: ?>
        <?php foreach ($dagen as $dagDatum): ?>
            <section class="agenda-dag">
                <h3><?= h(date('d-m-Y', strtotime($dagDatum))) ?></h3>
                <?php foreach ($afsprakenPerDag[$dagDatum] ?? [] as $item): ?>
                    <p>
                        <?= h(substr($item['begintijd'], 0, 5)) ?>
                        <?= h($item['titel']) ?>
                        <a href="index.php?pagina=agenda&datum=<?= h($datum) ?>&weergave=<?= h($weergave) ?>&bewerken=<?= (int) $item['id'] ?>">Bewerken</a>
                        <form method="post" class="verwijder-form">
                            <input type="hidden" name="actie" value="afspraak_verwijderen">
                            <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                            <button type="submit">Verwijderen</button>
                        </form>
                    </p>
                <?php endforeach; ?>
                <?php foreach ($takenPerDag[$dagDatum] ?? [] as $item): ?>
                    <p>Taak: <?= h($item['titel']) ?></p>
                <?php endforeach; ?>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

    <h3><?= $afspraakBewerken ? 'Afspraak aanpassen' : 'Afspraak toevoegen' ?></h3>
    <form method="post">
        <input type="hidden" name="actie" value="afspraak_opslaan">
        <input type="hidden" name="id" value="<?= (int) ($afspraakBewerken['id'] ?? 0) ?>">
        <label>Titel</label>
        <input type="text" name="titel" required value="<?= h($afspraakBewerken['titel'] ?? '') ?>">
        <label>Datum</label>
        <input type="date" name="datum" required value="<?= h($afspraakBewerken['datum'] ?? $datum) ?>">
        <label>Begintijd</label>
        <input type="time" name="begintijd" required value="<?= h(isset($afspraakBewerken['begintijd']) ? substr($afspraakBewerken['begintijd'], 0, 5) : '') ?>">
        <label>Eindtijd</label>
        <input type="time" name="eindtijd" value="<?= h(isset($afspraakBewerken['eindtijd']) ? substr($afspraakBewerken['eindtijd'], 0, 5) : '') ?>">
        <label>Omschrijving</label>
        <textarea name="omschrijving"><?= h($afspraakBewerken['omschrijving'] ?? '') ?></textarea>
        <button type="submit">Opslaan</button>
    </form>

<?php elseif ($pagina === 'school'): ?>
    <h2>Schooltaken</h2>
    <form method="get">
        <input type="hidden" name="pagina" value="school">
        <input type="search" name="zoek" placeholder="Zoek op taak of vak" value="<?= h($zoek) ?>">
        <select name="status">
            <option value="alles" <?= $status === 'alles' ? 'selected' : '' ?>>Alle statussen</option>
            <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Openstaand</option>
            <option value="klaar" <?= $status === 'klaar' ? 'selected' : '' ?>>Afgerond</option>
        </select>
        <select name="categorie">
            <option value="alles" <?= $categorie === 'alles' ? 'selected' : '' ?>>Alle categorieën</option>
            <option value="School" <?= $categorie === 'School' ? 'selected' : '' ?>>School</option>
            <option value="Persoonlijk" <?= $categorie === 'Persoonlijk' ? 'selected' : '' ?>>Persoonlijk</option>
        </select>
        <button type="submit">Zoeken</button>
    </form>

    <h3>Nieuwe taak</h3>
    <form method="post">
        <input type="hidden" name="actie" value="taak_toevoegen">
        <label>Titel</label>
        <input type="text" name="titel" required>
        <label>Deadline</label>
        <input type="date" name="deadline">
        <label>Categorie</label>
        <select name="categorie">
            <option>School</option>
            <option>Persoonlijk</option>
        </select>
        <label>Vak</label>
        <input type="text" name="vak">
        <label>Prioriteit</label>
        <select name="prioriteit">
            <option>Laag</option>
            <option selected>Gemiddeld</option>
            <option>Hoog</option>
        </select>
        <button type="submit">Taak toevoegen</button>
    </form>

    <h3>Overzicht</h3>
    <?php foreach ($taken as $taak): ?>
        <article class="taak">
            <h4><?= h($taak['titel']) ?></h4>
            <p>
                <?= h($taak['vak'] ?: 'Geen vak') ?> |
                <?= h($taak['categorie']) ?> |
                Prioriteit: <?= h($taak['prioriteit']) ?> |
                Deadline: <?= h($taak['deadline'] ?: 'Geen datum') ?> |
                <?= $taak['voltooid'] ? 'Afgerond' : 'Openstaand' ?>
            </p>
            <form method="post">
                <input type="hidden" name="actie" value="taak_status">
                <input type="hidden" name="id" value="<?= (int) $taak['id'] ?>">
                <input type="hidden" name="terug" value="school">
                <button type="submit"><?= $taak['voltooid'] ? 'Opnieuw openen' : 'Afronden' ?></button>
            </form>
            <form method="post" class="verwijder-form">
                <input type="hidden" name="actie" value="taak_verwijderen">
                <input type="hidden" name="id" value="<?= (int) $taak['id'] ?>">
                <input type="hidden" name="terug" value="school">
                <button type="submit">Verwijderen</button>
            </form>
        </article>
    <?php endforeach; ?>
<?php endif; ?>
</main>
<script src="javascript.js"></script>
</body>
</html>
