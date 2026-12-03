
<?php
session_start();
require_once "config.php";

/* ==== UPLOAD FOLDERS === */
$uploadRoot   = __DIR__ . "/uploads/";
$pictureDir   = $uploadRoot . "pictures/";
$videoDir     = $uploadRoot . "videos/";

/* === Create folders automatically === */
foreach ([$uploadRoot, $pictureDir, $videoDir] as $folder) {
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
    }
}

/* ==== CANDIDATE POSITIONS === */
$positions = [
    "Head Boy Prefect",
    "Head Girl Prefect",
    "Protocol Prefect (Boys)",
    "Protocol Prefect (Girls)",
    "Dining Hall Prefect (Boys)",
    "Dining Hall Prefect (Girls)",
    "Grounds Prefect (Boys)",
    "Grounds Prefect (Girls)",
    "Library Prefect (Boys)",
    "Library Prefect (Girls)",
    "Utility Prefect (Boys)",
    "Utility Prefect (Girls)",
    "Entertainment Prefect (Boys)",
    "Entertainment Prefect (Girls)",
    "Sports Prefect (Boys)",
    "Sports Prefect (Girls)"
];

/* ==== FLASH MESSAGES === */
function setFlash($message, $type = "success") {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

/* === AJAX DETECTION === */
function isAjaxRequest() {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
           strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}

/* === COMPLETE FORM SUBMISSION === */
function completeMutation($message, $type = "success") {

    setFlash($message, $type);

    if (isAjaxRequest()) {

        header("Content-Type: application/json; charset=UTF-8");

        echo json_encode([
            "success" => ($type === "success"),
            "message" => $message
        ]);

        exit;
    }

    header("Location: " . $_SERVER['PHP_SELF'], true, 303);
    exit;
}

/* ==================================================
   UPLOAD CANDIDATE PICTURE
   SAVES TO uploads/pictures/
================================================== */
function uploadCandidateImage($file) {

    if (!isset($file) || $file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Please select a valid candidate picture.");
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception("Image size must not exceed 5MB.");
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp'
    ];

    if (!isset($allowedTypes[$mime])) {
        throw new Exception("Only JPG, PNG, GIF and WEBP images are allowed.");
    }

    $pictureDir = __DIR__ . "/uploads/pictures/";

    if (!is_dir($pictureDir) &&
        !mkdir($pictureDir, 0755, true)) {
        throw new Exception("Unable to create pictures folder.");
    }

    $imageName = "candidate_" .
                 bin2hex(random_bytes(8)) .
                 "." . $allowedTypes[$mime];

    if (!move_uploaded_file(
        $file['tmp_name'],
        $pictureDir . $imageName
    )) {
        throw new Exception("Error uploading candidate picture.");
    }

    return $imageName;
}

/* ==================================================
   UPLOAD CAMPAIGN VIDEO
   SAVES TO uploads/videos/
================================================== */
function uploadCandidateVideo($file) {

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("There was a problem uploading the campaign video.");
    }

    if ($file['size'] > 50 * 1024 * 1024) {
        throw new Exception("Campaign video must not exceed 50MB.");
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (
        $extension !== 'mp4' ||
        !in_array($mime, [
            'video/mp4',
            'application/mp4',
            'application/octet-stream'
        ], true)
    ) {
        throw new Exception("Only MP4 campaign videos are allowed.");
    }

    $videoDir = __DIR__ . "/uploads/videos/";

    if (!is_dir($videoDir) &&
        !mkdir($videoDir, 0755, true)) {
        throw new Exception("Unable to create videos folder.");
    }

    $videoName = "campaign_" .
                 bin2hex(random_bytes(8)) .
                 ".mp4";

    if (!move_uploaded_file(
        $file['tmp_name'],
        $videoDir . $videoName
    )) {
        throw new Exception("Error uploading campaign video.");
    }

    return $videoName;
}

/* ==================================================
   DELETE CANDIDATE PICTURE

   ALSO SUPPORTS OLD FILES STORED DIRECTLY
   IN THE uploads/ ROOT FOLDER.
================================================== */
function deleteCandidateImage($image) {

    if (empty($image)) {
        return;
    }

    $filename = basename($image);

    $paths = [
        __DIR__ . "/uploads/pictures/" . $filename,
        __DIR__ . "/uploads/" . $filename
    ];

    foreach ($paths as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

/* ==================================================
   DELETE CAMPAIGN VIDEO

   ALSO SUPPORTS OLD FILES STORED DIRECTLY
   IN THE uploads/ ROOT FOLDER.
================================================== */
function deleteCandidateVideo($video) {

    if (empty($video)) {
        return;
    }

    $filename = basename($video);

    $paths = [
        __DIR__ . "/uploads/videos/" . $filename,
        __DIR__ . "/uploads/" . $filename
    ];

    foreach ($paths as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }
}

/* === ADD CANDIDATE === */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_candidate'])) {

    $candidate_name = trim($_POST['name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $vision = trim($_POST['vision'] ?? '');

    $imageName = null;
    $videoName = null;

    try {

        if ($candidate_name === '' || $position === '') {
            throw new Exception("Please complete all candidate details.");
        }

        if (!in_array($position, $positions, true)) {
            throw new Exception("Invalid candidate position.");
        }

        $imageName = uploadCandidateImage($_FILES['image'] ?? null);

        $videoName = uploadCandidateVideo($_FILES['video'] ?? null);

        $sql = "INSERT INTO candidates
                (candidate_name, position, vision, image, video)
                VALUES (:name, :position, :vision, :image, :video)";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':name' => $candidate_name,
            ':position' => $position,
            ':vision' => $vision,
            ':image' => $imageName,
            ':video' => $videoName
        ]);

        completeMutation("Candidate Added Successfully", "success");

    } catch (Exception $e) {

        if ($imageName !== null) {
            deleteCandidateImage($imageName);
        }

        if ($videoName !== null) {
            deleteCandidateVideo($videoName);
        }

        completeMutation($e->getMessage(), "error");
    }
}

/* === UPDATE CANDIDATE === */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_candidate'])) {

    $id = filter_var($_POST['candidate_id'] ?? '', FILTER_VALIDATE_INT);

    $candidate_name = trim($_POST['name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $vision = trim($_POST['vision'] ?? '');

    $newImage = null;
    $newVideo = null;

    try {

        if (!$id || $id < 1) {
            throw new Exception("Invalid candidate ID.");
        }

        if ($candidate_name === '' || $position === '') {
            throw new Exception("Please complete all candidate details.");
        }

        if (!in_array($position, $positions, true)) {
            throw new Exception("Invalid candidate position.");
        }

        $stmt = $pdo->prepare("SELECT * FROM candidates WHERE id = ?");
        $stmt->execute([$id]);

        $oldCandidate = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$oldCandidate) {
            throw new Exception("Candidate not found.");
        }

        $hasNewImage = isset($_FILES['image']) &&
                       $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE;

        $hasNewVideo = isset($_FILES['video']) &&
                       $_FILES['video']['error'] !== UPLOAD_ERR_NO_FILE;

        if ($hasNewImage) {
            $newImage = uploadCandidateImage($_FILES['image']);
        }

        if ($hasNewVideo) {
            $newVideo = uploadCandidateVideo($_FILES['video']);
        }

        $sql = "UPDATE candidates
                SET candidate_name = ?,
                    position = ?,
                    vision = ?,
                    image = ?,
                    video = ?
                WHERE id = ?";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            $candidate_name,
            $position,
            $vision,
            $newImage ?? $oldCandidate['image'],
            $newVideo ?? ($oldCandidate['video'] ?? null),
            $id
        ]);

        /* === Delete old picture only after successful update === */

        if ($newImage !== null) {
            deleteCandidateImage($oldCandidate['image']);
        }

        /* === Delete old video only after successful update === */

        if ($newVideo !== null) {
            deleteCandidateVideo($oldCandidate['video'] ?? null);
        }

        completeMutation("Candidate Updated Successfully", "success");

    } catch (Exception $e) {

        if ($newImage !== null) {
            deleteCandidateImage($newImage);
        }

        if ($newVideo !== null) {
            deleteCandidateVideo($newVideo);
        }

        completeMutation($e->getMessage(), "error");
    }
}

