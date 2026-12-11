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
| ADD SUBJECT
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_subject"])) {

    $subject_name = trim($_POST["subject_name"] ?? "");
    $subject_code = strtoupper(trim($_POST["subject_code"] ?? ""));
    $description = trim($_POST["description"] ?? "");

    if ($subject_name === "" || $subject_code === "") {

        $message = "Subject name and subject code are required.";
        $message_type = "error";

    } else {

        $check = $pdo->prepare(
            "SELECT id FROM subjects WHERE subject_code = ?"
        );

        $check->execute([$subject_code]);

        if ($check->fetch()) {

            $message = "A subject with this code already exists.";
            $message_type = "error";

        } else {

            $stmt = $pdo->prepare("
                INSERT INTO subjects
                (
                    subject_name,
                    subject_code,
                    description,
                    created_by
                )
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $subject_name,
                $subject_code,
                $description,
                $_SESSION["user_id"]
            ]);

            $message = "Subject created successfully.";
            $message_type = "success";
        }
    }
}


/*
|--------------------------------------------------------------------------
| DELETE SUBJECT
|--------------------------------------------------------------------------
*/

if (isset($_GET["delete"])) {

    $subject_id = (int) $_GET["delete"];

    $check = $pdo->prepare("
        SELECT COUNT(*)
        FROM exams
        WHERE subject_id = ?
    ");

    $check->execute([$subject_id]);

    $exam_count = $check->fetchColumn();

    if ($exam_count > 0) {

        $message =
            "This subject cannot be deleted because examinations are attached to it.";

        $message_type = "error";

    } else {

        $stmt = $pdo->prepare("
            DELETE FROM subjects
            WHERE id = ?
        ");

        $stmt->execute([$subject_id]);

        $message = "Subject deleted successfully.";
        $message_type = "success";
    }
}


/*
|--------------------------------------------------------------------------
| GET SUBJECTS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        s.id,
        s.subject_name,
        s.subject_code,
        s.description,
        s.created_at,
        u.full_name AS creator,

        (
            SELECT COUNT(*)
            FROM exams e
            WHERE e.subject_id = s.id
        ) AS exam_count

    FROM subjects s

    LEFT JOIN users u
        ON s.created_by = u.id

    ORDER BY s.created_at DESC
");

$subjects = $stmt->fetchAll();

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
        Subjects | ExamPortal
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


            <a href="subjects.php" class="menu-item active">

                <i class="fa-solid fa-book"></i>

                <span>Subjects</span>

            </a>


            <a href="exams.php" class="menu-item">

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

            <a href="../logout.php" class="menu-item logout">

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

                    <h1>Subject Management</h1>

                    <p>
                        Create and manage academic subjects
                    </p>

                </div>


            </div>


            <div class="admin-profile">


                <div class="admin-avatar">

                    <?= strtoupper(
                        substr($_SESSION["full_name"], 0, 1)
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

                    <h2>Subjects</h2>

                    <p>
                        Manage subjects used for examinations
                        and assessments.
                    </p>

                </div>


                <button
                    class="primary-button"
                    onclick="openModal()"
                >

                    <i class="fa-solid fa-plus"></i>

                    Add Subject

                </button>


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


            <!-- SUBJECT TABLE -->

            <div class="table-card">


                <div class="table-header">

                    <div>

                        <h3>Academic Subjects</h3>

                        <p>

                            <?= count($subjects) ?>

                            subject<?= count($subjects) == 1 ? "" : "s" ?>

                            registered

                        </p>

                    </div>


                    <div class="search-box">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="text"
                            id="subjectSearch"
                            placeholder="Search subjects..."
                            onkeyup="searchSubjects()"
                        >

                    </div>


                </div>


                <?php if (empty($subjects)): ?>


                    <div class="large-empty-state">

                        <div class="empty-circle">

                            <i class="fa-solid fa-book-open"></i>

                        </div>

                        <h3>
                            No subjects created
                        </h3>

                        <p>

                            Create your first academic subject
                            to start building examinations.

                        </p>


                        <button
                            class="primary-button"
                            onclick="openModal()"
                        >

                            <i class="fa-solid fa-plus"></i>

                            Create First Subject

                        </button>

                    </div>


                <?php else: ?>


                    <div class="table-responsive">


                        <table id="subjectsTable">


                            <thead>

                            <tr>

                                <th>Subject</th>

                                <th>Code</th>

                                <th>Description</th>

                                <th>Exams</th>

                                <th>Created By</th>

                                <th>Actions</th>

                            </tr>

                            </thead>


                            <tbody>


                            <?php foreach ($subjects as $subject): ?>


                                <tr>


                                    <td>


                                        <div class="subject-name">


                                            <div class="table-icon">

                                                <i class="fa-solid fa-book"></i>

                                            </div>


                                            <strong>

                                                <?= htmlspecialchars(
                                                    $subject["subject_name"]
                                                ) ?>

                                            </strong>


                                        </div>


                                    </td>


                                    <td>

                                        <span class="code-badge">

                                            <?= htmlspecialchars(
                                                $subject["subject_code"]
                                            ) ?>

                                        </span>

                                    </td>


                                    <td class="description-cell">

                                        <?= htmlspecialchars(
                                            $subject["description"]
                                            ?: "No description"
                                        ) ?>

                                    </td>


                                    <td>

                                        <?= (int)$subject["exam_count"] ?>

                                    </td>


                                    <td>

                                        <?= htmlspecialchars(
                                            $subject["creator"]
                                            ?: "System"
                                        ) ?>

                                    </td>


                                    <td>


                                        <a
                                            href="subjects.php?delete=<?= (int)$subject["id"] ?>"
                                            class="delete-button"
                                            onclick="return confirm('Are you sure you want to delete this subject?');"
                                            title="Delete Subject"
                                        >

                                            <i class="fa-solid fa-trash"></i>

                                        </a>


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


<!-- ADD SUBJECT MODAL -->

<div
    class="modal-overlay"
    id="subjectModal"
>


    <div class="modal-box">


        <div class="modal-header">


            <div>

                <h3>Add New Subject</h3>

                <p>
                    Create an academic subject for examinations.
                </p>

            </div>


            <button
                type="button"
                class="close-modal"
                onclick="closeModal()"
            >

                <i class="fa-solid fa-xmark"></i>

            </button>


        </div>


        <form method="POST">


            <div class="modal-body">


                <div class="page-form-group">

                    <label>
                        Subject Name
                    </label>

                    <input
                        type="text"
                        name="subject_name"
                        placeholder="Example: Mathematics"
                        required
                    >

                </div>


                <div class="page-form-group">

                    <label>
                        Subject Code
                    </label>

                    <input
                        type="text"
                        name="subject_code"
                        placeholder="Example: MAT101"
                        required
                    >

                </div>


                <div class="page-form-group">

                    <label>
                        Description
                    </label>

                    <textarea
                        name="description"
                        rows="4"
                        placeholder="Brief description of the subject..."
                    ></textarea>

                </div>


            </div>


            <div class="modal-footer">


                <button
                    type="button"
                    class="secondary-button"
                    onclick="closeModal()"
                >

                    Cancel

                </button>


                <button
                    type="submit"
                    name="add_subject"
                    class="primary-button"
                >

                    <i class="fa-solid fa-plus"></i>

                    Create Subject

                </button>


            </div>


        </form>


    </div>


</div>


<script>

const modal =
    document.getElementById("subjectModal");


function openModal() {

    modal.classList.add("show");

}


function closeModal() {

    modal.classList.remove("show");

}


window.onclick = function(event) {

    if (event.target === modal) {

        closeModal();

    }

};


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


function searchSubjects() {

    const input =
        document.getElementById("subjectSearch");

    const filter =
        input.value.toLowerCase();

    const table =
        document.getElementById("subjectsTable");

    if (!table) {
        return;
    }

    const rows =
        table.getElementsByTagName("tbody")[0]
            .getElementsByTagName("tr");


    for (let i = 0; i < rows.length; i++) {

        const text =
            rows[i].innerText.toLowerCase();

        rows[i].style.display =
            text.includes(filter)
                ? ""
                : "none";
    }

}

</script>


<?php if (
    isset($_GET["action"]) &&
    $_GET["action"] === "add"
): ?>

<script>

openModal();

</script>

<?php endif; ?>


</body>
</html>