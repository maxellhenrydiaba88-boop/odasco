<?php

/* =========================================================
   ODASCO VOTING SYSTEM
   ADMIN FACE ENROLLMENT

   PURPOSE:
   1. Verify administrator username/password.
   2. Create a short-lived enrollment session.
   3. Open administrator camera.
   4. Detect and stabilize the face using SSD MobileNet v1.
   5. Generate a 128-value face descriptor.
   6. Submit descriptor to save_face.php.
========================================================= */


/* =========================================================
   SESSION SECURITY
========================================================= */

ini_set('session.use_only_cookies', '1');
ini_set('session.use_strict_mode', '1');

session_set_cookie_params([
    'httponly' => true,
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax'
]);

session_start();


/* =========================================================
   DATABASE
========================================================= */

require_once "config.php";


/* =========================================================
   SECURITY HEADERS
========================================================= */

header("X-Content-Type-Options: nosniff");
header("X-Frame-Options: DENY");
header("Referrer-Policy: same-origin");


/* =========================================================
   VARIABLES
========================================================= */

$error_message = "";
$success_message = "";

$enrollment_active = false;


/* =========================================================
   CSRF TOKEN
========================================================= */

if (
    empty($_SESSION['face_enrollment_csrf']) ||
    !is_string($_SESSION['face_enrollment_csrf'])
) {

    $_SESSION['face_enrollment_csrf'] =
        bin2hex(random_bytes(32));
}


/* =========================================================
   CHECK EXISTING ENROLLMENT SESSION
========================================================= */

if (
    !empty($_SESSION['face_enrollment_admin_id']) &&
    !empty($_SESSION['face_enrollment_started']) &&
    !empty($_SESSION['face_enrollment_token'])
) {

    $started =
        (int)$_SESSION['face_enrollment_started'];

    if (
        time() - $started <= 300
    ) {

        $enrollment_active = true;

    } else {

        unset(
            $_SESSION['face_enrollment_admin_id'],
            $_SESSION['face_enrollment_username'],
            $_SESSION['face_enrollment_started'],
            $_SESSION['face_enrollment_token']
        );
    }
}


