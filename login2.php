
<?php

/* =========================================================
   ODASCO VOTING SYSTEM
   LOGIN PAGE

   STUDENT:
   Student ID + Name + Form
          ↓
   Student Dashboard

   ADMIN:
   Username + Password
          ↓
   Check face enrollment
          ↓
   Camera
          ↓
   Face Descriptor
          ↓
   verify_face.php
          ↓
   Successful Match
          ↓
   Admin Session
          ↓
   Admin Dashboard
========================================================= */

session_start();

require_once "config.php";

$error_message = "";
$show_face_id = false;

/* =========================================================
   STUDENT LOGIN
========================================================= */

if (isset($_POST['student_login'])) {

    $id   = clean_input($_POST['student_id'] ?? '');
    $name = clean_input($_POST['fullname'] ?? '');
    $form = clean_input($_POST['form'] ?? '');

    $stmt = $pdo->prepare("
        SELECT
            student_id,
            fullname,
            form,
            has_voted
        FROM students
        WHERE student_id = ?
        AND fullname = ?
        AND form = ?
        LIMIT 1
    ");

    $stmt->execute([
        $id,
        $name,
        $form
    ]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {

        if ((int)$student['has_voted'] === 1) {

            $error_message =
                "You have already voted. You cannot vote again.";

        } else {

            session_regenerate_id(true);

            $_SESSION['student_id'] =
                $student['student_id'];

            $_SESSION['fullname'] =
                $student['fullname'];

            $_SESSION['form'] =
                $student['form'];

            header("Location: student_dashboard.php");
            exit;
        }

    } else {

        sleep(2);

        $error_message =
            "Invalid student login details.";
    }
}


/* =========================================================
   ADMIN LOGIN
========================================================= */

if (isset($_POST['admin_login'])) {

    $username =
        clean_input($_POST['username'] ?? '');

    /*
     * Never modify or clean the password.
     */
    $password =
        $_POST['password'] ?? '';

    /* -----------------------------------------------------
       FIND ADMIN
    ----------------------------------------------------- */

    $stmt = $pdo->prepare("
        SELECT
            id,
            username,
            password,
            failed_attempts,
            locked_until,
            face_descriptor
        FROM admins
        WHERE username = ?
        LIMIT 1
    ");

    $stmt->execute([
        $username
    ]);

    $admin =
        $stmt->fetch(PDO::FETCH_ASSOC);

    /* -----------------------------------------------------
       ADMIN NOT FOUND
    ----------------------------------------------------- */

    if (!$admin) {

        sleep(2);

        $error_message =
            "Invalid username or password.";

    } else {

        /* -------------------------------------------------
           CHECK LOCK
        ------------------------------------------------- */

        if (
            !empty($admin['locked_until']) &&
            strtotime($admin['locked_until']) > time()
        ) {

            $remaining =
                strtotime($admin['locked_until']) - time();

            $minutes =
                ceil($remaining / 60);

            $error_message =
                "Too many failed login attempts. "
                . "Please try again in "
                . $minutes
                . " minute(s).";

        } else {

            /* -------------------------------------------------
               RESET EXPIRED LOCK
            ------------------------------------------------- */

            if (
                !empty($admin['locked_until']) &&
                strtotime($admin['locked_until']) <= time()
            ) {

                $reset = $pdo->prepare("
                    UPDATE admins
                    SET
                        failed_attempts = 0,
                        locked_until = NULL
                    WHERE id = ?
                ");

                $reset->execute([
                    $admin['id']
                ]);

                $admin['failed_attempts'] = 0;
                $admin['locked_until'] = null;
            }

            /* -------------------------------------------------
               VERIFY PASSWORD
            ------------------------------------------------- */

            if (
                password_verify(
                    $password,
                    $admin['password']
                )
            ) {

                /* ---------------------------------------------
                   FIRST-TIME FACE ENROLLMENT
                --------------------------------------------- */

                if (
                    empty($admin['face_descriptor'])
                ) {

                    /*
                     * Password is correct, but this admin
                     * has never enrolled a face.
                     *
                     * We do NOT create admin_id here.
                     */
                    session_regenerate_id(true);

                    $_SESSION['pending_enrollment_admin_id'] =
                        (int)$admin['id'];

                    $_SESSION['pending_enrollment_username'] =
                        $admin['username'];

                    $error_message =
                        "Your administrator account has no enrolled face. "
                        . "Please enroll your face first.";

                } else {

                    /* -----------------------------------------
                       PASSWORD + ENROLLED FACE EXIST
                    ----------------------------------------- */

                    /*
                     * Reset failed password attempts.
                     */
                    $reset = $pdo->prepare("
                        UPDATE admins
                        SET
                            failed_attempts = 0,
                            locked_until = NULL,
                            login_time = NOW()
                        WHERE id = ?
                    ");

                    $reset->execute([
                        $admin['id']
                    ]);

                    /*
                     * Create temporary face-verification session.
                     *
                     * This is NOT the real admin login session.
                     */
                    session_regenerate_id(true);

                    $_SESSION['pending_admin_id'] =
                        (int)$admin['id'];

                    $_SESSION['pending_admin_username'] =
                        $admin['username'];

                    $_SESSION['face_verification_required'] =
                        true;

                    $_SESSION['face_verification_started'] =
                        time();

                    $_SESSION['face_verification_attempts'] =
                        0;

                    /*
                     * Display the real camera screen.
                     */
                    $show_face_id = true;
                }

            } else {

                /* ---------------------------------------------
                   WRONG PASSWORD
                --------------------------------------------- */

                $failed_attempts =
                    (int)$admin['failed_attempts'] + 1;

                if ($failed_attempts >= 5) {

                    $locked_until =
                        date(
                            'Y-m-d H:i:s',
                            time() + (5 * 60)
                        );

                    $lock = $pdo->prepare("
                        UPDATE admins
                        SET
                            failed_attempts = ?,
                            locked_until = ?
                        WHERE id = ?
                    ");

                    $lock->execute([
                        $failed_attempts,
                        $locked_until,
                        $admin['id']
                    ]);

                    $error_message =
                        "Too many failed login attempts. "
                        . "Your account has been locked for 5 minutes.";

                } else {

                    $update = $pdo->prepare("
                        UPDATE admins
                        SET failed_attempts = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $failed_attempts,
                        $admin['id']
                    ]);

                    $remaining =
                        5 - $failed_attempts;

                    $error_message =
                        "Invalid username or password. "
                        . $remaining
                        . " attempt(s) remaining.";
                }

                sleep(2);
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<title>ODASCO Voting Login</title>

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<!-- =====================================================
     REAL FACE-API.JS
====================================================== -->

<script src="js/face-api.min.js"></script>

<style>

/* =========================================================
   GLOBAL
========================================================= */

* {
    box-sizing: border-box;
}


/* =========================================================
   BODY
========================================================= */

body {

    font-family: Arial, sans-serif;

    margin: 0;

    min-height: 100vh;

    border: 6px solid gold;

    display: flex;

    overflow: hidden;

    background: #023f02;
}


/* =========================================================
   LEFT BACKGROUND
========================================================= */

.left-bg {

    width: 60%;

    height: 105vh;

    background-image:
        url("pics/OIP.webp");

    background-size: cover;

    background-repeat: no-repeat;

    background-position: 50% 50%;

    animation:
        backgroundZoom
        12s ease-in-out infinite,

        backgroundSwitch
        12s ease-in-out infinite;
}


@keyframes backgroundZoom {

    0%, 100% {
        background-size: 100%;
    }

    50% {
        background-size: 110%;
    }
}


@keyframes backgroundSwitch {

    50% {

        background-image:
            url("pics/ec.png");

        background-position:
            50% 20%;
    }
}


/* =========================================================
   RIGHT PANEL
========================================================= */

.right-panel {

    width: 50%;

    min-height: 100vh;

    background:

        radial-gradient(
            circle at top right,
            rgba(0,255,100,0.15),
            transparent 40%
        ),

        rgb(2,63,2);

    display: flex;

    align-items: center;

    justify-content: center;

    padding: 20px;
}


/* =========================================================
   LOGIN CONTAINER
========================================================= */

.container {

    width: 95%;

    max-width: 420px;

    background:
        rgba(255,255,255,0.18);

    backdrop-filter:
        blur(12px);

    border-radius:
        20px;

    box-shadow:
        0 10px 30px
        rgba(0,0,0,0.6);

    border:
        1px solid
        rgba(255,255,255,0.25);

    overflow:
        hidden;

    animation:
        loginAppear
        0.9s
        cubic-bezier(.22,1,.36,1);

    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}


.container:hover {

    transform:
        translateY(-4px);

    box-shadow:
        0 16px 40px
        rgba(0,0,0,0.7),

        0 0 20px
        rgba(255,215,0,0.15);
}


@keyframes loginAppear {

    0% {

        opacity: 0;

        transform:
            translateX(80px)
            scale(0.96);

        filter:
            blur(8px);
    }

    100% {

        opacity: 1;

        transform:
            translateX(0)
            scale(1);

        filter:
            blur(0);
    }
}


/* =========================================================
   HEADER
========================================================= */

.header {

    background:
        #006400;

    color:
        white;

    padding:
        15px;

    border-bottom:
        4px solid gold;
}


.header h1 {

    margin: 0;

    font-size:
        1.5rem;

    display:
        flex;

    align-items:
        center;

    justify-content:
        center;

    text-align:
        center;

    gap:
        12px;
}


.header img {

    width:
        65px;

    height:
        65px;

    border-radius:
        50%;

    border:
        3px solid yellow;

    object-fit:
        cover;
}


/* =========================================================
   TABS
========================================================= */

.tabs {

    display:
        flex;

    background:
        rgba(0,0,0,0.4);
}


.tab {

    flex:
        1;

    text-align:
        center;

    padding:
        12px;

    font-weight:
        bold;

    cursor:
        pointer;

    color:
        white;

    transition:
        0.3s;
}


.tab.active {

    background:
        gold;

    color:
        black;
}


.tab:hover {

    background:
        rgba(255,255,255,0.2);
}


/* =========================================================
   FORMS
========================================================= */

.form-box {

    padding:
        22px;
}


.form-box.cascade {

    animation:
        formContainerFade
        0.25s
        ease-out;
}


@keyframes formContainerFade {

    from {
        opacity: 0.4;
    }

    to {
        opacity: 1;
    }
}


.form-box.cascade label,
.form-box.cascade input,
.form-box.cascade select,
.form-box.cascade button {

    opacity: 0;

    animation:
        flowDown
        0.55s
        cubic-bezier(.22,1,.36,1)
        forwards;
}


/* STUDENT ANIMATION */

#studentForm.cascade label:nth-of-type(1) {
    animation-delay: 0.05s;
}

#studentForm.cascade input:nth-of-type(1) {
    animation-delay: 0.15s;
}

#studentForm.cascade label:nth-of-type(2) {
    animation-delay: 0.25s;
}

#studentForm.cascade input:nth-of-type(2) {
    animation-delay: 0.35s;
}

#studentForm.cascade label:nth-of-type(3) {
    animation-delay: 0.45s;
}

#studentForm.cascade select {
    animation-delay: 0.55s;
}

#studentForm.cascade button {
    animation-delay: 0.70s;
}


/* ADMIN ANIMATION */

#adminForm.cascade label:nth-of-type(1) {
    animation-delay: 0.05s;
}

#adminForm.cascade input:nth-of-type(1) {
    animation-delay: 0.15s;
}

