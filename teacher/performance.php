<?php
session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| TEACHER PERFORMANCE PAGE
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "teacher") {
    header("Location: ../login.php");
    exit;
}

$teacher_id = (int) $_SESSION["user_id"];
$teacher_name = $_SESSION["full_name"] ?? "Teacher";
$teacher_initial = strtoupper(substr(trim($teacher_name), 0, 1));

/*
|--------------------------------------------------------------------------
| OVERALL PERFORMANCE STATISTICS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        COUNT(ea.id) AS completed_attempts,
        COUNT(DISTINCT ea.student_id) AS students_assessed,
        COALESCE(AVG(ea.percentage), 0) AS average_score,
        COALESCE(MAX(ea.percentage), 0) AS highest_score,
        COALESCE(MIN(ea.percentage), 0) AS lowest_score,
        COALESCE(
            SUM(
                CASE
                    WHEN ea.percentage >= e.pass_mark THEN 1
                    ELSE 0
                END
            ), 0
        ) AS passed_attempts
    FROM exam_attempts ea
    INNER JOIN exams e ON e.id = ea.exam_id
    WHERE e.created_by = ?
      AND ea.status IN ('submitted', 'auto_submitted')
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$teacher_id]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$completed_attempts = (int)($stats["completed_attempts"] ?? 0);
$students_assessed  = (int)($stats["students_assessed"] ?? 0);
$average_score      = (float)($stats["average_score"] ?? 0);
$highest_score      = (float)($stats["highest_score"] ?? 0);
$lowest_score       = (float)($stats["lowest_score"] ?? 0);
$passed_attempts    = (int)($stats["passed_attempts"] ?? 0);
$failed_attempts    = max(0, $completed_attempts - $passed_attempts);
$pass_rate = $completed_attempts > 0
    ? ($passed_attempts / $completed_attempts) * 100
    : 0;

/*
|--------------------------------------------------------------------------
| EXAMINATION PERFORMANCE
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        e.id,
        e.title AS exam_title,
        e.pass_mark,
        s.subject_name,
        s.subject_code,
        COUNT(ea.id) AS attempts,
        COALESCE(AVG(ea.percentage), 0) AS average_percentage,
        COALESCE(MAX(ea.percentage), 0) AS highest_percentage,
        COALESCE(
            SUM(
                CASE
                    WHEN ea.percentage >= e.pass_mark THEN 1
                    ELSE 0
                END
            ), 0
        ) AS passed_attempts
    FROM exams e
    INNER JOIN subjects s ON s.id = e.subject_id
    LEFT JOIN exam_attempts ea
        ON ea.exam_id = e.id
       AND ea.status IN ('submitted', 'auto_submitted')
    WHERE e.created_by = ?
    GROUP BY
        e.id, e.title, e.pass_mark,
        s.subject_name, s.subject_code
    ORDER BY average_percentage DESC, e.title ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$teacher_id]);
$exam_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| STUDENT PERFORMANCE
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id AS student_id,
        u.full_name,
        u.student_number,
        COUNT(ea.id) AS attempts,
        COALESCE(AVG(ea.percentage), 0) AS average_percentage,
        COALESCE(MAX(ea.percentage), 0) AS highest_percentage
    FROM exam_attempts ea
    INNER JOIN exams e ON e.id = ea.exam_id
    INNER JOIN users u ON u.id = ea.student_id
    WHERE e.created_by = ?
      AND ea.status IN ('submitted', 'auto_submitted')
    GROUP BY
        u.id, u.full_name, u.student_number
    ORDER BY average_percentage DESC, u.full_name ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$teacher_id]);
$student_performance = $stmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| RECENT COMPLETED RESULTS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        ea.id AS attempt_id,
        ea.score,
        ea.percentage,
        ea.submitted_at,
        e.title AS exam_title,
        e.total_marks,
        e.pass_mark,
        s.subject_name,
        s.subject_code,
        u.full_name AS student_name,
        u.student_number
    FROM exam_attempts ea
    INNER JOIN exams e ON e.id = ea.exam_id
    INNER JOIN subjects s ON s.id = e.subject_id
    INNER JOIN users u ON u.id = ea.student_id
    WHERE e.created_by = ?
      AND ea.status IN ('submitted', 'auto_submitted')
    ORDER BY ea.submitted_at DESC
    LIMIT 10
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$teacher_id]);
$recent_results = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Teacher Performance | ExamPortal</title>

<link rel="preconnect"
      href="https://fonts.googleapis.com">

<link rel="preconnect"
      href="https://fonts.gstatic.com"
      crossorigin>

<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
      rel="stylesheet">

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: "Inter", sans-serif;
    background: #0d1117;
    color: #f8fafc;
}

.app {
    min-height: 100vh;
    display: flex;
}


/* =====================================================
   SIDEBAR
===================================================== */

