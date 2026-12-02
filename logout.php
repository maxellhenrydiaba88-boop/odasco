<?php
// Start session
session_start();

// Unset all session variables
$_SESSION = [];

// Delete the session cookie (if it exists)
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), 
        '', 
        time() - 42000, 
        $params["path"], 
        $params["domain"], 
        $params["secure"],   // true if using HTTPS
        $params["httponly"]  // prevent JavaScript access
    );
}

// Destroy the session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit;
