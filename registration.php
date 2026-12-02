<?php
session_start();
require_once "config.php";

// Ensure the student is logged in
if (!isset($_SESSION['student_id'])) {
    http_response_code(403);
    echo "You must be logged in to vote.";
    exit;
}

// Validate POST request
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $student_name = $_POST['student_name'] ?? '';
    $student_form = $_POST['student_form'] ?? '';
    $position     = $_POST['position'] ?? '';
    $candidate_name = $_POST['candidate_name'] ?? '';

    if (!$student_name || !$student_form || !$position || !$candidate_name) {
        http_response_code(400);
        echo "Missing vote data.";
        exit;
    }

    $student_id = $_SESSION['student_id'];

    try {
        // Check if student has already voted
        $stmt = $pdo->prepare("SELECT has_voted FROM students WHERE student_id = ?");
        $stmt->execute([$student_id]);
        $student = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$student) {
            echo "Student not found.";
            exit;
        }

        if ($student['has_voted'] == 1) {
            echo "You have already voted.";
            exit;
        }

        // Validate that candidate exists
        $stmt = $pdo->prepare("SELECT id FROM candidates WHERE candidate_name = ? AND position = ?");
        $stmt->execute([$candidate_name, $position]);
        $candidate = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$candidate) {
            echo "Candidate not found.";
            exit;
        }

        $candidate_id = $candidate['id'];

        // Insert vote into votes table
        $stmt = $pdo->prepare("INSERT INTO votes (student_id, candidate_id, position) VALUES (?, ?, ?)");
        $stmt->execute([$student_id, $candidate_id, $position]);

        // Mark student as has_voted
        $stmt = $pdo->prepare("UPDATE students SET has_voted = 1 WHERE student_id = ?");
        $stmt->execute([$student_id]);

        echo "Vote recorded successfully!";
    } catch (PDOException $e) {
        http_response_code(500);
        echo "Database error: " . $e->getMessage();
    }
} else {
    http_response_code(405);
    echo "Invalid request method.";
}