#adminForm.cascade label:nth-of-type(2) {
    animation-delay: 0.25s;
}

#adminForm.cascade input:nth-of-type(2) {
    animation-delay: 0.35s;
}

#adminForm.cascade button {
    animation-delay: 0.50s;
}


/* =========================================================
   FORM ANIMATION
========================================================= */

@keyframes flowDown {

    0% {

        opacity:
            0;

        transform:
            translateY(-30px);
    }

    60% {

        opacity:
            1;

        transform:
            translateY(5px);
    }

    100% {

        opacity:
            1;

        transform:
            translateY(0);
    }
}


/* =========================================================
   LABELS
========================================================= */

label {

    color:
        white;

    display:
        block;

    font-weight:
        bold;

    margin-bottom:
        6px;
}


/* =========================================================
   INPUTS
========================================================= */

input,
select {

    width:
        100%;

    padding:
        11px;

    margin-bottom:
        14px;

    border-radius:
        8px;

    border:
        2px solid transparent;

    outline:
        none;

    font-size:
        1rem;

    background:
        rgba(255,255,255,0.9);

    transition:
        0.3s;
}


input:focus,
select:focus {

    border-color:
        gold;

    box-shadow:
        0 0 10px
        rgba(255,215,0,0.6);
}


/* =========================================================
   BUTTON
========================================================= */

