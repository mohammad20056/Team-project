<?php
$host = "database";
$dbname = "organisatie_app";
$username = "teamproject";
$password = "teamproject";

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    exit("Databaseverbinding mislukt.");
}

// Maak de tabel automatisch aan als deze nog niet bestaat.
$pdo->exec("
    CREATE TABLE IF NOT EXISTS taken (
        id INT AUTO_INCREMENT PRIMARY KEY,
        titel VARCHAR(255) NOT NULL,
        deadline DATE NULL,
        voltooid TINYINT(1) NOT NULL DEFAULT 0,
        aangemaakt_op TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )
");

$fout = "";

// Verwerk acties vanuit het formulier.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $actie = $_POST["actie"] ?? "";

    if ($actie === "toevoegen") {
        $titel = trim($_POST["titel"] ?? "");
        $deadline = trim($_POST["deadline"] ?? "");

        if ($titel === "" || strlen($titel) > 255) {
            $fout = "Vul een titel in van maximaal 255 tekens.";
        } else {
            $geldigeDeadline = null;

            if ($deadline !== "") {
                $datum = DateTime::createFromFormat("!Y-m-d", $deadline);

                if (!$datum || $datum->format("Y-m-d") !== $deadline) {
                    $fout = "Vul een geldige deadline in.";
                } else {
                    $geldigeDeadline = $deadline;
                }
            }

            if ($fout === "") {
                $sql = "INSERT INTO taken (titel, deadline)
                        VALUES (:titel, :deadline)";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    "titel" => $titel,
                    "deadline" => $geldigeDeadline
                ]);

                header("Location: index.php");
                exit;
            }
        }
    }

    if ($actie === "afvinken" || $actie === "verwijderen") {
        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );

        if ($id !== false && $id !== null) {
            if ($actie === "afvinken") {
                $stmt = $pdo->prepare("
                    UPDATE taken
                    SET voltooid = CASE
                        WHEN voltooid = 1 THEN 0
                        ELSE 1
                    END
                    WHERE id = :id
                ");
                $stmt->execute(["id" => $id]);
            } else {
                $stmt = $pdo->prepare(
                    "DELETE FROM taken WHERE id = :id"
                );
                $stmt->execute(["id" => $id]);
            }
        }

        header("Location: index.php");
        exit;
    }
}

// Haal de taken uit MySQL.
$stmt = $pdo->query("
    SELECT * FROM taken
    ORDER BY voltooid ASC, deadline IS NULL ASC,
             deadline ASC, aangemaakt_op DESC
");
$taken = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Bereken de dashboardcijfers.
$stats = $pdo->query("
    SELECT
        COUNT(*) AS totaal,
        COALESCE(SUM(voltooid = 1), 0) AS voltooid,
        COALESCE(SUM(voltooid = 0), 0) AS openstaand
    FROM taken
")->fetch(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="nl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mijn planning</title>
    <link rel="stylesheet" href="styles.css">
    <script src="javascript.js" defer></script>
</head>
<body>

<header class="site-header">
    <h1>Mijn planning</h1>
    <p>Organiseer je taken op één plek.</p>
</header>

<main class="container">

    <section class="dashboard">
        <h2>Dashboard</h2>

        <div class="dashboard-cards">
            <article class="card">
                <h3>Totaal</h3>
                <p><?= (int) $stats["totaal"] ?></p>
            </article>

            <article class="card">
                <h3>Openstaand</h3>
                <p><?= (int) $stats["openstaand"] ?></p>
            </article>

            <article class="card">
                <h3>Voltooid</h3>
                <p><?= (int) $stats["voltooid"] ?></p>
            </article>
        </div>
    </section>

    <section class="taken-section">
        <h2>Mijn taken</h2>

        <form method="POST" action="index.php" class="taak-form">
            <label for="titel">Taaknaam</label>
            <input
                type="text"
                id="titel"
                name="titel"
                maxlength="255"
                placeholder="Bijvoorbeeld: Engels leren"
                required
            >

            <label for="deadline">Deadline (optioneel)</label>
            <input type="date" id="deadline" name="deadline">

            <button type="submit" name="actie" value="toevoegen">
                Taak toevoegen
            </button>
        </form>

        <?php if ($fout !== ""): ?>
            <p class="error">
                <?= htmlspecialchars($fout, ENT_QUOTES, "UTF-8") ?>
            </p>
        <?php endif; ?>

        <?php if (count($taken) === 0): ?>
            <p>Je hebt nog geen taken. Voeg hierboven je eerste taak toe!</p>
        <?php else: ?>
            <div class="taken-lijst">
                <?php foreach ($taken as $taak): ?>
                    <article class="taak">
                        <div class="taak-info">
                            <h3 class="<?= $taak["voltooid"] ? "afgerond" : "" ?>">
                                <?= htmlspecialchars(
                                    $taak["titel"],
                                    ENT_QUOTES,
                                    "UTF-8"
                                ) ?>
                            </h3>

                            <p>
                                Deadline:
                                <?php if ($taak["deadline"]): ?>
                                    <?= date(
                                        "d-m-Y",
                                        strtotime($taak["deadline"])
                                    ) ?>
                                <?php else: ?>
                                    Geen deadline
                                <?php endif; ?>
                            </p>

                            <p>
                                Status:
                                <?= $taak["voltooid"] ? "Voltooid" : "Openstaand" ?>
                            </p>
                        </div>

                        <div class="taak-acties">
                            <form method="POST" action="index.php">
                                <input type="hidden" name="id"
                                       value="<?= (int) $taak["id"] ?>">
                                <button type="submit" name="actie"
                                        value="afvinken">
                                    <?= $taak["voltooid"]
                                        ? "Opnieuw openen"
                                        : "Afronden" ?>
                                </button>
                            </form>

                            <form method="POST" action="index.php"
                                  class="verwijder-form">
                                <input type="hidden" name="id"
                                       value="<?= (int) $taak["id"] ?>">
                                <button type="submit" name="actie"
                                        value="verwijderen"
                                        class="delete-button">
                                    Verwijderen
                                </button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

</main>

<footer>
    <p>Mijn planning &copy; 2026</p>
</footer>

</body>
</html>