<?php

/*
|--------------------------------------------------------------------------
| SESSION
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/config.php";



/*
|--------------------------------------------------------------------------
| AJAX DETECTION
|--------------------------------------------------------------------------
*/

function isAjaxRequest()
{
    return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
}


/*
|--------------------------------------------------------------------------
| JSON RESPONSE
|--------------------------------------------------------------------------
*/

function jsonResponse($success, $message, $extra = [])
{
    /*
     * Clear accidental output such as PHP warnings/notices.
     * This prevents invalid JSON responses.
     */

    if (ob_get_level() > 0) {
        ob_clean();
    }

    header('Content-Type: application/json; charset=UTF-8');

    http_response_code(
        $success ? 200 : 400
    );

    $response = [
        'success' => (bool)$success,
        'message' => (string)$message
    ];

    if (is_array($extra)) {
        $response = array_merge(
            $response,
            $extra
        );
    }

    echo json_encode(
        $response,
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| NORMAL REDIRECT RESPONSE
|--------------------------------------------------------------------------
*/

function normalResponse($message, $type = 'success')
{
    $_SESSION['admin_message'] = $message;
    $_SESSION['admin_message_type'] = $type;

    header("Location: index.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| UPLOAD IMAGE
|--------------------------------------------------------------------------
*/

function uploadAdminImage($file)
{
    global $adminUploadDir;

    if (!isset($file)) {
        throw new Exception(
            "Please select an image."
        );
    }


    if (
        !isset($file['error']) ||
        $file['error'] === UPLOAD_ERR_NO_FILE
    ) {

        throw new Exception(
            "Please select an image."
        );
    }


    if ($file['error'] !== UPLOAD_ERR_OK) {

        throw new Exception(
            "There was an error uploading the image."
        );
    }


    /*
     * Maximum 5 MB
     */

    if (
        !isset($file['size']) ||
        $file['size'] > 5 * 1024 * 1024
    ) {

        throw new Exception(
            "Image must not exceed 5MB."
        );
    }


    /*
     * Validate temporary file
     */

    if (
        empty($file['tmp_name']) ||
        !is_uploaded_file($file['tmp_name'])
    ) {

        throw new Exception(
            "Invalid uploaded image."
        );
    }


    /*
     * Validate MIME type
     */

    $allowedTypes = [

        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp'

    ];


    if (!function_exists('finfo_open')) {

        throw new Exception(
            "PHP Fileinfo extension is required for image uploads."
        );
    }


    $finfo = finfo_open(
        FILEINFO_MIME_TYPE
    );


    if (!$finfo) {

        throw new Exception(
            "Unable to validate uploaded image."
        );
    }


    $mime = finfo_file(
        $finfo,
        $file['tmp_name']
    );


    finfo_close($finfo);


    if (!isset($allowedTypes[$mime])) {

        throw new Exception(
            "Only JPG, PNG, GIF and WEBP images are allowed."
        );
    }


    /*
     * Generate safe filename
     */

    try {

        $random = bin2hex(
            random_bytes(12)
        );

    } catch (Exception $e) {

        $random = uniqid();
    }


    $filename =
        "admin_" .
        date("Ymd_His") .
        "_" .
        $random .
        "." .
        $allowedTypes[$mime];


    $destination =
        $adminUploadDir .
        $filename;


    if (
        !move_uploaded_file(
            $file['tmp_name'],
            $destination
        )
    ) {

        throw new Exception(
            "Unable to save uploaded image."
        );
    }


    return $filename;
}


/*
|--------------------------------------------------------------------------
| DELETE ADMIN IMAGE
|--------------------------------------------------------------------------
*/

function deleteAdminImage($filename)
{
    global $adminUploadDir;

    if (empty($filename)) {
        return;
    }


    /*
     * Only use the basename so a database value
     * cannot escape the uploads directory.
     */

    $filename = basename($filename);


    $file =
        $adminUploadDir .
        $filename;


    if (is_file($file)) {

        @unlink($file);
    }
}


/*
|--------------------------------------------------------------------------
| VALIDATE PASSWORD
|--------------------------------------------------------------------------
*/

function validatePassword($password)
{
    if (strlen($password) < 6) {

        throw new Exception(
            "Password must be at least 6 characters."
        );
    }
}


/*
|--------------------------------------------------------------------------
| START OUTPUT BUFFER
|--------------------------------------------------------------------------
|
| This is important for AJAX JSON responses.
|
*/

ob_start();


/*
|--------------------------------------------------------------------------
| POST REQUESTS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {


    /*
    |--------------------------------------------------------------------------
    | ADD ADMIN
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['add_admin'])) {

        $uploadedImage = null;


        try {

            $username =
                trim(
                    $_POST['username'] ?? ''
                );


            $position =
                trim(
                    $_POST['position'] ?? ''
                );


            $password =
                $_POST['password'] ?? '';


            if (
                $username === '' ||
                $position === '' ||
                $password === ''
            ) {

                throw new Exception(
                    "Please fill in all required fields."
                );
            }


            validatePassword(
                $password
            );


            /*
             * Check username
             */

            $check = $pdo->prepare(
                "SELECT id
                 FROM admins
                 WHERE username = ?
                 LIMIT 1"
            );


            $check->execute([
                $username
            ]);


            if ($check->fetch()) {

                throw new Exception(
                    "That administrator username already exists."
                );
            }


            /*
             * Upload image
             */

            $uploadedImage =
                uploadAdminImage(
                    $_FILES['image'] ?? null
                );


            /*
             * Hash password
             */

            $hashedPassword =
                password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );


            /*
             * Insert
             */

            $stmt = $pdo->prepare(
                "INSERT INTO admins
                (
                    username,
                    image,
                    position,
                    password,
                    login_time,
                    failed_attempts,
                    locked_until,
                    face_descriptor
                )
                VALUES
                (
                    :username,
                    :image,
                    :position,
                    :password,
                    :login_time,
                    0,
                    NULL,
                    NULL
                )"
            );


            $stmt->execute([

                ':username' =>
                    $username,

                ':image' =>
                    $uploadedImage,

                ':position' =>
                    $position,

                ':password' =>
                    $hashedPassword,

                ':login_time' =>
                    date("Y-m-d H:i:s")

            ]);


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "Administrator added successfully."
                );
            }


            normalResponse(
                "Administrator added successfully.",
                "success"
            );


        } catch (Throwable $e) {

            /*
             * If database insert fails after image upload,
             * remove the uploaded image.
             */

            if ($uploadedImage !== null) {

                deleteAdminImage(
                    $uploadedImage
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE ADMIN
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['update_admin'])) {

        $newImage = null;


        try {

            $id =
                (int)(
                    $_POST['edit_id'] ?? 0
                );


            $username =
                trim(
                    $_POST['edit_username'] ?? ''
                );


            $position =
                trim(
                    $_POST['edit_position'] ?? ''
                );


            $newPassword =
                $_POST['edit_password'] ?? '';


            if (
                $id <= 0 ||
                $username === '' ||
                $position === ''
            ) {

                throw new Exception(
                    "Username and position are required."
                );
            }


            if ($newPassword !== '') {

                validatePassword(
                    $newPassword
                );
            }


            /*
             * Get current administrator
             */

            $stmt = $pdo->prepare(
                "SELECT *
                 FROM admins
                 WHERE id = ?
                 LIMIT 1"
            );


            $stmt->execute([
                $id
            ]);


            $admin =
                $stmt->fetch();


            if (!$admin) {

                throw new Exception(
                    "Administrator not found."
                );
            }


            /*
             * Check duplicate username
             */

            $check = $pdo->prepare(
                "SELECT id
                 FROM admins
                 WHERE username = ?
                 AND id != ?
                 LIMIT 1"
            );


            $check->execute([

                $username,
                $id

            ]);


            if ($check->fetch()) {

                throw new Exception(
                    "That administrator username is already being used."
                );
            }


            /*
             * Existing image
             */

            $image =
                $admin['image'] ?? null;


            /*
             * New image
             */

            $hasNewImage =
                isset($_FILES['edit_image']) &&
                isset($_FILES['edit_image']['error']) &&
                $_FILES['edit_image']['error'] !== UPLOAD_ERR_NO_FILE;


            if ($hasNewImage) {

                $newImage =
                    uploadAdminImage(
                        $_FILES['edit_image']
                    );


                $image =
                    $newImage;
            }


            /*
             * Start transaction
             */

            $pdo->beginTransaction();


            /*
             * Update basic information
             *
             * Face-related fields are intentionally
             * not modified.
             */

            $update = $pdo->prepare(
                "UPDATE admins
                 SET
                    username = :username,
                    image = :image,
                    position = :position
                 WHERE id = :id"
            );


            $update->execute([

                ':username' =>
                    $username,

                ':image' =>
                    $image,

                ':position' =>
                    $position,

                ':id' =>
                    $id

            ]);


            /*
             * Password update
             */

            if ($newPassword !== '') {

                $hashedPassword =
                    password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );


                $passwordUpdate =
                    $pdo->prepare(
                        "UPDATE admins
                         SET password = ?
                         WHERE id = ?"
                    );


                $passwordUpdate->execute([

                    $hashedPassword,
                    $id

                ]);
            }


            /*
             * Commit
             */

            $pdo->commit();


            /*
             * Delete old image only after
             * successful database update.
             */

            if (
                $newImage !== null &&
                !empty($admin['image']) &&
                $admin['image'] !== $newImage
            ) {

                deleteAdminImage(
                    $admin['image']
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "Administrator updated successfully."
                );
            }


            normalResponse(
                "Administrator updated successfully.",
                "success"
            );


        } catch (Throwable $e) {

            /*
             * Rollback database transaction
             */

            if (
                isset($pdo) &&
                $pdo->inTransaction()
            ) {

                $pdo->rollBack();
            }


            /*
             * Delete newly uploaded image
             * if update failed.
             */

            if ($newImage !== null) {

                deleteAdminImage(
                    $newImage
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE ADMIN
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['delete_admin'])) {

        try {

            $id =
                (int)(
                    $_POST['delete_id'] ?? 0
                );


            if ($id <= 0) {

                throw new Exception(
                    "Invalid administrator ID."
                );
            }


            /*
             * Get administrator
             */

            $stmt = $pdo->prepare(
                "SELECT id, image
                 FROM admins
                 WHERE id = ?
                 LIMIT 1"
            );


            $stmt->execute([
                $id
            ]);


            $admin =
                $stmt->fetch();


            if (!$admin) {

                throw new Exception(
                    "Administrator not found."
                );
            }


            /*
             * Delete database record
             */

            $delete =
                $pdo->prepare(
                    "DELETE FROM admins
                     WHERE id = ?"
                );


            $delete->execute([
                $id
            ]);


            /*
             * Delete image
             */

            if (!empty($admin['image'])) {

                deleteAdminImage(
                    $admin['image']
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "Administrator deleted successfully."
                );
            }


            normalResponse(
                "Administrator deleted successfully.",
                "success"
            );


        } catch (Throwable $e) {

            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | ADD EC OFFICIAL
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['add_official'])) {

        $uploadedImage = null;


        try {

            $username =
                trim(
                    $_POST['official_username'] ??
                    $_POST['username'] ??
                    ''
                );


            $position =
                trim(
                    $_POST['official_position'] ??
                    $_POST['position'] ??
                    'EC Official'
                );


            $password =
                $_POST['official_password'] ??
                $_POST['password'] ??
                '';


            if (
                $username === '' ||
                $position === '' ||
                $password === ''
            ) {

                throw new Exception(
                    "Please fill in all required fields."
                );
            }


            validatePassword(
                $password
            );


            /*
             * Check username
             */

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM admins
                     WHERE username = ?
                     LIMIT 1"
                );


            $check->execute([
                $username
            ]);


            if ($check->fetch()) {

                throw new Exception(
                    "That username already exists."
                );
            }


            /*
             * Upload official image
             */

            $uploadedImage =
                uploadAdminImage(
                    $_FILES['official_image'] ??
                    $_FILES['image'] ??
                    null
                );


            /*
             * Password
             */

            $hashedPassword =
                password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );


            /*
             * Insert official
             */

            $stmt =
                $pdo->prepare(
                    "INSERT INTO admins
                    (
                        username,
                        image,
                        position,
                        password,
                        login_time,
                        failed_attempts,
                        locked_until,
                        face_descriptor
                    )
                    VALUES
                    (
                        :username,
                        :image,
                        :position,
                        :password,
                        :login_time,
                        0,
                        NULL,
                        NULL
                    )"
                );


            $stmt->execute([

                ':username' =>
                    $username,

                ':image' =>
                    $uploadedImage,

                ':position' =>
                    $position,

                ':password' =>
                    $hashedPassword,

                ':login_time' =>
                    date("Y-m-d H:i:s")

            ]);


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "EC Official added successfully."
                );
            }


            normalResponse(
                "EC Official added successfully.",
                "success"
            );


        } catch (Throwable $e) {

            if ($uploadedImage !== null) {

                deleteAdminImage(
                    $uploadedImage
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | DELETE EC OFFICIAL
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['delete_official'])) {

        try {

            $id =
                (int)(
                    $_POST['delete_id'] ?? 0
                );


            if ($id <= 0) {

                throw new Exception(
                    "Invalid EC Official ID."
                );
            }


            $stmt =
                $pdo->prepare(
                    "SELECT id, image
                     FROM admins
                     WHERE id = ?
                     LIMIT 1"
                );


            $stmt->execute([
                $id
            ]);


            $official =
                $stmt->fetch();


            if (!$official) {

                throw new Exception(
                    "EC Official not found."
                );
            }


            $delete =
                $pdo->prepare(
                    "DELETE FROM admins
                     WHERE id = ?"
                );


            $delete->execute([
                $id
            ]);


            if (!empty($official['image'])) {

                deleteAdminImage(
                    $official['image']
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "EC Official deleted successfully."
                );
            }


            normalResponse(
                "EC Official deleted successfully.",
                "success"
            );


        } catch (Throwable $e) {

            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }


    /*
    |--------------------------------------------------------------------------
    | UPDATE EC OFFICIAL
    |--------------------------------------------------------------------------
    */

    if (isset($_POST['update_official'])) {

        /*
         * Treat EC Official editing the same way as
         * administrator editing.
         */

        $_POST['update_admin'] = 1;


        /*
         * Reuse the administrator update logic.
         *
         * However, because execution reaches the earlier
         * update_admin block only before this block,
         * we process it separately here.
         */

        $newImage = null;


        try {

            $id =
                (int)(
                    $_POST['edit_id'] ?? 0
                );


            $username =
                trim(
                    $_POST['edit_username'] ?? ''
                );


            $position =
                trim(
                    $_POST['edit_position'] ?? ''
                );


            $newPassword =
                $_POST['edit_password'] ?? '';


            if (
                $id <= 0 ||
                $username === '' ||
                $position === ''
            ) {

                throw new Exception(
                    "Username and position are required."
                );
            }


            if ($newPassword !== '') {

                validatePassword(
                    $newPassword
                );
            }


            $stmt =
                $pdo->prepare(
                    "SELECT *
                     FROM admins
                     WHERE id = ?
                     LIMIT 1"
                );


            $stmt->execute([
                $id
            ]);


            $official =
                $stmt->fetch();


            if (!$official) {

                throw new Exception(
                    "EC Official not found."
                );
            }


            /*
             * Duplicate username
             */

            $check =
                $pdo->prepare(
                    "SELECT id
                     FROM admins
                     WHERE username = ?
                     AND id != ?
                     LIMIT 1"
                );


            $check->execute([

                $username,
                $id

            ]);


            if ($check->fetch()) {

                throw new Exception(
                    "That username is already being used."
                );
            }


            $image =
                $official['image'] ?? null;


            /*
             * New image
             */

            $hasNewImage =
                isset($_FILES['edit_image']) &&
                isset($_FILES['edit_image']['error']) &&
                $_FILES['edit_image']['error'] !== UPLOAD_ERR_NO_FILE;


            if ($hasNewImage) {

                $newImage =
                    uploadAdminImage(
                        $_FILES['edit_image']
                    );


                $image =
                    $newImage;
            }


            $pdo->beginTransaction();


            $update =
                $pdo->prepare(
                    "UPDATE admins
                     SET
                        username = ?,
                        image = ?,
                        position = ?
                     WHERE id = ?"
                );


            $update->execute([

                $username,
                $image,
                $position,
                $id

            ]);


            if ($newPassword !== '') {

                $hashedPassword =
                    password_hash(
                        $newPassword,
                        PASSWORD_DEFAULT
                    );


                $passwordUpdate =
                    $pdo->prepare(
                        "UPDATE admins
                         SET password = ?
                         WHERE id = ?"
                    );


                $passwordUpdate->execute([

                    $hashedPassword,
                    $id

                ]);
            }


            $pdo->commit();


            if (
                $newImage !== null &&
                !empty($official['image']) &&
                $official['image'] !== $newImage
            ) {

                deleteAdminImage(
                    $official['image']
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    true,
                    "EC Official updated successfully."
                );
            }


            normalResponse(
                "EC Official updated successfully.",
                "success"
            );


        } catch (Throwable $e) {

            if (
                isset($pdo) &&
                $pdo->inTransaction()
            ) {

                $pdo->rollBack();
            }


            if ($newImage !== null) {

                deleteAdminImage(
                    $newImage
                );
            }


            if (isAjaxRequest()) {

                jsonResponse(
                    false,
                    $e->getMessage()
                );
            }


            normalResponse(
                $e->getMessage(),
                "error"
            );
        }
    }
}


/*
|--------------------------------------------------------------------------
| FLASH MESSAGE
|--------------------------------------------------------------------------
*/

$flashMessage =
    $_SESSION['admin_message'] ?? '';


$flashType =
    $_SESSION['admin_message_type'] ?? '';


unset(
    $_SESSION['admin_message']
);


unset(
    $_SESSION['admin_message_type']
);


/*
|--------------------------------------------------------------------------
| END PHP
|--------------------------------------------------------------------------
*/

if (ob_get_level() > 0) {
    ob_end_flush();
}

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

    <link
        rel="icon"
        type="image/png"
        href="pics/favicon.png"
    >

    <style>

        * {
            box-sizing: border-box;
        }


        html,
        body {
            margin: 0;
            padding: 0;
            min-height: 100%;
        }


        body {
            font-family: Arial, "Segoe UI", sans-serif;
            background: rgb(2, 50, 2);
            color: white;
        }


        header {
            padding: 15px;
            display: flex;
            align-items: center;
            border-bottom: 3px solid gold;
            background: rgb(2, 50, 2);
        }


        header img {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 3px solid gold;
            object-fit: cover;
        }


        .odasco_title {
            flex: 1;
            text-align: center;
            font-size: 2.2rem;
            font-weight: bold;
            letter-spacing: 1px;
        }


        .navigation {
            display: flex;
            justify-content: center;
            gap: 10px;
            padding: 12px;
            background: #013101;
            border-bottom: 2px solid gold;
        }


        .navigation button {
            background: #024b02;
            color: white;
            padding: 11px 25px;
            border: 1px solid gold;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            font-size: 15px;
            transition: .2s;
        }


        .navigation button:hover {
            background: gold;
            color: #013101;
        }


        .navigation button.active {
            background: gold;
            color: #013101;
        }


        #content {
            padding: 15px;
            min-height: calc(100vh - 145px);
        }


        .loading {
            text-align: center;
            padding: 80px 20px;
            font-size: 20px;
        }


        .page-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            border: 2px solid #ef4444;
        }


        @media(max-width:600px) {

            header img {
                width: 50px;
                height: 50px;
            }


            .odasco_title {
                font-size: 1.3rem;
            }


            .navigation {
                flex-direction: column;
            }


            .navigation button {
                width: 100%;
            }


            #content {
                padding: 8px;
            }

        }

    </style>

