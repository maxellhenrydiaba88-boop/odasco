<?php
// ----------------- Database Configuration -----------------
$host     = "sql204.infinityfree.com";      // usually localhost
$dbname   = "if0_43592989_odasco_voting";  // replace with your DB name
$username = "if0_43592989";           // DB username
$password = "SXrUDSMkIo";               // DB password

try {
    // Set PDO options for security
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // throw exceptions on errors
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // fetch associative arrays
        PDO::ATTR_EMULATE_PREPARES   => false,                  // use native prepared statements
    ]);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// ----------------- Helper Functions -----------------

// Clean input data to prevent XSS and extra spaces
function clean_input($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

// Redirect helper
function redirect($url) {
    header("Location: $url");
    exit;
}