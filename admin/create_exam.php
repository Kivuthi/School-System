<?php

session_start();
require_once "../includes/config.php";

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

$message = "";
$message_type = "";


/*
|--------------------------------------------------------------------------
| GET SUBJECTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, subject_name, subject_code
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
        (int)($_POST["subject_id"] ?? 0);

    $title =
        trim($_POST["title"] ?? "");

    $description =
        trim($_POST["description"] ?? "");

    $duration =
        (int)($_POST["duration"] ?? 0);

    $pass_mark =
        (float)($_POST["pass_mark"] ?? 50);

    $start_time =
        trim($_POST["start_time"] ?? "");

    $end_time =
        trim($_POST["end_time"] ?? "");

    $status =
        $_POST["status"] ?? "draft";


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

    } elseif (
        !in_array(
            $status,
            ["draft", "active", "closed"],
            true
        )
    ) {

        $message = "Invalid examination status.";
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
            | CONVERT DATE VALUES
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
            | CHECK END TIME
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


                /*
                |--------------------------------------------------------------------------
                | INSERT EXAM
                |--------------------------------------------------------------------------
                |
                | total_marks begins at zero.
                | Later, when questions are added, we will calculate it.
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
                    (?, ?, ?, ?, 0, ?, ?, ?, ?, ?)
                ");

                $stmt->execute([
                    $subject_id,
                    $title,
                    $description,
                    $duration,
                    $pass_mark,
                    $start_db,
                    $end_db,
                    $status,
                    $_SESSION["user_id"]
                ]);


                $exam_id =
                    $pdo->lastInsertId();


                /*
                |--------------------------------------------------------------------------
                | REDIRECT
                |--------------------------------------------------------------------------
                */

                header(
                    "Location: exams.php?created=1&exam_id="
                    . $exam_id
                );

                exit;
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
        Create Examination | ExamPortal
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

                <span>Administrator</span>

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
                class="menu-item active"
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


        <header class="topbar">

            <div class="topbar-left">

                <button
                    id="menuButton"
                    class="menu-button"
                >

                    <i class="fa-solid fa-bars"></i>

                </button>

                <div>

                    <h1>Create Examination</h1>

                    <p>
                        Configure a new online assessment
                    </p>

                </div>

            </div>


            <div class="admin-profile">

                <div class="admin-avatar">

                    <?= strtoupper(
                        substr(
                            $_SESSION["full_name"],
                            0,
                            1
                        )
                    ) ?>

                </div>

                <div>

                    <strong>

                        <?= htmlspecialchars(
                            $_SESSION["full_name"]
                        ) ?>

                    </strong>

                    <span>
                        Administrator
                    </span>

                </div>

            </div>

        </header>


        <section class="dashboard-content">


            <!-- BREADCRUMB -->

            <div class="exam-breadcrumb">

                <a href="dashboard.php">
                    Dashboard
                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <a href="exams.php">
                    Examinations
                </a>

                <i class="fa-solid fa-chevron-right"></i>

                <span>
                    Create
                </span>

            </div>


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


            <?php if ($message): ?>

                <div
                    class="page-alert <?= htmlspecialchars(
                        $message_type
                    ) ?>"
                >

                    <?= htmlspecialchars($message) ?>

                </div>

            <?php endif; ?>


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
                            You need to create a subject before
                            creating an examination.
                        </p>

                        <a
                            href="subjects.php?action=add"
                            class="primary-button"
                        >

                            Create Subject

                        </a>

                    </div>

                </div>


            <?php else: ?>


                <form
                    method="POST"
                    class="exam-form"
                >


                    <!-- BASIC INFORMATION -->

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


                            <div class="page-form-group">

                                <label>
                                    Examination Title
                                    <span class="required">*</span>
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


                            <div class="page-form-group">

                                <label>
                                    Subject
                                    <span class="required">*</span>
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
                                            value="<?= (int)$subject["id"] ?>"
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


                            <div class="page-form-group">

                                <label>
                                    Description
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


                    <!-- SETTINGS -->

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
                                    Configure duration and grading.
                                </p>

                            </div>

                        </div>


                        <div class="form-card-body">


                            <div class="form-grid">


                                <div class="page-form-group">

                                    <label>
                                        Duration (Minutes)
                                        <span class="required">*</span>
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

                                </div>


                                <div class="page-form-group">

                                    <label>
                                        Pass Mark (%)
                                        <span class="required">*</span>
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

                                </div>

                            </div>


                            <div class="page-form-group">

                                <label>
                                    Examination Status
                                </label>

                                <select name="status">

                                    <option value="draft">
                                        Draft
                                    </option>

                                    <option value="active">
                                        Active
                                    </option>

                                    <option value="closed">
                                        Closed
                                    </option>

                                </select>

                                <small class="field-help">

                                    Draft examinations are not
                                    available to students.

                                </small>

                            </div>


                        </div>

                    </div>


                    <!-- AVAILABILITY -->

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
                                    Set when students can access the exam.
                                </p>

                            </div>

                        </div>


                        <div class="form-card-body">


                            <div class="form-grid">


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
                                        will only be able to access an
                                        active examination during this
                                        period.
                                    </p>

                                </div>

                            </div>


                        </div>

                    </div>


                    <!-- BUTTONS -->

                    <div class="exam-form-actions">

                        <a
                            href="exams.php"
                            class="secondary-link-button"
                        >

                            Cancel

                        </a>


                        <button
                            type="submit"
                            class="primary-button"
                        >

                            <i class="fa-solid fa-floppy-disk"></i>

                            Create Examination

                        </button>

                    </div>


                </form>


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