</head>


<body>


<header>

    <img
        src="pics/ec.png"
        alt="EC Logo"
    >


    <div class="odasco_title">
        ODASCO Voting System
    </div>

</header>


<div class="navigation">

    <button
        id="dashboardBtn"
        type="button"
        onclick="loadPage('ui.php', this)"
    >
        Dashboard
    </button>


    <button
        id="officialsBtn"
        type="button"
        onclick="loadPage('ec_Officials.php', this)"
    >
        EC Officials
    </button>

</div>


<div id="content">

    <div class="loading">
        Loading Dashboard...
    </div>

</div>


<script>

let currentPage = "ui.php";


/*
|--------------------------------------------------------------------------
| SHOW MESSAGE
|--------------------------------------------------------------------------
*/

function showMessage(message, success = true)
{
    const oldToast =
        document.getElementById(
            "globalToast"
        );


    if (oldToast) {
        oldToast.remove();
    }


    const toast =
        document.createElement(
            "div"
        );


    toast.id =
        "globalToast";


    toast.textContent =
        message;


    toast.style.position =
        "fixed";


    toast.style.top =
        "20px";


    toast.style.right =
        "20px";


    toast.style.zIndex =
        "999999";


    toast.style.padding =
        "15px 20px";


    toast.style.borderRadius =
        "7px";


    toast.style.fontWeight =
        "bold";


    toast.style.boxShadow =
        "0 0 12px rgba(0,0,0,.4)";


    if (success) {

        toast.style.background =
            "#dcfce7";


        toast.style.color =
            "#166534";

    } else {

        toast.style.background =
            "#fee2e2";


        toast.style.color =
            "#991b1b";
    }


    document.body.appendChild(
        toast
    );


    setTimeout(function() {

        if (toast) {
            toast.remove();
        }

    }, 4000);
}