button {

    width:
        100%;

    padding:
        12px;

    border:
        none;

    border-radius:
        6px;

    background:
        white;

    color:
        black;

    font-weight:
        bold;

    cursor:
        pointer;

    font-size:
        1rem;

    transition:
        0.3s;
}


button:hover {

    background:
        #ff8800;

    color:
        white;

    transform:
        translateY(-2px);
}


/* =========================================================
   ERROR
========================================================= */

.error {

    background:
        rgba(255,0,0,0.2);

    color:
        #ffdddd;

    padding:
        10px;

    margin:
        10px;

    border-radius:
        8px;

    text-align:
        center;

    border:
        1px solid red;
}


/* =========================================================
   ENROLLMENT LINK
========================================================= */

.enrollment-link {

    display:
        block;

    margin-top:
        12px;

    padding:
        11px;

    border-radius:
        7px;

    background:
        gold;

    color:
        #000;

    text-decoration:
        none;

    font-weight:
        bold;

    text-align:
        center;

    transition:
        0.3s;
}


.enrollment-link:hover {

    background:
        #ff8800;

    color:
        white;
}


/* =========================================================
   HIDDEN
========================================================= */

.hidden {

    display:
        none;
}


/* =========================================================
   FACE VERIFICATION SCREEN
========================================================= */

