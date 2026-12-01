<?php

// Database Configuration Constants
define('DB_HOST', 'localhost');
define('DB_NAME', 'k6enhsl_com6011_wellbeing');
define('DB_USER', 'k6enhsl_TestUser');
define('DB_PASS', 'WADcom6011!');
define('DB_CHARSET', 'utf8mb4');

// Data Source Name (DSN)
$dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;

// PDO Configuration Options
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Instantiate PDO instance
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // Log technical error internally for debugging
    error_log("Database Connection Error: " . $e->getMessage());
    
    // Display generic error to user to prevent exposing credentials
    die("Unable to connect to the database. Please verify your system configuration.");
}