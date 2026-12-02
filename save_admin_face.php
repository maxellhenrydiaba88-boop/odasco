<?php

session_start();

require_once "config.php";

header("Content-Type: application/json");


/*
|--------------------------------------------------------------------------
| CHECK ADMIN LOGIN
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['admin_id']) ||
    !isset($_SESSION['is_admin']) ||
    $_SESSION['is_admin'] !== true
) {
    echo json_encode([
        "success" => false,
        "message" => "Unauthorized access."
    ]);

    exit;
}


$admin_id = (int) $_SESSION['admin_id'];


/*
|--------------------------------------------------------------------------
| GET JSON DATA
|--------------------------------------------------------------------------
*/

$input = json_decode(
    file_get_contents("php://input"),
    true
);


if (!is_array($input)) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid request."
    ]);

    exit;
}


$descriptor = $input['descriptor'] ?? null;

$image = $input['image'] ?? null;


/*
|--------------------------------------------------------------------------
| VALIDATE DESCRIPTOR
|--------------------------------------------------------------------------
*/

if (!is_array($descriptor)) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid face descriptor."
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| FACE DESCRIPTOR SHOULD HAVE 128 VALUES
|--------------------------------------------------------------------------
*/

if (count($descriptor) !== 128) {

    echo json_encode([
        "success" => false,
        "message" => "Invalid face descriptor length."
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| VALIDATE DESCRIPTOR VALUES
|--------------------------------------------------------------------------
*/

foreach ($descriptor as $value) {

    if (!is_numeric($value)) {

        echo json_encode([
            "success" => false,
            "message" => "Invalid descriptor data."
        ]);

        exit;
    }
}


/*
|--------------------------------------------------------------------------
| VALIDATE IMAGE
|--------------------------------------------------------------------------
*/

if ($image !== null) {

    if (
        !is_string($image) ||
        !preg_match(
            '/^data:image\/jpeg;base64,/',
            $image
        )
    ) {

        echo json_encode([
            "success" => false,
            "message" => "Invalid image format."
        ]);

        exit;
    }
}


/*
|--------------------------------------------------------------------------
| CONVERT DESCRIPTOR TO JSON
|--------------------------------------------------------------------------
*/

$descriptor_json = json_encode(
    array_map(
        "floatval",
        $descriptor
    )
);


if ($descriptor_json === false) {

    echo json_encode([
        "success" => false,
        "message" => "Unable to process face descriptor."
    ]);

    exit;
}


/*
|--------------------------------------------------------------------------
| SAVE FACE DATA DIRECTLY INTO ADMINS TABLE
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        UPDATE admins
        SET
            face_descriptor = ?,
            face_image = ?,
            face_enrolled_at = CURRENT_TIMESTAMP
        WHERE id = ?
        LIMIT 1
    ");


    $stmt->execute([
        $descriptor_json,
        $image,
        $admin_id
    ]);


    /*
    |--------------------------------------------------------------------------
    | CHECK WHETHER ADMIN WAS FOUND
    |--------------------------------------------------------------------------
    */

    if ($stmt->rowCount() === 0) {

        /*
        | rowCount() can be 0 if the values were already identical.
        | Therefore, verify that the admin actually exists.
        */

        $check = $pdo->prepare("
            SELECT id
            FROM admins
            WHERE id = ?
            LIMIT 1
        ");

        $check->execute([
            $admin_id
        ]);


        if (!$check->fetch()) {

            echo json_encode([
                "success" => false,
                "message" => "Administrator account not found."
            ]);

            exit;
        }
    }


    /*
    |--------------------------------------------------------------------------
    | SUCCESS
    |--------------------------------------------------------------------------
    */

    echo json_encode([
        "success" => true,
        "message" => "Face enrolled successfully."
    ]);

    exit;


} catch (PDOException $e) {

    error_log(
        "Admin face enrollment error: " .
        $e->getMessage()
    );


    echo json_encode([
        "success" => false,
        "message" => "Database error."
    ]);

    exit;
}