.face-screen {

    position:
        fixed;

    inset:
        0;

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

    text-align:
        center;

    z-index:
        9999;
}


.face-content {

    width:
        100%;

    max-width:
        420px;

    padding:
        30px;

    display:
        flex;

    flex-direction:
        column;

    align-items:
        center;
}


/* =========================================================
   CAMERA BOX
========================================================= */

.scan-box {

    width:
        280px;

    height:
        280px;

    border:
        1.5px solid #b83ce4;

    border-radius:
        18px;

    position:
        relative;

    display:
        flex;

    justify-content:
        center;

    align-items:
        center;

    overflow:
        hidden;

    background:
        #050509;

    box-shadow:
        0 0 25px
        rgba(184,60,228,0.18);
}


/* =========================================================
   CAMERA
========================================================= */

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
        none;
}


/* =========================================================
   FACE GUIDE
========================================================= */

.face-guide {

    position:
        absolute;

    width:
        145px;

    height:
        190px;

    border:
        2px solid
        rgba(184,60,228,0.75);

    border-radius:
        50%;

    pointer-events:
        none;

    box-shadow:
        0 0 20px
        rgba(184,60,228,0.2);
}


/* =========================================================
   SCANNING LINE
========================================================= */

.scan-line {

    position:
        absolute;

    left:
        15px;

    right:
        15px;

    height:
        2px;

    background:
        #b83ce4;

    box-shadow:
        0 0 8px
        #b83ce4;

    animation:
        scan
        1.8s ease-in-out infinite alternate;

    pointer-events:
        none;
}


