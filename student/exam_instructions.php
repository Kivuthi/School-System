<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| PROTECT STUDENT PAGE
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

$student_id = (int) $_SESSION["user_id"];
$student_name = $_SESSION["full_name"] ?? "Student";


/*
|--------------------------------------------------------------------------
| VALIDATE EXAMINATION ID
|--------------------------------------------------------------------------
*/

if (!isset($_GET["id"]) || !ctype_digit($_GET["id"])) {
    header("Location: examinations.php");
    exit;
}

$exam_id = (int) $_GET["id"];


/*
|--------------------------------------------------------------------------
| GET EXAMINATION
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
        s.subject_name,
        s.subject_code,
        (
            SELECT COUNT(*)
            FROM questions q
            WHERE q.exam_id = e.id
        ) AS question_count

    FROM exams e

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE e.id = ?

    LIMIT 1
");

$stmt->execute([$exam_id]);
$exam = $stmt->fetch();

if (!$exam) {
    header("Location: examinations.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| EXAMINATION MUST BE ACTIVE AND CURRENTLY AVAILABLE
|--------------------------------------------------------------------------
*/

$current_time = time();

if ($exam["status"] !== "active") {
    header("Location: examinations.php");
    exit;
}

if (
    !empty($exam["start_time"]) &&
    strtotime($exam["start_time"]) > $current_time
) {
    header("Location: examinations.php");
    exit;
}

