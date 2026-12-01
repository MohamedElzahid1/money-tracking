<?php
// Opens the database connection as $con.
// Settings come from config.php if it exists, otherwise config.example.php.

$configFile = file_exists(__DIR__ . '/config.php')
    ? __DIR__ . '/config.php'
    : __DIR__ . '/config.example.php';
$config = require $configFile;

// Turn database errors into exceptions, so a failed query never goes unnoticed
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $con = new mysqli($config['db_host'], $config['db_user'], $config['db_pass'], $config['db_name']);
    // utf8mb4 supports every character, including emoji
    $con->set_charset('utf8mb4');
} catch (Exception $e) {
    // Log the details, but only show visitors a simple message
    error_log('Database connection error: ' . $e->getMessage());
    $message = 'Could not connect to the database. Please try again later.';
    if (function_exists('sendResponse')) {
        sendResponse(['error' => $message], 500);
    }
    http_response_code(500);
    die($message);
}
