
<?php
session_start();
require_once "config.php";

/* =========================================
   ADMIN ACCESS CONTROL
========================================= */
if (
    !isset($_SESSION['admin_id']) ||
    !isset($_SESSION['admin_username']) ||
    !isset($_SESSION['is_admin']) ||
    $_SESSION['is_admin'] !== true
) {
    header("Location: login.php");
    exit;
}

/* =========================================
   DIRECTORIES
========================================= */
$uploadDir = __DIR__ . "/uploads/";

if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

/* =========================================
   FLASH MESSAGE
========================================= */
function setFlash($message, $type = "success")
{
    $_SESSION['admin_flash'] = [
        'message' => $message,
        'type' => $type
    ];
}

function getFlash()
{
    if (!isset($_SESSION['admin_flash'])) {
        return null;
    }

    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);

    return $flash;
}

/* =========================================
   AJAX / NORMAL RESPONSE
========================================= */
function respond($success, $message)
{
    if (
        isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
        strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
    ) {
        // Store both success and error messages for the pop-up.
        setFlash($message, $success ? "success" : "error");

        header("Content-Type: application/json; charset=UTF-8");

        echo json_encode([
            'success' => $success,
            'message' => $message
        ]);

        exit;
    }

    setFlash($message, $success ? "success" : "error");

    header("Location: admin_Officials.php");
    exit;
}

/* =========================================
   IMAGE UPLOAD
========================================= */
function uploadAdminPicture($file, $uploadDir)
{
    if (
        !isset($file) ||
        !isset($file['error']) ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Picture upload failed.");
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception("Picture must not exceed 5MB.");
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new Exception("Invalid picture upload.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        throw new Exception(
            "Only JPG, PNG, GIF and WEBP pictures are allowed."
        );
    }

    $filename = "admin_" . bin2hex(random_bytes(12)) . "." . $allowed[$mime];

    $destination = $uploadDir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new Exception("Unable to save administrator picture.");
    }

    return $filename;
}

/* =========================================
   DELETE PICTURE
========================================= */
function deleteAdminPicture($filename, $uploadDir)
{
    if (empty($filename)) {
        return;
    }

    $filename = basename($filename);
    $path = $uploadDir . $filename;

    if (is_file($path)) {
        unlink($path);
    }
}

