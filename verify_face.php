<?php

/* =========================================================
   ODASCO VOTING SYSTEM
   ADMIN FACE VERIFICATION

   PURPOSE:

   This endpoint receives the face descriptor generated
   by face-api.js and compares it with the administrator's
   enrolled descriptor stored in the database.

   IMPORTANT:

   The browser does NOT decide whether the face matches.

   The server performs the comparison.

   SUCCESS FLOW:

   login.php
        ↓
   Username + Password
        ↓
   Temporary admin session
        ↓
   Camera
        ↓
   face-api.js
        ↓
   128-value descriptor
        ↓
   verify_face.php
        ↓
   Compare descriptors
        ↓
   Successful match
        ↓
   Real admin session
        ↓
   admin_dashboard.php
========================================================= */


/* =========================================================
   START SESSION
========================================================= */

session_start();


/* =========================================================
   LOAD DATABASE CONFIGURATION
========================================================= */

require_once "config.php";


/* =========================================================
   RETURN JSON
========================================================= */

header("Content-Type: application/json; charset=UTF-8");


/* =========================================================
   HELPER FUNCTION
========================================================= */

function json_response(
    bool $success,
    string $message = "",
    array $extra = []
) {

    echo json_encode(
        array_merge(
            [
                "success" => $success,
                "message" => $message
            ],
            $extra
        )
    );

    exit;
}


/* =========================================================
   ONLY ALLOW POST REQUESTS
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] !== "POST"
) {

    http_response_code(405);

    json_response(
        false,
        "Invalid request method."
    );
}


/* =========================================================
   CHECK TEMPORARY ADMIN SESSION
========================================================= */

if (
    empty($_SESSION["pending_admin_id"]) ||
    empty($_SESSION["face_verification_required"]) ||
    empty($_SESSION["face_verification_started"])
) {

    http_response_code(401);

    json_response(
        false,
        "Face verification session is invalid or has expired."
    );
}


/* =========================================================
   CHECK FACE VERIFICATION SESSION EXPIRATION
========================================================= */

/*
 * Face verification is allowed for 5 minutes.
 */

$verification_age =
    time() -
    (int)$_SESSION["face_verification_started"];


if ($verification_age > 300) {

    unset(
        $_SESSION["pending_admin_id"],
        $_SESSION["pending_admin_username"],
        $_SESSION["face_verification_required"],
        $_SESSION["face_verification_started"],
        $_SESSION["face_verification_attempts"]
    );

    http_response_code(401);

    json_response(
        false,
        "Face verification session has expired."
    );
}


/* =========================================================
   LIMIT FACE VERIFICATION ATTEMPTS
========================================================= */

/*
 * This prevents unlimited face comparison attempts.
 */

if (
    !isset(
        $_SESSION["face_verification_attempts"]
    )
) {

    $_SESSION["face_verification_attempts"] = 0;
}


/*
 * Maximum number of attempts.
 */

$max_attempts = 5;


/*
 * Increase attempt counter.
 */

$_SESSION["face_verification_attempts"]++;


/*
 * Check limit.
 */

if (
    $_SESSION["face_verification_attempts"]
    > $max_attempts
) {

    unset(
        $_SESSION["pending_admin_id"],
        $_SESSION["pending_admin_username"],
        $_SESSION["face_verification_required"],
        $_SESSION["face_verification_started"],
        $_SESSION["face_verification_attempts"]
    );

    http_response_code(429);

    json_response(
        false,
        "Too many face verification attempts. Please log in again."
    );
}


/* =========================================================
   GET ADMIN ID
========================================================= */

$admin_id =
    (int)$_SESSION["pending_admin_id"];


if ($admin_id <= 0) {

    http_response_code(401);

    json_response(
        false,
        "Invalid administrator session."
    );
}


/* =========================================================
   READ RAW JSON REQUEST
========================================================= */

$raw_input =
    file_get_contents("php://input");


if (
    $raw_input === false ||
    trim($raw_input) === ""
) {

    http_response_code(400);

    json_response(
        false,
        "No face descriptor was received."
    );
}


/* =========================================================
   DECODE JSON
========================================================= */

$request =
    json_decode(
        $raw_input,
        true
    );


