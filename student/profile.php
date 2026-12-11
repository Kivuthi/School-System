<?php
session_start();

/*
|--------------------------------------------------------------------------
| DATABASE CONNECTION
|--------------------------------------------------------------------------
| Change these values only if your MySQL configuration is different.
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
    die("Database connection failed.");
}

/*
|--------------------------------------------------------------------------
| CHECK LOGIN
|--------------------------------------------------------------------------
*/
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

/*
|--------------------------------------------------------------------------
| LOAD STUDENT
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT 
        id,
        full_name,
        email,
        student_number,
        role,
        status,
        created_at
    FROM users
    WHERE id = ?
    LIMIT 1
");

$stmt->execute([$user_id]);
$student = $stmt->fetch();

if (!$student) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| MAKE SURE THIS IS A STUDENT ACCOUNT
|--------------------------------------------------------------------------
*/
if ($student['role'] !== 'student') {
    header("Location: ../login.php");
    exit;
}

$success = '';
$error = '';

/*
|--------------------------------------------------------------------------
| UPDATE PROFILE
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {

    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');

    if ($full_name === '' || $email === '') {

        $error = "Full name and email address are required.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        /*
        | Check whether another account already uses this email.
        */
        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            AND id != ?
            LIMIT 1
        ");

        $check->execute([$email, $user_id]);

        if ($check->fetch()) {

            $error = "That email address is already being used by another account.";

        } else {

            $update = $pdo->prepare("
                UPDATE users
                SET full_name = ?, email = ?
                WHERE id = ?
            ");

            $update->execute([
                $full_name,
                $email,
                $user_id
            ]);

            /*
            | Update session name if your other pages use it.
            */
            $_SESSION['full_name'] = $full_name;

            $success = "Profile updated successfully.";

            /*
            | Reload latest information.
            */
            $stmt->execute([$user_id]);
            $student = $stmt->fetch();
        }
    }
}

/*
|--------------------------------------------------------------------------
| CHANGE PASSWORD
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {

    $current_password = $_POST['current_password'] ?? '';
    $new_password = $_POST['new_password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if (
        $current_password === '' ||
        $new_password === '' ||
        $confirm_password === ''
    ) {

        $error = "Please complete all password fields.";

    } elseif (strlen($new_password) < 8) {

        $error = "Your new password must contain at least 8 characters.";

    } elseif ($new_password !== $confirm_password) {

        $error = "The new passwords do not match.";

    } else {

        /*
        | Retrieve current password hash.
        */
        $passwordStmt = $pdo->prepare("
            SELECT password
            FROM users
            WHERE id = ?
            LIMIT 1
        ");

        $passwordStmt->execute([$user_id]);

        $passwordData = $passwordStmt->fetch();

        if (!$passwordData) {

            $error = "Unable to verify your account.";

        } elseif (!password_verify($current_password, $passwordData['password'])) {

            $error = "Your current password is incorrect.";

        } else {

            $newHash = password_hash($new_password, PASSWORD_DEFAULT);

            $updatePassword = $pdo->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ?
            ");

            $updatePassword->execute([
                $newHash,
                $user_id
            ]);

            $success = "Password changed successfully.";
        }
    }
}

/*
|--------------------------------------------------------------------------
| HELPER FUNCTIONS
|--------------------------------------------------------------------------
*/
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$initial = strtoupper(substr($student['full_name'], 0, 1));

$createdDate = !empty($student['created_at'])
    ? date('d M Y', strtotime($student['created_at']))
    : 'N/A';

$accountStatus = ucfirst($student['status']);
$accountRole = ucfirst($student['role']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | ExamPortal</title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>

/* ============================================================
   GLOBAL
============================================================ */

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    background: #090e14;
    color: #ffffff;
}

a {
    text-decoration: none;
    color: inherit;
}

/* ============================================================
   SIDEBAR
============================================================ */

