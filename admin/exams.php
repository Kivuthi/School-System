<?php



session_start();

require_once "../includes/config.php";



if (

    !isset($_SESSION["user_id"]) ||

    ($_SESSION["role"] ?? "") !== "admin"

) {

    header("Location: ../login.php");

    exit;

}





// Protect examination status changes against CSRF.
if (empty($_SESSION['exam_status_csrf'])) {
    $_SESSION['exam_status_csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['exam_status_csrf'], $token)) {
        header('Location: exams.php?error=csrf');
        exit;
    }
    $actions = [
        'activate_exam' => ['draft', 'active', 'activated'],
        'close_exam' => ['active', 'closed', 'closed'],
        'reopen_exam' => ['closed', 'active', 'reopened'],
    ];
    $selected = array_intersect(array_keys($actions), array_keys($_POST));
    $exam_id = filter_input(INPUT_POST, 'exam_id', FILTER_VALIDATE_INT);
    if (count($selected) !== 1 || !$exam_id || $exam_id < 1) {
        header('Location: exams.php?error=invalid_exam');
        exit;
    }
    [$from, $to, $notice] = $actions[reset($selected)];
    $stmt = $pdo->prepare('SELECT status FROM exams WHERE id = ?');
    $stmt->execute([$exam_id]);
    $status = $stmt->fetchColumn();
    if ($status === false || $status !== $from) {
        header('Location: exams.php?error=status_changed');
        exit;
    }
    if ($to === 'active') {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE exam_id = ?');
        $stmt->execute([$exam_id]);
        if ((int)$stmt->fetchColumn() < 1) {
            header('Location: exams.php?error=no_questions');
            exit;
        }
    }
    $stmt = $pdo->prepare('UPDATE exams SET status = ? WHERE id = ? AND status = ?');
    $stmt->execute([$to, $exam_id, $from]);
    header('Location: exams.php?' . ($stmt->rowCount() === 1 ? $notice . '=1' : 'error=status_changed'));
    exit;
}

/*
|--------------------------------------------------------------------------
| GET EXAMINATIONS
|--------------------------------------------------------------------------
*/