/*
|--------------------------------------------------------------------------
| RELOAD CURRENT PAGE
|--------------------------------------------------------------------------
*/

function reloadCurrentPage()
{
    const activeButton =
        document.querySelector(
            ".navigation button.active"
        );


    if (activeButton) {

        loadPage(
            currentPage,
            activeButton
        );

    } else {

        loadPage(
            "ui.php",
            document.getElementById(
                "dashboardBtn"
            )
        );
    }
}


/*
|--------------------------------------------------------------------------
| PROCESS JSON RESPONSE
|--------------------------------------------------------------------------
*/

async function processCrudResponse(response)
{
    /*
     * Read as text first.
     *
     * This is much safer than immediately calling
     * response.json(), because if PHP accidentally
     * returns HTML or a warning we can see it.
     */

    const text =
        await response.text();


    let data;


    try {

        data =
            JSON.parse(text);

    } catch (error) {

        console.error(
            "Invalid JSON response from server:",
            text
        );


        throw new Error(
            "The server returned an invalid response. Check the PHP error log."
        );
    }


    if (!response.ok) {

        throw new Error(
            data.message ||
            "The server rejected the request."
        );
    }


    return data;
}


/*
|--------------------------------------------------------------------------
| SUBMIT CRUD FORM
|--------------------------------------------------------------------------
*/