.sidebar {
    position: fixed;
    left: 0;
    top: 0;
    width: 250px;
    height: 100vh;

    background: #07101f;

    border-right: 1px solid #263446;

    display: flex;
    flex-direction: column;

    z-index: 100;
}

.logo-area {
    height: 105px;

    padding: 25px 22px;

    display: flex;
    align-items: center;
    gap: 13px;

    border-bottom: 1px solid #263446;
}

.logo-icon {
    width: 44px;
    height: 44px;

    border-radius: 12px;

    display: flex;
    align-items: center;
    justify-content: center;

    background: linear-gradient(
        135deg,
        #4f46e5,
        #312e81
    );

    color: white;

    font-size: 19px;
}

.logo-text h2 {
    font-size: 18px;
    margin-bottom: 4px;
}

.logo-text span {
    color: #aeb8c7;
    font-size: 12px;
}

/* ============================================================
   NAVIGATION
============================================================ */

.navigation {
    padding: 22px 12px;
}

.nav-link {
    height: 46px;

    padding: 0 16px;

    margin-bottom: 6px;

    display: flex;
    align-items: center;

    border-radius: 8px;

    color: #e5e7eb;

    font-size: 14px;

    transition: .2s;
}

.nav-link i {
    width: 28px;
    color: #8bc4ff;
}

.nav-link:hover {
    background: #141d2c;
}

.nav-link.active {
    background: linear-gradient(
        90deg,
        #3525c9,
        #4338ca
    );

    color: white;
}

.nav-link.active i {
    color: white;
}

/* ============================================================
   LOGOUT
============================================================ */

.logout-area {
    margin-top: auto;

    padding: 20px 14px;

    border-top: 1px solid #263446;
}

.logout-link {
    display: flex;
    align-items: center;

    gap: 15px;

    padding: 12px 15px;

    border-radius: 8px;

    color: white;
}

.logout-link:hover {
    background: #141d2c;
}

/* ============================================================
   MAIN
============================================================ */

.main {
    margin-left: 250px;
    min-height: 100vh;
}

/* ============================================================
   HEADER
============================================================ */

.top-header {
    height: 105px;

    border-bottom: 1px solid #263446;

    padding: 0 34px;

    display: flex;
    align-items: center;
    justify-content: space-between;

    background: #0d141c;
}

.header-title h1 {
    font-size: 22px;
    margin-bottom: 6px;
}

.header-title p {
    color: #c1a98e;
    font-size: 13px;
}

.user-area {
    display: flex;
    align-items: center;
    gap: 13px;
}

.avatar {
    width: 42px;
    height: 42px;

    border-radius: 50%;

    background: #3427c9;

    display: flex;
    align-items: center;
    justify-content: center;

    font-weight: bold;
}

.user-info strong {
    display: block;
    font-size: 13px;
}

.user-info span {
    color: #c1a98e;
    font-size: 11px;
}

/* ============================================================
   CONTENT
============================================================ */

.content {
    max-width: 1400px;

    margin: auto;

    padding: 32px 45px 70px;
}

.page-title {
    margin-bottom: 24px;
}

.page-title h2 {
    font-size: 24px;
    margin-bottom: 7px;
}

.page-title p {
    color: #b8a793;
    font-size: 13px;
}

/* ============================================================
   HERO
============================================================ */

.profile-hero {
    min-height: 155px;

    border-radius: 14px;

    background: linear-gradient(
        110deg,
        #4338ca,
        #1d55ce
    );

    padding: 28px 34px;

    display: flex;
    align-items: center;
    justify-content: space-between;

    margin-bottom: 24px;
}

.profile-hero-left {
    display: flex;
    align-items: center;
    gap: 22px;
}

.large-avatar {
    width: 88px;
    height: 88px;

    border-radius: 50%;

    background: rgba(5, 13, 40, .35);

    border: 3px solid rgba(255,255,255,.18);

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 34px;
    font-weight: bold;
}

.profile-hero h2 {
    font-size: 25px;
    margin-bottom: 7px;
}