/* =========================================================
   HANDLE ADMINISTRATOR VERIFICATION
========================================================= */

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['verify_admin'])
) {

    $submitted_csrf =
        $_POST['csrf_token'] ?? "";

    if (
        !is_string($submitted_csrf) ||
        empty($_SESSION['face_enrollment_csrf']) ||
        !hash_equals(
            $_SESSION['face_enrollment_csrf'],
            $submitted_csrf
        )
    ) {

        $error_message =
            "Security verification failed.";

    } else {

        $now = time();


        /* -------------------------------------------------
           RATE LIMIT
        ------------------------------------------------- */

        if (
            !isset($_SESSION['face_verify_attempts']) ||
            !is_array($_SESSION['face_verify_attempts'])
        ) {

            $_SESSION['face_verify_attempts'] = [];
        }


        $_SESSION['face_verify_attempts'] =
            array_values(
                array_filter(
                    $_SESSION['face_verify_attempts'],
                    function ($timestamp) use ($now) {

                        return
                            ($now - (int)$timestamp) < 600;
                    }
                )
            );


        if (
            count($_SESSION['face_verify_attempts']) >= 5
        ) {

            $error_message =
                "Too many unsuccessful attempts. Please wait and try again.";

        } else {

            /* -------------------------------------------------
               INPUT
            ------------------------------------------------- */

            $username =
                trim(
                    (string)(
                        $_POST['username'] ?? ""
                    )
                );

            $password =
                (string)(
                    $_POST['password'] ?? ""
                );


            if (
                $username === "" ||
                $password === ""
            ) {

                $_SESSION['face_verify_attempts'][] =
                    $now;

                $error_message =
                    "Invalid administrator username or password.";

            } elseif (
                strlen($username) > 150 ||
                strlen($password) > 1000
            ) {

                $_SESSION['face_verify_attempts'][] =
                    $now;

                $error_message =
                    "Invalid administrator username or password.";

            } else {

                /* -------------------------------------------------
                   FIND ADMINISTRATOR
                ------------------------------------------------- */

                try {

                    $stmt =
                        $pdo->prepare("
                            SELECT
                                id,
                                username,
                                password
                            FROM admins
                            WHERE username = ?
                            LIMIT 1
                        ");

                    $stmt->execute([
                        $username
                    ]);

                    $admin =
                        $stmt->fetch(
                            PDO::FETCH_ASSOC
                        );

                } catch (PDOException $e) {

                    error_log(
                        "ODASCO face enrollment admin lookup error: " .
                        $e->getMessage()
                    );

                    $admin = false;
                }


                /* -------------------------------------------------
                   PASSWORD
                ------------------------------------------------- */

                if (
                    !$admin ||
                    !isset($admin['password']) ||
                    !password_verify(
                        $password,
                        $admin['password']
                    )
                ) {

                    $_SESSION['face_verify_attempts'][] =
                        $now;

                    usleep(750000);

                    $error_message =
                        "Invalid administrator username or password.";

                } else {

                    /* -------------------------------------------------
                       SUCCESS
                    ------------------------------------------------- */

                    unset(
                        $_SESSION['face_verify_attempts']
                    );


                    session_regenerate_id(true);


                    $enrollment_token =
                        bin2hex(
                            random_bytes(32)
                        );


                    $csrf_token =
                        bin2hex(
                            random_bytes(32)
                        );


                    $_SESSION['face_enrollment_admin_id'] =
                        (int)$admin['id'];

                    $_SESSION['face_enrollment_username'] =
                        $admin['username'];

                    $_SESSION['face_enrollment_started'] =
                        time();

                    $_SESSION['face_enrollment_token'] =
                        $enrollment_token;

                    $_SESSION['face_enrollment_csrf'] =
                        $csrf_token;


                    $enrollment_active = true;


                    $success_message =
                        "Administrator verified. Position your face inside the guide.";
                }
            }
        }
    }
}


/* =========================================================
   RECHECK ENROLLMENT SESSION
========================================================= */

if (
    !empty($_SESSION['face_enrollment_admin_id']) &&
    !empty($_SESSION['face_enrollment_started']) &&
    !empty($_SESSION['face_enrollment_token'])
) {

    if (
        time() -
        (int)$_SESSION['face_enrollment_started']
        <= 300
    ) {

        $enrollment_active = true;

    } else {

        $enrollment_active = false;

        unset(
            $_SESSION['face_enrollment_admin_id'],
            $_SESSION['face_enrollment_username'],
            $_SESSION['face_enrollment_started'],
            $_SESSION['face_enrollment_token']
        );
    }
}


$csrf_token =
    $_SESSION['face_enrollment_csrf'];

?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<meta
    name="robots"
    content="noindex,nofollow"
>

<title>ODASCO Face Enrollment</title>


<!-- =====================================================
     LOCAL FACE-API.JS
====================================================== -->

<script src="js/face-api.min.js"></script>


<style>

* {
    box-sizing: border-box;
}


body {

    margin: 0;

    min-height: 100vh;

    font-family:
        Arial,
        sans-serif;

    background:
        #10101b;

    color:
        white;

    display:
        flex;

    justify-content:
        center;

    align-items:
        center;

    padding:
        20px;
}


.enrollment-card {

    width:
        100%;

    max-width:
        500px;

    background:
        rgba(255,255,255,0.08);

    border:
        1px solid
        rgba(255,255,255,0.15);

    border-radius:
        20px;

    padding:
        30px;

    box-shadow:
        0 15px 40px
        rgba(0,0,0,0.5);

    text-align:
        center;
}


h1 {

    margin-top:
        0;

    color:
        gold;

    font-size:
        28px;
}


.description {

    color:
        rgba(255,255,255,0.68);

    line-height:
        1.6;

    margin-bottom:
        25px;
}


label {

    display:
        block;

    text-align:
        left;

    font-weight:
        bold;

    margin-bottom:
        7px;
}


input[type="text"],
input[type="password"] {

    width:
        100%;

    padding:
        12px;

    margin-bottom:
        15px;

    border:
        none;

    border-radius:
        8px;

    font-size:
        16px;

    outline:
        none;
}


input:focus {

    box-shadow:
        0 0 0 2px
        #37c7c7;
}


button {

    width:
        100%;

    padding:
        13px;

    border:
        none;

    border-radius:
        8px;

    background:
        gold;

    color:
        black;

    font-size:
        16px;

    font-weight:
        bold;

    cursor:
        pointer;

    transition:
        0.2s;
}


button:hover {

    background:
        #ff8800;

    color:
        white;
}


.camera-container {

    position:
        relative;

    width:
        300px;

    height:
        300px;

    margin:
        25px auto;

    border:
        2px solid
        #b83ce4;

    border-radius:
        20px;

    overflow:
        hidden;

    background:
        #050509;

    box-shadow:
        0 0 30px
        rgba(184,60,228,0.2);
}


#camera {

    width:
        100%;

    height:
        100%;

    object-fit:
        cover;

    transform:
        scaleX(-1);

    display:
        block;
}


