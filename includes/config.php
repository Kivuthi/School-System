
<?php

// Set PHP timezone to East Africa Time
date_default_timezone_set('Africa/Nairobi');

// Database configuration
$host = "localhost";
$dbname = "online_exam_db";
$username = "root";
$password = "";

try {

    // Create PDO database connection
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password
    );

    // PDO configuration
    $pdo->setAttribute(
        PDO::ATTR_ERRMODE,
        PDO::ERRMODE_EXCEPTION
    );

    $pdo->setAttribute(
        PDO::ATTR_DEFAULT_FETCH_MODE,
        PDO::FETCH_ASSOC
    );

    $pdo->setAttribute(
        PDO::ATTR_EMULATE_PREPARES,
        false
    );

    // Synchronize MySQL with Kenya's timezone
    $pdo->exec("SET time_zone = '+03:00'");

} catch (PDOException $e) {

    error_log($e->getMessage());
    die("Database connection failed.");

}
