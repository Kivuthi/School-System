<?php
session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| STUDENT RESULT HISTORY
|--------------------------------------------------------------------------
*/

// Make sure student is logged in
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "student") {
    header("Location: ../login.php");
    exit;
}

$student_id   = (int) $_SESSION["user_id"];
$student_name = $_SESSION["full_name"] ?? "Student";


/*
|--------------------------------------------------------------------------
| RESULT STATISTICS
|--------------------------------------------------------------------------
*/

$stats_sql = "
    SELECT
        COUNT(*) AS completed_exams,

        SUM(
            CASE
                WHEN ea.percentage >= e.pass_mark THEN 1
                ELSE 0
            END
        ) AS passed_exams,

        SUM(
            CASE
                WHEN ea.percentage < e.pass_mark THEN 1
                ELSE 0
            END
        ) AS failed_exams,

        COALESCE(AVG(ea.percentage), 0) AS average_score

    FROM exam_attempts ea

    INNER JOIN exams e
        ON e.id = ea.exam_id

    WHERE ea.student_id = ?
      AND ea.status IN ('submitted', 'auto_submitted')
";

$stmt = $pdo->prepare($stats_sql);
$stmt->execute([$student_id]);

$stats = $stmt->fetch(PDO::FETCH_ASSOC);

$completed_exams = (int) ($stats["completed_exams"] ?? 0);
$passed_exams    = (int) ($stats["passed_exams"] ?? 0);
$failed_exams    = (int) ($stats["failed_exams"] ?? 0);
$average_score   = (float) ($stats["average_score"] ?? 0);


/*
|--------------------------------------------------------------------------
| GET ALL COMPLETED EXAM RESULTS
|--------------------------------------------------------------------------
*/

$results_sql = "
    SELECT
        ea.id AS attempt_id,
        ea.exam_id,
        ea.started_at,
        ea.submitted_at,
        ea.score,
        ea.percentage,
        ea.status,

        e.title AS exam_title,
        e.total_marks,
        e.pass_mark,

        s.subject_name,
        s.subject_code

    FROM exam_attempts ea

    INNER JOIN exams e
        ON e.id = ea.exam_id

    INNER JOIN subjects s
        ON s.id = e.subject_id

    WHERE ea.student_id = ?
      AND ea.status IN ('submitted', 'auto_submitted')

    ORDER BY ea.submitted_at DESC
";

$stmt = $pdo->prepare($results_sql);
$stmt->execute([$student_id]);

$results = $stmt->fetchAll(PDO::FETCH_ASSOC);


/*
|--------------------------------------------------------------------------
| STUDENT INITIAL
|--------------------------------------------------------------------------
*/

$student_initial = strtoupper(
    substr(trim($student_name), 0, 1)
);

?>
<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>My Results | ExamPortal</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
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


/* =========================================================
   LAYOUT
========================================================= */

.app {
    min-height: 100vh;
    display: flex;
}


