<?php
session_start();

require_once __DIR__ . '/../includes/config.php';

// -------------------------------------------------------
// ADMIN AUTHENTICATION
// -------------------------------------------------------
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../login.php');
    exit;
}

$adminName = $_SESSION['full_name'] ?? 'System Administrator';

// -------------------------------------------------------
// OVERALL STATISTICS
// -------------------------------------------------------
$stats = [
    'completed' => 0,
    'passed'    => 0,
    'failed'    => 0,
    'average'   => 0
];

try {

    $stmt = $pdo->query("
        SELECT
            COUNT(*) AS completed,
            COALESCE(AVG(ea.percentage), 0) AS average,
            SUM(
                CASE
                    WHEN ea.percentage >= e.pass_mark THEN 1
                    ELSE 0
                END
            ) AS passed,
            SUM(
                CASE
                    WHEN ea.percentage < e.pass_mark THEN 1
                    ELSE 0
                END
            ) AS failed
        FROM exam_attempts ea
        INNER JOIN exams e ON e.id = ea.exam_id
        WHERE ea.status IN ('submitted', 'auto_submitted')
    ");

    $row = $stmt->fetch();

    if ($row) {
        $stats['completed'] = (int)$row['completed'];
        $stats['passed']    = (int)$row['passed'];
        $stats['failed']    = (int)$row['failed'];
        $stats['average']   = (float)$row['average'];
    }

} catch (PDOException $e) {
    $stats = [
        'completed' => 0,
        'passed'    => 0,
        'failed'    => 0,
        'average'   => 0
    ];
}

// -------------------------------------------------------
// SUBJECT PERFORMANCE
// -------------------------------------------------------
$subjectReports = [];

try {

    $stmt = $pdo->query("
        SELECT
            s.subject_name,
            s.subject_code,
            COUNT(ea.id) AS attempts,
            COALESCE(AVG(ea.percentage), 0) AS average_score,
            COALESCE(MAX(ea.percentage), 0) AS highest_score,
            COALESCE(MIN(ea.percentage), 0) AS lowest_score
        FROM subjects s

        LEFT JOIN exams e
            ON e.subject_id = s.id

        LEFT JOIN exam_attempts ea
            ON ea.exam_id = e.id
            AND ea.status IN ('submitted', 'auto_submitted')

        GROUP BY
            s.id,
            s.subject_name,
            s.subject_code

        ORDER BY average_score DESC
    ");

    $subjectReports = $stmt->fetchAll();

} catch (PDOException $e) {
    $subjectReports = [];
}

// -------------------------------------------------------
// STUDENT PERFORMANCE
// -------------------------------------------------------
$studentReports = [];

try {

    $stmt = $pdo->query("
        SELECT
            u.id,
            u.full_name,
            u.student_number,

            COUNT(ea.id) AS completed_exams,

            COALESCE(
                AVG(ea.percentage),
                0
            ) AS average_score,

            COALESCE(
                MAX(ea.percentage),
                0
            ) AS highest_score

        FROM users u

        LEFT JOIN exam_attempts ea
            ON ea.student_id = u.id
            AND ea.status IN ('submitted', 'auto_submitted')

        WHERE u.role = 'student'

        GROUP BY
            u.id,
            u.full_name,
            u.student_number

        ORDER BY average_score DESC
    ");

    $studentReports = $stmt->fetchAll();

} catch (PDOException $e) {
    $studentReports = [];
}

// -------------------------------------------------------
// DETAILED EXAMINATION REPORT
// -------------------------------------------------------
$examReports = [];

try {

    $stmt = $pdo->query("
        SELECT
            ea.id AS attempt_id,
            u.full_name,
            u.student_number,

            e.title AS exam_title,
            e.pass_mark,

            s.subject_name,
            s.subject_code,

            ea.score,
            ea.percentage,
            ea.submitted_at

        FROM exam_attempts ea

        INNER JOIN users u
            ON u.id = ea.student_id

        INNER JOIN exams e
            ON e.id = ea.exam_id

        INNER JOIN subjects s
            ON s.id = e.subject_id

        WHERE ea.status IN ('submitted', 'auto_submitted')

        ORDER BY ea.submitted_at DESC
    ");

    $examReports = $stmt->fetchAll();

} catch (PDOException $e) {
    $examReports = [];
}

// Admin initial
$adminInitial = strtoupper(substr($adminName, 0, 1));

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
content="width=device-width, initial-scale=1.0">

<title>Reports | ExamPortal</title>

<style>

*{
    box-sizing:border-box;
    margin:0;
    padding:0;
}

body{
    font-family:Arial, Helvetica, sans-serif;
    background:#090f15;
    color:#ffffff;
}

a{
    text-decoration:none;
    color:inherit;
}

/* ===============================
   SIDEBAR
================================ */

.sidebar{
    width:230px;
    height:100vh;
    position:fixed;
    left:0;
    top:0;
    background:#07111f;
    border-right:1px solid #26384a;
    display:flex;
    flex-direction:column;
}

.logo{
    padding:25px 20px;
    border-bottom:1px solid #26384a;
}

.logo-title{
    font-size:20px;
    font-weight:bold;
}

.logo-subtitle{
    font-size:12px;
    color:#9ca9b8;
    margin-top:4px;
}

.menu{
    padding:20px 12px;
    flex:1;
}

.menu-title{
    font-size:10px;
    color:#8d99a8;
    font-weight:bold;
    letter-spacing:1px;
    margin:14px 10px 8px;
}

.menu a{
    display:flex;
    align-items:center;
    gap:12px;
    padding:12px 14px;
    margin-bottom:5px;
    border-radius:7px;
    font-size:14px;
}

.menu a:hover{
    background:#162036;
}

.menu a.active{
    background:#3524c8;
}

.logout{
    border-top:1px solid #26384a;
    padding:20px;
}

.logout a{
    font-size:14px;
}

/* ===============================
   MAIN AREA
================================ */

.main{
    margin-left:230px;
    min-height:100vh;
}

/* HEADER */

.header{
    height:82px;
    border-bottom:1px solid #26384a;
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:0 32px;
    background:#0d141c;
}

.header h2{
    font-size:20px;
}

.header p{
    font-size:12px;
    color:#aab4c0;
    margin-top:5px;
}

.admin{
    display:flex;
    align-items:center;
    gap:12px;
}

.avatar{
    width:40px;
    height:40px;
    border-radius:50%;
    background:#3024c9;
    display:flex;
    align-items:center;
    justify-content:center;
    font-weight:bold;
}

.admin-name{
    font-size:13px;
    font-weight:bold;
}

.admin-role{
    font-size:11px;
    color:#aab4c0;
}

/* ===============================
   CONTENT
================================ */

.content{
    max-width:1350px;
    margin:auto;
    padding:35px;
}

.page-title{
    margin-bottom:22px;
}

.page-title h1{
    font-size:24px;
}

.page-title p{
    color:#a8b1bc;
    margin-top:6px;
    font-size:13px;
}

/* HERO */

.hero{
    background:linear-gradient(
        110deg,
        #4431cb,
        #1f5bd1
    );

    border-radius:14px;
    padding:30px;
    margin-bottom:22px;
    display:flex;
    justify-content:space-between;
    align-items:center;
}

.hero-small{
    font-size:11px;
    font-weight:bold;
    color:#bcd2ff;
}

.hero h2{
    margin-top:8px;
    font-size:24px;
}

.hero p{
    margin-top:8px;
    font-size:13px;
    color:#d7e1ff;
}

.hero-icon{
    font-size:55px;
    opacity:.25;
}

/* ===============================
   STATS
================================ */

.stats{
    display:grid;
    grid-template-columns:
    repeat(4,1fr);
    gap:15px;
    margin-bottom:22px;
}

.stat{
    border:1px solid #344251;
    border-radius:11px;
    padding:20px;
    background:#0e161e;
    display:flex;
    align-items:center;
    gap:15px;
}

.stat-icon{
    width:48px;
    height:48px;
    border-radius:9px;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:20px;
}

.blue{
    background:#153c76;
}

.green{
    background:#075a3b;
}

.red{
    background:#68151b;
}

.orange{
    background:#653800;
}

.stat-label{
    color:#aab4c0;
    font-size:12px;
}

.stat-value{
    font-size:23px;
    font-weight:bold;
    margin-top:4px;
}

/* ===============================
   REPORT GRID
================================ */

.report-grid{
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:18px;
    margin-bottom:22px;
}

.card{
    background:#0e161e;
    border:1px solid #344251;
    border-radius:11px;
    overflow:hidden;
}

.card-header{
    padding:18px;
    border-bottom:1px solid #344251;
}

.card-header h3{
    font-size:16px;
}

.card-header p{
    font-size:11px;
    color:#9da8b4;
    margin-top:5px;
}

.card-body{
    padding:18px;
}

/* PERFORMANCE ROW */

.performance{
    padding:14px 0;
    border-bottom:1px solid #263440;
}

.performance:last-child{
    border-bottom:none;
}

.performance-top{
    display:flex;
    justify-content:space-between;
    gap:15px;
}

.performance-name{
    font-weight:bold;
    font-size:13px;
}

.performance-code{
    color:#4aa3ff;
    font-size:11px;
    margin-top:4px;
}

.performance-score{
    font-weight:bold;
}

.bar{
    margin-top:10px;
    height:7px;
    background:#202b35;
    border-radius:20px;
    overflow:hidden;
}

.bar-fill{
    height:100%;
    background:#4285ff;
    border-radius:20px;
}

/* ===============================
   TABLE
================================ */

.table-card{
    background:#0e161e;
    border:1px solid #344251;
    border-radius:11px;
    overflow:hidden;
}

.table-title{
    padding:18px;
    border-bottom:1px solid #344251;
}

.table-title h3{
    font-size:16px;
}

.table-title p{
    color:#9da8b4;
    font-size:11px;
    margin-top:5px;
}

.table-wrapper{
    overflow-x:auto;
}

table{
    width:100%;
    border-collapse:collapse;
}

th{
    color:#9eabb8;
    font-size:10px;
    text-align:left;
    padding:14px;
    border-bottom:1px solid #344251;
}

td{
    padding:15px 14px;
    border-bottom:1px solid #263440;
    font-size:12px;
}

.student-name{
    font-weight:bold;
}

.student-number{
    color:#9da8b4;
    font-size:10px;
    margin-top:4px;
}

.subject-code{
    color:#42a5ff;
}

.status{
    display:inline-block;
    padding:5px 9px;
    border-radius:20px;
    font-size:10px;
    font-weight:bold;
}

.passed{
    color:#27e583;
    background:#07522f;
}

.failed{
    color:#ff6868;
    background:#5c161b;
}

.empty{
    padding:30px;
    text-align:center;
    color:#8995a3;
}

/* RESPONSIVE */

@media(max-width:1000px){

    .stats{
        grid-template-columns:
        repeat(2,1fr);
    }

    .report-grid{
        grid-template-columns:1fr;
    }

}

</style>

</head>

<body>

<!-- ==========================================
     SIDEBAR
=========================================== -->

<div class="sidebar">

<div class="logo">

<div class="logo-title">
🎓 ExamPortal
</div>

<div class="logo-subtitle">
Administrator
</div>

</div>

<div class="menu">

<div class="menu-title">
OVERVIEW
</div>

<a href="dashboard.php">
▣ Dashboard
</a>

<div class="menu-title">
USER MANAGEMENT
</div>

<a href="students.php">
♟ Students
</a>

<a href="teachers.php">
▣ Teachers
</a>

<div class="menu-title">
EXAM MANAGEMENT
</div>

<a href="subjects.php">
▤ Subjects
</a>

<a href="exams.php">
📝 Examinations
</a>

<a href="questions.php">
? Question Bank
</a>

<div class="menu-title">
REPORTS
</div>

<a href="results.php">
▥ Results
</a>

<a href="reports.php" class="active">
⌁ Reports
</a>

</div>

<div class="logout">

<a href="../logout.php">
↪ Logout
</a>

</div>

</div>


<!-- ==========================================
     MAIN
=========================================== -->

<div class="main">

<div class="header">

<div>

<h2>Reports</h2>

<p>
Examination performance and academic analytics
</p>

</div>

<div class="admin">

<div class="avatar">
<?= htmlspecialchars($adminInitial) ?>
</div>

<div>

<div class="admin-name">
<?= htmlspecialchars($adminName) ?>
</div>

<div class="admin-role">
Administrator
</div>

</div>

</div>

</div>


<div class="content">

<div class="page-title">

<h1>Examination Reports</h1>

<p>
Review academic performance across students,
subjects and examinations.
</p>

</div>


<!-- HERO -->

<div class="hero">

<div>

<div class="hero-small">
ACADEMIC ANALYTICS
</div>

<h2>
Performance Reports
</h2>

<p>
Monitor examination outcomes and overall
student performance.
</p>

</div>

<div class="hero-icon">
📊
</div>

</div>


<!-- STATS -->

<div class="stats">

<div class="stat">

<div class="stat-icon blue">
📄
</div>

<div>

<div class="stat-label">
Completed Exams
</div>

<div class="stat-value">
<?= $stats['completed'] ?>
</div>

</div>

</div>


<div class="stat">

<div class="stat-icon green">
✓
</div>

<div>

<div class="stat-label">
Passed
</div>

<div class="stat-value">
<?= $stats['passed'] ?>
</div>

</div>

</div>


<div class="stat">

<div class="stat-icon red">
×
</div>

<div>

<div class="stat-label">
Failed
</div>

<div class="stat-value">
<?= $stats['failed'] ?>
</div>

</div>

</div>


<div class="stat">

<div class="stat-icon orange">
%
</div>

<div>

<div class="stat-label">
Average Score
</div>

<div class="stat-value">

<?= number_format(
    $stats['average'],
    1
) ?>%

</div>

</div>

</div>

</div>


<!-- ======================================
     PERFORMANCE REPORTS
======================================= -->

<div class="report-grid">

<!-- SUBJECT PERFORMANCE -->

<div class="card">

<div class="card-header">

<h3>
Subject Performance
</h3>

<p>
Average examination performance by subject
</p>

</div>

<div class="card-body">

<?php if (empty($subjectReports)): ?>

<div class="empty">
No subject performance data available.
</div>

<?php else: ?>

<?php foreach ($subjectReports as $subject): ?>

<div class="performance">

<div class="performance-top">

<div>

<div class="performance-name">

<?= htmlspecialchars(
    $subject['subject_name']
) ?>

</div>

<div class="performance-code">

<?= htmlspecialchars(
    $subject['subject_code']
) ?>

•
<?= (int)$subject['attempts'] ?>
completed

</div>

</div>

<div class="performance-score">

<?= number_format(
    $subject['average_score'],
    1
) ?>%

</div>

</div>

<div class="bar">

<div
class="bar-fill"
style="width:
<?= min(
    100,
    max(
        0,
        $subject['average_score']
    )
) ?>%;">
</div>

</div>

</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

</div>


<!-- STUDENT PERFORMANCE -->

<div class="card">

<div class="card-header">

<h3>
Student Performance
</h3>

<p>
Overall student examination averages
</p>

</div>

<div class="card-body">

<?php if (empty($studentReports)): ?>

<div class="empty">
No student performance data available.
</div>

<?php else: ?>

<?php foreach ($studentReports as $student): ?>

<div class="performance">

<div class="performance-top">

<div>

<div class="performance-name">

<?= htmlspecialchars(
    $student['full_name']
) ?>

</div>

<div class="performance-code">

<?= htmlspecialchars(
    $student['student_number'] ?? 'N/A'
) ?>

•
<?= (int)$student['completed_exams'] ?>
completed

</div>

</div>

<div class="performance-score">

<?= number_format(
    $student['average_score'],
    1
) ?>%

</div>

</div>

<div class="bar">

<div
class="bar-fill"
style="width:
<?= min(
    100,
    max(
        0,
        $student['average_score']
    )
) ?>%;">
</div>

</div>

</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

</div>

</div>


<!-- ======================================
     DETAILED REPORT
======================================= -->

<div class="table-card">

<div class="table-title">

<h3>
Detailed Examination Report
</h3>

<p>
Complete examination submission history
</p>

</div>

<div class="table-wrapper">

<table>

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

</tr>

</thead>

<tbody>

<?php if (empty($examReports)): ?>

<tr>

<td colspan="8">

<div class="empty">
No completed examinations found.
</div>

</td>

</tr>

<?php else: ?>

<?php foreach ($examReports as $report): ?>

<?php

$passed =
(float)$report['percentage']
>=
(float)$report['pass_mark'];

?>

<tr>

<td>

<div class="student-name">

<?= htmlspecialchars(
    $report['full_name']
) ?>

</div>

<div class="student-number">

Student No:
<?= htmlspecialchars(
    $report['student_number'] ?? 'N/A'
) ?>

</div>

</td>


<td>

<strong>

<?= htmlspecialchars(
    $report['exam_title']
) ?>

</strong>

</td>


<td>

<div class="subject-code">

<?= htmlspecialchars(
    $report['subject_code']
) ?>

</div>

<div class="student-number">

<?= htmlspecialchars(
    $report['subject_name']
) ?>

</div>

</td>


<td>

<strong>

<?= number_format(
    $report['score'],
    2
) ?>

</strong>

</td>


<td>

<strong>

<?= number_format(
    $report['percentage'],
    2
) ?>%

</strong>

</td>


<td>

<?= number_format(
    $report['pass_mark'],
    0
) ?>%

</td>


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


<td>

<?php

if (!empty($report['submitted_at'])) {

    echo date(
        'd M Y, H:i',
        strtotime(
            $report['submitted_at']
        )
    );

} else {

    echo '—';

}

?>

</td>

</tr>

<?php endforeach; ?>

<?php endif; ?>

</tbody>

</table>

</div>

</div>

</div>

</div>

</body>
</html>