.face-guide {

    position:
        absolute;

    width:
        150px;

    height:
        195px;

    left:
        50%;

    top:
        50%;

    transform:
        translate(-50%, -50%);

    border:
        2px solid
        rgba(184,60,228,0.9);

    border-radius:
        50%;

    pointer-events:
        none;

    box-shadow:
        0 0 15px
        rgba(184,60,228,0.25);
}


.status {

    margin-top:
        20px;

    min-height:
        24px;

    font-weight:
        bold;

    color:
        #37c7c7;

    line-height:
        1.5;
}


.error {

    background:
        rgba(255,0,0,0.15);

    color:
        #ffbbbb;

    border:
        1px solid
        rgba(255,80,80,0.8);

    border-radius:
        8px;

    padding:
        12px;

    margin-bottom:
        20px;
}


.success {

    background:
        rgba(0,255,100,0.1);

    color:
        #8dffb0;

    border:
        1px solid
        #37c7c7;

    border-radius:
        8px;

    padding:
        12px;

    margin-bottom:
        20px;
}


.instructions {

    margin-top:
        15px;

    color:
        rgba(255,255,255,0.65);

    font-size:
        14px;

    line-height:
        1.6;
}


@media (max-width: 400px) {

    .enrollment-card {

        padding:
            20px;
    }


    .camera-container {

        width:
            270px;

        height:
            270px;
    }
}

</style>

</head>


<body>

<div class="enrollment-card">

<h1>
    Administrator Face Enrollment
</h1>


<p class="description">

    Register the administrator's face once so it can be
    associated with the administrator account.

</p>


<?php if ($error_message): ?>

<div class="error">

<?= htmlspecialchars(
    $error_message,
    ENT_QUOTES,
    'UTF-8'
) ?>

</div>

<?php endif; ?>


<?php if ($success_message): ?>

<div class="success">

<?= htmlspecialchars(
    $success_message,
    ENT_QUOTES,
    'UTF-8'
) ?>

</div>

<?php endif; ?>


<?php if (!$enrollment_active): ?>


<!-- =====================================================
     ADMINISTRATOR VERIFICATION
====================================================== -->

<form
    method="POST"
    autocomplete="off"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $csrf_token,
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>


<label for="username">
    Administrator Username
</label>


<input
    type="text"
    id="username"
    name="username"
    placeholder="Enter administrator username"
    autocomplete="username"
    maxlength="150"
    required
>


<label for="password">
    Administrator Password
</label>


<input
    type="password"
    id="password"
    name="password"
    placeholder="Enter administrator password"
    autocomplete="current-password"
    maxlength="1000"
    required
