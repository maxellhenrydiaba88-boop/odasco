<?php
require_once "config.php"; // Database connection

/*************************************
 * TOTAL VOTES CAST (All ballots)
 *************************************/
$totalVotes = $pdo->query("SELECT COUNT(*) FROM votes")->fetchColumn();

/*************************************
 * TOTAL STUDENTS WHO VOTED (Unique students)
 *************************************/
$totalStudents = $pdo->query("SELECT COUNT(DISTINCT student_id) FROM votes")->fetchColumn();
?>

<script>
// Update totals on dashboard
document.getElementById("totalVotes").innerHTML = <?= (int)$totalVotes ?>;
document.getElementById("totalStudents").innerHTML = <?= (int)$totalStudents ?>;
</script>

<?php
/*************************************
 * FETCH ALL POSITIONS
 *************************************/
$positions = $pdo->query("SELECT DISTINCT position FROM candidates")
                 ->fetchAll(PDO::FETCH_COLUMN);

/*************************************
 * LOOP THROUGH EACH POSITION
 *************************************/
foreach ($positions as $position):

    // Get candidates + real vote count
    $stmt = $pdo->prepare("
        SELECT 
            c.id,
            c.candidate_name,
            c.image,
            COUNT(v.id) AS votes   -- REAL votes from votes table
        FROM candidates c
        LEFT JOIN votes v ON v.candidate_id = c.id
        WHERE c.position = ?
        GROUP BY c.id, c.candidate_name, c.image
        ORDER BY votes DESC
    ");
    $stmt->execute([$position]);
    $cands = $stmt->fetchAll(PDO::FETCH_ASSOC);

    /*************************************
     * SORT BY VOTES DESC (Safety)
     *************************************/
    usort($cands, fn($a, $b) => $b['votes'] <=> $a['votes']);
?>

<!-- POSITION TITLE (UI KEPT) -->
<div class="position-title">Position: <?php echo htmlspecialchars($position); ?></div>

<div class="grid-container">

<?php
    $rank = 0;
    $count = 0;
    $prevVotes = null;

    foreach ($cands as $c):
        $count++;

        // Ranking logic (handles ties)
        if ($prevVotes === null || $c['votes'] < $prevVotes) {
            $rank = $count;
        }
        $prevVotes = $c['votes'];

        // Rank text formatting
        $rankText = match ($rank) {
            1 => "1st",
            2 => "2nd",
            3 => "3rd",
            default => $rank . "th"
        };
?>

    <!-- CANDIDATE CARD (UI NOT CHANGED) -->
    <div class="card">
        <img src="uploads/<?php echo htmlspecialchars($c['image']); ?>" alt="<?php echo htmlspecialchars($c['candidate_name']); ?>">
        <h3><?php echo htmlspecialchars($c['candidate_name']); ?></h3>
        <p class="votes">Votes: <?php echo $c['votes']; ?></p>
        <p class="rank">Rank: <?php echo $rankText; ?></p>
    </div>

<?php endforeach; ?>
</div>

<?php endforeach; ?>