.profile-hero p {
    color: #dbeafe;
    margin-bottom: 4px;
    font-size: 13px;
}

.status-badge {
    display: inline-flex;

    align-items: center;

    gap: 6px;

    background: rgba(0, 0, 0, .25);

    padding: 9px 14px;

    border-radius: 20px;

    font-size: 12px;
}

.status-dot {
    width: 8px;
    height: 8px;

    border-radius: 50%;

    background: #22c55e;
}

/* ============================================================
   ALERTS
============================================================ */

.alert {
    padding: 14px 17px;

    margin-bottom: 20px;

    border-radius: 8px;

    font-size: 13px;
}

.alert-success {
    background: #063e25;
    border: 1px solid #0b7541;
    color: #86efac;
}

.alert-error {
    background: #471313;
    border: 1px solid #7f1d1d;
    color: #fca5a5;
}

/* ============================================================
   GRID
============================================================ */

.profile-grid {
    display: grid;

    grid-template-columns:
        minmax(0, 1.4fr)
        minmax(300px, .8fr);

    gap: 20px;
}

/* ============================================================
   CARDS
============================================================ */

.card {
    background: #0d141a;

    border: 1px solid #334152;

    border-radius: 12px;

    overflow: hidden;

    margin-bottom: 20px;
}

.card-header {
    padding: 20px;

    border-bottom: 1px solid #334152;
}

.card-header h3 {
    font-size: 16px;
    margin-bottom: 5px;
}

.card-header p {
    color: #a99b8c;
    font-size: 12px;
}

.card-body {
    padding: 22px;
}

/* ============================================================
   FORM
============================================================ */

.form-row {
    display: grid;

    grid-template-columns: 1fr 1fr;

    gap: 17px;
}

.form-group {
    margin-bottom: 18px;
}

.form-group label {
    display: block;

    font-size: 12px;

    font-weight: bold;

    margin-bottom: 8px;

    color: #d8dee8;
}

.form-control {
    width: 100%;

    padding: 13px 14px;

    background: #080d12;

    color: white;

    border: 1px solid #364657;

    border-radius: 7px;

    outline: none;

    transition: .2s;
}

.form-control:focus {
    border-color: #3b82f6;

    box-shadow:
        0 0 0 3px rgba(59,130,246,.12);
}

.form-control:disabled {
    color: #7f8a99;

    cursor: not-allowed;

    background: #0b1015;
}

.field-help {
    margin-top: 6px;

    color: #748094;

    font-size: 11px;
}

/* ============================================================
   BUTTON
============================================================ */

.btn {
    border: none;

    padding: 12px 18px;

    border-radius: 7px;

    cursor: pointer;

    font-weight: bold;

    font-size: 13px;
}

.btn-primary {
    background: #3926d7;
    color: white;
}

.btn-primary:hover {
    background: #4937ed;
}

/* ============================================================
   ACCOUNT INFORMATION
============================================================ */

.account-item {
    padding: 15px 0;

    border-bottom: 1px solid #27323d;
}

.account-item:first-child {
    padding-top: 0;
}

.account-item:last-child {
    border-bottom: none;
}

.account-item span {
    display: block;

    color: #948a80;

    font-size: 11px;

    margin-bottom: 7px;
}

.account-item strong {
    font-size: 14px;
}

.active-text {
    color: #22c55e;
}

/* ============================================================
   SECURITY
============================================================ */

.security-icon {
    width: 48px;
    height: 48px;

    border-radius: 10px;

    background: #102a21;

    color: #22c55e;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 20px;

    margin-bottom: 16px;
}

.security-text {
    color: #9ba7b5;

    font-size: 12px;

    line-height: 1.7;
}

/* ============================================================
   RESPONSIVE
============================================================ */

