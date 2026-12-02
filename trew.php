




<?php

session_start();

require_once "config.php";

/* ERROR MESSAGE */
$error_message = "";

/*SHOW FAKE FACE ID? */
$show_face_id = false;

/*STUDENT LOGIN */
if (isset($_POST['student_login'])) {

    $id   = clean_input($_POST['student_id']);
    $name = clean_input($_POST['fullname']);
    $form = clean_input($_POST['form']);

    /*FIND STUDENT */

    $stmt = $pdo->prepare("
        SELECT student_id, fullname, form, has_voted
        FROM students
        WHERE student_id = ?
        AND fullname = ?
        AND form = ?
    ");

    $stmt->execute([
        $id,
        $name,
        $form
    ]);

    $student = $stmt->fetch(PDO::FETCH_ASSOC);


    /*STUDENT FOUND */
    if ($student) {

        /*CHECK IF STUDENT HAS ALREADY VOTED */
        if ($student['has_voted'] == 1) {

            $error_message =
                "You have already voted. You cannot vote again.";

        } else {

            /*REGENERATE SESSION ID */
            session_regenerate_id(true);

            /* SAVE STUDENT SESSION */
            $_SESSION['student_id'] =
                $student['student_id'];

            $_SESSION['fullname'] =
                $student['fullname'];

            $_SESSION['form'] =
                $student['form'];

            /* | GO TO STUDENT DASHBOARD */
            header("Location: student_dashboard.php");

            exit;
        }

    } else {

        /*FAILED STUDENT LOGIN */
        sleep(2);

        $error_message =
            "Invalid student login details.";
    }
}

/*ADMIN LOGIN */
if (isset($_POST['admin_login'])) {

    $username =
        clean_input($_POST['username']);

    /*DO NOT CLEAN PASSWORD */
    $password =
        $_POST['password'];

    /* FIND ADMIN */
    $stmt = $pdo->prepare("
        SELECT
            id,
            username,
            password,
            failed_attempts,
            locked_until
        FROM admins
        WHERE username = ?
        LIMIT 1
    ");

    $stmt->execute([
        $username
    ]);

    $admin =
        $stmt->fetch(PDO::FETCH_ASSOC);


    /* ADMIN NOT FOUND (We don't reveal whether the username exists.) */
    if (!$admin) {

        /* Small delay to make automated guessing harder */
        sleep(2);

        $error_message =
            "Invalid username or password.";

    } else {

        /* CHECK IF ACCOUNT IS CURRENTLY LOCKED */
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


            /*IF LOCK PERIOD HAS EXPIRED (Reset the failed attempts.)*/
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

            /*VERIFY PASSWORD */
            if (
                password_verify(
                    $password,
                    $admin['password']
                )
            ) {


                /*SUCCESSFUL LOGIN (Reset failed attempts.) */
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


                /*REGENERATE SESSION ID */
                session_regenerate_id(true);

                /*SAVE ADMIN SESSION */
                $_SESSION['admin_id'] =
                    $admin['id'];

                $_SESSION['admin_username'] =
                    $admin['username'];

                $_SESSION['is_admin'] =
                    true;

                /* START FAKE FACE ID */
                $show_face_id = true;

            } else {

                /*WRONG PASSWORD */
                $failed_attempts =
                    (int)$admin['failed_attempts'] + 1;

                /* THREE FAILED ATTEMPTS */
                if ($failed_attempts >= 5) {

                    /* LOCK ACCOUNT FOR 2 MINUTES */
                    $locked_until =
                        date(
                            'Y-m-d H:i:s',
                            time() + (2 * 60)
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

                    /* SAVE FAILED ATTEMPT */
                    $update = $pdo->prepare("
                        UPDATE admins
                        SET failed_attempts = ?
                        WHERE id = ?
                    ");

                    $update->execute([
                        $failed_attempts,
                        $admin['id']
                    ]);


                    /* SHOW REMAINING ATTEMPTS */
                    $remaining_attempts =
                        3 - $failed_attempts;

                    $error_message =
                        "Invalid username or password. "
                        . $remaining_attempts
                        . " attempt(s) remaining.";
                }

                /* SMALL DELAY */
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

<style>

/* GLOBAL */
* {
    box-sizing: border-box;
}

/* BODY */
body {
    font-family: Arial, sans-serif;
    margin: 0;
    min-height: 100vh;
    border: 6px solid gold;
    display: flex;
    overflow: hidden;
    background: #023f02;
}

/* LEFT BACKGROUND */
.left-bg {
    width: 60%;
    height: 105vh;
    background-image: url("pics/OIP.webp");
    background-size: cover;
    background-repeat: no-repeat;
    background-position: 50% 50%;
    animation: backgroundZoom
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
        background-image: url("pics/ec.png");
        background-position: 50% 20%;
    }
}

/* RIGHT PANEL */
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


/* LOGIN CONTAINER */
.container {
    width: 95%;
    max-width: 420px;
    background: rgba(255,255,255,0.18);
    backdrop-filter: blur(12px);
    border-radius: 20px;
    box-shadow: 0 10px 30px
        rgba(0,0,0,0.6);

    border: 1px solid
        rgba(255,255,255,0.25);
    overflow: hidden;
    animation:
        loginAppear
        0.9s
        cubic-bezier(.22,1,.36,1);
}


/*
|--------------------------------------------------------------------------
| INITIAL LOGIN CARD ANIMATION
|--------------------------------------------------------------------------
*/

@keyframes loginAppear {

    0% {
        opacity: 0;
        transform: translateX(80px)
            scale(0.96);

        filter: blur(8px);
    }

    100% {
        opacity: 1;
        transform: translateX(0)
            scale(1);

        filter: blur(0);
    }
}

/* SUBTLE HOVER EFFECT */
.container {
    transition:
        transform 0.35s ease,
        box-shadow 0.35s ease;
}

.container:hover {
    transform: translateY(-4px);
    box-shadow:
        0 16px 40px
        rgba(0,0,0,0.7),

        0 0 20px
        rgba(255,215,0,0.15);
}

/* HEADER */
.header {
    background: #006400;
    color: white;
    padding: 15px;
    border-bottom: 4px solid gold;
}

.header h1 {
    margin: 0;
    font-size: 1.5rem;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    gap: 12px;
}

.header img {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    border:3px solid yellow;
    object-fit: cover;
}

/* TABS */
.tabs {
    display: flex;
    background: rgba(0,0,0,0.4);
}

.tab {
    flex: 1;
    text-align: center;
    padding: 12px;
    font-weight: bold;
    cursor: pointer;
    color: white;
    transition: 0.3s;
}

.tab.active {
    background: gold;
    color: black;
}

.tab:hover {
    background:
        rgba(255,255,255,0.2);
}

/* FORM */
.form-box {
    padding: 22px;
}


/* =========================================================
   FORM CASCADE ANIMATION
========================================================= */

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

/*ALL FORM ELEMENTS START HIDDEN */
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


/*
|--------------------------------------------------------------------------
| STUDENT FORM
|
| The elements flow:
|
| Student ID label
| Student ID input
| Full Name label
| Full Name input
| Form label
| Form select
| Login button
|--------------------------------------------------------------------------
*/

#studentForm.cascade label:nth-of-type(1) {
    animation-delay:
        0.05s;
}

#studentForm.cascade input:nth-of-type(1) {
    animation-delay:
        0.15s;
}

#studentForm.cascade label:nth-of-type(2) {
    animation-delay:
        0.25s;
}

#studentForm.cascade input:nth-of-type(2) {
    animation-delay:
        0.35s;
}

#studentForm.cascade label:nth-of-type(3) {
    animation-delay:
        0.45s;
}

#studentForm.cascade select {
    animation-delay:
        0.55s;
}

