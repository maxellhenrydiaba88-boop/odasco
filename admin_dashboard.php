
<?php
session_start();
require_once "config.php";

// === ADMIN ACCESS CONTROL === //
if (
    !isset($_SESSION['admin_id']) ||
    !isset($_SESSION['admin_username']) ||
    !isset($_SESSION['is_admin']) ||
    $_SESSION['is_admin'] !== true
) {
    header("Location: login.php");
    exit;
}

$admin_username = htmlspecialchars(
    $_SESSION['admin_username'],
    ENT_QUOTES,
    'UTF-8'
);
?>

<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Dashboard</title>

<link rel="icon" type="image/png" href="pics/favicon.png">
<meta name="theme-color" content="#023202">

<style>

/* === GLOBAL SETTINGS === */
* {
    box-sizing: border-box;
}

html {
    width: 100%;
    overflow-x: hidden;
}

body {
    font-family: "Segoe UI", Arial, sans-serif;
    margin: 0;
    padding: 0;
    width: 100%;
    background: #f2f4f6;
    overflow-x: hidden;
}

/* === HEADER === */
.top-header {
    min-height: 90px;
    width: 100%;
    background: rgb(2, 50, 2);
    color: white;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 20px;
    border-bottom: 4px solid gold;
    position: sticky;
    top: 0;
    z-index: 1000;
    gap: 15px;
}

.header-left {
    flex-shrink: 0;
}

.header-left img {
    width: 65px;
    height: 65px;
    border-radius: 50%;
    border: 3px solid gold;
    object-fit: cover;
    display: block;
}

.header-center {
    flex: 1;
    text-align: center;
    min-width: 0;
}

.header-center h1 {
    font-size: 1.6rem;
    letter-spacing: 1px;
    margin: 0;
    line-height: 1.3;
}

.header-right {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 12px;
    flex-shrink: 0;
}

.header-right p {
    font-size: 1rem;
    font-weight: bold;
    margin: 0;
    white-space: nowrap;
}

.sidebar-toggle {
    display: none;
    background: rgb(226, 226, 3);
    color: black;
    border: none;
    padding: 6px 12px;
    font-size: 1.3rem;
    cursor: pointer;
    border-radius: 5px;
}

/* === MAIN LAYOUT === */
main {
    display: flex;
    min-height: calc(100vh - 90px);
    width: 100%;
}

/* === SIDEBAR === */
aside {
    width: 240px;
    min-width: 240px;
    background: #002000;
    color: white;
    min-height: calc(100vh - 90px);
    padding-top: 20px;
    border-right: 3px solid gold;
    position: relative;
    flex-shrink: 0;
}

aside h2 {
    text-align: center;
    font-size: 1.2rem;
    margin-bottom: 15px;
    border-bottom: 1px solid gold;
    padding-bottom: 10px;
}

aside ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

aside li {
    padding: 12px 18px;
    font-size: 1.05rem;
    border-bottom: 1px solid rgba(255,255,255,0.1);
    transition: 0.2s;
}

aside li:hover {
    background: rgb(0, 0, 0);
    border-left: 6px solid gold;
    padding-left: 9px;
    border-radius: 7px;
}

aside a {
    color: white;
    text-decoration: none;
    display: block;
}

/* === SIDEBAR FOOTER === */
aside .footer {
    font-size: .8rem;
    text-align: center;
    padding: 10px;
    border-top: 1px solid gold;
    margin-top: 30px;
    line-height: 1.7;
}

/* === CONTENT AREA === */
section {
    flex: 1;
    min-width: 0;
    background: rgb(255, 255, 255);
    padding: 30px;
}

/* === DASHBOARD GRID === */
.grid-menu {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(230px, 1fr));
    gap: 30px;
    width: 100%;
}

/* === DASHBOARD CARDS === */
.card {
    height: 260px;
    min-width: 0;
    border-radius: 12px;
    background: #003300;
    color: white;
    box-shadow: 0 6px 15px rgba(10, 10, 10);
    background-repeat: no-repeat;
    background-size: cover;
    background-position: center;
    position: relative;
    transition: 0.2s;
    text-decoration: none;
    display: block;
    overflow: hidden;
    opacity: 0;
    animation: summaryCardSlideIn 0.85s ease-out forwards;
}

/* === STAGGERED ANIMATION DELAYS === */
.card1 {
    animation-delay: 0.10s;
}

.card2 {
    animation-delay: 0.35s;
}

.card3 {
    animation-delay: 0.60s;
}

.card4 {
    animation-delay: 0.85s;
}

.card5 {
    animation-delay: 1.10s;
}

.card6 {
    animation-delay: 1.35s;
}