$stmt = $pdo->query("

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



        users.full_name AS creator_name



    FROM exams



    INNER JOIN subjects

        ON exams.subject_id = subjects.id



    LEFT JOIN users

        ON exams.created_by = users.id



    ORDER BY exams.created_at DESC

");



$exams = $stmt->fetchAll();



?>



<!DOCTYPE html>

<html lang="en">



<head>



    <meta charset="UTF-8">



    <meta

        name="viewport"

        content="width=device-width, initial-scale=1.0"

    >



    <title>Examinations | ExamPortal</title>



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



            <p class="menu-heading">OVERVIEW</p>



            <a href="dashboard.php" class="menu-item">

                <i class="fa-solid fa-table-columns"></i>

                <span>Dashboard</span>

            </a>





            <p class="menu-heading">

                USER MANAGEMENT

            </p>



            <a href="students.php" class="menu-item">

                <i class="fa-solid fa-user-graduate"></i>

                <span>Students</span>

            </a>



            <a href="teachers.php" class="menu-item">

                <i class="fa-solid fa-chalkboard-user"></i>

                <span>Teachers</span>

            </a>





            <p class="menu-heading">

                EXAM MANAGEMENT

            </p>



            <a href="subjects.php" class="menu-item">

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



            <a href="questions.php" class="menu-item">

                <i class="fa-solid fa-circle-question"></i>

                <span>Question Bank</span>

            </a>





            <p class="menu-heading">

                REPORTS

            </p>



            <a href="results.php" class="menu-item">

                <i class="fa-solid fa-chart-column"></i>

                <span>Results</span>

            </a>



            <a href="reports.php" class="menu-item">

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

                    class="menu-button"

                    id="menuButton"

                >

                    <i class="fa-solid fa-bars"></i>

                </button>



                <div>

                    <h1>Examination Management</h1>

                    <p>

                        Create and manage online assessments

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



                    <span>Administrator</span>



                </div>



            </div>



        </header>





        <section class="dashboard-content">



            <div class="page-heading">



                <div>



                    <h2>Examinations</h2>



                    <p>

                        Manage examinations, schedules,

                        questions and assessment status.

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





            <?php if (

                isset($_GET["created"]) &&

                $_GET["created"] == "1"

            ): ?>



                <div class="page-alert success">



                    <i class="fa-solid fa-circle-check"></i>



                    Examination created successfully.



                </div>



            <?php endif; ?>

            <?php if (isset($_GET["activated"]) && $_GET["activated"] === "1"): ?>
                <div class="page-alert success">
                    <i class="fa-solid fa-circle-check"></i>
                    Examination activated successfully, subject to its availability dates.
                </div>
            <?php endif; ?>

            <?php if (($_GET['closed'] ?? '') === '1'): ?>
                <div class="page-alert success"><i class="fa-solid fa-circle-check"></i> Examination closed successfully.</div>
            <?php endif; ?>
            <?php if (($_GET['reopened'] ?? '') === '1'): ?>
                <div class="page-alert success"><i class="fa-solid fa-circle-check"></i> Examination reopened successfully, subject to its availability dates.</div>
            <?php endif; ?>

            <?php if (isset($_GET["error"])): ?>
                <div class="page-alert" style="background:#4a1010;color:#ffb4b4;border:1px solid #7f1d1d;">
                    <i class="fa-solid fa-circle-exclamation"></i>
                    <?php
                    $messages = [
                        "csrf" => "Security token expired. Please try again.",
                        "status_changed" => "Examination not found or its status has changed. Please try again.",
                        "invalid_exam" => "Invalid examination selected.",
                        "exam_not_found" => "The examination could not be found.",
                        "not_draft" => "Only draft examinations can be activated.",
                        "no_questions" => "Add at least one question before activating this examination."
                    ];
                    echo htmlspecialchars($messages[is_string($_GET["error"]) ? $_GET["error"] : ""] ?? "Unable to update the examination.");
                    ?>
                </div>
            <?php endif; ?>



            <!-- SUMMARY CARDS -->



            <div class="exam-summary-grid">



                <div class="exam-summary-card">



                    <div class="exam-summary-icon blue">



                        <i class="fa-solid fa-file-lines"></i>



                    </div>



                    <div>



                        <span>Total Exams</span>



                        <strong>

                            <?= count($exams) ?>

                        </strong>



                    </div>



                </div>





                <div class="exam-summary-card">



                    <div class="exam-summary-icon orange">



                        <i class="fa-solid fa-pen-ruler"></i>



                    </div>



                    <div>



                        <span>Draft</span>



                        <strong>



                            <?= count(

                                array_filter(

                                    $exams,

                                    fn($exam) =>

                                        $exam["status"] === "draft"

                                )

                            ) ?>



                        </strong>



                    </div>



                </div>





                <div class="exam-summary-card">



                    <div class="exam-summary-icon green">



                        <i class="fa-solid fa-circle-play"></i>



                    </div>



                    <div>



                        <span>Active</span>



                        <strong>



                            <?= count(

                                array_filter(

                                    $exams,

                                    fn($exam) =>

                                        $exam["status"] === "active"

                                )

                            ) ?>



                        </strong>



                    </div>



                </div>





                <div class="exam-summary-card">



                    <div class="exam-summary-icon red">



                        <i class="fa-solid fa-circle-stop"></i>



                    </div>



                    <div>



                        <span>Closed</span>



                        <strong>



                            <?= count(

                                array_filter(

                                    $exams,

                                    fn($exam) =>

                                        $exam["status"] === "closed"

                                )

                            ) ?>



                        </strong>



                    </div>



                </div>



            </div>





            <!-- EXAM TABLE -->



            <div class="table-card">



                <div class="table-header">



                    <div>



                        <h3>All Examinations</h3>



                        <p>



                            <?= count($exams) ?>



                            examination<?= count($exams) === 1 ? "" : "s" ?>



                            registered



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



                    <div class="large-empty-state">



                        <div class="empty-circle">



                            <i class="fa-solid fa-file-circle-plus"></i>



                        </div>



                        <h3>

                            No examinations yet

                        </h3>



                        <p>

                            Create your first examination

                            to begin building assessments.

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

                                <th>Examination</th>

                                <th>Subject</th>

                                <th>Duration</th>

                                <th>Marks</th>

                                <th>Pass Mark</th>

                                <th>Status</th>

                                <th>Actions</th>

                            </tr>



                            </thead>





                            <tbody>



                            <?php foreach ($exams as $exam): ?>



                                <tr>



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





                                    <td>



                                        <?= (int)$exam["duration"] ?>



                                        min



                                    </td>





                                    <td>



                                        <?= number_format(

                                            (float)$exam["total_marks"],

                                            0

                                        ) ?>



                                    </td>





                                    <td>



                                        <?= number_format(

                                            (float)$exam["pass_mark"],

                                            0

                                        ) ?>%



                                    </td>





                                    <td>



                                        <span

                                            class="exam-status <?= htmlspecialchars(

                                                $exam["status"]

                                            ) ?>"

                                        >



                                            <?= ucfirst(

                                                htmlspecialchars(

                                                    $exam["status"]

                                                )

                                            ) ?>



                                        </span>



                                    </td>





                                    <td>



                                        <div class="exam-actions">



                                            <a

                                                href="questions.php?exam_id=<?= (int)$exam["id"] ?>"

                                                class="exam-action-button"

                                                title="Manage Questions"

                                            >



                                                <i class="fa-solid fa-circle-question"></i>



                                            </a>





                                            <?php if ($exam["status"] === "draft"): ?>
                                                <form method="POST" action="exams.php" style="display:inline;" onsubmit="return confirm('Activate this examination? Students will be able to access it.');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['exam_status_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="exam_id" value="<?= (int)$exam["id"] ?>">
                                                    <button
                                                        type="submit"
                                                        name="activate_exam"
                                                        class="exam-action-button"
                                                        title="Activate Examination"
                                                        style="border:0;cursor:pointer;color:#22c55e;"
                                                    >
                                                        <i class="fa-solid fa-circle-play"></i>
                                                    </button>
                                                </form>
                                            <?php elseif ($exam['status'] === 'active' || $exam['status'] === 'closed'): ?>
                                                <?php $isActive = $exam['status'] === 'active'; ?>
                                                <form method="POST" action="exams.php" style="display:inline;" onsubmit="return confirm('<?= $isActive ? 'Close this examination? New attempts will be blocked.' : 'Reopen this examination? Existing availability dates still apply.' ?>');">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['exam_status_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="exam_id" value="<?= (int)$exam['id'] ?>">
                                                    <button type="submit" name="<?= $isActive ? 'close_exam' : 'reopen_exam' ?>" class="exam-action-button" title="<?= $isActive ? 'Close Examination' : 'Reopen Examination' ?>" aria-label="<?= $isActive ? 'Close Examination' : 'Reopen Examination' ?>" style="border:0;cursor:pointer;color:<?= $isActive ? '#ef4444' : '#22c55e' ?>;">
                                                        <i class="fa-solid <?= $isActive ? 'fa-circle-stop' : 'fa-circle-play' ?>"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <a

                                                href="edit_exam.php?id=<?= (int)$exam["id"] ?>"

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





    for (let i = 0; i < rows.length; i++) {



        const text =

            rows[i].innerText.toLowerCase();



        rows[i].style.display =

            text.includes(input)

                ? ""

                : "none";



    }



}



</script>



</body>

</html>