.sidebar {
    width: 250px;
    background: #08101f;
    border-right: 1px solid #263449;
    position: fixed;
    top: 0;
    bottom: 0;
    left: 0;
    display: flex;
    flex-direction: column;
    z-index: 100;
}

.brand {
    height: 90px;
    display: flex;
    align-items: center;
    padding: 0 24px;
    border-bottom: 1px solid #263449;
}

.brand-logo {
    width: 44px;
    height: 44px;
    border-radius: 12px;

    background:
        linear-gradient(
            135deg,
            #4338ca,
            #2563eb
        );

    display: flex;
    align-items: center;
    justify-content: center;

    margin-right: 13px;

    font-size: 22px;
}

.brand h2 {
    font-size: 17px;
    font-weight: 800;
}

.brand p {
    font-size: 11px;
    color: #94a3b8;
    margin-top: 3px;
}


/* NAVIGATION */

.nav {
    padding: 22px 13px;
    flex: 1;
}

.nav-link {
    display: flex;
    align-items: center;
    gap: 14px;

    text-decoration: none;

    color: #dbeafe;

    padding: 13px 15px;

    border-radius: 8px;

    margin-bottom: 7px;

    font-size: 14px;

    transition: .2s;
}

.nav-link:hover {
    background: #172033;
}

.nav-link.active {
    background: #2f22bd;
    color: white;
}

.nav-icon {
    width: 20px;
    text-align: center;
    color: #93c5fd;
}


/* LOGOUT */

.logout-area {
    padding: 16px 13px 22px;
    border-top: 1px solid #263449;
}

.logout-link {
    display: flex;
    align-items: center;
    gap: 14px;

    color: #e2e8f0;

    text-decoration: none;

    padding: 12px 15px;

    border-radius: 8px;

    font-size: 14px;
}

.logout-link:hover {
    background: #172033;
}


/* =====================================================
   MAIN
===================================================== */

.main {
    margin-left: 250px;

    width:
        calc(100% - 250px);

    min-height: 100vh;
}


/* =====================================================
   TOP BAR
===================================================== */

.topbar {
    height: 86px;

    border-bottom:
        1px solid #2a3544;

    display: flex;

    justify-content:
        space-between;

    align-items: center;

    padding: 0 34px;

    background: #11161b;
}

.topbar h1 {
    font-size: 21px;
    font-weight: 800;
}

.topbar p {
    color: #a8a29e;
    font-size: 12px;
    margin-top: 5px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
}

.avatar {
    width: 42px;
    height: 42px;

    border-radius: 50%;

    background: #2f22bd;

    display: flex;

    align-items: center;

    justify-content: center;

    font-weight: 700;
}

.profile-name {
    font-size: 13px;
    font-weight: 700;
}

.profile-role {
    font-size: 11px;
    color: #a8a29e;
    margin-top: 2px;
}


/* =====================================================
   CONTENT
===================================================== */

.content {
    padding: 30px 34px 60px;

    max-width: 1450px;

    margin: auto;
}

.page-title {
    margin-bottom: 24px;
}

.page-title h2 {
    font-size: 23px;
    font-weight: 800;
}

.page-title p {
    color: #a8a29e;
    font-size: 13px;
    margin-top: 6px;
}


/* =====================================================
   HERO
===================================================== */

