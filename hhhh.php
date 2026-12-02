<?php
session_start();
require_once "config.php";

// Check login
if (!isset($_SESSION['student_id']) || !isset($_SESSION['fullname'])) {
  header("Location: login.php");
  exit;
}

$student_id = $_SESSION['student_id'];
$fullname = htmlspecialchars($_SESSION['fullname'], ENT_QUOTES, 'UTF-8');

// Get student data
$stmt = $pdo->prepare("SELECT form, has_voted FROM students WHERE student_id=?");
$stmt->execute([$student_id]);
$student = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$student) {
  die("Invalid session. Login again.");
}

$form = htmlspecialchars($student['form']);
$has_voted = $student['has_voted'];

// Stop if student finished voting
if ($has_voted == 1) {
  echo "<h2 style='text-align:center;color:red;margin-top:40px;'>You have already voted.</h2>";
  echo "<p style='text-align:center;'><a href='logout.php'>Logout</a></p>";
  exit;
}

// Get candidates
$stmt = $pdo->query("SELECT id, candidate_name, position, image FROM candidates ORDER BY position ASC");
$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Add image path
foreach ($candidates as &$c) {
  $c['image'] = "uploads/" . $c['image'];
}
unset($c);

// Group by position
$groupedCandidates = [];
foreach ($candidates as $c) {
  $groupedCandidates[$c['position']][] = $c;
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Student Voting Portal</title>

  <style>

    /* ===== GLOBAL PAGE STYLING ===== */
    body {
      font-family: Arial, sans-serif;
      background-color: #730000;
      margin: 0;
      padding: 0;
      color: #333;
    }

    /* ===== HEADER SECTION ===== */
    header {
      display: flex;
      align-items: center;
      justify-content: space-between;
      background-color: rgb(2, 50, 2);
      color: black;
      padding: 10px 20px;
      border-bottom: 2px solid yellow;
      position: relative;
    }

    header img {
      width: 75px;
      height: 75px;
      border-radius: 50%;
      border: 2px solid yellow;
    }

    .odasco_title {
      color: white;
      font-size: 2.2rem;
      font-weight: bold;
      text-align: center;
    }

    header .welcome {
      color: white;
      font-weight: bold;
      font-size: 1rem;
      text-align: right;
    }

    /* ===== MOBILE MENU BUTTON ===== */
    .menu-toggle {
      display: none;
      font-size: 1.8rem;
      background: none;
      border: none;
      color: white;
      cursor: pointer;
      padding-top: 4.5rem;
    }

    /* ===== PAGE TITLE ===== */
    h1 {
      text-align: center;
      color: white;
      margin: 10px 0;
      border-bottom: 1px solid yellow;
      padding-bottom: 10px;
    }

    /* ===== MAIN LAYOUT ===== */
    main {
      display: flex;
    }

    /* ===== SIDEBAR ===== */
    aside {
      width: 13.5rem;
      background-color: rgb(0, 0, 0);
      color: #fff;
      height: 200vh;
      padding-top: 0;
      position: relative;
      transition: transform 0.3s ease;
      z-index: 200;
      overflow-wrap: break-word;
    }

    .container {
      display: flex;
      height: 100%;
    }

    .sidebar {
      width: 220px;
      color: #fff;
      overflow-y: auto;
    }

    /* Sidebar static image */
    .staticImage {
      width: 220px;
      height: 31vh;
      border-radius: 1rem;
    }

    /* Logo slideshow animation */
    .logo {
      position: relative;
      top: -8px;
    }

    .logo img {
      width: 100%;
      height: 32vh;
      position: absolute;
      opacity: 0;
      border-radius: 1rem;
      animation: fadeZoom 10s infinite ease-in-out;
    }

    .logo img:nth-child(2) {
      animation-delay: 2s;
    }

    @keyframes fadeZoom {

      0%,
      100% {
        opacity: 0;
        transform: scale(1.1);
      }

      10%,
      40% {
        opacity: 1;
        transform: scale(1);
      }
      50%,
      90% {
        opacity: 0;
        transform: scale(1.1);
      }

    }

    /* Sidebar links */
    .names {
      color: white;
      font-size: 1rem;
      display: flex;
      flex-direction: column;
      padding: 1px 15px;
      margin-top: 5rem;
    }

    .names a{
      font-size: 1.3rem;
      color: white;
      text-decoration: none;
      margin-bottom: 30px;
    }

    .names a:hover {
      color: black;
      background-color: cyan;
      border-radius: 0.2rem;
      padding: 3px 2px;
    }

    /* ===== MAIN CONTENT AREA ===== */
    section {
      flex: 1;
      padding: 20px;
      background-color: rgb(2, 50, 2);
      overflow-y: auto;
    }

    /* Position card */
    .position {
      margin-bottom: 30px;
      background: #fff;
      border-radius: 8px;
      padding: 15px;
      box-shadow: 7px 7px 0px 0px yellow;
    }

    /* Candidate list container */
    .candidate-list {
      display: flex;
      flex-direction: column;
      gap: 5px;
      margin-top: 10px;
    }

    /* Each candidate card */
    .candidate {
      display: flex;
      align-items: center;
      justify-content: space-between;
      background: #fff;
      border: 1px solid #ddd;
      border-radius: 10px;
      padding: 10px 15px;
    }

    .candidate-info {
      display: flex;
      align-items: center;
      gap: 15px;
    }

    .candidate img {
      width: 60px;
      height: 60px;
      border-radius: 50%;
      object-fit: cover;
      border: 2px solid #ccc;
    }

    /* Buttons */
    button {
      background: black;
      border: none;
      padding: 12px 15px;
      border-radius: 5px;
      cursor: pointer;
      color: white;
      font-weight: bold;
    }

    /* Responsive design */
    @media (max-width:900px) {
      main {
        flex-direction: column;
      }

      aside {
        position: fixed;
        left: 0;
        top: 0;
        height: 100%;
        transform: translateX(-100%);
      }

      aside.active {
        transform: translateX(0);
        box-shadow: 4px 0 15px rgba(0, 0, 0, 0.3);
      }

      .menu-toggle {
        display: block;
        position: absolute;
        right: 10px;
        top: 10px;
      }

      header img {
        width: 60px;
        height: 60px;
      }

      section {
        padding: 10px;
      }

      .candidate {
        flex-direction: column;
        text-align: center;
        gap: 10px;
      }

      .candidate-info {
        flex-direction: column;
        gap: 5px;
      }

      .names a {
        font-size: 1.2rem;
      }

      .staticImage {
        width: 220px;
        height: 34vh;
        border-radius: 1rem;
      }

    }

    @media (max-width:600px) {
      .odasco_title {
        font-size: 1.4rem;
      }

      header .welcome {
        font-size: 0.9rem;
      }

      h1 {
        font-size: 1.3rem;
      }

      button {
        padding: 8px 10px;
        font-size: 0.9rem;
      }

    }
  </style>
</head>

<body>

  <!-- ===== HEADER BAR ===== -->
  <header>
    <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
    <img src="pics/ec.png" alt="Election Logo">
    <div class="odasco_title">Odasco Voting System</div>
    <div class="welcome">Welcome, <?= $fullname ?> (<?= $form ?>)</div>
  </header>

  <h1>Candidate List</h1>

  <main>
    <!-- ===== SIDEBAR ===== -->
    <aside id="sidebar">
      <div class="container">
        <div class="sidebar">
          <div class="logo">
            <img src="pics/voteImage.png" alt="Logo">
            <img src="pics/ec.png" alt="2">
          </div>

          <img src="pics/OIP.webp" alt="2" class="staticImage">

          <div class="names">

           <a href="displayCand_profile.php">Candidate Profile</a>

            <div class="footer">
              Developed by DordiaTech &copy; 2025 eVote. All rights reserved. <br>
              Contact: 0557400199. <br>
              Email: dordiaTech613@gmail.com
            </div>
          </div>
        </div>
      </div>
    </aside>

    <!-- ===== MAIN CONTENT AREA WHERE JS WILL LOAD CANDIDATES ===== -->
    <section id="content"></section>
  </main>

  <script>
    // Convert PHP grouped candidates to JavaScript object
    const positions = <?= json_encode($groupedCandidates) ?>;

    // Track which positions user has voted for
    const userVoted = {};
    let totalPositions = Object.keys(positions).length;
    let votedCount = 0;

    // Send vote to server using AJAX
    function saveVote(position, candidateId, candidateDiv) {
      fetch('save_vote.php', {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
          },
          body: `student_id=<?= $student_id ?>&position=${encodeURIComponent(position)}&candidate_id=${encodeURIComponent(candidateId)}`
        })
        .then(res => res.text())
        .then(data => {
          console.log(data);

          // Mark position as voted
          userVoted[position] = true;
          votedCount++;

          // Disable other radios in that position
          document.querySelectorAll(`input[name='vote_${position}']`).forEach(r => r.disabled = true);

          // Show "VOTED" badge
          const badge = document.createElement("span");
          badge.textContent = "VOTED ✔️";
          badge.style.color = "white";
          badge.style.background = "green";
          badge.style.padding = "4px 10px";
          badge.style.borderRadius = "5px";
          badge.style.fontSize = "0.9rem";
          badge.style.marginLeft = "10px";
          badge.style.fontWeight = "bold";
          candidateDiv.appendChild(badge);

          // If all positions voted, show completion message
          if (votedCount >= totalPositions) showVotingComplete();
        })
        .catch(err => console.error(err));
    }

    // Show voting finished message
    function showVotingComplete() {
      const section = document.getElementById("content");
      section.innerHTML = `
        <div style="text-align:center; background:#2563eb; color:white; padding:30px; border-radius:10px;">
            <h2>🎉 Voting Complete! Thank you for participating. 🎉</h2>
            <p>You have voted for all positions.</p>
            <a href="logout.php" style="color: yellow; font-weight:bold;">Logout</a>
        </div>
      `;
    }

    // Render candidates dynamically on page
    function renderPositions() {
      const section = document.getElementById("content");
      section.innerHTML = "";

      for (const [position, candidates] of Object.entries(positions)) {
        const div = document.createElement("div");
        div.className = "position";
        div.innerHTML = `<h3>${position}</h3><p>Select only one candidate:</p><div class="candidate-list"></div>`;
        const list = div.querySelector(".candidate-list");

        candidates.forEach(c => {
          const candidateDiv = document.createElement("div");
          candidateDiv.className = "candidate";
          candidateDiv.innerHTML = `
                <div class="candidate-info">
                    <input type="radio" name="vote_${position}" />
                    <img src="${c.image}" alt="${c.candidate_name}" />
                    <label>${c.candidate_name}</label>
                </div>
                <div class="vote-count"><p></p></div>
            `;

          // When student selects a candidate
          const input = candidateDiv.querySelector("input");
          input.addEventListener("change", () => {
            if (userVoted[position]) return;
            saveVote(position, c.id, candidateDiv);
          });

          list.appendChild(candidateDiv);
        });

        section.appendChild(div);
      }
    }

    // Load candidates on page load
    renderPositions();

    // Sidebar toggle for mobile
    function toggleSidebar() {
      document.getElementById('sidebar').classList.toggle('active');
    }

    function closeSidebar() {
      document.getElementById('sidebar').classList.remove('active');
    }
  </script>

</body>

</html>

