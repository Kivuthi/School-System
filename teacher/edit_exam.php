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
| GET EXAM ID
|--------------------------------------------------------------------------
*/

$exam_id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$exam_id) {
    header("Location: examinations.php?error=invalid_exam");
    exit;
}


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
| GET TEACHER'S EXAMINATION
|--------------------------------------------------------------------------
|
| created_by protection is important.
| A teacher cannot edit another teacher's or administrator's examination.
|
*/

$stmt = $pdo->prepare("
    SELECT
        exams.*,
        subjects.subject_name,
        subjects.subject_code
    FROM exams

    INNER JOIN subjects
        ON exams.subject_id = subjects.id

    WHERE exams.id = ?
    AND exams.created_by = ?

    LIMIT 1
");

$stmt->execute([
    $exam_id,
    $teacher_id
]);

$exam = $stmt->fetch();


/*
|--------------------------------------------------------------------------
| EXAM DOES NOT EXIST / DOES NOT BELONG TO TEACHER
|--------------------------------------------------------------------------
*/

if (!$exam) {

    header(
        "Location: examinations.php?error=exam_not_found"
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| UPDATE EXAMINATION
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
        | VERIFY SUBJECT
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
                    | UPDATE EXAM
                    |--------------------------------------------------------------------------
                    |
                    | Notice that status is NOT updated here.
                    |
                    | Draft -> Active is controlled from examinations.php.
                    | This prevents accidentally publishing an examination
                    | while editing its basic details.
                    |
                    */

                    $stmt = $pdo->prepare("
                        UPDATE exams

                        SET
                            subject_id = ?,
                            title = ?,
                            description = ?,
                            duration = ?,
                            pass_mark = ?,
                            start_time = ?,
                            end_time = ?

                        WHERE id = ?
                        AND created_by = ?
                    ");


                    $stmt->execute([

                        $subject_id,
                        $title,
                        $description,
                        $duration,
                        $pass_mark,
                        $start_db,
                        $end_db,

                        $exam_id,
                        $teacher_id

                    ]);


                    /*
                    |--------------------------------------------------------------------------
                    | SUCCESS
                    |--------------------------------------------------------------------------
                    */

                    header(
                        "Location: examinations.php?updated=1"
                    );

                    exit;


                } catch (PDOException $e) {

                    $message =
                        "Unable to update the examination. Please try again.";

                    $message_type = "error";

                }

            }

        }

    }

}


/*
|--------------------------------------------------------------------------
| FORM VALUES
|--------------------------------------------------------------------------
|
| If validation failed, keep what the teacher entered.
| Otherwise display values currently stored in the database.
|
*/

$form_title =
    $_POST["title"]
    ?? $exam["title"];

$form_subject =
    isset($_POST["subject_id"])
        ? (int) $_POST["subject_id"]
        : (int) $exam["subject_id"];

$form_description =
    $_POST["description"]
    ?? $exam["description"];

$form_duration =
    $_POST["duration"]
    ?? $exam["duration"];

$form_pass_mark =
    $_POST["pass_mark"]
    ?? $exam["pass_mark"];


/*
|--------------------------------------------------------------------------
| FORMAT DATABASE DATE FOR datetime-local
|--------------------------------------------------------------------------
*/

function formatDateTimeLocal($value)
{
    if (
        $value === null ||
        $value === ""
    ) {
        return "";
    }

    return date(
        "Y-m-d\TH:i",
        strtotime($value)
    );
}


$form_start_time =
    isset($_POST["start_time"])
        ? $_POST["start_time"]
        : formatDateTimeLocal(
            $exam["start_time"]
        );