if (
    !is_array($request)
) {

    http_response_code(400);

    json_response(
        false,
        "Invalid JSON request."
    );
}


/* =========================================================
   GET DESCRIPTOR
========================================================= */

$submitted_descriptor =
    $request["descriptor"] ?? null;


if (
    !is_array($submitted_descriptor)
) {

    http_response_code(400);

    json_response(
        false,
        "Face descriptor is missing."
    );
}


/* =========================================================
   VALIDATE DESCRIPTOR LENGTH
========================================================= */

/*
 * face-api.js face descriptors contain 128 values.
 */

if (
    count($submitted_descriptor) !== 128
) {

    http_response_code(400);

    json_response(
        false,
        "Invalid face descriptor."
    );
}


/* =========================================================
   VALIDATE DESCRIPTOR VALUES
========================================================= */

$submitted_descriptor_clean = [];


foreach (
    $submitted_descriptor
    as $value
) {

    /*
     * Every value must be numeric.
     */

    if (
        !is_numeric($value)
    ) {

        http_response_code(400);

        json_response(
            false,
            "Invalid face descriptor values."
        );
    }


    $float_value =
        (float)$value;


    /*
     * Make sure the value is finite.
     */

    if (
        !is_finite($float_value)
    ) {

        http_response_code(400);

        json_response(
            false,
            "Invalid face descriptor values."
        );
    }


    /*
     * Store clean floating-point value.
     */

    $submitted_descriptor_clean[] =
        $float_value;
}


/* =========================================================
   LOAD ADMIN FROM DATABASE
========================================================= */