async function submitCrudForm(
    form,
    event
)
{
    if (event) {
        event.preventDefault();
    }


    try {

        const formData =
            new FormData(form);


        const response =
            await fetch(
                "index.php",
                {
                    method: "POST",
                    body: formData,
                    headers: {
                        "X-Requested-With":
                            "XMLHttpRequest",
                        "Accept":
                            "application/json"
                    },
                    credentials:
                        "same-origin"
                }
            );


        const data =
            await processCrudResponse(
                response
            );


        showMessage(
            data.message ||
            "Request completed.",
            data.success === true
        );


        if (data.success === true) {

            setTimeout(
                reloadCurrentPage,
                250
            );
        }


    } catch (error) {

        console.error(
            "CRUD error:",
            error
        );


        showMessage(
            error.message ||
            "An error occurred while processing the request.",
            false
        );
    }


    return false;
}


/*
|--------------------------------------------------------------------------
| DELETE CRUD FORM
|--------------------------------------------------------------------------
*/

async function deleteCrudForm(
    form,
    event
)
{
    if (event) {
        event.preventDefault();
    }


    if (
        !confirm(
            "Are you sure you want to delete this record?"
        )
    ) {

        return false;
    }


    try {

        const formData =
            new FormData(form);


        const response =
            await fetch(
                "index.php",
                {
                    method: "POST",
                    body: formData,
                    headers: {
                        "X-Requested-With":
                            "XMLHttpRequest",
                        "Accept":
                            "application/json"
                    },
                    credentials:
                        "same-origin"
                }
            );


        const data =
            await processCrudResponse(
                response
            );


        showMessage(
            data.message ||
            "Record deleted.",
            data.success === true
        );


        if (data.success === true) {

            setTimeout(
                reloadCurrentPage,
                250
            );
        }


    } catch (error) {

        console.error(
            "Delete error:",
            error
        );


        showMessage(
            error.message ||
            "An error occurred while deleting the record.",
            false
        );
    }


    return false;
}


