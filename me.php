<?php
session_start();
require_once "config.php";

// ================= CHECK LOGIN =================
if (!isset($_SESSION['student_id'])) {
    header("Location: login.php");
    exit();
}

$student_id = $_SESSION['student_id'];

// ================= FETCH CANDIDATES =================
$stmt = $pdo->query("SELECT * FROM candidates ORDER BY position_id ASC");
$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ================= CHECK IF STUDENT VOTED =================
$check = $pdo->prepare("SELECT * FROM votes WHERE student_id=?");
$check->execute([$student_id]);
$hasVoted = $check->fetchColumn();

// ================= VOTE PROCESS =================
if (isset($_POST['vote'])) {
    if ($hasVoted) {
        $_SESSION['msg'] = "You have already voted!";
        header("Location: student_dashboard.php");
        exit();
    }

    foreach ($_POST['candidate'] as $position => $candidate_id) {
        $stmt = $pdo->prepare("INSERT INTO votes (student_id, candidate_id, position) VALUES (?, ?, ?)");
        $stmt->execute([$student_id, $candidate_id, $position]);
    }

    $_SESSION['msg'] = "Voting successful!";
    header("Location: student_dashboard.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
<title>Student Voting Dashboard</title>
<meta name="viewport" content="width=device-width, initial-scale=1">

<style>
body{
    font-family: Arial;
    background:#f4f6f9;
    padding:20px;
}
h2{
    text-align:center;
}
.position-box{
    background:white;
    padding:15px;
    border-radius:10px;
    margin-bottom:20px;
    box-shadow:0 4px 10px rgba(0,0,0,0.1);
}
.candidate{
    display:flex;
    align-items:center;
    gap:15px;
    padding:10px;
    border-bottom:1px solid #ddd;
}
.candidate img{
    width:70px;
    height:70px;
    border-radius:10px;
    object-fit:cover;
}
button{
    padding:12px 20px;
    background:#2563eb;
    color:white;
    border:none;
    border-radius:8px;
    cursor:pointer;
    font-size:16px;
}
button:hover{
    background:#1e40af;
}
.toast{
    position:fixed;
    top:15px;
    right:15px;
    background:white;
    padding:15px;
    border-radius:8px;
    box-shadow:0 5px 15px rgba(0,0,0,.2);
}
</style>
</head>

<body>

<?php if(isset($_SESSION['msg'])): ?>
<div class="toast"><?= $_SESSION['msg']; ?></div>
<script>
setTimeout(()=>document.querySelector('.toast').style.display='none',3000);
</script>
<?php unset($_SESSION['msg']); endif; ?>

<h2>🗳️ Student Voting Dashboard</h2>

<form method="POST">

<?php
// GROUP CANDIDATES BY POSITION
$grouped = [];
foreach ($candidates as $c) {
    $grouped[$c['position_id']][] = $c;
}

// DISPLAY POSITIONS
foreach ($grouped as $position => $list):
?>
<div class="position-box">
    <h3><?= htmlspecialchars($position); ?></h3>

    <?php foreach ($list as $c): ?>
        <div class="candidate">
            <img src="uploads/<?= htmlspecialchars($c['image']); ?>">
            <b><?= htmlspecialchars($c['candidate_name']); ?></b>

            <input type="radio" name="candidate[<?= $position ?>]" value="<?= $c['id']; ?>" required>
        </div>
    <?php endforeach; ?>

</div>
<?php endforeach; ?>

<?php if (!$hasVoted): ?>
<button type="submit" name="vote">Submit Vote</button>
<?php else: ?>
<p style="color:red;font-weight:bold;">You already voted.</p>
<?php endif; ?>

</form>

</body>
</html>
