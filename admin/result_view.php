<?php
session_start();

require_once __DIR__ . '/../includes/config.php';

/*
|--------------------------------------------------------------------------
| ADMIN ACCESS CHECK
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'admin'
) {
    header('Location: ../login.php');
    exit;
}

$adminName = $_SESSION['full_name'] ?? 'System Administrator';


/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatDateTime($date)
{
    if (empty($date)) {
        return '—';
    }

    return date('d M Y, H:i', strtotime($date));
}


/*
|--------------------------------------------------------------------------
| GET ATTEMPT ID
|--------------------------------------------------------------------------
*/

$attemptId = filter_input(INPUT_GET, 'attempt_id', FILTER_VALIDATE_INT);

if (!$attemptId) {
    header('Location: results.php');
    exit;
}


/*
|--------------------------------------------------------------------------
| GET EXAMINATION RESULT
|--------------------------------------------------------------------------
|
| Database structure:
|
| exam_attempts
|   id
|   exam_id
|   student_id
|   started_at
|   submitted_at
|   score
|   percentage
|   status
|
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT
            ea.id AS attempt_id,
            ea.exam_id,
            ea.student_id,
            ea.started_at,
            ea.submitted_at,
            ea.score,
            ea.percentage,
            ea.status AS attempt_status,

            e.title AS exam_title,
            e.pass_mark,

            s.id AS subject_id,
            s.subject_name,
            s.subject_code,

            u.full_name,
            u.email,
            u.student_number,
            u.status AS student_status

        FROM exam_attempts ea

        INNER JOIN exams e
            ON ea.exam_id = e.id

        INNER JOIN subjects s
            ON e.subject_id = s.id

        INNER JOIN users u
            ON ea.student_id = u.id

        WHERE ea.id = ?
        LIMIT 1
    ");

    $stmt->execute([$attemptId]);

    $result = $stmt->fetch(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    die(
        '<h2>Database Error</h2>' .
        '<p>' . e($ex->getMessage()) . '</p>'
    );
}


/*
|--------------------------------------------------------------------------
| RESULT NOT FOUND
|--------------------------------------------------------------------------
*/

if (!$result) {
    die('Examination result not found.');
}


/*
|--------------------------------------------------------------------------
| GET ANSWERS
|--------------------------------------------------------------------------
|
| questions:
| id
| exam_id
| question_text
| question_type
| marks
|
| student_answers:
| id
| attempt_id
| question_id
| choice_id
| is_correct
| marks_awarded
|
| choices:
| id
| question_id
| choice_text
| is_correct
|
|--------------------------------------------------------------------------
*/

try {

    $stmt = $pdo->prepare("
        SELECT
            q.id AS question_id,
            q.question_text,
            q.question_type,
            q.marks,

            sa.id AS answer_id,
            sa.choice_id,
            sa.is_correct AS answer_is_correct,
            sa.marks_awarded,

            selected_choice.choice_text AS selected_answer,

            correct_choice.choice_text AS correct_answer

        FROM questions q

        LEFT JOIN student_answers sa
            ON sa.question_id = q.id
            AND sa.attempt_id = ?

        LEFT JOIN choices selected_choice
            ON selected_choice.id = sa.choice_id

        LEFT JOIN choices correct_choice
            ON correct_choice.question_id = q.id
            AND correct_choice.is_correct = 1

        WHERE q.exam_id = ?

        ORDER BY q.id ASC
    ");

    $stmt->execute([
        $attemptId,
        $result['exam_id']
    ]);

    $answers = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $ex) {

    die(
        '<h2>Answer Review Error</h2>' .
        '<p>' . e($ex->getMessage()) . '</p>'
    );
}


/*
|--------------------------------------------------------------------------
| CALCULATE RESULT INFORMATION
|--------------------------------------------------------------------------
*/

$totalQuestions = count($answers);

$correctAnswers = 0;

foreach ($answers as $answer) {
    if ((int)$answer['answer_is_correct'] === 1) {
        $correctAnswers++;
    }
}

$incorrectAnswers = $totalQuestions - $correctAnswers;

$score = (float)$result['score'];
$percentage = (float)$result['percentage'];
$passMark = (float)$result['pass_mark'];

$passed = $percentage >= $passMark;


/*
|--------------------------------------------------------------------------
| TOTAL AVAILABLE MARKS
|--------------------------------------------------------------------------
*/

$totalMarks = 0;

foreach ($answers as $answer) {
    $totalMarks += (float)$answer['marks'];
}


/*
|--------------------------------------------------------------------------
| STUDENT INITIALS
|--------------------------------------------------------------------------
*/

$nameParts = preg_split('/\s+/', trim($result['full_name']));

$initials = '';

foreach ($nameParts as $part) {

    if ($part !== '') {
        $initials .= strtoupper(substr($part, 0, 1));
    }

    if (strlen($initials) >= 2) {
        break;
    }
}

if ($initials === '') {
    $initials = 'S';
}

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
    Result Details | ExamPortal
</title>

<style>

/* ============================================================
   RESET
============================================================ */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family:
        Inter,
        Arial,
        Helvetica,
        sans-serif;

    background: #080d12;
    color: #ffffff;
    min-height: 100vh;
}