/*
|--------------------------------------------------------------------------
| LOAD PAGE
|--------------------------------------------------------------------------
*/

function loadPage(
    page,
    clickedButton
)
{
    currentPage =
        page;


    const content =
        document.getElementById(
            "content"
        );


    document
        .querySelectorAll(
            ".navigation button"
        )
        .forEach(
            function(button) {

                button.classList.remove(
                    "active"
                );

            }
        );


    if (clickedButton) {

        clickedButton.classList.add(
            "active"
        );
    }


    content.innerHTML = `
        <div class="loading">
            Loading...
        </div>
    `;


    fetch(
        page,
        {
            method: "GET",
            headers: {
                "X-Requested-With":
                    "XMLHttpRequest"
            },
            credentials:
                "same-origin"
        }
    )
    .then(
        async function(response) {

            const text =
                await response.text();


            if (!response.ok) {

                throw new Error(
                    "Unable to load " +
                    page +
                    " (" +
                    response.status +
                    ")"
                );
            }


            /*
             * If the page accidentally returns a PHP error,
             * show useful information in console.
             */

            if (
                text.includes(
                    "<b>Warning</b>"
                ) ||
                text.includes(
                    "<b>Fatal error</b>"
                )
            ) {

                console.error(
                    "PHP error returned by " +
                    page +
                    ":",
                    text
                );


                throw new Error(
                    "PHP error occurred while loading " +
                    page +
                    ". Check the PHP error log."
                );
            }


            return text;
        }
    )
    .then(
        function(html) {

            content.innerHTML =
                html;


            executeScripts(
                content
            );
        }
    )
    .catch(
        function(error) {

            console.error(
                error
            );


            content.innerHTML = `
                <div class="page-error">
                    <h3>Error Loading Page</h3>
                    <p>${escapeHtml(error.message)}</p>
                </div>
            `;
        }
    );
}