if (
    !empty($exam["end_time"]) &&
    strtotime($exam["end_time"]) < $current_time
) {
    header("Location: examinations.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| CHECK EXISTING ATTEMPT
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
| COMPLETED EXAMINATION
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
| IMPORTANT
|--------------------------------------------------------------------------
| We deliberately DO NOT create an exam attempt on this page.
| The attempt and timer will begin only when the student clicks
| Start Examination and enters take_exam.php.
|--------------------------------------------------------------------------
*/

$question_count = (int) $exam["question_count"];
$has_in_progress_attempt =
    $attempt && $attempt["status"] === "in_progress";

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
    Examination Instructions | ExamPortal
</title>

<link
    rel="stylesheet"
    href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Inter, Arial, Helvetica, sans-serif;
    background: #111516;
    color: #f4f4f4;
    min-height: 100vh;
}

.topbar {
    min-height: 82px;
    background: #0c1424;
    border-bottom: 1px solid #293446;
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 40px;
}

.brand,
.student-box {
    display: flex;
    align-items: center;
    gap: 12px;
}

.logo {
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

.brand span,
.student-box span {
    display: block;
    color: #9fa9b9;
    font-size: 11px;
    margin-top: 3px;
}

.avatar {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    background: #3023c8;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
}

.container {
    width: min(1000px, 92%);
    margin: 40px auto 70px;
}

.back-link {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: #9bb9ff;
    text-decoration: none;
    font-size: 13px;
    margin-bottom: 22px;
}

.hero {
    background: linear-gradient(110deg, #34299e, #194fc0);
    border-radius: 16px;
    padding: 32px;
    margin-bottom: 22px;
}

.subject {
    color: #b8d8ff;
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: .5px;
}

.hero h1 {
    font-size: 29px;
    margin-top: 9px;
}

.description {
    color: #dbe6ff;
    line-height: 1.65;
    font-size: 14px;
    margin-top: 12px;
    max-width: 760px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 13px;
    margin-top: 25px;
}

.stat {
    background: rgba(0,0,0,.18);
    border-radius: 10px;
    padding: 15px;
}

.stat span {
    display: block;
    color: #c5d4ff;
    font-size: 10px;
    margin-bottom: 6px;
}

.stat strong {
    font-size: 15px;
}

.content-grid {
    display: grid;
    grid-template-columns: 1fr 310px;
    gap: 22px;
}

.card {
    background: #171b1c;
    border: 1px solid #343a3d;
    border-radius: 14px;
    padding: 25px;
}

.card h2 {
    font-size: 18px;
    margin-bottom: 20px;
}

.instructions {
    list-style: none;
    display: grid;
    gap: 15px;
}

.instructions li {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    color: #c9ced1;
    line-height: 1.55;
    font-size: 13px;
}

.instruction-icon {
    width: 28px;
    height: 28px;
    border-radius: 7px;
    flex: 0 0 28px;
    background: rgba(61,92,255,.15);
    color: #7392ff;
    display: flex;
    align-items: center;
    justify-content: center;
}

.warning {
    margin-top: 22px;
    border: 1px solid rgba(255,174,61,.28);
    background: rgba(255,174,61,.07);
    border-radius: 10px;
    padding: 15px;
    display: flex;
    gap: 11px;
    color: #e6c895;
    font-size: 12px;
    line-height: 1.55;
}

.start-card h3 {
    font-size: 17px;
    margin-bottom: 10px;
}

.start-card p {
    color: #aeb5b9;
    font-size: 12px;
    line-height: 1.6;
}

.agreement {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    margin: 20px 0;
    color: #d7dbdd;
    font-size: 12px;
    line-height: 1.5;
    cursor: pointer;
}

.agreement input {
    margin-top: 2px;
    accent-color: #3c42df;
}

.start-button {
    width: 100%;
    border: 0;
    border-radius: 9px;
    padding: 13px 15px;
    background: #3024c8;
    color: white;
    font-weight: 700;
    cursor: pointer;
    font-size: 13px;
}

.start-button:hover:not(:disabled) {
    background: #4133e2;
}

.start-button:disabled {
    opacity: .45;
    cursor: not-allowed;
}

.resume-notice {
    border: 1px solid rgba(88,166,255,.3);
    background: rgba(88,166,255,.08);
    border-radius: 9px;
    padding: 12px;
    margin-bottom: 17px;
    color: #a9cfff;
    font-size: 12px;
    line-height: 1.5;
}

.no-question-warning {
    border: 1px solid rgba(255,90,90,.28);
    background: rgba(255,90,90,.08);
    border-radius: 9px;
    padding: 12px;
    margin-top: 16px;
    color: #ffaaaa;
    font-size: 12px;
    line-height: 1.5;
}

@media (max-width: 800px) {

    .content-grid {
        grid-template-columns: 1fr;
    }

    .stats {
        grid-template-columns: 1fr 1fr;
    }

    .topbar {
        padding: 14px 20px;
    }

    .student-box div:last-child {
        display: none;
    }
}

@media (max-width: 500px) {

    .stats {
        grid-template-columns: 1fr;
    }

    .hero {
        padding: 24px 20px;
    }
}

</style>

</head>

<body>

<header class="topbar">

    <div class="brand">

        <div class="logo">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>

        <div>
            <h2>ExamPortal</h2>
            <span>Student Portal</span>
        </div>

    </div>

    <div class="student-box">

        <div class="avatar">
            <?= strtoupper(
                substr($student_name, 0, 1)
            ) ?>
        </div>

        <div>
            <strong>
                <?= htmlspecialchars($student_name) ?>
            </strong>
            <span>Student</span>
        </div>

    </div>

</header>


<main class="container">

    <a
        href="examinations.php"
        class="back-link"
    >
        <i class="fa-solid fa-arrow-left"></i>
        Back to Available Exams
    </a>


    <section class="hero">

        <div class="subject">

            <?= htmlspecialchars($exam["subject_code"]) ?>

            —

            <?= htmlspecialchars($exam["subject_name"]) ?>

        </div>

        <h1>
            <?= htmlspecialchars($exam["title"]) ?>
        </h1>

        <?php if (!empty($exam["description"])): ?>

            <p class="description">
                <?= nl2br(
                    htmlspecialchars($exam["description"])
                ) ?>
            </p>

        <?php endif; ?>


        <div class="stats">

            <div class="stat">
                <span>QUESTIONS</span>
                <strong>
                    <?= $question_count ?>
                </strong>
            </div>

            <div class="stat">
                <span>DURATION</span>
                <strong>
                    <?= (int)$exam["duration"] ?> minutes
                </strong>
            </div>

            <div class="stat">
                <span>TOTAL MARKS</span>
                <strong>
                    <?= number_format(
                        (float)$exam["total_marks"],
                        2
                    ) ?>
                </strong>
            </div>

            <div class="stat">
                <span>PASS MARK</span>
                <strong>
                    <?= number_format(
                        (float)$exam["pass_mark"],
                        0
                    ) ?>%
                </strong>
            </div>

        </div>

    </section>


    <div class="content-grid">


        <section class="card">

            <h2>
                <i class="fa-solid fa-list-check"></i>
                Examination Instructions
            </h2>

            <ul class="instructions">

                <li>
                    <span class="instruction-icon">
                        <i class="fa-regular fa-clock"></i>
                    </span>

                    <span>
                        Your examination timer starts only after you click
                        <strong>Start Examination</strong>.
                        You will have
                        <strong><?= (int)$exam["duration"] ?> minutes</strong>
                        to complete the assessment.
                    </span>
                </li>

                <li>
                    <span class="instruction-icon">
                        <i class="fa-solid fa-list"></i>
                    </span>

                    <span>
                        This examination contains
                        <strong><?= $question_count ?></strong>
                        question<?= $question_count === 1 ? "" : "s" ?>.
                        Read every question carefully before selecting an answer.
                    </span>
                </li>

                <li>
                    <span class="instruction-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </span>

                    <span>
                        Select one answer for each question. You may change
                        your selected answers before submitting the examination.
                    </span>
                </li>

                <li>
                    <span class="instruction-icon">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                    </span>

                    <span>
                        If the timer reaches zero, the examination will be
                        submitted automatically using the answers selected
                        at that time.
                    </span>
                </li>

                <li>
                    <span class="instruction-icon">
                        <i class="fa-solid fa-lock"></i>
                    </span>

                    <span>
                        Once the examination has been submitted, you cannot
                        change your answers or start another attempt.
                    </span>
                </li>

                <li>
                    <span class="instruction-icon">
                        <i class="fa-solid fa-wifi"></i>
                    </span>

                    <span>
                        Avoid closing or unnecessarily refreshing the
                        examination page while your assessment is in progress.
                    </span>
                </li>

            </ul>


            <div class="warning">

                <i class="fa-solid fa-circle-exclamation"></i>

                <span>
                    Make sure you are ready before starting. Once you enter
                    the examination page, your attempt is created and the
                    countdown begins.
                </span>

            </div>

        </section>


        <aside class="card start-card">

            <h3>
                <?= $has_in_progress_attempt
                    ? "Continue Examination"
                    : "Ready to Begin?" ?>
            </h3>

            <?php if ($has_in_progress_attempt): ?>

                <div class="resume-notice">

                    <i class="fa-solid fa-clock-rotate-left"></i>

                    You already have an examination attempt in progress.
                    Continuing will resume the existing timer rather than
                    starting a new attempt.

                </div>

            <?php else: ?>

                <p>
                    Confirm that you have read the instructions before
                    beginning your examination.
                </p>

            <?php endif; ?>


            <?php if ($question_count > 0): ?>

                <label class="agreement">

                    <input
                        type="checkbox"
                        id="agreeCheckbox"
                    >

                    <span>
                        I have read and understood the examination
                        instructions.
                    </span>

                </label>


                <form
                    action="take_exam.php"
                    method="GET"
                    id="startForm"
                >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= $exam_id ?>"
                    >

                    <button
                        type="submit"
                        class="start-button"
                        id="startButton"
                        disabled
                    >

                        <i class="fa-solid fa-play"></i>

                        <?= $has_in_progress_attempt
                            ? "Continue Examination"
                            : "Start Examination" ?>

                    </button>

                </form>

            <?php else: ?>

                <div class="no-question-warning">

                    <i class="fa-solid fa-triangle-exclamation"></i>

                    This examination cannot be started because no
                    questions have been added yet.

                </div>

            <?php endif; ?>

        </aside>


    </div>

</main>


<?php if ($question_count > 0): ?>

<script>

const agreeCheckbox =
    document.getElementById("agreeCheckbox");

const startButton =
    document.getElementById("startButton");

agreeCheckbox.addEventListener(
    "change",
    function () {

        startButton.disabled =
            !agreeCheckbox.checked;

    }
);

</script>

<?php endif; ?>

</body>
</html>
