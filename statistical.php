
<?php
session_start();
require_once "config.php";

/* =========================================
   FETCH LATEST ELECTION RESULTS
========================================= */
function getElectionData($pdo)
{
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM students
        WHERE has_voted = 1
    ");
    $totalVotes = (int)$stmt->fetchColumn();

    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM students
    ");
    $eligibleVoters = (int)$stmt->fetchColumn();

    $turnoutRate = ($eligibleVoters > 0)
        ? ($totalVotes / $eligibleVoters) * 100
        : 0;

    $stmt = $pdo->query("
        SELECT
            c.id,
            c.candidate_name,
            c.position,
            COUNT(v.id) AS votes
        FROM candidates c
        LEFT JOIN votes v ON c.id = v.candidate_id
        GROUP BY c.id, c.candidate_name, c.position
        ORDER BY c.position ASC, votes DESC, c.candidate_name ASC
    ");

    $candidateResults = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $chartPositions = [];

    foreach ($candidateResults as $candidate) {

        $position = $candidate['position'];

        if (!isset($chartPositions[$position])) {
            $chartPositions[$position] = [
                'position' => $position,
                'candidates' => [],
                'total' => 0
            ];
        }

        $candidateVotes = (int)$candidate['votes'];

        $chartPositions[$position]['candidates'][] = [
            'id' => (string)$candidate['id'],
            'name' => $candidate['candidate_name'],
            'votes' => $candidateVotes
        ];

        $chartPositions[$position]['total'] += $candidateVotes;
    }

    foreach ($chartPositions as &$positionData) {

        $positionTotal = $positionData['total'];

        foreach ($positionData['candidates'] as &$candidateData) {

            $candidateData['percentage'] = ($positionTotal > 0)
                ? round(
                    ($candidateData['votes'] / $positionTotal) * 100,
                    2
                )
                : 0;
        }

        unset($candidateData);
    }

    unset($positionData);

    return [
        'totalVotes' => $totalVotes,
        'eligibleVoters' => $eligibleVoters,
        'turnoutRate' => round($turnoutRate, 2),
        'positions' => array_values($chartPositions)
    ];
}


/* =========================================
   AJAX REQUEST
========================================= */
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    try {
        echo json_encode(getElectionData($pdo));

    } catch (Throwable $e) {

        http_response_code(500);

        echo json_encode([
            'error' => 'Unable to retrieve election results.'
        ]);
    }

    exit;
}


/* =========================================
   INITIAL PAGE DATA
========================================= */
$databaseError = "";

try {
    $initialData = getElectionData($pdo);

} catch (Throwable $e) {

    $databaseError = $e->getMessage();

    $initialData = [
        'totalVotes' => 0,
        'eligibleVoters' => 0,
        'turnoutRate' => 0,
        'positions' => []
    ];
}

$initialJSON = json_encode(
    $initialData,
    JSON_HEX_TAG |
    JSON_HEX_APOS |
    JSON_HEX_AMP |
    JSON_HEX_QUOT
);

if ($initialJSON === false) {
    $initialJSON = '{}';
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>ODASCO Election Collation Centre</title>

<link rel="icon" href="pics/favicon.png">

<!-- GOOGLE CHARTS -->
<script src="https://www.gstatic.com/charts/loader.js"></script>

<style>

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #f4f6f4;
    color: #333;
}

/* HEADER */

header {
    background: rgb(2,40,2);
    color: white;
    height: 17vh;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
    border-bottom: 5px solid gold;
}

.header img {
    width: 75px;
    height: 75px;
    object-fit: contain;
    border-radius: 50%;
    border: 3px solid gold;
    position: absolute;
    left: 35px;
}

.header-text {
    text-align: center;
}

.header-text h1 {
    font-size: 36px;
    margin-bottom: 7px;
    font-weight: bold;
}

.header-text p {
    font-size: 14px;
    letter-spacing: 1px;
}

/* MAIN CONTAINER */

.container {
    width: 95%;
    max-width: 1400px;
    margin: 30px auto;
}

.page-heading {
    text-align: center;
    margin-bottom: 25px;
}

.page-heading h2 {
    color: #006b3f;
    font-size: 25px;
    margin-bottom: 8px;
}

