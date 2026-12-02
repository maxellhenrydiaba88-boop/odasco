<?php
session_start();

// Security check
if (!isset($_SESSION['user_role'])) {
    header("Location: registration.php");
    exit();
}
?>

<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <title>ODASCO Voting Dashboard</title>
  <style>
    body {
      font-family: Arial, sans-serif;
      background: #e8f5e9;
      text-align: center;
      padding-top: 100px;
    }
    .box {
      background: white;
      border-radius: 10px;
      display: inline-block;
      padding: 40px;
      box-shadow: 0 4px 10px rgba(0,0,0,0.2);
    }
    button {
      margin-top: 20px;
      padding: 10px 20px;
      border: none;
      background: green;
      color: white;
      border-radius: 5px;
      font-weight: bold;
      cursor: pointer;
    }
    button:hover {
      background: darkgreen;
    }
  </style>
</head>
<body>

<div class="box">
  <?php if ($_SESSION['user_role'] === 'admin'): ?>
    <h2>Welcome, Admin <?php echo htmlspecialchars($_SESSION['username']); ?>!</h2>
    <p>You can manage candidates, students, and monitor votes here.</p>
  <?php else: ?>
    <h2>Welcome, <?php echo htmlspecialchars($_SESSION['student_name']); ?>!</h2>
    <p>Get ready to cast your vote for your favorite candidates.</p>
  <?php endif; ?>

  <button onclick="window.location.href='logout.php'">Logout</button>
</div>

</body>
</html>
