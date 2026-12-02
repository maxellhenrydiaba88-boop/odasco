<?php
session_start();
require_once "config.php"; // config.php should contain PDO connection and clean_input() function

$error_message = "";

// ---------- STUDENT LOGIN ----------
if (isset($_POST['student_login'])) {

    $id   = clean_input($_POST['student_id']);
    $name = clean_input($_POST['fullname']);
    $form = clean_input($_POST['form']);

    // Fetch student from DB
    $stmt = $pdo->prepare("SELECT student_id, fullname, form, has_voted FROM students WHERE student_id = ? AND fullname = ? AND form = ?");
    $stmt->execute([$id, $name, $form]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        if ($student['has_voted'] == 1) {
            $error_message = "You have already voted. You cannot vote again.";
        } else {
            // Regenerate session ID to prevent session fixation
            session_regenerate_id(true);

            $_SESSION['student_id'] = $student['student_id'];
            $_SESSION['fullname']   = $student['fullname'];
            $_SESSION['form']       = $student['form'];

            header("Location: student_dashboard.php");
            exit;
        }
    } else {
        // Delay to prevent brute-force attacks
        sleep(2);
        $error_message = "Invalid student login details.";
    }
}

// ---------- ADMIN LOGIN ----------
if (isset($_POST['admin_login'])) {

    $username = clean_input($_POST['username']);
    $password = $_POST['password']; // raw password

    $stmt = $pdo->prepare("SELECT id, username, password FROM admins WHERE username = ?");
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);


    if ($admin && password_verify($password, $admin['password'])) {
        session_regenerate_id(true);

        $_SESSION['admin_id']       = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['is_admin'] = true;


        header("Location: admin_dashboard.php");
        exit;
    } else {
        sleep(2); // delay on failed login
        $error_message = "Invalid admin login details.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>ODASCO Voting Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            font-family: 'Segoe UI', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            border: 5px solid yellow;
            background-repeat: no-repeat;
            background-size: 35vw 85vh;
        }

        /* ===== BACKGROUND CAROUSEL ===== */
        .carousel {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
        }

        .slides {
            display: flex;
            width: 100%;
            height: 100%;
            animation: slide 7s infinite;
        }

        .slide {
            width: 100%;
            flex-shrink: 0;
        }

        .slide img {
            width: 100%;
            height: 100vh;
        }


        /* ===== Animation ===== */
        @keyframes slide {

            0%,
            30% {
                transform: translateX(0);
            }

            35%,
            60% {
                transform: translateX(-100%);
            }

            65%,
            100% {
                transform: translateX(-200%);
            }
        }

        .container {
            width: 90%;
            max-width: 400px;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 1em;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            margin-top: 5rem;
            padding-bottom: 20px;
        }

        .header {
            background: rgb(0, 255, 0, 0.3);
            color: black;
            text-align: center;
            padding: 15px;
        }

        .header h1 {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
        }

        .header img {
            width: 60%;
            height: 15vh;
            border-radius: 50%;
            border: 2px solid yellow;
        }

        .tabs {
            display: flex;
            background: #f0f0f0;
            border-bottom: 2px solid #ccc;
        }

        .tab {
            flex: 1;
            text-align: center;
            padding: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .tab.active {
            color: green;
            border-bottom: 3px solid red;
        }

        .form-box {
            padding: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input,
        select {
            width: 95%;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 6px;
            border: 1px solid #aaa;
            font-size: 1rem;
        }

        button {
            width: 100%;
            padding: 12px;
            font-size: 1.1rem;
            font-weight: bold;
            background: green;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: 0.3s;
        }

        button:hover {
            background: #008000cc;
        }

        .hidden {
            display: none;
        }

        .error {
            background: #ffcccc;
            color: #900;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 6px;
            text-align: center;
        }

        /* =========================
   TABLETS (max-width: 1024px)
========================= */
        @media (max-width: 1024px) {

            body {
                border-width: 3px;
                background-image: none;
                background-color: rgb(128, 250, 0);
            }

            .header img {
                width: 40%;
                height: 11vh;
                border-radius: 50%;
                border: 2px solid yellow;
            }

            .container {
                margin-top: 3rem;
            }

            .header h1 {
                gap: 15px;
                font-size: 1.4rem;
            }

            /* ===== BACKGROUND CAROUSEL ===== */
            .slide img {
                width: 120%;
                /* expand image width */
                margin-left: -10%;
                object-fit: cover;
            }
        }

        /* =========================
   MOBILE DEVICES (max-width: 768px)
========================= */
        @media (max-width: 768px) {

            body {
                padding: 10px;
                border-width: 2px;
                background-color: rgb(128, 250, 0);
            }

            .container {
                width: 95%;
                margin-top: 2rem;
                border-radius: 0.8em;
            }

            .header {
                padding: 12px;
            }

            .header h1 {
                flex-direction: column;
                gap: 8px;
                font-size: 1.2rem;
            }

            .header img {
                width: 45px;
                height: 45px;
            }

            input,
            select {
                width: 100%;
                font-size: 0.95rem;
            }

            button {
                font-size: 1rem;
                padding: 10px;
            }

            .slide img {
                width: 135%;
                margin-left: -17.5%;
                object-fit: cover;
            }
        }

        /* =========================
   SMALL PHONES (max-width: 480px)
========================= */
        @media (max-width: 480px) {

            body {
                border-width: 1px;
                background-color: rgb(128, 250, 0);
            }

            .container {
                margin-top: 1.2rem;
                max-width: 100%;
            }

            .header h1 {
                font-size: 1.05rem;
            }

            .tab {
                padding: 10px;
                font-size: 0.9rem;
            }

            .form-box {
                padding: 15px;
            }

            label {
                font-size: 0.9rem;
            }

            input,
            select {
                padding: 9px;
                font-size: 0.9rem;
            }

            button {
                font-size: 0.95rem;
            }

            .slide img {
                width: 90%;
                height: 20.5vh;
                margin-left: -15%;
                object-fit: cover;
            }
        }
    </style>
</head>

<body>
    <!-- BACKGROUND CAROUSEL ===== -->
    <div class="carousel">
        <div class="slides">
            <div class="slide">
                <img src="pics/entrance scroll.jpg" alt="Slide 1">
            </div>
            <div class="slide">
                <img src="pics/OIP.webp" alt="Slide 2">
            </div>
            <div class="slide">
                <img src="pics/hall.png" alt="Slide 3">
            </div>
        </div>
    </div>

    <!-- CONTAINER ===== -->
    <div class="container">
        <div class="header">
            <h1><img src="pics/ec.png" alt="logo"> ODASCO VOTING SYSTEM</h1>
        </div>

        <div class="tabs">
            <div id="studentTab" class="tab active">Student Login</div>
            <div id="adminTab" class="tab">Admin Login</div>
        </div>

        <?php if ($error_message): ?>
            <div class="error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <!-- Student Login -->
        <div id="studentForm" class="form-box">
            <form method="POST" action="">
                <label>Student ID</label>
                <input type="text" name="student_id" placeholder="Enter your ID" required>

                <label>Full Name</label>
                <input type="text" name="fullname" placeholder="Enter full name" required>

                <label>Form</label>
                <select name="form" required>
                    <option value="">Select Form</option>
                    <option value="Form 1">Form 1</option>
                    <option value="Form 2">Form 2</option>
                    <option value="Form 3">Form 3</option>
                </select>

                <button type="submit" name="student_login">Login</button>
            </form>
        </div>

        <!-- Admin Login -->
        <div id="adminForm" class="form-box hidden">
            <form method="POST" action="">
                <label>Username</label>
                <input type="text" name="username" placeholder="Enter username" required>

                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>

                <button type="submit" name="admin_login">Login</button>
            </form>
        </div>
    </div>

    <script>
        const studentTab = document.getElementById("studentTab");
        const adminTab = document.getElementById("adminTab");
        const studentForm = document.getElementById("studentForm");
        const adminForm = document.getElementById("adminForm");

        studentTab.onclick = () => {
            studentForm.classList.remove("hidden");
            adminForm.classList.add("hidden");
            studentTab.classList.add("active");
            adminTab.classList.remove("active");
        };
        adminTab.onclick = () => {
            adminForm.classList.remove("hidden");
            studentForm.classList.add("hidden");
            adminTab.classList.add("active");
            studentTab.classList.remove("active");
        };
    </script>

</body>

</html>







<?php
session_start();
require_once "config.php"; // config.php should contain PDO connection and clean_input() function

$error_message = "";

// ---------- STUDENT LOGIN ----------
if (isset($_POST['student_login'])) {

    $id   = clean_input($_POST['student_id']);
    $name = clean_input($_POST['fullname']);
    $form = clean_input($_POST['form']);

    // Fetch student from DB
    $stmt = $pdo->prepare("SELECT student_id, fullname, form, has_voted FROM students WHERE student_id = ? AND fullname = ? AND form = ?");
    $stmt->execute([$id, $name, $form]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        if ($student['has_voted'] == 1) {
            $error_message = "You have already voted. You cannot vote again.";
        } else {
            // Regenerate session ID to prevent session fixation
            session_regenerate_id(true);

            $_SESSION['student_id'] = $student['student_id'];
            $_SESSION['fullname']   = $student['fullname'];
            $_SESSION['form']       = $student['form'];

            header("Location: student_dashboard.php");
            exit;
        }
    } else {
        // Delay to prevent brute-force attacks
        sleep(2);
        $error_message = "Invalid student login details.";
    }
}

// ---------- ADMIN LOGIN ----------
if (isset($_POST['admin_login'])) {

    $username = clean_input($_POST['username']);
    $password = $_POST['password']; // raw password

    $stmt = $pdo->prepare("SELECT id, username, password FROM admins WHERE username = ?");
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);


    if ($admin && password_verify($password, $admin['password'])) {
        session_regenerate_id(true);

        $_SESSION['admin_id']       = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['is_admin'] = true;


        header("Location: admin_dashboard.php");
        exit;
    } else {
        sleep(2); // delay on failed login
        $error_message = "Invalid admin login details.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>ODASCO Voting Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body {
            font-family: 'Segoe UI', sans-serif;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            margin: 0;
            border: 5px solid yellow;
            background-image: url(pics/ec.png);
            background-repeat: no-repeat;
            background-size: 35vw 85vh;
        }

        /* ===== BACKGROUND CAROUSEL ===== */
        .carousel {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
        }

        .slides {
            display: flex;
            width: 160%;
            height: 100%;
            animation: slide 7s infinite;
        }

        .slide {
            width: 100%;
            flex-shrink: 0;
        }

        .slide img {
            width: 100%;
            height: 100vh;
            object-fit: contain;
            /* 👈 shrinks image */
        }


        /* ===== Animation ===== */
        @keyframes slide {

            0%,
            30% {
                transform: translateX(0);
            }

            35%,
            60% {
                transform: translateX(-100%);
            }

            65%,
            100% {
                transform: translateX(-200%);
            }
        }

        .container {
            width: 90%;
            max-width: 400px;
            background: rgba(255, 255, 255, 0.95);
            border-radius: 1em;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            overflow: hidden;
            margin-top: 5rem;
            padding-bottom: 20px;
        }

        .header {
            background: green;
            color: white;
            text-align: center;
            padding: 15px;
        }

        .header h1 {
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 20px;
        }

        .header img {
            width: 60%;
            height: 15vh;
            border-radius: 50%;
            border: 2px solid yellow;
        }

        .tabs {
            display: flex;
            background: #f0f0f0;
            border-bottom: 2px solid #ccc;
        }

        .tab {
            flex: 1;
            text-align: center;
            padding: 12px;
            font-weight: bold;
            cursor: pointer;
            transition: 0.3s;
        }

        .tab.active {
            color: green;
            border-bottom: 3px solid red;
        }

        .form-box {
            padding: 20px;
        }

        label {
            display: block;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input,
        select {
            width: 95%;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 6px;
            border: 1px solid #aaa;
            font-size: 1rem;
        }

        button {
            width: 100%;
            padding: 12px;
            font-size: 1.1rem;
            font-weight: bold;
            background: green;
            color: white;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: 0.3s;
        }

        button:hover {
            background: #008000cc;
        }

        .hidden {
            display: none;
        }

        .error {
            background: #ffcccc;
            color: #900;
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 6px;
            text-align: center;
        }

        /* =========================
   TABLETS (max-width: 1024px)
========================= */
        @media (max-width: 1024px) {

            body {
                border-width: 3px;
                background-image: none;
                background-color: rgb(128, 250, 0);
            }

            .header img {
                width: 40%;
                height: 11vh;
                border-radius: 50%;
                border: 2px solid yellow;
            }

            .container {
                margin-top: 3rem;
            }

            .header h1 {
                gap: 15px;
                font-size: 1.4rem;
            }

            /* ===== BACKGROUND CAROUSEL ===== */
            .slide img {
                width: 120%;
                /* expand image width */
                margin-left: -10%;
                object-fit: cover;
            }
        }

        /* =========================
   MOBILE DEVICES (max-width: 768px)
========================= */
        @media (max-width: 768px) {

            body {
                padding: 10px;
                border-width: 2px;
                background-color: rgb(128, 250, 0);
            }

            .container {
                width: 95%;
                margin-top: 2rem;
                border-radius: 0.8em;
            }

            .header {
                padding: 12px;
            }

            .header h1 {
                flex-direction: column;
                gap: 8px;
                font-size: 1.2rem;
            }

            .header img {
                width: 45px;
                height: 45px;
            }

            input,
            select {
                width: 100%;
                font-size: 0.95rem;
            }

            button {
                font-size: 1rem;
                padding: 10px;
            }

            .slide img {
                width: 135%;
                margin-left: -17.5%;
                object-fit: cover;
            }
        }

        /* =========================
   SMALL PHONES (max-width: 480px)
========================= */
        @media (max-width: 480px) {

            body {
                border-width: 1px;
                background-color: rgb(128, 250, 0);
            }

            .container {
                margin-top: 1.2rem;
                max-width: 100%;
            }

            .header h1 {
                font-size: 1.05rem;
            }

            .tab {
                padding: 10px;
                font-size: 0.9rem;
            }

            .form-box {
                padding: 15px;
            }

            label {
                font-size: 0.9rem;
            }

            input,
            select {
                padding: 9px;
                font-size: 0.9rem;
            }

            button {
                font-size: 0.95rem;
            }

            .slide img {
                width: 90%;
                height: 20.5vh;
                margin-left: -15%;
                object-fit: cover;
            }
        }
    </style>
</head>

<body>
    <!-- BACKGROUND CAROUSEL ===== -->
    <div class="carousel">
        <div class="slides">
            <div class="slide">
                <img src="pics/entrance scroll.jpg" alt="Slide 1">
            </div>
            <div class="slide">
                <img src="pics/OIP.webp" alt="Slide 2">
            </div>
            <div class="slide">
                <img src="pics/hall.png" alt="Slide 3">
            </div>
        </div>
    </div>

    <!-- CONTAINER ===== -->
    <div class="container">
        <div class="header">
            <h1><img src="pics/ec.png" alt="logo"> ODASCO VOTING SYSTEM</h1>
        </div>

        <div class="tabs">
            <div id="studentTab" class="tab active">Student Login</div>
            <div id="adminTab" class="tab">Admin Login</div>
        </div>

        <?php if ($error_message): ?>
            <div class="error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <!-- Student Login -->
        <div id="studentForm" class="form-box">
            <form method="POST" action="">
                <label>Student ID</label>
                <input type="text" name="student_id" placeholder="Enter your ID" required>

                <label>Full Name</label>
                <input type="text" name="fullname" placeholder="Enter full name" required>

                <label>Form</label>
                <select name="form" required>
                    <option value="">Select Form</option>
                    <option value="Form 1">Form 1</option>
                    <option value="Form 2">Form 2</option>
                    <option value="Form 3">Form 3</option>
                </select>

                <button type="submit" name="student_login">Login</button>
            </form>
        </div>

        <!-- Admin Login -->
        <div id="adminForm" class="form-box hidden">
            <form method="POST" action="">
                <label>Username</label>
                <input type="text" name="username" placeholder="Enter username" required>

                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>

                <button type="submit" name="admin_login">Login</button>
            </form>
        </div>
    </div>

    <script>
        const studentTab = document.getElementById("studentTab");
        const adminTab = document.getElementById("adminTab");
        const studentForm = document.getElementById("studentForm");
        const adminForm = document.getElementById("adminForm");

        studentTab.onclick = () => {
            studentForm.classList.remove("hidden");
            adminForm.classList.add("hidden");
            studentTab.classList.add("active");
            adminTab.classList.remove("active");
        };
        adminTab.onclick = () => {
            adminForm.classList.remove("hidden");
            studentForm.classList.add("hidden");
            adminTab.classList.add("active");
            studentTab.classList.remove("active");
        };
    </script>

</body>

</html>





33333333333333333333333333333333333333333333333333333333333333
<?php
session_start();
require_once "config.php"; // config.php should contain PDO connection and clean_input() function

$error_message = "";

// ---------- STUDENT LOGIN ----------
if (isset($_POST['student_login'])) {

    $id   = clean_input($_POST['student_id']);
    $name = clean_input($_POST['fullname']);
    $form = clean_input($_POST['form']);

    // Fetch student from DB
    $stmt = $pdo->prepare("SELECT student_id, fullname, form, has_voted FROM students WHERE student_id = ? AND fullname = ? AND form = ?");
    $stmt->execute([$id, $name, $form]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($student) {
        if ($student['has_voted'] == 1) {
            $error_message = "You have already voted. You cannot vote again.";
        } else {
            // Regenerate session ID to prevent session fixation
            session_regenerate_id(true);

            $_SESSION['student_id'] = $student['student_id'];
            $_SESSION['fullname']   = $student['fullname'];
            $_SESSION['form']       = $student['form'];

            header("Location: student_dashboard.php");
            exit;
        }
    } else {
        // Delay to prevent brute-force attacks
        sleep(2);
        $error_message = "Invalid student login details.";
    }
}

// ---------- ADMIN LOGIN ----------
if (isset($_POST['admin_login'])) {

    $username = clean_input($_POST['username']);
    $password = $_POST['password']; // raw password

    $stmt = $pdo->prepare("SELECT id, username, password FROM admins WHERE username = ?");
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);


    if ($admin && password_verify($password, $admin['password'])) {
        session_regenerate_id(true);

        $_SESSION['admin_id']       = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['is_admin'] = true;


        header("Location: admin_dashboard.php");
        exit;
    } else {
        sleep(2); // delay on failed login
        $error_message = "Invalid admin login details.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>ODASCO Voting Login</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
     body {
    font-family: "Poppins", Segoe UI, sans-serif;
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 100vh;
    margin: 0;
    border: 6px solid gold;
    background: linear-gradient(135deg, #0f3d0f, #1f8f1f, #2ecc71);
    color: white;
    
}

/* ===== BACKGROUND CAROUSEL ===== */
.carousel {
    position: fixed;
    inset: 0;
    z-index: -2;
    overflow: hidden;
}

.slide img {
    width: 100%;
    height: 100vh;
    object-fit: cover;
    filter: brightness(0.35) blur(1px);
}

/* ===== GLASS LOGIN BOX ===== */
.container {
    width: 95%;
    max-width: 420px;
    background: rgba(255, 255, 255, 0.18);
    backdrop-filter: blur(12px);
    border-radius: 20px;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.6);
    padding-bottom: 20px;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

/* HEADER */
.header {
    background: linear-gradient(90deg, gold, #00ff00);
    color: black;
    text-align: center;
    padding: 18px;
    border-radius: 20px 20px 0 0;
    font-weight: bold;
}

.header h1 {
    margin: 0;
    font-size: 1.3rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
}

.header img {
    width: 55px;
    height: 55px;
    border-radius: 50%;
    border: 3px solid white;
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
    border-radius: 0 0 12px 12px;
}

.tab:hover {
    background: rgba(255,255,255,0.2);
}

/* FORM AREA */
.form-box {
    padding: 22px;
}

/* LABELS */
label {
    display: block;
    font-weight: bold;
    margin-bottom: 6px;
    font-size: 0.95rem;
}

/* INPUTS */
input, select {
    width: 100%;
    padding: 11px;
    margin-bottom: 14px;
    border-radius: 8px;
    border: none;
    outline: none;
    font-size: 1rem;
    background: rgba(255,255,255,0.85);
    box-shadow: inset 0 0 6px rgba(0,0,0,0.2);
}

/* BUTTON */
button {
    width: 100%;
    padding: 13px;
    font-size: 1.1rem;
    font-weight: bold;
    background: linear-gradient(90deg, #00ff00, gold);
    color: black;
    border: none;
    border-radius: 12px;
    cursor: pointer;
    transition: 0.3s;
    box-shadow: 0 5px 15px rgba(0,0,0,0.4);
}

button:hover {
    transform: scale(1.02);
    background: linear-gradient(90deg, gold, #00ff00);
}

/* ERROR MESSAGE */
.error {
    background: rgba(255,0,0,0.2);
    color: #ffdddd;
    padding: 10px;
    margin: 10px;
    border-radius: 8px;
    text-align: center;
    border: 1px solid red;
}

/* HIDE FORM */
.hidden {
    display: none;
}

/* MOBILE FIX */
@media (max-width: 768px) {
    .header h1 {
        font-size: 1.1rem;
        flex-direction: column;
    }
    .header img {
        width: 45px;
        height: 45px;
    }
}}
    </style>
</head>

<body>
    <!-- BACKGROUND CAROUSEL ===== -->
    <div class="carousel">
        <div class="slides">
            <div class="slide">
                <img src="pics/entrance scroll.jpg" alt="Slide 1">
            </div>
            <div class="slide">
                <img src="pics/OIP.webp" alt="Slide 2">
            </div>
            <div class="slide">
                <img src="pics/hall.png" alt="Slide 3">
            </div>
        </div>
    </div>

    <!-- CONTAINER ===== -->
    <div class="container">
        <div class="header">
            <h1><img src="pics/ec.png" alt="logo"> ODASCO VOTING SYSTEM</h1>
        </div>

        <div class="tabs">
            <div id="studentTab" class="tab active">Student Login</div>
            <div id="adminTab" class="tab">Admin Login</div>
        </div>

        <?php if ($error_message): ?>
            <div class="error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <!-- Student Login -->
        <div id="studentForm" class="form-box">
            <form method="POST" action="">
                <label>Student ID</label>
                <input type="text" name="student_id" placeholder="Enter your ID" required>

                <label>Full Name</label>
                <input type="text" name="fullname" placeholder="Enter full name" required>

                <label>Form</label>
                <select name="form" required>
                    <option value="">Select Form</option>
                    <option value="Form 1">Form 1</option>
                    <option value="Form 2">Form 2</option>
                    <option value="Form 3">Form 3</option>
                </select>

                <button type="submit" name="student_login">Login</button>
            </form>
        </div>

        <!-- Admin Login -->
        <div id="adminForm" class="form-box hidden">
            <form method="POST" action="">
                <label>Username</label>
                <input type="text" name="username" placeholder="Enter username" required>

                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>

                <button type="submit" name="admin_login">Login</button>
            </form>
        </div>
    </div>

    <script>
        const studentTab = document.getElementById("studentTab");
        const adminTab = document.getElementById("adminTab");
        const studentForm = document.getElementById("studentForm");
        const adminForm = document.getElementById("adminForm");

        studentTab.onclick = () => {
            studentForm.classList.remove("hidden");
            adminForm.classList.add("hidden");
            studentTab.classList.add("active");
            adminTab.classList.remove("active");
        };
        adminTab.onclick = () => {
            adminForm.classList.remove("hidden");
            studentForm.classList.add("hidden");
            adminTab.classList.add("active");
            studentTab.classList.remove("active");
        };
    </script>

</body>

</html>