$stmt =
    $pdo->prepare("
        SELECT
            id,
            username,
            face_descriptor
        FROM admins
        WHERE id = ?
        LIMIT 1
    ");


$stmt->execute([
    $admin_id
]);


$admin =
    $stmt->fetch(PDO::FETCH_ASSOC);


/* =========================================================
   ADMIN NOT FOUND
========================================================= */

if (!$admin) {

    /*
     * Destroy temporary authentication session.
     */

    unset(
        $_SESSION["pending_admin_id"],
        $_SESSION["pending_admin_username"],
        $_SESSION["face_verification_required"],
        $_SESSION["face_verification_started"],
        $_SESSION["face_verification_attempts"]
    );


    http_response_code(401);

    json_response(
        false,
        "Administrator account could not be found."
    );
}


/* =========================================================
   CHECK ENROLLED FACE
========================================================= */

if (
    empty($admin["face_descriptor"])
) {

    unset(
        $_SESSION["pending_admin_id"],
        $_SESSION["pending_admin_username"],
        $_SESSION["face_verification_required"],
        $_SESSION["face_verification_started"],
        $_SESSION["face_verification_attempts"]
    );


    http_response_code(400);

    json_response(
        false,
        "No enrolled face was found for this administrator."
    );
}


/* =========================================================
   DECODE STORED DESCRIPTOR
========================================================= */

$stored_descriptor =
    json_decode(
        $admin["face_descriptor"],
        true
    );


/* =========================================================
   VALIDATE STORED DESCRIPTOR
========================================================= */

if (
    !is_array($stored_descriptor) ||
    count($stored_descriptor) !== 128
) {

    /*
     * Do not allow a malformed database value to
     * accidentally authenticate somebody.
     */

    unset(
        $_SESSION["pending_admin_id"],
        $_SESSION["pending_admin_username"],
        $_SESSION["face_verification_required"],
        $_SESSION["face_verification_started"],
        $_SESSION["face_verification_attempts"]
    );


    http_response_code(500);

    json_response(
        false,
        "The enrolled face data is invalid. Please enroll the face again."
    );
}


/* =========================================================
   CLEAN STORED DESCRIPTOR
========================================================= */

$stored_descriptor_clean = [];


foreach (
    $stored_descriptor
    as $value
) {

    if (
        !is_numeric($value)
    ) {

        unset(
            $_SESSION["pending_admin_id"],
            $_SESSION["pending_admin_username"],
            $_SESSION["face_verification_required"],
            $_SESSION["face_verification_started"],
            $_SESSION["face_verification_attempts"]
        );


        http_response_code(500);

        json_response(
            false,
            "The enrolled face data is invalid."
        );
    }


    $float_value =
        (float)$value;


    if (
        !is_finite($float_value)
    ) {

        unset(
            $_SESSION["pending_admin_id"],
            $_SESSION["pending_admin_username"],
            $_SESSION["face_verification_required"],
            $_SESSION["face_verification_started"],
            $_SESSION["face_verification_attempts"]
        );


        http_response_code(500);

        json_response(
            false,
            "The enrolled face data is invalid."
        );
    }


    $stored_descriptor_clean[] =
        $float_value;
}


/* =========================================================
   FACE DISTANCE FUNCTION
========================================================= */

/*
 * Face-api.js descriptors are normally compared using
 * Euclidean distance.
 *
 * A smaller distance means the faces are more similar.
 */

function face_distance(
    array $descriptor_a,
    array $descriptor_b
): float {

    if (
        count($descriptor_a) !==
        count($descriptor_b)
    ) {

        return INF;
    }


    $sum = 0.0;


    for (
        $i = 0;
        $i < count($descriptor_a);
        $i++
    ) {

        $difference =
            $descriptor_a[$i] -
            $descriptor_b[$i];


        $sum +=
            $difference *
            $difference;
    }


    return sqrt($sum);
}


/* =========================================================
   CALCULATE FACE DISTANCE
========================================================= */

$distance =
    face_distance(
        $submitted_descriptor_clean,
        $stored_descriptor_clean
    );


/* =========================================================
   FACE MATCH THRESHOLD
========================================================= */

/*
 * 0.6 is a commonly used starting threshold for
 * face-api.js Euclidean distance comparisons.
 *
 * Lower values are stricter.
 *
 * For a real deployment, test this with multiple
 * genuine and non-genuine samples and choose a
 * threshold appropriate for your environment.
 */

$threshold = 0.60;


/* =========================================================
   CHECK MATCH
========================================================= */

$face_matches =
    $distance <= $threshold;


/* =========================================================
   FACE DOES NOT MATCH
========================================================= */

if (!$face_matches) {

    /*
     * If the maximum attempts have been reached,
     * destroy the temporary session.
     */

    if (
        $_SESSION["face_verification_attempts"]
        >= $max_attempts
    ) {

        unset(
            $_SESSION["pending_admin_id"],
            $_SESSION["pending_admin_username"],
            $_SESSION["face_verification_required"],
            $_SESSION["face_verification_started"],
            $_SESSION["face_verification_attempts"]
        );


        http_response_code(401);

        json_response(
            false,
            "Face verification failed too many times. Please log in again."
        );
    }


    /*
     * Do NOT create an admin session.
     */

    http_response_code(401);

    json_response(
        false,
        "Face not recognized. Please try again."
    );
}


/* =========================================================
   FACE MATCH SUCCESS
========================================================= */

/*
 * At this point:
 *
 * 1. Username was correct.
 * 2. Password was correct.
 * 3. Admin account exists.
 * 4. Face descriptor matches.
 *
 * Now we create the real administrator session.
 */


/* =========================================================
   REGENERATE SESSION ID
========================================================= */

session_regenerate_id(true);


/* =========================================================
   CREATE REAL ADMIN SESSION
========================================================= */

$_SESSION["admin_logged_in"] =
    true;


$_SESSION["admin_id"] =
    (int)$admin["id"];


$_SESSION["admin_username"] =
    $admin["username"];


/*
 * Optional timestamp.
 */

$_SESSION["admin_login_time"] =
    time();


/*
 * Mark that both password and face verification
 * have successfully completed.
 */

$_SESSION["admin_password_verified"] =
    true;


$_SESSION["admin_face_verified"] =
    true;


/* =========================================================
   REMOVE TEMPORARY SESSION VALUES
========================================================= */

unset(
    $_SESSION["pending_admin_id"],
    $_SESSION["pending_admin_username"],
    $_SESSION["face_verification_required"],
    $_SESSION["face_verification_started"],
    $_SESSION["face_verification_attempts"]
);


/* =========================================================
   SUCCESS
========================================================= */

json_response(
    true,
    "Face recognized successfully."
);

?>