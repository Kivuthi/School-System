<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| Protect Teacher Dashboard
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "teacher"
) {
    header("Location: ../login.php");
    exit;
}

$teacher_id   = $_SESSION["user_id"];
$teacher_name = $_SESSION["full_name"];
$teacher_email = $_SESSION["email"] ?? "";


/*
|--------------------------------------------------------------------------
| Total Students
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
      AND status = 'active'
");

$total_students = (int) $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Total Subjects
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM subjects
");

$total_subjects = (int) $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Total Examinations
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM exams
");

$total_exams = (int) $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Completed Examination Attempts
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exam_attempts ea
    INNER JOIN exams e ON e.id = ea.exam_id
    INNER JOIN users u ON u.id = ea.student_id
    INNER JOIN subjects s ON s.id = e.subject_id
    WHERE ea.status IN ('submitted', 'auto_submitted')
    AND e.created_by = ?
");
$stmt->execute([$teacher_id]);

$total_completed = (int) $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Recent Examinations
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        e.id,
        e.title,
        e.status,
        e.duration,
        s.subject_name

    FROM exams e

    INNER JOIN subjects s
        ON e.subject_id = s.id

    ORDER BY e.created_at DESC

    LIMIT 5
");

$recent_exams = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Recent Students
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        full_name,
        email,
        student_number,
        status

    FROM users

    WHERE role = 'student'

    ORDER BY created_at DESC

    LIMIT 5
");

$recent_students = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Teacher Dashboard | ExamPortal</title>

    <link
        rel="stylesheet"
        href="../css/admin-dashboard.css"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

</head>

<body>

<div class="dashboard-layout">

    <!-- =========================================================
         SIDEBAR
    ========================================================== -->

    <aside class="sidebar" id="sidebar">

        <div class="sidebar-logo">

            <div class="logo-icon">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>

            <div>
                <h2>ExamPortal</h2>
                <span>Teacher Portal</span>
            </div>

        </div>


        <nav class="sidebar-menu">

            <p class="menu-heading">
                OVERVIEW
            </p>

            <a
                href="dashboard.php"
                class="menu-item active"
            >
                <i class="fa-solid fa-table-columns"></i>
                <span>Dashboard</span>
            </a>


            <p class="menu-heading">
                EXAM MANAGEMENT
            </p>

            <a
                href="examinations.php"
                class="menu-item"
            >
                <i class="fa-solid fa-file-pen"></i>
                <span>Examinations</span>
            </a>

            <a
                href="questions.php"
                class="menu-item"
            >
                <i class="fa-solid fa-circle-question"></i>
                <span>Question Bank</span>
            </a>


            <p class="menu-heading">
                STUDENTS
            </p>

            <a
                href="students.php"
                class="menu-item"
            >
                <i class="fa-solid fa-user-graduate"></i>
                <span>Students</span>
            </a>

            <a
                href="results.php"
                class="menu-item"
            >
                <i class="fa-solid fa-chart-column"></i>
                <span>Results</span>
            </a>

            <a
                href="performance.php"
                class="menu-item"
            >
                <i class="fa-solid fa-chart-line"></i>
                <span>Performance</span>
            </a>


            <p class="menu-heading">
                ACCOUNT
            </p>

            <a
                href="profile.php"
                class="menu-item"
            >
                <i class="fa-solid fa-user"></i>
                <span>My Profile</span>
            </a>

        </nav>


        <div class="sidebar-bottom">

            <a
                href="../logout.php"
                class="menu-item logout"
            >
                <i class="fa-solid fa-arrow-right-from-bracket"></i>
                <span>Logout</span>
            </a>

        </div>

    </aside>


    <!-- =========================================================
         MAIN CONTENT
    ========================================================== -->

    <main class="main-content">


        <!-- TOP BAR -->

        <header class="topbar">

            <div class="topbar-left">

                <button
                    id="menuButton"
                    class="menu-button"
                >
                    <i class="fa-solid fa-bars"></i>
                </button>

                <div>

                    <h1>
                        Teacher Dashboard
                    </h1>

                    <p>
                        Manage examinations and monitor student performance
                    </p>

                </div>

            </div>


            <div class="admin-profile">

                <div class="admin-avatar">

                    <?= htmlspecialchars(
                        strtoupper(substr($teacher_name, 0, 1))
                    ) ?>

                </div>

                <div>

                    <strong>
                        <?= htmlspecialchars($teacher_name) ?>
                    </strong>

                    <span>
                        Teacher
                    </span>

                </div>

            </div>

        </header>


        <!-- =====================================================
             DASHBOARD CONTENT
        ====================================================== -->

        <section class="dashboard-content">


            <!-- WELCOME SECTION -->

            <div class="welcome-section">

                <div>

                    <p class="welcome-small">
                        TEACHER PORTAL
                    </p>

                    <h2>
                        Welcome back,
                        <?= htmlspecialchars($teacher_name) ?>.
                    </h2>

                    <p>
                        Manage examinations, questions and monitor
                        your students' academic performance.
                    </p>

                </div>


                <div class="welcome-icon">

                    <i class="fa-solid fa-chalkboard-user"></i>

                </div>

            </div>


            <!-- =================================================
                 STATISTICS
            ================================================== -->

            <div class="stats-grid">


                <!-- STUDENTS -->

                <div class="stat-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-user-graduate"></i>

                    </div>

                    <div class="stat-info">

                        <span>
                            Students
                        </span>

                        <h3>
                            <?= $total_students ?>
                        </h3>

                        <a href="students.php">
                            View students
                        </a>

                    </div>

                </div>


                <!-- SUBJECTS -->

                <div class="stat-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-book-open"></i>

                    </div>

                    <div class="stat-info">

                        <span>
                            Subjects
                        </span>

                        <h3>
                            <?= $total_subjects ?>
                        </h3>

                        <a href="examinations.php">
                            View subjects
                        </a>

                    </div>

                </div>


                <!-- EXAMINATIONS -->

                <div class="stat-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-file-circle-check"></i>

                    </div>

                    <div class="stat-info">

                        <span>
                            Examinations
                        </span>

                        <h3>
                            <?= $total_exams ?>
                        </h3>

                        <a href="examinations.php">
                            View examinations
                        </a>

                    </div>

                </div>


                <!-- COMPLETED -->

                <div class="stat-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <div class="stat-info">

                        <span>
                            Completed Attempts
                        </span>

                        <h3>
                            <?= $total_completed ?>
                        </h3>

                        <a href="results.php">
                            View results
                        </a>

                    </div>

                </div>


            </div>


            <!-- =================================================
                 QUICK ACTIONS
            ================================================== -->

            <div class="section-title">

                <div>

                    <h3>
                        Quick Actions
                    </h3>

                    <p>
                        Common teaching and examination tasks
                    </p>

                </div>

            </div>


            <div class="quick-actions">


                <a
                    href="examinations.php"
                    class="action-card"
                >

                    <div class="action-icon blue">

                        <i class="fa-solid fa-file-pen"></i>

                    </div>

                    <div>

                        <h4>
                            Examinations
                        </h4>

                        <p>
                            View and manage examinations
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


                <a
                    href="questions.php"
                    class="action-card"
                >

                    <div class="action-icon purple">

                        <i class="fa-solid fa-circle-question"></i>

                    </div>

                    <div>

                        <h4>
                            Question Bank
                        </h4>

                        <p>
                            Manage examination questions
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


                <a
                    href="results.php"
                    class="action-card"
                >

                    <div class="action-icon green">

                        <i class="fa-solid fa-chart-column"></i>

                    </div>

                    <div>

                        <h4>
                            Student Results
                        </h4>

                        <p>
                            Review examination performance
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


            </div>


            <!-- =================================================
                 LOWER DASHBOARD
            ================================================== -->

            <div class="dashboard-grid">


                <!-- RECENT STUDENTS -->

                <div class="dashboard-card">

                    <div class="card-header">

                        <div>

                            <h3>
                                Recent Students
                            </h3>

                            <p>
                                Recently registered students
                            </p>

                        </div>

                        <a href="students.php">
                            View All
                        </a>

                    </div>


                    <?php if (empty($recent_students)): ?>

                        <div class="empty-state">

                            <i class="fa-solid fa-user-graduate"></i>

                            <h4>
                                No students yet
                            </h4>

                            <p>
                                Registered students will appear here.
                            </p>

                        </div>

                    <?php else: ?>


                        <div class="student-list">


                            <?php foreach ($recent_students as $student): ?>


                                <div class="student-row">


                                    <div class="student-avatar-small">

                                        <?= htmlspecialchars(
                                            strtoupper(
                                                substr(
                                                    $student["full_name"],
                                                    0,
                                                    1
                                                )
                                            )
                                        ) ?>

                                    </div>


                                    <div class="student-details">

                                        <strong>

                                            <?= htmlspecialchars(
                                                $student["full_name"]
                                            ) ?>

                                        </strong>

                                        <span>

                                            <?= htmlspecialchars(
                                                $student["student_number"]
                                                ?? "No ID"
                                            ) ?>

                                        </span>

                                    </div>


                                    <div class="student-status">

                                        <?= htmlspecialchars(
                                            ucfirst(
                                                $student["status"]
                                            )
                                        ) ?>

                                    </div>


                                </div>


                            <?php endforeach; ?>


                        </div>


                    <?php endif; ?>


                </div>


                <!-- RECENT EXAMINATIONS -->

                <div class="dashboard-card">


                    <div class="card-header">

                        <div>

                            <h3>
                                Recent Examinations
                            </h3>

                            <p>
                                Recently created assessments
                            </p>

                        </div>

                        <a href="examinations.php">
                            View All
                        </a>

                    </div>


                    <?php if (empty($recent_exams)): ?>


                        <div class="empty-state">

                            <i class="fa-solid fa-file-pen"></i>

                            <h4>
                                No examinations yet
                            </h4>

                            <p>
                                Examinations will appear here.
                            </p>

                        </div>


                    <?php else: ?>


                        <div class="exam-list">


                            <?php foreach ($recent_exams as $exam): ?>


                                <div class="exam-row">


                                    <div class="exam-icon-small">

                                        <i class="fa-solid fa-file-lines"></i>

                                    </div>


                                    <div class="exam-details">

                                        <strong>

                                            <?= htmlspecialchars(
                                                $exam["title"]
                                            ) ?>

                                        </strong>

                                        <span>

                                            <?= htmlspecialchars(
                                                $exam["subject_name"]
                                            ) ?>

                                        </span>

                                    </div>


                                    <span
                                        class="exam-status <?= htmlspecialchars(
                                            $exam["status"]
                                        ) ?>"
                                    >

                                        <?= htmlspecialchars(
                                            ucfirst(
                                                $exam["status"]
                                            )
                                        ) ?>

                                    </span>


                                </div>


                            <?php endforeach; ?>


                        </div>


                    <?php endif; ?>


                </div>


            </div>


        </section>


    </main>

</div>


<script>

const menuButton =
    document.getElementById("menuButton");

const sidebar =
    document.getElementById("sidebar");

if (menuButton && sidebar) {

    menuButton.addEventListener(
        "click",
        function () {

            sidebar.classList.toggle("show");

        }
    );

}

</script>

</body>

</html>