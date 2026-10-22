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

    echo "✅ Databaseverbinding werkt!";
    
} catch (PDOException $e) {
    echo "❌ Databaseverbinding mislukt: " . $e->getMessage();
}