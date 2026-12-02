
<?php
/* === DATABASE CONNECTION === */
try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=odasco_voting;charset=utf8mb4",
        "root",
        ""
    );

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

} catch(PDOException $e) {
    die("Database connection failed.");
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Certificate Generator</title>

<link rel="icon" type="image/png" href="pics/favicon.png">

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>

<style>

/* === GENERAL === */
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
    background: #f2f2f2;
}

/* === MAIN CONTROL PANEL === */
.controls {
    width: 100%;
    background: rgb(2, 50, 2);
    color: white;
    padding: 20px 25px;
    text-align: center;
}

/* === ODASCO LOGO AND HEADING === */
.header-brand {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 18px;
    margin-bottom: 22px;
}

.header-brand img {
    position: absolute;
    left: 16px;
    top: 2%;
    width: 76px;
    height: 76px;
    object-fit: contain;
    border-radius: 50%;
    border: 3px solid gold;
}

.header-brand h2 {
    margin: 0;
    font-size: 26px;
    font-weight: bold;
    text-align: center;
    line-height: 1.4;
}

/* === INPUT FIELDS === */
.input-group {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
    margin-bottom: 15px;
}

input {
    padding: 12px;
    margin: 4px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 15px;
    outline: none;
    max-width: 100%;
}

input:focus {
    border-color: #d4af37;
}

input[type="file"] {
    background: white;
    color: black;
}

/* === BUTTONS === */
.button-group {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}

button {
    padding: 12px 22px;
    background: white;
    color: black;
    border: none;
    border-radius: 6px;
    cursor: pointer;
    font-size: 15px;
    font-weight: bold;
    transition: 0.3s;
}

button:hover {
    background: #e4b51c;
    transform: translateY(-2px);
}

/* === CERTIFICATE PREVIEW === */
.preview-wrapper {
    width: 100%;
    padding: 20px 12px;
    overflow-x: auto;
    display: flex;
    justify-content: center;
    align-items: flex-start;
}

.certificate-container {
    width: 1123px;
    height: 794px;
    flex-shrink: 0;
    position: relative;
    background: white;
    overflow: hidden;
    transform-origin: top left;
}

.certificate-bg {
    width: 100%;
    height: 100%;
    position: absolute;
    top: 0;
    left: 0;
    z-index: 0;
}

/* === RECIPIENT NAME === */
.name-field {
    position: absolute;
    top: 420px;
    width: 100%;
    text-align: center;
    font-size: 42px;
    font-weight: bold;
    font-family: "Brush Script MT", cursive;
    overflow-wrap: anywhere;
    padding: 0 30px;
    z-index: 1;
}

/* === CERTIFICATE DESCRIPTION === */
.description-field {
    position: absolute;
    top: 515px;
    width: 70%;
    left: 15%;
    text-align: center;
    font-size: 18px;
    overflow-wrap: anywhere;
    z-index: 1;
}

/* === LONG BLACK HORIZONTAL LINES ==== */
.certificate-divider {
    position: absolute;
    left: 15%;
    width: 70%;
    height: 1.5px;
    background: #000000;
    z-index: 2;
}

.divider-one {
    top: 490px;
}

.divider-two {
    top: 590px;
}

.certificate-divider span {
    position: absolute;

    width: 9px;
    height: 9px;

    background: #d4af37;

    border: 1px solid #a77d12;

    left: 50%;
    top: 50%;

    transform: translate(-50%, -50%) rotate(45deg);
}

/* === LINE BETWEEN NAME AND DESCRIPTION === */
.divider-one {
    top: 490px;
}

/* === LINE BELOW DESCRIPTION === */
.divider-two {
    top: 590px;
}

/* === CERTIFICATE DATE === */
.date-field {
    position: absolute;
    bottom: 130px;
    left: 160px;
    z-index: 1;
}

/* === TABLET RESPONSIVENESS === */
@media screen and (max-width: 768px) {

    .controls {
        padding: 20px 12px;
    }

    /* === HEADER === */
    .header-brand {
        justify-content: center;
        gap: 12px;
        margin-bottom: 20px;
    }

    .header-brand img {
        width: 60px;
        height: 60px;
    }

    .header-brand h2 {
        font-size: 20px;
        text-align: left;
    }

    /* === INPUTS === */
    .input-group {
        flex-direction: column;
        width: 100%;
    }

    input {
        width: 100%;
        max-width: 450px;
        padding: 13px;
        margin: 4px 0;
        font-size: 14px;
    }

    /* === BUTTONS === s*/
    .button-group {
        flex-direction: column;
        width: 100%;
        gap: 10px;
    }

    button {
        width: 100%;
        max-width: 450px;
        padding: 14px;
        font-size: 15px;
    }

    /* === CERTIFICATE === */
    .preview-wrapper {
        display: block;
        padding: 15px 0;
        overflow: hidden;
        position: relative;
    }

    .certificate-container {
        margin: 0;
    }

}

/* =========================================
   SMALL MOBILE
========================================= */
@media screen and (max-width: 480px) {

    .controls {
        padding: 18px 10px;
    }

    .header-brand {
        gap: 10px;
    }

    .header-brand img {
        width: 50px;
        height: 50px;
    }

    .header-brand h2 {
        font-size: 17px;
    }

    button {
        font-size: 14px;
    }

}

/* === EXTRA SMALL MOBILE === */
@media screen and (max-width: 350px) {

    .header-brand img {
        width: 42px;
        height: 42px;
    }

    .header-brand h2 {
        font-size: 15px;
    }

}

/* === PRINT SETTINGS === */
@page {
    size: A4 landscape;
    margin: 0;
}