/* === LEFT-TO-RIGHT ANIMATION === */
@keyframes summaryCardSlideIn {

    from {
        opacity: 0;
        transform: translateX(-65px);
    }

    to {
        opacity: 1;
        transform: translateX(0);
    }

}

/* === CARD OVERLAY === */
.card::after {
    content: "";
    position: absolute;
    inset: 0;
    border-radius: 12px;

    background: linear-gradient(
        to bottom,
        rgba(0, 0, 0, 0.35) 73%,
        rgba(0, 50, 0) 25%
    );

    pointer-events: none;
}

/* === CARD HEADINGS === */
.card h3 {
    position: absolute;
    bottom: -6px;
    left: 15px;
    right: 10px;
    z-index: 2;
    font-size: 1.4rem;
    font-weight: bold;
    overflow-wrap: anywhere;
}

/* === CARD HOVER === */
.card:hover {
    border: 3px solid gold;
    transform: translateY(-4px);
}

/* === BACKGROUND IMAGES === */
.card1 {
    background-image: url("pics/entrance.jpg");
}

.card2 {
    background-image: url("pics/enroll_cand.png");
}

.card3 {
    background-image: url("pics/enroll_student.png");
}

.card4 {
    background-image: url("pics/collation.jpg");
}

.card5 {
    background-image: url("pics/decleration.png");
}

.card6 {
    background-image: url("pics/certificate.png");
}

/* === TABLETS === */
@media screen and (max-width: 1024px) {

    section {
        padding: 20px;
    }

    .grid-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 20px;
    }

    .card {
        height: 230px;
    }

    .header-center h1 {
        font-size: 1.35rem;
    }

}

/* === MOBILE DEVICES === */
@media screen and (max-width: 768px) {

    /* HEADER */

    .top-header {
        min-height: 80px;
        padding: 8px 12px;
        gap: 8px;
    }

    .header-left img {
        width: 50px;
        height: 50px;
    }

    .header-center h1 {
        font-size: clamp(13px, 2.8vw, 20px);
        letter-spacing: 0;
    }

    .header-right {
        gap: 7px;
    }

    .header-right p {
        font-size: 12px;
    }

    .sidebar-toggle {
        display: block;
        padding: 6px 10px;
        font-size: 20px;
        border-radius: 5px;
        flex-shrink: 0;
    }

    /* === MAIN === */
    main {
        min-height: calc(100vh - 80px);
        display: block;
    }

    /* === SIDEBAR === */
    aside {
        position: fixed;
        left: -260px;
        top: 0;
        width: 250px;
        min-width: 250px;
        height: 100vh;
        min-height: 100vh;
        overflow-y: auto;
        transition: left 0.3s ease;
        z-index: 2000;
        border-right: 3px solid gold;
        padding-bottom: 20px;
    }

    aside.open {
        left: 0;
    }

    aside .footer {
        position: static;
        margin-top: 30px;
    }

    section {
        width: 100%;
        padding: 18px;
    }

    .grid-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 15px;
    }

    .card {
        height: 220px;
        border-radius: 12px;
    }

    .card h3 {
        font-size: 1.1rem;
        left: 10px;
        right: 8px;
    }

    .card::after {
        border-radius: 12px;
    }

}

/* === STANDARD SMARTPHONES === */
@media screen and (max-width: 600px) {

    .top-header {
        min-height: 75px;
        padding: 7px 9px;
    }

    .header-left img {
        width: 45px;
        height: 45px;
        border-width: 2px;
    }

    .header-center h1 {
        font-size: clamp(12px, 3vw, 17px);
        line-height: 1.3;
    }

    .header-right p {
        font-size: 11px;
    }

    .sidebar-toggle {
        font-size: 18px;
        padding: 5px 9px;
    }

    section {
        padding: 12px;
    }

    .grid-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }

    .card {
        height: 190px;
        border-radius: 10px;
    }

    .card h3 {
        font-size: 1rem;
        left: 9px;
        right: 7px;
        bottom: -5px;
    }

}

/* === EXTRA SMALL SMARTPHONES === */
@media screen and (max-width: 375px) {

    .top-header {
        min-height: 68px;
        padding: 6px;
        gap: 5px;
    }

    .header-left img {
        width: 38px;
        height: 38px;
    }

    .header-center h1 {
        font-size: 11px;
        letter-spacing: 0;
    }

    .header-right {
        gap: 4px;
    }

    .header-right p {
        font-size: 9px;
    }

    .sidebar-toggle {
        font-size: 16px;
        padding: 5px 7px;
    }

    section {
        padding: 9px;
    }

    .grid-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
    }

    .card {
        height: 155px;
        border-radius: 9px;
    }

    .card h3 {
        font-size: 0.85rem;
        left: 7px;
        right: 6px;
    }

}