/* === REMOVE CANDIDATE === */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_candidate'])) {

    $id = filter_var($_POST['delete_id'] ?? '', FILTER_VALIDATE_INT);

    try {

        if (!$id || $id < 1) {
            throw new Exception("Invalid candidate selected.");
        }

        $stmt = $pdo->prepare("
            SELECT image, video
            FROM candidates
            WHERE id = ?
        ");

        $stmt->execute([$id]);

        $candidateFiles = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$candidateFiles) {
            throw new Exception("Candidate not found.");
        }

        $stmt = $pdo->prepare("DELETE FROM candidates WHERE id = ?");
        $stmt->execute([$id]);

        deleteCandidateImage($candidateFiles['image']);
        deleteCandidateVideo($candidateFiles['video'] ?? null);

        completeMutation("Candidate Removed Successfully", "success");

    } catch (Exception $e) {

        completeMutation($e->getMessage(), "error");
    }
}

/* === GET CANDIDATE FOR EDITING === */
$editCandidate = null;

if (isset($_GET['edit'])) {

    $editID = filter_var($_GET['edit'], FILTER_VALIDATE_INT);

    if ($editID && $editID > 0) {

        $stmt = $pdo->prepare("SELECT * FROM candidates WHERE id = ?");
        $stmt->execute([$editID]);

        $editCandidate = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$editCandidate) {
            setFlash("Candidate not found.", "error");

            header("Location: " . $_SERVER['PHP_SELF'], true, 303);
            exit;
        }
    }
}