@keyframes scan {

    from {
        top: 20px;
    }

    to {
        top: 255px;
    }
}


/* =========================================================
   SUCCESS
========================================================= */

.scan-box.success {

    border-color:
        #37c7c7;

    box-shadow:
        0 0 35px
        rgba(55,199,199,0.4);
}


.scan-box.success .face-guide,
.scan-box.success .scan-line {

    display:
        none;
}


/* =========================================================
   SUCCESS CHECK
========================================================= */

.success-check {

    display:
        none;

    font-size:
        90px;

    color:
        #37c7c7;

    font-weight:
        bold;
}


.scan-box.success
.success-check {

    display:
        block;

    animation:
        pop
        0.5s ease;
}


@keyframes pop {

    0% {

        transform:
            scale(0.4);

        opacity:
            0;
    }

    70% {

        transform:
            scale(1.1);
    }

    100% {

        transform:
            scale(1);

        opacity:
            1;
    }
}


/* =========================================================
   FACE TEXT
========================================================= */

.scan-title {

    margin-top:
        30px;

    font-size:
        17px;

    font-weight:
        600;
}


.scan-subtitle {

    margin-top:
        9px;

    color:
        rgba(255,255,255,0.48);

    font-size:
        12px;
}


/* =========================================================
   LOADING DOTS
========================================================= */

.loading-dots {

    margin-top:
        20px;

    display:
        flex;

    gap:
        6px;
}


.loading-dots span {

    width:
        6px;

    height:
        6px;

    background:
        #b83ce4;

    border-radius:
        50%;

    animation:
        dotPulse
        1s infinite;
}


.loading-dots span:nth-child(2) {
    animation-delay: 0.2s;
}


.loading-dots span:nth-child(3) {
    animation-delay: 0.4s;
}


@keyframes dotPulse {

    0%, 100% {

        opacity:
            0.2;

        transform:
            scale(0.7);
    }

    50% {

        opacity:
            1;

        transform:
            scale(1);
    }
}


/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 768px) {

    body {

        flex-direction:
            column;

        overflow-y:
            auto;
    }


    .left-bg {

        width:
            100%;

        height:
            35vh;

        min-height:
            220px;
    }


    .right-panel {

        width:
            100%;

        min-height:
            65vh;
    }


    .header h1 {

        font-size:
            1.1rem;

        flex-direction:
            column;
    }


    .header img {

        width:
            55px;

        height:
            55px;
    }


    .scan-box {

        width:
            250px;

        height:
            250px;
    }
}

</style>

</head>

<body>


<!-- =====================================================
     LEFT SIDE
====================================================== -->

<div class="left-bg"></div>


<!-- =====================================================
     RIGHT LOGIN SIDE
====================================================== -->