.page-heading p {
    color: #666;
    font-size: 14px;
}

/* SUMMARY CARDS */

.summary-cards {
    display: grid;
    grid-template-columns: repeat(3,1fr);
    gap: 20px;
    margin-bottom: 35px;
}

.summary-card {
    background: white;
    border-radius: 10px;
    padding: 25px 20px;
    text-align: center;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
    border-top: 5px solid rgb(54,212,54);
    opacity: 0;
    animation: summaryCardSlideIn 0.85s ease-out forwards;
}

.summary-card:nth-child(1) {
    animation-delay: 0.10s;
}

.summary-card:nth-child(2) {
    border-top-color: #fcd116;
    animation-delay: 0.35s;
}

.summary-card:nth-child(3) {
    border-top-color: red;
    animation-delay: 0.60s;
}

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

.summary-card h3 {
    color: #555;
    font-size: 15px;
    margin-bottom: 15px;
}

.summary-card .number {
    color: #006b3f;
    font-size: 34px;
    font-weight: bold;
}

.summary-card:nth-child(2) .number {
    color: #c49b00;
}

.summary-card:nth-child(3) .number {
    color: red;
}

@media (prefers-reduced-motion: reduce) {
    .summary-card {
        opacity: 1;
        animation: none;
        transform: none;
    }
}

/* RESULTS HEADING */

.results-heading {
    color: black;
    font-size: 22px;
    margin-bottom: 20px;
    border-left: 5px solid #fcd116;
    padding-left: 12px;
}

/* POSITION CARDS */

.positions-container {
    display: grid;
    grid-template-columns: repeat(2,minmax(0,1fr));
    gap: 25px;
}

.position-card {
    background: white;
    border-radius: 10px;
    padding: 22px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.08);
    min-width: 0;
}

.position-title {
    color: #006b3f;
    font-size: 19px;
    text-align: center;
    margin-bottom: 8px;
}

.position-total {
    text-align: center;
    font-size: 13px;
    color: #777;
    margin-bottom: 15px;
}

/* PIE CHART */

.chart-container {
    position: relative;
    width: 100%;
    max-width: 340px;
    height: 280px;
    margin: 0 auto 15px;
}

.pie-chart {
    width: 100%;
    height: 100%;
}

.chart-message {
    width: 100%;
    height: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 20px;
    color: #777;
    font-size: 13px;
}

/* CANDIDATE LIST */

.candidate-list {
    margin-top: 15px;
    border-top: 1px solid #eee;
    padding-top: 12px;
}

.candidate-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 10px;
    padding: 9px 0;
    border-bottom: 1px solid #eee;
    font-size: 13px;
}

.candidate-name {
    font-weight: 600;
    color: #444;
    overflow-wrap: anywhere;
}

.candidate-result {
    text-align: right;
    white-space: nowrap;
    color: #006b3f;
    font-weight: bold;
}

/* MESSAGES */

.empty-message {
    background: white;
    padding: 25px;
    text-align: center;
    color: #777;
    border-radius: 8px;
    grid-column: 1/-1;
}

.error-message {
    background: #ffe6e6;
    border-left: 5px solid #d00000;
    color: #a00000;
    padding: 15px;
    border-radius: 5px;
    margin-bottom: 20px;
    overflow-wrap: anywhere;
}

/* FOOTER */

.footer {
    background: #006b3f;
    color: white;
    text-align: center;
    padding: 18px;
    margin-top: 40px;
    border-top: 4px solid #fcd116;
    font-size: 13px;
}

/* RESPONSIVENESS */

@media (max-width:850px) {

    .positions-container {
        grid-template-columns: 1fr;
    }
}

@media (max-width:650px) {

    .summary-cards {
        grid-template-columns: 1fr;
    }

    .header {
        padding: 15px;
    }

    .header img {
        width: 55px;
        height: 55px;
        left: 12px;
    }

    .header-text h1 {
        font-size: 19px;
    }

    .header-text p {
        font-size: 10px;
    }

    .container {
        width: 93%;
        margin-top: 20px;
    }

    .page-heading h2 {
        font-size: 21px;
    }

    .summary-card .number {
        font-size: 29px;
    }

    .position-card {
        padding: 15px;
    }
}

</style>

