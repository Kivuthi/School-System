<?php
session_start();

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
*/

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


/*
|--------------------------------------------------------------------------
| ADMIN LOGIN CHECK
|--------------------------------------------------------------------------
*/

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header("Location: ../login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| ADMIN INFORMATION
|--------------------------------------------------------------------------
*/

$adminId = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT id, full_name, email
    FROM users
    WHERE id = ? AND role = 'admin'
    LIMIT 1
");

$stmt->execute([$adminId]);
$admin = $stmt->fetch();

if (!$admin) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| CHANGE STUDENT STATUS
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['student_id'], $_POST['action'])
) {

    $studentId = (int) $_POST['student_id'];
    $action = $_POST['action'];

    if ($action === 'activate') {

        $stmt = $pdo->prepare("
            UPDATE users
            SET status = 'active'
            WHERE id = ?
            AND role = 'student'
        ");

        $stmt->execute([$studentId]);

        $_SESSION['success_message'] = "Student account activated successfully.";

    } elseif ($action === 'deactivate') {

        $stmt = $pdo->prepare("
            UPDATE users
            SET status = 'inactive'
            WHERE id = ?
            AND role = 'student'
        ");

        $stmt->execute([$studentId]);

        $_SESSION['success_message'] = "Student account deactivated successfully.";

    } elseif ($action === 'reset_password') {
        $newPassword = trim($_POST['new_password'] ?? '');

        if (strlen($newPassword) < 8) {
            $_SESSION['error_message'] = "Password must contain at least 8 characters.";
        } else {
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ? AND role = 'student'
            ");
            $stmt->execute([$passwordHash, $studentId]);
            $_SESSION['success_message'] = "Student password reset successfully.";
        }
    }

    header("Location: students.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| SEARCH
|--------------------------------------------------------------------------
*/

$search = trim($_GET['search'] ?? '');


/*
|--------------------------------------------------------------------------
| STUDENT STATISTICS
|--------------------------------------------------------------------------
*/

$totalStudents = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
")->fetchColumn();


$activeStudents = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
    AND status = 'active'
")->fetchColumn();


$inactiveStudents = (int) $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
    AND status <> 'active'
")->fetchColumn();


/*
|--------------------------------------------------------------------------
| COMPLETED EXAMS BY ALL STUDENTS
|--------------------------------------------------------------------------
*/

$completedExams = (int) $pdo->query("
    SELECT COUNT(*)
    FROM exam_attempts
    WHERE status IN ('submitted', 'auto_submitted')
")->fetchColumn();


/*
|--------------------------------------------------------------------------
| GET STUDENTS
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        u.id,
        u.full_name,
        u.email,
        u.student_number,
        u.status,
        u.created_at,

        COUNT(
            CASE
                WHEN ea.status IN ('submitted','auto_submitted')
                THEN 1
            END
        ) AS exams_completed,

        COALESCE(
            AVG(
                CASE
                    WHEN ea.status IN ('submitted','auto_submitted')
                    THEN ea.percentage
                END
            ),
            0
        ) AS average_score

    FROM users u

    LEFT JOIN exam_attempts ea
        ON ea.student_id = u.id

    WHERE u.role = 'student'
";


$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            u.full_name LIKE ?
            OR u.email LIKE ?
            OR u.student_number LIKE ?
        )
    ";

    $searchTerm = '%' . $search . '%';

    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
}


$sql .= "
    GROUP BY
        u.id,
        u.full_name,
        u.email,
        u.student_number,
        u.status,
        u.created_at

    ORDER BY u.created_at DESC
";


$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$students = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| SUCCESS MESSAGE
|--------------------------------------------------------------------------
*/

$successMessage = $_SESSION['success_message'] ?? '';
$errorMessage = $_SESSION['error_message'] ?? '';

unset($_SESSION['success_message'], $_SESSION['error_message']);


/*
|--------------------------------------------------------------------------
| HELPER
|--------------------------------------------------------------------------
*/

function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}


function initials($name)
{
    $words = preg_split('/\s+/', trim($name));

    $initials = '';

    foreach ($words as $word) {
        if ($word !== '') {
            $initials .= strtoupper(substr($word, 0, 1));
        }

        if (strlen($initials) >= 2) {
            break;
        }
    }

    return $initials ?: 'S';
}

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Students | ExamPortal</title>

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
    font-family: Arial, Helvetica, sans-serif;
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
   MAIN AREA
================================================================ */

.main {

    margin-left: 230px;

    min-height: 100vh;
}


.topbar {

    height: 82px;

    border-bottom: 1px solid #29394a;

    display: flex;

    justify-content: space-between;
    align-items: center;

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

    display: flex;
    align-items: center;
    justify-content: center;

    background: #3428d4;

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
   HERO
================================================================ */

.hero {

    background: linear-gradient(
        110deg,
        #4231cf,
        #2161d4
    );

    border-radius: 14px;

    padding: 30px;

    margin-bottom: 22px;

    display: flex;

    align-items: center;
    justify-content: space-between;
}


.hero-small {

    color: #b9d8ff;

    font-size: 11px;

    font-weight: bold;

    margin-bottom: 8px;
}


.hero h2 {

    font-size: 25px;

    margin-bottom: 7px;
}


.hero p {

    color: #dce9ff;

    font-size: 13px;
}


.hero-icon {

    font-size: 50px;

    opacity: .25;
}


/* ================================================================
   STATS
================================================================ */

.stats {

    display: grid;

    grid-template-columns: repeat(4, 1fr);

    gap: 15px;

    margin-bottom: 22px;
}


.stat-card {

    border: 1px solid #314151;

    border-radius: 10px;

    background: #0e151d;

    padding: 18px;

    display: flex;

    align-items: center;

    gap: 14px;
}


.stat-icon {

    width: 46px;
    height: 46px;

    border-radius: 9px;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 20px;
}


.blue {
    background: #153d78;
}

.green {
    background: #005839;
    color: #27df8a;
}

.red {
    background: #64171e;
    color: #ff5353;
}

.orange {
    background: #623800;
    color: #ffac32;
}


.stat-label {

    color: #aeb7c2;

    font-size: 11px;
}


.stat-number {

    font-size: 23px;

    font-weight: bold;

    margin-top: 4px;
}


/* ================================================================
   TABLE CARD
================================================================ */

.card {

    border: 1px solid #314151;

    background: #0e151d;

    border-radius: 11px;

    overflow: hidden;
}


.card-header {

    padding: 18px;

    border-bottom: 1px solid #314151;

    display: flex;

    align-items: center;
    justify-content: space-between;

    gap: 15px;
}


.card-header h3 {

    font-size: 16px;

    margin-bottom: 4px;
}


.card-header p {

    color: #9eabb8;

    font-size: 11px;
}


/* ================================================================
   SEARCH
================================================================ */

.search-form {

    display: flex;

    gap: 8px;
}


.search-form input {

    width: 260px;

    background: #0a1017;

    border: 1px solid #405062;

    border-radius: 7px;

    padding: 10px 12px;

    color: white;

    outline: none;
}


.search-form input:focus {

    border-color: #4169ff;
}


.search-button {

    border: 0;

    border-radius: 7px;

    padding: 10px 15px;

    background: #3b2bd3;

    color: white;

    cursor: pointer;
}


.clear-button {

    display: inline-flex;

    align-items: center;

    text-decoration: none;

    border: 1px solid #3b4b5c;

    border-radius: 7px;

    padding: 9px 13px;

    color: #d5dce5;

    font-size: 12px;
}


/* ================================================================
   MESSAGE
================================================================ */

.success {

    background: rgba(16, 185, 129, .12);

    border: 1px solid #087c59;

    color: #39dc9b;

    padding: 12px 15px;

    border-radius: 8px;

    margin-bottom: 18px;

    font-size: 13px;
}


/* ================================================================
   TABLE
================================================================ */

.table-wrap {

    overflow-x: auto;
}


table {

    width: 100%;

    border-collapse: collapse;
}


th {

    padding: 14px 15px;

    text-align: left;

    font-size: 10px;

    color: #a8b5c2;

    letter-spacing: .5px;

    border-bottom: 1px solid #314151;

    white-space: nowrap;
}


td {

    padding: 15px;

    font-size: 12px;

    border-bottom: 1px solid #263441;

    vertical-align: middle;
}


tbody tr:last-child td {

    border-bottom: none;
}


tbody tr:hover {

    background: #111c27;
}


/* ================================================================
   STUDENT
================================================================ */

.student-info {

    display: flex;

    align-items: center;

    gap: 10px;
}


.student-avatar {

    width: 36px;
    height: 36px;

    border-radius: 50%;

    background: #243e80;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 12px;

    font-weight: bold;
}


.student-name {

    font-weight: bold;

    margin-bottom: 4px;
}


.student-email {

    color: #8fa1b5;

    font-size: 10px;
}


.student-number {

    color: #55a6ff;

    font-weight: bold;
}


/* ================================================================
   STATUS
================================================================ */

.badge {

    display: inline-block;

    padding: 5px 9px;

    border-radius: 20px;

    font-size: 10px;

    font-weight: bold;
}


.active-badge {

    background: #075535;

    color: #25dc89;
}


.inactive-badge {

    background: #64171e;

    color: #ff6666;
}


/* ================================================================
   SCORE
================================================================ */

.score {

    font-weight: bold;
}


.score-good {

    color: #36db8d;
}


.score-low {

    color: #ff6565;
}


/* ================================================================
   BUTTONS
================================================================ */

.actions {

    display: flex;

    gap: 6px;

    align-items: center;

    white-space: nowrap;
}


.action-form {

    display: inline;
}


.btn {

    border: 0;

    border-radius: 6px;

    padding: 7px 10px;

    font-size: 10px;

    font-weight: bold;

    cursor: pointer;

    text-decoration: none;

    display: inline-block;
}


.btn-view {

    background: #392bd2;

    color: white;
}


.btn-disable {

    background: #5c1820;

    color: #ff7474;
}


.btn-enable {

    background: #075535;

    color: #37e59a;
}

.btn-reset {
    background: #173f73;
    color: #8bc5ff;
}

.error {
    background: rgba(239, 68, 68, .12);
    border: 1px solid #8f2525;
    color: #ff7b7b;
    padding: 12px 15px;
    border-radius: 8px;
    margin-bottom: 18px;
    font-size: 13px;
}


/* ================================================================
   EMPTY
================================================================ */

.empty {

    padding: 50px;

    text-align: center;

    color: #8d9bab;
}


.empty-icon {

    font-size: 40px;

    margin-bottom: 12px;
}


/* ================================================================
   RESPONSIVE
================================================================ */

@media(max-width: 1050px) {

    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

}


@media(max-width: 760px) {

    .sidebar {

        width: 70px;
    }

    .logo-title,
    .logo-subtitle,
    .menu-heading,
    .menu a span:not(.menu-icon),
    .logout span {

        display: none;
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

    .topbar {

        padding: 0 15px;
    }

    .admin-name,
    .admin-role {

        display: none;
    }

    .card-header {

        flex-direction: column;

        align-items: flex-start;
    }

    .search-form {

        width: 100%;
    }

    .search-form input {

        width: 100%;
    }

}

</style>

</head>


<body>


<!-- ============================================================
     SIDEBAR
============================================================ -->

<aside class="sidebar">


<div class="logo-area">

    <div class="logo-icon">🎓</div>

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

    <span class="menu-icon">▣</span>

    <span>Dashboard</span>

</a>


<div class="menu-heading">
USER MANAGEMENT
</div>


<a href="students.php" class="active">

    <span class="menu-icon">♟</span>

    <span>Students</span>

</a>


<a href="teachers.php">

    <span class="menu-icon">▣</span>

    <span>Teachers</span>

</a>


<div class="menu-heading">
EXAM MANAGEMENT
</div>


<a href="subjects.php">

    <span class="menu-icon">▤</span>

    <span>Subjects</span>

</a>


<a href="exams.php">

    <span class="menu-icon">📝</span>

    <span>Examinations</span>

</a>


<a href="questions.php">

    <span class="menu-icon">?</span>

    <span>Question Bank</span>

</a>


<div class="menu-heading">
REPORTS
</div>


<a href="results.php">

    <span class="menu-icon">▥</span>

    <span>Results</span>

</a>


<a href="reports.php">

    <span class="menu-icon">⌁</span>

    <span>Reports</span>

</a>


</nav>


<div class="logout">

<a href="../logout.php">

    ↪ &nbsp;

    <span>Logout</span>

</a>

</div>


</aside>



<!-- ============================================================
     MAIN
============================================================ -->

<main class="main">


<header class="topbar">


<div>

<h1>Students</h1>

<p>Manage registered student accounts</p>

</div>


<div class="admin">


<div class="admin-avatar">

<?= e(strtoupper(substr($admin['full_name'], 0, 1))) ?>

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


<div class="page-heading">

<h2>Student Management</h2>

<p>
View and manage students registered on ExamPortal.
</p>

</div>



<!-- HERO -->

<div class="hero">

<div>

<div class="hero-small">
USER MANAGEMENT
</div>

<h2>
Registered Students
</h2>

<p>
Manage student accounts and monitor examination activity.
</p>

</div>


<div class="hero-icon">
👥
</div>

</div>



<?php if ($successMessage): ?>

<div class="success">

✓ <?= e($successMessage) ?>

</div>

<?php endif; ?>

<?php if ($errorMessage): ?>
<div class="error">✕ <?= e($errorMessage) ?></div>
<?php endif; ?>



<!-- STATISTICS -->

<div class="stats">


<div class="stat-card">

<div class="stat-icon blue">
👤
</div>

<div>

<div class="stat-label">
Total Students
</div>

<div class="stat-number">

<?= $totalStudents ?>

</div>

</div>

</div>



<div class="stat-card">

<div class="stat-icon green">
✓
</div>

<div>

<div class="stat-label">
Active Students
</div>

<div class="stat-number">

<?= $activeStudents ?>

</div>

</div>

</div>



<div class="stat-card">

<div class="stat-icon red">
×
</div>

<div>

<div class="stat-label">
Inactive Students
</div>

<div class="stat-number">

<?= $inactiveStudents ?>

</div>

</div>

</div>



<div class="stat-card">

<div class="stat-icon orange">
📝
</div>

<div>

<div class="stat-label">
Completed Exams
</div>

<div class="stat-number">

<?= $completedExams ?>

</div>

</div>

</div>


</div>



<!-- STUDENT TABLE -->

<div class="card">


<div class="card-header">


<div>

<h3>Registered Students</h3>

<p>

<?= count($students) ?>

<?= count($students) === 1 ? 'student' : 'students' ?>

<?= $search !== '' ? ' found' : ' registered' ?>

</p>

</div>



<form
    method="GET"
    action="students.php"
    class="search-form"
>

<input
    type="text"
    name="search"
    placeholder="Search students..."
    value="<?= e($search) ?>"
>

<button
    type="submit"
    class="search-button"
>
Search
</button>


<?php if ($search !== ''): ?>

<a
    href="students.php"
    class="clear-button"
>
Clear
</a>

<?php endif; ?>


</form>


</div>



<?php if ($students): ?>


<div class="table-wrap">


<table>


<thead>

<tr>

<th>STUDENT</th>

<th>STUDENT NUMBER</th>

<th>EXAMS COMPLETED</th>

<th>AVERAGE SCORE</th>

<th>STATUS</th>

<th>REGISTERED</th>

<th>ACTION</th>

</tr>

</thead>



<tbody>


<?php foreach ($students as $student): ?>


<?php

$average = (float) $student['average_score'];

?>


<tr>


<td>


<div class="student-info">


<div class="student-avatar">

<?= e(initials($student['full_name'])) ?>

</div>


<div>

<div class="student-name">

<?= e($student['full_name']) ?>

</div>


<div class="student-email">

<?= e($student['email']) ?>

</div>

</div>


</div>


</td>



<td>

<span class="student-number">

<?= e($student['student_number'] ?: 'N/A') ?>

</span>

</td>



<td>

<strong>

<?= (int)$student['exams_completed'] ?>

</strong>

</td>



<td>


<?php if ((int)$student['exams_completed'] > 0): ?>


<span class="
score
<?= $average >= 50 ? 'score-good' : 'score-low' ?>
">

<?= number_format($average, 1) ?>%

</span>


<?php else: ?>


<span style="color:#8391a0;">

No results

</span>


<?php endif; ?>


</td>



<td>


<?php if ($student['status'] === 'active'): ?>


<span class="badge active-badge">

● Active

</span>


<?php else: ?>


<span class="badge inactive-badge">

● Inactive

</span>


<?php endif; ?>


</td>



<td>

<?= date(
    'd M Y',
    strtotime($student['created_at'])
) ?>

</td>



<td>


<div class="actions">


<a
href="student_view.php?id=<?= (int)$student['id'] ?>"
class="btn btn-view"
>

View

</a>

<form method="POST" class="action-form"
onsubmit="var p=prompt('Enter a new password (minimum 8 characters):'); if(p===null)return false; if(p.length<8){alert('Password must contain at least 8 characters.');return false;} this.new_password.value=p; return confirm('Reset this student password?');">
<input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
<input type="hidden" name="action" value="reset_password">
<input type="hidden" name="new_password" value="">
<button type="submit" class="btn btn-reset">Reset Password</button>
</form>



<?php if ($student['status'] === 'active'): ?>


<form
method="POST"
class="action-form"
onsubmit="return confirm('Deactivate this student account?');"
>


<input
type="hidden"
name="student_id"
value="<?= (int)$student['id'] ?>"
>


<input
type="hidden"
name="action"
value="deactivate"
>


<button
type="submit"
class="btn btn-disable"
>

Deactivate

</button>


</form>


<?php else: ?>


<form
method="POST"
class="action-form"
onsubmit="return confirm('Activate this student account?');"
>


<input
type="hidden"
name="student_id"
value="<?= (int)$student['id'] ?>"
>


<input
type="hidden"
name="action"
value="activate"
>


<button
type="submit"
class="btn btn-enable"
>

Activate

</button>


</form>


<?php endif; ?>


</div>


</td>


</tr>


<?php endforeach; ?>


</tbody>


</table>


</div>


<?php else: ?>


<div class="empty">

<div class="empty-icon">
👥
</div>

<h3>No Students Found</h3>

<br>

<p>

<?php if ($search !== ''): ?>

No students matched
"<strong><?= e($search) ?></strong>".

<?php else: ?>

No student accounts have been registered yet.

<?php endif; ?>

</p>

</div>


<?php endif; ?>


</div>


</section>


</main>


</body>

</html>