@media(max-width: 1000px) {

    .profile-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 750px) {

    .sidebar {
        display: none;
    }

    .main {
        margin-left: 0;
    }

    .content {
        padding: 25px 18px;
    }

    .top-header {
        padding: 0 18px;
    }

    .form-row {
        grid-template-columns: 1fr;
    }

    .profile-hero {
        padding: 25px 20px;
    }

    .profile-hero-left {
        align-items: flex-start;
    }

    .large-avatar {
        width: 65px;
        height: 65px;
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

        <div class="logo-icon">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>

        <div class="logo-text">
            <h2>ExamPortal</h2>
            <span>Student Portal</span>
        </div>

    </div>

    <nav class="navigation">

        <a href="dashboard.php" class="nav-link">
            <i class="fa-solid fa-table-columns"></i>
            Dashboard
        </a>

        <a href="examinations.php" class="nav-link">
            <i class="fa-solid fa-file-pen"></i>
            Available Exams
        </a>

        <a href="history.php" class="nav-link">
            <i class="fa-solid fa-table-list"></i>
            My Results
        </a>

        <a href="performance.php" class="nav-link">
            <i class="fa-solid fa-chart-line"></i>
            Performance
        </a>

        <a href="profile.php" class="nav-link active">
            <i class="fa-solid fa-user"></i>
            My Profile
        </a>

    </nav>

    <div class="logout-area">

        <a href="../logout.php" class="logout-link">
            <i class="fa-solid fa-arrow-right-from-bracket"></i>
            Logout
        </a>

    </div>

</aside>


<!-- ============================================================
     MAIN
============================================================ -->

<main class="main">

    <!-- HEADER -->

    <header class="top-header">

        <div class="header-title">

            <h1>My Profile</h1>

            <p>
                Manage your personal information and account security
            </p>

        </div>

        <div class="user-area">

            <div class="avatar">
                <?= e($initial) ?>
            </div>

            <div class="user-info">

                <strong>
                    <?= e($student['full_name']) ?>
                </strong>

                <span>Student</span>

            </div>

        </div>

    </header>


    <!-- CONTENT -->

    <div class="content">

        <div class="page-title">

            <h2>Student Profile</h2>

            <p>
                View and manage your ExamPortal account.
            </p>

        </div>


        <!-- PROFILE HERO -->

        <section class="profile-hero">

            <div class="profile-hero-left">

                <div class="large-avatar">
                    <?= e($initial) ?>
                </div>

                <div>

                    <h2>
                        <?= e($student['full_name']) ?>
                    </h2>

                    <p>
                        <?= e($student['email']) ?>
                    </p>

                    <p>
                        Student Number:
                        <strong>
                            <?= e($student['student_number'] ?: 'Not assigned') ?>
                        </strong>
                    </p>

                </div>

            </div>

            <div class="status-badge">

                <span class="status-dot"></span>

                <?= e($accountStatus) ?> Account

            </div>

        </section>


        <!-- MESSAGES -->

        <?php if ($success): ?>

            <div class="alert alert-success">

                <i class="fa-solid fa-circle-check"></i>

                <?= e($success) ?>

            </div>

        <?php endif; ?>


        <?php if ($error): ?>

            <div class="alert alert-error">

                <i class="fa-solid fa-circle-exclamation"></i>

                <?= e($error) ?>

            </div>

        <?php endif; ?>


        <div class="profile-grid">


            <!-- ==================================================
                 LEFT COLUMN
            =================================================== -->

            <div>


                <!-- PERSONAL INFORMATION -->

                <section class="card">

                    <div class="card-header">

                        <h3>
                            <i class="fa-regular fa-user"></i>
                            Personal Information
                        </h3>

                        <p>
                            Update your name and email address.
                        </p>

                    </div>


                    <div class="card-body">

                        <form method="POST">

                            <div class="form-row">

                                <div class="form-group">

                                    <label>
                                        Full Name
                                    </label>

                                    <input
                                        type="text"
                                        name="full_name"
                                        class="form-control"
                                        value="<?= e($student['full_name']) ?>"
                                        required
                                    >

                                </div>


                                <div class="form-group">

                                    <label>
                                        Email Address
                                    </label>

                                    <input
                                        type="email"
                                        name="email"
                                        class="form-control"
                                        value="<?= e($student['email']) ?>"
                                        required
                                    >

                                </div>

                            </div>


                            <div class="form-group">

                                <label>
                                    Student Number
                                </label>

                                <input
                                    type="text"
                                    class="form-control"
                                    value="<?= e($student['student_number'] ?: 'Not assigned') ?>"
                                    disabled
                                >

                                <div class="field-help">
                                    Student numbers can only be changed by an administrator.
                                </div>

                            </div>


                            <button
                                type="submit"
                                name="update_profile"
                                class="btn btn-primary"
                            >

                                <i class="fa-solid fa-floppy-disk"></i>

                                Save Changes

                            </button>

                        </form>

                    </div>

                </section>


                <!-- CHANGE PASSWORD -->

                <section class="card">

                    <div class="card-header">

                        <h3>
                            <i class="fa-solid fa-lock"></i>
                            Change Password
                        </h3>

                        <p>
                            Update your account password securely.
                        </p>

                    </div>


                    <div class="card-body">

                        <form method="POST">

                            <div class="form-group">

                                <label>
                                    Current Password
                                </label>

                                <input
                                    type="password"
                                    name="current_password"
                                    class="form-control"
                                    autocomplete="current-password"
                                    required
                                >

                            </div>


                            <div class="form-row">

                                <div class="form-group">

                                    <label>
                                        New Password
                                    </label>

                                    <input
                                        type="password"
                                        name="new_password"
                                        class="form-control"
                                        minlength="8"
                                        autocomplete="new-password"
                                        required
                                    >

                                    <div class="field-help">
                                        Minimum 8 characters.
                                    </div>

                                </div>


                                <div class="form-group">

                                    <label>
                                        Confirm New Password
                                    </label>

                                    <input
                                        type="password"
                                        name="confirm_password"
                                        class="form-control"
                                        minlength="8"
                                        autocomplete="new-password"
                                        required
                                    >

                                </div>

                            </div>


                            <button
                                type="submit"
                                name="change_password"
                                class="btn btn-primary"
                            >

                                <i class="fa-solid fa-key"></i>

                                Change Password

                            </button>

                        </form>

                    </div>

                </section>

            </div>


            <!-- ==================================================
                 RIGHT COLUMN
            =================================================== -->

            <div>


                <!-- ACCOUNT DETAILS -->

                <section class="card">

                    <div class="card-header">

                        <h3>Account Information</h3>

                        <p>Your ExamPortal account details.</p>

                    </div>


                    <div class="card-body">


                        <div class="account-item">

                            <span>Student Number</span>

                            <strong>
                                <?= e($student['student_number'] ?: 'Not assigned') ?>
                            </strong>

                        </div>


                        <div class="account-item">

                            <span>Account Role</span>

                            <strong>
                                <?= e($accountRole) ?>
                            </strong>

                        </div>


                        <div class="account-item">

                            <span>Account Status</span>

                            <strong class="active-text">
                                <?= e($accountStatus) ?>
                            </strong>

                        </div>


                        <div class="account-item">

                            <span>Member Since</span>

                            <strong>
                                <?= e($createdDate) ?>
                            </strong>

                        </div>


                    </div>

                </section>


                <!-- SECURITY -->

                <section class="card">

                    <div class="card-header">

                        <h3>Account Security</h3>

                        <p>Protect your ExamPortal account.</p>

                    </div>


                    <div class="card-body">

                        <div class="security-icon">
                            <i class="fa-solid fa-shield-halved"></i>
                        </div>

                        <strong>
                            Keep your account secure
                        </strong>

                        <p class="security-text">

                            Never share your ExamPortal password
                            with another student.

                            <br><br>

                            Use a strong password that is different
                            from passwords used on your other
                            accounts.

                            <br><br>

                            Always log out when using a shared
                            computer.

                        </p>

                    </div>

                </section>


            </div>

        </div>

    </div>

</main>

</body>
</html>