</head>

<body>

<!-- HEADER -->

<header class="header">

    <img src="pics/ec.png" alt="Electoral Commission Logo">

    <div class="header-text">
        <h1>EC Statistical Dashboard</h1>
        <p>OFFICIAL ELECTION RESULTS DASHBOARD</p>
    </div>

</header>


<main class="container">

    <div class="page-heading">
        <h2>EC Statistical Dashboard</h2>
        <p>Election Statistics and Candidate Results</p>
    </div>

    <?php if ($databaseError !== ""): ?>

        <div class="error-message">
            <strong>Database error:</strong>
            <?= htmlspecialchars($databaseError, ENT_QUOTES, 'UTF-8') ?>
        </div>

    <?php endif; ?>


    <!-- SUMMARY CARDS -->

    <section class="summary-cards">

        <div class="summary-card">
            <h3>Total Votes Cast</h3>
            <div class="number" id="totalVotes">
                <?= number_format($initialData['totalVotes']) ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Eligible Voters</h3>
            <div class="number" id="eligibleVoters">
                <?= number_format($initialData['eligibleVoters']) ?>
            </div>
        </div>

        <div class="summary-card">
            <h3>Turnout Rate</h3>
            <div class="number" id="turnoutRate">
                <?= number_format($initialData['turnoutRate'],2) ?>%
            </div>
        </div>

    </section>


    <h2 class="results-heading">
        Election Results by Position
    </h2>


    <!-- PIE CHARTS -->

    <section
        class="positions-container"
        id="positionsContainer">
    </section>

</main>


<footer class="footer">
    &copy; <?= date("Y") ?> ODASCO Election Collation Centre.
    All Rights Reserved.
</footer>


<script>

/* =========================================
   INITIAL DATABASE DATA
========================================= */

let electionData = <?= $initialJSON ?>;

const chartColors = [
    '#006b3f',
    '#fcd116',
    '#d35400',
    '#3498db',
    '#e74c3c',
    '#9b59b6',
    '#e67e22',
    '#16a085',
    '#34495e',
    '#168b55'
];

const container = document.getElementById('positionsContainer');

let googleChartsReady = false;
let currentStructure = null;
let updateInProgress = false;

const charts = new Map();


/* =========================================
   FORMAT NUMBERS
========================================= */

function formatNumber(number) {
    return Number(number || 0).toLocaleString();
}


/* =========================================
   UPDATE SUMMARY CARDS
========================================= */

function updateSummary(data) {

    document.getElementById('totalVotes').textContent =
        formatNumber(data.totalVotes);

    document.getElementById('eligibleVoters').textContent =
        formatNumber(data.eligibleVoters);

    document.getElementById('turnoutRate').textContent =
        Number(data.turnoutRate || 0).toFixed(2) + '%';
}


/* =========================================
   CREATE CANDIDATE ROW
========================================= */

function createCandidateRow(candidate) {

    const row = document.createElement('div');
    row.className = 'candidate-row';

    const name = document.createElement('span');
    name.className = 'candidate-name';
    name.textContent = candidate.name;

    const result = document.createElement('span');
    result.className = 'candidate-result';

    result.textContent =
        formatNumber(candidate.votes) +
        ' votes (' +
        Number(candidate.percentage || 0).toFixed(2) +
        '%)';

    row.append(name, result);

    return row;
}


/* =========================================
   CHECK STRUCTURE CHANGES
========================================= */

function getStructureSignature(data) {

    return JSON.stringify(
        (data.positions || []).map(position => ({
            position: position.position,

            candidates: (position.candidates || []).map(candidate => ({
                id: candidate.id,
                name: candidate.name
            }))
        }))
    );
}


/* =========================================
   CHART ERROR MESSAGE
========================================= */

function showChartMessage(chartElement, message) {

    chartElement.replaceChildren();

    const note = document.createElement('div');

    note.className = 'chart-message';
    note.textContent = message;

    chartElement.appendChild(note);
}


/* =========================================
   DRAW ONE 3D PIE CHART
========================================= */

