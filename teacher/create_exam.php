<?php

session_start();
require_once "../includes/config.php";

/*
|--------------------------------------------------------------------------
| PROTECT TEACHER PAGE
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "teacher"
) {
    header("Location: ../login.php");
    exit;
}

$teacher_id   = (int) $_SESSION["user_id"];
$teacher_name = $_SESSION["full_name"] ?? "Teacher";

$message = "";
$message_type = "";


/*
|--------------------------------------------------------------------------
| GET SUBJECTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        subject_name,
        subject_code
    FROM subjects
    ORDER BY subject_name ASC
");

$subjects = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| CREATE EXAMINATION
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $subject_id =
        (int) ($_POST["subject_id"] ?? 0);

    $title =
        trim($_POST["title"] ?? "");

    $description =
        trim($_POST["description"] ?? "");

    $duration =
        (int) ($_POST["duration"] ?? 0);

    $pass_mark =
        (float) ($_POST["pass_mark"] ?? 50);

    $start_time =
        trim($_POST["start_time"] ?? "");

    $end_time =
        trim($_POST["end_time"] ?? "");


    /*
    |--------------------------------------------------------------------------
    | VALIDATION
    |--------------------------------------------------------------------------
    */

    if (
        $subject_id <= 0 ||
        $title === "" ||
        $duration <= 0
    ) {

        $message =
            "Please complete all required examination fields.";

        $message_type = "error";

    } elseif (
        $pass_mark < 0 ||
        $pass_mark > 100
    ) {

        $message =
            "Pass mark must be between 0 and 100.";

        $message_type = "error";

    } else {


        /*
        |--------------------------------------------------------------------------
        | VERIFY SUBJECT EXISTS
        |--------------------------------------------------------------------------
        */

        $subject_check = $pdo->prepare("
            SELECT id
            FROM subjects
            WHERE id = ?
            LIMIT 1
        ");

        $subject_check->execute([
            $subject_id
        ]);

        if (!$subject_check->fetch()) {

            $message =
                "The selected subject does not exist.";

            $message_type = "error";

        } else {


            /*
            |--------------------------------------------------------------------------
            | CONVERT DATES
            |--------------------------------------------------------------------------
            */

            $start_db =
                $start_time !== ""
                    ? date(
                        "Y-m-d H:i:s",
                        strtotime($start_time)
                    )
                    : null;

            $end_db =
                $end_time !== ""
                    ? date(
                        "Y-m-d H:i:s",
                        strtotime($end_time)
                    )
                    : null;


            /*
            |--------------------------------------------------------------------------
            | VALIDATE DATES
            |--------------------------------------------------------------------------
            */

            if (
                $start_db !== null &&
                $end_db !== null &&
                strtotime($end_db) <= strtotime($start_db)
            ) {

                $message =
                    "The examination end time must be after the start time.";

                $message_type = "error";

            } else {

                try {


                    /*
                    |--------------------------------------------------------------------------
                    | CREATE EXAM
                    |--------------------------------------------------------------------------
                    |
                    | Teacher examinations always begin as DRAFT.
                    | Questions must be added before activation.
                    |
                    */

                    $stmt = $pdo->prepare("
                        INSERT INTO exams
                        (
                            subject_id,
                            title,
                            description,
                            duration,
                            total_marks,
                            pass_mark,
                            start_time,
                            end_time,
                            status,
                            created_by
                        )
                        VALUES
                        (
                            ?, ?, ?, ?, 0, ?, ?, ?, 'draft', ?
                        )
                    ");

                    $stmt->execute([
                        $subject_id,
                        $title,
                        $description,
                        $duration,
                        $pass_mark,
                        $start_db,
                        $end_db,
                        $teacher_id
                    ]);


                    $exam_id =
                        (int) $pdo->lastInsertId();


                    /*
                    |--------------------------------------------------------------------------
                    | SEND TEACHER DIRECTLY TO QUESTION BANK
                    |--------------------------------------------------------------------------
                    */

                    header(
                        "Location: questions.php?exam_id="
                        . $exam_id
                        . "&new_exam=1"
                    );

                    exit;


                } catch (PDOException $e) {

                    $message =
                        "Unable to create the examination. Please try again.";

                    $message_type = "error";

                }

            }

        }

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
        Create Examination | Teacher Portal
    </title>


    <link
        rel="stylesheet"
        href="../css/admin-dashboard.css"
    >

    <link
        rel="stylesheet"
        href="../css/admin-pages.css"
    >


    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >


    <style>

        .teacher-draft-notice {
            display: flex;
            gap: 14px;
            align-items: flex-start;
            padding: 16px 18px;
            margin-bottom: 24px;
            border: 1px solid rgba(59, 130, 246, .25);
            background: rgba(37, 99, 235, .08);
            border-radius: 12px;
        }

        .teacher-draft-notice i {
            color: #60a5fa;
            font-size: 20px;
            margin-top: 2px;
        }

        .teacher-draft-notice strong {
            display: block;
            margin-bottom: 4px;
        }

        .teacher-draft-notice p {
            margin: 0;
            color: #94a3b8;
            font-size: 13px;
            line-height: 1.6;
        }

    </style>

</head>


<body>


<div class="dashboard-layout">


    <!-- =========================================================
         SIDEBAR
    ========================================================== -->

    <aside
        class="sidebar"
        id="sidebar"
    >


        <div class="sidebar-logo">


            <div class="logo-icon">

                <i class="fa-solid fa-graduation-cap"></i>

            </div>


            <div>

                <h2>
                    ExamPortal
                </h2>

                <span>
                    Teacher Portal
                </span>

            </div>


        </div>


        <nav class="sidebar-menu">


            <p class="menu-heading">
                OVERVIEW
            </p>


            <a
                href="dashboard.php"
                class="menu-item"
            >

                <i class="fa-solid fa-table-columns"></i>

                <span>
                    Dashboard
                </span>

            </a>


            <p class="menu-heading">
                EXAM MANAGEMENT
            </p>


            <a
                href="examinations.php"
                class="menu-item active"
            >

                <i class="fa-solid fa-file-pen"></i>

                <span>
                    Examinations
                </span>

            </a>


            <a
                href="questions.php"
                class="menu-item"
            >

                <i class="fa-solid fa-circle-question"></i>

                <span>
                    Question Bank
                </span>

            </a>


            <p class="menu-heading">
                STUDENTS
            </p>


            <a
                href="students.php"
                class="menu-item"
            >

                <i class="fa-solid fa-user-graduate"></i>

                <span>
                    Students
                </span>

            </a>


            <a
                href="results.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-column"></i>

                <span>
                    Results
                </span>

            </a>


            <a
                href="performance.php"
                class="menu-item"
            >

                <i class="fa-solid fa-chart-line"></i>

                <span>
                    Performance
                </span>

            </a>


            <p class="menu-heading">
                ACCOUNT
            </p>


            <a
                href="profile.php"
                class="menu-item"
            >

                <i class="fa-solid fa-user"></i>

                <span>
                    My Profile
                </span>

            </a>


        </nav>


        <div class="sidebar-bottom">


            <a
                href="../logout.php"
                class="menu-item logout"
            >

                <i class="fa-solid fa-arrow-right-from-bracket"></i>

                <span>
                    Logout
                </span>

            </a>


        </div>


    </aside>


    <!-- =========================================================
         MAIN CONTENT
    ========================================================== -->

    <main class="main-content">


        <!-- TOPBAR -->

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
                        Create Examination
                    </h1>

                    <p>
                        Configure a new online assessment
                    </p>

                </div>


            </div>


            <div class="admin-profile">


                <div class="admin-avatar">

                    <?= htmlspecialchars(
                        strtoupper(
                            substr(
                                $teacher_name,
                                0,
                                1
                            )
                        )
                    ) ?>

                </div>


                <div>

                    <strong>

                        <?= htmlspecialchars(
                            $teacher_name
                        ) ?>

                    </strong>

                    <span>
                        Teacher
                    </span>

                </div>


            </div>


        </header>


        <!-- =====================================================
             CONTENT
        ====================================================== -->

        <section class="dashboard-content">


            <!-- BREADCRUMB -->

            <div class="exam-breadcrumb">


                <a href="dashboard.php">

                    Dashboard

                </a>


                <i class="fa-solid fa-chevron-right"></i>


                <a href="examinations.php">

                    Examinations

                </a>


                <i class="fa-solid fa-chevron-right"></i>


                <span>

                    Create

                </span>


            </div>


            <!-- PAGE HEADING -->

            <div class="page-heading">


                <div>

                    <h2>
                        Create New Examination
                    </h2>

                    <p>
                        Enter the examination details below.
                        Questions will be added afterwards.
                    </p>

                </div>


            </div>


            <!-- DRAFT NOTICE -->

            <div class="teacher-draft-notice">


                <i class="fa-solid fa-circle-info"></i>


                <div>

                    <strong>
                        New examinations begin as drafts
                    </strong>

                    <p>
                        After creating the examination,
                        you will be taken to the Question Bank.
                        Add at least one question before activating
                        the examination for students.
                    </p>

                </div>


            </div>


            <!-- MESSAGE -->

            <?php if ($message): ?>


                <div
                    class="page-alert <?= htmlspecialchars(
                        $message_type
                    ) ?>"
                >

                    <?php if ($message_type === "error"): ?>

                        <i class="fa-solid fa-circle-exclamation"></i>

                    <?php else: ?>

                        <i class="fa-solid fa-circle-check"></i>

                    <?php endif; ?>


                    <?= htmlspecialchars($message) ?>


                </div>


            <?php endif; ?>


            <!-- =================================================
                 NO SUBJECTS
            ================================================== -->

            <?php if (empty($subjects)): ?>


                <div class="exam-warning-card">


                    <div>

                        <i class="fa-solid fa-triangle-exclamation"></i>

                    </div>


                    <div>


                        <h3>
                            No subjects available
                        </h3>


                        <p>
                            An administrator must create at least
                            one subject before you can create an examination.
                        </p>


                        <a
                            href="examinations.php"
                            class="primary-button"
                        >

                            <i class="fa-solid fa-arrow-left"></i>

                            Back to Examinations

                        </a>


                    </div>


                </div>


            <?php else: ?>


                <!-- =================================================
                     EXAMINATION FORM
                ================================================== -->

                <form
                    method="POST"
                    class="exam-form"
                >


                    <!-- =============================================
                         BASIC INFORMATION
                    ============================================== -->

                    <div class="form-card">


                        <div class="form-card-header">


                            <div class="form-card-icon">

                                <i class="fa-solid fa-file-lines"></i>

                            </div>


                            <div>

                                <h3>
                                    Basic Information
                                </h3>

                                <p>
                                    General details about the examination.
                                </p>

                            </div>


                        </div>


                        <div class="form-card-body">


                            <!-- TITLE -->

                            <div class="page-form-group">


                                <label>

                                    Examination Title

                                    <span class="required">
                                        *
                                    </span>

                                </label>


                                <input
                                    type="text"
                                    name="title"
                                    placeholder="Example: Computer Studies Mid-Term Examination"
                                    value="<?= htmlspecialchars(
                                        $_POST["title"] ?? ""
                                    ) ?>"
                                    required
                                >


                            </div>


                            <!-- SUBJECT -->

                            <div class="page-form-group">


                                <label>

                                    Subject

                                    <span class="required">
                                        *
                                    </span>

                                </label>


                                <select
                                    name="subject_id"
                                    required
                                >


                                    <option value="">
                                        Select subject
                                    </option>


                                    <?php foreach (
                                        $subjects as $subject
                                    ): ?>


                                        <option
                                            value="<?= (int) $subject["id"] ?>"
                                            <?= (
                                                isset($_POST["subject_id"]) &&
                                                (int) $_POST["subject_id"] ===
                                                (int) $subject["id"]
                                            )
                                                ? "selected"
                                                : "" ?>
                                        >


                                            <?= htmlspecialchars(
                                                $subject["subject_code"]
                                            ) ?>

                                            —

                                            <?= htmlspecialchars(
                                                $subject["subject_name"]
                                            ) ?>


                                        </option>


                                    <?php endforeach; ?>


                                </select>


                            </div>


                            <!-- DESCRIPTION -->

                            <div class="page-form-group">


                                <label>
                                    Description / Instructions
                                </label>


                                <textarea
                                    name="description"
                                    rows="5"
                                    placeholder="Enter examination instructions or description..."
                                ><?= htmlspecialchars(
                                    $_POST["description"] ?? ""
                                ) ?></textarea>


                            </div>


                        </div>


                    </div>


                    <!-- =============================================
                         EXAMINATION SETTINGS
                    ============================================== -->

                    <div class="form-card">


                        <div class="form-card-header">


                            <div class="form-card-icon purple">

                                <i class="fa-solid fa-sliders"></i>

                            </div>


                            <div>

                                <h3>
                                    Examination Settings
                                </h3>

                                <p>
                                    Configure the examination duration
                                    and grading requirements.
                                </p>

                            </div>


                        </div>


                        <div class="form-card-body">


                            <div class="form-grid">


                                <!-- DURATION -->

                                <div class="page-form-group">


                                    <label>

                                        Duration (Minutes)

                                        <span class="required">
                                            *
                                        </span>

                                    </label>


                                    <input
                                        type="number"
                                        name="duration"
                                        min="1"
                                        placeholder="60"
                                        value="<?= htmlspecialchars(
                                            $_POST["duration"] ?? "60"
                                        ) ?>"
                                        required
                                    >


                                    <small class="field-help">
                                        Maximum time students have
                                        to complete the examination.
                                    </small>


                                </div>


                                <!-- PASS MARK -->

                                <div class="page-form-group">


                                    <label>

                                        Pass Mark (%)

                                        <span class="required">
                                            *
                                        </span>

                                    </label>


                                    <input
                                        type="number"
                                        name="pass_mark"
                                        min="0"
                                        max="100"
                                        step="0.01"
                                        value="<?= htmlspecialchars(
                                            $_POST["pass_mark"] ?? "50"
                                        ) ?>"
                                        required
                                    >


                                    <small class="field-help">
                                        Percentage required for a student
                                        to pass this examination.
                                    </small>


                                </div>


                            </div>


                            <!-- STATUS -->

                            <div class="page-form-group">


                                <label>
                                    Examination Status
                                </label>


                                <input
                                    type="text"
                                    value="Draft"
                                    disabled
                                >


                                <small class="field-help">

                                    New teacher examinations are created
                                    as drafts. Add questions before
                                    activating the examination.

                                </small>


                            </div>


                        </div>


                    </div>


                    <!-- =============================================
                         AVAILABILITY
                    ============================================== -->

                    <div class="form-card">


                        <div class="form-card-header">


                            <div class="form-card-icon green">

                                <i class="fa-solid fa-calendar-days"></i>

                            </div>


                            <div>

                                <h3>
                                    Availability
                                </h3>

                                <p>
                                    Set when students will be allowed
                                    to access this examination.
                                </p>

                            </div>


                        </div>


                        <div class="form-card-body">


                            <div class="form-grid">


                                <!-- START -->

                                <div class="page-form-group">


                                    <label>
                                        Start Date & Time
                                    </label>


                                    <input
                                        type="datetime-local"
                                        name="start_time"
                                        value="<?= htmlspecialchars(
                                            $_POST["start_time"] ?? ""
                                        ) ?>"
                                    >


                                </div>


                                <!-- END -->

                                <div class="page-form-group">


                                    <label>
                                        End Date & Time
                                    </label>


                                    <input
                                        type="datetime-local"
                                        name="end_time"
                                        value="<?= htmlspecialchars(
                                            $_POST["end_time"] ?? ""
                                        ) ?>"
                                    >


                                </div>


                            </div>


                            <div class="info-box">


                                <i class="fa-solid fa-circle-info"></i>


                                <div>


                                    <strong>
                                        Exam availability
                                    </strong>


                                    <p>
                                        If dates are provided, students
                                        will only be able to access the
                                        active examination during this period.
                                    </p>


                                </div>


                            </div>


                        </div>


                    </div>


                    <!-- =============================================
                         BUTTONS
                    ============================================== -->

                    <div class="exam-form-actions">


                        <a
                            href="examinations.php"
                            class="secondary-link-button"
                        >

                            <i class="fa-solid fa-arrow-left"></i>

                            Cancel

                        </a>


                        <button
                            type="submit"
                            class="primary-button"
                        >

                            <i class="fa-solid fa-arrow-right"></i>

                            Create & Add Questions

                        </button>


                    </div>


                </form>


            <?php endif; ?>


        </section>


    </main>


</div>


<script>


/*
|--------------------------------------------------------------------------
| MOBILE SIDEBAR
|--------------------------------------------------------------------------
*/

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