.hero {
    background:
        linear-gradient(
            110deg,
            #3d32b9,
            #1f55c7
        );

    border-radius: 15px;

    padding: 30px 32px;

    margin-bottom: 25px;

    display: flex;

    justify-content:
        space-between;

    align-items: center;
}

.hero-label {
    font-size: 11px;

    color: #bfdbfe;

    font-weight: 700;

    margin-bottom: 9px;
}

.hero h2 {
    font-size: 25px;
    margin-bottom: 8px;
}

.hero p {
    color: #dbeafe;
    font-size: 13px;
}

.hero-score {
    text-align: center;

    background:
        rgba(10, 35, 110, .35);

    border-radius: 13px;

    padding: 17px 26px;
}

.hero-score small {
    display: block;

    color: #bfdbfe;

    font-size: 10px;

    margin-bottom: 5px;
}

.hero-score strong {
    font-size: 30px;
}


/* =====================================================
   STATS
===================================================== */

.stats-grid {
    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 18px;

    margin-bottom: 26px;
}

.stat-card {
    background: #11161b;

    border:
        1px solid #303b48;

    border-radius: 12px;

    padding: 20px;

    display: flex;

    align-items: center;

    gap: 16px;
}

.stat-icon {
    width: 48px;
    height: 48px;

    border-radius: 10px;

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 20px;
}

.blue {
    background: #102b5a;
    color: #60a5fa;
}

.green {
    background: #063d2a;
    color: #22c55e;
}

.orange {
    background: #512d04;
    color: #fb923c;
}

.purple {
    background: #2e185d;
    color: #a78bfa;
}

.stat-label {
    color: #a8a29e;
    font-size: 11px;
}

.stat-value {
    font-size: 22px;
    font-weight: 800;
    margin-top: 5px;
}


/* =====================================================
   TWO COLUMN AREA
===================================================== */

.analytics-grid {
    display: grid;

    grid-template-columns:
        1.15fr .85fr;

    gap: 20px;

    margin-bottom: 25px;
}


/* =====================================================
   CARDS
===================================================== */

.card {
    background: #11161b;

    border:
        1px solid #303b48;

    border-radius: 12px;

    overflow: hidden;
}

.card-header {
    padding: 19px 21px;

    border-bottom:
        1px solid #303b48;
}

.card-header h3 {
    font-size: 15px;
}

.card-header p {
    font-size: 11px;

    color: #a8a29e;

    margin-top: 4px;
}

.card-body {
    padding: 21px;
}


/* =====================================================
   SUBJECT PERFORMANCE
===================================================== */

.subject-row {
    margin-bottom: 23px;
}

.subject-row:last-child {
    margin-bottom: 0;
}

.subject-top {
    display: flex;

    justify-content:
        space-between;

    align-items: center;

    margin-bottom: 9px;
}

.subject-name {
    font-size: 13px;
    font-weight: 700;
}

.subject-code {
    color: #60a5fa;

    font-size: 10px;

    margin-top: 3px;
}

.subject-score {
    font-size: 13px;
    font-weight: 800;
}

.progress {
    height: 9px;

    background: #20262d;

    border-radius: 30px;

    overflow: hidden;
}

.progress-bar {
    height: 100%;

    background:
        linear-gradient(
            90deg,
            #4338ca,
            #3b82f6
        );

    border-radius: 30px;
}

.subject-meta {
    display: flex;

    justify-content:
        space-between;

    color: #94a3b8;

    font-size: 10px;

    margin-top: 7px;
}


/* =====================================================
   OVERALL SUMMARY
===================================================== */

.summary-item {
    display: flex;

    justify-content:
        space-between;

    align-items: center;

    padding: 15px 0;

    border-bottom:
        1px solid #28313a;
}

.summary-item:last-child {
    border-bottom: none;
}

.summary-label {
    color: #a8a29e;
    font-size: 12px;
}

.summary-value {
    font-weight: 800;
    font-size: 14px;
}

.pass {
    color: #22c55e;
}

.fail {
    color: #ef4444;
}


/* =====================================================
   RECENT RESULTS
===================================================== */

