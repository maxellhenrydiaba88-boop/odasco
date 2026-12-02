<?php
session_start();
require_once "config.php";

/* ADMIN ACCESS PROTECTION */
if (
    !isset($_SESSION['admin_id']) ||
    !isset($_SESSION['is_admin']) ||
    $_SESSION['is_admin'] !== true
) {
    header("Location: login.php");
    exit;
}

$admin_id = (int) $_SESSION['admin_id'];

/* GET ADMIN INFORMATION */
$stmt = $pdo->prepare("
    SELECT id, username, face_enrolled_at
    FROM admins
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$admin_id]);

$admin = $stmt->fetch();

if (!$admin) {
    session_destroy();
    header("Location: login.php");
    exit;
}

/* CHECK WHETHER FACE IS ALREADY ENROLLED */
$face_record = $admin;

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Administrator Face Enrollment</title>

<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api/dist/face-api.js"></script>

<style>

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    min-height: 100vh;
    font-family: Arial, sans-serif;
    background: rgb(2, 50, 2);
    display: flex;
    align-items: center;
    justify-content: center;
    color: black;
}

.container {
    width: 95%;
    max-width: 900px;
    background: rgba(255,255,255);
    border: 1px solid black;
    border-radius: 25px;
    padding: 30px;
    box-shadow: 0 20px 30px white;
    backdrop-filter: blur(15px);
}

.header {
    text-align: center;
    margin-bottom: 25px;
}

.header h1 {
    margin: 0 0 8px;
    font-size: 28px;
}

.header p {
    color: black;
}

.camera-wrapper {
    position: relative;
    width: 100%;
    height: 30vh;
    max-width: 640px;
    margin: auto;
    border-radius: 20px;
    overflow: hidden;
    background: rgb(0, 0, 0);
}

video {
    display: block;
    width: 100%;
    height: auto;
    transform: scaleX(-1);
}

#overlay {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    transform: scaleX(-1);
}

.face-frame {
    position: absolute;
    width: 230px;
    height: 300px;
    border: 3px solid green;
    border-radius: 50%;
    left: 50%;
    top: 50%;
    transform: translate(-50%, -50%);
    pointer-events: none;
    box-shadow: 0 0 30px rgba(0,229,255,.35);
}

.status {
    text-align: center;
    margin: 20px 0;
    font-size: 17px;
    min-height: 25px;
}

.status.loading {
    color: rgb(0, 255, 0);
    font-weight: bold;
}

.status.success {
    color: rgb(0, 0, 0);
    font-weight: bold;
}

.status.error {
    color: rgb(255, 0, 0);
}

.controls {
    display: flex;
    justify-content: center;
    gap: 15px;
    flex-wrap: wrap;
}

button {
    border: none;
    padding: 14px 25px;
    border-radius: 10px;
    font-size: 16px;
    cursor: pointer;
    font-weight: bold;
}

#startCamera {
    background: rgb(0, 0, 255);
    color: white;
}

#enrollBtn {
    background: #00a86b;
    color: white;
}

#enrollBtn:disabled {
    background: #555;
    cursor: not-allowed;
}

#stopCamera {
    background: rgb(255, 0, 0);
    color: white;
}

.info {
    margin-top:22px;
    padding: 18px;
    border-radius: 12px;
    background: rgba(255,255,255,.09);
}

.info strong {
    color: red;
}

.existing {
    color: red;
    text-align: center;
    margin-bottom: 15px;
}

</style>

</head>

<body>

<div class="container">

    <div class="header">

        <h1>
            Administrator Face Enrollment
        </h1>

        <p>
            Register your face for administrator verification
        </p>

    </div>


    <!-- ADMIN INFORMATION -->

    <div class="info">

        <p>
            <strong>Administrator:</strong>

            <?= htmlspecialchars(
                $admin['username'],
                ENT_QUOTES,
                'UTF-8'
            ) ?>

        </p>


        <?php if (!empty($face_record['face_enrolled_at'])): ?>

            <p class="existing">
                ✓ A face is already enrolled for this administrator.
            </p>

        <?php endif; ?>

    </div>


    <!-- CAMERA -->

    <div class="camera-wrapper">

        <video
            id="video"
            autoplay
            muted
            playsinline>
        </video>

        <canvas id="overlay"></canvas>

        <div class="face-frame"></div>

    </div>


    <!-- STATUS -->

    <div
        id="status"
        class="status loading">

        Loading face recognition models...

    </div>


    <!-- CONTROLS -->

    <div class="controls">

        <button id="startCamera">
            Start Camera
        </button>

        <button
            id="enrollBtn"
            disabled>

            Enroll Face

        </button>

        <button id="stopCamera">
            Stop Camera
        </button>

    </div>


    <!-- INSTRUCTIONS -->

    <div class="info">

        <strong>
            Enrollment instructions
        </strong>

        <ul>

            <li> Face the camera directly. </li>

            <li> Make sure your face is clearly visible.</li>

            <li> Use good lighting. </li>

            <li> Remove anything covering your face. </li>

            <li> Keep your head inside the oval. </li>

        </ul>

    </div>

</div>


<script>

const video =
    document.getElementById("video");

const overlay =
    document.getElementById("overlay");

const statusText =
    document.getElementById("status");

const startCameraBtn =
    document.getElementById("startCamera");

const stopCameraBtn =
    document.getElementById("stopCamera");

const enrollBtn =
    document.getElementById("enrollBtn");


let stream = null;

let modelsLoaded = false;

let faceReady = false;


/* MODEL LOCATION */

const MODEL_URL =
    "https://cdn.jsdelivr.net/gh/vladmandic/face-api/model";