#studentForm.cascade button {
    animation-delay:
        0.70s;
}

/*
|--------------------------------------------------------------------------
| ADMIN FORM
|
| The elements flow:
|
| Username label
| Username input
| Password label
| Password input
| Login button
|--------------------------------------------------------------------------
*/

#adminForm.cascade label:nth-of-type(1) {
    animation-delay:
        0.05s;
}

#adminForm.cascade input:nth-of-type(1) {
    animation-delay:
        0.15s;
}

#adminForm.cascade label:nth-of-type(2) {
    animation-delay:
        0.25s;
}

#adminForm.cascade input:nth-of-type(2) {
    animation-delay:
        0.35s;
}

#adminForm.cascade button {
    animation-delay:
        0.50s;
}

/*FLOW DOWN ANIMATION */

@keyframes flowDown {

    0% {
        opacity: 0;
        transform: translateY(-30px);
    }

    60% {
        opacity: 1;
        transform: translateY(5px);
    }

    100% {
        opacity: 1;
        transform: translateY(0);
    }
}

/*  LABELS */
label {
    color: white;
    display: block;
    font-weight: bold;
    margin-bottom: 6px;
}

/* INPUTS & SELECT */
input,
select {
    width: 100%;
    padding: 11px;
    margin-bottom: 14px;
    border-radius: 8px;
    border: 2px solid transparent;
    outline: none;
    font-size: 1rem;
    background: rgba(255,255,255,0.9);
    transition: 0.3s;
}