>


<button
    type="submit"
    name="verify_admin"
    value="1"
>
    Verify Administrator
</button>

</form>


<?php else: ?>


<!-- =====================================================
     FACE ENROLLMENT
====================================================== -->

<div id="cameraSection">


<div class="camera-container">

<video
    id="camera"
    autoplay
    muted
    playsinline
></video>


<div
    class="face-guide"
    aria-hidden="true"
></div>

</div>


<div
    class="status"
    id="status"
    role="status"
    aria-live="polite"
>
    Loading face recognition models...
</div>


<p class="instructions">

    Keep your face centered inside the guide.
    Look directly at the camera and remain still
    while your face is being enrolled.

</p>


<form
    id="saveFaceForm"
    method="POST"
    action="save_face.php"
>

<input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars(
        $csrf_token,
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>


<input
    type="hidden"
    name="enrollment_token"
    value="<?= htmlspecialchars(
        $_SESSION['face_enrollment_token'],
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>


<input
    type="hidden"
    name="descriptor"
    id="descriptor"
>

</form>

</div>


<script>

/* =========================================================
   ODASCO FACE ENROLLMENT
   SSD MOBILE NET VERSION
========================================================= */


/* ---------------------------------------------------------
   ELEMENTS
--------------------------------------------------------- */

const video =
    document.getElementById("camera");

const statusText =
    document.getElementById("status");

const descriptorInput =
    document.getElementById("descriptor");

const saveFaceForm =
    document.getElementById("saveFaceForm");


/* ---------------------------------------------------------
   MODEL LOCATION
--------------------------------------------------------- */

const MODEL_URL =
    "./models";


/* ---------------------------------------------------------
   CONFIGURATION
--------------------------------------------------------- */

const REQUIRED_STABLE_FRAMES =
    5;

const DETECTION_INTERVAL =
    300;

const MIN_FACE_CONFIDENCE =
    0.30;


/* ---------------------------------------------------------
   STATE
--------------------------------------------------------- */

let enrollmentSubmitted =
    false;

let stream =
    null;

let stableFrames =
    0;

let lastFaceBox =
    null;


/* =========================================================
   STOP CAMERA
========================================================= */

function stopCamera() {

    if (!stream) {
        return;
    }

    stream
        .getTracks()
        .forEach(function(track) {

            track.stop();

        });

    stream = null;

    video.srcObject = null;
}


/* =========================================================
   LOAD FACE MODELS
========================================================= */

async function loadModels() {

    statusText.textContent =
        "Loading face recognition models...";


    /*
     * IMPORTANT:
     *
     * We now use SSD MobileNet v1 because
     * the model files already exist in:
     *
     * ./models/
     */

    await faceapi.nets.ssdMobilenetv1.loadFromUri(
        MODEL_URL
    );


    /*
     * Facial landmarks.
     */

    await faceapi.nets.faceLandmark68Net.loadFromUri(
        MODEL_URL
    );


    /*
     * Face recognition descriptor model.
     */

    await faceapi.nets.faceRecognitionNet.loadFromUri(
        MODEL_URL
    );


    statusText.textContent =
        "Face recognition models loaded.";
}


/* =========================================================
   START CAMERA
========================================================= */

async function startCamera() {

    if (
        !navigator.mediaDevices ||
        !navigator.mediaDevices.getUserMedia
    ) {

        throw new Error(
            "Camera access is not supported by this browser."
        );
    }


    statusText.textContent =
        "Requesting camera permission...";


    stream =
        await navigator.mediaDevices.getUserMedia({

            video: {

                facingMode:
                    "user",

                width: {
                    ideal: 640
                },

                height: {
                    ideal: 480
                }
            },

            audio:
                false
        });


    video.srcObject =
        stream;


    video.style.display =
        "block";


    await video.play();


    /*
     * Wait until real camera dimensions exist.
     */

    await waitForVideo();


    statusText.textContent =
        "Camera ready. Looking for your face...";


    detectFace();
}


/* =========================================================
   WAIT FOR VIDEO
========================================================= */

function waitForVideo() {

    return new Promise(function(resolve) {

        if (
            video.readyState >=
            HTMLMediaElement.HAVE_CURRENT_DATA &&
            video.videoWidth > 0 &&
            video.videoHeight > 0
        ) {

            resolve();

            return;
        }


        const check =
            setInterval(function() {

                if (
                    video.readyState >=
                    HTMLMediaElement.HAVE_CURRENT_DATA &&
                    video.videoWidth > 0 &&
                    video.videoHeight > 0
                ) {

                    clearInterval(check);

                    resolve();
                }

            }, 100);

    });
}


/* =========================================================
   CHECK FACE POSITION
========================================================= */

function isFaceSuitable(detection) {

    if (
        !detection ||
        !detection.detection
    ) {

        return false;
    }


    const box =
        detection.detection.box;


    const videoWidth =
        video.videoWidth;

    const videoHeight =
        video.videoHeight;


    if (
        !videoWidth ||
        !videoHeight
    ) {

        return false;
    }


    const faceWidthRatio =
        box.width / videoWidth;

    const faceHeightRatio =
        box.height / videoHeight;


    /*
     * Face cannot be too small.
     */

    if (
        faceWidthRatio < 0.18 ||
        faceHeightRatio < 0.22
    ) {

        return false;
    }


    /*
     * Face cannot be extremely close.
     */

    if (
        faceWidthRatio > 0.85 ||
        faceHeightRatio > 0.90
    ) {

        return false;
    }


    /*
     * Face center.
     */

    const faceCenterX =
        box.x +
        (box.width / 2);

    const faceCenterY =
        box.y +
        (box.height / 2);


    const videoCenterX =
        videoWidth / 2;

    const videoCenterY =
        videoHeight / 2;


    /*
     * Allow a wider positioning area than
     * the original version.
     */

    const horizontalDifference =
        Math.abs(
            faceCenterX -
            videoCenterX
        ) / videoWidth;


    const verticalDifference =
        Math.abs(
            faceCenterY -
            videoCenterY
        ) / videoHeight;


    if (
        horizontalDifference > 0.25 ||
        verticalDifference > 0.25
    ) {

        return false;
    }


    return true;
}


/* =========================================================
   FACE STABILITY
========================================================= */

function isStableFace(box) {

    if (!lastFaceBox) {

        lastFaceBox = {

            x:
                box.x,

            y:
                box.y,

            width:
                box.width,

            height:
                box.height
        };

        return false;
    }


    const currentCenterX =
        box.x +
        (box.width / 2);

    const currentCenterY =
        box.y +
        (box.height / 2);


    const previousCenterX =
        lastFaceBox.x +
        (lastFaceBox.width / 2);

    const previousCenterY =
        lastFaceBox.y +
        (lastFaceBox.height / 2);


    const centerMovement =
        Math.sqrt(

            Math.pow(
                currentCenterX -
                previousCenterX,
                2
            )

            +

            Math.pow(
                currentCenterY -
                previousCenterY,
                2
            )
        );


    const sizeDifference =
        Math.abs(
            box.width -
            lastFaceBox.width
        );


    const centerIsStable =
        centerMovement < 25;


    const sizeIsStable =
        sizeDifference < 25;


    lastFaceBox = {

        x:
            box.x,

        y:
            box.y,

        width:
            box.width,

        height:
            box.height
    };


    return (
        centerIsStable &&
        sizeIsStable
    );
}


/* =========================================================
   DETECT FACE
========================================================= */

async function detectFace() {

    if (enrollmentSubmitted) {
        return;
    }


    if (
        !video.videoWidth ||
        !video.videoHeight
    ) {

        setTimeout(
            detectFace,
            DETECTION_INTERVAL
        );

        return;
    }


    try {

        /*
         * SSD MobileNet v1 detector.
         */

        const detection =
            await faceapi
                .detectSingleFace(
                    video,
                    new faceapi.SsdMobilenetv1Options({

                        minConfidence:
                            MIN_FACE_CONFIDENCE
                    })
                )
                .withFaceLandmarks()
                .withFaceDescriptor();


        /* -------------------------------------------------
           NO FACE
        ------------------------------------------------- */

        if (!detection) {

            stableFrames =
                0;

            lastFaceBox =
                null;

            statusText.textContent =
                "Face not detected. Move closer and look toward the camera.";


            setTimeout(
                detectFace,
                DETECTION_INTERVAL
            );

            return;
        }


        /* -------------------------------------------------
           FACE POSITION
        ------------------------------------------------- */

        if (!isFaceSuitable(detection)) {

            stableFrames =
                0;

            lastFaceBox =
                null;

            statusText.textContent =
                "Face detected. Center your face inside the guide.";


            setTimeout(
                detectFace,
                DETECTION_INTERVAL
            );

            return;
        }


        /* -------------------------------------------------
           FACE STABILITY
        ------------------------------------------------- */

        const stable =
            isStableFace(
                detection.detection.box
            );


        if (!stable) {

            stableFrames =
                1;

        } else {

            stableFrames++;
        }


        if (
            stableFrames <
            REQUIRED_STABLE_FRAMES
        ) {

            statusText.textContent =
                "Face detected. Keep still... " +
                stableFrames +
                "/" +
                REQUIRED_STABLE_FRAMES;


            setTimeout(
                detectFace,
                DETECTION_INTERVAL
            );

            return;
        }


        /* -------------------------------------------------
           FACE CONFIRMED
        ------------------------------------------------- */

        statusText.textContent =
            "Face confirmed. Preparing enrollment...";


        const descriptor =
            Array.from(
                detection.descriptor
            );


        /* -------------------------------------------------
           DESCRIPTOR LENGTH
        ------------------------------------------------- */

        if (
            descriptor.length !== 128
        ) {

            throw new Error(
                "Unexpected descriptor length."
            );
        }


        /* -------------------------------------------------
           DESCRIPTOR VALUES
        ------------------------------------------------- */

        for (
            let i = 0;
            i < descriptor.length;
            i++
        ) {

            const value =
                Number(
                    descriptor[i]
                );


            if (
                !Number.isFinite(value)
            ) {

                throw new Error(
                    "Invalid descriptor value."
                );
            }
        }


        /* -------------------------------------------------
           SAVE DESCRIPTOR
        ------------------------------------------------- */

        descriptorInput.value =
            JSON.stringify(
                descriptor
            );


        enrollmentSubmitted =
            true;


        stopCamera();


        statusText.textContent =
            "Saving face enrollment...";


        saveFaceForm.submit();

    } catch (error) {

        console.error(
            "FACE ENROLLMENT ERROR:",
            error
        );


        enrollmentSubmitted =
            false;

        stableFrames =
            0;

        lastFaceBox =
            null;


        statusText.textContent =
            "Face enrollment failed. Please try again.";


        if (stream) {

            setTimeout(
                detectFace,
                1000
            );
        }
    }
}


/* =========================================================
   INITIALIZE
========================================================= */

async function initialize() {

    try {

        await loadModels();

        await startCamera();

    } catch (error) {

        console.error(
            "FACE ENROLLMENT INITIALIZATION ERROR:",
            error
        );


        statusText.textContent =
            "Unable to start face enrollment. Check that the model files exist and camera permission is allowed.";


        stopCamera();
    }
}


/* =========================================================
   START
========================================================= */

initialize();


/* =========================================================
   CLEANUP
========================================================= */

window.addEventListener(
    "beforeunload",
    function() {

        stopCamera();

    }
);

</script>


<?php endif; ?>

</div>

</body>

</html>
