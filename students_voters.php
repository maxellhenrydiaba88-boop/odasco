
<?php
session_start();
require_once "config.php";

/* ---------------- AJAX RESPONSE FUNCTION ---------------- */
function finishPostRequest()
{
    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    }

    header("Location: students_voters.php", true, 303);
    exit;
}

/* ---------------- ADD SINGLE STUDENT (MANUAL) ---------------- */
if (isset($_POST['add_student'])) {

    $student_id = trim($_POST['student_id']);
    $fullname   = trim($_POST['fullname']);
    $form       = trim($_POST['form']);

    $stmt = $pdo->prepare("
        INSERT IGNORE INTO students
        (student_id, fullname, form)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([$student_id, $fullname, $form]);

    if ($stmt->rowCount() > 0) {
        $_SESSION['notification'] = "Student added successfully!";
        $_SESSION['notification_type'] = "success";
    } else {
        $_SESSION['notification'] = "Student ID already exists!";
        $_SESSION['notification_type'] = "warning";
    }

    finishPostRequest();
}


/* ---------------- BULK UPLOAD FROM EXCEL (CSV) ---------------- */
if (isset($_POST['upload_csv'])) {

    if (
        isset($_FILES['csv_file']) &&
        $_FILES['csv_file']['error'] === UPLOAD_ERR_OK &&
        $_FILES['csv_file']['size'] > 0
    ) {

        $file = fopen($_FILES['csv_file']['tmp_name'], "r");

        if ($file !== false) {

            // Skip CSV heading
            fgetcsv($file);

            $stmt = $pdo->prepare("
                INSERT IGNORE INTO students
                (student_id, fullname, form)
                VALUES (?, ?, ?)
            ");

            while (($data = fgetcsv($file, 1000, ",")) !== false) {

                $student_id = trim($data[0] ?? '');
                $fullname   = trim($data[1] ?? '');
                $form       = trim($data[2] ?? '');

                if ($student_id === "" || $fullname === "" || $form === "") {
                    continue;
                }

                $stmt->execute([$student_id, $fullname, $form]);
            }

            fclose($file);
        }
    }

    finishPostRequest();
}


/* ---------------- MARK AS VOTED ---------------- */
if (isset($_POST['mark_voted'])) {

    $student_id = trim($_POST['student_id']);

    try {

        // Only update voting status.
        // Actual voting date and time come from votes.time_cast.
        $stmt = $pdo->prepare("
            UPDATE students
            SET has_voted = 1
            WHERE student_id = ?
        ");

        $stmt->execute([$student_id]);

        finishPostRequest();

    } catch (PDOException $e) {

        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
                  strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($isAjax) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => false,
                'message' => 'Error marking student as voted.'
            ]);
            exit;
        }

        die("Error marking student as voted: " . $e->getMessage());
    }
}