/* === VERY SMALL SCREENS === */
@media screen and (max-width: 320px) {

    .header-center h1 {
        font-size: 10px;
    }

    .header-right p {
        font-size: 8px;
    }

    .card {
        height: 140px;
    }

    .card h3 {
        font-size: 0.75rem;
    }

}

/* === LANDSCAPE MOBILE DEVICES === */
@media screen and (max-width: 950px) and (orientation: landscape) {

    .top-header {
        min-height: 70px;
    }

    .header-left img {
        width: 42px;
        height: 42px;
    }

    .grid-menu {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .card {
        height: 180px;
    }

}

/* === ACCESSIBILITY: REDUCED MOTION === */
@media (prefers-reduced-motion: reduce) {

    .card {
        opacity: 1;
        animation: none;
        transform: none;
    }

    aside {
        transition: none;
    }

}

</style>

</head>

<body>

<!-- ===  HEADER === -->
<header class="top-header">

    <div class="header-left">

        <img src="pics/ec.png" alt="Election Logo">

    </div>

    <div class="header-center">

        <h1>ODASCO ELECTORAL ADMIN DASHBOARD</h1>

    </div>

    <div class="header-right">

        <p>
            Welcome,
            <strong><?php echo $admin_username; ?></strong>
        </p>

        <button
            class="sidebar-toggle"
            type="button"
            aria-label="Toggle navigation menu"
            aria-expanded="false"
        >
            ☰
        </button>

    </div>

</header>

<!-- === MAIN LAYOUT === -->
<main>

    <!-- SIDEBAR -->

    <aside>

        <h2>ADMIN PANEL</h2>

        <ul>

            <a href="admin_Officials.php">
                <li>Administrators Dashboard</li>
            </a>

            <a href="ui.php">
                <li>Enroll Candidate Dashboard</li>
            </a>

            <a href="students_voters.php">
                <li>Enroll Student Dashboard</li>
            </a>

            <a href="ec_staff.php">
                <li>Collation Dashboard</li>
            </a>

            <a href="statistical.php">
                <li>Statisticals Dashboard</li>
            </a>

            <a href="certificate-generator.php">
                <li>Certificate Dashboard</li>
            </a>

            <li>
                <a href="logout.php">Logout</a>
            </li>

        </ul>

        <!-- === SIDEBAR FOOTER === -->
        <div class="footer"> Developed by DordiaTech © 2026 eVote <br>
          Contact: 0557400199 <br>
            Email: dordiaTech613@gmail.com

        </div>

    </aside>

    <!-- === DASHBOARD CARDS === -->
    <section class="grid-menu">

        <a href="admin_Officials.php" class="card card1">
            <h3>Administrators Dashboard</h3>
        </a>

        <a href="ui.php" class="card card2">
            <h3>Enroll Candidate Dashboaord</h3>
        </a>

        <a href="students_voters.php" class="card card3">
            <h3>Enroll Student Dashboard</h3>
        </a>

        <a href="ec_staff.php" class="card card4">
            <h3>Collation Dashboard</h3>
        </a>

        <a href="statistical.php" class="card card5">
            <h3>Statisticals Dashboard</h3>
        </a>

        <a href="certificate-generator.php" class="card card6">
            <h3>Certificate Dashboard</h3>
        </a>

    </section>

</main>

<!-- === MOBILE SIDEBAR SCRIPT === -->
<script>

const toggleBtn = document.querySelector('.sidebar-toggle');

const sidebar = document.querySelector('aside');

// === OPEN AND CLOSE SIDEBAR === //
toggleBtn.addEventListener('click', function () {

    sidebar.classList.toggle('open');

    toggleBtn.setAttribute(
        'aria-expanded',
        sidebar.classList.contains('open')
    );

});

// === CLOSE SIDEBAR WHEN A MENU LINK IS SELECTED === //
document.querySelectorAll('aside a').forEach(function(link) {

    link.addEventListener('click', function() {

        sidebar.classList.remove('open');

        toggleBtn.setAttribute('aria-expanded', 'false');

    });

});

// === CLOSE SIDEBAR WHEN CLICKING OUTSIDE IT === //
document.addEventListener('click', function(event) {

    if (
        sidebar.classList.contains('open') &&
        !sidebar.contains(event.target) &&
        !toggleBtn.contains(event.target)
    ) {

        sidebar.classList.remove('open');

        toggleBtn.setAttribute('aria-expanded', 'false');

    }

});

// === CLOSE SIDEBAR WHEN ESCAPE IS PRESSED === //
document.addEventListener('keydown', function(event) {

    if (event.key === 'Escape') {

        sidebar.classList.remove('open');

        toggleBtn.setAttribute('aria-expanded', 'false');

    }

});

</script>

</body>
</html>