@media print {

    html, body {
        width: 297mm;
        height: 210mm;
        margin: 0;
        padding: 0;
        background: white;

        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .controls {
        display: none !important;
    }

    .preview-wrapper {
        display: block;
        width: 1123px;
        height: 794px;
        padding: 0;
        margin: 0;
        overflow: visible;
    }

    .certificate-container {
        width: 1123px;
        height: 794px;
        margin: 0;
        transform: none !important;
        page-break-after: avoid;
    }

}

</style>

</head>

<body>

<!-- === MAIN CONTROL PANEL === -->
<div class="controls">

    <!-- === ODASCO LOGO AND HEADING === -->
    <div class="header-brand">

        <img
            src="pics/ec.png"
            alt="ODASCO Logo"
        >

        <h2>Certificate Generator </h2>

    </div>

    <!-- === INPUT FIELDS === -->
    <div class="input-group">

        <input
            type="text"
            id="nameInput"
            placeholder="Full Name"
        >

        <input
            type="text"
            id="descInput"
            placeholder="Certificate Text"
        >

        <input
            type="file"
            id="excelFile"
            accept=".xlsx,.xls"
        >

    </div>

    <!-- ACTION BUTTONS -->
    <div class="button-group">

        <button onclick="generateSingle()">
            Generate Single
        </button>

        <button onclick="processExcel()">
            Bulk Generate
        </button>

        <button onclick="printCertificate()">
            Print Certificate
        </button>

    </div>

</div>


<!-- === CERTIFICATE PREVIEW === -->
<div class="preview-wrapper" id="previewWrapper">

    <div class="certificate-container" id="certificate">

        <img
            src="certificate.png"
            class="certificate-bg"
            alt="Certificate Background"
        >

        <!-- RECIPIENT NAME -->
        <div class="name-field" id="nameField"></div>

        <!-- FIRST GOLD DIVIDER -->
        <div class="certificate-divider divider-one">
            <span></span>
        </div>

        <!-- CERTIFICATE DESCRIPTION -->
        <div class="description-field" id="descField"></div>

        <!-- SECOND GOLD DIVIDER -->
        <div class="certificate-divider divider-two">
            <span></span>
        </div>

        <!-- DATE -->
        <div class="date-field" id="dateField"></div>

    </div>

</div>


<script>

/* === MOBILE CERTIFICATE SCALING === */
function resizeCertificate() {

    const certificate = document.getElementById("certificate");

    const wrapper = document.getElementById("previewWrapper");

    if (window.innerWidth <= 768) {

        let availableWidth = wrapper.clientWidth;

        let scale = Math.min(
            availableWidth / 1123,
            1
        );

        certificate.style.transform = "scale(" + scale + ")";

        wrapper.style.height = (794 * scale + 30) + "px";

    } else {

        certificate.style.transform = "none";

        wrapper.style.height = "auto";

    }

}

window.addEventListener("resize", resizeCertificate);

window.addEventListener("load", resizeCertificate);

/* === GENERATE SINGLE CERTIFICATE === */
async function generateSingle() {

    let name = document.getElementById("nameInput").value.trim();

    let desc = document.getElementById("descInput").value.trim();

    if (name === "" || desc === "") {

        alert("Enter name and description");

        return;

    }

    try {

        await generateAndSave(name, desc);

        alert("Certificate generated and saved successfully.");

    } catch(error) {

        alert("Unable to save certificate. Please try again.");

    }

}

/* === BULK EXCEL GENERATION === */
async function processExcel() {

    let file = document.getElementById("excelFile").files[0];

    if (!file) {

        alert("Select Excel file");

        return;

    }

    let reader = new FileReader();

    reader.onload = async function(e) {

        try {

            let data = new Uint8Array(e.target.result);

            let workbook = XLSX.read(data, {
                type: "array"
            });

            let sheet = workbook.Sheets[workbook.SheetNames[0]];

            let rows = XLSX.utils.sheet_to_json(sheet);

            if (rows.length === 0) {

                alert("No records found in Excel file.");

                return;

            }

            let completed = 0;

            let failed = 0;

            for (let row of rows) {

                if (!row.full_name || !row.description) {

                    continue;

                }

                try {

                    await generateAndSave(
                        String(row.full_name),
                        String(row.description)
                    );

                    completed++;

                } catch(error) {

                    console.error(error);

                    failed++;

                }

            }

            alert(
                "Bulk generation completed.\n\n" +
                "Successfully saved: " + completed +
                "\nFailed: " + failed
            );

        } catch(error) {

            console.error(error);

            alert("Error processing Excel file.");

        }

    };

    reader.readAsArrayBuffer(file);

}

/* === GENERATE AND SAVE CERTIFICATE === */
async function generateAndSave(name, desc) {

    document.getElementById("nameField").innerText = name;

    document.getElementById("descField").innerText = desc;

    let today = new Date().toLocaleDateString();

    document.getElementById("dateField").innerText = today;

    const certificate = document.getElementById("certificate");

    try {

        let canvas = await html2canvas(certificate, {

            scale: 2,

            backgroundColor: "#ffffff",

            useCORS: true,

            scrollX: 0,

            scrollY: 0

        });

        let imageData = canvas.toDataURL("image/png");

        let response = await fetch("save.php", {

            method: "POST",

            headers: {

                "Content-Type": "application/json"

            },

            body: JSON.stringify({

                full_name: name,

                description: desc,

                date_created: today,

                image: imageData

            })

        });

        if (!response.ok) {

            throw new Error("Certificate saving failed.");

        }

        return true;

    } catch(error) {

        console.error(error);

        throw error;

    }

}


/* === PRINT CERTIFICATE === */
function printCertificate() {

    window.print();

}

</script>

</body>

</html>
