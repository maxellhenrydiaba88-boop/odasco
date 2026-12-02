
<?php
require_once "config.php";

/* === 1. TOTAL VOTES CAST === */
$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM students
    WHERE has_voted = 1
");
$totalVoted = (int)$stmt->fetchColumn();

/* === 2. FETCH CANDIDATES AND COUNT ACTUAL VOTES === */
$stmt = $pdo->query("
    SELECT
        c.id,
        c.candidate_name,
        c.position,
        COUNT(v.candidate_id) AS votes
    FROM candidates c
    LEFT JOIN votes v
        ON c.id = v.candidate_id
    GROUP BY
        c.id,
        c.candidate_name,
        c.position
    ORDER BY
        c.position,
        votes DESC
");

$candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* === 3. GROUP CANDIDATES BY POSITION === */
$positions = [];

foreach ($candidates as $c) {
    $pos = $c['position'] ?: 'Unknown';
    $positions[$pos][] = $c;
}

date_default_timezone_set("Africa/Accra");
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Declaration Dashboard</title>

    <link rel="icon" type="image/png" href="pics/favicon.png">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#022802">

    <style>

        * {
            box-sizing: border-box;
        }

        html {
            width: 100%;
            overflow-x: hidden;
        }

        body {
            margin: 0;
            padding: 0;
            width: 100%;
            font-family: Arial, "Segoe UI", sans-serif;
            background: rgb(100, 100, 100);
            overflow-x: hidden;
        }

        /* =========================
           HEADER
        ========================= */

        header {
            background: rgb(2, 40, 2);
            color: white;
            min-height: 130px;
            width: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            border-bottom: 5px solid gold;
            padding: 15px 150px;
        }

        .header-inner {
            display: flex;
            color: white;
            align-items: center;
            justify-content: center;
            position: relative;
            width: 100%;
        }

        .header-inner h2 {
            text-align: center;
            margin: 0;
            font-size: clamp(20px, 2.5vw, 30px);
            line-height: 1.3;
        }

        .logo {
            width: 75px;
            height: 75px;
            border-radius: 50%;
            border: 2px solid yellow;
            object-fit: cover;
            position: absolute;
            left: -115px;
            top: 50%;
            transform: translateY(-50%);
        }

        /* =========================
           PRINT BUTTON
        ========================= */

        .print {
            position: absolute;
            right: 25px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 2;
        }

        .print button {
            background: gold;
            border: none;
            padding: 10px 18px;
            font-size: 1rem;
            font-weight: bold;
            border-radius: 10px;
            cursor: pointer;
            white-space: nowrap;
        }

        .print button:hover {
            background: #ffcc00;
        }

        /* =========================
           TOTAL VOTES
        ========================= */

        .total-votes {
            background: black;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
            color: white;
            padding: 12px;
            border-bottom: 2px solid gold;
            font-size: 18px;
            font-weight: bold;
        }

        .info-box {
            background: #111;
            padding: 10px 18px;
            border-radius: 6px;
            border: 1px solid gold;
            text-align: center;
        }

        .info-box span {
            color: yellow;
            font-size: 20px;
        }

        /* =========================
           DASHBOARD GRID
        ========================= */

        .dashboard {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(330px, 1fr));
            gap: 25px;
            width: 100%;
            padding: 5px;
        }

        /* =========================
           POSITION CARD
        ========================= */

        .position-card {
            margin: 1em;
            background: rgb(255, 255, 255);
            border-radius: 18px;
            padding: 15px;
            box-shadow: 0 6px 15px rgba(0, 0, 0, .18);
            min-width: 0;
        }

        .position-title {
            text-align: center;
            font-size: 1.4rem;
            font-weight: bold;
            margin-bottom: 18px;
            overflow-wrap: anywhere;
        }

        /* =========================
           CANDIDATE ROW
        ========================= */

        .candidate-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
            min-width: 0;
        }

        /* =========================
           CANDIDATE
        ========================= */

        .candidate {
            background: #fff3b0;
            border-left: 6px solid green;
            padding: 12px;
            border-radius: 14px;
            text-align: center;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .candidate img {
            width: 70px;
            height: 70px;
            border-radius: 50%;
            border: 3px solid green;
            object-fit: cover;
        }

        .candidate h4 {
            margin: 8px 0 4px;
            overflow-wrap: anywhere;
        }

        .candidate p {
            overflow-wrap: anywhere;
        }

        /* =========================
           STATISTICS
        ========================= */

        .stats {
            background: #f7fff7;
            border-radius: 14px;
            padding: 12px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 10px;
            font-size: .9rem;
            min-width: 0;
            overflow-wrap: anywhere;
        }

        .stats span {
            font-weight: 600;
            line-height: 1.5;
        }

        /* =========================
           LEADER HIGHLIGHT
        ========================= */

        .leader {
            border-left: 6px solid green;
            background: rgb(255, 255, 0);
        }

        /* =========================
           PRINT FOOTER
        ========================= */

        .print-footer {
            color: white;
            margin: 1rem;
        }

        /* ==================================================
           TABLETS AND SMALL LAPTOPS
        ================================================== */

        @media screen and (max-width: 768px) {

            header {
                min-height: 110px;
                padding: 15px 95px;
            }

            .logo {
                width: 60px;
                height: 60px;
                left: -75px;
            }

            .header-inner h2 {
                font-size: clamp(17px, 3.5vw, 25px);
            }

            .print {
                right: 12px;
            }

            .print button {
                padding: 9px 11px;
                font-size: 13px;
            }

            .dashboard {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 12px;
                padding: 8px;
            }

            .position-card {
                margin: 5px;
                padding: 12px;
            }

            .candidate-row {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .candidate {
                padding: 10px;
            }

            .stats {
                padding: 12px;
                font-size: 14px;
            }
        }

        /* ==================================================
           STANDARD SMARTPHONES
        ================================================== */

        @media screen and (max-width: 600px) {

            body {
                font-size: 14px;
            }

            header {
                min-height: 100px;
                padding: 12px 85px;
            }

            .header-inner {
                justify-content: center;
            }

            .header-inner h2 {
                font-size: clamp(16px, 4vw, 21px);
                max-width: 100%;
            }

            .logo {
                width: 50px;
                height: 50px;
                left: -72px;
                border-width: 2px;
            }

            .print {
                right: 8px;
            }

            .print button {
                padding: 8px;
                font-size: 11px;
                border-radius: 7px;
            }

            /* TOTAL VOTES */

            .total-votes {
                gap: 8px;
                padding: 10px 6px;
                font-size: 13px;
            }

            .info-box {
                flex: 1 1 140px;
                padding: 9px 5px;
            }

            .info-box span {
                font-size: 16px;
            }

            /* DASHBOARD */

            .dashboard {
                grid-template-columns: minmax(0, 1fr);
                gap: 12px;
                padding: 8px;
            }

            .position-card {
                margin: 3px 0;
                padding: 13px;
                border-radius: 13px;
            }

            .position-title {
                font-size: 19px;
                margin-bottom: 15px;
            }

            /* CANDIDATE ROW */

            .candidate-row {
                grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                gap: 8px;
                margin-bottom: 12px;
            }

            .candidate {
                padding: 10px 5px;
                border-left-width: 4px;
                border-radius: 10px;
            }

            .candidate img {
                width: 55px;
                height: 55px;
            }

            .candidate h4 {
                font-size: 14px;
                margin: 6px 0 3px;
            }

            .candidate p {
                font-size: 12px;
                margin: 5px 0;
            }

            /* VOTE STATISTICS */

            .stats {
                padding: 9px 7px;
                gap: 7px;
                font-size: 12px;
                border-radius: 10px;
            }

            .stats span {
                line-height: 1.4;
            }

            .print-footer {
                font-size: 13px;
                margin: 12px;
            }
        }

        /* ==================================================
           EXTRA SMALL PHONES
        ================================================== */

        @media screen and (max-width: 375px) {

            header {
                min-height: 90px;
                padding: 10px 70px;
            }

            .logo {
                width: 43px;
                height: 43px;
                left: -60px;
            }

            .header-inner h2 {
                font-size: 15px;
            }

            .print {
                right: 5px;
            }

            .print button {
                padding: 7px 6px;
                font-size: 9px;
            }

            .total-votes {
                font-size: 12px;
            }

            .info-box {
                padding: 8px 3px;
            }

            .info-box span {
                font-size: 14px;
            }

            .position-card {
                padding: 10px;
            }

            .position-title {
                font-size: 17px;
            }

            .candidate-row {
                gap: 6px;
            }

            .candidate img {
                width: 48px;
                height: 48px;
            }

            .candidate h4 {
                font-size: 12px;
            }

            .candidate p {
                font-size: 10px;
            }

            .stats {
                font-size: 11px;
                padding: 8px 5px;
            }
        }

        /* ==================================================
           LANDSCAPE PHONES
        ================================================== */

        @media screen and (max-width: 950px) and (orientation: landscape) {

            header {
                min-height: 90px;
            }

            .logo {
                width: 50px;
                height: 50px;
            }

            .dashboard {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .candidate-row {
                grid-template-columns: 1fr 1fr;
            }
        }

        /* ==================================================
           TABLETS
        ================================================== */

        @media screen and (min-width: 769px) and (max-width: 1024px) {

            .dashboard {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .position-card {
                margin: 8px;
            }
        }

        /* ==================================================
           PRINT STYLES
        ================================================== */

        @media print {

            @page {
                size: A4 portrait;
                margin: 10mm;
            }

            body {
                background: white !important;
                padding: 0;
                overflow: visible;
            }

            header {
                background: rgb(2, 40, 2) !important;
                color: white !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .print {
                display: none !important;
            }

            h2,
            p {
                color: black !important;
            }

            .dashboard {
                grid-template-columns: 1fr 1fr;
                gap: 15px;
            }

            .position-card {
                box-shadow: none;
                border: 1px solid #000;
                page-break-inside: avoid;
            }

            .candidate {
                background: #f2f2f2 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .stats {
                background: #fff !important;
            }

            .leader {
                background: yellow !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .print-footer {
                color: black;
            }
        }

    </style>
</head>

<body>

    <!-- HEADER -->

    <header class="header">

        <div class="header-inner">

            <img src="pics/ec.png" class="logo" alt="Logo">

            <h2>Collation Dashboard</h2>

        </div>

        <!-- PRINT RESULTS -->

        <div class="print">

            <button onclick="window.print()">
                🖨️ Print Results
            </button>

        </div>

    </header>

    <!-- TOTAL VOTES -->

    <div class="total-votes">

        <div class="info-box">

            Total Votes Casted:

            <span id="totalVotes">
                <?php echo $totalVoted; ?>
            </span>

        </div>

        <div class="info-box">

            SYSTEM STATUS:

            <span style="color:lime;">LIVE</span>

        </div>

    </div>

    <!-- DASHBOARD -->

    <div class="dashboard">

        <?php foreach ($positions as $position => $list): ?>

            <?php

            // SORT CANDIDATES BY VOTES DESCENDING

            usort($list, fn($a, $b) => $b['votes'] <=> $a['votes']);

            $topVotes = $list[0]['votes'] ?? 0;

            ?>

            <div class="position-card">

                <div class="position-title">

                    <?php echo htmlspecialchars($position); ?>

                </div>

                <?php foreach ($list as $c): ?>

                    <?php

                    $percentage = $totalVoted > 0
                        ? round(($c['votes'] / $totalVoted) * 100, 1)
                        : 0;

                    $isLeader = (
                        (int)$c['votes'] === (int)$topVotes
                        && $topVotes > 0
                    );

                    ?>

                    <div class="candidate-row">

                        <!-- CANDIDATE -->

                        <div class="candidate <?php echo $isLeader ? 'leader' : ''; ?>">

                            <img src="pics/ed.jpg" alt="Candidate">

                            <h4>
                                <?php echo htmlspecialchars($c['candidate_name']); ?>
                            </h4>

                            <p class="vision">

                                <?php echo htmlspecialchars($position); ?> Candidate

                            </p>

                        </div>

                        <!-- STATISTICS -->

                        <div class="stats">

                            <span>
                                Votes Obtained:
                                <?php echo (int)$c['votes']; ?>
                            </span>

                            <span>
                                Percentage:
                                <?php echo $percentage; ?>%
                            </span>

                            <span>
                                Status:
                                <?php echo $isLeader ? "🥇 Leading" : "Running"; ?>
                            </span>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endforeach; ?>

    </div>

    <!-- PRINT FOOTER -->

    <div class="print-footer">

        <p>
            Printed on:
            <?php echo date("d M Y, h:i A"); ?>
        </p>

        <p>
            _________________________
            <br>
            Electoral Officer
        </p>

    </div>

    <!-- AUTOMATIC REFRESH -->

    <script>

        window.isPrinting = false;

        // AUTOMATICALLY REFRESH EVERY 3 SECONDS

        setInterval(function () {

            if (!window.isPrinting) {

                window.location.reload();

            }

        }, 3000);

        // PAUSE REFRESH WHILE PRINTING

        window.addEventListener("beforeprint", function () {

            window.isPrinting = true;

        });

        window.addEventListener("afterprint", function () {

            window.isPrinting = false;

        });

    </script>

</body>

</html>