<div class="right-panel">

    <div class="container">


        <!-- HEADER -->

        <div class="header">

            <h1>

                <img
                    src="pics/ec.png"
                    alt="ODASCO Logo"
                >

                ODASCO VOTING SYSTEM

            </h1>

        </div>


        <!-- LOGIN TABS -->

        <div class="tabs">

            <div
                id="studentTab"
                class="tab active"
                tabindex="0"
            >
                Student Login
            </div>

            <div
                id="adminTab"
                class="tab"
                tabindex="0"
            >
                Admin Login
            </div>

        </div>


        <!-- ERROR / MESSAGE -->

        <?php if ($error_message): ?>

            <div class="error">

                <?= htmlspecialchars(
                    $error_message,
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

                <?php if (
                    isset($_SESSION['pending_enrollment_admin_id'])
                ): ?>

                    <a
                        class="enrollment-link"
                        href="admin_face_enrollment.php"
                    >
                        Enroll Administrator Face
                    </a>

                <?php endif; ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             STUDENT LOGIN FORM
        ================================================== -->

        <div
            id="studentForm"
            class="form-box cascade"
        >

            <form method="POST">

                <label>
                    Student ID
                </label>

                <input
                    type="text"
                    name="student_id"
                    placeholder="Enter your ID"
                    autocomplete="username"
                    required
                >


                <label>
                    Full Name
                </label>

                <input
                    type="text"
                    name="fullname"
                    placeholder="Enter full name"
                    required
                >


                <label>
                    Form
                </label>

                <select
                    name="form"
                    required
                >

                    <option value="">
                        Select Form
                    </option>

                    <option value="Form 1">
                        Form 1
                    </option>

                    <option value="Form 2">
                        Form 2
                    </option>

                    <option value="Form 3">
                        Form 3
                    </option>

                </select>


                <button
                    type="submit"
                    name="student_login"
                >
                    Login
                </button>

            </form>

        </div>


        <!-- =================================================
             ADMIN LOGIN FORM
        ================================================== -->

        <div
            id="adminForm"
            class="form-box hidden"
        >

            <form method="POST">

                <label>
                    Username
                </label>

                <input
                    type="text"
                    name="username"
                    placeholder="Enter username"
                    autocomplete="username"
                    required
                >


                <label>
                    Password
                </label>

                <input
                    type="password"
                    name="password"
                    placeholder="Enter password"
                    autocomplete="current-password"
                    required
                >


                <button
                    type="submit"
                    name="admin_login"
                >
                    Login
                </button>

            </form>

        </div>

    </div>

</div>


<?php if ($show_face_id): ?>

<!-- =====================================================
     REAL FACE VERIFICATION SCREEN

     THIS WAS MISSING FROM YOUR PREVIOUS LOGIN CODE.
====================================================== -->

<div
    id="faceScreen"
    class="face-screen"
>

    <div class="face-content">

        <div
            id="scanBox"
            class="scan-box"
        >

            <video
                id="camera"
                autoplay
                muted
                playsinline
            ></video>

            <div
                class="face-guide"
            ></div>

            <div
                class="scan-line"
            ></div>

            <div
                class="success-check"
            >
                ✓
            </div>

        </div>


        <div
            id="scanTitle"
            class="scan-title"
        >
            Loading face recognition...
        </div>


        <div
            id="scanSubtitle"
            class="scan-subtitle"
        >
            Please wait.
        </div>


        <div
            id="loadingDots"
            class="loading-dots"
        >

            <span></span>
            <span></span>
            <span></span>

        </div>

    </div>

</div>


<script>

/* =========================================================
   REAL FACE VERIFICATION
========================================================= */

const video =
    document.getElementById("camera");

const scanBox =
    document.getElementById("scanBox");

const scanTitle =
    document.getElementById("scanTitle");

const scanSubtitle =
    document.getElementById("scanSubtitle");

const loadingDots =
    document.getElementById("loadingDots");

let cameraStream =
    null;

let verificationInProgress =
    false;

let faceDetectionTimer =
    null;


/* =========================================================
   MODEL LOCATION
========================================================= */

const MODEL_URL =
    "./models";


/* =========================================================
   LOAD FACE MODELS
========================================================= */

async function loadFaceModels() {

    scanTitle.textContent =
        "Loading face recognition...";

    scanSubtitle.textContent =
        "Please wait.";

    /*
     * These three models are required to create
     * the 128-value face descriptor.
     */

    await faceapi.nets.ssdMobilenetv1.loadFromUri(
        MODEL_URL
    );

    await faceapi.nets.faceLandmark68Net.loadFromUri(
        MODEL_URL
    );

    await faceapi.nets.faceRecognitionNet.loadFromUri(
        MODEL_URL
    );

    scanTitle.textContent =
        "Face recognition ready";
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
            "Camera API is not available."
        );
    }

    scanTitle.textContent =
        "Starting camera...";

    scanSubtitle.textContent =
        "Please allow camera access.";

    cameraStream =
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
        cameraStream;

    video.style.display =
        "block";

    await video.play();

    await waitForVideo();

    scanTitle.textContent =
        "Look at the camera";

    scanSubtitle.textContent =
        "Place your face inside the guide.";

    loadingDots.style.display =
        "flex";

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

        const timer =
            setInterval(function() {

                if (
                    video.readyState >=
                        HTMLMediaElement.HAVE_CURRENT_DATA &&
                    video.videoWidth > 0 &&
                    video.videoHeight > 0
                ) {

                    clearInterval(timer);

                    resolve();
                }

            }, 100);

    });
}


