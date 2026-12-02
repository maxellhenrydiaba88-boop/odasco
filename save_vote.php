<?php
session_start();
require_once "config.php";

if (!isset($_SESSION['student_id'])) {
    die("ERROR: Not logged in");
}

if (!isset($_POST['candidate_id'], $_POST['position'])) {
    die("ERROR: Invalid data");
}

$student_id = $_SESSION['student_id'];
$candidate_id = $_POST['candidate_id'];
$position = $_POST['position'];

// Prevent double vote per position
$stmt = $pdo->prepare("SELECT id FROM votes WHERE student_id=? AND position=?");
$stmt->execute([$student_id, $position]);
if ($stmt->rowCount() > 0) {
    die("ERROR: Already voted for $position");
}

// Save vote
$stmt = $pdo->prepare("INSERT INTO votes (student_id, candidate_id, position, time_cast) VALUES (?, ?, ?, NOW())");
$stmt->execute([$student_id, $candidate_id, $position]);

// Update candidate vote counter (optional but useful)
$pdo->prepare("UPDATE candidates SET votes = votes + 1 WHERE id=?")
    ->execute([$candidate_id]);

// Count total positions
$totalPos = $pdo->query("SELECT COUNT(DISTINCT position) FROM candidates")->fetchColumn();

// Count student voted positions
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT position) FROM votes WHERE student_id=?");
$stmt->execute([$student_id]);
$votedPos = $stmt->fetchColumn();

// Mark student as completed
if ($votedPos >= $totalPos) {
    $pdo->prepare("UPDATE students SET has_voted=1, voted_at=NOW() WHERE student_id=?")
        ->execute([$student_id]);
}

echo "OK";