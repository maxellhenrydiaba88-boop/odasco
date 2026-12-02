<?php
require_once "config.php";

/* -------------------- HANDLE ACTIONS -------------------- */

// ADD STUDENT
if (isset($_POST['add_student'])) {
    $student_id = trim($_POST['student_id']);
    $fullname   = trim($_POST['fullname']);
    $form       = trim($_POST['form']);

    $stmt = $pdo->prepare("
        INSERT INTO students (student_id, fullname, form)
        VALUES (?, ?, ?)
    ");
    $stmt->execute([$student_id, $fullname, $form]);

    header("Location: students_voters.php");
    exit;
}

// DELETE STUDENT
if (isset($_GET['delete'])) {
    $student_id = $_GET['delete'];

    $stmt = $pdo->prepare("DELETE FROM students WHERE student_id = ?");
    $stmt->execute([$student_id]);

    header("Location: students_voters.php");
    exit;
}

// MARK AS VOTED
if (isset($_GET['vote'])) {
    $student_id = $_GET['vote'];

    $stmt = $pdo->prepare("
        UPDATE students
        SET has_voted = 1,
            voted_at = NOW()
        WHERE student_id = ?
          AND has_voted = 0
    ");
    $stmt->execute([$student_id]);

    header("Location: students_voters.php");
    exit;
}

/* -------------------- FETCH STUDENTS -------------------- */

$search = $_GET['search'] ?? "";

$stmt = $pdo->prepare("
    SELECT * FROM students
    WHERE student_id LIKE :search
       OR fullname LIKE :search
    ORDER BY fullname
");
$stmt->execute(['search' => "%$search%"]);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Student Voting Management</title>
    <style>
        body { font-family: Arial; background:#f4f6f8; }
        .container { width:85%; margin:auto; }
        .card { background:#fff; padding:15px; margin:15px 0; border-radius:8px; }
        input, button { padding:8px; }
        table { width:100%; border-collapse:collapse; }
        th, td { padding:10px; border-bottom:1px solid #ddd; text-align:center; }
        .yes { color:green; font-weight:bold; }
        .no { color:red; font-weight:bold; }
        a { text-decoration:none; margin:0 5px; }
    </style>
</head>
<body>

<div class="container">

<h2>🗳 Student Voting Management</h2>

<!-- ADD STUDENT -->
<div class="card">
<form method="POST">
    <input type="text" name="student_id" placeholder="Student ID" required>
    <input type="text" name="fullname" placeholder="Full Name" required>
    <input type="text" name="form" placeholder="Form" required>
    <button type="submit" name="add_student">Add Student</button>
</form>
</div>

<!-- SEARCH -->
<div class="card">
<form method="GET">
    <input type="text" name="search" placeholder="Search student"
           value="<?= htmlspecialchars($search) ?>">
    <button type="submit">Search</button>
</form>
</div>

<!-- STUDENT TABLE -->
<div class="card">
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
<tr><td colspan="6">No students found</td></tr>
<?php endif; ?>

<?php foreach ($students as $s): ?>
<tr>
    <td><?= htmlspecialchars($s['student_id']) ?></td>
    <td><?= htmlspecialchars($s['fullname']) ?></td>
    <td><?= htmlspecialchars($s['form']) ?></td>
    <td class="<?= $s['has_voted'] ? 'yes' : 'no' ?>">
        <?= $s['has_voted'] ? 'Voted' : 'Not Voted' ?>
    </td>
    <td><?= $s['voted_at'] ?? '-' ?></td>
    <td>
        <?php if (!$s['has_voted']): ?>
            <a href="?vote=<?= $s['student_id'] ?>">Mark Voted</a>
        <?php endif; ?>
        |
        <a href="?delete=<?= $s['student_id'] ?>"
           onclick="return confirm('Remove this student?')">
           Remove
        </a>
    </td>
</tr>
<?php endforeach; ?>

</tbody>
</table>
</div>

</div>
</body>
</html>
