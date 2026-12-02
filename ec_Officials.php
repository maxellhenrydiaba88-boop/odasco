<?php

/*
|--------------------------------------------------------------------------
| ADMINISTRATOR MANAGEMENT
|--------------------------------------------------------------------------
| 
| This file is designed to be loaded inside the EC Officials dashboard.
|
| IMPORTANT:
| - Do NOT redirect with header("Location: ...")
| - Add/Edit use submitCrudForm()
| - Delete uses deleteCrudForm()
| - Images are stored in uploads/admins/
|
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| DATABASE
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/config.php";


/*
|--------------------------------------------------------------------------
| ADMIN IMAGE UPLOAD DIRECTORY
|--------------------------------------------------------------------------
*/

$adminUploadDir = __DIR__ . "/uploads/admins";

if (!is_dir($adminUploadDir)) {

    mkdir(
        $adminUploadDir,
        0777,
        true
    );

}


/*
|--------------------------------------------------------------------------
| ALLOWED IMAGE TYPES
|--------------------------------------------------------------------------
*/

$allowedAdminImageExtensions = [
    'jpg',
    'jpeg',
    'png',
    'gif',
    'webp'
];


/*
|--------------------------------------------------------------------------
| PROCESS ADD ADMINISTRATOR
|--------------------------------------------------------------------------
*/

