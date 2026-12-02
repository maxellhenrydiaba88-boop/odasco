<?php
session_start();
require_once "config.php";
/*
|--------------------------------------------------------------------------
| GET ADMIN ID FROM URL
|--------------------------------------------------------------------------
*/
$admin_id = isset($_GET['admin_id'])
    ? (int) $_GET['admin_id']
    : 0;
if ($admin_id <= 0) {
    die("Invalid administrator ID.");
}
/*
|--------------------------------------------------------------------------
| GET ADMIN INFORMATION
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT id, username
    FROM admins
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$admin_id]);
$admin = $stmt->fetch();
if (!$admin) {
    die("Administrator not found.");
}
/*
|--------------------------------------------------------------------------
| CHECK EXISTING FACE ENROLLMENT
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT id, enrolled_at
    FROM admin_face_enrollment
    WHERE admin_id = ?
    LIMIT 1
");
$stmt->execute([$admin_id]);
$face_record = $stmt->fetch();
?>