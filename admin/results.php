<?php
session_start();

// Database connection
$host = 'localhost';
$db   = 'online_exam_db';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// -------------------------------------------------------
// ADMIN AUTHENTICATION
// -------------------------------------------------------
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit;
}

$adminId = (int) $_SESSION['user_id'];

// -------------------------------------------------------
// GET ADMIN DETAILS
// -------------------------------------------------------
$stmt = $pdo->prepare("
    SELECT id, full_name, email
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");
$stmt->execute([$adminId]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

// -------------------------------------------------------
// GET COMPLETED EXAM RESULTS
// -------------------------------------------------------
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

        u.full_name AS student_name,
        u.student_number,
        u.email AS student_email,

        e.title AS exam_title,
        e.total_marks,
        e.pass_mark,

        s.subject_name,
        s.subject_code

    FROM exam_attempts ea

    INNER JOIN users u
        ON u.id = ea.student_id

    INNER JOIN exams e
        ON e.id = ea.exam_id

    INNER JOIN subjects s
        ON s.id = e.subject_id

    WHERE ea.status IN ('submitted', 'auto_submitted')

    ORDER BY ea.submitted_at DESC, ea.id DESC
");

$stmt->execute();
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// -------------------------------------------------------
// CALCULATE STATISTICS
// -------------------------------------------------------
$totalResults = count($results);
$passedResults = 0;
$failedResults = 0;
$totalPercentage = 0;

foreach ($results as $result) {

    $percentage = (float) $result['percentage'];
    $passMark = (float) $result['pass_mark'];

    $totalPercentage += $percentage;

    if ($percentage >= $passMark) {
        $passedResults++;
    } else {
        $failedResults++;
    }
}

$averageScore = $totalResults > 0
    ? $totalPercentage / $totalResults
    : 0;


// -------------------------------------------------------
// HELPERS
// -------------------------------------------------------
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatDateTime($value)
{
    if (empty($value)) {
        return '-';
    }

    return date('d M Y, H:i', strtotime($value));
}

$adminInitial = strtoupper(
    substr(trim($admin['full_name']), 0, 1)
);

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Results | ExamPortal</title>

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --bg: #0b1015;
            --sidebar: #07101f;
            --topbar: #10161c;
            --card: #10171d;
            --card2: #11181e;
            --border: #293641;
            --text: #ffffff;
            --muted: #a7b0b9;
            --blue: #3b82f6;
            --purple: #3327d5;
            --green: #16d46b;
            --green-dark: #053b24;
            --red: #ff4d4d;
            --red-dark: #451116;
            --orange: #ff8a1f;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        /* =====================================================
           SIDEBAR
        ====================================================== */

        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: 230px;
            height: 100vh;
            background: var(--sidebar);
            border-right: 1px solid #263443;
            display: flex;
            flex-direction: column;
            z-index: 1000;
        }

        .brand {
            height: 82px;
            display: flex;
            align-items: center;
            padding: 0 20px;
            border-bottom: 1px solid #263443;
        }

        .brand-icon {
            width: 40px;
            height: 40px;
            border-radius: 11px;
            background: linear-gradient(135deg, #4136e8, #2415aa);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            margin-right: 12px;
        }

        .brand h2 {
            font-size: 17px;
            margin-bottom: 3px;
        }

        .brand p {
            color: #aab4c0;
            font-size: 11px;
        }

        .menu {
            padding: 18px 12px;
            flex: 1;
            overflow-y: auto;
        }

        .menu-label {
            font-size: 9px;
            letter-spacing: 1px;
            color: #a2aab4;
            margin: 10px 12px 8px;
            font-weight: bold;
        }

        .menu-item {
            height: 42px;
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 0 13px;
            border-radius: 7px;
            color: #e4e8ed;
            margin-bottom: 3px;
            font-size: 13px;
        }

        .menu-item:hover {
            background: #131d2b;
        }

        .menu-item.active {
            background: #2c21c5;
            color: #fff;
        }

        .menu-icon {
            width: 18px;
            text-align: center;
        }

        .logout {
            border-top: 1px solid #263443;
            padding: 17px 12px;
        }

        /* =====================================================
           MAIN AREA
        ====================================================== */

        .main {
            margin-left: 230px;
            min-height: 100vh;
        }

        .topbar {
            height: 82px;
            background: var(--topbar);
            border-bottom: 1px solid #29343d;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 30px;
        }

        .page-title h1 {
            font-size: 20px;
            margin-bottom: 5px;
        }

        .page-title p {
            color: #b3a995;
            font-size: 12px;
        }

        .admin-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            background: #2920c9;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .admin-name {
            font-size: 12px;
            font-weight: bold;
        }

        .admin-role {
            color: #b3a995;
            font-size: 10px;
            margin-top: 2px;
        }

        /* =====================================================
           CONTENT
        ====================================================== */

        .content {
            width: calc(100% - 70px);
            max-width: 1300px;
            margin: 0 auto;
            padding: 30px 0 60px;
        }

        .section-heading {
            margin-bottom: 20px;
        }

        .section-heading h2 {
            font-size: 21px;
            margin-bottom: 6px;
        }

        .section-heading p {
            font-size: 12px;
            color: #aaa;
        }

        /* =====================================================
           HERO
        ====================================================== */

        .hero {
            background: linear-gradient(120deg, #3930c7, #1d59d4);
            border-radius: 13px;
            padding: 28px;
            margin-bottom: 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .hero-label {
            font-size: 11px;
            font-weight: bold;
            color: #b9d5ff;
            margin-bottom: 9px;
        }

        .hero h2 {
            font-size: 23px;
            margin-bottom: 8px;
        }

        .hero p {
            font-size: 13px;
            color: #e2e9ff;
        }

        .hero-icon {
            font-size: 48px;
            opacity: .25;
        }

        /* =====================================================
           STAT CARDS
        ====================================================== */

        .stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 15px;
            margin-bottom: 22px;
        }

        .stat-card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 11px;
            min-height: 82px;
            display: flex;
            align-items: center;
            padding: 16px;
            gap: 14px;
        }

        .stat-icon {
            width: 43px;
            height: 43px;
            border-radius: 9px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 19px;
        }

        .icon-blue {
            background: #102c57;
            color: #4ea0ff;
        }

        .icon-green {
            background: #004527;
            color: #20e87b;
        }

        .icon-red {
            background: #4a1015;
            color: #ff5252;
        }

        .icon-orange {
            background: #4a2a00;
            color: #ff9b27;
        }

        .stat-label {
            color: #aaa;
            font-size: 11px;
            margin-bottom: 5px;
        }

        .stat-value {
            font-size: 21px;
            font-weight: bold;
        }

        /* =====================================================
           RESULTS PANEL
        ====================================================== */

        .panel {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            overflow: hidden;
        }

        .panel-header {
            min-height: 67px;
            padding: 16px 19px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--border);
            gap: 20px;
        }

        .panel-title h3 {
            font-size: 15px;
            margin-bottom: 4px;
        }

        .panel-title p {
            font-size: 10px;
            color: #a5a5a5;
        }

        .search-box {
            position: relative;
        }

        .search-box input {
            width: 245px;
            height: 36px;
            border: 1px solid #344551;
            background: #0d1419;
            border-radius: 7px;
            color: white;
            padding: 0 12px 0 35px;
            outline: none;
        }

        .search-box span {
            position: absolute;
            left: 12px;
            top: 9px;
            color: #aaa;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 1050px;
        }

        th {
            text-align: left;
            padding: 13px 15px;
            color: #aaa18d;
            font-size: 10px;
            border-bottom: 1px solid #29343d;
            white-space: nowrap;
        }

        td {
            padding: 15px;
            border-bottom: 1px solid #202b33;
            font-size: 12px;
            vertical-align: middle;
        }

        tbody tr:last-child td {
            border-bottom: none;
        }

        tbody tr:hover {
            background: #121b21;
        }

        .student-name {
            font-weight: bold;
            margin-bottom: 4px;
        }

        .student-number {
            color: #999;
            font-size: 10px;
        }

        .exam-name {
            font-weight: bold;
            margin-bottom: 4px;
        }

        .subject-code {
            color: #4da3ff;
            font-size: 10px;
            margin-bottom: 2px;
        }

        .subject-name {
            color: #aaa;
            font-size: 10px;
        }

        .score {
            font-weight: bold;
        }

        .percentage {
            font-weight: bold;
        }

        .status {
            display: inline-flex;
            align-items: center;
            border-radius: 20px;
            padding: 5px 9px;
            font-size: 10px;
            font-weight: bold;
        }

        .passed {
            background: var(--green-dark);
            color: #22e778;
        }

        .failed {
            background: var(--red-dark);
            color: #ff5a62;
        }

        .view-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #3024d5;
            color: white;
            border-radius: 6px;
            padding: 8px 11px;
            font-size: 10px;
            font-weight: bold;
            transition: .2s;
            white-space: nowrap;
        }

        .view-btn:hover {
            background: #4236f0;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #aaa;
        }

        .empty-icon {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .empty-state h3 {
            color: white;
            margin-bottom: 7px;
        }

        /* =====================================================
           RESPONSIVE
        ====================================================== */

        @media(max-width: 1100px) {
            .stats {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media(max-width: 750px) {

            .sidebar {
                width: 70px;
            }

            .brand-text,
            .menu-item span:not(.menu-icon),
            .menu-label {
                display: none;
            }

            .brand {
                justify-content: center;
                padding: 0;
            }

            .brand-icon {
                margin: 0;
            }

            .menu-item {
                justify-content: center;
                padding: 0;
            }

            .main {
                margin-left: 70px;
            }

            .content {
                width: calc(100% - 30px);
            }

            .stats {
                grid-template-columns: 1fr;
            }

            .hero-icon {
                display: none;
            }

            .admin-info .admin-text {
                display: none;
            }

            .panel-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .search-box,
            .search-box input {
                width: 100%;
            }
        }
    </style>

</head>

<body>

<!-- =========================================================
     SIDEBAR
========================================================= -->

<aside class="sidebar">

    <div class="brand">

        <div class="brand-icon">
            🎓
        </div>

        <div class="brand-text">
            <h2>ExamPortal</h2>
            <p>Administrator</p>
        </div>

    </div>


    <div class="menu">

        <div class="menu-label">
            OVERVIEW
        </div>

        <a href="dashboard.php" class="menu-item">
            <span class="menu-icon">▣</span>
            <span>Dashboard</span>
        </a>


        <div class="menu-label">
            USER MANAGEMENT
        </div>

        <a href="students.php" class="menu-item">
            <span class="menu-icon">♟</span>
            <span>Students</span>
        </a>

        <a href="teachers.php" class="menu-item">
            <span class="menu-icon">▣</span>
            <span>Teachers</span>
        </a>


        <div class="menu-label">
            EXAM MANAGEMENT
        </div>

        <a href="subjects.php" class="menu-item">
            <span class="menu-icon">▤</span>
            <span>Subjects</span>
        </a>

        <a href="exams.php" class="menu-item">
            <span class="menu-icon">📝</span>
            <span>Examinations</span>
        </a>

        <a href="questions.php" class="menu-item">
            <span class="menu-icon">?</span>
            <span>Question Bank</span>
        </a>


        <div class="menu-label">
            REPORTS
        </div>

        <a href="results.php" class="menu-item active">
            <span class="menu-icon">▥</span>
            <span>Results</span>
        </a>

        <a href="reports.php" class="menu-item">
            <span class="menu-icon">⌁</span>
            <span>Reports</span>
        </a>

    </div>


    <div class="logout">

        <a href="../logout.php" class="menu-item">
            <span class="menu-icon">↪</span>
            <span>Logout</span>
        </a>

    </div>

</aside>


<!-- =========================================================
     MAIN
========================================================= -->

<div class="main">

    <header class="topbar">

        <div class="page-title">
            <h1>Examination Results</h1>
            <p>Monitor student examination performance</p>
        </div>


        <div class="admin-info">

            <div class="avatar">
                <?= e($adminInitial) ?>
            </div>

            <div class="admin-text">

                <div class="admin-name">
                    <?= e($admin['full_name']) ?>
                </div>

                <div class="admin-role">
                    Administrator
                </div>

            </div>

        </div>

    </header>


    <main class="content">

        <div class="section-heading">

            <h2>Student Results</h2>

            <p>
                Review completed examinations, scores and student performance.
            </p>

        </div>


        <!-- HERO -->

        <section class="hero">

            <div>

                <div class="hero-label">
                    ASSESSMENT PERFORMANCE
                </div>

                <h2>
                    Examination Results Overview
                </h2>

                <p>
                    View and monitor examination results submitted by students.
                </p>

            </div>

            <div class="hero-icon">
                📊
            </div>

        </section>


        <!-- STATISTICS -->

        <section class="stats">

            <div class="stat-card">

                <div class="stat-icon icon-blue">
                    📄
                </div>

                <div>
                    <div class="stat-label">
                        Completed Exams
                    </div>

                    <div class="stat-value">
                        <?= $totalResults ?>
                    </div>
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-green">
                    ✓
                </div>

                <div>
                    <div class="stat-label">
                        Passed
                    </div>

                    <div class="stat-value">
                        <?= $passedResults ?>
                    </div>
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-red">
                    ×
                </div>

                <div>
                    <div class="stat-label">
                        Failed
                    </div>

                    <div class="stat-value">
                        <?= $failedResults ?>
                    </div>
                </div>

            </div>


            <div class="stat-card">

                <div class="stat-icon icon-orange">
                    %
                </div>

                <div>
                    <div class="stat-label">
                        Average Score
                    </div>

                    <div class="stat-value">
                        <?= number_format($averageScore, 1) ?>%
                    </div>
                </div>

            </div>

        </section>


        <!-- RESULTS TABLE -->

        <section class="panel">

            <div class="panel-header">

                <div class="panel-title">

                    <h3>Examination Results</h3>

                    <p>
                        <?= $totalResults ?>
                        completed
                        <?= $totalResults === 1 ? 'examination' : 'examinations' ?>
                    </p>

                </div>


                <div class="search-box">

                    <span>⌕</span>

                    <input
                        type="text"
                        id="resultSearch"
                        placeholder="Search results..."
                        autocomplete="off"
                    >

                </div>

            </div>


            <?php if ($totalResults > 0): ?>

                <div class="table-wrap">

                    <table id="resultsTable">

                        <thead>

                        <tr>

                            <th>STUDENT</th>

                            <th>EXAMINATION</th>

                            <th>SUBJECT</th>

                            <th>SCORE</th>

                            <th>PERCENTAGE</th>

                            <th>PASS MARK</th>

                            <th>STATUS</th>

                            <th>SUBMITTED</th>

                            <th>ACTION</th>

                        </tr>

                        </thead>


                        <tbody>

                        <?php foreach ($results as $result): ?>

                            <?php

                            $percentage =
                                (float)$result['percentage'];

                            $passMark =
                                (float)$result['pass_mark'];

                            $passed =
                                $percentage >= $passMark;

                            ?>

                            <tr>

                                <!-- STUDENT -->

                                <td>

                                    <div class="student-name">
                                        <?= e($result['student_name']) ?>
                                    </div>

                                    <div class="student-number">

                                        Student No:
                                        <?= e(
                                            $result['student_number']
                                            ?: '-'
                                        ) ?>

                                    </div>

                                </td>


                                <!-- EXAM -->

                                <td>

                                    <div class="exam-name">
                                        <?= e($result['exam_title']) ?>
                                    </div>

                                </td>


                                <!-- SUBJECT -->

                                <td>

                                    <div class="subject-code">
                                        <?= e($result['subject_code']) ?>
                                    </div>

                                    <div class="subject-name">
                                        <?= e($result['subject_name']) ?>
                                    </div>

                                </td>


                                <!-- SCORE -->

                                <td class="score">

                                    <?= number_format(
                                        (float)$result['score'],
                                        2
                                    ) ?>

                                    /

                                    <?= number_format(
                                        (float)$result['total_marks'],
                                        2
                                    ) ?>

                                </td>


                                <!-- PERCENTAGE -->

                                <td class="percentage">

                                    <?= number_format(
                                        $percentage,
                                        2
                                    ) ?>%

                                </td>


                                <!-- PASS MARK -->

                                <td>

                                    <?= number_format(
                                        $passMark,
                                        0
                                    ) ?>%

                                </td>


                                <!-- STATUS -->

                                <td>

                                    <?php if ($passed): ?>

                                        <span class="status passed">
                                            ✓ Passed
                                        </span>

                                    <?php else: ?>

                                        <span class="status failed">
                                            × Failed
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- SUBMITTED -->

                                <td>

                                    <?= e(
                                        formatDateTime(
                                            $result['submitted_at']
                                        )
                                    ) ?>

                                </td>


                                <!-- ACTION -->

                                <td>
    <a href="result_view.php?attempt_id=<?= (int)$result['attempt_id'] ?>"
       style="
            display:inline-block;
            background:#3b2bd4;
            color:#ffffff;
            padding:8px 14px;
            border-radius:6px;
            font-size:12px;
            font-weight:700;
            text-decoration:none;
       ">
        View Result
    </a>
</td>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <div class="empty-icon">
                        📊
                    </div>

                    <h3>No examination results yet</h3>

                    <p>
                        Student results will appear here after
                        examinations have been completed.
                    </p>

                </div>

            <?php endif; ?>

        </section>

    </main>

</div>


<script>

const searchInput =
    document.getElementById('resultSearch');

const table =
    document.getElementById('resultsTable');

if (searchInput && table) {

    searchInput.addEventListener('keyup', function () {

        const searchValue =
            this.value.toLowerCase().trim();

        const rows =
            table.querySelectorAll('tbody tr');

        rows.forEach(function (row) {

            const rowText =
                row.textContent.toLowerCase();

            if (rowText.includes(searchValue)) {

                row.style.display = '';

            } else {

                row.style.display = 'none';

            }

        });

    });

}

</script>

</body>
</html>