/* ---------------- DELETE STUDENT ---------------- */
if (isset($_POST['delete_student'])) {

    $student_id = trim($_POST['student_id']);

    $stmt = $pdo->prepare("
        DELETE FROM students
        WHERE student_id = ?
    ");

    $stmt->execute([$student_id]);

    if ($stmt->rowCount() > 0) {
        $_SESSION['notification'] = "Student removed successfully!";
        $_SESSION['notification_type'] = "success";
    } else {
        $_SESSION['notification'] = "Student could not be found!";
        $_SESSION['notification_type'] = "warning";
    }

    finishPostRequest();
}


/* ---------------- FETCH STUDENTS AND ACTUAL VOTING TIME ---------------- */

$search = $_GET['search'] ?? '';

$stmt = $pdo->prepare("
    SELECT
        s.student_id,
        s.fullname,
        s.form,
        s.has_voted,

        (
            SELECT MAX(v.time_cast)
            FROM votes v
            WHERE v.student_id = s.student_id
        ) AS time_cast

    FROM students s

    WHERE s.student_id LIKE :search1
       OR s.fullname LIKE :search2

    ORDER BY s.fullname ASC
");

$stmt->execute([
    ':search1' => "%$search%",
    ':search2' => "%$search%"
]);

$students = $stmt->fetchAll(PDO::FETCH_ASSOC);


// Retrieve notification message
$notification = $_SESSION['notification'] ?? '';
$notificationType = $_SESSION['notification_type'] ?? 'success';

// Clear notification after retrieving it
unset($_SESSION['notification']);
unset($_SESSION['notification_type']);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Student Enrollment Dashboard</title>

    <link rel="icon" type="image/png" href="pics/favicon.png">

    <style>

        /* ===== GOVERNMENT THEME COLORS ===== */
        :root {
            --gov-green: rgb(2, 50, 2);
            --gov-gold: rgb(255, 255, 0);
            --gov-white: #ffffff;
            --gov-gray: #f4f6f9;
            --gov-border: #d1d5db;
        }

        /* ===== BODY ===== */
        body {
            font-family: Arial, "Segoe UI", sans-serif;
            background: rgb(100, 100, 100);
            margin: 0;
        }

        /* ===== NOTIFICATION POP-UP ===== */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            min-width: 280px;
            max-width: 90%;
            padding: 16px 22px;
            border-radius: 6px;
            color: white;
            font-size: 14px;
            font-weight: bold;
            z-index: 9999;
            box-shadow: 0 4px 12px rgba(0,0,0,0.25);

            opacity: 0;
            transform: translateX(120%);
            transition: all 0.4s ease;
        }

        .notification.show {
            opacity: 1;
            transform: translateX(0);
        }

        .notification.success {
            background: #087a36;
            border-left: 5px solid #fcd116;
        }

        .notification.warning {
            background: #d18b00;
            border-left: 5px solid #fff;
        }

        /* ===== HEADER ===== */
        header {
            display: grid;
            height: 13vh;
            grid-template-columns: 1fr auto 1fr;
            align-items: center;
            background: rgb(2, 50, 2);
            padding: 12px 20px;
            color: white;
            border-bottom: 5px solid gold;
        }

        header img {
            width: 70px;
            height: 70px;
            object-fit: contain;
            border-radius: 50%;
            border: 3px solid gold;
            transform: translateY(-8px);
        }

        header h2 {
            justify-self: center;
            text-align: center;
            font-size: 2.2rem;
            font-weight: bold;
        }

        /* ===== MAIN CONTAINER ===== */
        .container {
            max-width: 90%;
            margin: auto;
            padding: 1.5rem;
        }

        /* ===== CARD LAYOUT ===== */
        .card-row {
            display: flex;
            gap: 1.5rem;
        }

        /* ===== GOVERNMENT CARD STYLE ===== */
        .card, .card_CSV, .card1 {
            background: white;
            border-radius: 8px;
            border: 1px solid var(--gov-border);
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        .card_CSV {
            padding: 20px;
            width: 30%;
        }

        .card {
            padding: 20px;
            width: 65%;
        }

        .card1 {
            padding: 20px;
            width: 90%;
            margin: 20px auto;
        }

        /* ===== HEADINGS ===== */
        h3 {
            color: black;
            border-left: 5px solid var(--gov-gold);
            padding-left: 10px;
        }

        /* ===== INPUTS ===== */
        input {
            padding: 10px;
            margin: 6px 0;
            border-radius: 4px;
            border: 1px solid var(--gov-border);
            font-size: 0.95rem;
        }

        /* ===== GENERAL BUTTONS ===== */
        button {
            background: var(--gov-green);
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 4px;
            font-weight: bold;
            cursor: pointer;
        }

        button:hover {
            background: #004d00;
        }

        /* ===== ACTION BUTTONS ===== */

        /* MARK VOTED - BLUE */
        .mark-btn {
            background: blue;
            color: white;
            border: none;
            padding: 9px 14px;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
        }

        .mark-btn:hover {
            background: darkblue;
        }

        /* REMOVE - RED */
        .remove-btn {
            background: red;
            color: white;
            border: none;
            padding: 9px 14px;
            border-radius: 5px;
            font-weight: bold;
            cursor: pointer;
        }

        .remove-btn:hover {
            background: darkred;
        }

        /* ACTION BUTTON FORMS */
        .action-form {
            display: inline-block;
            margin: 3px;
        }

        /* ===== TABLE ===== */
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }

        th {
            background: var(--gov-green);
            color: white;
            padding: 10px;
        }

        td {
            padding: 8px;
            border-bottom: 1px solid var(--gov-border);
            text-align: center;
        }

        tr:nth-child(even) {
            background: #f8f8f8;
        }

        /* ===== STATUS COLORS ===== */
        .yes {
            color: green;
            font-weight: bold;
        }

        .no {
            color: red;
            font-weight: bold;
        }

        /* ===== LINKS ===== */
        a {
            color: var(--gov-green);
            font-weight: bold;
            text-decoration: none;
        }

        a:hover {
            text-decoration: underline;
        }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 900px) {

            .card-row {
                flex-direction: column;
            }

            header img {
                width: 50px;
                height: 50px;
            }

            .card_CSV, .card {
                width: 100%;
                box-sizing: border-box;
            }

            .card1 {
                width: 95%;
                overflow-x: auto;
                box-sizing: border-box;
            }

            table {
                min-width: 650px;
            }

            header h2 {
                font-size: 1.3rem;
            }
        }

    </style>

</head>

<body>

<!-- NOTIFICATION MESSAGE -->

<?php if ($notification !== ''): ?>

    <div
        id="notification"
        class="notification <?= htmlspecialchars($notificationType, ENT_QUOTES, 'UTF-8') ?>"
    >
        <?= htmlspecialchars($notification, ENT_QUOTES, 'UTF-8') ?>
    </div>

<?php endif; ?>


<header>

    <img src="pics/ec.png" alt="Electoral Commission Logo">

    <h2>🗳 Student Enrollment Dashboard</h2>

</header>


