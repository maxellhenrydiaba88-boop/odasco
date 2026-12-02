<?php
require_once "config.php";

// Count students who have completed voting
$stmt = $pdo->query("SELECT COUNT(*) FROM students WHERE has_voted = 1");
$totalVoted = $stmt->fetchColumn();

// Return JSON
echo json_encode(["totalVoted" => $totalVoted]);