/*
|--------------------------------------------------------------------------
| EXECUTE SCRIPTS FROM LOADED PAGE
|--------------------------------------------------------------------------
*/

function executeScripts(
    container
)
{
    const scripts =
        container.querySelectorAll(
            "script"
        );


    scripts.forEach(
        function(oldScript) {

            const newScript =
                document.createElement(
                    "script"
                );


            Array.from(
                oldScript.attributes
            ).forEach(
                function(attribute) {

                    newScript.setAttribute(
                        attribute.name,
                        attribute.value
                    );

                }
            );


            newScript.textContent =
                oldScript.textContent;


            oldScript
                .parentNode
                .replaceChild(
                    newScript,
                    oldScript
                );
        }
    );
}


/*
|--------------------------------------------------------------------------
| ESCAPE HTML
|--------------------------------------------------------------------------
*/

function escapeHtml(
    value
)
{
    const div =
        document.createElement(
            "div"
        );


    div.textContent =
        value;


    return div.innerHTML;
}


/*
|--------------------------------------------------------------------------
| INITIAL LOAD
|--------------------------------------------------------------------------
*/

document.addEventListener(
    "DOMContentLoaded",
    function() {

        loadPage(
            "ui.php",
            document.getElementById(
                "dashboardBtn"
            )
        );

    }
);

</script>


</body>

</html>