input:focus,
select:focus {
    border-color: gold;
    box-shadow: 0 0 10px rgba(255,215,0,0.6);
}

/* BUTTON */
button {
    width: 100%;
    padding: 12px;
    border: none;
    border-radius: 6px;
    background: white;
    color: black;
    font-weight: bold;
    cursor: pointer;
    font-size: 1rem;
    transition: 0.3s;
}

button:hover {
    background: #ff8800;
    color: white;
    transform: translateY(-2px);
}

/* ERROR */
.error {
    background: rgba(255,0,0,0.2);
    color: #ffdddd;
    padding: 10px;
    margin: 10px;
    border-radius: 8px;
    text-align: center;
    border: 1px solid red;
}

/* HIDDEN */
.hidden {
    display: none;
}

/* FACE ID SCREEN */
.face-screen {
    position: fixed;
    inset: 0;
    background: #10101b;
    color: white;
    display: flex;
    justify-content: center;
    align-items: center;
    text-align: center;
    z-index: 9999;
}

.face-content {
    width: 100%;
    max-width: 90px;
    padding: 30px;
    display: flex;
    flex-direction: column;
    align-items: center;
}

/* FACE SCAN BOX */
.scan-box {
    width: 145px;
    height: 145px;
    border:1.5px solid  #b83ce4;
    border-radius: 18px;
    position: relative;
    display: flex;
    justify-content: center;
    align-items: center;
    overflow: hidden;

    box-shadow: 0 0 25px
        rgba(184,60,228,0.18),

        inset 0 0 20px
        rgba(184,60,228,0.04);
}

/* FACE OUTLINE */
.face-outline {
    width: 70px;
    height: 95px;
    border: 1px solid rgba(184,60,228,0.7);
    border-radius: 50%;
    position: relative;
}

/* EYES */
.face-outline::before,
.face-outline::after {
    content: "";
    position: absolute;
    width: 4px;
    height: 4px;
    background: #b83ce4;
    border-radius: 50%;
    top: 38px;
}

.face-outline::before {
    left: 17px;
}

.face-outline::after {
 right: 17px;
}

/* NOSE */
.nose {
    position: absolute;
    width: 1px;
    height: 11px;
    background: rgba(184,60,228,0.7);
    left: 50%;
    top: 42px;
}

/* MOUTH */
.mouth {
    position: absolute;
    width: 20px;
    height: 9px;
    border-bottom:1px solid rgba(184,60,228,0.7);
    border-radius: 50%;
    left: 50%;
    transform:translateX(-50%);
    top: 57px;
}