/* === FETCH ALL CANDIDATES === */
try {

    $stmt = $pdo->query("
        SELECT *
        FROM candidates
        ORDER BY id DESC
    ");

    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $database_error = "";

} catch (PDOException $e) {

    $candidates = [];
    $database_error = "Unable to retrieve candidates from the database.";
}

/* ==== FLASH MESSAGE === */
$flash_message = $_SESSION['flash_message'] ?? '';
$flash_type = $_SESSION['flash_type'] ?? '';

unset($_SESSION['flash_message']);
unset($_SESSION['flash_type']);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Enrollment Dashboard</title>

<!-- FAVICON -->
<link rel="icon" href="pics/favicon.png">

<style>

* {
    box-sizing: border-box;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f4f6;
    padding: 0;
    margin: 0;
}

/* === HEADER === */

header {
    background: rgb(2, 40, 2);
    color: white;
    height: 17vh;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    border-bottom: 5px solid gold;
}

.header-logo {
    position: absolute;
    left: 16px;
    top: 50%;
    transform: translateY(-50%);
}

.header-logo img {
    width: 76px;
    height: 76px;
    object-fit: contain;
    border-radius: 50%;
    border: 3px solid gold;
}

.header-title {
    text-align: center;
    font-size: 1.8rem;
    font-weight: bold;
    padding: 0 100px;
}

.header-title span {
    margin-right: 10px;
}

/* === MAIN CONTAINER === */

.container {
    display: flex;
    gap: 15px;
    flex-wrap: wrap;
    padding: 10px;
}

/* === CARDS === */
.card {
    background: white;
    width: 97%;
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.1);
    margin: 20px auto 0;
    border: 3px solid gold;
}

/* === FORM ELEMENTS === */
label {
    font-weight: bold;
    display: block;
    margin-top: 10px;
}

