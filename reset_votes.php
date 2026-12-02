<?php

require_once "config.php";

try {

    /*
     * IMPORTANT:
     * Do NOT put ALTER TABLE inside the transaction.
     */

    // Start transaction
    $pdo->beginTransaction();

    /*
     * 1. Delete every vote
     */
    $pdo->exec("
        DELETE FROM votes
    ");


    /*
     * 2. Reset every student's voting status
     */
    $pdo->exec("
        UPDATE students
        SET has_voted = 0
    ");


    /*
     * 3. Commit both changes together
     */
    $pdo->commit();


    /*
     * 4. Reset AUTO_INCREMENT separately.
     *
     * This is intentionally AFTER commit because
     * ALTER TABLE can implicitly commit in MySQL.
     */
    try {

        $pdo->exec("
            ALTER TABLE votes AUTO_INCREMENT = 1
        ");

    } catch (Throwable $e) {

        /*
         * AUTO_INCREMENT reset is not critical.
         * The votes have already been successfully cleared.
         */
    }


    /*
     * Verify the reset
     */
    $remainingVotes = $pdo
        ->query("SELECT COUNT(*) FROM votes")
        ->fetchColumn();


    $studentsVoted = $pdo
        ->query("
            SELECT COUNT(*)
            FROM students
            WHERE has_voted = 1
        ")
        ->fetchColumn();


    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>

        <meta charset="UTF-8">

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1.0"
        >

        <title>Election Reset</title>

        <style>

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #f4f6f5;
                font-family: Arial, sans-serif;
            }

            .box {
                width: min(500px, 90%);
                background: white;
                padding: 35px;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0,0,0,.12);
                border-top: 5px solid #006b3f;
                text-align: center;
            }

            h1 {
                color: #006b3f;
                margin-bottom: 20px;
            }

            .success {
                color: #006b3f;
                font-weight: bold;
                font-size: 18px;
            }

            .result {
                background: #f5f7f6;
                padding: 15px;
                margin-top: 20px;
                border-radius: 8px;
                text-align: left;
            }

            .result div {
                padding: 8px 0;
                border-bottom: 1px solid #ddd;
            }

            .result div:last-child {
                border-bottom: none;
            }

            .danger {
                color: #b42318;
                font-weight: bold;
            }

        </style>

    </head>

    <body>

        <div class="box">

            <h1>✓ Election Reset</h1>

            <div class="success">
                Election data has been reset successfully.
            </div>

            <div class="result">

                <div>
                    Remaining vote records:
                    <strong>
                        <?= (int)$remainingVotes ?>
                    </strong>
                </div>

                <div>
                    Students still marked as voted:
                    <strong>
                        <?= (int)$studentsVoted ?>
                    </strong>
                </div>

            </div>

            <?php if (
                (int)$remainingVotes === 0 &&
                (int)$studentsVoted === 0
            ): ?>

                <p class="success">
                    ✓ The voting system is ready for a new election.
                </p>

            <?php else: ?>

                <p class="danger">
                    Warning: Some voting data still exists.
                </p>

            <?php endif; ?>

        </div>

    </body>

    </html>

    <?php

} catch (Throwable $e) {

    /*
     * Only rollback if a transaction is actually active.
     */
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    ?>

    <!DOCTYPE html>
    <html lang="en">

    <head>

        <meta charset="UTF-8">

        <title>Reset Failed</title>

        <style>

            body {
                margin: 0;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #f4f6f5;
                font-family: Arial, sans-serif;
            }

            .box {
                width: min(550px, 90%);
                background: white;
                padding: 35px;
                border-radius: 12px;
                box-shadow: 0 10px 30px rgba(0,0,0,.12);
                border-top: 5px solid #b42318;
            }

            h1 {
                color: #b42318;
            }

            .error {
                background: #fff0ef;
                border: 1px solid #f1b8b5;
                color: #8a1c13;
                padding: 15px;
                border-radius: 7px;
                line-height: 1.6;
            }

        </style>

    </head>

    <body>

        <div class="box">

            <h1>Reset Failed</h1>

            <div class="error">

                <?= htmlspecialchars(
                    $e->getMessage(),
                    ENT_QUOTES,
                    'UTF-8'
                ) ?>

            </div>

        </div>

    </body>

    </html>

    <?php
}
?>
