<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| PROTECT STUDENT PAGE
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
| GET EXAMINATIONS
|--------------------------------------------------------------------------
|
| This page uses the same availability rules as the working student dashboard.
| It also checks whether the current student has already completed each exam.
|
*/

$stmt = $pdo->prepare("
    SELECT
        e.id,
        e.title,
        e.duration,
        e.total_marks,
        e.pass_mark,
        e.status,
        e.start_time,
        e.end_time,
        (e.start_time IS NULL OR e.start_time <= NOW()) AS has_started,
        (e.end_time IS NULL OR e.end_time >= NOW()) AS has_not_ended,
        s.subject_name,
        s.subject_code,

        (
            SELECT COUNT(*)
            FROM questions q
            WHERE q.exam_id = e.id
        ) AS question_count,

        (
            SELECT COUNT(*)
            FROM exam_attempts ea
            WHERE ea.exam_id = e.id
            AND ea.student_id = ?
            AND ea.status IN ('submitted', 'auto_submitted')
        ) AS completed_attempts

    FROM exams e

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE e.status = 'active'

    ORDER BY e.created_at DESC
");

$stmt->execute([$student_id]);
$all_exams = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| SEPARATE AVAILABLE / COMPLETED
|--------------------------------------------------------------------------
*/

$available_exams = [];
$completed_exams = [];

foreach ($all_exams as $exam) {
    $has_started = (bool)$exam["has_started"];
    $has_not_ended = (bool)$exam["has_not_ended"];

    $is_completed =
        (int)$exam["completed_attempts"] > 0;

    if ($is_completed) {
        $completed_exams[] = $exam;
        continue;
    }

    if ($has_started && $has_not_ended) {
        $available_exams[] = $exam;
    }
}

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
        Available Exams | Online Examination System
    </title>

    <link
        rel="stylesheet"
        href="../css/student-dashboard.css"
    >

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <style>

        .exam-page-heading {
            margin-bottom: 24px;
        }

        .exam-page-heading h2 {
            margin: 0 0 6px;
            font-size: 24px;
        }

        .exam-page-heading p {
            margin: 0;
            opacity: .72;
        }

        .exam-summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }

        .exam-summary-card {
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 14px;
            padding: 20px;
            background: rgba(255,255,255,.025);
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .exam-summary-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(52, 88, 255, .14);
            color: #6684ff;
            font-size: 19px;
        }

        .exam-summary-card span {
            display: block;
            font-size: 12px;
            opacity: .7;
            margin-bottom: 5px;
        }

        .exam-summary-card strong {
            font-size: 22px;
        }

        .exam-section {
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 14px;
            background: rgba(255,255,255,.02);
            overflow: hidden;
            margin-bottom: 24px;
        }

        .exam-section-header {
            padding: 18px 20px;
            border-bottom: 1px solid rgba(255,255,255,.1);
        }

        .exam-section-header h3 {
            margin: 0 0 4px;
            font-size: 17px;
        }

        .exam-section-header p {
            margin: 0;
            font-size: 12px;
            opacity: .7;
        }

        .exam-cards {
            padding: 18px;
            display: grid;
            gap: 16px;
        }

        .exam-card {
            border: 1px solid rgba(255,255,255,.12);
            border-radius: 12px;
            padding: 20px;
            background: rgba(0,0,0,.08);
        }

        .exam-card-top {
            display: flex;
            justify-content: space-between;
            gap: 18px;
            align-items: flex-start;
        }

        .exam-title-area {
            display: flex;
            gap: 14px;
            align-items: flex-start;
        }

        .exam-card-icon {
            flex: 0 0 auto;
            width: 44px;
            height: 44px;
            border-radius: 11px;
            background: rgba(48, 75, 220, .17);
            color: #6d87ff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .exam-card h4 {
            margin: 0 0 5px;
            font-size: 16px;
        }

        .exam-subject {
            font-size: 12px;
            opacity: .7;
        }

        .available-badge,
        .completed-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 10px;
            border-radius: 999px;
            font-size: 11px;
            white-space: nowrap;
        }

        .available-badge {
            color: #54e68a;
            background: rgba(18, 150, 72, .13);
            border: 1px solid rgba(45, 210, 105, .22);
        }

        .completed-badge {
            color: #a9b4c8;
            background: rgba(120, 130, 150, .12);
            border: 1px solid rgba(150, 160, 180, .18);
        }

        .exam-meta-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 10px;
            margin: 18px 0;
        }

        .exam-meta-item {
            border: 1px solid rgba(255,255,255,.08);
            border-radius: 9px;
            padding: 11px 12px;
        }

        .exam-meta-item span {
            display: block;
            font-size: 10px;
            opacity: .6;
            margin-bottom: 4px;
        }

        .exam-meta-item strong {
            font-size: 13px;
            font-weight: 600;
        }

        .exam-card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            padding-top: 15px;
            border-top: 1px solid rgba(255,255,255,.08);
        }

        .exam-window {
            font-size: 11px;
            opacity: .65;
            line-height: 1.6;
        }

        .start-exam-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 17px;
            border-radius: 8px;
            text-decoration: none;
            background: linear-gradient(135deg, #3125bd, #2458d7);
            color: #fff;
            font-size: 13px;
            font-weight: 600;
        }

        .start-exam-button:hover {
            filter: brightness(1.1);
        }

        .empty-exams {
            text-align: center;
            padding: 55px 20px;
        }

        .empty-exams i {
            font-size: 30px;
            color: #5878ff;
            margin-bottom: 15px;
        }

        .empty-exams h4 {
            margin: 0 0 8px;
        }

        .empty-exams p {
            margin: 0;
            font-size: 13px;
            opacity: .65;
        }

        @media (max-width: 900px) {

            .exam-meta-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

        }

        @media (max-width: 600px) {

            .exam-summary-grid {
                grid-template-columns: 1fr;
            }

            .exam-card-top,
            .exam-card-footer {
                flex-direction: column;
                align-items: stretch;
            }

            .exam-meta-grid {
                grid-template-columns: 1fr 1fr;
            }

            .start-exam-button {
                width: 100%;
            }

        }

    </style>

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
                class="menu-item"
            >
                <i class="fa-solid fa-table-columns"></i>
                <span>Dashboard</span>
            </a>

            <a
                href="examinations.php"
                class="menu-item active"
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

                    <h1>Available Examinations</h1>

                    <p>
                        Choose an assessment when you are ready to begin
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


            <div class="exam-page-heading">

                <h2>Your Examinations</h2>

                <p>
                    View examination details before starting an assessment.
                </p>

            </div>


            <div class="exam-summary-grid">

                <div class="exam-summary-card">

                    <div class="exam-summary-icon">
                        <i class="fa-solid fa-file-circle-question"></i>
                    </div>

                    <div>
                        <span>Available Now</span>
                        <strong><?= count($available_exams) ?></strong>
                    </div>

                </div>


                <div class="exam-summary-card">

                    <div class="exam-summary-icon">
                        <i class="fa-solid fa-circle-check"></i>
                    </div>

                    <div>
                        <span>Previously Completed</span>
                        <strong><?= count($completed_exams) ?></strong>
                    </div>

                </div>

            </div>


            <!-- AVAILABLE -->

            <div class="exam-section">

                <div class="exam-section-header">

                    <h3>Available Examinations</h3>

                    <p>
                        Examinations that can currently be started.
                    </p>

                </div>


                <?php if (empty($available_exams)): ?>

                    <div class="empty-exams">

                        <i class="fa-solid fa-file-circle-question"></i>

                        <h4>No examinations available</h4>

                        <p>
                            There are currently no active examinations
                            available for you to start.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="exam-cards">

                        <?php foreach ($available_exams as $exam): ?>

                            <div class="exam-card">

                                <div class="exam-card-top">

                                    <div class="exam-title-area">

                                        <div class="exam-card-icon">
                                            <i class="fa-solid fa-file-pen"></i>
                                        </div>

                                        <div>

                                            <h4>
                                                <?= htmlspecialchars(
                                                    $exam["title"]
                                                ) ?>
                                            </h4>

                                            <div class="exam-subject">

                                                <?= htmlspecialchars(
                                                    $exam["subject_name"]
                                                ) ?>

                                                •

                                                <?= htmlspecialchars(
                                                    $exam["subject_code"]
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>


                                    <span class="available-badge">

                                        <i class="fa-solid fa-circle"></i>

                                        Available

                                    </span>

                                </div>


                                <div class="exam-meta-grid">

                                    <div class="exam-meta-item">
                                        <span>Questions</span>
                                        <strong>
                                            <?= (int)$exam["question_count"] ?>
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Duration</span>
                                        <strong>
                                            <?= (int)$exam["duration"] ?> minutes
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Total Marks</span>
                                        <strong>
                                            <?= number_format(
                                                (float)$exam["total_marks"],
                                                2
                                            ) ?>
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Pass Mark</span>
                                        <strong>
                                            <?= number_format(
                                                (float)$exam["pass_mark"],
                                                0
                                            ) ?>%
                                        </strong>
                                    </div>

                                </div>


                                <div class="exam-card-footer">

                                    <div class="exam-window">

                                        <?php if (!empty($exam["end_time"])): ?>

                                            <i class="fa-regular fa-clock"></i>

                                            Available until
                                            <?= htmlspecialchars(
                                                date(
                                                    "d M Y, h:i A",
                                                    strtotime($exam["end_time"])
                                                )
                                            ) ?>

                                        <?php else: ?>

                                            <i class="fa-solid fa-circle-check"></i>

                                            No closing time specified

                                        <?php endif; ?>

                                    </div>


                                    <a
                                        href="exam_instructions.php?id=<?= (int)$exam["id"] ?>"
                                        class="start-exam-button"
                                    >

                                        View Instructions

                                        <i class="fa-solid fa-arrow-right"></i>

                                    </a>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- COMPLETED -->

            <?php if (!empty($completed_exams)): ?>

                <div class="exam-section">

                    <div class="exam-section-header">

                        <h3>Completed Examinations</h3>

                        <p>
                            Assessments you have already submitted.
                        </p>

                    </div>


                    <div class="exam-cards">

                        <?php foreach ($completed_exams as $exam): ?>

                            <div class="exam-card">

                                <div class="exam-card-top">

                                    <div class="exam-title-area">

                                        <div class="exam-card-icon">
                                            <i class="fa-solid fa-check"></i>
                                        </div>

                                        <div>

                                            <h4>
                                                <?= htmlspecialchars(
                                                    $exam["title"]
                                                ) ?>
                                            </h4>

                                            <div class="exam-subject">

                                                <?= htmlspecialchars(
                                                    $exam["subject_name"]
                                                ) ?>

                                                •

                                                <?= htmlspecialchars(
                                                    $exam["subject_code"]
                                                ) ?>

                                            </div>

                                        </div>

                                    </div>


                                    <span class="completed-badge">

                                        <i class="fa-solid fa-circle-check"></i>

                                        Completed

                                    </span>

                                </div>


                                <div class="exam-meta-grid">

                                    <div class="exam-meta-item">
                                        <span>Questions</span>
                                        <strong>
                                            <?= (int)$exam["question_count"] ?>
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Duration</span>
                                        <strong>
                                            <?= (int)$exam["duration"] ?> minutes
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Total Marks</span>
                                        <strong>
                                            <?= number_format(
                                                (float)$exam["total_marks"],
                                                2
                                            ) ?>
                                        </strong>
                                    </div>

                                    <div class="exam-meta-item">
                                        <span>Pass Mark</span>
                                        <strong>
                                            <?= number_format(
                                                (float)$exam["pass_mark"],
                                                0
                                            ) ?>%
                                        </strong>
                                    </div>

                                </div>

                                <div class="exam-card-footer">

                                    <div class="exam-window">
                                        <i class="fa-solid fa-lock"></i>
                                        This examination has already been completed.
                                    </div>

                                    <a
                                        href="history.php"
                                        class="start-exam-button"
                                    >
                                        View Results
                                        <i class="fa-solid fa-chart-column"></i>
                                    </a>

                                </div>

                            </div>

                        <?php endforeach; ?>

                    </div>

                </div>

            <?php endif; ?>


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