<div class="container">

    <div class="card-row">

        <!-- BULK UPLOAD -->
        <div class="card_CSV">

            <h3>Upload Excel (CSV) Student List</h3>

            <p>Format: student_id, fullname, form</p>

            <form method="POST" enctype="multipart/form-data" data-ajax="true">

                <input
                    type="file"
                    name="csv_file"
                    accept=".csv"
                    required
                >

                <button type="submit" name="upload_csv">
                    Upload CSV
                </button>

            </form>

        </div>


        <!-- ADD & SEARCH -->
        <div class="card">

            <h3>Add Student / Voter</h3>

            <form method="POST" data-ajax="true">

                <input
                    type="text"
                    name="student_id"
                    placeholder="Student ID"
                    required
                >

                <input
                    type="text"
                    name="fullname"
                    placeholder="Full Name"
                    required
                >

                <input
                    type="text"
                    name="form"
                    placeholder="Form"
                    required
                >

                <button type="submit" name="add_student">
                    Add Student
                </button>

            </form>


            <h3>Search Student</h3>

            <form method="GET">

                <input
                    type="text"
                    name="search"
                    placeholder="Search student"
                    value="<?= htmlspecialchars($search, ENT_QUOTES, 'UTF-8') ?>"
                >

                <button type="submit">
                    Search
                </button>

            </form>

        </div>

    </div>

</div>


<!-- STUDENT TABLE -->
<div class="card1">

    <table>

        <thead>

            <tr>
                <th>Student ID</th>
                <th>Name</th>
                <th>Form</th>
                <th>Status</th>
                <th>Time Voted</th>
                <th>Action</th>
            </tr>

        </thead>


        <tbody>

            <?php if (!$students): ?>

                <tr>
                    <td colspan="6">No students found</td>
                </tr>

            <?php endif; ?>


            <?php foreach ($students as $s): ?>

                <tr>

                    <td>
                        <?= htmlspecialchars($s['student_id'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($s['fullname'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($s['form'], ENT_QUOTES, 'UTF-8') ?>
                    </td>

                    <td class="<?= $s['has_voted'] ? 'yes' : 'no' ?>">

                        <?= $s['has_voted'] ? 'Voted' : 'Not Voted' ?>

                    </td>

                    <td>

                        <?php if (!empty($s['time_cast'])): ?>

                            <?= htmlspecialchars($s['time_cast'], ENT_QUOTES, 'UTF-8') ?>

                        <?php else: ?>

                            -

                        <?php endif; ?>

                    </td>

                    <td>

                        <!-- MARK VOTED BUTTON -->
                        <?php if (!$s['has_voted']): ?>

                            <form method="POST" class="action-form" data-ajax="true">

                                <input
                                    type="hidden"
                                    name="student_id"
                                    value="<?= htmlspecialchars($s['student_id'], ENT_QUOTES, 'UTF-8') ?>"
                                >

                                <button
                                    type="submit"
                                    name="mark_voted"
                                    class="mark-btn"
                                    onclick="return confirm('Are you sure you want to mark this student as voted?')"
                                >
                                    Mark Voted
                                </button>

                            </form>

                        <?php endif; ?>


                        <!-- REMOVE BUTTON -->
                        <form method="POST" class="action-form" data-ajax="true">

                            <input
                                type="hidden"
                                name="student_id"
                                value="<?= htmlspecialchars($s['student_id'], ENT_QUOTES, 'UTF-8') ?>"
                            >

                            <button
                                type="submit"
                                name="delete_student"
                                class="remove-btn"
                                onclick="return confirm('Remove this student?')"
                            >
                                Remove
                            </button>

                        </form>

                    </td>

                </tr>

            <?php endforeach; ?>

        </tbody>

    </table>

</div>


<!-- NOTIFICATION AUTO-DISMISS -->

<script>

    const notification = document.getElementById('notification');

    if (notification) {

        // Show notification
        setTimeout(function () {
            notification.classList.add('show');
        }, 100);

        // Hide notification after 3 seconds
        setTimeout(function () {
            notification.classList.remove('show');
        }, 3100);

        // Remove notification from page
        setTimeout(function () {
            notification.remove();
        }, 3600);

    }


    /* ==========================================
       AJAX FORM SUBMISSION
       Prevents POST submissions from adding
       another page to the browser history.
    ========================================== */

    document.querySelectorAll('form[data-ajax="true"]').forEach(function(form) {

        form.addEventListener('submit', async function(event) {

            event.preventDefault();

            const submitButton = event.submitter;

            // Preserve the clicked submit button's name and value
            const formData = new FormData(form);

            if (submitButton && submitButton.name) {
                formData.append(submitButton.name, submitButton.value);
            }

            // Prevent repeated submissions while processing
            if (submitButton) {
                submitButton.disabled = true;
            }

            try {

                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData,
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });

                const result = await response.json();

                if (!response.ok || result.success !== true) {
                    throw new Error(result.message || 'The request could not be completed.');
                }

                // Reload the current history entry, not a new one
                window.location.reload();

            } catch (error) {

                alert(error.message || 'An error occurred. Please try again.');

                if (submitButton) {
                    submitButton.disabled = false;
                }

            }

        });

    });

</script>

</body>
</html>
