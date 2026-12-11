<?php
session_start();
require_once "../includes/config.php";
if (!isset($_SESSION["user_id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php"); exit;
}
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);
if (!$id || $id < 1) { http_response_code(400); exit("Invalid examination ID."); }
$stmt = $pdo->prepare("SELECT * FROM exams WHERE id = ?");
$stmt->execute([$id]);
$exam = $stmt->fetch();
if (!$exam) { http_response_code(404); exit("Examination not found."); }
$subjects = $pdo->query("SELECT id, subject_name, subject_code FROM subjects ORDER BY subject_name ASC")->fetchAll();
$_SESSION['edit_exam_csrf'] ??= bin2hex(random_bytes(32));
$message = "";
$message_type = "error";
$values = $exam;
foreach (["start_time", "end_time"] as $field) {
    $values[$field] = empty($exam[$field]) ? "" : str_replace(" ", "T", substr($exam[$field], 0, 16));
}
function examDate(string $value): ?string {
    if ($value === "") return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value);
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) throw new InvalidArgumentException('Invalid examination date.');
    return $date->format('Y-m-d H:i:s');
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['edit_exam_csrf'], $_POST['csrf_token'])) {
        http_response_code(403); exit('Invalid request. Reload the page and try again.');
    }
    foreach (["title", "description", "subject_id", "duration", "pass_mark", "status", "start_time", "end_time"] as $field) {
        $values[$field] = is_string($_POST[$field] ?? null) ? trim($_POST[$field]) : "";
    }
    try {
        $subject_id = filter_var($values['subject_id'], FILTER_VALIDATE_INT);
        $duration = filter_var($values['duration'], FILTER_VALIDATE_INT);
        $pass_mark = filter_var($values['pass_mark'], FILTER_VALIDATE_FLOAT);
        if (!$subject_id || $subject_id < 1 || !$duration || $duration < 1 || $values['title'] === '') throw new InvalidArgumentException('Please complete all required examination fields.');
        if ($pass_mark === false || $pass_mark < 0 || $pass_mark > 100) throw new InvalidArgumentException('Pass mark must be between 0 and 100.');
        if (!in_array($values['status'], ['draft', 'active', 'closed'], true)) throw new InvalidArgumentException('Invalid examination status.');
        $stmt = $pdo->prepare('SELECT id FROM subjects WHERE id = ?');
        $stmt->execute([$subject_id]);
        if (!$stmt->fetch()) throw new InvalidArgumentException('The selected subject does not exist.');
        $start = examDate($values['start_time']);
        $end = examDate($values['end_time']);
        if ($start !== null && $end !== null && $end <= $start) throw new InvalidArgumentException('The examination end time must be after the start time.');
        if ($values['status'] === 'active' && $exam['status'] !== 'active') {
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE exam_id = ?');
            $stmt->execute([$id]);
            if (!(int)$stmt->fetchColumn()) throw new InvalidArgumentException('Add at least one question before activating this examination.');
        }
        $stmt = $pdo->prepare('UPDATE exams SET subject_id=?, title=?, description=?, duration=?, pass_mark=?, start_time=?, end_time=?, status=? WHERE id=?');
        $stmt->execute([$subject_id, $values['title'], $values['description'], $duration, $pass_mark, $start, $end, $values['status'], $id]);
        header('Location: edit_exam.php?id=' . $id . '&updated=1'); exit;
    } catch (InvalidArgumentException $e) { $message = $e->getMessage(); }
    catch (PDOException $e) { error_log($e->getMessage()); $message = 'Unable to save examination. Please try again.'; }
} elseif (($_GET['updated'] ?? '') === '1') {
    $message = 'Examination updated successfully.'; $message_type = 'success';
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
        Edit Examination | ExamPortal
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

                    <h1>Edit Examination</h1>

                    <p>
                        Update an existing online assessment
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
                    Edit
                </span>

            </div>


            <div class="page-heading">

                <div>

                    <h2>
                        Edit Examination
                    </h2>

                    <p>
                        Update the examination details below.
                        Existing questions and total marks will be preserved.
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
                            editing an examination.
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
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['edit_exam_csrf']) ?>">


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
                                        (string)($values["title"] ?? "")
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
                                            value="<?= (int)$subject["id"] ?>" <?= (int)$values["subject_id"] === (int)$subject["id"] ? "selected" : "" ?>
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
                                    (string)($values["description"] ?? "")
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
                                            (string)($values["duration"] ?? "")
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
                                            (string)($values["pass_mark"] ?? "")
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

                                    <option value="draft" <?= $values["status"] === "draft" ? "selected" : "" ?>>
                                        Draft
                                    </option>

                                    <option value="active" <?= $values["status"] === "active" ? "selected" : "" ?>>
                                        Active
                                    </option>

                                    <option value="closed" <?= $values["status"] === "closed" ? "selected" : "" ?>>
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
                                            (string)($values["start_time"] ?? "")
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
                                            (string)($values["end_time"] ?? "")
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

                            Save Changes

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