/* SCAN LINE */
.scan-line {
    position: absolute;
    left: 8px;
    right: 8px;
    height: 1.5px;
    background: #b83ce4;
    box-shadow:0 0 8px #b83ce4;
    animation:scan 1.8s ease-in-out infinite alternate;
}

@keyframes scan {
    from {
        top: 20px;
    }

    to {
        top: 123px;
    }
}

/* SUCCESS STATE */
.scan-box.success {
    border-color: #37c7c7;
    box-shadow:0 0 35px rgba(55,199,199,0.4);
}

.scan-box.success
.face-outline,

.scan-box.success
.scan-line {
    display: none;
}


/* CHECK MARK */
.success-check {
    display: none;
    font-size: 62px;
    color: #37c7c7;
    font-weight: bold;
}

.scan-box.success
.success-check {
    display: block;
    animation:pop 0.5s ease;
}


@keyframes pop {

    0% {
        transform:scale(0.4);
        opacity: 0;
    }

    70% {
        transform:scale(1.1);
    }

    100% {
        transform: scale(1);
        opacity: 1;
    }
}

/* FACE ID TEXT */
.scan-title {
    margin-top: 30px;
    font-size: 15px;
    font-weight: 600;
}

.scan-subtitle {
    margin-top: 9px;
    color: rgba(255,255,255,0.48);
    font-size: 10px;
}

/* LOADING DOTS */
.loading-dots {
    margin-top: 20px;
    display: flex;
    gap: 6px;
}

.loading-dots span {
    width: 6px;
    height: 6px;
    background: #b83ce4;
    border-radius: 50%;
    animation:dotPulse 1s infinite;
}

.loading-dots span:nth-child(2) {
    animation-delay: 0.2s;
}

.loading-dots span:nth-child(3) {
    animation-delay:0.4s;
}

@keyframes dotPulse {
    0%, 100% {
        opacity: 0.2;

        transform:scale(0.7);
    }

    50% {
        opacity: 1;
        transform:scale(1);
    }
}


/* =========================================================
   MOBILE
========================================================= */

@media (max-width: 768px) {

    body {

        flex-direction: column;

        overflow-y: auto;
    }


    .left-bg {

        width: 100%;

        height: 35vh;

        min-height: 220px;
    }


    .right-panel {

        width: 100%;

        min-height: 65vh;
    }


    .header h1 {

        font-size: 1.1rem;

        flex-direction: column;
    }


    .header img {

        width: 55px;

        height: 55px;
    }
}

</style>

</head>


<body>


<!-- =====================================================
     LEFT BACKGROUND
===================================================== -->

<div class="left-bg"></div>


<!-- =====================================================
     RIGHT LOGIN PANEL
===================================================== -->

<div class="right-panel">

    <div class="container">


        <!-- =================================================
             HEADER
        ================================================== -->

        <div class="header">

            <h1>

                <img
                    src="pics/ec.png"
                    alt="ODASCO Logo"
                >

                ODASCO VOTING SYSTEM

            </h1>

        </div>


        <!-- =================================================
             TABS
        ================================================== -->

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


        <!-- =================================================
             ERROR MESSAGE
        ================================================== -->

        <?php if ($error_message): ?>

            <div class="error">

                <?php

                echo htmlspecialchars(
                    $error_message
                );

                ?>

            </div>

        <?php endif; ?>


        <!-- =================================================
             STUDENT FORM
        ================================================== -->

        <div
            id="studentForm"
            class="form-box cascade"
        >

            <form
                method="POST"
                class="login-form"
            >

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
             ADMIN FORM
        ================================================== -->

        <div
            id="adminForm"
            class="form-box hidden"
        >

            <form
                method="POST"
                class="login-form"
            >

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
     FAKE FACE ID SCREEN
===================================================== -->

<section
    class="face-screen"
    id="faceScreen"
