<?php

session_start();
require_once "../includes/config.php";

if (
    !isset($_SESSION["user_id"]) ||
    $_SESSION["role"] !== "teacher"
) {
    header("Location: ../login.php");
    exit;
}

$teacher_id = (int) $_SESSION["user_id"];
$teacher_name = $_SESSION["full_name"] ?? "Teacher";

/*
|--------------------------------------------------------------------------
| GET TEACHER'S EXAMS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        exams.id,
        exams.title,
        exams.status,
        subjects.subject_name,
        subjects.subject_code
    FROM exams

    INNER JOIN subjects
        ON exams.subject_id = subjects.id

    WHERE exams.created_by = ?

    ORDER BY exams.created_at DESC
");

$stmt->execute([$teacher_id]);

$all_exams = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| SELECT EXAM
|--------------------------------------------------------------------------
*/

$exam_id = isset($_GET["exam_id"])
    ? (int)$_GET["exam_id"]
    : 0;

$exam = null;

if ($exam_id > 0) {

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

    if (!$exam) {
        $exam_id = 0;
    }
}


/*
|--------------------------------------------------------------------------
| FUNCTION: RECALCULATE TOTAL MARKS
|--------------------------------------------------------------------------
*/

function updateExamTotalMarks($pdo, $exam_id)
{
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(marks), 0)
        FROM questions
        WHERE exam_id = ?
    ");

    $stmt->execute([$exam_id]);

    $total = $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        UPDATE exams
        SET total_marks = ?
        WHERE id = ?
    ");

    $stmt->execute([
        $total,
        $exam_id
    ]);
}

/*
|--------------------------------------------------------------------------
| FUNCTION: VERIFY EXAM OWNERSHIP
|--------------------------------------------------------------------------
*/

function teacherOwnsExam($pdo, $exam_id, $teacher_id)
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM exams
        WHERE id = ?
        AND created_by = ?
        LIMIT 1
    ");
    $stmt->execute([$exam_id, $teacher_id]);
    return (bool) $stmt->fetchColumn();
}


/*
|--------------------------------------------------------------------------
| ADD QUESTION
|--------------------------------------------------------------------------
*/

