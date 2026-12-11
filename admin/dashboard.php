<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| Protect Admin Dashboard
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

$admin_name = $_SESSION["full_name"];


/*
|--------------------------------------------------------------------------
| Total Students
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'student'
");

$total_students = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Total Teachers
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM users
    WHERE role = 'teacher'
");

$total_teachers = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Total Subjects
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM subjects
");

$total_subjects = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Total Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM exams
");

$total_exams = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Recent Students
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        full_name,
        email,
        student_number,
        status,
        created_at

    FROM users

    WHERE role = 'student'

    ORDER BY created_at DESC

    LIMIT 5
");

$recent_students = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Recent Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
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
        Admin Dashboard | ExamPortal
    </title>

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


    <!-- SIDEBAR -->

    <aside
        class="sidebar"
        id="sidebar"
    >


        <div class="sidebar-logo">


            <div class="logo-icon">

                <i class="fa-solid fa-graduation-cap"></i>

            </div>


            <div>

                <h2>ExamPortal</h2>

                <span>
                    Administrator
                </span>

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
                USER MANAGEMENT
            </p>


            <a
                href="students.php"
                class="menu-item"
            >

                <i class="fa-solid fa-user-graduate"></i>

                <span>Students</span>

            </a>


            <a
                href="teachers.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chalkboard-user"></i>

                <span>Teachers</span>

            </a>


            <p class="menu-heading">
                EXAM MANAGEMENT
            </p>


            <a
                href="subjects.php"
                class="menu-item"
            >

                <i class="fa-solid fa-book"></i>

                <span>Subjects</span>

            </a>


            <a
                href="exams.php"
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
                REPORTS
            </p>


            <a
                href="results.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-column"></i>

                <span>Results</span>

            </a>


            <a
                href="reports.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-line"></i>

                <span>Reports</span>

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


    <!-- MAIN -->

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
                        Admin Dashboard
                    </h1>

                    <p>
                        Manage your examination system
                    </p>

                </div>


            </div>


            <div class="admin-profile">


                <div class="admin-avatar">

                    <?= strtoupper(
                        substr($admin_name, 0, 1)
                    ) ?>

                </div>


                <div>

                    <strong>

                        <?= htmlspecialchars(
                            $admin_name
                        ) ?>

                    </strong>

                    <span>
                        Administrator
                    </span>

                </div>


            </div>


        </header>


        <!-- DASHBOARD CONTENT -->

        <section class="dashboard-content">


            <!-- WELCOME -->

            <div class="welcome-section">


                <div>

                    <p class="welcome-small">
                        ADMINISTRATION
                    </p>


                    <h2>

                        Welcome back,
                        <?= htmlspecialchars(
                            $admin_name
                        ) ?>.

                    </h2>


                    <p>

                        Here's an overview of your online
                        examination and assessment system.

                    </p>


                </div>


                <div class="welcome-icon">

                    <i class="fa-solid fa-shield-halved"></i>

                </div>


            </div>


            <!-- STATISTICS -->

            <div class="stats-grid">


                <!-- STUDENTS -->

                <div class="stat-card">


                    <div class="stat-icon blue">

                        <i class="fa-solid fa-user-graduate"></i>

                    </div>


                    <div class="stat-info">

                        <span>
                            Total Students
                        </span>

                        <h3>
                            <?= $total_students ?>
                        </h3>

                        <a href="students.php">
                            View students
                        </a>

                    </div>


                </div>


                <!-- TEACHERS -->

                <div class="stat-card">


                    <div class="stat-icon purple">

                        <i class="fa-solid fa-chalkboard-user"></i>

                    </div>


                    <div class="stat-info">

                        <span>
                            Total Teachers
                        </span>

                        <h3>
                            <?= $total_teachers ?>
                        </h3>

                        <a href="teachers.php">
                            Manage teachers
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

                        <a href="subjects.php">
                            Manage subjects
                        </a>

                    </div>


                </div>


                <!-- EXAMS -->

                <div class="stat-card">


                    <div class="stat-icon green">

                        <i class="fa-solid fa-file-circle-check"></i>

                    </div>


                    <div class="stat-info">

                        <span>
                            Examinations
                        </span>

                        <h3>
                            <?= $total_exams ?>
                        </h3>

                        <a href="exams.php">
                            Manage exams
                        </a>

                    </div>


                </div>


            </div>


            <!-- QUICK ACTIONS -->

            <div class="section-title">

                <div>

                    <h3>Quick Actions</h3>

                    <p>
                        Common administrative tasks
                    </p>

                </div>

            </div>


            <div class="quick-actions">


                <a
                    href="teachers.php?action=add"
                    class="action-card"
                >

                    <div class="action-icon purple">

                        <i class="fa-solid fa-user-plus"></i>

                    </div>

                    <div>

                        <h4>Add Teacher</h4>

                        <p>
                            Create a new teacher account
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


                <a
                    href="subjects.php?action=add"
                    class="action-card"
                >

                    <div class="action-icon orange">

                        <i class="fa-solid fa-book-medical"></i>

                    </div>

                    <div>

                        <h4>Add Subject</h4>

                        <p>
                            Create a new academic subject
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


                <a
                    href="create_exam.php"
                    class="action-card"
                >

                    <div class="action-icon blue">

                        <i class="fa-solid fa-file-circle-plus"></i>

                    </div>

                    <div>

                        <h4>Create Exam</h4>

                        <p>
                            Prepare a new examination
                        </p>

                    </div>

                    <i class="fa-solid fa-chevron-right arrow"></i>

                </a>


            </div>


            <!-- LOWER GRID -->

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


                    <?php if (
                        empty($recent_students)
                    ): ?>


                        <div class="empty-state">

                            <i class="fa-solid fa-user-graduate"></i>

                            <h4>
                                No students yet
                            </h4>

                            <p>
                                Registered students will
                                appear here.
                            </p>

                        </div>


                    <?php else: ?>


                        <div class="student-list">


                            <?php foreach (
                                $recent_students as $student
                            ): ?>


                                <div class="student-row">


                                    <div class="student-avatar-small">

                                        <?= strtoupper(
                                            substr(
                                                $student["full_name"],
                                                0,
                                                1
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


                <!-- RECENT EXAMS -->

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


                        <a href="exams.php">

                            View All

                        </a>

                    </div>


                    <?php if (
                        empty($recent_exams)
                    ): ?>


                        <div class="empty-state">

                            <i class="fa-solid fa-file-pen"></i>

                            <h4>
                                No examinations yet
                            </h4>

                            <p>
                                Create your first examination
                                to get started.
                            </p>

                        </div>


                    <?php else: ?>


                        <div class="exam-list">


                            <?php foreach (
                                $recent_exams as $exam
                            ): ?>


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

menuButton.addEventListener(
    "click",
    function () {

        sidebar.classList.toggle("show");

    }
);

</script>


</body>

</html>