
<?php
require_once "config.php";

/**************************************
 * FETCH ALL CANDIDATES
 **************************************/

$stmt = $pdo->query("
    SELECT
        id,
        candidate_name,
        position,
        vision,
        image,
        video
    FROM candidates
    ORDER BY position ASC, candidate_name ASC
");

$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

/**************************************
 * GROUP CANDIDATES BY POSITION
 **************************************/

$positions = [];

foreach ($candidates as $c) {

    $pos = !empty($c['position'])
        ? $c['position']
        : 'Unknown';

    $positions[$pos][] = $c;
}

/**************************************
 * CANDIDATE PICTURE PATH
 * NEW FOLDER: uploads/pictures/
 *
 * Supports older files in uploads/
 **************************************/

function getCandidateImage($image) {

    if (empty($image)) {
        return null;
    }

    $filename = basename($image);

    $newPath = __DIR__ . "/uploads/pictures/" . $filename;

    $oldPath = __DIR__ . "/uploads/" . $filename;

    if (is_file($newPath)) {
        return "uploads/pictures/" . rawurlencode($filename);
    }

    // Support pictures uploaded before folder separation.
    if (is_file($oldPath)) {
        return "uploads/" . rawurlencode($filename);
    }

    return null;
}

/**************************************
 * CAMPAIGN VIDEO PATH
 * NEW FOLDER: uploads/videos/
 *
 * Supports older files in uploads/
 **************************************/

function getCandidateVideo($video) {

    if (empty($video)) {
        return null;
    }

    $filename = basename($video);

    $newPath = __DIR__ . "/uploads/videos/" . $filename;

    $oldPath = __DIR__ . "/uploads/" . $filename;

    if (is_file($newPath)) {
        return "uploads/videos/" . rawurlencode($filename);
    }

    // Support videos uploaded before folder separation.
    if (is_file($oldPath)) {
        return "uploads/" . rawurlencode($filename);
    }

    return null;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<title>Candidate Profile Display</title>

<!-- FAVICON -->
<link rel="icon" href="pics/favicon.png">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: "Segoe UI", Arial, sans-serif;
    background: rgb(2, 50, 2);
}

/* HEADER */

.header {
    padding: 18px;
    text-align: center;
    background: rgb(2, 60, 2);
    border-bottom: 2px solid yellow;
}

.header-inner {
    display: flex;
    color: white;
    align-items: center;
    justify-content: center;
    position: relative;
}

.logo {
    width: 75px;
    height: 75px;
    border-radius: 50%;
    border: 2px solid yellow;
    position: absolute;
    left: 1.5rem;
    object-fit: contain;
}

/* DASHBOARD */

.dashboard {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(330px, 1fr));
    gap: 25px;
}

/* POSITION CARD */

.position-card {
    margin: 1em;
    background: rgb(255, 255, 255);
    border-radius: 18px;
    padding: 15px;
    box-shadow: 0 6px 15px rgba(0, 0, 0, .18);
}

/* POSITION TITLE */

.position-title {
    text-align: center;
    font-size: 1.4rem;
    font-weight: bold;
    margin-bottom: 18px;
}

/* CANDIDATE ROW */

.candidate-row {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
    margin-bottom: 15px;
}

/* CANDIDATE INFORMATION */

.candidate {
    background: rgb(250, 250, 0);
    border-left: 6px solid red;
    padding: 12px;
    border-radius: 14px;
    text-align: center;
}

.candidate img {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    border: 3px solid green;
    object-fit: cover;
}

.candidate h4 {
    margin: 8px 0 4px;
}

.no-image {
    width: 70px;
    height: 70px;
    border-radius: 50%;
    border: 3px solid green;
    background: #eee;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 11px;
    color: #333;
}

/* VISION AND VIDEO */

.stats {
    background: rgb(0, 0, 0, 0.98);
    border-radius: 14px;
    padding: 10px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 5px;
    color: white;
    font-size: .9rem;
    overflow-wrap: anywhere;
}

.stats span {
    font-weight: 600;
}

.stats p {
    white-space: pre-wrap;
    line-height: 1.5;
    margin-top: -1rem;
}

video {
    width: 100%;
    max-height: 180px;
    border-radius: 8px;
    background: black;
}

/* EMPTY DISPLAY */

.no-candidates {
    background: white;
    padding: 25px;
    margin: 20px;
    border-radius: 12px;
    text-align: center;
    font-weight: bold;
}

/* MOBILE RESPONSIVENESS */

@media(max-width:600px) {

    .candidate-row {
        grid-template-columns: 1fr;
    }

    .dashboard {
        grid-template-columns: 1fr;
        gap: 10px;
    }

    .position-card {
        margin: 10px;
    }

    .logo {
        width: 55px;
        height: 55px;
        left: 10px;
    }

    .header-inner h2 {
        font-size: 19px;
        padding-left: 55px;
    }
}

</style>

</head>

<body>

<!-- HEADER -->

<header class="header">

    <div class="header-inner">

        <img
            src="pics/ec.png"
            class="logo"
            alt="Electoral Commission Logo"
        >

        <h2>CANDIDATE PROFILE</h2>

    </div>

</header>

<!-- CANDIDATE DASHBOARD -->

<div class="dashboard">

<?php if (!empty($positions)): ?>

    <?php foreach ($positions as $position => $list): ?>

        <div class="position-card">

            <div class="position-title">

                <?= htmlspecialchars($position) ?>

            </div>

            <?php foreach ($list as $c): ?>

                <?php
                $imagePath = getCandidateImage($c['image']);

                $videoPath = getCandidateVideo($c['video']);
                ?>

                <div class="candidate-row">

                    <!-- CANDIDATE INFORMATION -->

                    <div class="candidate">

                        <?php if ($imagePath): ?>

                            <img
                                src="<?= htmlspecialchars($imagePath) ?>"
                                alt="<?= htmlspecialchars($c['candidate_name']) ?>"
                            >

                        <?php else: ?>

                            <div class="no-image">
                                No Image
                            </div>

                        <?php endif; ?>

                        <h4>
                            <?= htmlspecialchars($c['candidate_name']) ?>
                        </h4>

                        <p>
                            <?= htmlspecialchars($c['position']) ?>
                        </p>

                    </div>

                    <!-- VISION AND VIDEO -->

                    <div class="stats">

                        <span>Campaign Message:</span>

                        <p>
                            <?= !empty($c['vision'])
                                ? htmlspecialchars($c['vision'])
                                : 'No campaign vision available.' ?>
                        </p>

                        <span>Video Message:</span>

                        <?php if ($videoPath): ?>

                            <video controls preload="metadata">

                                <source
                                    src="<?= htmlspecialchars($videoPath) ?>"
                                    type="video/mp4"
                                >

                                Your browser does not support video playback.

                            </video>

                        <?php else: ?>

                            <p>No campaign video available.</p>

                        <?php endif; ?>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endforeach; ?>

<?php else: ?>

    <div class="no-candidates">
        No candidates have been enrolled yet.
    </div>

<?php endif; ?>

</div>

</body>
</html>