$error = "";

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["add_question"])
) {

    $exam_id =
        (int)($_POST["exam_id"] ?? 0);

    $question_text =
        trim($_POST["question_text"] ?? "");

    $question_type =
        $_POST["question_type"] ?? "multiple_choice";

    $marks =
        (float)($_POST["marks"] ?? 1);


    /*
    |--------------------------------------------------------------------------
    | VALIDATE QUESTION
    |--------------------------------------------------------------------------
    */

    if ($exam_id <= 0) {

        $error = "Please select an examination.";

    } elseif (!teacherOwnsExam($pdo, $exam_id, $teacher_id)) {

        $error = "You are not authorized to modify this examination.";

    } elseif ($question_text === "") {

        $error = "Please enter the question.";

    } elseif (
        !in_array(
            $question_type,
            ["multiple_choice", "true_false"],
            true
        )
    ) {

        $error = "Invalid question type.";

    } elseif ($marks <= 0) {

        $error =
            "Question marks must be greater than zero.";

    } else {

        try {

            $pdo->beginTransaction();


            /*
            |--------------------------------------------------------------------------
            | INSERT QUESTION
            |--------------------------------------------------------------------------
            */

            $stmt = $pdo->prepare("
                INSERT INTO questions
                (
                    exam_id,
                    question_text,
                    question_type,
                    marks
                )
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $exam_id,
                $question_text,
                $question_type,
                $marks
            ]);

            $question_id =
                $pdo->lastInsertId();


            /*
            |--------------------------------------------------------------------------
            | MULTIPLE CHOICE
            |--------------------------------------------------------------------------
            */

            if ($question_type === "multiple_choice") {

                $choices =
                    $_POST["choices"] ?? [];

                $correct_choice =
                    isset($_POST["correct_choice"])
                        ? (int)$_POST["correct_choice"]
                        : -1;


                if (
                    count($choices) !== 4 ||
                    $correct_choice < 0 ||
                    $correct_choice > 3
                ) {

                    throw new Exception(
                        "Please provide four choices and select the correct answer."
                    );
                }


                foreach ($choices as $index => $choice) {

                    $choice =
                        trim($choice);

                    if ($choice === "") {

                        throw new Exception(
                            "All four answer choices are required."
                        );
                    }


                    $is_correct =
                        $index === $correct_choice
                            ? 1
                            : 0;


                    $stmt = $pdo->prepare("
                        INSERT INTO choices
                        (
                            question_id,
                            choice_text,
                            is_correct
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $question_id,
                        $choice,
                        $is_correct
                    ]);
                }

            }


            /*
            |--------------------------------------------------------------------------
            | TRUE / FALSE
            |--------------------------------------------------------------------------
            */

            if ($question_type === "true_false") {

                $correct_tf =
                    $_POST["correct_tf"] ?? "";


                if (
                    !in_array(
                        $correct_tf,
                        ["true", "false"],
                        true
                    )
                ) {

                    throw new Exception(
                        "Please select whether the correct answer is True or False."
                    );
                }


                $tf_choices = [
                    "True",
                    "False"
                ];


                foreach ($tf_choices as $choice) {

                    $is_correct =
                        strtolower($choice) === $correct_tf
                            ? 1
                            : 0;


                    $stmt = $pdo->prepare("
                        INSERT INTO choices
                        (
                            question_id,
                            choice_text,
                            is_correct
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->execute([
                        $question_id,
                        $choice,
                        $is_correct
                    ]);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | UPDATE EXAM TOTAL
            |--------------------------------------------------------------------------
            */

            updateExamTotalMarks(
                $pdo,
                $exam_id
            );


            $pdo->commit();


            header(
                "Location: questions.php?exam_id="
                . $exam_id
                . "&added=1"
            );

            exit;


        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}


/*
|--------------------------------------------------------------------------
| UPDATE QUESTION
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["update_question"])
) {
    $exam_id = (int)($_POST["exam_id"] ?? 0);
    $question_id = (int)($_POST["question_id"] ?? 0);
    $question_text = trim($_POST["question_text"] ?? "");
    $question_type = $_POST["question_type"] ?? "multiple_choice";
    $marks = (float)($_POST["marks"] ?? 1);

    if ($exam_id <= 0 || $question_id <= 0) {
        $error = "Invalid examination or question.";
    } elseif (!teacherOwnsExam($pdo, $exam_id, $teacher_id)) {
        $error = "You are not authorized to modify this examination.";
    } elseif ($question_text === "") {
        $error = "Please enter the question.";
    } elseif (!in_array($question_type, ["multiple_choice", "true_false"], true)) {
        $error = "Invalid question type.";
    } elseif ($marks <= 0) {
        $error = "Question marks must be greater than zero.";
    } else {
        try {
            $pdo->beginTransaction();

            // Make sure the question belongs to the selected examination.
            $stmt = $pdo->prepare("SELECT id FROM questions WHERE id = ? AND exam_id = ?");
            $stmt->execute([$question_id, $exam_id]);
            if (!$stmt->fetchColumn()) {
                throw new Exception("Question not found for this examination.");
            }

            $stmt = $pdo->prepare("
                UPDATE questions
                SET question_text = ?, question_type = ?, marks = ?
                WHERE id = ? AND exam_id = ?
            ");
            $stmt->execute([$question_text, $question_type, $marks, $question_id, $exam_id]);

            // Preserve existing choice IDs whenever possible so historical
            // student_answers.choice_id references remain valid.
            $stmt = $pdo->prepare("
                SELECT id, choice_text, is_correct
                FROM choices
                WHERE question_id = ?
                ORDER BY id ASC
            ");
            $stmt->execute([$question_id]);
            $existing_choices = $stmt->fetchAll();

            if ($question_type === "multiple_choice") {
                $choices = $_POST["choices"] ?? [];
                $correct_choice = isset($_POST["correct_choice"])
                    ? (int)$_POST["correct_choice"] : -1;

                if (count($choices) !== 4 || $correct_choice < 0 || $correct_choice > 3) {
                    throw new Exception("Please provide four choices and select the correct answer.");
                }

                foreach ($choices as $index => $choice) {
                    $choice = trim($choice);

                    if ($choice === "") {
                        throw new Exception("All four answer choices are required.");
                    }

                    $is_correct = $index === $correct_choice ? 1 : 0;

                    if (isset($existing_choices[$index])) {
                        $stmt = $pdo->prepare("
                            UPDATE choices
                            SET choice_text = ?, is_correct = ?
                            WHERE id = ? AND question_id = ?
                        ");
                        $stmt->execute([
                            $choice,
                            $is_correct,
                            $existing_choices[$index]["id"],
                            $question_id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO choices (question_id, choice_text, is_correct)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$question_id, $choice, $is_correct]);
                    }
                }

                // Remove only surplus choices if the old question had more than four.
                // Do not remove choices referenced by historical student answers.
                if (count($existing_choices) > 4) {
                    for ($i = 4; $i < count($existing_choices); $i++) {
                        $choice_id = (int)$existing_choices[$i]["id"];

                        $stmt = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM student_answers
                            WHERE choice_id = ?
                        ");
                        $stmt->execute([$choice_id]);

                        if ((int)$stmt->fetchColumn() === 0) {
                            $stmt = $pdo->prepare("
                                DELETE FROM choices
                                WHERE id = ? AND question_id = ?
                            ");
                            $stmt->execute([$choice_id, $question_id]);
                        }
                    }
                }

            } else {
                $correct_tf = $_POST["correct_tf"] ?? "";

                if (!in_array($correct_tf, ["true", "false"], true)) {
                    throw new Exception("Please select whether the correct answer is True or False.");
                }

                $tf_values = ["True", "False"];

                foreach ($tf_values as $index => $choice) {
                    $is_correct = strtolower($choice) === $correct_tf ? 1 : 0;

                    if (isset($existing_choices[$index])) {
                        $stmt = $pdo->prepare("
                            UPDATE choices
                            SET choice_text = ?, is_correct = ?
                            WHERE id = ? AND question_id = ?
                        ");
                        $stmt->execute([
                            $choice,
                            $is_correct,
                            $existing_choices[$index]["id"],
                            $question_id
                        ]);
                    } else {
                        $stmt = $pdo->prepare("
                            INSERT INTO choices (question_id, choice_text, is_correct)
                            VALUES (?, ?, ?)
                        ");
                        $stmt->execute([$question_id, $choice, $is_correct]);
                    }
                }

                // Multiple-choice -> True/False can leave extra choices.
                // Only delete extras that are not referenced by historical answers.
                if (count($existing_choices) > 2) {
                    for ($i = 2; $i < count($existing_choices); $i++) {
                        $choice_id = (int)$existing_choices[$i]["id"];

                        $stmt = $pdo->prepare("
                            SELECT COUNT(*)
                            FROM student_answers
                            WHERE choice_id = ?
                        ");
                        $stmt->execute([$choice_id]);

                        if ((int)$stmt->fetchColumn() === 0) {
                            $stmt = $pdo->prepare("
                                DELETE FROM choices
                                WHERE id = ? AND question_id = ?
                            ");
                            $stmt->execute([$choice_id, $question_id]);
                        }
                    }
                }
            }

            updateExamTotalMarks($pdo, $exam_id);
            $pdo->commit();
            header("Location: questions.php?exam_id=" . $exam_id . "&updated=1");
            exit;
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $e->getMessage();
        }
    }
}


/*
|--------------------------------------------------------------------------
| DELETE QUESTION
|--------------------------------------------------------------------------
*/

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["delete_question"])
) {
    $delete_exam_id = (int)($_POST["exam_id"] ?? 0);
    $question_id = (int)($_POST["question_id"] ?? 0);

    if (
        $delete_exam_id <= 0 ||
        $question_id <= 0 ||
        !teacherOwnsExam($pdo, $delete_exam_id, $teacher_id)
    ) {
        $error = "You are not authorized to delete this question.";
    } else {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                SELECT id
                FROM questions
                WHERE id = ?
                AND exam_id = ?
                LIMIT 1
            ");
            $stmt->execute([$question_id, $delete_exam_id]);

            if (!$stmt->fetchColumn()) {
                throw new Exception("Question not found for this examination.");
            }

            // Do not delete a question that is already part of submitted history.
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM student_answers
                WHERE question_id = ?
            ");
            $stmt->execute([$question_id]);

            if ((int)$stmt->fetchColumn() > 0) {
                throw new Exception(
                    "This question cannot be deleted because students have already answered it."
                );
            }

            $stmt = $pdo->prepare("
                DELETE FROM choices
                WHERE question_id = ?
            ");
            $stmt->execute([$question_id]);

            $stmt = $pdo->prepare("
                DELETE FROM questions
                WHERE id = ?
                AND exam_id = ?
            ");
            $stmt->execute([$question_id, $delete_exam_id]);

            updateExamTotalMarks($pdo, $delete_exam_id);

            $pdo->commit();

            header(
                "Location: questions.php?exam_id="
                . $delete_exam_id
                . "&deleted=1"
            );
            exit;

        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = $e->getMessage();
        }
    }
}

/*
|--------------------------------------------------------------------------
| LOAD QUESTION FOR EDITING
|--------------------------------------------------------------------------
*/

$edit_question = null;
$edit_choices = [];

if (isset($_GET["edit"]) && $exam_id > 0) {
    $edit_id = (int)$_GET["edit"];
    $stmt = $pdo->prepare("
        SELECT q.*
        FROM questions q
        INNER JOIN exams e ON e.id = q.exam_id
        WHERE q.id = ?
        AND q.exam_id = ?
        AND e.created_by = ?
        LIMIT 1
    ");
    $stmt->execute([$edit_id, $exam_id, $teacher_id]);
    $edit_question = $stmt->fetch();

    if ($edit_question) {
        $stmt = $pdo->prepare("SELECT * FROM choices WHERE question_id = ? ORDER BY id ASC");
        $stmt->execute([$edit_id]);
        $edit_choices = $stmt->fetchAll();
    }
}


/*
|--------------------------------------------------------------------------
| GET QUESTIONS FOR SELECTED EXAM
|--------------------------------------------------------------------------
*/

$questions = [];

if ($exam_id > 0) {

    $stmt = $pdo->prepare("
        SELECT *
        FROM questions
        WHERE exam_id = ?
        ORDER BY id ASC
    ");

    $stmt->execute([
        $exam_id
    ]);

    $questions =
        $stmt->fetchAll();


    /*
    |--------------------------------------------------------------------------
    | GET CHOICES FOR EACH QUESTION
    |--------------------------------------------------------------------------
    */

    foreach ($questions as &$question) {

        $stmt = $pdo->prepare("
            SELECT *
            FROM choices
            WHERE question_id = ?
            ORDER BY id ASC
        ");

        $stmt->execute([
            $question["id"]
        ]);

        $question["choices"] =
            $stmt->fetchAll();
    }

    unset($question);


    /*
    |--------------------------------------------------------------------------
    | REFRESH EXAM DETAILS
    |--------------------------------------------------------------------------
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
    ");

    $stmt->execute([
    $exam_id,
    $teacher_id
]);

    $exam =
        $stmt->fetch();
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

<title>Question Bank | ExamPortal</title>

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
.question-actions{display:flex;align-items:center;gap:8px}.edit-question{width:38px;height:38px;border-radius:8px;background:#3b2bd4;color:#fff;display:inline-flex;align-items:center;justify-content:center;text-decoration:none;transition:.2s}.edit-question:hover{background:#5142e5;transform:translateY(-1px)}.cancel-edit-button{display:inline-flex;align-items:center;gap:8px;margin-left:10px;padding:10px 16px;border:1px solid #475569;border-radius:8px;color:#e2e8f0;text-decoration:none}.cancel-edit-button:hover{background:#1e293b}
</style>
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
            <span>Teacher Portal</span>
        </div>

    </div>


    <nav class="sidebar-menu">

    <p class="menu-heading">OVERVIEW</p>

    <a href="dashboard.php" class="menu-item">
        <i class="fa-solid fa-table-columns"></i>
        <span>Dashboard</span>
    </a>

    <p class="menu-heading">EXAM MANAGEMENT</p>

    <a href="examinations.php" class="menu-item">
        <i class="fa-solid fa-file-pen"></i>
        <span>Examinations</span>
    </a>

    <a href="questions.php" class="menu-item active">
        <i class="fa-solid fa-circle-question"></i>
        <span>Question Bank</span>
    </a>

    <p class="menu-heading">STUDENTS</p>

    <a href="students.php" class="menu-item">
        <i class="fa-solid fa-user-graduate"></i>
        <span>Students</span>
    </a>

    <a href="results.php" class="menu-item">
        <i class="fa-solid fa-chart-column"></i>
        <span>Results</span>
    </a>

    <a href="performance.php" class="menu-item">
        <i class="fa-solid fa-chart-line"></i>
        <span>Performance</span>
    </a>

    <p class="menu-heading">ACCOUNT</p>

    <a href="profile.php" class="menu-item">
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

            <h1>Question Bank</h1>

            <p>
                Create and manage examination questions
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
                Teacher
            </span>

        </div>

    </div>

</header>


<section class="dashboard-content">


<!-- PAGE HEADING -->

<div class="page-heading">

    <div>

        <h2>
            Question Bank
        </h2>

        <p>
            Build questions for your online examinations.
        </p>

    </div>

</div>


<!-- EXAM SELECTOR -->

<div class="question-exam-selector">

    <div>

        <label>
            Select Examination
        </label>

        <select
            id="examSelector"
            onchange="changeExam()"
        >

            <option value="">
                Choose examination...
            </option>

            <?php foreach (
                $all_exams as $item
            ): ?>

                <option
                    value="<?= (int)$item["id"] ?>"
                    <?= $exam_id === (int)$item["id"]
                        ? "selected"
                        : "" ?>
                >

                    <?= htmlspecialchars(
                        $item["subject_code"]
                    ) ?>

                    —

                    <?= htmlspecialchars(
                        $item["title"]
                    ) ?>

                </option>

            <?php endforeach; ?>

        </select>

    </div>

</div>


<?php if ($error): ?>

    <div class="page-alert error">

        <i class="fa-solid fa-circle-exclamation"></i>

        <?= htmlspecialchars($error) ?>

    </div>

<?php endif; ?>


<?php if (isset($_GET["added"])): ?>

    <div class="page-alert success">

        <i class="fa-solid fa-circle-check"></i>

        Question added successfully.

    </div>

<?php endif; ?>


<?php if (isset($_GET["deleted"])): ?>

    <div class="page-alert success">

        <i class="fa-solid fa-trash"></i>

        Question deleted successfully.

    </div>

<?php endif; ?>

<?php if (isset($_GET["updated"])): ?>

    <div class="page-alert success">
        <i class="fa-solid fa-circle-check"></i>
        Question updated successfully.
    </div>

<?php endif; ?>


<?php if (!$exam): ?>


<!-- NO EXAM SELECTED -->

<div class="large-empty-state">

    <div class="empty-circle">

        <i class="fa-solid fa-circle-question"></i>

    </div>

    <h3>
        Select an examination
    </h3>

    <p>
        Choose an examination above to
        create and manage its questions.
    </p>

</div>


<?php else: ?>


<!-- EXAM OVERVIEW -->

<div class="question-exam-banner">

    <div>

        <span class="question-subject">

            <?= htmlspecialchars(
                $exam["subject_code"]
            ) ?>

            —

            <?= htmlspecialchars(
                $exam["subject_name"]
            ) ?>

        </span>

        <h2>

            <?= htmlspecialchars(
                $exam["title"]
            ) ?>

        </h2>

        <p>
            <?= count($questions) ?>

            question<?= count($questions) === 1
                ? ""
                : "s" ?>

            &nbsp; • &nbsp;

            <?= number_format(
                (float)$exam["total_marks"],
                2
            ) ?>

            total marks

            &nbsp; • &nbsp;

            <?= (int)$exam["duration"] ?>

            minutes
        </p>

    </div>


    <div class="question-banner-mark">

        <span>Total Marks</span>

        <strong>

            <?= number_format(
                (float)$exam["total_marks"],
                0
            ) ?>

        </strong>

    </div>

</div>


<!-- ADD QUESTION -->

<div class="form-card" id="question-form">

    <div class="form-card-header">

        <div class="form-card-icon">

            <i class="fa-solid fa-plus"></i>

        </div>

        <div>

            <h3>
                <?= $edit_question ? "Edit Question" : "Add New Question" ?>
            </h3>

            <p>
                <?= $edit_question
                    ? "Update the question and its correct answer."
                    : "Create a question and specify its correct answer." ?>
            </p>

        </div>

    </div>


    <div class="form-card-body">

        <form method="POST">

            <input
                type="hidden"
                name="exam_id"
                value="<?= (int)$exam_id ?>"
            >

            <?php if ($edit_question): ?>
                <input type="hidden" name="question_id" value="<?= (int)$edit_question["id"] ?>">
            <?php endif; ?>


            <div class="page-form-group">

                <label>
                    Question
                    <span class="required">*</span>
                </label>

                <textarea
                    name="question_text"
                    rows="4"
                    placeholder="Enter the examination question..."
                    required
                ><?= $edit_question ? htmlspecialchars($edit_question["question_text"]) : "" ?></textarea>

            </div>


            <div class="form-grid">

                <div class="page-form-group">

                    <label>
                        Question Type
                    </label>

                    <select
                        name="question_type"
                        id="questionType"
                        onchange="toggleQuestionType()"
                    >

                        <option value="multiple_choice"
                            <?= !$edit_question || $edit_question["question_type"] === "multiple_choice" ? "selected" : "" ?>>
                            Multiple Choice
                        </option>

                        <option value="true_false"
                            <?= $edit_question && $edit_question["question_type"] === "true_false" ? "selected" : "" ?>>
                            True / False
                        </option>

                    </select>

                </div>


                <div class="page-form-group">

                    <label>
                        Marks
                    </label>

                    <input
                        type="number"
                        name="marks"
                        min="0.01"
                        step="0.01"
                        value="<?= $edit_question ? htmlspecialchars($edit_question["marks"]) : "1" ?>"
                        required
                    >

                </div>

            </div>


            <!-- MULTIPLE CHOICE -->

            <div id="multipleChoiceSection">

                <div class="choice-section-heading">

                    <h4>
                        Answer Choices
                    </h4>

                    <p>
                        Select the radio button beside
                        the correct answer.
                    </p>

                </div>


                <?php
                $letters = [
                    "A",
                    "B",
                    "C",
                    "D"
                ];

                for ($i = 0; $i < 4; $i++):
                ?>

                    <div class="choice-input-row">

                        <div class="choice-letter">

                            <?= $letters[$i] ?>

                        </div>

                        <input
                            type="text"
                            name="choices[]"
                            placeholder="Enter answer choice <?= $letters[$i] ?>"
                            value="<?= $edit_question && $edit_question["question_type"] === "multiple_choice" && isset($edit_choices[$i]) ? htmlspecialchars($edit_choices[$i]["choice_text"]) : "" ?>"
                        >

                        <label
                            class="correct-choice-radio"
                            title="Mark as correct"
                        >

                            <input
                                type="radio"
                                name="correct_choice"
                                value="<?= $i ?>"
                                <?php
                                $mc_checked = false;
                                if ($edit_question && $edit_question["question_type"] === "multiple_choice" && isset($edit_choices[$i])) {
                                    $mc_checked = (bool)$edit_choices[$i]["is_correct"];
                                } elseif (!$edit_question && $i === 0) {
                                    $mc_checked = true;
                                }
                                ?>
                                <?= $mc_checked ? "checked" : "" ?>
                            >

                            <span>
                                Correct
                            </span>

                        </label>

                    </div>

                <?php endfor; ?>

            </div>


            <!-- TRUE FALSE -->

            <div
                id="trueFalseSection"
                style="display:none;"
            >

                <div class="choice-section-heading">

                    <h4>
                        Correct Answer
                    </h4>

                    <p>
                        Select whether the statement
                        is true or false.
                    </p>

                </div>


                <div class="true-false-grid">

                    <label class="tf-option">

                        <input
                            type="radio"
                            name="correct_tf"
                            value="true"
                            <?php
                            $edit_tf_value = "";
                            if ($edit_question && $edit_question["question_type"] === "true_false") {
                                foreach ($edit_choices as $ec) {
                                    if ($ec["is_correct"]) { $edit_tf_value = strtolower($ec["choice_text"]); break; }
                                }
                            }
                            ?>
                            <?= (!$edit_question || $edit_tf_value === "true") ? "checked" : "" ?>
                        >

                        <i class="fa-solid fa-check"></i>

                        <span>
                            True
                        </span>

                    </label>


                    <label class="tf-option">

                        <input
                            type="radio"
                            name="correct_tf"
                            value="false"
                            <?= ($edit_question && $edit_tf_value === "false") ? "checked" : "" ?>
                        >

                        <i class="fa-solid fa-xmark"></i>

                        <span>
                            False
                        </span>

                    </label>

                </div>

            </div>


            <div class="question-submit-area">

                <button
                    type="submit"
                    name="<?= $edit_question ? "update_question" : "add_question" ?>"
                    class="primary-button"
                >
                    <i class="fa-solid <?= $edit_question ? "fa-floppy-disk" : "fa-plus" ?>"></i>
                    <?= $edit_question ? "Save Changes" : "Add Question" ?>
                </button>

                <?php if ($edit_question): ?>
                    <a href="questions.php?exam_id=<?= (int)$exam_id ?>" class="cancel-edit-button">
                        <i class="fa-solid fa-xmark"></i> Cancel Edit
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </div>

</div>


<!-- EXISTING QUESTIONS -->

<div class="question-list-heading">

    <div>

        <h3>
            Examination Questions
        </h3>

        <p>
            <?= count($questions) ?>
            question<?= count($questions) === 1 ? "" : "s" ?>
        </p>

    </div>

</div>


<?php if (empty($questions)): ?>

    <div class="question-empty">

        <i class="fa-solid fa-list-check"></i>

        <h3>
            No questions yet
        </h3>

        <p>
            Add your first question using
            the form above.
        </p>

    </div>


<?php else: ?>


    <div class="question-list">


    <?php foreach (
        $questions as $index => $question
    ): ?>


        <div class="question-card">


            <div class="question-number">

                <?= $index + 1 ?>

            </div>


            <div class="question-card-content">


                <div class="question-card-top">

                    <div>

                        <span class="question-type-badge">

                            <?= $question["question_type"]
                                === "multiple_choice"
                                ? "Multiple Choice"
                                : "True / False" ?>

                        </span>

                        <span class="question-marks">

                            <?= number_format(
                                (float)$question["marks"],
                                2
                            ) ?>

                            mark<?= (float)$question["marks"] == 1
                                ? ""
                                : "s" ?>

                        </span>

                    </div>


                    <div class="question-actions">
                        <a
                            href="questions.php?exam_id=<?= (int)$exam_id ?>&edit=<?= (int)$question["id"] ?>#question-form"
                            class="edit-question"
                            title="Edit Question"
                        >
                            <i class="fa-solid fa-pen"></i>
                        </a>

                        <form
                            method="POST"
                            style="display:inline;"
                            onsubmit="return confirm('Delete this question?');"
                        >
                            <input
                                type="hidden"
                                name="exam_id"
                                value="<?= (int)$exam_id ?>"
                            >
                            <input
                                type="hidden"
                                name="question_id"
                                value="<?= (int)$question["id"] ?>"
                            >
                            <button
                                type="submit"
                                name="delete_question"
                                class="delete-question"
                                title="Delete Question"
                                style="border:0;cursor:pointer;"
                            >
                                <i class="fa-solid fa-trash"></i>
                            </button>
                        </form>
                    </div>

                </div>


                <h3 class="question-text">

                    <?= htmlspecialchars(
                        $question["question_text"]
                    ) ?>

                </h3>


                <div class="question-choice-list">


                    <?php foreach (
                        $question["choices"] as $choice
                    ): ?>


                        <div
                            class="display-choice
                            <?= $choice["is_correct"]
                                ? "correct"
                                : "" ?>"
                        >

                            <span>

                                <?= htmlspecialchars(
                                    $choice["choice_text"]
                                ) ?>

                            </span>


                            <?php if (
                                $choice["is_correct"]
                            ): ?>

                                <span class="correct-answer-label">

                                    <i class="fa-solid fa-check"></i>

                                    Correct Answer

                                </span>

                            <?php endif; ?>


                        </div>


                    <?php endforeach; ?>


                </div>


            </div>

        </div>


    <?php endforeach; ?>


    </div>


<?php endif; ?>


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


function changeExam() {

    const exam =
        document
            .getElementById("examSelector")
            .value;

    if (exam) {

        window.location.href =
            "questions.php?exam_id="
            + exam;

    } else {

        window.location.href =
            "questions.php";

    }
}


function toggleQuestionType() {

    const type =
        document
            .getElementById("questionType")
            .value;

    const multiple =
        document
            .getElementById(
                "multipleChoiceSection"
            );

    const trueFalse =
        document
            .getElementById(
                "trueFalseSection"
            );


    if (type === "true_false") {

        multiple.style.display =
            "none";

        trueFalse.style.display =
            "block";

    } else {

        multiple.style.display =
            "block";

        trueFalse.style.display =
            "none";

    }
}


toggleQuestionType();

</script>

</body>
</html>