.table-wrapper {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

thead {
    background: #0f1419;
}

th {
    text-align: left;

    padding: 14px 17px;

    color: #a8a29e;

    font-size: 10px;

    text-transform: uppercase;
}

td {
    padding: 17px;

    border-top:
        1px solid #29323c;

    font-size: 12px;
}

.exam-name {
    font-weight: 700;
}

.exam-subject {
    font-size: 10px;

    color: #94a3b8;

    margin-top: 5px;
}

.status {
    display: inline-block;

    padding: 6px 10px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: 700;
}

.status-pass {
    background: #063d25;
    color: #22c55e;
}

.status-fail {
    background: #491419;
    color: #ef4444;
}

.view-btn {
    display: inline-block;

    text-decoration: none;

    background: #3024c7;

    color: white;

    padding: 8px 12px;

    border-radius: 7px;

    font-size: 10px;

    font-weight: 700;
}

.view-btn:hover {
    background: #4338ca;
}


/* =====================================================
   EMPTY
===================================================== */

.empty {
    text-align: center;

    padding: 45px 20px;

    color: #94a3b8;
}

.empty-icon {
    font-size: 35px;

    margin-bottom: 12px;
}

.empty h3 {
    color: white;

    font-size: 14px;

    margin-bottom: 6px;
}

.empty p {
    font-size: 11px;
}


/* =====================================================
   RESPONSIVE
===================================================== */

@media(max-width:1100px) {

    .stats-grid {
        grid-template-columns:
            repeat(2, 1fr);
    }

    .analytics-grid {
        grid-template-columns: 1fr;
    }

}

@media(max-width:760px) {

    .sidebar {
        width: 75px;
    }

    .brand h2,
    .brand p,
    .nav-link span:last-child,
    .logout-link span:last-child {
        display: none;
    }

    .brand {
        padding: 0 15px;
    }

    .brand-logo {
        margin-right: 0;
    }

    .main {
        margin-left: 75px;

        width:
            calc(100% - 75px);
    }

    .content {
        padding: 22px 18px;
    }

    .topbar {
        padding: 0 18px;
    }

    .profile-name,
    .profile-role {
        display: none;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .hero-score {
        display: none;
    }

}

</style>

</head>


<body>

<div class="app">


<!-- =====================================================
     SIDEBAR
====================================================== -->

<aside class="sidebar">

<div class="brand">

    <div class="brand-logo">
        🎓
    </div>

    <div>

        <h2>ExamPortal</h2>

        <p>Teacher Portal</p>

    </div>

</div>


<nav class="nav">

<a href="dashboard.php" class="nav-link">
    <div class="nav-icon">▣</div>
    <span>Dashboard</span>
</a>

<a href="examinations.php" class="nav-link">
    <div class="nav-icon">📝</div>
    <span>Examinations</span>
</a>

<a href="questions.php" class="nav-link">
    <div class="nav-icon">?</div>
    <span>Question Bank</span>
</a>

<a href="students.php" class="nav-link">
    <div class="nav-icon">♟</div>
    <span>Students</span>
</a>

<a href="results.php" class="nav-link">
    <div class="nav-icon">▥</div>
    <span>Results</span>
</a>

<a href="performance.php" class="nav-link active">
    <div class="nav-icon">⌁</div>
    <span>Performance</span>
</a>

<a href="profile.php" class="nav-link">
    <div class="nav-icon">♟</div>
    <span>My Profile</span>
</a>

</nav>


<div class="logout-area">

<a href="../logout.php"
   class="logout-link">

    <span>↪</span>

    <span>Logout</span>

</a>

</div>

</aside>



<!-- =====================================================
     MAIN
====================================================== -->

<main class="main">


<header class="topbar">

<div>

<h1>Performance</h1>

<p>
Monitor performance across your examinations
</p>

</div>


<div class="profile">

<div class="avatar">

<?= htmlspecialchars($teacher_initial) ?>

</div>


<div>

<div class="profile-name">

<?= htmlspecialchars($teacher_name) ?>

</div>

<div class="profile-role">
Teacher
</div>

</div>

</div>

</header>



<div class="content">


<!-- PAGE TITLE -->

<div class="page-title">

<h2>Performance Analytics</h2>

<p>
Review student achievement across examinations you created.
</p>

</div>



<!-- HERO -->

<section class="hero">

<div>

<div class="hero-label">
TEACHER ANALYTICS
</div>

<h2>
Student Performance Overview
</h2>

<p>
Monitor attempts, scores, pass rates and examination performance.
</p>

</div>


<div class="hero-score">

<small>
OVERALL AVERAGE
</small>

<strong>

<?= number_format($average_score, 1) ?>%

</strong>

</div>

</section>



<!-- =====================================================
     STATISTICS
====================================================== -->

<section class="stats-grid">

<div class="stat-card">
    <div class="stat-icon blue">📝</div>
    <div>
        <div class="stat-label">Completed Attempts</div>
        <div class="stat-value"><?= $completed_attempts ?></div>
    </div>
</div>

<div class="stat-card">
    <div class="stat-icon green">♟</div>
    <div>
        <div class="stat-label">Students Assessed</div>
        <div class="stat-value"><?= $students_assessed ?></div>
    </div>
</div>

<div class="stat-card">
    <div class="stat-icon orange">%</div>
    <div>
        <div class="stat-label">Average Score</div>
        <div class="stat-value"><?= number_format($average_score, 1) ?>%</div>
    </div>
</div>

<div class="stat-card">
    <div class="stat-icon purple">✓</div>
    <div>
        <div class="stat-label">Pass Rate</div>
        <div class="stat-value"><?= number_format($pass_rate, 1) ?>%</div>
    </div>
</div>

</section>



<!-- =====================================================
     ANALYTICS
====================================================== -->

<div class="analytics-grid">

<section class="card">
    <div class="card-header">
        <h3>Examination Performance</h3>
        <p>Average performance for examinations created by you</p>
    </div>

    <div class="card-body">

    <?php if (empty($exam_performance)): ?>

        <div class="empty">
            <div class="empty-icon">📊</div>
            <h3>No examination data</h3>
            <p>Create an examination and receive student submissions to see analytics.</p>
        </div>

    <?php else: ?>

        <?php foreach ($exam_performance as $exam): ?>
        <?php
            $exam_average = (float)$exam["average_percentage"];
            $bar_width = min(100, max(0, $exam_average));
            $attempts = (int)$exam["attempts"];
            $exam_passed = (int)$exam["passed_attempts"];
            $exam_pass_rate = $attempts > 0 ? ($exam_passed / $attempts) * 100 : 0;
        ?>

        <div class="subject-row">
            <div class="subject-top">
                <div>
                    <div class="subject-name">
                        <?= htmlspecialchars($exam["exam_title"]) ?>
                    </div>
                    <div class="subject-code">
                        <?= htmlspecialchars($exam["subject_code"]) ?> —
                        <?= htmlspecialchars($exam["subject_name"]) ?>
                    </div>
                </div>

                <div class="subject-score">
                    <?= number_format($exam_average, 1) ?>%
                </div>
            </div>

            <div class="progress">
                <div class="progress-bar" style="width:<?= $bar_width ?>%;"></div>
            </div>

            <div class="subject-meta">
                <span>
                    <?= $attempts ?> attempt<?= $attempts === 1 ? "" : "s" ?>
                </span>
                <span>
                    Pass rate: <?= number_format($exam_pass_rate, 1) ?>%
                </span>
            </div>
        </div>

        <?php endforeach; ?>

    <?php endif; ?>

    </div>
</section>

<section class="card">
    <div class="card-header">
        <h3>Overall Summary</h3>
        <p>Performance statistics for your examinations</p>
    </div>

    <div class="card-body">

        <div class="summary-item">
            <span class="summary-label">Overall Average</span>
            <span class="summary-value"><?= number_format($average_score, 1) ?>%</span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Completed Attempts</span>
            <span class="summary-value"><?= $completed_attempts ?></span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Passed Attempts</span>
            <span class="summary-value pass"><?= $passed_attempts ?></span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Failed Attempts</span>
            <span class="summary-value fail"><?= $failed_attempts ?></span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Highest Score</span>
            <span class="summary-value"><?= number_format($highest_score, 1) ?>%</span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Lowest Score</span>
            <span class="summary-value"><?= number_format($lowest_score, 1) ?>%</span>
        </div>

        <div class="summary-item">
            <span class="summary-label">Pass Rate</span>
            <span class="summary-value"><?= number_format($pass_rate, 1) ?>%</span>
        </div>

    </div>
</section>

</div>

<section class="card" style="margin-bottom:25px;">
    <div class="card-header">
        <h3>Student Performance</h3>
        <p>Performance of students who completed your examinations</p>
    </div>

    <?php if (empty($student_performance)): ?>

        <div class="empty">
            <div class="empty-icon">♟</div>
            <h3>No student performance yet</h3>
            <p>Student analytics will appear after your examinations are submitted.</p>
        </div>

    <?php else: ?>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Student No.</th>
                        <th>Attempts</th>
                        <th>Average</th>
                        <th>Highest</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($student_performance as $student): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($student["full_name"]) ?></strong></td>
                        <td><?= htmlspecialchars($student["student_number"] ?: "-") ?></td>
                        <td><?= (int)$student["attempts"] ?></td>
                        <td><strong><?= number_format((float)$student["average_percentage"], 1) ?>%</strong></td>
                        <td><?= number_format((float)$student["highest_percentage"], 1) ?>%</td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>
</section>

<!-- =====================================================
     RECENT PERFORMANCE
====================================================== -->

<section class="card">


<div class="card-header">

<h3>Recent Student Results</h3>

<p>
Latest submissions from your examinations
</p>

</div>



<?php if (empty($recent_results)): ?>


<div class="empty">

<div class="empty-icon">
📈
</div>

<h3>No completed attempts</h3>

<p>
Student submissions will appear here.
</p>

</div>


<?php else: ?>


<div class="table-wrapper">


<table>


<thead>

<tr>

<th>Student</th>

<th>Examination</th>

<th>Subject</th>

<th>Score</th>

<th>Percentage</th>

<th>Status</th>

<th>Date</th>

<th>Action</th>

</tr>

</thead>



<tbody>


<?php foreach ($recent_results as $result): ?>


<?php

$percentage =
    (float)$result["percentage"];

$pass_mark =
    (float)$result["pass_mark"];

$passed =
    $percentage >= $pass_mark;

?>


<tr>


<td>
<strong><?= htmlspecialchars($result["student_name"]) ?></strong>
<div class="exam-subject">
<?= htmlspecialchars($result["student_number"] ?: "-") ?>
</div>
</td>

<td>

<div class="exam-name">

<?= htmlspecialchars(
    $result["exam_title"]
) ?>

</div>

</td>



<td>

<strong style="color:#60a5fa;">

<?= htmlspecialchars(
    $result["subject_code"]
) ?>

</strong>

<div class="exam-subject">

<?= htmlspecialchars(
    $result["subject_name"]
) ?>

</div>

</td>



<td>

<strong>

<?= number_format(
    (float)$result["score"],
    2
) ?>

/

<?= number_format(
    (float)$result["total_marks"],
    2
) ?>

</strong>

</td>



<td>

<strong>

<?= number_format(
    $percentage,
    2
) ?>%

</strong>

</td>



<td>


<?php if ($passed): ?>


<span class="status status-pass">

✓ Passed

</span>


<?php else: ?>


<span class="status status-fail">

× Failed

</span>


<?php endif; ?>


</td>



<td>

<?php

if (!empty($result["submitted_at"])) {

    echo htmlspecialchars(
        date(
            "d M Y, H:i",
            strtotime(
                $result["submitted_at"]
            )
        )
    );

} else {

    echo "-";

}

?>

</td>



<td>

<a
href="result_view.php?attempt_id=<?= (int)$result["attempt_id"] ?>"
class="view-btn">

View Result

</a>

</td>


</tr>


<?php endforeach; ?>


</tbody>


</table>


</div>


<?php endif; ?>


</section>


</div>

</main>

</div>

</body>
</html>