/* =========================================================
   DETECT FACE
========================================================= */

async function detectFace() {

    if (
        verificationInProgress
    ) {

        return;
    }

    if (
        !cameraStream ||
        !video.videoWidth ||
        !video.videoHeight
    ) {

        faceDetectionTimer =
            setTimeout(
                detectFace,
                300
            );

        return;
    }

    try {

        const detection =
            await faceapi
                .detectSingleFace(
                    video,
                    new faceapi.SsdMobilenetv1Options({

                        minConfidence:
                            0.50
                    })
                )
                .withFaceLandmarks()
                .withFaceDescriptor();


        /* -------------------------------------------------
           NO FACE
        ------------------------------------------------- */

        if (!detection) {

            scanTitle.textContent =
                "Face not detected";

            scanSubtitle.textContent =
                "Move closer and look toward the camera.";

            faceDetectionTimer =
                setTimeout(
                    detectFace,
                    500
                );

            return;
        }


        /* -------------------------------------------------
           FACE FOUND
        ------------------------------------------------- */

        scanTitle.textContent =
            "Face detected";

        scanSubtitle.textContent =
            "Verifying your identity...";

        verificationInProgress =
            true;

        await sendDescriptorToServer(
            detection.descriptor
        );

    } catch (error) {

        console.error(
            "Face detection error:",
            error
        );

        verificationInProgress =
            false;

        scanTitle.textContent =
            "Face detection error";

        scanSubtitle.textContent =
            "Please remain in front of the camera.";

        faceDetectionTimer =
            setTimeout(
                detectFace,
                1000
            );
    }
}


/* =========================================================
   SEND FACE DESCRIPTOR TO SERVER
========================================================= */

async function sendDescriptorToServer(
    descriptor
) {

    try {

        const descriptorArray =
            Array.from(
                descriptor
            );


        /* -------------------------------------------------
           DESCRIPTOR MUST HAVE 128 VALUES
        ------------------------------------------------- */

        if (
            descriptorArray.length !== 128
        ) {

            throw new Error(
                "Invalid face descriptor length."
            );
        }


        const response =
            await fetch(
                "verify_face.php",
                {

                    method:
                        "POST",

                    headers:
                        {
                            "Content-Type":
                                "application/json"
                        },

                    body:
                        JSON.stringify({

                            descriptor:
                                descriptorArray

                        })
                }
            );


        if (!response.ok) {

            throw new Error(
                "Verification server returned an error."
            );
        }


        const result =
            await response.json();


        /* -------------------------------------------------
           FACE MATCH SUCCESS
        ------------------------------------------------- */

        if (result.success) {

            stopCamera();

            scanBox.classList.add(
                "success"
            );

            scanTitle.textContent =
                "Face recognized";

            scanSubtitle.textContent =
                "Identity verified successfully.";

            loadingDots.style.display =
                "none";


            setTimeout(function() {

                /*
                 * verify_face.php should create
                 * $_SESSION['admin_id'].
                 *
                 * Then the dashboard can verify
                 * that session normally.
                 */

                window.location.href =
                    "admin_dashboard.php";

            }, 1000);

            return;
        }


        /* -------------------------------------------------
           FACE MATCH FAILED
        ------------------------------------------------- */

        stopCamera();

        scanTitle.textContent =
            "Face not recognized";

        scanSubtitle.textContent =
            result.message ||
            "Identity verification failed.";

        loadingDots.style.display =
            "none";


        setTimeout(function() {

            window.location.href =
                "login.php";

        }, 2500);

    } catch (error) {

        console.error(
            "Verification error:",
            error
        );

        verificationInProgress =
            false;

        scanTitle.textContent =
            "Verification error";

        scanSubtitle.textContent =
            error.message ||
            "Unable to contact the verification server.";

        loadingDots.style.display =
            "none";
    }
}