/* =========================================================
   SIDEBAR
========================================================= */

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
    background: linear-gradient(135deg, #4338ca, #2563eb);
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


/* =========================================================
   NAVIGATION
========================================================= */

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
    transition: 0.2s;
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


/* =========================================================
   LOGOUT
========================================================= */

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


/* =========================================================
   MAIN CONTENT
========================================================= */

.main {
    margin-left: 250px;
    width: calc(100% - 250px);
    min-height: 100vh;
}


/* =========================================================
   TOP HEADER
========================================================= */

.topbar {
    height: 86px;
    border-bottom: 1px solid #2a3544;
    display: flex;
    justify-content: space-between;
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


/* =========================================================
   PAGE
========================================================= */

.content {
    padding: 30px 34px 50px;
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


/* =========================================================
   HERO
========================================================= */

.hero {
    background: linear-gradient(
        110deg,
        #3d32b9,
        #1f55c7
    );

    border-radius: 15px;
    padding: 29px 32px;
    margin-bottom: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.hero-small {
    font-size: 12px;
    color: #bfdbfe;
    font-weight: 700;
    margin-bottom: 8px;
}

.hero h2 {
    font-size: 24px;
    margin-bottom: 7px;
}

.hero p {
    color: #dbeafe;
    font-size: 13px;
}

.hero-icon {
    font-size: 55px;
    opacity: 0.22;
}


/* =========================================================
   STATISTICS
========================================================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 26px;
}

.stat-card {
    background: #11161b;
    border: 1px solid #303b48;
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

.stat-icon.blue {
    background: #102b5a;
    color: #60a5fa;
}

.stat-icon.green {
    background: #063d2a;
    color: #22c55e;
}

.stat-icon.red {
    background: #4a1218;
    color: #ef4444;
}

.stat-icon.orange {
    background: #512d04;
    color: #fb923c;
}

.stat-label {
    color: #a8a29e;
    font-size: 12px;
}

.stat-value {
    font-size: 23px;
    font-weight: 800;
    margin-top: 5px;
}


/* =========================================================
   RESULTS CARD
========================================================= */

.results-card {
    background: #11161b;
    border: 1px solid #303b48;
    border-radius: 12px;
    overflow: hidden;
}

.results-header {
    padding: 20px 22px;
    border-bottom: 1px solid #303b48;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.results-header h3 {
    font-size: 16px;
}

.results-header p {
    font-size: 11px;
    color: #a8a29e;
    margin-top: 4px;
}


/* =========================================================
   TABLE
========================================================= */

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
    letter-spacing: .5px;
}

td {
    padding: 17px;
    border-top: 1px solid #29323c;
    font-size: 12px;
    vertical-align: middle;
}

.exam-name {
    font-weight: 700;
    color: white;
    margin-bottom: 5px;
}

.subject {
    color: #94a3b8;
    font-size: 11px;
}

.subject-code {
    color: #60a5fa;
}


/* =========================================================
   STATUS
========================================================= */

.status {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 700;
}

.status.pass {
    background: #063d25;
    color: #22c55e;
}

.status.fail {
    background: #491419;
    color: #ef4444;
}


/* =========================================================
   VIEW BUTTON
========================================================= */

.view-btn {
    display: inline-block;
    background: #3024c7;
    color: white;
    text-decoration: none;
    padding: 8px 13px;
    border-radius: 7px;
    font-size: 11px;
    font-weight: 700;
    transition: .2s;
}

.view-btn:hover {
    background: #4338ca;
}


/* =========================================================
   EMPTY STATE
========================================================= */

.empty {
    text-align: center;
    padding: 65px 20px;
}

.empty-icon {
    width: 62px;
    height: 62px;
    margin: auto;
    margin-bottom: 17px;
    border-radius: 50%;
    background: #171d23;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 27px;
}

.empty h3 {
    font-size: 15px;
    margin-bottom: 7px;
}

.empty p {
    color: #a8a29e;
    font-size: 12px;
}


/* =========================================================
   RESPONSIVE
========================================================= */

@media (max-width: 1100px) {

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
    }

}

@media (max-width: 760px) {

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
        width: calc(100% - 75px);
    }

    .topbar {
        padding: 0 18px;
    }

    .content {
        padding: 22px 18px;
    }

    .profile-name,
    .profile-role {
        display: none;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .hero {
        padding: 24px;
    }

    .hero-icon {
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
            <p>Student Portal</p>
        </div>

    </div>


    <nav class="nav">

        <a href="dashboard.php"
           class="nav-link">

            <div class="nav-icon">▣</div>
            <span>Dashboard</span>

        </a>


        <a href="examinations.php"
           class="nav-link">

            <div class="nav-icon">📝</div>
            <span>Available Exams</span>

        </a>


        <a href="history.php"
           class="nav-link active">

            <div class="nav-icon">▥</div>
            <span>My Results</span>

        </a>


        <a href="performance.php"
           class="nav-link">

            <div class="nav-icon">⌁</div>
            <span>Performance</span>

        </a>


        <a href="profile.php"
           class="nav-link">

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


<!-- TOP BAR -->

<header class="topbar">

    <div>

        <h1>My Results</h1>

        <p>
            Review your examination history and performance
        </p>

    </div>


    <div class="profile">

        <div class="avatar">
            <?= htmlspecialchars($student_initial) ?>
        </div>

        <div>

            <div class="profile-name">
                <?= htmlspecialchars($student_name) ?>
            </div>

            <div class="profile-role">
                Student
            </div>

        </div>

    </div>

</header>


<!-- =====================================================
     PAGE CONTENT
====================================================== -->

<div class="content">


    <div class="page-title">

        <h2>Examination Results</h2>

        <p>
            View your completed assessments and detailed results.
        </p>

    </div>


    <!-- HERO -->

    <section class="hero">

        <div>

            <div class="hero-small">
                STUDENT PERFORMANCE
            </div>

            <h2>
                Track your examination progress
            </h2>

            <p>
                Review your scores, percentages and assessment history.
            </p>

        </div>

        <div class="hero-icon">
            📊
        </div>

    </section>


    <!-- =================================================
         STATISTICS
    ================================================== -->

    <section class="stats-grid">


        <div class="stat-card">

            <div class="stat-icon blue">
                📝
            </div>

            <div>

                <div class="stat-label">
                    Completed Exams
                </div>

                <div class="stat-value">
                    <?= $completed_exams ?>
                </div>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon green">
                ✓
            </div>

            <div>

                <div class="stat-label">
                    Passed Exams
                </div>

                <div class="stat-value">
                    <?= $passed_exams ?>
                </div>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon red">
                ×
            </div>

            <div>

                <div class="stat-label">
                    Failed Exams
                </div>

                <div class="stat-value">
                    <?= $failed_exams ?>
                </div>

            </div>

        </div>


        <div class="stat-card">

            <div class="stat-icon orange">
                ▥
            </div>

            <div>

                <div class="stat-label">
                    Average Score
                </div>

                <div class="stat-value">
                    <?= number_format($average_score, 1) ?>%
                </div>

            </div>

        </div>

    </section>


    <!-- =================================================
         RESULTS
    ================================================== -->

    <section class="results-card">


        <div class="results-header">

            <div>

                <h3>Result History</h3>

                <p>
                    <?= $completed_exams ?>
                    completed examination<?= $completed_exams === 1 ? "" : "s" ?>
                </p>

            </div>

        </div>


        <?php if (empty($results)): ?>


            <!-- EMPTY STATE -->

            <div class="empty">

                <div class="empty-icon">
                    📊
                </div>

                <h3>No results yet</h3>

                <p>
                    Your completed examination results will appear here.
                </p>

            </div>


        <?php else: ?>


        <div class="table-wrapper">

            <table>

                <thead>

                <tr>

                    <th>Examination</th>

                    <th>Subject</th>

                    <th>Score</th>

                    <th>Percentage</th>

                    <th>Pass Mark</th>

                    <th>Status</th>

                    <th>Submitted</th>

                    <th>Action</th>

                </tr>

                </thead>


                <tbody>


                <?php foreach ($results as $result): ?>

                    <?php

                    $percentage = (float) $result["percentage"];
                    $pass_mark  = (float) $result["pass_mark"];

                    $passed = $percentage >= $pass_mark;

                    ?>


                    <tr>


                        <!-- EXAM -->

                        <td>

                            <div class="exam-name">

                                <?= htmlspecialchars(
                                    $result["exam_title"]
                                ) ?>

                            </div>

                        </td>


                        <!-- SUBJECT -->

                        <td>

                            <div class="subject-code">

                                <?= htmlspecialchars(
                                    $result["subject_code"]
                                ) ?>

                            </div>

                            <div class="subject">

                                <?= htmlspecialchars(
                                    $result["subject_name"]
                                ) ?>

                            </div>

                        </td>


                        <!-- SCORE -->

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


                        <!-- PERCENTAGE -->

                        <td>

                            <strong>

                                <?= number_format(
                                    $percentage,
                                    2
                                ) ?>%

                            </strong>

                        </td>


                        <!-- PASS MARK -->

                        <td>

                            <?= number_format(
                                $pass_mark,
                                0
                            ) ?>%

                        </td>


                        <!-- STATUS -->

                        <td>

                            <?php if ($passed): ?>

                                <span class="status pass">
                                    ✓ Passed
                                </span>

                            <?php else: ?>

                                <span class="status fail">
                                    × Failed
                                </span>

                            <?php endif; ?>

                        </td>


                        <!-- DATE -->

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


                        <!-- VIEW RESULT -->

                        <td>

                            <a
                                class="view-btn"

                                href="result.php?attempt_id=<?= (int)$result["attempt_id"] ?>"
                            >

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