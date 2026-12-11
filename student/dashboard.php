<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| Protect Student Dashboard
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: ../login.php");
    exit;
}

$student_id = $_SESSION["user_id"];
$student_name = $_SESSION["full_name"];


/*
|--------------------------------------------------------------------------
| Available Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exams e
    WHERE status = 'active'
    AND (start_time IS NULL OR start_time <= NOW())
    AND (end_time IS NULL OR end_time >= NOW())
    AND NOT EXISTS (SELECT 1 FROM exam_attempts ea WHERE ea.exam_id = e.id AND ea.student_id = ? AND ea.status IN ('submitted', 'auto_submitted'))
");

$stmt->execute([$student_id]);

$available_exams = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Completed Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exam_attempts
    WHERE student_id = ?
    AND status IN ('submitted', 'auto_submitted')
");

$stmt->execute([$student_id]);

$completed_exams = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Average Score
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT AVG(percentage)
    FROM exam_attempts
    WHERE student_id = ?
    AND status IN ('submitted', 'auto_submitted')
");

$stmt->execute([$student_id]);

$average_score = $stmt->fetchColumn();

$average_score = $average_score
    ? round($average_score, 1)
    : 0;


/*
|--------------------------------------------------------------------------
| Passed Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM exam_attempts ea

    INNER JOIN exams e
        ON ea.exam_id = e.id

    WHERE ea.student_id = ?
    AND ea.status IN ('submitted', 'auto_submitted')
    AND ea.percentage >= e.pass_mark
");

$stmt->execute([$student_id]);

$passed_exams = $stmt->fetchColumn();


/*
|--------------------------------------------------------------------------
| Get Available Exams
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.title,
        e.duration,
        e.total_marks,
        e.start_time,
        e.end_time,
        s.subject_name,
        s.subject_code

    FROM exams e

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE e.status = 'active'

    AND (e.start_time IS NULL OR e.start_time <= NOW())
    AND (e.end_time IS NULL OR e.end_time >= NOW())

    AND NOT EXISTS (

        SELECT 1
        FROM exam_attempts ea

        WHERE ea.exam_id = e.id
        AND ea.student_id = ?
        AND ea.status IN ('submitted', 'auto_submitted')
    )

    ORDER BY e.created_at DESC

    LIMIT 5
");

$stmt->execute([$student_id]);

$exams = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Recent Results
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        e.title,
        s.subject_name,
        ea.percentage,
        ea.score,
        e.total_marks,
        ea.submitted_at,
        e.pass_mark

    FROM exam_attempts ea

    INNER JOIN exams e
        ON ea.exam_id = e.id

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE ea.student_id = ?

    AND ea.status IN ('submitted', 'auto_submitted')

    ORDER BY ea.submitted_at DESC

    LIMIT 5
");

$stmt->execute([$student_id]);

$recent_results = $stmt->fetchAll();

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
        Student Dashboard | Online Examination System
    </title>

    <link
        rel="stylesheet"
        href="../css/student-dashboard.css"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

</head>

<body>


<div class="dashboard-layout">


    <!-- SIDEBAR -->

    <aside class="sidebar" id="sidebar">


        <div class="sidebar-logo">

            <div class="logo-icon">

                <i class="fa-solid fa-graduation-cap"></i>

            </div>

            <div>

                <h2>ExamPortal</h2>

                <span>Student Portal</span>

            </div>

        </div>


        <nav class="sidebar-menu">


            <a
                href="dashboard.php"
                class="menu-item active"
            >

                <i class="fa-solid fa-table-columns"></i>

                <span>Dashboard</span>

            </a>


            <a
                href="examinations.php"
                class="menu-item"
            >

                <i class="fa-solid fa-file-pen"></i>

                <span>Available Exams</span>

            </a>


            <a
                href="history.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-column"></i>

                <span>My Results</span>

            </a>


            <a
                href="performance.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-line"></i>

                <span>Performance</span>

            </a>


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


    <!-- MAIN CONTENT -->

    <main class="main-content">


        <!-- TOPBAR -->

        <header class="topbar">


            <div class="topbar-left">

                <button
                    class="menu-button"
                    id="menuButton"
                >

                    <i class="fa-solid fa-bars"></i>

                </button>


                <div>

                    <h1>Student Dashboard</h1>

                    <p>
                        Welcome back,
                        <?= htmlspecialchars($student_name) ?>
                    </p>

                </div>

            </div>


            <div class="student-profile">


                <div class="student-avatar">

                    <?= strtoupper(
                        substr($student_name, 0, 1)
                    ) ?>

                </div>


                <div class="student-info">

                    <strong>
                        <?= htmlspecialchars($student_name) ?>
                    </strong>

                    <span>Student</span>

                </div>


            </div>


        </header>


        <!-- CONTENT -->

        <section class="dashboard-content">


            <!-- WELCOME -->

            <div class="welcome-banner">


                <div>

                    <span class="welcome-label">

                        <i class="fa-solid fa-sparkles"></i>

                        Student Portal

                    </span>


                    <h2>

                        Ready for your next assessment?

                    </h2>


                    <p>

                        View your available examinations,
                        complete assessments and track your
                        academic performance.

                    </p>


                    <a
                        href="examinations.php"
                        class="welcome-button"
                    >

                        View Examinations

                        <i class="fa-solid fa-arrow-right"></i>

                    </a>

                </div>


                <div class="welcome-icon">

                    <i class="fa-solid fa-book-open-reader"></i>

                </div>


            </div>


            <!-- STATISTICS -->

            <div class="stats-grid">


                <div class="stat-card">

                    <div class="stat-icon blue">

                        <i class="fa-solid fa-file-circle-question"></i>

                    </div>

                    <div>

                        <span>Available Exams</span>

                        <h3>
                            <?= $available_exams ?>
                        </h3>

                    </div>

                </div>


                <div class="stat-card">

                    <div class="stat-icon purple">

                        <i class="fa-solid fa-circle-check"></i>

                    </div>

                    <div>

                        <span>Completed Exams</span>

                        <h3>
                            <?= $completed_exams ?>
                        </h3>

                    </div>

                </div>


                <div class="stat-card">

                    <div class="stat-icon orange">

                        <i class="fa-solid fa-chart-simple"></i>

                    </div>

                    <div>

                        <span>Average Score</span>

                        <h3>
                            <?= $average_score ?>%
                        </h3>

                    </div>

                </div>


                <div class="stat-card">

                    <div class="stat-icon green">

                        <i class="fa-solid fa-award"></i>

                    </div>

                    <div>

                        <span>Passed Exams</span>

                        <h3>
                            <?= $passed_exams ?>
                        </h3>

                    </div>

                </div>


            </div>


            <!-- TWO COLUMN AREA -->

            <div class="dashboard-grid">


                <!-- AVAILABLE EXAMS -->

                <div class="dashboard-card">


                    <div class="card-header">

                        <div>

                            <h3>
                                Available Examinations
                            </h3>

                            <p>
                                Assessments ready for you
                            </p>

                        </div>


                        <a href="examinations.php">

                            View All

                        </a>

                    </div>


                    <?php if (empty($exams)): ?>


                        <div class="empty-state">

                            <div class="empty-icon">

                                <i class="fa-solid fa-file-circle-question"></i>

                            </div>

                            <h4>
                                No examinations available
                            </h4>

                            <p>

                                There are currently no active
                                examinations assigned to you.

                            </p>

                        </div>


                    <?php else: ?>


                        <div class="exam-list">


                            <?php foreach ($exams as $exam): ?>


                                <div class="exam-item">


                                    <div class="exam-icon">

                                        <i class="fa-solid fa-file-pen"></i>

                                    </div>


                                    <div class="exam-details">


                                        <h4>

                                            <?= htmlspecialchars(
                                                $exam["title"]
                                            ) ?>

                                        </h4>


                                        <span>

                                            <?= htmlspecialchars(
                                                $exam["subject_name"]
                                            ) ?>

                                            •

                                            <?= htmlspecialchars(
                                                $exam["subject_code"]
                                            ) ?>

                                        </span>


                                        <div class="exam-meta">


                                            <span>

                                                <i class="fa-regular fa-clock"></i>

                                                <?= (int)$exam["duration"] ?>
                                                mins

                                            </span>


                                            <span>

                                                <i class="fa-solid fa-star"></i>

                                                <?= htmlspecialchars(
                                                    $exam["total_marks"]
                                                ) ?>
                                                marks

                                            </span>


                                        </div>


                                    </div>


                                    <a
                                        href="exam_instructions.php?id=<?= (int)$exam["id"] ?>"
                                        class="start-button"
                                    >

                                        Start

                                    </a>


                                </div>


                            <?php endforeach; ?>


                        </div>


                    <?php endif; ?>


                </div>


                <!-- RECENT RESULTS -->

                <div class="dashboard-card">


                    <div class="card-header">

                        <div>

                            <h3>Recent Results</h3>

                            <p>
                                Your latest assessments
                            </p>

                        </div>


                        <a href="history.php">

                            View All

                        </a>

                    </div>


                    <?php if (empty($recent_results)): ?>


                        <div class="empty-state">

                            <div class="empty-icon">

                                <i class="fa-solid fa-chart-column"></i>

                            </div>

                            <h4>
                                No results yet
                            </h4>

                            <p>

                                Your examination results will
                                appear here after completing
                                an assessment.

                            </p>

                        </div>


                    <?php else: ?>


                        <div class="result-list">


                            <?php foreach ($recent_results as $result): ?>


                                <div class="result-item">


                                    <div>


                                        <h4>

                                            <?= htmlspecialchars(
                                                $result["title"]
                                            ) ?>

                                        </h4>


                                        <span>

                                            <?= htmlspecialchars(
                                                $result["subject_name"]
                                            ) ?>

                                        </span>


                                    </div>


                                    <div class="result-score">


                                        <strong>

                                            <?= round(
                                                $result["percentage"],
                                                1
                                            ) ?>%

                                        </strong>


                                        <?php if (
                                            $result["percentage"]
                                            >=
                                            $result["pass_mark"]
                                        ): ?>

                                            <span class="passed">
                                                Passed
                                            </span>

                                        <?php else: ?>

                                            <span class="failed">
                                                Failed
                                            </span>

                                        <?php endif; ?>


                                    </div>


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

menuButton.addEventListener("click", function () {

    sidebar.classList.toggle("show");

});

</script>


</body>

</html>