input, select, textarea {
    width: 90%;
    padding: 10px;
    border-radius: 6px;
    border: 1px solid #ccc;
    margin-top: 5px;
    font-size: 15px;
}

textarea {
    font-family: Arial, sans-serif;
    resize: vertical;
}

/* === BUTTONS === */
button {
    background: rgb(2, 40, 2);
    color: white;
    padding: 10px 15px;
    border: none;
    border-radius: 6px;
    margin-top: 15px;
    cursor: pointer;
}

button:hover {
    opacity: 0.85;
}

button:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.remove {
    background: red;
    color: white;
}

.edit {
    background: rgb(0, 0, 255);
    color: white;
    text-decoration: none;
    padding: 10px 15px;
    border-radius: 6px;
    display: inline-block;
    margin-top: 5px;
}

/* === TABLE === */
.table-wrapper {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 15px;
}

th, td {
    padding: 10px;
    border-bottom: 1px solid #ddd;
    text-align: center;
}

th {
    background: rgb(2, 50, 2);
    color: white;
}

td img {
    width: 60px;
    height: 60px;
    object-fit: cover;
    border-radius: 8px;
}

td video {
    display: block;
    margin: auto;
}

/* === POP-UP MESSAGES === */
.message {
    position: fixed;
    top: 20px;
    right: 20px;
    width: auto;
    min-width: 300px;
    max-width: 90%;
    padding: 16px 25px;
    border-radius: 8px;
    text-align: center;
    font-weight: bold;
    font-size: 15px;
    z-index: 9999;
    box-shadow: 0 5px 20px rgba(0,0,0,0.2);
    animation: slideIn 0.5s ease forwards;
    transition: opacity 0.5s ease, transform 0.5s ease;
}