$form_end_time =
    isset($_POST["end_time"])
        ? $_POST["end_time"]
        : formatDateTimeLocal(
            $exam["end_time"]
        );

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
        Edit Examination | Teacher Portal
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

        .edit-exam-notice {
            display: flex;
            align-items: flex-start;
            gap: 14px;

            padding: 16px 18px;
            margin-bottom: 24px;

            border-radius: 12px;

            border:
                1px solid rgba(
                    59,
                    130,
                    246,
                    .25
                );

            background:
                rgba(
                    37,
                    99,
                    235,
                    .08
                );
        }


        .edit-exam-notice > i {

            color: #60a5fa;
            font-size: 20px;
            margin-top: 2px;

        }


        .edit-exam-notice strong {

            display: block;
            margin-bottom: 5px;

        }


        .edit-exam-notice p {

            margin: 0;

            color: #94a3b8;

            font-size: 13px;

            line-height: 1.6;

        }


        .exam-current-status {

            display: inline-flex;

            align-items: center;

            gap: 8px;

            padding: 8px 12px;

            margin-top: 8px;

            border-radius: 8px;

            background: rgba(255,255,255,.04);

            border: 1px solid rgba(255,255,255,.08);

        }


        .exam-current-status span {

            color: #94a3b8;

            font-size: 12px;

        }


        .exam-current-status strong {

            text-transform: capitalize;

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
                        Edit Examination
                    </h1>

                    <p>
                        Update examination information and settings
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

                    Edit

                </span>


            </div>


            <!-- PAGE HEADING -->

            <div class="page-heading">


                <div>


                    <h2>

                        Edit Examination

                    </h2>


                    <p>

                        <?= htmlspecialchars(
                            $exam["title"]
                        ) ?>

                    </p>


                    <div class="exam-current-status">


                        <span>
                            Current Status:
                        </span>


                        <strong>

                            <?= htmlspecialchars(
                                ucfirst(
                                    $exam["status"]
                                )
                            ) ?>

                        </strong>


                    </div>


                </div>


            </div>


            <!-- NOTICE -->

            <div class="edit-exam-notice">


                <i class="fa-solid fa-circle-info"></i>


                <div>


                    <strong>
                        Examination publishing is managed separately
                    </strong>


                    <p>

                        Editing this page will not automatically
                        activate the examination.

                        Draft examinations must contain at least one
                        question before they can be activated from
                        the Examinations page.

                    </p>


                </div>


            </div>


            <!-- ERROR -->

            <?php if ($message): ?>


                <div
                    class="page-alert <?= htmlspecialchars(
                        $message_type
                    ) ?>"
                >


                    <i class="fa-solid fa-circle-exclamation"></i>


                    <?= htmlspecialchars(
                        $message
                    ) ?>


                </div>


            <?php endif; ?>


            <!-- =================================================
                 EDIT FORM
            ================================================== -->

            <form
                method="POST"
                action="edit_exam.php?id=<?= (int) $exam_id ?>"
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
                                Update the examination name,
                                subject and instructions.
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
                                value="<?= htmlspecialchars(
                                    $form_title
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
                                            (int) $form_subject ===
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
                                $form_description
                            ) ?></textarea>


                        </div>


                    </div>


                </div>


                <!-- =============================================
                     SETTINGS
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
                                Configure duration and grading.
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
                                    value="<?= htmlspecialchars(
                                        $form_duration
                                    ) ?>"
                                    required
                                >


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
                                        $form_pass_mark
                                    ) ?>"
                                    required
                                >


                            </div>


                        </div>


                        <div class="page-form-group">


                            <label>
                                Current Status
                            </label>


                            <input
                                type="text"
                                value="<?= htmlspecialchars(
                                    ucfirst(
                                        $exam["status"]
                                    )
                                ) ?>"
                                disabled
                            >


                            <small class="field-help">

                                Examination status is controlled
                                from the Examinations page.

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
                                Configure when students can access
                                the examination.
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
                                        $form_start_time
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
                                        $form_end_time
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


                    <a
                        href="questions.php?exam_id=<?= (int) $exam_id ?>"
                        class="secondary-link-button"
                    >

                        <i class="fa-solid fa-circle-question"></i>

                        Manage Questions

                    </a>


                    <button
                        type="submit"
                        class="primary-button"
                    >

                        <i class="fa-solid fa-floppy-disk"></i>

                        Save Changes

                    </button>


                </div>


            </form>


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


if (
    menuButton &&
    sidebar
) {

    menuButton.addEventListener(
        "click",
        function () {

            sidebar.classList.toggle(
                "show"
            );

        }
    );

}

</script>


</body>
</html>