if (isset($_POST['add_admin'])) {

    try {

        $username =
            clean_input(
                $_POST['username'] ?? ''
            );


        $position =
            clean_input(
                $_POST['position'] ?? ''
            );


        $password =
            $_POST['password'] ?? '';


        /*
        |--------------------------------------------------------------------------
        | VALIDATE BASIC INFORMATION
        |--------------------------------------------------------------------------
        */

        if (
            $username === '' ||
            $position === '' ||
            $password === ''
        ) {

            throw new Exception(
                "Please complete all required administrator fields."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | CHECK USERNAME
        |--------------------------------------------------------------------------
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
                "That administrator username already exists."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | IMAGE
        |--------------------------------------------------------------------------
        */

        $image = "";


        if (
            isset($_FILES['image']) &&
            !empty($_FILES['image']['name']) &&
            $_FILES['image']['error'] === UPLOAD_ERR_OK
        ) {

            $originalName =
                $_FILES['image']['name'];


            $extension =
                strtolower(
                    pathinfo(
                        $originalName,
                        PATHINFO_EXTENSION
                    )
                );


            /*
            | Validate extension
            */

            if (
                !in_array(
                    $extension,
                    $allowedAdminImageExtensions,
                    true
                )
            ) {

                throw new Exception(
                    "Only JPG, JPEG, PNG, GIF and WEBP images are allowed."
                );

            }


            /*
            | Validate actual MIME type
            */

            $imageInfo =
                @getimagesize(
                    $_FILES['image']['tmp_name']
                );


            if ($imageInfo === false) {

                throw new Exception(
                    "The selected file is not a valid image."
                );

            }


            /*
            | Generate unique filename
            */

            $image =
                uniqid(
                    "admin_",
                    true
                ) .
                "." .
                $extension;


            /*
            | Full server path
            */

            $destination =
                $adminUploadDir .
                DIRECTORY_SEPARATOR .
                $image;


            /*
            | Save image
            */

            if (
                !move_uploaded_file(
                    $_FILES['image']['tmp_name'],
                    $destination
                )
            ) {

                throw new Exception(
                    "Unable to save the administrator image."
                );

            }

        } else {

            throw new Exception(
                "Please select an administrator picture."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | PASSWORD
        |--------------------------------------------------------------------------
        */

        $passwordHash =
            password_hash(
                $password,
                PASSWORD_DEFAULT
            );


        /*
        |--------------------------------------------------------------------------
        | INSERT ADMIN
        |--------------------------------------------------------------------------
        */

        $stmt =
            $pdo->prepare(
                "INSERT INTO admins
                (
                    username,
                    password,
                    image,
                    position,
                    failed_attempts
                )
                VALUES
                (
                    ?,
                    ?,
                    ?,
                    ?,
                    0
                )"
            );


        $stmt->execute([
            $username,
            $passwordHash,
            $image,
            $position
        ]);


        /*
        |--------------------------------------------------------------------------
        | SUCCESS MESSAGE
        |--------------------------------------------------------------------------
        */

        $_SESSION['msg'] =
            "Administrator added successfully!";


    } catch (Throwable $e) {

        $_SESSION['msg'] =
            $e->getMessage();

    }

}


/*
|--------------------------------------------------------------------------
| PROCESS DELETE ADMINISTRATOR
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
        |--------------------------------------------------------------------------
        | GET EXISTING ADMINISTRATOR
        |--------------------------------------------------------------------------
        */

        $stmt =
            $pdo->prepare(
                "SELECT image
                 FROM admins
                 WHERE id = ?
                 LIMIT 1"
            );


        $stmt->execute([
            $id
        ]);


        $old =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );


        if (!$old) {

            throw new Exception(
                "Administrator not found."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | DELETE IMAGE FILE
        |--------------------------------------------------------------------------
        */

        if (
            !empty(
                $old['image']
            )
        ) {

            $oldImage =
                basename(
                    str_replace(
                        '\\',
                        '/',
                        $old['image']
                    )
                );


            $oldImagePath =
                $adminUploadDir .
                DIRECTORY_SEPARATOR .
                $oldImage;


            if (
                is_file(
                    $oldImagePath
                )
            ) {

                @unlink(
                    $oldImagePath
                );

            }

        }


        /*
        |--------------------------------------------------------------------------
        | DELETE ADMINISTRATOR
        |--------------------------------------------------------------------------
        */

        $stmt =
            $pdo->prepare(
                "DELETE FROM admins
                 WHERE id = ?"
            );


        $stmt->execute([
            $id
        ]);


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        $_SESSION['msg'] =
            "Administrator deleted successfully!";


    } catch (Throwable $e) {

        $_SESSION['msg'] =
            $e->getMessage();

    }

}


/*
|--------------------------------------------------------------------------
| PROCESS UPDATE ADMINISTRATOR
|--------------------------------------------------------------------------
*/

if (isset($_POST['update_admin'])) {

    try {

        $id =
            (int)(
                $_POST['edit_id'] ?? 0
            );


        $username =
            clean_input(
                $_POST['edit_username'] ?? ''
            );


        $position =
            clean_input(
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
                "Please provide all required administrator information."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | GET CURRENT ADMIN
        |--------------------------------------------------------------------------
        */

        $stmt =
            $pdo->prepare(
                "SELECT image
                 FROM admins
                 WHERE id = ?
                 LIMIT 1"
            );


        $stmt->execute([
            $id
        ]);


        $old =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );


        if (!$old) {

            throw new Exception(
                "Administrator not found."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | CHECK DUPLICATE USERNAME
        |--------------------------------------------------------------------------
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
                "That administrator username already exists."
            );

        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE USERNAME + POSITION
        |--------------------------------------------------------------------------
        */

        $stmt =
            $pdo->prepare(
                "UPDATE admins
                 SET username = ?,
                     position = ?
                 WHERE id = ?"
            );


        $stmt->execute([
            $username,
            $position,
            $id
        ]);


        /*
        |--------------------------------------------------------------------------
        | UPDATE IMAGE
        |--------------------------------------------------------------------------
        */

        if (
            isset($_FILES['edit_image']) &&
            !empty($_FILES['edit_image']['name']) &&
            $_FILES['edit_image']['error'] === UPLOAD_ERR_OK
        ) {

            $extension =
                strtolower(
                    pathinfo(
                        $_FILES['edit_image']['name'],
                        PATHINFO_EXTENSION
                    )
                );


            /*
            | Validate extension
            */

            if (
                !in_array(
                    $extension,
                    $allowedAdminImageExtensions,
                    true
                )
            ) {

                throw new Exception(
                    "Only JPG, JPEG, PNG, GIF and WEBP images are allowed."
                );

            }


            /*
            | Validate actual image
            */

            $imageInfo =
                @getimagesize(
                    $_FILES['edit_image']['tmp_name']
                );


            if ($imageInfo === false) {

                throw new Exception(
                    "The selected file is not a valid image."
                );

            }


            /*
            | Generate new filename
            */

            $newImage =
                uniqid(
                    "admin_",
                    true
                ) .
                "." .
                $extension;


            $newImagePath =
                $adminUploadDir .
                DIRECTORY_SEPARATOR .
                $newImage;


            /*
            | Save new image first
            */

            if (
                !move_uploaded_file(
                    $_FILES['edit_image']['tmp_name'],
                    $newImagePath
                )
            ) {

                throw new Exception(
                    "Unable to save the new administrator image."
                );

            }


            /*
            | Delete old image
            */

            if (
                !empty(
                    $old['image']
                )
            ) {

                $oldImage =
                    basename(
                        str_replace(
                            '\\',
                            '/',
                            $old['image']
                        )
                    );


                $oldImagePath =
                    $adminUploadDir .
                    DIRECTORY_SEPARATOR .
                    $oldImage;


                if (
                    is_file(
                        $oldImagePath
                    )
                ) {

                    @unlink(
                        $oldImagePath
                    );

                }

            }


            /*
            | Update database
            */

            $stmt =
                $pdo->prepare(
                    "UPDATE admins
                     SET image = ?
                     WHERE id = ?"
                );


            $stmt->execute([
                $newImage,
                $id
            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | UPDATE PASSWORD
        |--------------------------------------------------------------------------
        */

        if (
            trim($newPassword) !== ''
        ) {

            if (
                strlen($newPassword) < 6
            ) {

                throw new Exception(
                    "Password must contain at least 6 characters."
                );

            }


            $passwordHash =
                password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );


            $stmt =
                $pdo->prepare(
                    "UPDATE admins
                     SET password = ?
                     WHERE id = ?"
                );


            $stmt->execute([
                $passwordHash,
                $id
            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | SUCCESS
        |--------------------------------------------------------------------------
        */

        $_SESSION['msg'] =
            "Administrator updated successfully!";


    } catch (Throwable $e) {

        $_SESSION['msg'] =
            $e->getMessage();

    }

}


/*
|--------------------------------------------------------------------------
| GET ALL ADMINISTRATORS
|--------------------------------------------------------------------------
*/

try {

    $stmt =
        $pdo->query(
            "SELECT
                id,
                username,
                image,
                position,
                login_time,
                failed_attempts,
                locked_until,
                face_descriptor
             FROM admins
             ORDER BY id DESC"
        );


    $admins =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );


} catch (Throwable $e) {

    $admins = [];


    $databaseError =
        "Unable to load administrators.";

}

?>


<style>

/*
|--------------------------------------------------------------------------
| GENERAL
|--------------------------------------------------------------------------
*/

* {
    box-sizing: border-box;
}


.container {
    padding: 15px;
    max-width: 1400px;
    margin: auto;
}


.card {
    background: white;
    color: black;
    padding: 18px;
    border-radius: 12px;
    border: 2px solid gold;
    margin-bottom: 20px;
}


.card h3 {
    margin-top: 0;
    color: #024b02;
}


/*
|--------------------------------------------------------------------------
| FORM
|--------------------------------------------------------------------------
*/

label {
    font-weight: bold;
    margin-top: 10px;
    display: block;
}


input,
select {
    width: 100%;
    padding: 10px;
    border-radius: 6px;
    border: 1px solid #ccc;
    margin-top: 5px;
    font-size: 1rem;
}


.form-button,
.edit-btn,
.delete-btn,
.cancel-btn {
    color: white;
    margin: 10px 5px 5px 0;
    padding: 10px 18px;
    border: none;
    border-radius: 6px;
    font-weight: bold;
    cursor: pointer;
}


.form-button {
    background: #024b02;
}


.form-button:hover {
    background: #013101;
}


.edit-btn {
    background: #2563eb;
}


.edit-btn:hover {
    background: #1d4ed8;
}


.delete-btn {
    background: #b91c1c;
}


.delete-btn:hover {
    background: #991b1b;
}


.cancel-btn {
    background: #555;
}


/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

#adminSearch {
    margin-bottom: 10px;
}


/*
|--------------------------------------------------------------------------
| TABLE
|--------------------------------------------------------------------------
*/

.table-wrapper {
    overflow-x: auto;
}


table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
    min-width: 900px;
}


th {
    background: #024b02;
    color: white;
    padding: 10px;
    font-size: 1rem;
}


td {
    padding: 8px;
    border-bottom: 1px solid #ddd;
    text-align: center;
    color: black;
    vertical-align: middle;
}


tr:hover {
    background: #f5f5f5;
}


/*
|--------------------------------------------------------------------------
| ADMIN IMAGE
|--------------------------------------------------------------------------
*/

.admin-image {
    width: 70px;
    height: 70px;
    border-radius: 10px;
    border: 2px solid green;
    object-fit: cover;
    display: block;
    margin: auto;
    background: #f3f4f6;
}


/*
|--------------------------------------------------------------------------
| NO IMAGE
|--------------------------------------------------------------------------
*/

.no-image {
    width: 70px;
    height: 70px;
    border-radius: 10px;
    border: 2px solid #aaa;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: #eee;
    color: #777;
    font-size: 12px;
    text-align: center;
}


/*
|--------------------------------------------------------------------------
| STATUS
|--------------------------------------------------------------------------
*/

.status {
    padding: 5px 10px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    display: inline-block;
}


.unlocked {
    background: #dcfce7;
    color: #166534;
}


.locked {
    background: #fee2e2;
    color: #991b1b;
}


.not-enrolled {
    background: #f3f4f6;
    color: #374151;
}


/*
|--------------------------------------------------------------------------
| ERROR
|--------------------------------------------------------------------------
*/

.error-box {
    background: #fee2e2;
    color: #991b1b;
    border: 2px solid #ef4444;
    padding: 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}


/*
|--------------------------------------------------------------------------
| EDIT MODAL
|--------------------------------------------------------------------------
*/

#editModal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, .7);
    z-index: 5000;
    overflow-y: auto;
}


.modal-content {
    background: white;
    color: black;
    width: 400px;
    max-width: 90%;
    margin: 60px auto;
    padding: 20px;
    border-radius: 10px;
    box-shadow: 0 0 20px gold;
}


.modal-content h3 {
    color: #024b02;
    margin-top: 0;
}


.modal-content small {
    color: #666;
}


/*
|--------------------------------------------------------------------------
| MOBILE
|--------------------------------------------------------------------------
*/

@media(max-width:600px) {

    .container {
        padding: 10px;
    }


    .card {
        padding: 12px;
    }


    .admin-image,
    .no-image {
        width: 60px;
        height: 60px;
    }

}

</style>


<div class="container">


    <?php if (isset($databaseError)): ?>

        <div class="error-box">

            <?= htmlspecialchars(
                $databaseError,
                ENT_QUOTES,
                'UTF-8'
            ) ?>

        </div>

    <?php endif; ?>


    <!--
    ==========================================================
    ADD ADMINISTRATOR
    ==========================================================
    -->

    <div class="card">

        <h3>
            Add Administrator
        </h3>


        <form
            method="POST"
            enctype="multipart/form-data"
            onsubmit="return submitCrudForm(this, event);"
        >

            <input
                type="hidden"
                name="add_admin"
                value="1"
            >


            <label>
                Admin Username
            </label>

            <input
                type="text"
                name="username"
                required
                maxlength="50"
                autocomplete="off"
                placeholder="Enter admin username"
            >


            <label>
                Admin Position
            </label>

            <select
                name="position"
                required
            >

                <option value="">
                    -- Select Position --
                </option>

                <option value="Super Administrator">
                    Super Administrator
                </option>

                <option value="Administrator">
                    Administrator
                </option>

                <option value="EC Official">
                    EC Official
                </option>

                <option value="System Administrator">
                    System Administrator
                </option>

                <option value="Election Officer">
                    Election Officer
                </option>

            </select>


            <label>
                Admin Picture
            </label>

            <input
                type="file"
                name="image"
                accept="image/jpeg,image/png,image/gif,image/webp"
                required
            >


            <label>
                Password
            </label>

            <input
                type="password"
                name="password"
                required
                minlength="6"
                autocomplete="new-password"
                placeholder="Enter password"
            >


            <button
                type="submit"
                class="form-button"
            >
                Add Administrator
            </button>

        </form>

    </div>


    <!--
    ==========================================================
    REGISTERED ADMINISTRATORS
    ==========================================================
    -->

    <div class="card">

        <h3>
            Registered Administrators
        </h3>


        <input
            type="text"
            id="adminSearch"
            placeholder="Search username or position..."
            oninput="searchAdmins()"
        >


        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>

                        <th>
                            Picture
                        </th>

                        <th>
                            Username
                        </th>

                        <th>
                            Position
                        </th>

                        <th>
                            Login Time
                        </th>

                        <th>
                            Failed Attempts
                        </th>

                        <th>
                            Status
                        </th>

                        <th>
                            Face
                        </th>

                        <th>
                            Action
                        </th>

                    </tr>

                </thead>


                <tbody id="adminTable">


                <?php if (empty($admins)): ?>

                    <tr>

                        <td colspan="8">
                            No administrators registered.
                        </td>

                    </tr>


                <?php else: ?>


                    <?php foreach ($admins as $admin): ?>


                        <?php

                        /*
                        |--------------------------------------------------------------------------
                        | IMAGE FILENAME
                        |--------------------------------------------------------------------------
                        */

                        $image = '';

                        if (
                            !empty(
                                $admin['image']
                            )
                        ) {

                            $image =
                                basename(
                                    str_replace(
                                        '\\',
                                        '/',
                                        $admin['image']
                                    )
                                );

                        }


                        /*
                        |--------------------------------------------------------------------------
                        | IMAGE URL
                        |--------------------------------------------------------------------------
                        */

                        $imageUrl = '';

                        if (
                            $image !== ''
                        ) {

                            $imageUrl =
                                '/odasco/uploads/admins/' .
                                rawurlencode(
                                    $image
                                );

                        }


                        /*
                        |--------------------------------------------------------------------------
                        | LOCK STATUS
                        |--------------------------------------------------------------------------
                        */

                        $isLocked = false;


                        if (
                            !empty(
                                $admin['locked_until']
                            )
                        ) {

                            $lockedUntil =
                                strtotime(
                                    $admin['locked_until']
                                );


                            if (
                                $lockedUntil !== false &&
                                $lockedUntil > time()
                            ) {

                                $isLocked = true;

                            }

                        }


                        /*
                        |--------------------------------------------------------------------------
                        | FACE ENROLLMENT
                        |--------------------------------------------------------------------------
                        */

                        $faceEnrolled =
                            !empty(
                                $admin['face_descriptor']
                            );


                        /*
                        |--------------------------------------------------------------------------
                        | JSON VALUES
                        |--------------------------------------------------------------------------
                        */

                        $jsonId =
                            json_encode(
                                (int)$admin['id']
                            );


                        $jsonUsername =
                            json_encode(
                                $admin['username'],
                                JSON_HEX_TAG |
                                JSON_HEX_APOS |
                                JSON_HEX_AMP |
                                JSON_HEX_QUOT
                            );


                        $jsonPosition =
                            json_encode(
                                $admin['position'],
                                JSON_HEX_TAG |
                                JSON_HEX_APOS |
                                JSON_HEX_AMP |
                                JSON_HEX_QUOT
                            );

                        ?>


                        <tr>


                            <!--
                            ==================================================
                            PICTURE
                            ==================================================
                            -->

                            <td>

                                <?php if ($imageUrl !== ''): ?>

                                    <img
                                        class="admin-image"
                                        src="<?= htmlspecialchars(
                                            $imageUrl,
                                            ENT_QUOTES,
                                            'UTF-8'
                                        ) ?>"
                                        alt="Admin Picture"
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='inline-flex';"
                                    >


                                    <div
                                        class="no-image"
                                        style="display:none;"
                                    >
                                        Image<br>
                                        Unavailable
                                    </div>


                                <?php else: ?>

                                    <div class="no-image">
                                        No Image
                                    </div>

                                <?php endif; ?>

                            </td>


                            <!-- USERNAME -->

                            <td>

                                <?= htmlspecialchars(
                                    $admin['username'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </td>


                            <!-- POSITION -->

                            <td>

                                <?= htmlspecialchars(
                                    $admin['position'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </td>


                            <!-- LOGIN TIME -->

                            <td>

                                <?php if (
                                    !empty(
                                        $admin['login_time']
                                    )
                                ): ?>

                                    <?= htmlspecialchars(
                                        $admin['login_time'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>

                                <?php else: ?>

                                    Never

                                <?php endif; ?>

                            </td>


                            <!-- FAILED ATTEMPTS -->

                            <td>

                                <?= (int)$admin['failed_attempts'] ?>

                            </td>


                            <!-- STATUS -->

                            <td>

                                <?php if ($isLocked): ?>

                                    <span class="status locked">
                                        Locked
                                    </span>

                                <?php else: ?>

                                    <span class="status unlocked">
                                        Active
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- FACE -->

                            <td>

                                <?php if ($faceEnrolled): ?>

                                    <span class="status unlocked">
                                        Enrolled
                                    </span>

                                <?php else: ?>

                                    <span class="status not-enrolled">
                                        Not Enrolled
                                    </span>

                                <?php endif; ?>

                            </td>


                            <!-- ACTIONS -->

                            <td>

                                <button
                                    type="button"
                                    class="edit-btn"
                                    onclick='openEditModal(
                                        <?= $jsonId ?>,
                                        <?= $jsonUsername ?>,
                                        <?= $jsonPosition ?>
                                    )'
                                >
                                    Edit
                                </button>


                                <form
                                    method="POST"
                                    style="display:inline;"
                                    onsubmit="return deleteCrudForm(this, event);"
                                >

                                    <input
                                        type="hidden"
                                        name="delete_id"
                                        value="<?= (int)$admin['id'] ?>"
                                    >


                                    <input
                                        type="hidden"
                                        name="delete_admin"
                                        value="1"
                                    >


                                    <button
                                        type="submit"
                                        class="delete-btn"
                                    >
                                        Delete
                                    </button>

                                </form>

                            </td>


                        </tr>


                    <?php endforeach; ?>


                <?php endif; ?>


                </tbody>

            </table>

        </div>

    </div>

</div>


<!--
==========================================================
EDIT MODAL
==========================================================
-->

<div id="editModal">

    <div class="modal-content">

        <h3>
            Edit Administrator
        </h3>


        <form
            method="POST"
            enctype="multipart/form-data"
            onsubmit="return submitCrudForm(this, event);"
        >

            <input
                type="hidden"
                name="update_admin"
                value="1"
            >


            <input
                type="hidden"
                name="edit_id"
                id="edit_id"
            >


            <label>
                Username
            </label>

            <input
                type="text"
                name="edit_username"
                id="edit_username"
                required
                maxlength="50"
                autocomplete="off"
            >


            <label>
                Position
            </label>

            <select
                name="edit_position"
                id="edit_position"
                required
            >

                <option value="Super Administrator">
                    Super Administrator
                </option>

                <option value="Administrator">
                    Administrator
                </option>

                <option value="EC Official">
                    EC Official
                </option>

                <option value="System Administrator">
                    System Administrator
                </option>

                <option value="Election Officer">
                    Election Officer
                </option>

            </select>


            <label>
                New Picture
            </label>

            <input
                type="file"
                name="edit_image"
                accept="image/jpeg,image/png,image/gif,image/webp"
            >


            <label>
                New Password
                <small>
                    (optional)
                </small>
            </label>

            <input
                type="password"
                name="edit_password"
                minlength="6"
                autocomplete="new-password"
                placeholder="Leave empty to keep current password"
            >


            <button
                type="submit"
                class="form-button"
            >
                Update Administrator
            </button>


            <button
                type="button"
                class="cancel-btn"
                onclick="closeEditModal()"
            >
                Cancel
            </button>

        </form>

    </div>

</div>


<script>

/*
|--------------------------------------------------------------------------
| SEARCH ADMINISTRATORS
|--------------------------------------------------------------------------
*/

function searchAdmins()
{

    const input =
        document
            .getElementById(
                "adminSearch"
            )
            .value
            .toLowerCase()
            .trim();


    const rows =
        document
            .getElementById(
                "adminTable"
            )
            .getElementsByTagName(
                "tr"
            );


    for (
        let i = 0;
        i < rows.length;
        i++
    ) {

        const row =
            rows[i];


        if (
            !row.cells ||
            row.cells.length < 3
        ) {

            continue;

        }


        const username =
            row.cells[1]
                .textContent
                .toLowerCase();


        const position =
            row.cells[2]
                .textContent
                .toLowerCase();


        if (
            username.includes(input) ||
            position.includes(input)
        ) {

            row.style.display =
                "";

        } else {

            row.style.display =
                "none";

        }

    }

}


/*
|--------------------------------------------------------------------------
| OPEN EDIT MODAL
|--------------------------------------------------------------------------
*/

function openEditModal(
    id,
    username,
    position
)
{

    const modal =
        document.getElementById(
            "editModal"
        );


    const idField =
        document.getElementById(
            "edit_id"
        );


    const usernameField =
        document.getElementById(
            "edit_username"
        );


    const positionField =
        document.getElementById(
            "edit_position"
        );


    idField.value =
        id;


    usernameField.value =
        username;


    positionField.value =
        position;


    modal.style.display =
        "block";

}


/*
|--------------------------------------------------------------------------
| CLOSE EDIT MODAL
|--------------------------------------------------------------------------
*/

function closeEditModal()
{

    const modal =
        document.getElementById(
            "editModal"
        );


    modal.style.display =
        "none";

}


/*
|--------------------------------------------------------------------------
| CLOSE WHEN CLICKING OUTSIDE
|--------------------------------------------------------------------------
*/

window.addEventListener(
    "click",
    function(event)
    {

        const modal =
            document.getElementById(
                "editModal"
            );


        if (
            event.target === modal
        ) {

            closeEditModal();

        }

    }
);


/*
|--------------------------------------------------------------------------
| ESC KEY
|--------------------------------------------------------------------------
*/

window.addEventListener(
    "keydown",
    function(event)
    {

        if (
            event.key === "Escape"
        ) {

            closeEditModal();

        }

    }
);

</script>