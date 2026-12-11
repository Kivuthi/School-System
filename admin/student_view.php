<?php
session_start();

/* ================================================================
   DATABASE CONNECTION
================================================================ */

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


/* ================================================================
   ADMIN LOGIN CHECK
================================================================ */

if (
    !isset($_SESSION['user_id']) ||
    ($_SESSION['role'] ?? '') !== 'admin'
) {

    header("Location: ../login.php");
    exit;
}


/* ================================================================
   GET ADMIN
================================================================ */

$adminId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT id, full_name, email
    FROM users
    WHERE id = ?
    AND role = 'admin'
    LIMIT 1
");

$stmt->execute([$adminId]);

$admin = $stmt->fetch();

if (!$admin) {

    session_destroy();

    header("Location: ../login.php");
    exit;
}


/* ================================================================
   GET STUDENT ID
================================================================ */

$studentId = isset($_GET['id'])
    ? (int) $_GET['id']
    : 0;

if ($studentId <= 0) {

    header("Location: students.php");
    exit;
}


/* ================================================================
   GET STUDENT
================================================================ */

$stmt = $pdo->prepare("
    SELECT
        id,
        full_name,
        email,
        student_number,
        status,
        created_at

    FROM users

    WHERE id = ?
    AND role = 'student'

    LIMIT 1
");

$stmt->execute([$studentId]);

$student = $stmt->fetch();

if (!$student) {

    die("Student account not found.");
}


/* ================================================================
   GET STUDENT EXAM STATISTICS
================================================================ */

$stmt = $pdo->prepare("
    SELECT

        COUNT(*) AS completed_exams,

        COALESCE(
            AVG(percentage),
            0
        ) AS average_score,

        COALESCE(
            MAX(percentage),
            0
        ) AS highest_score,

        COALESCE(
            MIN(percentage),
            0
        ) AS lowest_score

    FROM exam_attempts

    WHERE student_id = ?

    AND status IN (
        'submitted',
        'auto_submitted'
    )
");

$stmt->execute([$studentId]);

$statistics = $stmt->fetch();


/* ================================================================
   GET PASSED EXAMS
================================================================ */

$stmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM exam_attempts ea

    INNER JOIN exams e
        ON e.id = ea.exam_id

    WHERE ea.student_id = ?

    AND ea.status IN (
        'submitted',
        'auto_submitted'
    )

    AND ea.percentage >= e.pass_mark
");

$stmt->execute([$studentId]);

$passedExams = (int) $stmt->fetchColumn();


/* ================================================================
   GET FAILED EXAMS
================================================================ */

$stmt = $pdo->prepare("
    SELECT COUNT(*)

    FROM exam_attempts ea

    INNER JOIN exams e
        ON e.id = ea.exam_id

    WHERE ea.student_id = ?

    AND ea.status IN (
        'submitted',
        'auto_submitted'
    )

    AND ea.percentage < e.pass_mark
");

$stmt->execute([$studentId]);

$failedExams = (int) $stmt->fetchColumn();


/* ================================================================
   GET EXAM HISTORY
================================================================ */

$stmt = $pdo->prepare("
    SELECT

        ea.id AS attempt_id,

        ea.score,

        ea.percentage,

        ea.started_at,

        ea.submitted_at,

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

    AND ea.status IN (
        'submitted',
        'auto_submitted'
    )

    ORDER BY ea.submitted_at DESC
");

$stmt->execute([$studentId]);

$examHistory = $stmt->fetchAll();


/* ================================================================
   HELPERS
================================================================ */

function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}


function initials($name)
{
    $words = preg_split(
        '/\s+/',
        trim($name)
    );

    $initials = '';

    foreach ($words as $word) {

        if ($word !== '') {

            $initials .= strtoupper(
                substr($word, 0, 1)
            );
        }

        if (strlen($initials) >= 2) {
            break;
        }
    }

    return $initials ?: 'S';
}


$completedExams =
    (int)$statistics['completed_exams'];

$averageScore =
    (float)$statistics['average_score'];

$highestScore =
    (float)$statistics['highest_score'];

$lowestScore =
    (float)$statistics['lowest_score'];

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
Student Details | ExamPortal
</title>


<style>

/* ================================================================
   RESET
================================================================ */

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {

    font-family:
        Arial,
        Helvetica,
        sans-serif;

    background: #080d12;

    color: #ffffff;
}


/* ================================================================
   SIDEBAR
================================================================ */

.sidebar {

    position: fixed;

    left: 0;
    top: 0;
    bottom: 0;

    width: 230px;

    background: #07111f;

    border-right: 1px solid #29394a;

    display: flex;

    flex-direction: column;

    z-index: 100;
}


.logo-area {

    height: 95px;

    display: flex;

    align-items: center;

    padding: 20px;

    border-bottom: 1px solid #29394a;
}


.logo-icon {

    width: 42px;
    height: 42px;

    border-radius: 12px;

    background: linear-gradient(
        135deg,
        #4934d4,
        #2e64dd
    );

    display: flex;

    align-items: center;

    justify-content: center;

    margin-right: 12px;

    font-size: 20px;
}


.logo-title {

    font-size: 18px;

    font-weight: bold;
}


.logo-subtitle {

    color: #94a3b8;

    font-size: 11px;

    margin-top: 3px;
}


.menu {

    padding: 20px 12px;

    flex: 1;
}


.menu-heading {

    color: #7f91a6;

    font-size: 10px;

    font-weight: bold;

    letter-spacing: 1px;

    margin: 15px 10px 8px;
}


.menu a {

    display: flex;

    align-items: center;

    gap: 12px;

    color: #ffffff;

    text-decoration: none;

    padding: 12px 14px;

    border-radius: 7px;

    margin-bottom: 4px;

    font-size: 14px;

    transition: .2s;
}


.menu a:hover {

    background: #152237;
}


.menu a.active {

    background: linear-gradient(
        90deg,
        #4230d4,
        #3421c6
    );
}


.menu-icon {

    width: 18px;

    color: #75baff;

    text-align: center;
}


.logout {

    border-top: 1px solid #29394a;

    padding: 16px;
}


.logout a {

    color: white;

    text-decoration: none;

    display: block;

    padding: 10px;

    border-radius: 6px;
}


.logout a:hover {

    background: #182333;
}


/* ================================================================
   MAIN
================================================================ */

.main {

    margin-left: 230px;

    min-height: 100vh;
}


.topbar {

    height: 82px;

    border-bottom: 1px solid #29394a;

    display: flex;

    align-items: center;

    justify-content: space-between;

    padding: 0 32px;

    background: #0c131b;
}


.topbar h1 {

    font-size: 21px;
}


.topbar p {

    font-size: 12px;

    color: #b4bdc8;

    margin-top: 5px;
}


.admin {

    display: flex;

    align-items: center;

    gap: 12px;
}


.admin-avatar {

    width: 40px;
    height: 40px;

    border-radius: 50%;

    background: #3428d4;

    display: flex;

    align-items: center;

    justify-content: center;

    font-weight: bold;
}


.admin-name {

    font-size: 13px;

    font-weight: bold;
}


.admin-role {

    color: #9ca9b8;

    font-size: 10px;

    margin-top: 3px;
}


/* ================================================================
   CONTENT
================================================================ */

.content {

    width: calc(100% - 60px);

    max-width: 1300px;

    margin: 0 auto;

    padding: 32px 0 60px;
}


.back-button {

    display: inline-block;

    color: #84baff;

    text-decoration: none;

    margin-bottom: 20px;

    font-size: 13px;
}


.back-button:hover {

    color: white;
}


.page-heading {

    margin-bottom: 22px;
}


.page-heading h2 {

    font-size: 24px;

    margin-bottom: 6px;
}


.page-heading p {

    color: #a8b2bf;

    font-size: 13px;
}


/* ================================================================
   PROFILE HERO
================================================================ */

.profile-hero {

    background: linear-gradient(
        110deg,
        #4231cf,
        #2161d4
    );

    border-radius: 14px;

    padding: 28px;

    display: flex;

    justify-content: space-between;

    align-items: center;

    margin-bottom: 22px;
}


.profile-main {

    display: flex;

    align-items: center;

    gap: 18px;
}


.profile-avatar {

    width: 72px;

    height: 72px;

    border-radius: 50%;

    background: rgba(
        10,
        20,
        80,
        .45
    );

    border: 2px solid
        rgba(255,255,255,.25);

    display: flex;

    align-items: center;

    justify-content: center;

    font-size: 23px;

    font-weight: bold;
}


.profile-name {

    font-size: 24px;

    font-weight: bold;

    margin-bottom: 7px;
}


.profile-email {

    font-size: 13px;

    color: #e1eaff;

    margin-bottom: 5px;
}


.profile-number {

    font-size: 12px;

    color: #d0e1ff;
}


.status-badge {

    padding: 8px 14px;

    border-radius: 20px;

    font-size: 11px;

    font-weight: bold;
}


.status-active {

    background: #05633f;

    color: #45eda5;
}


.status-inactive {

    background: #681a23;

    color: #ff7777;
}


/* ================================================================
   STATS
================================================================ */

.stats {

    display: grid;

    grid-template-columns:
        repeat(4, 1fr);

    gap: 15px;

    margin-bottom: 22px;
}


.stat-card {

    background: #0e151d;

    border: 1px solid #314151;

    border-radius: 10px;

    padding: 19px;
}


.stat-title {

    color: #aeb8c3;

    font-size: 11px;

    margin-bottom: 8px;
}


.stat-value {

    font-size: 24px;

    font-weight: bold;
}


.green-text {
    color: #29dc8c;
}

.red-text {
    color: #ff5858;
}

.blue-text {
    color: #54a8ff;
}


/* ================================================================
   GRID
================================================================ */

.details-grid {

    display: grid;

    grid-template-columns:
        1fr 1fr;

    gap: 18px;

    margin-bottom: 22px;
}


/* ================================================================
   CARDS
================================================================ */

.card {

    background: #0e151d;

    border: 1px solid #314151;

    border-radius: 11px;

    overflow: hidden;
}


.card-header {

    padding: 17px 19px;

    border-bottom:
        1px solid #314151;
}


.card-header h3 {

    font-size: 15px;

    margin-bottom: 5px;
}


.card-header p {

    color: #9ca8b6;

    font-size: 11px;
}


.card-body {

    padding: 20px;
}


/* ================================================================
   INFORMATION ROWS
================================================================ */

.info-row {

    display: flex;

    justify-content: space-between;

    gap: 20px;

    padding: 13px 0;

    border-bottom:
        1px solid #273541;
}


.info-row:last-child {

    border-bottom: 0;
}


.info-label {

    color: #9daab8;

    font-size: 11px;
}


.info-value {

    font-size: 12px;

    font-weight: bold;

    text-align: right;
}


/* ================================================================
   PERFORMANCE
================================================================ */

.performance-bar {

    margin-top: 15px;
}


.progress {

    height: 8px;

    border-radius: 20px;

    overflow: hidden;

    background: #202b36;
}


.progress-fill {

    height: 100%;

    background: linear-gradient(
        90deg,
        #3d59ff,
        #37a2ff
    );

    border-radius: 20px;
}


/* ================================================================
   HISTORY
================================================================ */

.history-card {

    margin-top: 20px;
}


.table-wrap {

    overflow-x: auto;
}


table {

    width: 100%;

    border-collapse: collapse;
}


th {

    padding: 14px 16px;

    text-align: left;

    color: #9facba;

    font-size: 10px;

    letter-spacing: .5px;

    border-bottom:
        1px solid #314151;

    white-space: nowrap;
}


td {

    padding: 15px 16px;

    border-bottom:
        1px solid #263441;

    font-size: 12px;
}


tbody tr:last-child td {

    border-bottom: none;
}


tbody tr:hover {

    background: #111c27;
}


.subject-code {

    color: #4da5ff;

    font-weight: bold;

    font-size: 11px;
}


.small-text {

    color: #92a1b0;

    font-size: 10px;

    margin-top: 3px;
}


.result-badge {

    display: inline-block;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;
}


.passed {

    background: #075535;

    color: #2ae390;
}


.failed {

    background: #631820;

    color: #ff6565;
}


.view-result {

    background: #3b2bd3;

    color: white;

    text-decoration: none;

    padding: 7px 10px;

    border-radius: 6px;

    font-size: 10px;

    font-weight: bold;
}


.empty {

    text-align: center;

    padding: 45px;

    color: #8f9dab;
}


/* ================================================================
   RESPONSIVE
================================================================ */

@media(max-width: 1050px) {

    .stats {

        grid-template-columns:
            repeat(2,1fr);
    }

}


@media(max-width: 800px) {

    .sidebar {

        width: 70px;
    }

    .main {

        margin-left: 70px;
    }

    .logo-title,
    .logo-subtitle,
    .menu-heading,
    .menu a span:not(.menu-icon),
    .logout span {

        display: none;
    }

    .content {

        width:
            calc(100% - 30px);
    }

    .details-grid {

        grid-template-columns: 1fr;
    }

}


@media(max-width: 600px) {

    .stats {

        grid-template-columns: 1fr;
    }

    .profile-hero {

        flex-direction: column;

        align-items: flex-start;

        gap: 20px;
    }

}

</style>

</head>


<body>


<!-- ================================================================
     SIDEBAR
================================================================ -->

<aside class="sidebar">


<div class="logo-area">

<div class="logo-icon">
🎓
</div>

<div>

<div class="logo-title">
ExamPortal
</div>

<div class="logo-subtitle">
Administrator
</div>

</div>

</div>


<nav class="menu">


<div class="menu-heading">
OVERVIEW
</div>


<a href="dashboard.php">

<span class="menu-icon">
▣
</span>

<span>
Dashboard
</span>

</a>



<div class="menu-heading">
USER MANAGEMENT
</div>


<a
href="students.php"
class="active"
>

<span class="menu-icon">
♟
</span>

<span>
Students
</span>

</a>


<a href="teachers.php">

<span class="menu-icon">
▣
</span>

<span>
Teachers
</span>

</a>



<div class="menu-heading">
EXAM MANAGEMENT
</div>


<a href="subjects.php">

<span class="menu-icon">
▤
</span>

<span>
Subjects
</span>

</a>


<a href="exams.php">

<span class="menu-icon">
📝
</span>

<span>
Examinations
</span>

</a>


<a href="questions.php">

<span class="menu-icon">
?
</span>

<span>
Question Bank
</span>

</a>



<div class="menu-heading">
REPORTS
</div>


<a href="results.php">

<span class="menu-icon">
▥
</span>

<span>
Results
</span>

</a>


<a href="reports.php">

<span class="menu-icon">
⌁
</span>

<span>
Reports
</span>

</a>


</nav>


<div class="logout">

<a href="../logout.php">

↪ &nbsp;

<span>
Logout
</span>

</a>

</div>


</aside>



<!-- ================================================================
     MAIN
================================================================ -->

<main class="main">


<header class="topbar">


<div>

<h1>
Student Details
</h1>

<p>
View student profile and examination performance
</p>

</div>


<div class="admin">


<div class="admin-avatar">

<?= e(
    strtoupper(
        substr(
            $admin['full_name'],
            0,
            1
        )
    )
) ?>

</div>


<div>

<div class="admin-name">

<?= e($admin['full_name']) ?>

</div>

<div class="admin-role">

Administrator

</div>

</div>


</div>


</header>



<section class="content">


<a
href="students.php"
class="back-button"
>

← Back to Students

</a>


<div class="page-heading">

<h2>
Student Profile
</h2>

<p>
Account information and academic performance.
</p>

</div>



<!-- ================================================================
     PROFILE
================================================================ -->

<div class="profile-hero">


<div class="profile-main">


<div class="profile-avatar">

<?= e(
    initials(
        $student['full_name']
    )
) ?>

</div>


<div>


<div class="profile-name">

<?= e(
    $student['full_name']
) ?>

</div>


<div class="profile-email">

<?= e(
    $student['email']
) ?>

</div>


<div class="profile-number">

Student Number:
<strong>

<?= e(
    $student['student_number']
    ?: 'N/A'
) ?>

</strong>

</div>


</div>


</div>



<?php if (
    $student['status'] === 'active'
): ?>


<div
class="
status-badge
status-active
">

● Active Account

</div>


<?php else: ?>


<div
class="
status-badge
status-inactive
">

● Inactive Account

</div>


<?php endif; ?>


</div>



<!-- ================================================================
     STATISTICS
================================================================ -->

<div class="stats">


<div class="stat-card">

<div class="stat-title">

Completed Exams

</div>

<div class="stat-value blue-text">

<?= $completedExams ?>

</div>

</div>



<div class="stat-card">

<div class="stat-title">

Average Score

</div>

<div class="stat-value">

<?= number_format(
    $averageScore,
    1
) ?>%

</div>

</div>



<div class="stat-card">

<div class="stat-title">

Passed Exams

</div>

<div class="stat-value green-text">

<?= $passedExams ?>

</div>

</div>



<div class="stat-card">

<div class="stat-title">

Failed Exams

</div>

<div class="stat-value red-text">

<?= $failedExams ?>

</div>

</div>


</div>



<!-- ================================================================
     DETAILS
================================================================ -->

<div class="details-grid">


<div class="card">


<div class="card-header">

<h3>
👤 Personal Information
</h3>

<p>
Student account information
</p>

</div>


<div class="card-body">


<div class="info-row">

<div class="info-label">
Full Name
</div>

<div class="info-value">

<?= e(
    $student['full_name']
) ?>

</div>

</div>



<div class="info-row">

<div class="info-label">
Email Address
</div>

<div class="info-value">

<?= e(
    $student['email']
) ?>

</div>

</div>



<div class="info-row">

<div class="info-label">
Student Number
</div>

<div class="info-value">

<?= e(
    $student['student_number']
    ?: 'N/A'
) ?>

</div>

</div>



<div class="info-row">

<div class="info-label">
Account Status
</div>

<div class="info-value">

<?= e(
    ucfirst(
        $student['status']
    )
) ?>

</div>

</div>



<div class="info-row">

<div class="info-label">
Registered
</div>

<div class="info-value">

<?= date(
    'd M Y',
    strtotime(
        $student['created_at']
    )
) ?>

</div>

</div>


</div>

</div>



<!-- PERFORMANCE CARD -->

<div class="card">


<div class="card-header">

<h3>
📊 Performance Summary
</h3>

<p>
Student examination performance
</p>

</div>


<div class="card-body">


<div class="info-row">

<div class="info-label">
Average Score
</div>

<div class="info-value">

<?= number_format(
    $averageScore,
    1
) ?>%

</div>

</div>



<div class="info-row">

<div class="info-label">
Highest Score
</div>

<div class="info-value green-text">

<?= number_format(
    $highestScore,
    1
) ?>%

</div>

</div>



<div class="info-row">

<div class="info-label">
Lowest Score
</div>

<div class="info-value">

<?= number_format(
    $lowestScore,
    1
) ?>%

</div>

</div>



<div class="info-row">

<div class="info-label">
Passed Exams
</div>

<div class="info-value green-text">

<?= $passedExams ?>

</div>

</div>



<div class="info-row">

<div class="info-label">
Failed Exams
</div>

<div class="info-value red-text">

<?= $failedExams ?>

</div>

</div>



<div class="performance-bar">

<div
style="
display:flex;
justify-content:space-between;
margin-bottom:8px;
font-size:11px;
"
>

<span>
Overall Performance
</span>

<strong>

<?= number_format(
    $averageScore,
    1
) ?>%

</strong>

</div>


<div class="progress">

<div
class="progress-fill"
style="
width:
<?= min(
    100,
    max(
        0,
        $averageScore
    )
) ?>%;
"
>
</div>

</div>


</div>


</div>

</div>


</div>



<!-- ================================================================
     EXAM HISTORY
================================================================ -->

<div class="card history-card">


<div class="card-header">

<h3>
Examination History
</h3>

<p>

<?= count($examHistory) ?>

completed

<?= count($examHistory) === 1
    ? 'examination'
    : 'examinations'
?>

</p>

</div>



<?php if ($examHistory): ?>


<div class="table-wrap">


<table>


<thead>

<tr>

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


<?php foreach (
    $examHistory as $exam
): ?>


<?php

$passed =
    (float)$exam['percentage']
    >=
    (float)$exam['pass_mark'];

?>


<tr>


<td>

<strong>

<?= e(
    $exam['exam_title']
) ?>

</strong>

</td>



<td>


<div class="subject-code">

<?= e(
    $exam['subject_code']
) ?>

</div>


<div class="small-text">

<?= e(
    $exam['subject_name']
) ?>

</div>


</td>



<td>

<strong>

<?= number_format(
    (float)$exam['score'],
    2
) ?>

/

<?= number_format(
    (float)$exam['total_marks'],
    2
) ?>

</strong>

</td>



<td>

<strong
class="
<?= $passed
    ? 'green-text'
    : 'red-text'
?>
"
>

<?= number_format(
    (float)$exam['percentage'],
    2
) ?>%

</strong>

</td>



<td>

<?= number_format(
    (float)$exam['pass_mark'],
    0
) ?>%

</td>



<td>


<?php if ($passed): ?>


<span
class="
result-badge
passed
"
>

✓ Passed

</span>


<?php else: ?>


<span
class="
result-badge
failed
"
>

× Failed

</span>


<?php endif; ?>


</td>



<td>

<?php

if (
    !empty(
        $exam['submitted_at']
    )
) {

    echo date(
        'd M Y, H:i',
        strtotime(
            $exam['submitted_at']
        )
    );

} else {

    echo 'N/A';
}

?>

</td>



<td>


<a
href="result_view.php?attempt_id=<?= (int)$exam['attempt_id'] ?>"
class="view-result"
>

View Result

</a>


</td>


</tr>


<?php endforeach; ?>


</tbody>


</table>


</div>


<?php else: ?>


<div class="empty">

<h3>
No Examination Results
</h3>

<br>

<p>
This student has not completed any examinations yet.
</p>

</div>


<?php endif; ?>


</div>


</section>


</main>


</body>

</html>