function drawPositionChart(position, index, chartElement) {

    if (
        !googleChartsReady ||
        !window.google ||
        !google.visualization ||
        !google.visualization.PieChart
    ) {

        showChartMessage(
            chartElement,
            'Loading 3D pie chart...'
        );

        return;
    }

    const candidates = position.candidates || [];
    const totalVotes = Number(position.total || 0);

    if (totalVotes <= 0) {

        showChartMessage(
            chartElement,
            'No votes have been recorded for this position yet.'
        );

        charts.delete(index);

        return;
    }

    try {

        const dataTable =
            new google.visualization.DataTable();

        dataTable.addColumn('string', 'Candidate');
        dataTable.addColumn('number', 'Votes');

        candidates.forEach(candidate => {

            dataTable.addRow([
                String(candidate.name || 'Unnamed candidate'),
                Number(candidate.votes || 0)
            ]);

        });


        const options = {

            is3D: true,

            backgroundColor: 'transparent',

            chartArea: {
                left: 10,
                top: 10,
                width: '95%',
                height: '82%'
            },

            legend: {
                position: 'bottom',
                alignment: 'center',

                textStyle: {
                    color: '#444',
                    fontSize: 11
                }
            },

            pieSliceText: 'percentage',

            pieSliceTextStyle: {
                color: '#ffffff',
                fontSize: 12,
                bold: true
            },

            colors: candidates.map(
                (_, i) => chartColors[i % chartColors.length]
            ),

            tooltip: {
                text: 'both'
            },

            fontName: 'Arial'
        };


        chartElement.replaceChildren();

        const chart =
            new google.visualization.PieChart(chartElement);

        chart.draw(dataTable, options);

        charts.set(index, {

            chart: chart,
            dataTable: dataTable,
            options: options,
            chartElement: chartElement,

            lastValues: candidates.map(
                candidate => Number(candidate.votes || 0)
            )

        });

    } catch (error) {

        console.error('Unable to draw pie chart:', error);

        showChartMessage(
            chartElement,
            'The pie chart could not be displayed. Candidate results are shown below.'
        );
    }
}


/* =========================================
   BUILD POSITION CARDS
========================================= */

function buildPositionCards(data) {

    charts.clear();

    container.replaceChildren();

    if (
        !Array.isArray(data.positions) ||
        data.positions.length === 0
    ) {

        const empty = document.createElement('div');

        empty.className = 'empty-message';

        empty.textContent =
            'No candidate results are available yet.';

        container.appendChild(empty);

        currentStructure = getStructureSignature(data);

        return;
    }


    data.positions.forEach((position, index) => {

        const card = document.createElement('div');

        card.className = 'position-card';


        /* POSITION TITLE */

        const title = document.createElement('h3');

        title.className = 'position-title';

        title.textContent =
            position.position || 'Unspecified Position';


        /* TOTAL VOTES */

        const total = document.createElement('p');

        total.className = 'position-total';

        total.textContent =
            'Total Valid Votes: ' +
            formatNumber(position.total);


        /* CHART CONTAINER */

        const chartContainer = document.createElement('div');

        chartContainer.className = 'chart-container';

        chartContainer.setAttribute(
            'aria-label',
            '3D pie chart for ' +
            (position.position || 'this position')
        );


        const chartElement = document.createElement('div');

        chartElement.className = 'pie-chart';

        chartElement.style.width = '100%';
        chartElement.style.height = '100%';

        chartContainer.appendChild(chartElement);


        /* CANDIDATE LIST */

        const candidateList = document.createElement('div');

        candidateList.className = 'candidate-list';

        (position.candidates || []).forEach(candidate => {

            candidateList.appendChild(
                createCandidateRow(candidate)
            );

        });


        /* ADD EVERYTHING TO CARD */

        card.append(
            title,
            total,
            chartContainer,
            candidateList
        );

        container.appendChild(card);


        /* DRAW CHART */

        drawPositionChart(
            position,
            index,
            chartElement
        );

    });


    currentStructure = getStructureSignature(data);
}


/* =========================================
   UPDATE EXISTING CARDS
   WITHOUT REBUILDING THE PAGE
========================================= */