>

    <div class="face-content">


        <!-- FACE SCAN BOX -->

        <div
            class="scan-box"
            id="scanBox"
        >

            <div class="face-outline">

                <div class="nose"></div>

                <div class="mouth"></div>

            </div>


            <div
                class="scan-line"
            ></div>


            <div
                class="success-check"
            >
                ✓
            </div>

        </div>


        <!-- TITLE -->

        <div
            class="scan-title"
            id="scanTitle"
        >
            Scanning Details...
        </div>


        <!-- SUBTITLE -->

        <div
            class="scan-subtitle"
            id="scanSubtitle"
        >
            Please wait while your identity is verified
        </div>


        <!-- LOADING DOTS -->

        <div
            class="loading-dots"
            id="loadingDots"
        >

            <span></span>

            <span></span>

            <span></span>

        </div>

    </div>

</section>


<script>

/* =========================================================
   FAKE FACE ID
========================================================= */

const scanBox =
    document.getElementById(
        "scanBox"
    );

const scanTitle =
    document.getElementById(
        "scanTitle"
    );

const scanSubtitle =
    document.getElementById(
        "scanSubtitle"
    );

const loadingDots =
    document.getElementById(
        "loadingDots"
    );


/*
|--------------------------------------------------------------------------
| WAIT 4 SECONDS
|--------------------------------------------------------------------------
*/

setTimeout(function() {


    /*
    |--------------------------------------------------------------------------
    | FACE RECOGNIZED
    |--------------------------------------------------------------------------
    */

    scanBox.classList.add(
        "success"
    );


    scanTitle.textContent =
        "Face recognized";


    scanSubtitle.textContent =
        "Identity verified successfully";


    loadingDots.style.display =
        "none";


    /*
    |--------------------------------------------------------------------------
    | GO TO ADMIN DASHBOARD
    |--------------------------------------------------------------------------
    */

    setTimeout(function() {

        window.location.href =
            "admin_dashboard.php";

    }, 1000);


}, 4000);

</script>


<?php endif; ?>


<script>

/* =========================================================
   LOGIN TABS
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
   RESTART CASCADE ANIMATION
========================================================= */

function restartCascade(form) {

    /*
    |--------------------------------------------------------------------------
    | Remove animation class
    |--------------------------------------------------------------------------
    */

    form.classList.remove(
        "cascade"
    );


    /*
    |--------------------------------------------------------------------------
    | Force browser to recalculate layout
    |
    | This allows the animation to restart every time.
    |--------------------------------------------------------------------------
    */

    void form.offsetWidth;


    /*
    |--------------------------------------------------------------------------
    | Add animation class again
    |--------------------------------------------------------------------------
    */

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


        /*
        |--------------------------------------------------------------------------
        | HIDE ADMIN
        |--------------------------------------------------------------------------
        */

        adminForm.classList.add(
            "hidden"
        );


        /*
        |--------------------------------------------------------------------------
        | SHOW STUDENT
        |--------------------------------------------------------------------------
        */

        studentForm.classList.remove(
            "hidden"
        );


        /*
        |--------------------------------------------------------------------------
        | CHANGE ACTIVE TAB
        |--------------------------------------------------------------------------
        */

        studentTab.classList.add(
            "active"
        );

        adminTab.classList.remove(
            "active"
        );


        /*
        |--------------------------------------------------------------------------
        | START CASCADE
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | HIDE STUDENT
        |--------------------------------------------------------------------------
        */

        studentForm.classList.add(
            "hidden"
        );


        /*
        |--------------------------------------------------------------------------
        | SHOW ADMIN
        |--------------------------------------------------------------------------
        */

        adminForm.classList.remove(
            "hidden"
        );


        /*
        |--------------------------------------------------------------------------
        | CHANGE ACTIVE TAB
        |--------------------------------------------------------------------------
        */

        adminTab.classList.add(
            "active"
        );

        studentTab.classList.remove(
            "active"
        );


        /*
        |--------------------------------------------------------------------------
        | START CASCADE
        |--------------------------------------------------------------------------
        */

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