/* =========================================
   ADD ADMINISTRATOR
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_admin'])) {

    $newPicture = null;

    try {

        $adminName = trim($_POST['admin_name'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($adminName === '' || $position === '' || $password === '') {
            throw new Exception("Please complete all required fields.");
        }

        if (strlen($password) < 8) {
            throw new Exception("Password must contain at least 8 characters.");
        }

        $allowedPositions = [
            "Administrator",
            "EC Official",
            "System Administrator"
        ];

        if (!in_array($position, $allowedPositions, true)) {
            throw new Exception("Please select a valid administrator position.");
        }

        $check = $pdo->prepare(
            "SELECT id FROM admins WHERE username = ?"
        );

        $check->execute([$adminName]);

        if ($check->fetch()) {
            throw new Exception(
                "An administrator with this name already exists."
            );
        }

        $newPicture = uploadAdminPicture(
            $_FILES['picture'] ?? null,
            $uploadDir
        );

        if (!$newPicture) {
            throw new Exception("Please select an administrator picture.");
        }

        $hashedPassword = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = $pdo->prepare("
            INSERT INTO admins (username, position, image, password)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $adminName,
            $position,
            $newPicture,
            $hashedPassword
        ]);

        respond(true, "Administrator added successfully.");

    } catch (Exception $e) {

        if ($newPicture) {
            deleteAdminPicture($newPicture, $uploadDir);
        }

        respond(false, $e->getMessage());
    }
}

/* =========================================
   UPDATE ADMINISTRATOR
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin'])) {

    $newPicture = null;

    try {

        $id = (int)($_POST['admin_id'] ?? 0);
        $adminName = trim($_POST['admin_name'] ?? '');
        $position = trim($_POST['position'] ?? '');
        $password = $_POST['password'] ?? '';

        if ($id <= 0 || $adminName === '' || $position === '') {
            throw new Exception(
                "Please complete the administrator details."
            );
        }

        $allowedPositions = [
            "Administrator",
            "EC Official",
            "System Administrator"
        ];

        if (!in_array($position, $allowedPositions, true)) {
            throw new Exception("Please select a valid administrator position.");
        }

        $stmt = $pdo->prepare(
            "SELECT * FROM admins WHERE id = ?"
        );

        $stmt->execute([$id]);

        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            throw new Exception("Administrator not found.");
        }

        $check = $pdo->prepare("
            SELECT id FROM admins
            WHERE username = ? AND id != ?
        ");

        $check->execute([$adminName, $id]);

        if ($check->fetch()) {
            throw new Exception(
                "Another administrator already uses this name."
            );
        }

        if ($password !== '' && strlen($password) < 8) {
            throw new Exception(
                "Password must contain at least 8 characters."
            );
        }

        $newPicture = uploadAdminPicture(
            $_FILES['picture'] ?? null,
            $uploadDir
        );

        $picture = $newPicture ?: $existing['image'];

        if ($password !== '') {

            $hashedPassword = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                UPDATE admins
                SET username = ?, position = ?, image = ?, password = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $adminName,
                $position,
                $picture,
                $hashedPassword,
                $id
            ]);

        } else {

            $stmt = $pdo->prepare("
                UPDATE admins
                SET username = ?, position = ?, image = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $adminName,
                $position,
                $picture,
                $id
            ]);
        }

        if ($newPicture && !empty($existing['image'])) {
            deleteAdminPicture(
                $existing['image'],
                $uploadDir
            );
        }

        respond(true, "Administrator updated successfully.");

    } catch (Exception $e) {

        if ($newPicture) {
            deleteAdminPicture($newPicture, $uploadDir);
        }

        respond(false, $e->getMessage());
    }
}

/* =========================================
   DELETE ADMINISTRATOR
========================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_admin'])) {

    try {

        $id = (int)($_POST['admin_id'] ?? 0);

        if ($id <= 0) {
            throw new Exception("Invalid administrator.");
        }

        if ($id === (int)$_SESSION['admin_id']) {
            throw new Exception(
                "You cannot delete the administrator account currently in use."
            );
        }

        $stmt = $pdo->prepare(
            "SELECT image FROM admins WHERE id = ?"
        );

        $stmt->execute([$id]);

        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin) {
            throw new Exception("Administrator not found.");
        }

        $stmt = $pdo->prepare(
            "DELETE FROM admins WHERE id = ?"
        );

        $stmt->execute([$id]);

        deleteAdminPicture($admin['image'], $uploadDir);

        respond(true, "Administrator removed successfully.");

    } catch (Exception $e) {

        respond(false, $e->getMessage());
    }
}

/* =========================================
   FETCH ADMIN FOR EDITING
========================================= */
$editAdmin = null;

if (isset($_GET['edit'])) {

    $id = (int)$_GET['edit'];

    $stmt = $pdo->prepare(
        "SELECT * FROM admins WHERE id = ?"
    );

    $stmt->execute([$id]);

    $editAdmin = $stmt->fetch(PDO::FETCH_ASSOC);
}

/* =========================================
   FETCH ALL ADMINISTRATORS
========================================= */
$stmt = $pdo->query("
    SELECT id, username, position, image
    FROM admins
    ORDER BY id DESC
");

$admins = $stmt->fetchAll(PDO::FETCH_ASSOC);

$flash = getFlash();

/* =========================================
   HTML ESCAPING
========================================= */
function h($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Administrator Management Dashboard</title>

<link rel="icon" href="pics/favicon.png">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f3f5f3;
    color: #222;
}

/* HEADER */
header {
    background: rgb(2, 40, 2);
    color: white;
    padding: 18px 25px;
    border-bottom: 5px solid #d4af37;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    min-height: 105px;
}

header img {
    width: 75px;
    height: 75px;
    object-fit: contain;
    position: absolute;
    left: 30px;
}

header h1 {
    text-align: center;
    font-size: 25px;
}

/* MAIN CONTAINER */
.container {
    width: 94%;
    max-width: 1250px;
    margin: 30px auto;
}

/* PANELS */
.panel {
    background: white;
    border: 2px solid #d4af37;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 25px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
}

.panel h2 {
    color: #064b20;
    margin-bottom: 20px;
    border-bottom: 2px solid #222;
    padding-bottom: 12px;
    font-size: 21px;
}

/* FORM */
.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
}

.form-group {
    display: flex;
    flex-direction: column;
}

.form-group label {
    font-weight: bold;
    margin-bottom: 8px;
    color: #333;
}

.form-group input,
.form-group select {
    width: 100%;
    padding: 12px;
    border: 1px solid #aaa;
    border-radius: 6px;
    font-size: 15px;
    background: #fff;
}

.form-group input:focus,
.form-group select:focus {
    outline: none;
    border-color: #08752e;
    box-shadow: 0 0 4px rgba(8,117,46,0.3);
}