.message.success {
    background: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.message.error {
    background: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

@keyframes slideIn {
    from {
        opacity: 0;
        transform: translateX(100%);
    }

    to {
        opacity: 1;
        transform: translateX(0);
    }
}

.message.hide {
    opacity: 0;
    transform: translateX(100%);
}

/* === EDIT POP-UP === */
.edit-card {
    background: white;
    width: 90%;
    max-width: 710px;
    max-height: 90vh;
    overflow-y: auto;
    position: fixed;
    top: 50%;
    left: 50%;
    transform: translate(-50%, -50%);
    margin: 0;
    padding: 20px;
    border: none;
    border-radius: 12px;
    box-shadow: 0 5px 25px rgba(0,0,0,0.3);
    z-index: 1001;
}

body.editing::before {
    content: "";
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.60);
    z-index: 1000;
}

.edit-card h3 {
    color: rgb(2,40,2);
    margin-top: 0;
    margin-bottom: 20px;
}

.edit-card input,
.edit-card select,
.edit-card textarea {
    width: 100%;
    padding: 10px;
    margin-top: 5px;
    margin-bottom: 10px;
    border: 1px solid #ccc;
    border-radius: 6px;
}

.current-image img {
    width: 75px;
    height: 75px;
    object-fit: cover;
    border-radius: 6px;
    border: 2px solid gold;
}

.edit-card button {
    margin-top: 10px;
}

.cancel {
    background: red;
    color: white;
    display: inline-block;
    padding: 10px 15px;
    text-decoration: none;
    border-radius: 6px;
    margin-left: 5px;
}

@media(max-width: 600px) {

    .message {
        top: 10px;
        right: 5%;
        width: 90%;
        min-width: unset;
    }

    .edit-card {
        width: 94%;
        padding: 15px;
        max-height: 90vh;
    }
}

@media(max-width: 768px) {

    header {
        height: 110px;
    }

    .header-logo {
        left: 10px;
    }

    .header-logo img {
        width: 55px;
        height: 55px;
    }

    .header-title {
        font-size: 21px;
        padding: 0 65px;
    }

    .card, .edit-card {
        width: 97%;
        padding: 12px;
    }

    input, select, textarea {
        width: 100%;
    }

    th, td {
        padding: 7px;
        font-size: 13px;
    }
}

</style>

</head>

<body class="<?= $editCandidate ? 'editing' : '' ?>">

<header>

    <div class="header-logo">
        <img src="pics/ec.png" alt="Electoral Commission Logo">
    </div>

    <div class="header-title">
        <span>🗳</span>Candidate Enrollment Dashboard
    </div>

</header>

<?php if ($flash_message !== ''): ?>

    <div class="message <?= htmlspecialchars($flash_type) ?>">
        <?= htmlspecialchars($flash_message) ?>
    </div>

<?php endif; ?>

<?php if ($database_error !== ''): ?>

    <div class="message error">
        <?= htmlspecialchars($database_error) ?>
    </div>

<?php endif; ?>

<!-- ADD CANDIDATE FORM -->

<?php if (!$editCandidate): ?>

<div class="container">

    <div class="card">

        <h3>Add Candidate</h3>

        <form method="POST"
              enctype="multipart/form-data"
              data-ajax="true">

            <label>Candidate Name</label>

            <input
                type="text"
                id="name"
                name="name"
                placeholder="Enter candidate name"
                required
            >

            <label>Position Contesting</label>

            <select id="position" name="position" required>

                <option value="">-- Select Position --</option>

                <?php foreach ($positions as $position): ?>
                    <option value="<?= htmlspecialchars($position) ?>">
                        <?= htmlspecialchars($position) ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <label>Candidate Vision</label>

            <textarea
                id="vision"
                name="vision"
                rows="4"
                placeholder="Enter candidate's vision / manifesto"
            ></textarea>

            <label>Campaign Video (MP4 only)</label>

            <input
                type="file"
                id="video"
                name="video"
                accept="video/mp4,.mp4"
            >

            <label>Candidate Picture</label>

            <input
                type="file"
                id="image"
                name="image"
                accept="image/jpeg,image/png,image/gif,image/webp"
                required
            >

            <button type="submit" name="add_candidate" value="1">
                Add Candidate
            </button>

        </form>

    </div>

</div>

<?php endif; ?>

<!-- EDIT CANDIDATE FORM -->

<?php if ($editCandidate): ?>

<div class="edit-card">

    <h3>Edit Candidate Details</h3>

    <form method="POST"
          enctype="multipart/form-data"
          data-ajax="true">

        <input
            type="hidden"
            name="candidate_id"
            value="<?= (int)$editCandidate['id'] ?>"
        >

        <label>Candidate Name</label>

        <input
            type="text"
            name="name"
            value="<?= htmlspecialchars($editCandidate['candidate_name']) ?>"
            required
        >

        <label>Position Contesting</label>

        <select name="position" required>

            <option value="">-- Select Position --</option>

            <?php foreach ($positions as $position): ?>

                <option
                    value="<?= htmlspecialchars($position) ?>"
                    <?= ($editCandidate['position'] === $position) ? 'selected' : '' ?>
                >
                    <?= htmlspecialchars($position) ?>
                </option>

            <?php endforeach; ?>

        </select>

        <label>Candidate Vision</label>

        <textarea
            name="vision"
            rows="4"
            placeholder="Enter candidate's vision / manifesto"
        ><?= htmlspecialchars($editCandidate['vision'] ?? '') ?></textarea>

        <label>Current Campaign Video</label>

        <?php if (!empty($editCandidate['video'])): ?>

            <?php
            $currentVideo = basename($editCandidate['video']);

            $videoPath = is_file($videoDir . $currentVideo)
                ? "uploads/videos/" . $currentVideo
                : (is_file($uploadRoot . $currentVideo)
                    ? "uploads/" . $currentVideo
                    : null);
            ?>

            <?php if ($videoPath): ?>

                <div style="margin:8px 0 12px;">

                    <video controls style="width:100%; max-width:320px; max-height:180px;">

                        <source
                            src="<?= htmlspecialchars($videoPath) ?>"
                            type="video/mp4"
                        >

                        Your browser does not support the video tag.

                    </video>

                </div>

            <?php else: ?>

                <p>Campaign video file not found.</p>

            <?php endif; ?>

        <?php else: ?>

            <p>No campaign video uploaded.</p>

        <?php endif; ?>

        <label>Upload New Campaign Video (MP4 only - Optional)</label>

        <input
            type="file"
            name="video"
            accept="video/mp4,.mp4"
        >

        <label>Current Candidate Picture</label>

        <div class="current-image">

            <?php if (!empty($editCandidate['image'])): ?>

                <?php
                $currentImage = basename($editCandidate['image']);

                $imagePath = is_file($pictureDir . $currentImage)
                    ? "uploads/pictures/" . $currentImage
                    : (is_file($uploadRoot . $currentImage)
                        ? "uploads/" . $currentImage
                        : null);
                ?>

                <?php if ($imagePath): ?>

                    <img
                        src="<?= htmlspecialchars($imagePath) ?>"
                        alt="Candidate Picture"
                    >

                <?php else: ?>

                    <p>Candidate picture file not found.</p>

                <?php endif; ?>

            <?php else: ?>

                No picture available.

            <?php endif; ?>

        </div>

        <label>Upload New Picture (Optional)</label>

        <input
            type="file"
            name="image"
            accept="image/jpeg,image/png,image/gif,image/webp"
        >

        <button type="submit" name="update_candidate" value="1">
            Update Candidate
        </button>

        <a href="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>" class="cancel">
            Cancel
        </a>

    </form>

</div>

<?php endif; ?>

<!-- SEARCH AND DISPLAY CANDIDATES -->

<div class="card">

    <h3>Search Candidate</h3>

    <input
        type="text"
        id="candidateSearch"
        placeholder="Search candidates by name or position"
        onkeyup="searchCandidate()"
    >

    <div class="table-wrapper">

        <table>

            <thead>

                <tr>
                    <th>Photo</th>
                    <th>Name</th>
                    <th>Position</th>
                    <th>Vision</th>
                    <th>Video</th>
                    <th>Action</th>
                </tr>

            </thead>

            <tbody id="candidateTable">

                <?php foreach ($candidates as $candidate): ?>

                <tr>

                    <td>

                        <?php if (!empty($candidate['image'])): ?>

                            <?php
                            $tableImage = basename($candidate['image']);

                            $tableImagePath = is_file($pictureDir . $tableImage)
                                ? "uploads/pictures/" . $tableImage
                                : (is_file($uploadRoot . $tableImage)
                                    ? "uploads/" . $tableImage
                                    : null);
                            ?>

                            <?php if ($tableImagePath): ?>

                                <img
                                    src="<?= htmlspecialchars($tableImagePath) ?>"
                                    alt="Candidate Picture"
                                >

                            <?php else: ?>

                                No Image

                            <?php endif; ?>

                        <?php else: ?>

                            No Image

                        <?php endif; ?>

                    </td>

                    <td>
                        <?= htmlspecialchars($candidate['candidate_name']) ?>
                    </td>

                    <td>
                        <?= htmlspecialchars($candidate['position']) ?>
                    </td>

                    <td style="max-width:260px; text-align:left;">

                        <?= !empty($candidate['vision'])
                            ? nl2br(htmlspecialchars($candidate['vision']))
                            : 'No Vision' ?>

                    </td>

                    <td>

                        <?php if (!empty($candidate['video'])): ?>

                            <?php
                            $tableVideo = basename($candidate['video']);

                            $tableVideoPath = is_file($videoDir . $tableVideo)
                                ? "uploads/videos/" . $tableVideo
                                : (is_file($uploadRoot . $tableVideo)
                                    ? "uploads/" . $tableVideo
                                    : null);
                            ?>

                            <?php if ($tableVideoPath): ?>

                                <video controls preload="metadata"
                                       style="width:150px; max-height:90px;">

                                    <source
                                        src="<?= htmlspecialchars($tableVideoPath) ?>"
                                        type="video/mp4"
                                    >

                                    Your browser does not support the video tag.

                                </video>

                            <?php else: ?>

                                Video Not Found

                            <?php endif; ?>

                        <?php else: ?>

                            No Video

                        <?php endif; ?>

                    </td>

                    <td>

                        <a
                            class="edit"
                            href="<?= htmlspecialchars($_SERVER['PHP_SELF']) ?>?edit=<?= (int)$candidate['id'] ?>"
                        >
                            Edit
                        </a>

                        <form
                            method="POST"
                            style="display:inline;"
                            data-ajax="true"
                            onsubmit="return confirm('Are you sure you want to remove this candidate?');"
                        >

                            <input
                                type="hidden"
                                name="delete_id"
                                value="<?= (int)$candidate['id'] ?>"
                            >

                            <button
                                type="submit"
                                name="delete_candidate"
                                value="1"
                                class="remove"
                            >
                                Delete
                            </button>

                        </form>

                    </td>

                </tr>

                <?php endforeach; ?>

                <?php if (empty($candidates)): ?>

                <tr>
                    <td colspan="6">No candidates found.</td>
                </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<!-- AJAX FORM SUBMISSION -->

<script>

document.addEventListener("DOMContentLoaded", function() {

    document.querySelectorAll('form[data-ajax="true"]').forEach(function(form) {

        form.addEventListener("submit", async function(event) {

            event.preventDefault();

            const submitButton = event.submitter;
            const formData = new FormData(form);

            if (submitButton && submitButton.name) {
                formData.append(
                    submitButton.name,
                    submitButton.value || "1"
                );
            }

            if (form.dataset.submitting === "true") {
                return;
            }

            form.dataset.submitting = "true";

            if (submitButton) {
                submitButton.disabled = true;
            }

            try {

                const response = await fetch(window.location.pathname, {
                    method: "POST",
                    body: formData,
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    }
                });

                const result = await response.json();

                if (!response.ok || !result.success) {
                    throw new Error(result.message || "Request failed.");
                }

                window.location.replace(window.location.pathname);

            } catch (error) {

                alert(
                    error.message ||
                    "Unable to process your request. Please try again."
                );

                form.dataset.submitting = "false";

                if (submitButton) {
                    submitButton.disabled = false;
                }

            }

        });

    });

    /* === AUTO-DISMISS POP-UP MESSAGE === */
    const messages = document.querySelectorAll(".message");

    messages.forEach(function(message) {

        setTimeout(function() {

            message.classList.add("hide");

            setTimeout(function() {
                message.remove();
            }, 500);

        }, 3000);

    });

});

/* === LIVE CANDIDATE SEARCH === */
function searchCandidate() {

    let input = document
        .getElementById("candidateSearch")
        .value.toLowerCase();

    let table = document.getElementById("candidateTable");
    let rows = table.getElementsByTagName("tr");

    for (let i = 0; i < rows.length; i++) {

        let nameCell = rows[i].cells[1];
        let positionCell = rows[i].cells[2];
        let visionCell = rows[i].cells[3];

        if (!nameCell || !positionCell) {
            continue;
        }

        let name = nameCell.textContent.toLowerCase();
        let position = positionCell.textContent.toLowerCase();
        let vision = visionCell ? visionCell.textContent.toLowerCase() : "";

        if (
            name.includes(input) ||
            position.includes(input) ||
            vision.includes(input)
        ) {
            rows[i].style.display = "";
        } else {
            rows[i].style.display = "none";
        }

    }

}

</script>

</body>
</html>
