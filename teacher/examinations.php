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


/*
|--------------------------------------------------------------------------
| ACTIVATE EXAMINATION
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["activate_exam"])
) {

    $exam_id = filter_input(
        INPUT_POST,
        "exam_id",
        FILTER_VALIDATE_INT
    );

    if (!$exam_id) {
        header("Location: examinations.php?error=invalid_exam");
        exit;
    }

    /*
     * IMPORTANT:
     * A teacher may activate only an examination
     * that belongs to that teacher.
     */

    $stmt = $pdo->prepare("
        SELECT id, status
        FROM exams
        WHERE id = ?
        AND created_by = ?
        LIMIT 1
    ");

    $stmt->execute([
        $exam_id,
        $teacher_id
    ]);

    $examToActivate = $stmt->fetch();

    if (!$examToActivate) {
        header("Location: examinations.php?error=exam_not_found");
        exit;
    }

    if ($examToActivate["status"] !== "draft") {
        header("Location: examinations.php?error=not_draft");
        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | CHECK QUESTIONS
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM questions
        WHERE exam_id = ?
    ");

    $stmt->execute([$exam_id]);

    $questionCount = (int) $stmt->fetchColumn();

    if ($questionCount < 1) {
        header("Location: examinations.php?error=no_questions");
        exit;
    }


    /*
    |--------------------------------------------------------------------------
    | ACTIVATE
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE exams
        SET status = 'active'
        WHERE id = ?
        AND created_by = ?
        AND status = 'draft'
    ");

    $stmt->execute([
        $exam_id,
        $teacher_id
    ]);

    header("Location: examinations.php?activated=1");
    exit;
}


/*
|--------------------------------------------------------------------------
| GET THIS TEACHER'S EXAMINATIONS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("

    SELECT

        exams.id,
        exams.title,
        exams.description,
        exams.duration,
        exams.total_marks,
        exams.pass_mark,
        exams.start_time,
        exams.end_time,
        exams.status,
        exams.created_at,

        subjects.subject_name,
        subjects.subject_code,

        (
            SELECT COUNT(*)
            FROM questions
            WHERE questions.exam_id = exams.id
        ) AS question_count

    FROM exams

    INNER JOIN subjects
        ON exams.subject_id = subjects.id

    WHERE exams.created_by = ?

    ORDER BY exams.created_at DESC

");

$stmt->execute([$teacher_id]);

$exams = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| SUMMARY
|--------------------------------------------------------------------------
*/

$total_exams = count($exams);

$draft_exams = count(
    array_filter(
        $exams,
        fn($exam) => $exam["status"] === "draft"
    )
);

$active_exams = count(
    array_filter(
        $exams,
        fn($exam) => $exam["status"] === "active"
    )
);

$closed_exams = count(
    array_filter(
        $exams,
        fn($exam) => $exam["status"] === "closed"
    )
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
        Examinations | Teacher Portal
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

                <h2>ExamPortal</h2>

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


        <!-- TOP BAR -->

        <header class="topbar">


            <div class="topbar-left">


                <button
                    class="menu-button"
                    id="menuButton"
                >

                    <i class="fa-solid fa-bars"></i>

                </button>


                <div>

                    <h1>
                        Examination Management
                    </h1>

                    <p>
                        Create and manage your online assessments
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
             PAGE CONTENT
        ====================================================== -->

        <section class="dashboard-content">


            <!-- PAGE HEADING -->

            <div class="page-heading">


                <div>

                    <h2>
                        My Examinations
                    </h2>

                    <p>
                        Create, manage and prepare your examinations.
                    </p>

                </div>


                <a
                    href="create_exam.php"
                    class="primary-button"
                >

                    <i class="fa-solid fa-plus"></i>

                    Create Examination

                </a>


            </div>


            <!-- =================================================
                 SUCCESS MESSAGES
            ================================================== -->

            <?php if (
                isset($_GET["created"]) &&
                $_GET["created"] === "1"
            ): ?>

                <div class="page-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    Examination created successfully.

                </div>

            <?php endif; ?>


            <?php if (
                isset($_GET["updated"]) &&
                $_GET["updated"] === "1"
            ): ?>

                <div class="page-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    Examination updated successfully.

                </div>

            <?php endif; ?>


            <?php if (
                isset($_GET["activated"]) &&
                $_GET["activated"] === "1"
            ): ?>

                <div class="page-alert success">

                    <i class="fa-solid fa-circle-check"></i>

                    Examination activated successfully.
                    Students can now access it.

                </div>

            <?php endif; ?>


            <!-- =================================================
                 ERROR MESSAGES
            ================================================== -->

            <?php if (isset($_GET["error"])): ?>

                <div
                    class="page-alert"
                    style="
                        background:#4a1010;
                        color:#ffb4b4;
                        border:1px solid #7f1d1d;
                    "
                >

                    <i class="fa-solid fa-circle-exclamation"></i>

                    <?php

                    $messages = [

                        "invalid_exam" =>
                            "Invalid examination selected.",

                        "exam_not_found" =>
                            "The examination could not be found or does not belong to your account.",

                        "not_draft" =>
                            "Only draft examinations can be activated.",

                        "no_questions" =>
                            "Add at least one question before activating this examination."

                    ];

                    echo htmlspecialchars(
                        $messages[
                            $_GET["error"]
                        ] ?? "Unable to process the examination."
                    );

                    ?>

                </div>

            <?php endif; ?>


            <!-- =================================================
                 SUMMARY CARDS
            ================================================== -->

            <div class="exam-summary-grid">


                <!-- TOTAL -->

                <div class="exam-summary-card">

                    <div class="exam-summary-icon blue">

                        <i class="fa-solid fa-file-lines"></i>

                    </div>

                    <div>

                        <span>
                            My Exams
                        </span>

                        <strong>
                            <?= $total_exams ?>
                        </strong>

                    </div>

                </div>


                <!-- DRAFT -->

                <div class="exam-summary-card">

                    <div class="exam-summary-icon orange">

                        <i class="fa-solid fa-pen-ruler"></i>

                    </div>

                    <div>

                        <span>
                            Draft
                        </span>

                        <strong>
                            <?= $draft_exams ?>
                        </strong>

                    </div>

                </div>


                <!-- ACTIVE -->

                <div class="exam-summary-card">

                    <div class="exam-summary-icon green">

                        <i class="fa-solid fa-circle-play"></i>

                    </div>

                    <div>

                        <span>
                            Active
                        </span>

                        <strong>
                            <?= $active_exams ?>
                        </strong>

                    </div>

                </div>


                <!-- CLOSED -->

                <div class="exam-summary-card">

                    <div class="exam-summary-icon red">

                        <i class="fa-solid fa-circle-stop"></i>

                    </div>

                    <div>

                        <span>
                            Closed
                        </span>

                        <strong>
                            <?= $closed_exams ?>
                        </strong>

                    </div>

                </div>


            </div>


            <!-- =================================================
                 EXAMINATION TABLE
            ================================================== -->

            <div class="table-card">


                <div class="table-header">


                    <div>

                        <h3>
                            My Examinations
                        </h3>

                        <p>

                            <?= $total_exams ?>

                            examination<?= $total_exams === 1
                                ? ""
                                : "s" ?>

                            created by you

                        </p>

                    </div>


                    <div class="search-box">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="text"
                            id="examSearch"
                            placeholder="Search examinations..."
                            onkeyup="searchExams()"
                        >

                    </div>


                </div>


                <?php if (empty($exams)): ?>


                    <!-- NO EXAMS -->

                    <div class="large-empty-state">


                        <div class="empty-circle">

                            <i class="fa-solid fa-file-circle-plus"></i>

                        </div>


                        <h3>
                            No examinations yet
                        </h3>


                        <p>
                            You have not created an examination yet.
                            Create your first assessment to get started.
                        </p>


                        <a
                            href="create_exam.php"
                            class="primary-button"
                        >

                            <i class="fa-solid fa-plus"></i>

                            Create First Examination

                        </a>


                    </div>


                <?php else: ?>


                    <div class="table-responsive">


                        <table id="examsTable">


                            <thead>

                                <tr>

                                    <th>
                                        Examination
                                    </th>

                                    <th>
                                        Subject
                                    </th>

                                    <th>
                                        Questions
                                    </th>

                                    <th>
                                        Duration
                                    </th>

                                    <th>
                                        Marks
                                    </th>

                                    <th>
                                        Pass Mark
                                    </th>

                                    <th>
                                        Status
                                    </th>

                                    <th>
                                        Actions
                                    </th>

                                </tr>

                            </thead>


                            <tbody>


                            <?php foreach ($exams as $exam): ?>


                                <tr>


                                    <!-- EXAMINATION -->

                                    <td>

                                        <div class="exam-table-title">


                                            <div class="table-icon">

                                                <i class="fa-solid fa-file-lines"></i>

                                            </div>


                                            <div>

                                                <strong>

                                                    <?= htmlspecialchars(
                                                        $exam["title"]
                                                    ) ?>

                                                </strong>


                                                <small>

                                                    Created

                                                    <?= date(
                                                        "d M Y",
                                                        strtotime(
                                                            $exam["created_at"]
                                                        )
                                                    ) ?>

                                                </small>

                                            </div>


                                        </div>

                                    </td>


                                    <!-- SUBJECT -->

                                    <td>

                                        <span class="subject-code">

                                            <?= htmlspecialchars(
                                                $exam["subject_code"]
                                            ) ?>

                                        </span>


                                        <small class="subject-table-name">

                                            <?= htmlspecialchars(
                                                $exam["subject_name"]
                                            ) ?>

                                        </small>

                                    </td>


                                    <!-- QUESTIONS -->

                                    <td>

                                        <?= (int) $exam["question_count"] ?>

                                    </td>


                                    <!-- DURATION -->

                                    <td>

                                        <?= (int) $exam["duration"] ?>

                                        min

                                    </td>


                                    <!-- MARKS -->

                                    <td>

                                        <?= number_format(
                                            (float) $exam["total_marks"],
                                            2
                                        ) ?>

                                    </td>


                                    <!-- PASS MARK -->

                                    <td>

                                        <?= number_format(
                                            (float) $exam["pass_mark"],
                                            0
                                        ) ?>%

                                    </td>


                                    <!-- STATUS -->

                                    <td>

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

                                    </td>


                                    <!-- ACTIONS -->

                                    <td>


                                        <div class="exam-actions">


                                            <!-- QUESTIONS -->

                                            <a
                                                href="questions.php?exam_id=<?= (int) $exam["id"] ?>"
                                                class="exam-action-button"
                                                title="Manage Questions"
                                            >

                                                <i class="fa-solid fa-circle-question"></i>

                                            </a>


                                            <!-- ACTIVATE -->

                                            <?php if (
                                                $exam["status"] === "draft"
                                            ): ?>


                                                <form
                                                    method="POST"
                                                    action="examinations.php"
                                                    style="display:inline;"
                                                    onsubmit="return confirm(
                                                        'Activate this examination? Students will be able to access it.'
                                                    );"
                                                >

                                                    <input
                                                        type="hidden"
                                                        name="exam_id"
                                                        value="<?= (int) $exam["id"] ?>"
                                                    >


                                                    <button
                                                        type="submit"
                                                        name="activate_exam"
                                                        class="exam-action-button"
                                                        title="Activate Examination"
                                                        style="
                                                            border:0;
                                                            cursor:pointer;
                                                            color:#22c55e;
                                                        "
                                                    >

                                                        <i class="fa-solid fa-circle-play"></i>

                                                    </button>


                                                </form>


                                            <?php endif; ?>


                                            <!-- EDIT -->

                                            <a
                                                href="edit_exam.php?id=<?= (int) $exam["id"] ?>"
                                                class="exam-action-button"
                                                title="Edit Examination"
                                            >

                                                <i class="fa-solid fa-pen"></i>

                                            </a>


                                        </div>


                                    </td>


                                </tr>


                            <?php endforeach; ?>


                            </tbody>


                        </table>


                    </div>


                <?php endif; ?>


            </div>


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


/*
|--------------------------------------------------------------------------
| SEARCH EXAMINATIONS
|--------------------------------------------------------------------------
*/

function searchExams() {

    const input =
        document
            .getElementById("examSearch")
            .value
            .toLowerCase();

    const table =
        document.getElementById("examsTable");

    if (!table) {
        return;
    }

    const rows =
        table
            .getElementsByTagName("tbody")[0]
            .getElementsByTagName("tr");


    for (
        let i = 0;
        i < rows.length;
        i++
    ) {

        const text =
            rows[i]
                .innerText
                .toLowerCase();

        rows[i].style.display =
            text.includes(input)
                ? ""
                : "none";

    }

}


</script>


</body>
</html>