.full-width {
    grid-column: 1 / -1;
}

/* BUTTONS */
button {
    border: none;
    cursor: pointer;
    padding: 11px 20px;
    border-radius: 5px;
    font-size: 14px;
    font-weight: bold;
}

button:disabled {
    opacity: 0.65;
    cursor: not-allowed;
}

.add-btn {
    background: #08752e;
    color: white;
    border: 1px solid #d4af37;
}

.add-btn:hover {
    background: #04551f;
}

.edit-btn {
    background: #0877c9;
    color: white;
}

.delete-btn {
    background: #d62828;
    color: white;
}

.cancel-btn {
    background: #666;
    color: white;
}

/* SEARCH */
.search-box {
    width: 100%;
    padding: 12px;
    margin-bottom: 18px;
    border: 1px solid #aaa;
    border-radius: 6px;
    font-size: 15px;
}

/* TABLE */
.table-wrapper {
    overflow-x: auto;
    width: 100%;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

thead {
    background: #064b20;
    color: white;
}

th, td {
    padding: 13px 12px;
    border: 1px solid #ddd;
    text-align: center;
}

tbody tr:nth-child(even) {
    background: #f5f8f5;
}

tbody tr:hover {
    background: #edf5ed;
}

.admin-picture {
    width: 55px;
    height: 55px;
    object-fit: cover;
    border-radius: 50%;
    border: 2px solid #d4af37;
}

.action-buttons {
    display: flex;
    justify-content: center;
    gap: 8px;
}

.action-buttons a {
    text-decoration: none;
}

/* EDIT PANEL */
.edit-panel {
    background: #fffdf4;
    border: 2px solid #d4af37;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 25px;
}

.current-picture {
    width: 90px;
    height: 90px;
    object-fit: cover;
    border-radius: 50%;
    border: 3px solid #d4af37;
    margin-bottom: 10px;
}

/* =========================================
   ANIMATED POP-UP MESSAGE
========================================= */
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

    transition:
        opacity 0.5s ease,
        transform 0.5s ease;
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

/* SLIDE IN FROM RIGHT */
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

/* SLIDE OUT TO RIGHT */
.message.hide {
    opacity: 0;
    transform: translateX(100%);
}

/* RESPONSIVE */
@media(max-width: 700px) {

    header {
        padding: 15px;
        min-height: 90px;
    }

    header img {
        width: 48px;
        height: 48px;
        left: 12px;
    }

    header h1 {
        font-size: 17px;
        margin-left: 45px;
    }

    .container {
        width: 96%;
        margin: 18px auto;
    }

    .panel {
        padding: 16px;
    }

    .form-grid {
        grid-template-columns: 1fr;
    }

    .full-width {
        grid-column: auto;
    }

    .action-buttons {
        flex-direction: column;
    }
}

/* TABLETS */
@media(max-width: 900px) {

    .container {
        width: 96%;
    }

}

/* STANDARD MOBILE PHONES */
@media(max-width: 480px) {

    header {
        min-height: 82px;
        padding: 12px 8px;
    }

    header img {
        width: 43px;
        height: 43px;
        left: 9px;
    }

    header h1 {
        font-size: 16px;
        padding-left: 48px;
        padding-right: 5px;
        line-height: 1.35;
    }

    .container {
        width: 95%;
        margin: 15px auto;
    }

    .panel {
        padding: 13px;
        border-radius: 9px;
    }

    .panel h2 {
        font-size: 17px;
    }

    .form-group input,
    .form-group select,
    .search-box {
        font-size: 16px;
    }

    button {
        min-height: 44px;
        padding: 11px 14px;
    }

    .full-width button {
        width: 100%;
        margin-bottom: 7px;
    }

    .admin-picture {
        width: 48px;
        height: 48px;
    }

    th, td {
        padding: 10px 8px;
        font-size: 13px;
    }

    .message {
        top: 10px;
        right: 5%;
        width: 90%;
        min-width: unset;
        max-width: 90%;
        padding: 14px 16px;
        font-size: 14px;
    }

}

/* SMALL MOBILE PHONES */
@media(max-width: 375px) {

    header {
        min-height: 76px;
        padding: 10px 5px;
    }

    header img {
        width: 37px;
        height: 37px;
        left: 7px;
    }

    header h1 {
        font-size: 14px;
        padding-left: 42px;
        padding-right: 3px;
    }

    .container {
        width: 96%;
        margin: 12px auto;
    }

    .panel {
        padding: 11px;
    }

    .panel h2 {
        font-size: 16px;
    }

    .form-group label {
        font-size: 13px;
    }

    button {
        font-size: 13px;
    }

    .admin-picture {
        width: 43px;
        height: 43px;
    }

}

/* VERY SMALL SCREENS */
@media(max-width: 320px) {

    header h1 {
        font-size: 13px;
    }

    .panel {
        padding: 9px;
    }

    .container {
        width: 97%;
    }

}

/* MOBILE LANDSCAPE */
@media(max-height: 500px) and (orientation: landscape) {

    header {
        min-height: 75px;
        padding: 10px;
    }

    header img {
        width: 48px;
        height: 48px;
    }

    header h1 {
        font-size: 19px;
    }

    .container {
        margin-top: 15px;
    }

}

</style>

</head>

<body>

<header>

    <img src="pics/ec.png" alt="Electoral Commission Logo">

    <h1>Administrator Management Dashboard</h1>

</header>

<div class="container">

    <?php if ($flash): ?>

        <div class="message <?= h($flash['type']) ?>" id="flashMessage">

            <?= h($flash['message']) ?>

        </div>

    <?php endif; ?>


    <!-- ADD ADMINISTRATOR -->

    <?php if (!$editAdmin): ?>

    <section class="panel">

        <h2>Add Administrator</h2>

        <form method="POST" enctype="multipart/form-data" data-ajax="true">

            <div class="form-grid">

                <div class="form-group">

                    <label>Administrator Name</label>

                    <input
                        type="text"
                        name="admin_name"
                        placeholder="Enter administrator name"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Position</label>

                    <select name="position" required>

                        <option value="">Select Position</option>
                        <option value="Administrator">Administrator</option>
                        <option value="EC Official">EC Official</option>
                        <option value="System Administrator">System Administrator</option>

                    </select>

                </div>

                <div class="form-group">

                    <label>Picture</label>

                    <input
                        type="file"
                        name="picture"
                        accept=".jpg,.jpeg,.png,.gif,.webp"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Login Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Enter login password"
                        minlength="8"
                        required
                    >

                </div>

                <div class="full-width">

                    <button
                        type="submit"
                        name="add_admin"
                        value="1"
                        class="add-btn">

                        Add Administrator

                    </button>

                </div>

            </div>

        </form>

    </section>

    <?php endif; ?>


    <!-- EDIT ADMINISTRATOR -->

    <?php if ($editAdmin): ?>

    <section class="edit-panel">

        <h2 style="color:#064b20; margin-bottom:20px;">

            Edit Administrator

        </h2>

        <form method="POST" enctype="multipart/form-data" data-ajax="true">

            <input
                type="hidden"
                name="admin_id"
                value="<?= (int)$editAdmin['id'] ?>"
            >

            <div class="form-grid">

                <div class="form-group">

                    <label>Administrator Name</label>

                    <input
                        type="text"
                        name="admin_name"
                        value="<?= h($editAdmin['username']) ?>"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Position</label>

                    <select name="position" required>

                        <option value="Administrator"
                            <?= $editAdmin['position'] === 'Administrator' ? 'selected' : '' ?>>

                            Administrator

                        </option>

                        <option value="EC Official"
                            <?= $editAdmin['position'] === 'EC Official' ? 'selected' : '' ?>>

                            EC Official

                        </option>

                        <option value="System Administrator"
                            <?= $editAdmin['position'] === 'System Administrator' ? 'selected' : '' ?>>

                            System Administrator

                        </option>

                    </select>

                </div>

                <div class="form-group">

                    <label>Current Picture</label>

                    <?php if (!empty($editAdmin['image'])): ?>

                        <img
                            src="uploads/<?= h(basename($editAdmin['image'])) ?>"
                            class="current-picture"
                            alt="Administrator picture"
                        >

                    <?php else: ?>

                        <p>No picture uploaded.</p>

                    <?php endif; ?>

                    <input
                        type="file"
                        name="picture"
                        accept=".jpg,.jpeg,.png,.gif,.webp"
                    >

                </div>

                <div class="form-group">

                    <label>New Password (Optional)</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Leave blank to keep current password"
                        minlength="8"
                    >

                </div>

                <div class="full-width">

                    <button
                        type="submit"
                        name="update_admin"
                        value="1"
                        class="add-btn">

                        Update Administrator

                    </button>

                    <button
                        type="button"
                        class="cancel-btn"
                        onclick="window.location.href='admin_Officials.php'">

                        Cancel

                    </button>

                </div>

            </div>

        </form>

    </section>

    <?php endif; ?>


    <!-- ADMINISTRATOR REGISTER -->

    <section class="panel">

        <h2>Administrator Register</h2>

        <input
            type="text"
            id="searchInput"
            class="search-box"
            placeholder="Search administrator name or position..."
        >

        <div class="table-wrapper">

            <table id="adminTable">

                <thead>

                    <tr>
                        <th>Picture</th>
                        <th>Administrator Name</th>
                        <th>Position</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (count($admins) > 0): ?>

                    <?php foreach ($admins as $admin): ?>

                    <tr>

                        <td>

                            <?php if (!empty($admin['image'])): ?>

                                <img
                                    src="uploads/<?= h(basename($admin['image'])) ?>"
                                    class="admin-picture"
                                    alt="Administrator picture"
                                >

                            <?php else: ?>

                                <span>No Picture</span>

                            <?php endif; ?>

                        </td>

                        <td><?= h($admin['username']) ?></td>

                        <td><?= h($admin['position']) ?></td>

                        <td>

                            <div class="action-buttons">

                                <a href="?edit=<?= (int)$admin['id'] ?>">

                                    <button type="button" class="edit-btn">

                                        Edit

                                    </button>

                                </a>

                                <form
                                    method="POST"
                                    data-ajax="true"
                                    onsubmit="return confirm('Are you sure you want to remove this administrator?');">

                                    <input
                                        type="hidden"
                                        name="admin_id"
                                        value="<?= (int)$admin['id'] ?>"
                                    >

                                    <button
                                        type="submit"
                                        name="delete_admin"
                                        value="1"
                                        class="delete-btn">

                                        Delete

                                    </button>

                                </form>

                            </div>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>

                        <td colspan="4">No administrators found.</td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>


<script>

/* =========================================
   DISPLAY POP-UP MESSAGE
========================================= */
function showPopupMessage(message, type = "success") {

    // Remove any previous notification.
    const oldMessage = document.getElementById("flashMessage");

    if (oldMessage) {
        oldMessage.remove();
    }

    const popup = document.createElement("div");

    popup.id = "flashMessage";
    popup.className = "message " + type;
    popup.textContent = message;

    document.body.appendChild(popup);

    // Slide out after 3 seconds.
    setTimeout(() => {

        popup.classList.add("hide");

        setTimeout(() => {

            popup.remove();

        }, 500);

    }, 3000);
}


/* =========================================
   AJAX FORM SUBMISSION
========================================= */
document.querySelectorAll('form[data-ajax="true"]').forEach(form => {

    form.addEventListener('submit', async function(e) {

        e.preventDefault();

        const submitButton = e.submitter;
        const formData = new FormData(form);

        if (submitButton && submitButton.name) {

            formData.append(
                submitButton.name,
                submitButton.value
            );

        }

        const originalText = submitButton
            ? submitButton.textContent
            : "";

        if (submitButton) {

            submitButton.disabled = true;
            submitButton.textContent = "Processing...";

        }

        try {

            const response = await fetch("admin_Officials.php", {

                method: "POST",

                body: formData,

                headers: {
                    "X-Requested-With": "XMLHttpRequest"
                }

            });

            if (!response.ok) {
                throw new Error("Server response error.");
            }

            const result = await response.json();

            if (result.success) {

                // Reload to display the saved success notification.
                window.location.href = "admin_Officials.php";

            } else {

                // Display errors using the same animated pop-up.
                showPopupMessage(result.message, "error");

                if (submitButton) {

                    submitButton.disabled = false;
                    submitButton.textContent = originalText;

                }

            }

        } catch (error) {

            showPopupMessage(
                "An error occurred. Please try again.",
                "error"
            );

            if (submitButton) {

                submitButton.disabled = false;
                submitButton.textContent = originalText;

            }

        }

    });

});


/* =========================================
   LIVE SEARCH
========================================= */
const searchInput = document.getElementById("searchInput");

if (searchInput) {

    searchInput.addEventListener("input", function() {

        const search = this.value.toLowerCase();

        document.querySelectorAll("#adminTable tbody tr").forEach(row => {

            row.style.display =
                row.textContent.toLowerCase().includes(search)
                ? ""
                : "none";

        });

    });

}


/* =========================================
   AUTO-HIDE FLASH MESSAGE
========================================= */
const flashMessage = document.getElementById("flashMessage");

if (flashMessage) {

    setTimeout(() => {

        flashMessage.classList.add("hide");

        setTimeout(() => {

            flashMessage.remove();

        }, 500);

    }, 3000);

}

</script>

</body>
</html>