a {
    text-decoration: none;
    color: inherit;
}


/* ============================================================
   LAYOUT
============================================================ */

.app {
    display: flex;
    min-height: 100vh;
}


/* ============================================================
   SIDEBAR
============================================================ */

.sidebar {
    width: 230px;
    background: #07111f;
    border-right: 1px solid #26374a;
    position: fixed;
    left: 0;
    top: 0;
    bottom: 0;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.brand {
    padding: 25px 20px;
    border-bottom: 1px solid #26374a;
}

.brand-main {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-icon {
    width: 42px;
    height: 42px;
    border-radius: 12px;

    display: flex;
    align-items: center;
    justify-content: center;

    background:
        linear-gradient(
            135deg,
            #4438dc,
            #245edb
        );

    font-size: 21px;
}

.brand h2 {
    font-size: 19px;
}

.brand p {
    margin-top: 3px;
    color: #9db2ca;
    font-size: 12px;
}


/* ============================================================
   NAVIGATION
============================================================ */

.navigation {
    padding: 20px 12px;
    flex: 1;
}

.nav-title {
    font-size: 10px;
    color: #8298b3;
    font-weight: 700;
    letter-spacing: 1px;

    margin:
        14px
        10px
        8px;
}

.nav-item {
    display: flex;
    align-items: center;
    gap: 13px;

    padding: 12px 14px;
    margin-bottom: 5px;

    border-radius: 7px;

    font-size: 14px;

    color: #ffffff;
}

.nav-item:hover {
    background: #111d2d;
}

.nav-item.active {
    background:
        linear-gradient(
            135deg,
            #4433d6,
            #3323bf
        );
}

.nav-icon {
    width: 20px;
    text-align: center;
    color: #75b5ff;
}


/* ============================================================
   LOGOUT
============================================================ */

.logout {
    padding: 18px;
    border-top: 1px solid #26374a;
}

.logout a {
    display: flex;
    align-items: center;
    gap: 12px;

    font-size: 14px;
}


/* ============================================================
   MAIN AREA
============================================================ */

.main {
    margin-left: 230px;
    width: calc(100% - 230px);
}


/* ============================================================
   HEADER
============================================================ */

.topbar {
    min-height: 82px;

    border-bottom: 1px solid #26374a;

    background: #0d141c;

    padding: 19px 32px;

    display: flex;
    align-items: center;
    justify-content: space-between;
}

.page-title h1 {
    font-size: 20px;
}

.page-title p {
    color: #c7a98a;
    font-size: 12px;
    margin-top: 5px;
}

.admin-info {
    display: flex;
    align-items: center;
    gap: 12px;
}

.admin-avatar {
    width: 40px;
    height: 40px;

    border-radius: 50%;

    background: #362bd0;

    display: flex;
    align-items: center;
    justify-content: center;

    font-weight: 700;
}

.admin-info strong {
    display: block;
    font-size: 13px;
}

.admin-info small {
    color: #b8c5d4;
}


/* ============================================================
   CONTENT
============================================================ */

.content {
    width: 100%;
    max-width: 1320px;

    margin: auto;

    padding: 35px 35px 70px;
}


/* ============================================================
   BACK BUTTON
============================================================ */

.back-link {
    color: #54a5ff;
    font-size: 13px;

    display: inline-block;

    margin-bottom: 20px;
}

.back-link:hover {
    color: #83bdff;
}


/* ============================================================
   HERO
============================================================ */

.hero {
    background:
        linear-gradient(
            120deg,
            #4331d6,
            #285fd8
        );

    border-radius: 14px;

    padding: 30px;

    display: flex;
    align-items: center;
    justify-content: space-between;

    margin-bottom: 22px;
}

.student-area {
    display: flex;
    align-items: center;
    gap: 20px;
}

.student-avatar {
    width: 72px;
    height: 72px;

    border-radius: 50%;

    background: #302aa3;

    border: 3px solid rgba(255,255,255,.22);

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 25px;
    font-weight: 800;
}

.student-info h2 {
    font-size: 23px;
    margin-bottom: 7px;
}

.student-info p {
    font-size: 13px;
    margin-top: 4px;
}

.result-badge {
    padding: 10px 17px;
    border-radius: 30px;

    font-size: 13px;
    font-weight: 700;
}

.result-badge.pass {
    background: #00834e;
}

.result-badge.fail {
    background: #b51f2e;
}


/* ============================================================
   RESULT SUMMARY
============================================================ */

.summary-grid {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 15px;

    margin-bottom: 22px;
}

.summary-card {
    border: 1px solid #314052;
    background: #101820;

    border-radius: 11px;

    padding: 22px;
}

.summary-card span {
    display: block;

    font-size: 12px;

    color: #aebed0;

    margin-bottom: 9px;
}

.summary-card strong {
    font-size: 21px;
}

.green {
    color: #14d880;
}

.red {
    color: #ff4757;
}

.blue {
    color: #4ba1ff;
}

.orange {
    color: #ffad37;
}


/* ============================================================
   DETAILS
============================================================ */

.details-grid {
    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 18px;

    margin-bottom: 30px;
}

.card {
    background: #101820;

    border: 1px solid #314052;

    border-radius: 11px;

    overflow: hidden;
}

.card-header {
    padding: 18px 20px;

    border-bottom: 1px solid #314052;
}

.card-header h3 {
    font-size: 16px;
}

.card-header p {
    color: #a9bbce;

    font-size: 11px;

    margin-top: 5px;
}

.card-body {
    padding: 18px 20px;
}

.info-row {
    display: flex;

    justify-content: space-between;

    gap: 20px;

    padding: 13px 0;

    border-bottom: 1px solid #2a3745;
}

.info-row:last-child {
    border-bottom: none;
}

.info-label {
    color: #9eb2c8;

    font-size: 12px;
}

.info-value {
    text-align: right;

    font-size: 13px;

    font-weight: 600;
}


/* ============================================================
   ANSWER REVIEW
============================================================ */

.review-title {
    margin:
        10px
        0
        17px;
}

.review-title h2 {
    font-size: 21px;
}

.review-title p {
    color: #a8b8ca;

    font-size: 12px;

    margin-top: 5px;
}

.question-card {
    border: 1px solid #314052;

    background: #101820;

    border-radius: 11px;

    margin-bottom: 16px;

    overflow: hidden;
}

.question-header {
    padding: 14px 18px;

    border-bottom: 1px solid #314052;

    display: flex;

    justify-content: space-between;

    align-items: center;
}

.question-number {
    color: #5eaaff;

    font-size: 12px;

    font-weight: 700;
}

.question-mark {
    font-size: 12px;

    color: #b7c7d8;
}

.question-content {
    padding: 20px;
}

.question-text {
    font-size: 15px;

    line-height: 1.6;

    margin-bottom: 17px;
}

.answer-box {
    border-radius: 8px;

    padding: 13px 15px;

    margin-top: 9px;
}

.answer-box.correct {
    border: 1px solid #087b4b;

    background: rgba(0, 128, 76, .12);
}

.answer-box.incorrect {
    border: 1px solid #8b2730;

    background: rgba(174, 35, 47, .12);
}

.answer-box.correct-answer {
    border: 1px solid #2260a5;

    background: rgba(35, 103, 181, .10);
}

.answer-label {
    font-size: 11px;

    color: #9db1c6;

    margin-bottom: 5px;
}

.answer-text {
    font-size: 14px;

    font-weight: 600;
}

.answer-status {
    margin-top: 14px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    font-size: 12px;
}

.correct-status {
    color: #15d87e;

    font-weight: 700;
}

.incorrect-status {
    color: #ff4d5c;

    font-weight: 700;
}


/* ============================================================
   EMPTY
============================================================ */

.empty {
    padding: 40px;

    text-align: center;

    border: 1px solid #314052;

    background: #101820;

    border-radius: 11px;

    color: #a9bacd;
}


/* ============================================================
   RESPONSIVE
============================================================ */

@media (max-width: 1000px) {

    .summary-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .details-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 760px) {

    .sidebar {
        display: none;
    }

    .main {
        margin-left: 0;

        width: 100%;
    }

    .summary-grid {
        grid-template-columns: 1fr;
    }

    .hero {
        flex-direction: column;

        align-items: flex-start;

        gap: 20px;
    }

    .content {
        padding: 25px 15px;
    }
}

</style>

</head>


<body>

<div class="app">


<!-- ============================================================
     SIDEBAR
============================================================ -->

<aside class="sidebar">

    <div class="brand">

        <div class="brand-main">

            <div class="brand-icon">
                🎓
            </div>

            <div>

                <h2>ExamPortal</h2>

                <p>Administrator</p>

            </div>

        </div>

    </div>


    <nav class="navigation">

        <div class="nav-title">
            OVERVIEW
        </div>

        <a
            href="dashboard.php"
            class="nav-item"
        >
            <span class="nav-icon">▣</span>
            Dashboard
        </a>


        <div class="nav-title">
            USER MANAGEMENT
        </div>

        <a
            href="students.php"
            class="nav-item"
        >
            <span class="nav-icon">♟</span>
            Students
        </a>

        <a
            href="teachers.php"
            class="nav-item"
        >
            <span class="nav-icon">▣</span>
            Teachers
        </a>


        <div class="nav-title">
            EXAM MANAGEMENT
        </div>

        <a
            href="subjects.php"
            class="nav-item"
        >
            <span class="nav-icon">▤</span>
            Subjects
        </a>

        <a
            href="exams.php"
            class="nav-item"
        >
            <span class="nav-icon">📝</span>
            Examinations
        </a>

        <a
            href="questions.php"
            class="nav-item"
        >
            <span class="nav-icon">?</span>
            Question Bank
        </a>


        <div class="nav-title">
            REPORTS
        </div>

        <a
            href="results.php"
            class="nav-item active"
        >
            <span class="nav-icon">▥</span>
            Results
        </a>

        <a
            href="reports.php"
            class="nav-item"
        >
            <span class="nav-icon">⌁</span>
            Reports
        </a>

    </nav>


    <div class="logout">

        <a href="../logout.php">
            ↪ Logout
        </a>

    </div>

</aside>


<!-- ============================================================
     MAIN
============================================================ -->

<div class="main">


<!-- TOP BAR -->

<header class="topbar">

    <div class="page-title">

        <h1>
            Examination Result
        </h1>

        <p>
            Review student examination performance
        </p>

    </div>


    <div class="admin-info">

        <div class="admin-avatar">

            <?= e(
                strtoupper(
                    substr(
                        $adminName,
                        0,
                        1
                    )
                )
            ) ?>

        </div>

        <div>

            <strong>
                <?= e($adminName) ?>
            </strong>

            <small>
                Administrator
            </small>

        </div>

    </div>

</header>


<!-- ============================================================
     CONTENT
============================================================ -->

<main class="content">


<a
    href="results.php"
    class="back-link"
>
    ← Back to Results
</a>


<!-- ============================================================
     STUDENT HERO
============================================================ -->

<section class="hero">

    <div class="student-area">

        <div class="student-avatar">

            <?= e($initials) ?>

        </div>


        <div class="student-info">

            <h2>
                <?= e($result['full_name']) ?>
            </h2>

            <p>
                <?= e($result['email']) ?>
            </p>

            <p>
                Student Number:
                <?= e($result['student_number'] ?? '—') ?>
            </p>

        </div>

    </div>


    <div
        class="
            result-badge
            <?= $passed ? 'pass' : 'fail' ?>
        "
    >

        <?= $passed
            ? '✓ Passed'
            : '✕ Failed'
        ?>

    </div>

</section>


<!-- ============================================================
     SUMMARY
============================================================ -->

<section class="summary-grid">


<div class="summary-card">

    <span>
        Score
    </span>

    <strong class="blue">

        <?= number_format($score, 2) ?>

        /

        <?= number_format($totalMarks, 2) ?>

    </strong>

</div>


<div class="summary-card">

    <span>
        Percentage
    </span>

    <strong
        class="<?= $passed ? 'green' : 'red' ?>"
    >

        <?= number_format($percentage, 1) ?>%

    </strong>

</div>


<div class="summary-card">

    <span>
        Correct Answers
    </span>

    <strong class="green">

        <?= $correctAnswers ?>

        /

        <?= $totalQuestions ?>

    </strong>

</div>


<div class="summary-card">

    <span>
        Pass Mark
    </span>

    <strong class="orange">

        <?= number_format($passMark, 0) ?>%

    </strong>

</div>


</section>


<!-- ============================================================
     EXAM DETAILS
============================================================ -->

<section class="details-grid">


<div class="card">

    <div class="card-header">

        <h3>
            📘 Examination Information
        </h3>

        <p>
            Examination and subject details
        </p>

    </div>


    <div class="card-body">


        <div class="info-row">

            <span class="info-label">
                Examination
            </span>

            <span class="info-value">

                <?= e($result['exam_title']) ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Subject
            </span>

            <span class="info-value">

                <?= e($result['subject_name']) ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Subject Code
            </span>

            <span class="info-value blue">

                <?= e($result['subject_code']) ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Questions
            </span>

            <span class="info-value">

                <?= $totalQuestions ?>

            </span>

        </div>


    </div>

</div>


<!-- RESULT INFORMATION -->

<div class="card">

    <div class="card-header">

        <h3>
            📊 Result Information
        </h3>

        <p>
            Examination submission details
        </p>

    </div>


    <div class="card-body">


        <div class="info-row">

            <span class="info-label">
                Started
            </span>

            <span class="info-value">

                <?= e(
                    formatDateTime(
                        $result['started_at']
                    )
                ) ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Submitted
            </span>

            <span class="info-value">

                <?= e(
                    formatDateTime(
                        $result['submitted_at']
                    )
                ) ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Correct Answers
            </span>

            <span class="info-value green">

                <?= $correctAnswers ?>

            </span>

        </div>


        <div class="info-row">

            <span class="info-label">
                Incorrect Answers
            </span>

            <span class="info-value red">

                <?= $incorrectAnswers ?>

            </span>

        </div>


    </div>

</div>


</section>


<!-- ============================================================
     ANSWER REVIEW
============================================================ -->

<div class="review-title">

    <h2>
        Answer Review
    </h2>

    <p>
        Review the student's submitted answers.
    </p>

</div>


<?php if ($totalQuestions > 0): ?>


<?php foreach ($answers as $index => $answer): ?>


<?php

$isCorrect =
    (int)$answer['answer_is_correct'] === 1;

$selectedAnswer =
    $answer['selected_answer']
    ?? 'No answer submitted';

$correctAnswer =
    $answer['correct_answer']
    ?? 'No correct answer configured';

?>


<div class="question-card">


    <div class="question-header">

        <span class="question-number">

            QUESTION
            <?= $index + 1 ?>
            OF
            <?= $totalQuestions ?>

        </span>


        <span class="question-mark">

            <?= number_format(
                (float)$answer['marks'],
                2
            ) ?>

            mark<?= (float)$answer['marks'] == 1
                ? ''
                : 's'
            ?>

        </span>

    </div>


    <div class="question-content">


        <div class="question-text">

            <?= nl2br(
                e(
                    $answer['question_text']
                )
            ) ?>

        </div>


        <!-- STUDENT ANSWER -->

        <div
            class="
                answer-box
                <?= $isCorrect
                    ? 'correct'
                    : 'incorrect'
                ?>
            "
        >

            <div class="answer-label">
                Student Answer
            </div>

            <div class="answer-text">

                <?= e($selectedAnswer) ?>

            </div>

        </div>


        <?php if (!$isCorrect): ?>

        <!-- CORRECT ANSWER -->

        <div
            class="
                answer-box
                correct-answer
            "
        >

            <div class="answer-label">
                Correct Answer
            </div>

            <div class="answer-text">

                <?= e($correctAnswer) ?>

            </div>

        </div>

        <?php endif; ?>


        <div class="answer-status">


            <span
                class="
                    <?= $isCorrect
                        ? 'correct-status'
                        : 'incorrect-status'
                    ?>
                "
            >

                <?= $isCorrect
                    ? '✓ Correct Answer'
                    : '✕ Incorrect Answer'
                ?>

            </span>


            <span>

                Marks Awarded:

                <strong>

                    <?= number_format(
                        (float)$answer['marks_awarded'],
                        2
                    ) ?>

                    /

                    <?= number_format(
                        (float)$answer['marks'],
                        2
                    ) ?>

                </strong>

            </span>


        </div>


    </div>

</div>


<?php endforeach; ?>


<?php else: ?>


<div class="empty">

    <h3>
        No Answer Information
    </h3>

    <br>

    <p>
        No questions were found for this examination.
    </p>

</div>


<?php endif; ?>


</main>

</div>

</div>

</body>

</html>