/* LOAD MODELS */
async function loadModels() {

    try {

        statusText.className =
            "status loading";

        statusText.textContent =
            "Loading face recognition models...";


        await faceapi.nets.tinyFaceDetector
            .loadFromUri(MODEL_URL);


        await faceapi.nets.faceLandmark68Net
            .loadFromUri(MODEL_URL);


        await faceapi.nets.faceRecognitionNet
            .loadFromUri(MODEL_URL);


        modelsLoaded = true;


        statusText.className =
            "status success";

        statusText.textContent =
            "Models loaded. Start the camera.";

    }

    catch (error) {

        console.error(error);

        statusText.className =
            "status error";

        statusText.textContent =
            "Unable to load face recognition models.";

    }

}


/* START CAMERA */
startCameraBtn.addEventListener(
    "click",
    async () => {

        if (!modelsLoaded) {

            alert(
                "Face recognition models are still loading."
            );

            return;

        }


        try {

            stream =
                await navigator.mediaDevices
                    .getUserMedia({

                        video: {

                            width: {
                                ideal: 640
                            },

                            height: {
                                ideal: 480
                            },

                            facingMode: "user"

                        },

                        audio: false

                    });


            video.srcObject =
                stream;

            statusText.className =
                "status loading";

            statusText.textContent =
                "Camera started. Position your face.";

            enrollBtn.disabled =
                true;


            detectFace();

        }

        catch (error) {

            console.error(error);

            statusText.className =
                "status error";

            statusText.textContent =
                "Camera access was denied or unavailable.";

        }

    }
);


/* FACE DETECTION */
async function detectFace() {

    if (!stream) {
        return;
    }

    if (video.readyState < 2) {

        requestAnimationFrame(
            detectFace
        );

        return;

    }


    const displaySize = {
        width: video.videoWidth,
        height: video.videoHeight
    };


    overlay.width =
        displaySize.width;

    overlay.height =
        displaySize.height;


    const detection =
        await faceapi
            .detectSingleFace(
                video,
                new faceapi.TinyFaceDetectorOptions({

                    inputSize: 320,

                    scoreThreshold: 0.5

                })
            )
            .withFaceLandmarks();


    const ctx =
        overlay.getContext("2d");


    ctx.clearRect(
        0,
        0,
        overlay.width,
        overlay.height
    );


    if (detection) {

        const resized =
            faceapi.resizeResults(
                detection,
                displaySize
            );


        faceapi.draw.drawDetections(
            overlay,
            resized
        );


        faceapi.draw.drawFaceLandmarks(
            overlay,
            resized
        );


        faceReady =
            true;

        enrollBtn.disabled =
            false;

        statusText.className =
            "status success";

        statusText.textContent =
            "Face detected. You can enroll now.";

    }

    else {

        faceReady =
            false;

        enrollBtn.disabled =
            true;

        statusText.className =
            "status loading";

        statusText.textContent =
            "No face detected. Look at the camera.";

    }


    requestAnimationFrame(
        detectFace
    );

}


/* ENROLL FACE */
enrollBtn.addEventListener(
    "click",
    async () => {

        if (!faceReady) {

            alert(
                "Please position your face correctly."
            );

            return;

        }

        enrollBtn.disabled =
            true;

        statusText.className =
            "status loading";

        statusText.textContent =
            "Capturing and processing face...";

        try {

            /* Create face descriptor */
            const detection =
                await faceapi
                    .detectSingleFace(
                        video,
                        new faceapi.TinyFaceDetectorOptions({
                            inputSize: 320,
                            scoreThreshold: 0.5
                        })
                    )
                    .withFaceLandmarks()
                    .withFaceDescriptor();


            if (!detection) {

                throw new Error(
                    "No face detected."
                );

            }


            /* Convert descriptor to normal JavaScript array */
            const descriptor =
                Array.from(
                    detection.descriptor
                );


            /* Capture image */
            const canvas =
                document.createElement(
                    "canvas"
                );


            canvas.width =
                video.videoWidth;


            canvas.height =
                video.videoHeight;


            const context =
                canvas.getContext("2d");


            context.drawImage(
                video,
                0,
                0,
                canvas.width,
                canvas.height
            );


            const image =
                canvas.toDataURL(
                    "image/jpeg",
                    0.85
                );


            /* Send to PHP */
            const response =
                await fetch(
                    "save_admin_face.php",
                    {
                        method: "POST",

                        headers: {
                            "Content-Type":
                                "application/json"
                        },

                        body: JSON.stringify({

                            descriptor:
                                descriptor,

                            image:
                                image

                        })

                    }
                );


            const result =
                await response.json();


            if (result.success) {

                statusText.className =
                    "status success";


                statusText.textContent =
                    "✓ Face enrolled successfully.";


                alert(
                    "Administrator face enrollment completed."
                );


            }

            else {

                throw new Error(
                    result.message ||
                    "Enrollment failed."
                );

            }

        }

        catch (error) {

            console.error(error);

            statusText.className =
                "status error";

            statusText.textContent =
                error.message;

            enrollBtn.disabled =
                false;

        }

    }
);


/* STOP CAMERA */
stopCameraBtn.addEventListener(
    "click",
    () => {

        if (stream) {

            stream
                .getTracks()
                .forEach(
                    track =>
                        track.stop()
                );


            stream =
                null;


            video.srcObject =
                null;

        }


        faceReady =
            false;

        enrollBtn.disabled =
            true;

        statusText.className =
            "status loading";

        statusText.textContent =
            "Camera stopped.";

    }
);


/* LOAD MODELS WHEN PAGE OPEN */

loadModels();

</script>

</body>

</html>