/* =========================================================
   STOP CAMERA
========================================================= */

function stopCamera() {

    if (faceDetectionTimer) {

        clearTimeout(
            faceDetectionTimer
        );

        faceDetectionTimer =
            null;
    }

    if (!cameraStream) {

        return;
    }

    cameraStream
        .getTracks()
        .forEach(function(track) {

            track.stop();

        });

    video.srcObject =
        null;

    cameraStream =
        null;
}


/* =========================================================
   INITIALIZE
========================================================= */

async function initializeFaceVerification() {

    try {

        await loadFaceModels();

        await startCamera();

    } catch (error) {

        console.error(
            "Face initialization error:",
            error
        );

        scanTitle.textContent =
            "Face verification unavailable";

        scanSubtitle.textContent =
            error.message ||
            "The face recognition system could not be loaded.";

        loadingDots.style.display =
            "none";
    }
}


/* =========================================================
   START FACE VERIFICATION
========================================================= */

initializeFaceVerification();


/* =========================================================
   CLEANUP
========================================================= */

window.addEventListener(
    "beforeunload",
    stopCamera
);

</script>

<?php endif; ?>


<script>

/* =========================================================
   LOGIN TAB JAVASCRIPT
========================================================= */

const studentTab =
    document.getElementById(
        "studentTab"
    );

const adminTab =
    document.getElementById(
        "adminTab"
    );

const studentForm =
    document.getElementById(
        "studentForm"
    );

const adminForm =
    document.getElementById(
        "adminForm"
    );


/* =========================================================
   RESTART FORM ANIMATION
========================================================= */

function restartCascade(form) {

    form.classList.remove(
        "cascade"
    );

    void form.offsetWidth;

    form.classList.add(
        "cascade"
    );
}


/* =========================================================
   STUDENT TAB
========================================================= */

studentTab.addEventListener(
    "click",
    function() {

        adminForm.classList.add(
            "hidden"
        );

        studentForm.classList.remove(
            "hidden"
        );

        studentTab.classList.add(
            "active"
        );

        adminTab.classList.remove(
            "active"
        );

        restartCascade(
            studentForm
        );
    }
);


/* =========================================================
   ADMIN TAB
========================================================= */

adminTab.addEventListener(
    "click",
    function() {

        studentForm.classList.add(
            "hidden"
        );

        adminForm.classList.remove(
            "hidden"
        );

        adminTab.classList.add(
            "active"
        );

        studentTab.classList.remove(
            "active"
        );

        restartCascade(
            adminForm
        );
    }
);


/* =========================================================
   KEYBOARD ACCESSIBILITY
========================================================= */

studentTab.addEventListener(
    "keydown",
    function(e) {

        if (
            e.key === "Enter" ||
            e.key === " "
        ) {

            e.preventDefault();

            studentTab.click();
        }
    }
);


adminTab.addEventListener(
    "keydown",
    function(e) {

        if (
            e.key === "Enter" ||
            e.key === " "
        ) {

            e.preventDefault();

            adminTab.click();
        }
    }
);

</script>

</body>
</html>