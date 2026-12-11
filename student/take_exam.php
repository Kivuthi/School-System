<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| Protect Student Page
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: ../login.php");
    exit;
}

$student_id   = (int) $_SESSION["user_id"];
$student_name = $_SESSION["full_name"] ?? "Student";


/*
|--------------------------------------------------------------------------
| Validate Examination ID
|--------------------------------------------------------------------------
*/

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    header("Location: dashboard.php");
    exit;
}

$exam_id = (int) $_GET["id"];


/*
|--------------------------------------------------------------------------
| Get Examination
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.title,
        e.description,
        e.duration,
        e.total_marks,
        e.pass_mark,
        e.start_time,
        e.end_time,
        e.status,
        (e.start_time IS NULL OR e.start_time <= NOW()) AS has_started,
        (e.end_time IS NULL OR e.end_time >= NOW()) AS has_not_ended,
        s.subject_name,
        s.subject_code

    FROM exams e

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE e.id = ?

    LIMIT 1
");

$stmt->execute([$exam_id]);

$exam = $stmt->fetch();

if (!$exam) {
    header("Location: dashboard.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Examination Must Be Active
|--------------------------------------------------------------------------
*/

if ($exam["status"] !== "active") {
    header("Location: dashboard.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Check Examination Schedule
|--------------------------------------------------------------------------
*/

if (!(int)$exam["has_started"]) {
    http_response_code(403);
    exit('This examination has not started yet. <a href="dashboard.php">Return to dashboard</a>');
}

if (!(int)$exam["has_not_ended"]) {
    http_response_code(403);
    exit('This examination has closed. <a href="dashboard.php">Return to dashboard</a>');
}


/*
|--------------------------------------------------------------------------
| Check Existing Attempt
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT *
    FROM exam_attempts
    WHERE exam_id = ?
    AND student_id = ?
    LIMIT 1
");

$stmt->execute([
    $exam_id,
    $student_id
]);

$attempt = $stmt->fetch();


/*
|--------------------------------------------------------------------------
| Prevent Re-Taking Completed Examination
|--------------------------------------------------------------------------
*/

if (
    $attempt &&
    in_array(
        $attempt["status"],
        ["submitted", "auto_submitted"],
        true
    )
) {
    header(
        "Location: result.php?attempt_id=" .
        (int) $attempt["id"]
    );
    exit;
}


/*
|--------------------------------------------------------------------------
| Create Attempt
|--------------------------------------------------------------------------
*/

if (!$attempt) {

    try {

        $stmt = $pdo->prepare("
            INSERT INTO exam_attempts
            (
                exam_id,
                student_id,
                started_at,
                score,
                percentage,
                status
            )
            VALUES
            (
                ?,
                ?,
                NOW(),
                0,
                0,
                'in_progress'
            )
        ");

        $stmt->execute([
            $exam_id,
            $student_id
        ]);

        $attempt_id = (int) $pdo->lastInsertId();

        /*
        |--------------------------------------------------------------------------
        | Retrieve Attempt
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT *
            FROM exam_attempts
            WHERE id = ?
            LIMIT 1
        ");

        $stmt->execute([$attempt_id]);

        $attempt = $stmt->fetch();

    } catch (PDOException $e) {

        /*
        | A duplicate attempt may have been created by
        | another request. Retrieve the existing one.
        */

        $stmt = $pdo->prepare("
            SELECT *
            FROM exam_attempts
            WHERE exam_id = ?
            AND student_id = ?
            LIMIT 1
        ");

        $stmt->execute([
            $exam_id,
            $student_id
        ]);

        $attempt = $stmt->fetch();

        if (!$attempt) {
            die("Unable to start examination.");
        }
    }
}

$attempt_id = (int) $attempt["id"];


/*
|--------------------------------------------------------------------------
| Calculate Remaining Examination Time
|--------------------------------------------------------------------------
|
| IMPORTANT:
| MySQL created started_at using NOW().
| We therefore let MySQL calculate the elapsed time as well.
| This prevents PHP/MySQL timezone differences from changing the timer.
|
*/

$duration_seconds = ((int) $exam["duration"]) * 60;


/*
|--------------------------------------------------------------------------
| Calculate Elapsed Time Using MySQL
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        TIMESTAMPDIFF(
            SECOND,
            started_at,
            NOW()
        ) AS elapsed_seconds

    FROM exam_attempts

    WHERE id = ?

    LIMIT 1
");

$stmt->execute([
    $attempt_id
]);

$time_data = $stmt->fetch();

$elapsed_seconds =
    isset($time_data["elapsed_seconds"])
        ? (int) $time_data["elapsed_seconds"]
        : 0;


/*
|--------------------------------------------------------------------------
| Calculate Remaining Time
|--------------------------------------------------------------------------
*/

$remaining_seconds =
    $duration_seconds - $elapsed_seconds;


/*
|--------------------------------------------------------------------------
| Also Respect Examination End Time
|--------------------------------------------------------------------------
|
| Calculate this in MySQL too so that all examination timing uses
| the same clock.
|
*/

if (!empty($exam["end_time"])) {

    $stmt = $pdo->prepare("
        SELECT TIMESTAMPDIFF(
            SECOND,
            NOW(),
            end_time
        ) AS seconds_until_close

        FROM exams

        WHERE id = ?

        LIMIT 1
    ");

    $stmt->execute([
        $exam_id
    ]);

    $end_time_data = $stmt->fetch();

    if (
        $end_time_data &&
        $end_time_data["seconds_until_close"] !== null
    ) {

        $seconds_until_exam_closes =
            (int) $end_time_data["seconds_until_close"];

        $remaining_seconds = min(
            $remaining_seconds,
            $seconds_until_exam_closes
        );
    }
}


/*
|--------------------------------------------------------------------------
| Safety Checks
|--------------------------------------------------------------------------
*/

if ($remaining_seconds < 0) {
    $remaining_seconds = 0;
}

if ($remaining_seconds > $duration_seconds) {
    $remaining_seconds = $duration_seconds;
}


/*
|--------------------------------------------------------------------------
| Get Questions
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id,
        question_text,
        question_type,
        marks

    FROM questions

    WHERE exam_id = ?

    ORDER BY id ASC
");

$stmt->execute([$exam_id]);

$questions = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Load Choices
|--------------------------------------------------------------------------
*/

foreach ($questions as $key => $question) {

    $stmt = $pdo->prepare("
        SELECT
            id,
            choice_text

        FROM choices

        WHERE question_id = ?

        ORDER BY id ASC
    ");

    $stmt->execute([
        $question["id"]
    ]);

    $questions[$key]["choices"] =
        $stmt->fetchAll();
}

$total_questions = count($questions);

?>
<!DOCTYPE html>

<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1.0"
>

<title>
    <?= htmlspecialchars($exam["title"]) ?>
    | ExamPortal
</title>


<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
>


<style>

/* =========================================================
   GENERAL
========================================================= */

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family:
        Inter,
        Arial,
        Helvetica,
        sans-serif;

    background: #111516;
    color: #f5f5f5;
    min-height: 100vh;
}

button,
input {
    font-family: inherit;
}


/* =========================================================
   HEADER
========================================================= */

.exam-header {
    min-height: 82px;

    background: #0c1424;

    border-bottom: 1px solid #293446;

    display: flex;
    align-items: center;
    justify-content: space-between;

    padding: 0 40px;

    position: sticky;
    top: 0;
    z-index: 100;
}

.brand {
    display: flex;
    align-items: center;
    gap: 13px;
}

.brand-icon {
    width: 42px;
    height: 42px;

    border-radius: 12px;

    background: #3023c8;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 20px;
}

.brand h2 {
    font-size: 18px;
}

.brand span {
    display: block;

    margin-top: 3px;

    font-size: 11px;

    color: #aab4c5;
}


/* =========================================================
   TIMER
========================================================= */

.timer-box {
    display: flex;
    align-items: center;
    gap: 12px;

    padding: 10px 18px;

    border-radius: 10px;

    background: #171c1e;

    border: 1px solid #374047;
}

.timer-icon {
    color: #58a6ff;
    font-size: 18px;
}

.timer-label {
    color: #9ba6ae;
    font-size: 11px;
}

#timer {
    font-size: 20px;
    font-weight: 700;
    letter-spacing: 1px;
}


/* =========================================================
   MAIN
========================================================= */

.exam-container {
    width: min(1200px, 94%);
    margin: 35px auto 80px;
}


/* =========================================================
   EXAM INFORMATION
========================================================= */

.exam-info {
    background:
        linear-gradient(
            110deg,
            #34299e,
            #194fc0
        );

    border-radius: 15px;

    padding: 28px 32px;

    margin-bottom: 25px;

    display: flex;
    justify-content: space-between;
    align-items: center;

    gap: 20px;
}

.subject-label {
    font-size: 12px;

    text-transform: uppercase;

    color: #a9d1ff;

    font-weight: 700;

    letter-spacing: .5px;
}

.exam-info h1 {
    margin-top: 8px;

    font-size: 27px;
}

.exam-description {
    margin-top: 10px;

    max-width: 720px;

    color: #d8e4ff;

    line-height: 1.6;

    font-size: 14px;
}

.exam-meta {
    display: flex;
    gap: 25px;

    margin-top: 17px;

    font-size: 13px;

    color: #dce7ff;
}

.exam-meta span {
    display: flex;
    gap: 7px;
    align-items: center;
}

.exam-progress-box {
    min-width: 130px;

    padding: 18px;

    background: rgba(0,0,0,.18);

    border-radius: 12px;

    text-align: center;
}

.exam-progress-box span {
    display: block;

    font-size: 11px;

    color: #cbd8ff;
}

.exam-progress-box strong {
    display: block;

    font-size: 27px;

    margin-top: 5px;
}


/* =========================================================
   PROGRESS
========================================================= */

.progress-section {
    background: #171b1c;

    border: 1px solid #343a3d;

    border-radius: 13px;

    padding: 20px 24px;

    margin-bottom: 22px;
}

.progress-top {
    display: flex;
    justify-content: space-between;

    margin-bottom: 12px;

    font-size: 13px;
}

.progress-top span {
    color: #aeb5b9;
}

.progress-bar {
    height: 8px;

    background: #252b2d;

    border-radius: 10px;

    overflow: hidden;
}

.progress-fill {
    height: 100%;

    width: 0;

    background: #3d5cff;

    transition: width .3s ease;
}


/* =========================================================
   QUESTIONS
========================================================= */

.question-card {
    background: #171b1c;

    border: 1px solid #343a3d;

    border-radius: 13px;

    margin-bottom: 20px;

    overflow: hidden;
}

.question-header {
    display: flex;

    justify-content: space-between;

    gap: 20px;

    padding: 20px 24px;

    border-bottom: 1px solid #303638;
}

.question-number {
    color: #65a9ff;

    font-size: 13px;

    font-weight: 700;

    margin-bottom: 8px;
}

.question-text {
    font-size: 17px;

    line-height: 1.5;

    font-weight: 600;
}

.question-marks {
    white-space: nowrap;

    background: #22282a;

    border-radius: 8px;

    padding: 8px 12px;

    font-size: 12px;

    color: #c3c9cc;
}


/* =========================================================
   ANSWERS
========================================================= */

.answer-list {
    padding: 20px 24px;

    display: grid;

    gap: 12px;
}

.answer-option {
    position: relative;
}

.answer-option input {
    position: absolute;

    opacity: 0;

    pointer-events: none;
}

.answer-option label {
    display: flex;

    align-items: center;

    gap: 14px;

    min-height: 55px;

    padding: 12px 15px;

    border: 1px solid #3a4246;

    border-radius: 10px;

    cursor: pointer;

    transition: .2s ease;

    color: #d7dcde;
}

.answer-option label:hover {
    border-color: #5268ff;

    background: #1d2227;
}

.answer-letter {
    width: 31px;
    height: 31px;

    border-radius: 8px;

    background: #252b2e;

    display: flex;
    align-items: center;
    justify-content: center;

    font-weight: 700;

    color: #67aaff;

    flex-shrink: 0;
}

.answer-option input:checked + label {
    border-color: #4b55ff;

    background: rgba(60,65,220,.15);
}

.answer-option input:checked + label .answer-letter {
    background: #3932d1;

    color: white;
}


/* =========================================================
   EMPTY EXAM
========================================================= */

.no-questions {
    background: #171b1c;

    border: 1px solid #343a3d;

    border-radius: 13px;

    padding: 60px 30px;

    text-align: center;
}

.no-questions i {
    font-size: 40px;

    color: #4e83ff;

    margin-bottom: 18px;
}

.no-questions h3 {
    margin-bottom: 8px;
}

.no-questions p {
    color: #999;
}


/* =========================================================
   SUBMIT AREA
========================================================= */

.submit-area {
    background: #171b1c;

    border: 1px solid #343a3d;

    border-radius: 13px;

    padding: 22px 24px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    gap: 20px;

    margin-top: 25px;
}

.answer-summary {
    color: #aeb5b9;

    font-size: 13px;
}

.answer-summary strong {
    color: white;
}

.submit-button {
    border: none;

    background: #3024c8;

    color: white;

    padding: 13px 24px;

    border-radius: 8px;

    font-size: 14px;

    font-weight: 700;

    cursor: pointer;

    transition: .2s;
}

.submit-button:hover {
    background: #4133e2;
}

.submit-button:disabled {
    opacity: .5;
    cursor: not-allowed;
}


/* =========================================================
   WARNING MODAL
========================================================= */

.modal-overlay {
    position: fixed;

    inset: 0;

    background: rgba(0,0,0,.72);

    z-index: 999;

    display: none;

    align-items: center;

    justify-content: center;

    padding: 20px;
}

.modal-overlay.show {
    display: flex;
}

.modal {
    width: min(450px, 100%);

    background: #181d1f;

    border: 1px solid #3a4245;

    border-radius: 14px;

    padding: 27px;
}

.modal-icon {
    width: 50px;
    height: 50px;

    border-radius: 50%;

    background: rgba(255,165,0,.12);

    color: #ffae3d;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 22px;

    margin-bottom: 17px;
}

.modal h3 {
    margin-bottom: 10px;
}

.modal p {
    color: #aeb5b9;

    font-size: 14px;

    line-height: 1.6;
}

.modal-buttons {
    display: flex;

    justify-content: flex-end;

    gap: 10px;

    margin-top: 22px;
}

.cancel-button,
.confirm-button {
    border: none;

    padding: 11px 17px;

    border-radius: 7px;

    cursor: pointer;

    font-weight: 600;
}

.cancel-button {
    background: #292f32;

    color: white;
}

.confirm-button {
    background: #3024c8;

    color: white;
}


/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 700px) {

    .exam-header {
        padding: 12px 18px;
    }

    .brand span {
        display: none;
    }

    .exam-info {
        flex-direction: column;

        align-items: flex-start;
    }

    .exam-progress-box {
        width: 100%;
    }

    .exam-meta {
        flex-direction: column;

        gap: 8px;
    }

    .submit-area {
        flex-direction: column;

        align-items: stretch;
    }

    .submit-button {
        width: 100%;
    }
}


/* =========================================================
   SECURE FULLSCREEN EXAM MODE
========================================================= */
body.exam-locked {
    overflow: hidden;
}

#examLockOverlay {
    position: fixed;
    inset: 0;
    z-index: 5000;
    background: rgba(5, 9, 15, .97);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px;
}

#examLockOverlay.hidden {
    display: none;
}

.exam-lock-card {
    width: min(560px, 100%);
    background: #171b1c;
    border: 1px solid #38424b;
    border-radius: 18px;
    padding: 34px;
    text-align: center;
    box-shadow: 0 25px 80px rgba(0,0,0,.45);
}

.exam-lock-icon {
    width: 70px;
    height: 70px;
    margin: 0 auto 20px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: rgba(61,92,255,.14);
    color: #6d8cff;
    font-size: 28px;
}

.exam-lock-card h2 {
    margin-bottom: 12px;
    font-size: 25px;
}

.exam-lock-card p {
    color: #aeb8c3;
    line-height: 1.65;
    font-size: 14px;
}

.exam-lock-warning {
    margin-top: 18px;
    padding: 13px 15px;
    border-radius: 10px;
    background: rgba(255,174,61,.09);
    border: 1px solid rgba(255,174,61,.30);
    color: #ffc36b;
    font-size: 13px;
    line-height: 1.55;
}

.exam-lock-counter {
    margin-top: 17px;
    font-weight: 700;
    color: #ffcf75;
}

.exam-lock-button {
    margin-top: 23px;
    width: 100%;
    border: 0;
    border-radius: 10px;
    padding: 14px 18px;
    background: #3024c8;
    color: #fff;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
}

.exam-lock-button:hover {
    background: #4133e2;
}

.exam-lock-button:disabled {
    opacity: .55;
    cursor: not-allowed;
}

.exam-security-badge {
    position: fixed;
    right: 18px;
    bottom: 18px;
    z-index: 250;
    background: #111820;
    border: 1px solid #33404d;
    border-radius: 10px;
    padding: 9px 13px;
    color: #b8c4cf;
    font-size: 12px;
    box-shadow: 0 8px 25px rgba(0,0,0,.25);
}

</style>

</head>


<body>


<!-- SECURE FULLSCREEN EXAM LOCK -->
<div id="examLockOverlay">
    <div class="exam-lock-card">
        <div class="exam-lock-icon">
            <i class="fa-solid fa-shield-halved"></i>
        </div>

        <h2 id="examLockTitle">Secure Examination Mode</h2>

        <p id="examLockMessage">
            This examination must be completed in full-screen mode.
            Leaving full screen or switching away from the examination
            will count as a violation.
        </p>

        <div class="exam-lock-warning">
            You are allowed a maximum of <strong>3 violations</strong>.
            On the third violation, the examination will be submitted automatically.
            The examination timer continues to run while this screen is displayed.
        </div>

        <div class="exam-lock-counter" id="examLockCounter">
            Violations: 0 / 3
        </div>

        <button type="button" class="exam-lock-button" id="enterFullscreenButton">
            <i class="fa-solid fa-expand"></i>
            Enter Full Screen &amp; Begin Exam
        </button>
    </div>
</div>

<div class="exam-security-badge" id="examSecurityBadge">
    <i class="fa-solid fa-shield-halved"></i>
    Secure Mode · Violations 0/3
</div>



<header class="exam-header">

    <div class="brand">

        <div class="brand-icon">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>

        <div>
            <h2>ExamPortal</h2>
            <span>Online Examination</span>
        </div>

    </div>


    <div class="timer-box">

        <div class="timer-icon">
            <i class="fa-regular fa-clock"></i>
        </div>

        <div>

            <div class="timer-label">
                Time Remaining
            </div>

            <div id="timer">
                --:--
            </div>

        </div>

    </div>

</header>


<main class="exam-container">


    <!-- EXAM INFORMATION -->

    <section class="exam-info">

        <div>

            <div class="subject-label">

                <?= htmlspecialchars(
                    $exam["subject_code"]
                ) ?>

                —

                <?= htmlspecialchars(
                    $exam["subject_name"]
                ) ?>

            </div>


            <h1>
                <?= htmlspecialchars(
                    $exam["title"]
                ) ?>
            </h1>


            <?php if (!empty($exam["description"])): ?>

                <p class="exam-description">

                    <?= nl2br(
                        htmlspecialchars(
                            $exam["description"]
                        )
                    ) ?>

                </p>

            <?php endif; ?>


            <div class="exam-meta">

                <span>

                    <i class="fa-regular fa-clock"></i>

                    <?= (int)$exam["duration"] ?>
                    minutes

                </span>


                <span>

                    <i class="fa-solid fa-list-check"></i>

                    <?= $total_questions ?>
                    questions

                </span>


                <span>

                    <i class="fa-solid fa-star"></i>

                    <?= htmlspecialchars(
                        $exam["total_marks"]
                    ) ?>
                    marks

                </span>

            </div>

        </div>


        <div class="exam-progress-box">

            <span>Answered</span>

            <strong id="answeredTop">
                0 / <?= $total_questions ?>
            </strong>

        </div>

    </section>


    <?php if ($total_questions > 0): ?>


        <!-- PROGRESS -->

        <section class="progress-section">

            <div class="progress-top">

                <strong>
                    Examination Progress
                </strong>

                <span id="progressText">
                    0 of <?= $total_questions ?> answered
                </span>

            </div>


            <div class="progress-bar">

                <div
                    class="progress-fill"
                    id="progressFill"
                ></div>

            </div>

        </section>


        <!-- EXAM FORM -->

        <form
            id="examForm"
            action="submit_exam.php"
            method="POST"
        >

            <input
                type="hidden"
                name="attempt_id"
                value="<?= $attempt_id ?>"
            >

            <input
                type="hidden"
                name="exam_id"
                value="<?= $exam_id ?>"
            >

            <input
                type="hidden"
                name="auto_submit"
                id="autoSubmit"
                value="0"
            >


            <?php
            foreach ($questions as $index => $question):

                $question_number =
                    $index + 1;
            ?>


                <article
                    class="question-card"
                    id="question-<?= (int)$question["id"] ?>"
                >


                    <div class="question-header">


                        <div>

                            <div class="question-number">

                                QUESTION
                                <?= $question_number ?>
                                OF
                                <?= $total_questions ?>

                            </div>


                            <div class="question-text">

                                <?= nl2br(
                                    htmlspecialchars(
                                        $question["question_text"]
                                    )
                                ) ?>

                            </div>

                        </div>


                        <div class="question-marks">

                            <?= htmlspecialchars(
                                $question["marks"]
                            ) ?>

                            <?= ((float)$question["marks"] == 1)
                                ? "mark"
                                : "marks"
                            ?>

                        </div>


                    </div>


                    <div class="answer-list">


                        <?php
                        if (
                            empty(
                                $question["choices"]
                            )
                        ):
                        ?>


                            <p style="color:#999;">

                                No answer choices have
                                been configured for this
                                question.

                            </p>


                        <?php else: ?>


                            <?php
                            foreach (
                                $question["choices"]
                                as $choiceIndex => $choice
                            ):

                                $letter =
                                    chr(
                                        65 +
                                        $choiceIndex
                                    );
                            ?>


                                <div class="answer-option">


                                    <input
                                        type="radio"

                                        id="choice_<?= (int)$choice["id"] ?>"

                                        name="answers[<?= (int)$question["id"] ?>]"

                                        value="<?= (int)$choice["id"] ?>"
                                    >


                                    <label
                                        for="choice_<?= (int)$choice["id"] ?>"
                                    >

                                        <span class="answer-letter">
                                            <?= $letter ?>
                                        </span>


                                        <span>

                                            <?= htmlspecialchars(
                                                $choice["choice_text"]
                                            ) ?>

                                        </span>

                                    </label>


                                </div>


                            <?php endforeach; ?>


                        <?php endif; ?>


                    </div>


                </article>


            <?php endforeach; ?>


            <!-- SUBMISSION -->

            <section class="submit-area">


                <div class="answer-summary">

                    You have answered

                    <strong id="answeredBottom">
                        0
                    </strong>

                    of

                    <strong>
                        <?= $total_questions ?>
                    </strong>

                    questions.

                </div>


                <button
                    type="button"
                    class="submit-button"
                    id="submitButton"
                >

                    <i class="fa-solid fa-paper-plane"></i>

                    Submit Examination

                </button>


            </section>


        </form>


    <?php else: ?>


        <div class="no-questions">

            <i class="fa-solid fa-file-circle-question"></i>

            <h3>
                No Questions Available
            </h3>

            <p>
                Questions have not yet been added
                to this examination.
            </p>

        </div>


    <?php endif; ?>


</main>



<?php if ($total_questions > 0): ?>


<!-- SUBMISSION CONFIRMATION -->

<div
    class="modal-overlay"
    id="submitModal"
>

    <div class="modal">


        <div class="modal-icon">

            <i class="fa-solid fa-triangle-exclamation"></i>

        </div>


        <h3>
            Submit Examination?
        </h3>


        <p id="modalMessage">

            Once submitted, you will not be
            able to change your answers.

        </p>


        <div class="modal-buttons">


            <button
                type="button"
                class="cancel-button"
                id="cancelSubmit"
            >

                Continue Exam

            </button>


            <button
                type="button"
                class="confirm-button"
                id="confirmSubmit"
            >

                Submit Now

            </button>


        </div>


    </div>

</div>


<script>

/*
|--------------------------------------------------------------------------
| Configuration
|--------------------------------------------------------------------------
*/

const totalQuestions =
    <?= (int)$total_questions ?>;

let remainingSeconds =
    <?= (int)$remaining_seconds ?>;

let submitting = false;


/*
|--------------------------------------------------------------------------
| Elements
|--------------------------------------------------------------------------
*/

const examForm =
    document.getElementById("examForm");

const timerElement =
    document.getElementById("timer");

const answeredTop =
    document.getElementById("answeredTop");

const answeredBottom =
    document.getElementById("answeredBottom");

const progressText =
    document.getElementById("progressText");

const progressFill =
    document.getElementById("progressFill");

const submitButton =
    document.getElementById("submitButton");

const submitModal =
    document.getElementById("submitModal");

const cancelSubmit =
    document.getElementById("cancelSubmit");

const confirmSubmit =
    document.getElementById("confirmSubmit");

const modalMessage =
    document.getElementById("modalMessage");

const autoSubmit =
    document.getElementById("autoSubmit");


/*
|--------------------------------------------------------------------------
| Secure Fullscreen Examination Mode
|--------------------------------------------------------------------------
|
| Browser security rules mean a website cannot permanently trap a user in
| fullscreen or prevent operating-system shortcuts such as Alt+Tab.
| Instead, this page locks the examination UI, records local violations,
| and auto-submits on the third violation.
|
*/

const MAX_EXAM_VIOLATIONS = 3;

let examLockStarted = false;
let examViolations = 0;
let lastViolationAt = 0;

const examLockOverlay =
    document.getElementById("examLockOverlay");

const examLockTitle =
    document.getElementById("examLockTitle");

const examLockMessage =
    document.getElementById("examLockMessage");

const examLockCounter =
    document.getElementById("examLockCounter");

const enterFullscreenButton =
    document.getElementById("enterFullscreenButton");

const examSecurityBadge =
    document.getElementById("examSecurityBadge");


function fullscreenElement() {
    return (
        document.fullscreenElement ||
        document.webkitFullscreenElement ||
        null
    );
}


async function requestExamFullscreen() {

    const target = document.documentElement;

    try {

        if (target.requestFullscreen) {
            await target.requestFullscreen();
        } else if (target.webkitRequestFullscreen) {
            target.webkitRequestFullscreen();
        } else {
            throw new Error("Fullscreen is not supported by this browser.");
        }

        examLockStarted = true;

        examLockOverlay.classList.add("hidden");
        document.body.classList.remove("exam-locked");

        enterFullscreenButton.innerHTML =
            '<i class="fa-solid fa-expand"></i> Return to Full Screen';

    } catch (error) {

        examLockTitle.textContent =
            "Full Screen Required";

        examLockMessage.textContent =
            "Your browser did not enter full-screen mode. Please allow full-screen access and try again.";
    }
}


function updateViolationDisplay() {

    examLockCounter.textContent =
        "Violations: " +
        examViolations +
        " / " +
        MAX_EXAM_VIOLATIONS;

    examSecurityBadge.innerHTML =
        '<i class="fa-solid fa-shield-halved"></i> Secure Mode · Violations ' +
        examViolations +
        "/" +
        MAX_EXAM_VIOLATIONS;
}


function showExamLock(reason) {

    if (submitting) {
        return;
    }

    examLockTitle.textContent =
        "Examination Paused";

    examLockMessage.textContent = reason;

    examLockOverlay.classList.remove("hidden");
    document.body.classList.add("exam-locked");

    enterFullscreenButton.innerHTML =
        '<i class="fa-solid fa-expand"></i> Return to Full Screen';
}


function submitForSecurityViolation() {

    if (submitting) {
        return;
    }

    submitting = true;

    clearInterval(timerInterval);

    autoSubmit.value = "1";

    examLockTitle.textContent =
        "Examination Submitted";

    examLockMessage.textContent =
        "The maximum number of examination security violations was reached. Your examination is being submitted automatically.";

    enterFullscreenButton.disabled = true;
    enterFullscreenButton.textContent = "Submitting...";

    setTimeout(function () {
        examForm.submit();
    }, 700);
}


function recordExamViolation(reason) {

    if (!examLockStarted || submitting) {
        return;
    }

    /*
    | Avoid counting the same user action twice when the browser fires
    | fullscreen and visibility events almost simultaneously.
    */
    const now = Date.now();

    if (now - lastViolationAt < 1200) {
        showExamLock(reason);
        return;
    }

    lastViolationAt = now;
    examViolations++;

    updateViolationDisplay();

    if (examViolations >= MAX_EXAM_VIOLATIONS) {
        showExamLock(reason);
        submitForSecurityViolation();
        return;
    }

    showExamLock(
        reason +
        " Violation " +
        examViolations +
        " of " +
        MAX_EXAM_VIOLATIONS +
        " has been recorded."
    );
}


enterFullscreenButton.addEventListener(
    "click",
    requestExamFullscreen
);


document.addEventListener(
    "fullscreenchange",
    function () {

        if (
            examLockStarted &&
            !submitting &&
            !fullscreenElement()
        ) {
            recordExamViolation(
                "You exited full-screen examination mode."
            );
        }
    }
);


document.addEventListener(
    "webkitfullscreenchange",
    function () {

        if (
            examLockStarted &&
            !submitting &&
            !fullscreenElement()
        ) {
            recordExamViolation(
                "You exited full-screen examination mode."
            );
        }
    }
);


document.addEventListener(
    "visibilitychange",
    function () {

        if (
            examLockStarted &&
            !submitting &&
            document.hidden
        ) {
            recordExamViolation(
                "You switched away from the examination window."
            );
        }
    }
);


/*
|--------------------------------------------------------------------------
| Deterrent Controls
|--------------------------------------------------------------------------
|
| These controls discourage casual copying/inspection. They are not a
| substitute for server-side security and cannot block OS-level shortcuts.
|
*/

document.addEventListener(
    "contextmenu",
    function (event) {

        if (examLockStarted && !submitting) {
            event.preventDefault();
        }
    }
);


document.addEventListener(
    "keydown",
    function (event) {

        if (!examLockStarted || submitting) {
            return;
        }

        const key = event.key.toLowerCase();

        const blocked =
            event.key === "F12" ||
            (event.ctrlKey && ["u", "s", "p", "c"].includes(key)) ||
            (event.ctrlKey && event.shiftKey && ["i", "j", "c"].includes(key));

        if (blocked) {
            event.preventDefault();
        }
    }
);


/*
|--------------------------------------------------------------------------
| Initial Lock
|--------------------------------------------------------------------------
*/

document.body.classList.add("exam-locked");
updateViolationDisplay();



/*
|--------------------------------------------------------------------------
| Count Answered Questions
|--------------------------------------------------------------------------
*/

function updateProgress() {

    const checked =
        document.querySelectorAll(
            'input[type="radio"]:checked'
        );

    const answered =
        checked.length;

    answeredTop.textContent =
        answered +
        " / " +
        totalQuestions;

    answeredBottom.textContent =
        answered;

    progressText.textContent =
        answered +
        " of " +
        totalQuestions +
        " answered";

    const percentage =
        totalQuestions > 0
        ? (answered / totalQuestions) * 100
        : 0;

    progressFill.style.width =
        percentage + "%";
}


/*
|--------------------------------------------------------------------------
| Listen For Answers
|--------------------------------------------------------------------------
*/

document
    .querySelectorAll(
        'input[type="radio"]'
    )
    .forEach(function (radio) {

        radio.addEventListener(
            "change",
            updateProgress
        );

    });


/*
|--------------------------------------------------------------------------
| Timer
|--------------------------------------------------------------------------
*/

function updateTimer() {

    if (remainingSeconds <= 0) {

        timerElement.textContent =
            "00:00";

        timerElement.style.color =
            "#ff6262";

        autoSubmit.value = "1";

        submitting = true;

        examForm.submit();

        return;
    }


    const hours =
        Math.floor(
            remainingSeconds / 3600
        );

    const minutes =
        Math.floor(
            (remainingSeconds % 3600) / 60
        );

    const seconds =
        remainingSeconds % 60;


    if (hours > 0) {

        timerElement.textContent =
            String(hours).padStart(2, "0")
            + ":" +
            String(minutes).padStart(2, "0")
            + ":" +
            String(seconds).padStart(2, "0");

    } else {

        timerElement.textContent =
            String(minutes).padStart(2, "0")
            + ":" +
            String(seconds).padStart(2, "0");
    }


    /*
    | Warning colour below 5 minutes
    */

    if (remainingSeconds <= 300) {

        timerElement.style.color =
            "#ff6262";
    }


    remainingSeconds--;
}


updateTimer();

const timerInterval =
    setInterval(
        updateTimer,
        1000
    );


/*
|--------------------------------------------------------------------------
| Submit Button
|--------------------------------------------------------------------------
*/

submitButton.addEventListener(
    "click",
    function () {

        const answered =
            document.querySelectorAll(
                'input[type="radio"]:checked'
            ).length;

        const unanswered =
            totalQuestions - answered;


        if (unanswered > 0) {

            modalMessage.textContent =
                "You still have " +
                unanswered +
                " unanswered question" +
                (unanswered === 1 ? "" : "s") +
                ". You may submit anyway, but unanswered questions will receive zero marks.";

        } else {

            modalMessage.textContent =
                "You have answered all questions. Once submitted, you will not be able to change your answers.";
        }


        submitModal.classList.add(
            "show"
        );

    }
);


/*
|--------------------------------------------------------------------------
| Cancel Submission
|--------------------------------------------------------------------------
*/

cancelSubmit.addEventListener(
    "click",
    function () {

        submitModal.classList.remove(
            "show"
        );

    }
);


/*
|--------------------------------------------------------------------------
| Confirm Submission
|--------------------------------------------------------------------------
*/

confirmSubmit.addEventListener(
    "click",
    function () {

        if (submitting) {
            return;
        }

        submitting = true;

        confirmSubmit.disabled = true;

        confirmSubmit.textContent =
            "Submitting...";

        clearInterval(
            timerInterval
        );

        examForm.submit();

    }
);


/*
|--------------------------------------------------------------------------
| Close Modal When Clicking Outside
|--------------------------------------------------------------------------
*/

submitModal.addEventListener(
    "click",
    function (event) {

        if (
            event.target ===
            submitModal
        ) {

            submitModal.classList.remove(
                "show"
            );
        }

    }
);


/*
|--------------------------------------------------------------------------
| Warn Before Leaving Examination
|--------------------------------------------------------------------------
*/

window.addEventListener(
    "beforeunload",
    function (event) {

        if (!submitting) {

            event.preventDefault();

            event.returnValue = "";
        }

    }
);


/*
|--------------------------------------------------------------------------
| Initial Progress
|--------------------------------------------------------------------------
*/

updateProgress();

</script>


<?php endif; ?>


</body>

</html>