function updatePositionCards(data) {

    const newStructure = getStructureSignature(data);

    if (newStructure !== currentStructure) {

        buildPositionCards(data);

        return;
    }


    (data.positions || []).forEach((position, index) => {

        const card = container.children[index];

        if (!card) return;


        /* UPDATE POSITION TOTAL */

        const totalElement =
            card.querySelector('.position-total');

        if (totalElement) {

            totalElement.textContent =
                'Total Valid Votes: ' +
                formatNumber(position.total);

        }


        /* UPDATE CANDIDATE RESULTS */

        const list = card.querySelector('.candidate-list');

        (position.candidates || []).forEach(
            (candidate, candidateIndex) => {

                const row =
                    list && list.children[candidateIndex];

                const result =
                    row && row.querySelector('.candidate-result');

                if (result) {

                    result.textContent =
                        formatNumber(candidate.votes) +
                        ' votes (' +
                        Number(candidate.percentage || 0).toFixed(2) +
                        '%)';

                }

            }
        );


        /* CHECK CHART VALUES */

        const newValues = (position.candidates || []).map(
            candidate => Number(candidate.votes || 0)
        );

        const saved = charts.get(index);


        if (!saved || !googleChartsReady) {

            const chartElement =
                card.querySelector('.pie-chart');

            if (chartElement) {

                drawPositionChart(
                    position,
                    index,
                    chartElement
                );

            }

            return;
        }


        const valuesChanged =
            newValues.length !== saved.lastValues.length ||
            newValues.some(
                (value, valueIndex) =>
                    value !== saved.lastValues[valueIndex]
            );


        /* REDRAW ONLY WHEN VOTES CHANGE */

        if (valuesChanged) {

            drawPositionChart(
                position,
                index,
                saved.chartElement
            );

        }

    });
}


/* =========================================
   APPLY ELECTION DATA
========================================= */

function applyElectionData(data) {

    if (!data || data.error) return;

    electionData = data;

    updateSummary(data);

    updatePositionCards(data);
}


/* =========================================
   AUTOMATIC SILENT UPDATE EVERY 3 SECONDS
========================================= */

async function refreshElectionResults() {

    if (updateInProgress) return;

    updateInProgress = true;

    try {

        const response = await fetch(
            window.location.pathname + '?ajax=1',
            {
                method: 'GET',
                cache: 'no-store',

                headers: {
                    'Accept': 'application/json'
                }
            }
        );


        if (!response.ok) {

            throw new Error(
                'Unable to fetch latest results.'
            );

        }


        const data = await response.json();

        if (data.error) {

            throw new Error(data.error);

        }


        applyElectionData(data);

    } catch (error) {

        console.warn(
            'Automatic election-results update failed:',
            error
        );

    } finally {

        updateInProgress = false;

    }
}


/* =========================================
   DISPLAY RESULTS IMMEDIATELY
   DO NOT WAIT FOR GOOGLE CHARTS
========================================= */

applyElectionData(electionData);


/* =========================================
   LOAD GOOGLE CHARTS SEPARATELY
========================================= */

function initializeGoogleCharts() {

    if (
        !window.google ||
        !google.charts
    ) {
        return false;
    }

    try {

        google.charts.load('current', {
            packages: ['corechart']
        });

        google.charts.setOnLoadCallback(function () {

            googleChartsReady = true;

            // Draw charts after library has loaded.
            buildPositionCards(electionData);

        });

        return true;

    } catch (error) {

        console.error(
            'Google Charts could not be initialized:',
            error
        );

        return false;
    }
}


/* =========================================
   CHECK GOOGLE CHARTS AVAILABILITY
========================================= */

if (!initializeGoogleCharts()) {

    let attempts = 0;

    const chartLoaderCheck = setInterval(function () {

        attempts++;

        if (initializeGoogleCharts()) {

            clearInterval(chartLoaderCheck);

        }

        if (attempts >= 10) {

            clearInterval(chartLoaderCheck);

        }

    }, 500);

}


/* =========================================
   AUTOMATIC UPDATE
========================================= */

setInterval(
    refreshElectionResults,
    3000
);


/* =========================================
   REDRAW CHARTS ON WINDOW RESIZE
========================================= */

let resizeTimeout;

window.addEventListener('resize', function () {

    clearTimeout(resizeTimeout);

    resizeTimeout = setTimeout(function () {

        if (googleChartsReady) {

            buildPositionCards(electionData);

        }

    }, 250);

});

</script>

</body>
</html>