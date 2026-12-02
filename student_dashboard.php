<?php

session_start();
require_once "config.php";

/* LOGIN CHECK */
if (
    !isset($_SESSION['student_id']) ||
    !isset($_SESSION['fullname'])
) {
    header("Location: login.php");
    exit;
}

$student_id = $_SESSION['student_id'];
$fullname = htmlspecialchars(
    $_SESSION['fullname'],
    ENT_QUOTES,
    'UTF-8'
);

/* GET STUDENT INFORMATION */
$stmt = $pdo->prepare("
    SELECT
        form,
        has_voted
    FROM students
    WHERE student_id = ?
    LIMIT 1
");

$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
    session_destroy();
    header("Location: login.php");
    exit;
}

$form = htmlspecialchars(
    $student['form'],
    ENT_QUOTES,
    'UTF-8'
);

$has_voted = (int)$student['has_voted'];


/* CONFIRM VOTES */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json; charset=utf-8');

    /* Only accept the confirmation action. */
    $action = $_POST['action'] ?? '';

    if ($action !== 'confirm_votes') {
        echo json_encode([
            'success' => false,
            'message' => 'Invalid request.'
        ]);
        exit;
    }

    /* Make sure the student has not already voted. */
    if ($has_voted === 1) {
        echo json_encode([
            'success' => false,
            'already_voted' => true,
            'message' => 'You have already completed voting.'
        ]);
        exit;
    }

    /*
     * Get votes from JavaScript. Expected format:{
     *         "position": "Head Boy",
     *         "candidate_id": 4 },
     */
    $votesJson = $_POST['votes'] ?? '';
    if (empty($votesJson)) {

        echo json_encode([
            'success' => false,
            'message' => 'No votes were submitted.'
        ]);

        exit;
    }

    $votes = json_decode(
        $votesJson,
        true
    );

    if (
        !is_array($votes) ||
        empty($votes)
    ) {

        echo json_encode([
            'success' => false,
            'message' => 'Invalid vote data.'
        ]);
        exit;
    }

    /* Remove duplicate positions.A student must select only ONE candidate for each position. */
    $votesByPosition = [];

    foreach ($votes as $vote) {
        if (
            !isset($vote['position']) ||
            !isset($vote['candidate_id'])
        ) {
            continue;
        }

        $position = trim(
            (string)$vote['position']
        );

        $candidateId = filter_var(
            $vote['candidate_id'],
            FILTER_VALIDATE_INT
        );

        if (
            $position === '' ||
            $candidateId === false ||
            $candidateId <= 0
        ) {
            continue;
        }

        /* If the same position appears twice, reject the submission. */
        if (isset($votesByPosition[$position])) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'More than one candidate was submitted for ' .
                    $position . '.'
            ]);

            exit;
        }

        $votesByPosition[$position] = [
            'position' => $position,
            'candidate_id' => $candidateId
        ];
    }

    /* There must be at least one vote. */
    if (empty($votesByPosition)) {

        echo json_encode([
            'success' => false,
            'message' => 'Please select your candidates first.'
        ]);
        exit;
    }

    /* Verify that every candidate actually exists and belongs to the submitted position. This prevents somebody from changing the candidate ID using browser developer tools.*/
    $verifyCandidate = $pdo->prepare("
        SELECT
            id,
            position
        FROM candidates
        WHERE id = ?
        LIMIT 1
    ");

    foreach ($votesByPosition as $vote) {
        $verifyCandidate->execute([
            $vote['candidate_id']
        ]);

        $candidate = $verifyCandidate->fetch(
            PDO::FETCH_ASSOC
        );

        if (!$candidate) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'One of the selected candidates does not exist.'
            ]);

            exit;
        }

        if (
            trim((string)$candidate['position']) !==
            trim((string)$vote['position'])
        ) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'Invalid candidate selection for ' .
                    $vote['position'] . '.'
            ]);

            exit;
        }
    }

    /* Verify that the student selected a candidate for every available position. */
    $positionStmt = $pdo->query("
        SELECT DISTINCT position
        FROM candidates
        ORDER BY position ASC
    ");

    $availablePositions =
        $positionStmt->fetchAll(
            PDO::FETCH_COLUMN
        );

    foreach ($availablePositions as $availablePosition) {
        if (
            !isset(
                $votesByPosition[$availablePosition]
            )
        ) {

            echo json_encode([
                'success' => false,
                'message' =>
                    'Please select a candidate for ' .
                    $availablePosition . '.'
            ]);

            exit;
        }
    }

    /* DATABASE TRANSACTION(Everything succeeds together OR everything rolls back.)*/

    try {
        $pdo->beginTransaction();

        /* Check again inside the transaction. This helps prevent a second submission from being accepted if the page was opened twice.
         */
        $lockStudent = $pdo->prepare("
            SELECT has_voted
            FROM students
            WHERE student_id = ?
            FOR UPDATE
        ");

        $lockStudent->execute([
            $student_id
        ]);

        $lockedStudent =
            $lockStudent->fetch(PDO::FETCH_ASSOC);

        if (!$lockedStudent) {

            throw new Exception(
                'Student account could not be found.'
            );
        }

        if ((int)$lockedStudent['has_voted'] === 1) {
            $pdo->rollBack();

            echo json_encode([
                'success' => false,
                'already_voted' => true,
                'message' =>
                    'You have already completed voting.'
            ]);
            exit;
        }

        /* Insert all votes. If your table has an additional required field, add it to this INSERT.*/
        $insertVote = $pdo->prepare("
            INSERT INTO votes
            (
                student_id,
                candidate_id,
                position
            )
            VALUES
            (
                ?,
                ?,
                ?
            )
        ");

        foreach ($votesByPosition as $vote) {
            $insertVote->execute([
                $student_id,
                $vote['candidate_id'],
                $vote['position']
            ]);
        }

        /* Mark the student as having completed voting.*/
        $updateStudent = $pdo->prepare("
            UPDATE students
            SET has_voted = 1
            WHERE student_id = ?
        ");

        $updateStudent->execute([
            $student_id
        ]);

        /* Make sure the student record was actually updated. */
        if ($updateStudent->rowCount() < 1) {

            throw new Exception(
                'Unable to complete your voting record.'
            );
        }

        $pdo->commit();

        echo json_encode([
            'success' => true,
            'message' =>
                'Your votes have been confirmed successfully.'
        ]);
        exit;

    } catch (Throwable $e) {

        /* If anything failed, undo EVERYTHING.*/
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        /* Log the actual technical error. The student only sees a friendly message.*/
        error_log(
            "Voting transaction failed for student " .
            $student_id .
            ": " .
            $e->getMessage()
        );

        echo json_encode([
            'success' => false,
            'message' =>
                'Your votes could not be confirmed. ' .
                'Nothing has been recorded. Please try again.'
        ]);
        exit;
    }
}

/* PREVENT ALREADY COMPLETED VOTING (The student remains logged in but cannot vote again.) */
if ($has_voted === 1) {

    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>
        <meta charset="UTF-8">
        <meta
            name="viewport"
            content="width=device-width, initial-scale=1.0"
        >
        
        <title>ODASCO Voting System</title>

        <!-- FAVICON -->
<link rel="icon" href="pics/favicon.png">



        <style>
            * {
                box-sizing: border-box;
            }

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background:
                    linear-gradient(
                        135deg,
                        #f1f7f3,
                        #e8f3ec
                    );
                font-family:
                    Arial,
                    sans-serif;
                color: #27332e;
            }

            .completed-card {
                width: min(
                    520px,
                    92%
                );

                background: white;
                padding: 45px 35px;
                border-radius: 16px;
                text-align: center;
                box-shadow:  0 20px 50px rgba(0,0,0,.12);
                border-top: 6px solid #006b3f;
            }

            .success-icon {
                width: 78px;
                height: 78px;
                margin: 0 auto 20px;
                border-radius: 50%;
                background: #eaf6ef;
                border: 3px solid #82c49b;
                color: #006b3f;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 38px;
                font-weight: bold;
            }

            .completed-card h1 {
                color: #006b3f;
                margin: 0 0 12px;
                font-size: 26px;
            }

            .completed-card h2 {
                color: #333;
                margin: 0 0 15px;
                font-size: 18px;
            }

            .completed-card p {
                color: #68716d;
                line-height: 1.7;
                font-size: 14px;
                margin: 8px 0;
            }

            .logout-btn {
                display: inline-block;
                margin-top: 22px;
                background: #690c13;
                color: white;
                text-decoration: none;
                padding: 12px 24px;
                border-radius: 7px;
                font-weight: bold;
                font-size: 13px;
            }

            .logout-btn:hover {
                background: #50070c;
            }

        </style>

    </head>

    <body>

        <div class="completed-card">
            <div class="success-icon">
                ✓
            </div>
            <h1> Votes Confirmed ✓ </h1>
            <h2> Voting Completed </h2>

            <p> Your votes have been successfully recorded. </p>

            <p> Thank you,
                <strong>
                    <?= $fullname ?>
                </strong>,
                for participating in the election.
            </p>

            <p>
                Your voting account is now locked.
                You cannot vote again.
            </p>

            <a
                href="logout.php"
                class="logout-btn"
            >
                Logout
            </a>

        </div>

    </body>

    </html>

    <?php

    exit;
}

/* GET CANDIDATES */
$stmt = $pdo->query("
    SELECT
        id,
        candidate_name,
        position,
        image
    FROM candidates
    ORDER BY position ASC, candidate_name ASC
");

$candidates =
    $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ADD IMAGE PATH */
foreach ($candidates as &$candidate) {

    $image =
        trim((string)$candidate['image']);

    if ($image !== '') {

        $candidate['image'] =
            "uploads/" . $image;

    } else {
        $candidate['image'] =
            "pics/ec.png";
    }

}

unset($candidate);

/* GROUP CANDIDATES BY POSITION */
$groupedCandidates = [];

foreach ($candidates as $candidate) {

    $position =
        $candidate['position'];

    if (
        !isset(
            $groupedCandidates[$position]
        )
    ) {
        $groupedCandidates[$position] = [];
    }

    $groupedCandidates[$position][] =
        $candidate;
}

/* SAFE JSON */
$candidatesJson = json_encode(

    $groupedCandidates,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

?>
<!DOCTYPE html>

<html lang="en">

<head>

     <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>ODASCO Voting System</title>
    
    <link rel="icon" href="pics/favicon.png">

    <link
        rel="preconnect"
        href="https://fonts.googleapis.com"
    >

    <link
        rel="preconnect"
        href="https://fonts.gstatic.com"
        crossorigin
    >

    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
        rel="stylesheet"
    >

<style>

/* VARIABLES */
:root {
    --green-dark: #004d2a;
    --green: #006b3f;
    --green-light: #eaf6ef;
    --green-border: #b8d9c5;
    --gold: #f5cf27;
    --maroon: #690c13;
    --maroon-dark: #50070c;
    --text: #27332e;
    --muted: #737b78;
    --border: #e3e8e5;
    --bg: #f4f6f5;
    --white: #ffffff;
    --shadow:
        0 2px 8px
        rgba(0,0,0,.08);
}

/* RESET */
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

/* BACKGROUND FOR ENTIRE CARDS DASHBOARD */
body {
    font-family: "Inter", sans-serif;
    background: rgb(245, 245, 225);
    color: var(--text);
    min-height: 100vh;
}

button {
    font-family: inherit;
}

/* TOPBAR / HEADING */
.topbar {
    height: 90px;
    background: linear-gradient( 120deg, rgb(2, 50, 2) );
    color: white;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 22px;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    z-index: 20;
    box-shadow: 0 1px 4px rgba(0,0,0,.15);
    border-bottom: 4px solid gold;
}

.brand {
    display: flex;
    align-items: center;
    gap: 20px;
}

.logo img {
    width: 97%;
    height: 11vh;
    border-radius: 50%;
    border: 2px solid gold;
}

.brand-title {
    font-size: 1.5rem;
    font-weight: 800;
}

.brand-subtitle {
    margin-top: 5px;
    font-size: 12px;
    color: rgb(255,255,255);
}

.header-right {
    display: flex;
    align-items: center;
    gap: 22px;
}

.notification {
    position: relative;
    width: 32px;
    height: 32px;
    display: grid;
    place-items: center;
    font-size: 21px;
}

.notification-badge {
    position: absolute;
    top: -1px;
    right: -2px;
    background: #e53b3b;
    border: 2px solid gold;
    color: white;
    font-size: 8px;
    width: 15px;
    height: 15px;
    border-radius: 50%;
    display: grid;
    place-items: center;
}

.profile {
    min-width: 238px;
    height: 60px;
    background: rgba(0,0,0,.17);
    border-radius: 8px;
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 8px 14px;
}

.profile-icon {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background-image:  url("pics/OIP.webp");
    display: grid;
    place-items: center;
    font-size: 18px;
}

.profile-info {
    flex: 1;
}

.profile-name {
    font-size: 13px;
    font-weight: 700;
}

.profile-id {
    font-size: 10px;
    color: rgba(255,255,255,.75);
    margin-top: 3px;
}

/* SIDEBAR */
.sidebar {
    position: fixed;
    top: 90px;
    bottom: 0;
    left: 0;
    width: 182px;
    background: rgb(2, 50, 2);
    color: white;
    z-index: 10;
    padding: 25px 13px 18px;
    overflow-y: auto;
}

.nav {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.navi {
     font-family: Arial, sans-serif;
    font-size: 1rem;
    font-weight: bold;
}

.nav-item {
    height: 47px;
    display: flex;
    align-items: center;
    gap: 14px;
    color: rgba(255,255,255,.83);
    text-decoration: none;
    font-size: 0.9rem;
    font-weight: 500;
    padding: 0 12px;
    border-radius: 7px;
    transition: .2s ease;
}

.nav-item:hover {
    background: rgba(0,0,0);
    border-left: 3px solid gold;
    padding-left: 9px;
    color: white;
    font-weight: 900;
}

.nav-icon {
    width: 20px;
    text-align: center;
    font-size: 18px;
}

/* COUNTDOWN */
.countdown {
    margin-top: 20px;
    border: 1px solid rgba(255,255,255,.16);
    background: rgba(0,0,0,.12);
    border-radius: 9px;
    padding: 15px 10px;
    text-align: center;
}

.countdown-label {
    color: #f5d93a;
    font-size: 10px;
    font-weight: 600;
    margin-bottom: 8px;
}

.timer {
    color: white;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: 1px;
}

.timer-labels {
    display: flex;
    justify-content: center;
    gap: 19px;
    color: rgba(255,255,255,.6);
    font-size: 8px;
    margin-top: 3px;
}

/* QUOTE */
.quote {
    margin-top: 17px;
    border: 1px solid rgba(255,255,255,.12);
    border-radius: 8px;
    padding: 17px 14px;
    font-size: 13px;
    line-height: 1.5;
    font-style: italic;
    color: rgba(255,255,255,.9);
}

.quote-mark {
    font-size: 26px;
    line-height: 15px;
    margin-bottom: 8px;
}

.quote-author {
    font-size: 8px;
    margin-top: 12px;
    color: rgba(255,255,255,.55);
}

/* MAIN */
.main {
    margin-left: 182px;
    padding-top: 90px;
    min-height: 100vh;
}

.content {
    padding: 12px;
}

.voting-panel {
    background: white;
    border: 1px solid  #e2e5e3;
    border-radius: 7px;
    overflow: hidden;
    box-shadow: var(--shadow);
}

/* PANEL HEADER */
.panel-heading {
    min-height: 96px;
    background:
        linear-gradient( 120deg,
            #6d0c13,
            #5a080d
        );
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    border-bottom: 5px solid gold;
}

.panel-title {
    font-size: 1.3rem;
    font-weight: 800;
}

.panel-subtitle {
    font-size: 0.9rem;
    margin-top: 6px;
    color: rgba(255,255,255);
}

/* BOX CONTAINING POSITION ON CARDS */
.position {
    margin: 20px 18px 0;
    border: 1px solid black;
    border-radius: 8px;
    display: grid;
    border-left: 6px solid green;
    grid-template-columns: 130px 1fr;
    overflow: hidden;
}

.position:last-of-type {
    margin-bottom: 20px;
}

.position-info {
    background: rgb(255, 255, 255);
    border-right:  5px solid yellow;
    padding: 16px 10px;
    text-align: center;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}

.position-icon {
    font-size: 25px;
    margin-bottom: 7px;
    color: green;
}

.position-icon.blue {
    color: blue;
}

.position-title {
    font-size: 13px;
    line-height: 1.3;
    font-weight: 900;
    color: black;
}

.position-instruction {
    font-size: 9px;
    line-height: 1.5;
    color: red;
    margin-top: 13px;
}

/* CANDIDATES */
.candidates {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    padding:  20px 14px;
}

.candidate {
    position: relative;
    min-height: 125px;
    border:  1px solid #e5e8e7;
    border-radius: 9px;
    padding: 14px 14px 14px 68px;
    display: flex;
    align-items: center;
    cursor: pointer;
    transition: .2s ease;
    background: white;
}

.candidate:hover {
    border-color: #91bea3;
    box-shadow: 0 2px 9px rgba(0,80,40,.08);
}

.candidate.selected {
    border-color: #16834a;
    background:
        linear-gradient(
            90deg,
            #f0faf4,
            white
        );

    box-shadow:
        0 2px 9px
        rgba(0,85,42,.10);
}

.candidate-photo {
    position: absolute;
    left: 38px;
    top: 16px;
    width: 76px;
    height: 76px;
    border-radius: 50%;
    object-fit: cover;
    background: #ddd;
    border: 1px solid  #ddd;
    transform: translateX(-50%);
}

.candidate-info {
    margin-left: 50px;
    padding-right: 24px;
}

.candidate-name {
    font-size: 1rem;
    font-weight: 800;
    color: black;
    margin-bottom: 7px;
}

.candidate-tag {
    color: #ad8613;
    font-size: 9px;
    font-weight: 700;
    margin-bottom: 6px;
}

.candidate-description {
    color: #68716d;
    font-size: 9px;
    line-height: 1.45;
}

.radio {
    position: absolute;
    left: 12px;
    top: 19px;
    width: 18px;
    height: 18px;
    border:  1.5px solid #b9c0bd;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: white;
}

.selected .radio {
    border: 2px solid  #16834a;
}

.selected .radio::after {
    content: "";
    width: 8px;
    height: 8px;
    background:  #16834a;
    border-radius: 50%;
}

.selected-check {
    position: absolute;
    right: 12px;
    top: 50%;
    transform: translateY(-50%);
    width: 26px;
    height: 26px;
    border: 2px solid #b9d9c3;
    border-radius: 50%;
    color: #16834a;
    display: none;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}

.selected .selected-check {
    display: flex;
}

/* ACTIONS */
.actions {
    border-top: 1px solid  white;
    padding: 13px 18px 17px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.back-button {
    background: white;
    border: 1px solid #dfe4e1;
    color: black;
    padding: 9px 14px;
    border-radius: 7px;
    font-size: 0.7rem;
    font-weight: 600;
    cursor: pointer;
}

.review-wrapper {
    text-align: right;
}

.review-button {
    border: none;
    background: linear-gradient(  100deg,
            rgb(2, 50, 2),
            rgb(2, 50, 2)
        );
    color: white;
    padding: 10px 17px;
    border-radius: 7px;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
    min-width: 180px;
    transition: .2s ease;
}

.review-button:hover {
    background: #004d2a;
    transform: translateY(-1px);
}

.review-button:disabled {
    opacity: .55;
    cursor:  not-allowed;
    transform: none;
}

.review-button.confirmed {
    background: #16834a;
    cursor: default;
}

/* FOOTER */
.footer {
    min-height: 40px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 22px;
    color: black;
    font-size: 0.7rem;
}

.footer-right {
    display: flex;
    gap: 12px;
}

/* MODAL */
.modal-overlay {
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,.58);
    display: none;
    align-items: center;
    justify-content: center;
    z-index: 100;
    padding: 20px;
}

.modal-overlay.show {
    display: flex;
}

.modal {
    width: min(650px, 96%);
    background: white;
    border-radius: 13px;
    box-shadow: 0 20px 60px
        rgba(0,0,0,.30);

    overflow: hidden;
    max-height: 90vh;
    display: flex;
    flex-direction: column;
}

.modal-header {
    background:
        linear-gradient(
            120deg,
            #004d2a,
            #006b3f
        );

    color: white;
    padding: 20px 24px;
    border-bottom: 4px solid var(--gold);
}

.modal-header h2 {
    font-size: 1.2rem;
    margin-bottom: 5px;
}

.modal-header p {
    font-size: 0.9rem;
    color: rgba(255,255,255);
}

.modal-body {
    padding: 20px;
    overflow-y: auto;
}

.review-card {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 14px;
    border: 1px solid #e1e7e3;
    border-radius: 10px;
    margin-bottom: 12px;
    background: #fbfdfc;
}

.review-card-photo {
    width: 62px;
    height: 62px;
    border-radius: 50%;
    object-fit: cover;
    border: 2px solid  #d8e8dd;
    flex-shrink: 0;
}

.review-card-info {
    flex: 1;
}

.review-position {
    font-size: 0.9rem;
    font-weight: 700;
    color: black;
    text-transform: uppercase;
    letter-spacing:  .4px;
    margin-bottom: 5px;
}

.review-candidate-name {
    font-size: 14px;
    font-weight: 800;
    color: #006b3f;
}

.review-choice {
    margin-top: 4px;
    font-size: 9px;
    color: #737b78;
}

.modal-actions {
    padding: 15px 22px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
    border-top: 1px solid #eee;
    background: #fafbfa;
}

.cancel-btn,
.confirm-btn {
    padding: 11px 18px;
    border-radius: 7px;
    font-size: 11px;
    cursor: pointer;
}

.cancel-btn {
    background: white;
    border:  1px solid  #d5dcd8;
    color: #303a36;
}

.confirm-btn {
    background:  #006b3f;
    color:  white;
    border:  none;
    font-weight: 700;
}

.confirm-btn:hover {
    background: #004d2a;
}

.confirm-btn:disabled {
    opacity: .6;
    cursor: not-allowed;
}

/*  COMPLETION MESSAGE */
.complete-message {
    margin: 25px 18px;
    padding: 35px 25px;
    border-radius: 12px;
    background: #eaf6ef;
    border: 1px solid #b8d9c5;
    text-align: center;
}

.complete-icon {
    width: 65px;
    height: 65px;
    margin: 0 auto 15px;
    border-radius: 50%;
    background: white;
    border: 2px solid #7fbd94;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #006b3f;
    font-size: 30px;
    font-weight: 800;
}

.complete-message h2 {
    color: var(--green);
    margin-bottom: 10px;
}

.complete-message p {
    color: #5f6964;
    font-size: 13px;
    line-height: 1.6;
}

.logout-link {
    display: inline-block;
    margin-top: 18px;
    background: var(--maroon);
    color: white;
    text-decoration: none;
    padding: 10px 18px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
}

/* ERROR */
.save-error {
    position: fixed;
    right: 20px;
    bottom: 20px;
    max-width: 360px;
    background: #b42318;
    color: white;
    padding: 13px 18px;
    border-radius: 8px;
    font-size: 11px;
    z-index: 200;
    box-shadow: 0 5px 20px  rgba(0,0,0,.2);
}

.save-success {
    position: fixed;
    right: 20px;
    bottom: 20px;
    background: #16834a;
    color: white;
    padding: 13px 18px;
    border-radius: 8px;
    font-size: 11px;
    z-index: 200;
    box-shadow: 0 5px 20px rgba(0,0,0,.2);
}

/* RESPONSIVE */
@media (max-width: 900px) {

    .sidebar {
        width: 26%;
    }

     .navi {
        text-align: center;
        font-size: 0.8rem;
    }

    .main {
        margin-left: 5.7rem;
    }

    .brand-title {
         font-size: 1rem;
    }

    .logo img {
    width: 120%;
    height: 9vh;
}
    
 .brand-subtitle,
    .nav-item span:not(.nav-icon){
        text-align: center;
        font-size: 0.8rem;
        margin-left: -0.6rem;
    }

    .profile {

        align-items: left;
    }

    .profile-info {
        display: none;
    }

    .panel-heading {
        padding: 20px;
    }

    .vote-message {
        display: none;
    }

}

@media (max-width: 650px) {

    .topbar {
        height: 72px;
        padding: 0 12px;
    }

    .sidebar {
        top: 72px;
    }

    .main {
        padding-top: 72px;
    }

    .notification {
        display:  none;
    }

    .profile {
        height: 46px;
        min-width: 45px;
        padding: 5px;
    }

    .profile-info {
        display: none;
    }

    .profile-icon {
        width: 34px;
        height: 34px;
    }

    .content {
        padding: 7px;
    }

    .position {
        margin: 12px 8px 0;
        display: block;
    }

    .position-info {
        border-right: none;
        border-bottom: 1px solid var(--border);
        padding: 12px;
    }

    .position-instruction {
        margin-top: 6px;
    }

    .candidates {
        grid-template-columns: 1fr;
        gap: 10px;
        padding: 10px;
    }

    .candidate {
        min-height: 112px;
    }

    .actions {
        gap: 10px;
        flex-direction: column;
        align-items: stretch;
    }

    .review-wrapper {
        text-align: center;
    }

    .review-button {
        width: 100%;
    }

    .modal-actions {
        flex-direction: column-reverse;
    }

    .cancel-btn,
    .confirm-btn {
        width: 100%;
    }

    .footer-right {
        display: none;
    }

}

</style>

</head>


<body>

<!-- TOP BAR -->
<header class="topbar">
    <div class="brand">

        <div class="logo"> <img
                    src="pics/ec.png"
                    alt="ODASCO Logo"
                ></div>

        <div>
            <div class="brand-title"> ODASCO VOTING SYSTEM </div>
            <div class="brand-subtitle">
                Transparent &nbsp;•&nbsp;
                Credible &nbsp;•&nbsp;
                Your Vote, Your Voice
            </div>

        </div>

    </div>

    <div class="header-right">

        <div class="profile">
            <div class="profile-icon"> ♟ </div>
            <div class="profile-info">

                <div class="profile-name">
                    Welcome,
                    <?= $fullname ?>
                    (<?= $form ?>)
                </div>

                <div class="profile-id">
                    Student ID:
                    <?= htmlspecialchars(
                        $student_id,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>

                </div>

            </div>

        </div>

    </div>

</header>

<!-- SIDEBAR-->
<aside class="sidebar">
    <nav class="nav">

        <a
            class="navi"
        >
            <span class="nav-icon"> ⌂ </span>
            <span> DASHBOARD </span>
        </a>

        <a
            class="nav-item"
            href="displayCand_profile.php"
        >
            <span class="nav-icon"> ♧ </span>
            <span> Candidates </span>
        </a>

        <a
            class="nav-item"
            href="my_votes.php"
        >
            <span class="nav-icon"> ✓ </span>
            <span> My Votes </span>
        </a>

        <a
            class="nav-item"
            href="election_info.php"
        >
            <span class="nav-icon"> ⓘ </span>
            <span> Election Info </span>
        </a>

        <a
            class="nav-item"
            href="support.php"
        >
            <span class="nav-icon"> ? </span>
            <span> Support </span>
        </a>

        <a
            class="nav-item"
            href="logout.php"
        >
            <span class="nav-icon"> ⇥ </span>
            <span> Logout </span>
        </a>

    </nav>

    <div class="countdown">
        <div class="countdown-label">
            ◷ &nbsp; Election Ends In
        </div>

        <div class="timer" id="timer"
        >
            02 : 15 : 47
        </div>

        <div class="timer-labels">
            <span> HRS </span>
            <span> MINS </span>
            <span> SECS </span>
        </div>

    </div>

    <div class="quote">
        <div class="quote-mark">  “ </div>
        Your vote<br>
        today shapes<br>
        our tomorrow.
        <div class="quote-author"> — ODASCO Electoral Commission </div>
    </div>

</aside>

<!-- MAIN CARTS -->
<main class="main">

    <div class="content">
        <section class="voting-panel">

            <!--  PANEL HEADER-->
            <div class="panel-heading">

                <div>
                    <div class="panel-title"> Candidate List </div>
                    <div class="panel-subtitle"> Please select ONE (1)
candidate for each position.
                    </div>

                </div>

                    </div>

                </div>

            </div>

            <!--CANDIDATES -->
            <div id="candidateContainer"></div>

            <!-- ACTIONS-->
            <div class="actions">

                <button
                    type="button"
                    class="back-button"
                    onclick="
                        window.location.href='student_dashboard.php'
                    "
                >
                    ← &nbsp;
                    Back to Dashboard
                </button>

                <div class="review-wrapper">

                    <button
                        type="button"
                        class="review-button"
                        id="reviewBtn"
                        disabled
                    >
                        Review My Votes → 
                    </button>

                </div>

            </div>

        </section>

        <!-- FOOTER -->
        <footer class="footer">
            <div>
            Developed by DordiaTech &copy; 2025 eVote. All rights reserved. <br>
            Contact: 0557400199. <br>
            Email: dordiaTech613@gmail.com
            </div>

            <div class="footer-right">

                <span>♢ Secure </span>

                <span>• Transparent</span>

                <span>• Credible</span>

            </div>

        </footer>

    </div>

</main>


<!-- REVIEW MODAL -->
<div
    class="modal-overlay"
    id="modal"
>

    <div class="modal">

        <div class="modal-header">

            <h2>
                Review My Votes
            </h2>

            <p>
                Please carefully check your selections
                before confirming.
            </p>

        </div>


        <div
            class="modal-body"
            id="reviewContent"
        ></div>

        <div class="modal-actions">

            <button
                type="button"
                class="cancel-btn"
                id="cancelBtn"
            >
                ← Go Back
            </button>


            <button
                type="button"
                class="confirm-btn"
                id="confirmBtn"
            >
                Confirm Votes ✓
            </button>

        </div>

    </div>

</div>

<script>

/* PHP DATA */
const positions =
    <?= $candidatesJson ?: '{}' ?>;


const studentId =
    <?= json_encode($student_id) ?>;

/* =========================================================
   TEMPORARY VOTING STATE
   ---------------------------------------------------------
   IMPORTANT:
   Nothing is saved to the database here.
========================================================= */
const selectedVotes = {};

/*
 * Example:
 *
 * selectedVotes = {
 *
 *     "Head Boy": {
 *         candidateId: 5,
 *         candidateName: "John Doe",
 *         image: "uploads/john.jpg"
 *     },
 *
 *     "Secretary": {
 *         candidateId: 8,
 *         candidateName: "Mary Smith",
 *         image: "uploads/mary.jpg"
 *     }
 *
 * };
 */


/*  DOM */
const candidateContainer =
    document.getElementById(
        "candidateContainer"
    );

const reviewBtn =
    document.getElementById(
        "reviewBtn"
    );

const modal =
    document.getElementById(
        "modal"
    );

const reviewContent =
    document.getElementById(
        "reviewContent"
    );


const cancelBtn =
    document.getElementById(
        "cancelBtn"
    );


const confirmBtn =
    document.getElementById(
        "confirmBtn"
    );


/* HELPER */
function escapeHTML(value) {
    const div =
        document.createElement("div");

    div.textContent =
        value ?? "";

    return div.innerHTML;
}

/* POSITION ICON */
function getPositionIcon(
    position,
    index
) {

    const name =
        position.toLowerCase();

    if (
        name.includes("head") ||
        name.includes("president") ||
        name.includes("captain")
    ) {
        return "♛";
    }

    if (
        name.includes("secretary")
    ) {
        return "✎";
    }


    if (
        name.includes("treasurer") ||
        name.includes("finance")
    ) {
        return "◆";
    }


    if (
        name.includes("entertainment")
    ) {
        return "♫";
    }


    if (
        name.includes("utility") ||
        name.includes("environment")
    ) {
        return "★";
    }

    return index % 2 === 0
        ? "♛"
        : "★";

}

/* SELECT CANDIDATE (This ONLY changes JavaScript state. It does NOT contact PHP.) */
function selectCandidate(
    position,
    candidate
) {


    selectedVotes[position] = {

        candidateId:
            Number(candidate.id),

        candidateName:
            candidate.candidate_name,

        image:
            candidate.image,

        position:
            position

    };


    /* Remove selected class from candidates belonging to this position.*/
    const positionSection =
        document.querySelector(
            `.position[data-position="${CSS.escape(position)}"]`
        );


    if (positionSection) {

        positionSection
            .querySelectorAll(".candidate")
            .forEach(card => {

                card.classList.remove(
                    "selected"
                );

            });

    }


    /* Select the clicked card. */
    const selectedCard =
        document.querySelector(
            `.candidate[data-id="${candidate.id}"][data-position="${CSS.escape(position)}"]`
        );

    if (selectedCard) {

        selectedCard.classList.add(
            "selected"
        );

    }

    updateReviewButton();

}

/* UPDATE REVIEW BUTTON */
function updateReviewButton() {

    const selectedCount =
        Object.keys(
            selectedVotes
        ).length;


    const totalPositions =
        Object.keys(
            positions
        ).length;


    /* No selections. */
    if (selectedCount === 0) {

        reviewBtn.disabled = true;

        reviewBtn.textContent =
            "Review My Votes →";

        return;
    }


    /* All positions selected. */
    if (
        selectedCount ===
        totalPositions
    ) {

        reviewBtn.disabled = false;

        reviewBtn.textContent =
            "Review My Votes →";

        return;
    }

    /* Some positions selected.*/
    reviewBtn.disabled = false;

    reviewBtn.textContent =
        `Review My Votes (${selectedCount}/${totalPositions}) →`;

}

/* RENDER POSITIONS */
function renderPositions() {

    candidateContainer.innerHTML = "";


    const entries =
        Object.entries(
            positions
        );


    if (entries.length === 0) {

        candidateContainer.innerHTML = `

            <div class="complete-message">

                <h2>
                    No Candidates Available
                </h2>

                <p>
                    There are currently no candidates
                    available for voting.
                </p>

            </div>

        `;

        return;
    }


    entries.forEach(
        ([position, candidates], positionIndex) => {

            const positionDiv =
                document.createElement(
                    "section"
                );


            positionDiv.className =
                "position";


            positionDiv.dataset.position =
                position;


            /*
             * Position information
             */
            const positionInfo =
                document.createElement(
                    "div"
                );


            positionInfo.className =
                "position-info";


            const icon =
                document.createElement(
                    "div"
                );


            icon.className =
                "position-icon";


            if (
                positionIndex % 2 === 1
            ) {

                icon.classList.add(
                    "blue"
                );

            }


            icon.textContent =
                getPositionIcon(
                    position,
                    positionIndex
                );


            const title =
                document.createElement(
                    "div"
                );


            title.className =
                "position-title";


            title.textContent =
                position;


            const instruction =
                document.createElement(
                    "div"
                );


            instruction.className =
                "position-instruction";

            instruction.innerHTML =
                "Select only<br>ONE candidate";


            positionInfo.appendChild(
                icon
            );

            positionInfo.appendChild(
                title
            );

            positionInfo.appendChild(
                instruction
            );

            /* Candidate area */
            const candidatesDiv =
                document.createElement(
                    "div"
                );


            candidatesDiv.className =
                "candidates";


            candidates.forEach(
                candidate => {

                    const candidateDiv =
                        document.createElement(
                            "div"
                        );

                    candidateDiv.className =
                        "candidate";

                    candidateDiv.dataset.position =
                        position;

                    candidateDiv.dataset.id =
                        candidate.id;

                    const image =
                        candidate.image ||
                        "pics/ec.png";


                    candidateDiv.innerHTML = `

                        <div class="radio"></div>

                        <img
                            class="candidate-photo"
                            src="${escapeHTML(image)}"
                            alt="${escapeHTML(candidate.candidate_name)}"
                            onerror="this.src='pics/ec.png'"
                        >

                        <div class="candidate-info">

                            <div class="candidate-name">
                                ${escapeHTML(candidate.candidate_name)}
                            </div>

                            <div class="candidate-tag">
                                ★ Candidate
                            </div>

                            <div class="candidate-description">
                                Candidate for
                                ${escapeHTML(position)}.
                            </div>

                        </div>

                        <div class="selected-check">
                            ✓
                        </div>

                    `;

                    /* Candidate click, NO fetch(), NO database call.*/
                    candidateDiv.addEventListener(
                        "click",
                        function() {

                            selectCandidate(
                                position,
                                candidate
                            );

                        }
                    );

                    candidatesDiv.appendChild(
                        candidateDiv
                    );


                }
            );

            positionDiv.appendChild(
                positionInfo
            );

            positionDiv.appendChild(
                candidatesDiv
            );

            candidateContainer.appendChild(
                positionDiv
            );

        }
    );

}


/* BUILD REVIEW */
function buildReview() {

    reviewContent.innerHTML = "";

    const totalPositions =
        Object.keys(
            positions
        ).length;


    const selectedCount =
        Object.keys(
            selectedVotes
        ).length;


    /* Do not allow confirmation until every position has a selection. */
    if (
        selectedCount !==
        totalPositions
    ) {

        reviewContent.innerHTML = `

            <div style="
                text-align:center;
                padding:25px;
                color:#777;
            ">

                <div style="
                    font-size:36px;
                    margin-bottom:12px;
                ">
                    ⚠
                </div>

                <strong style="
                    color:#690c13;
                    display:block;
                    margin-bottom:8px;
                ">
                    Complete Your Selections
                </strong>

                <p style="
                    font-size:11px;
                    line-height:1.6;
                ">
                    Please select one candidate for
                    every position before confirming
                    your votes.
                </p>

            </div>

        `;

        confirmBtn.disabled = true;
        return;
    }

    /* All positions selected. */
    confirmBtn.disabled = false;

    const entries =
        Object.entries(
            selectedVotes
        );

    entries.forEach(
        ([position, vote]) => {

            const reviewCard =
                document.createElement(
                    "div"
                );


            reviewCard.className =
                "review-card";

            const image =
                vote.image ||
                "pics/ec.png";

            reviewCard.innerHTML = `
                <img
                    class="review-card-photo"
                    src="${escapeHTML(image)}"
                    alt="${escapeHTML(vote.candidateName)}"
                    onerror="this.src='pics/ec.png'"
                >

                <div class="review-card-info">

                    <div class="review-position">
                        ${escapeHTML(position)}
                    </div>

                    <div class="review-candidate-name">
                        ${escapeHTML(vote.candidateName)}
                    </div>

                    <div class="review-choice">
                        Your selected candidate
                    </div>

                </div>

                <div style="
                    color:#16834a;
                    font-size:20px;
                    font-weight:bold;
                ">
                    ✓
                </div>

            `;

            reviewContent.appendChild(
                reviewCard
            );

        }
    );


    /* Add confirmation warning.*/
    const warning =
        document.createElement(
            "div"
        );

    warning.style.cssText = `
        margin-top:15px;
        padding:13px;
        background: rgb(134, 9, 9);
        border:1px solid black;
        border-radius:8px;
        color: white;
        font-size:0.8rem;
        line-height:1.6;
        text-align:center;
    `;

    warning.innerHTML = `

        <strong>
            Important:
        </strong>

        Once you click
        <strong>Confirm Votes</strong>,
        your votes will be permanently recorded
        and you will not be able to vote again.
    `;

    reviewContent.appendChild(
        warning
    );

}

/* OPEN REVIEW */
reviewBtn.addEventListener(
    "click",
    function() {
        buildReview();
        modal.classList.add(
            "show"
        );

    }
);


/* GO BACK (Does NOT erase selections.)*/
cancelBtn.addEventListener(
    "click",
    function() {
        modal.classList.remove(
            "show"
        );

    }
);


/* CONFIRM VOTES( PHP receives the votes) */
confirmBtn.addEventListener(
    "click",
    async function() {

        const totalPositions =
            Object.keys(
                positions
            ).length;

        const selectedCount =
            Object.keys(
                selectedVotes
            ).length;


        /* Require every position. */
        if (
            selectedCount !==
            totalPositions
        ) {

            showError(
                "Please select a candidate for every position."
            );
            return;
        }

        /* Ask for final confirmation. */
        const finalConfirmation =
            window.confirm(
                "After confirmation, you will not be able to change or vote again."
            );

        if (!finalConfirmation) {
            return;
        }


        /* Disable button while request is running. */
        confirmBtn.disabled = true;

        confirmBtn.textContent =
            "Recording Votes...";

        /* Build clean vote array.*/
        const votes =
            Object.values(
                selectedVotes
            ).map(
                vote => ({

                    position:
                        vote.position,

                    candidate_id:
                        Number(
                            vote.candidateId
                        )

                })
            );


        /* Send to this same PHP page. */
        const formData =
            new FormData();

        formData.append(
            "action",
            "confirm_votes"
        );

        formData.append(
            "votes",
            JSON.stringify(votes)
        );

        try {

            const response =
                await fetch(
                    window.location.href,
                    {
                        method: "POST",
                        body:
                            formData

                    }
                );


            /*  Make sure the response is valid JSON. */
            const result =
                await response.json();

            console.log(
                "Voting response:",
                result
            );

            /* Already voted. */
            if (
                result.already_voted
            ) {

                showError(
                    "Your voting has already been completed."
                );

                setTimeout(
                    () => {
                        window.location.reload();
                    },
                    1200
                );

                return;

            }

            /*Database transaction failed.*/
            if (
                !result.success
            ) {

                throw new Error(
                    result.message ||
                    "Unable to confirm votes."
                );

            }

            modal.classList.remove(
                "show"
            );

            showSuccess(
                "Votes Confirmed ✓"
            );

            /* Lock the voting interface. */
            lockVotingInterface();

            /* Show completion message. */
            showVotingCompleted();


        } catch (error) {

            console.error(
                "Confirmation error:",
                error
            );

            /* Re-enable button. */
            confirmBtn.disabled =
                false;

            confirmBtn.textContent =
                "Confirm Votes ✓";

            /*
             * IMPORTANT:
             * Because PHP uses a transaction,
             * if the database failed, none of
             * the votes were recorded.
             */
            showError(
                error.message ||
                "Your votes could not be confirmed. Nothing has been recorded."
            );

        }

    }
);


/* LOCK VOTING INTERFACE */
function lockVotingInterface() {

    /* Prevent selecting anything. */
    document
        .querySelectorAll(".candidate")
        .forEach(
            card => {

                card.style.cursor =
                    "not-allowed";

                card.style.pointerEvents =
                    "none";

                card.style.opacity =
                    ".65";

            }
        );


    /* Disable review button. */
    reviewBtn.disabled =
        true;

    reviewBtn.classList.add(
        "confirmed"
    );

    reviewBtn.textContent =
        "Votes Confirmed ✓";

    /* Change notice. */
    const noticeTitle =
        document.querySelector(
            ".notice-title"
        );

    const noticeText =
        document.querySelector(
            ".notice-text"
        );

    if (noticeTitle) {
        noticeTitle.textContent =
            "Votes Confirmed ✓";
    }

    if (noticeText) {

        noticeText.textContent =
            "Your votes have been successfully recorded. Voting is now locked.";
    }

}


/* SHOW VOTING COMPLETED */
function showVotingCompleted() {

    /* Prevent duplicate message. */
    if (
        document.getElementById(
            "completionMessage"
        )
    ) {
        return;
    }

    const message =
        document.createElement(
            "div"
        );

    message.id =
        "completionMessage";

    message.className =
        "complete-message";

    message.innerHTML = `

        <div class="complete-icon">
            ✓
        </div>

        <h2>
            Voting Completed
        </h2>

        <p>
            Your votes have been successfully
            recorded.
        </p>

        <p>
            Thank you for participating in the
            ODASCO election.
        </p>

        <p>
            <strong>
                Your voting account is now locked.
            </strong>
            You cannot vote again.
        </p>

        <a
            href="logout.php"
            class="logout-link"
        >
            Logout
        </a>

    `;

    candidateContainer.appendChild(
        message
    );

    /* Scroll to completion message.*/
    message.scrollIntoView({
        behavior: "smooth",
        block: "center"
    });

}

/* ERROR MESSAGE */
function showError(message) {

    const old =
        document.querySelector(
            ".save-error"
        );

    if (old) {
        old.remove();
    }

    const error =
        document.createElement(
            "div"
        );

    error.className =
        "save-error";

    error.textContent =
        message;

    document.body.appendChild(
        error
    );

    setTimeout(
        () => {

            if (error.parentNode) {
                error.remove();
            }

        },
        5000
    );

}

/* SUCCESS MESSAGE */
function showSuccess(message) {

    const old =
        document.querySelector(
            ".save-success"
        );

    if (old) {
        old.remove();
    }

    const success =
        document.createElement(
            "div"
        );

    success.className =
        "save-success";

    success.textContent =
        message;

    document.body.appendChild(
        success
    );

    setTimeout(
        () => {
            if (success.parentNode) {
                success.remove();
            }

        },
        3500
    );

}

/* CLOSE MODAL WHEN CLICKING OUTSIDE */
modal.addEventListener(
    "click",
    function(event) {

        if (
            event.target === modal
        ) {
            modal.classList.remove(
                "show"
            );

        }

    }
);

/* ESC KEY CLOSES REVIEW */
document.addEventListener(
    "keydown",
    function(event) {

        if (
            event.key === "Escape" &&
            modal.classList.contains("show")
        ) {
            modal.classList.remove(
                "show"
            );

        }

    }
);


/* COUNTDOWN */
let remainingSeconds =
    (2 * 60 * 60) +
    (15 * 60) +
    47;

function updateTimer() {

    const hours =
        Math.floor(
            remainingSeconds / 3600
        );

    const minutes =
        Math.floor(
            (remainingSeconds % 3600) / 60
        );

    const seconds =
        remainingSeconds % 60;

    const timer =
        document.getElementById(
            "timer"
        );

    if (timer) {

        timer.textContent =
            `${String(hours).padStart(2, "0")} : ` +
            `${String(minutes).padStart(2, "0")} : ` +
            `${String(seconds).padStart(2, "0")}`;
    }

    if (
        remainingSeconds > 0
    ) {
        remainingSeconds--;
    }

}

/* INITIALIZE */
renderPositions();
updateReviewButton();
updateTimer();

setInterval(
    updateTimer,
    1000
);

</script>

</body>

</html>
