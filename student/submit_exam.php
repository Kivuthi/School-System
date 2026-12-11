<?php

session_start();

require_once "../includes/config.php";


/*
|--------------------------------------------------------------------------
| Protect Student Page
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["user_id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "student"
) {
    header("Location: ../login.php");
    exit;
}


$student_id = (int) $_SESSION["user_id"];


/*
|--------------------------------------------------------------------------
| Only Allow POST Requests
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: dashboard.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| Validate Attempt ID
|--------------------------------------------------------------------------
*/

if (
    !isset($_POST["attempt_id"]) ||
    !ctype_digit((string) $_POST["attempt_id"])
) {
    die("Invalid examination attempt.");
}


$attempt_id = (int) $_POST["attempt_id"];


/*
|--------------------------------------------------------------------------
| Validate Exam ID
|--------------------------------------------------------------------------
*/

if (
    !isset($_POST["exam_id"]) ||
    !ctype_digit((string) $_POST["exam_id"])
) {
    die("Invalid examination.");
}


$exam_id = (int) $_POST["exam_id"];


/*
|--------------------------------------------------------------------------
| Determine Submission Type
|--------------------------------------------------------------------------
*/

$auto_submit =
    isset($_POST["auto_submit"]) &&
    $_POST["auto_submit"] === "1";


$submission_status =
    $auto_submit
        ? "auto_submitted"
        : "submitted";


/*
|--------------------------------------------------------------------------
| Answers Submitted By Student
|--------------------------------------------------------------------------
*/

$submitted_answers =
    isset($_POST["answers"]) &&
    is_array($_POST["answers"])
        ? $_POST["answers"]
        : [];


/*
|--------------------------------------------------------------------------
| Verify Attempt Belongs To Logged-In Student
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        ea.*,
        e.total_marks,
        e.pass_mark,
        e.duration,
        e.status AS exam_status

    FROM exam_attempts ea

    INNER JOIN exams e
        ON ea.exam_id = e.id

    WHERE ea.id = ?
    AND ea.exam_id = ?
    AND ea.student_id = ?

    LIMIT 1
");


$stmt->execute([
    $attempt_id,
    $exam_id,
    $student_id
]);


$attempt = $stmt->fetch();


if (!$attempt) {

    die("Examination attempt not found.");
}


/*
|--------------------------------------------------------------------------
| Prevent Duplicate Submission
|--------------------------------------------------------------------------
*/

if (
    in_array(
        $attempt["status"],
        ["submitted", "auto_submitted"],
        true
    )
) {

    header(
        "Location: result.php?attempt_id=" .
        $attempt_id
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| Get All Questions For This Examination
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id,
        marks

    FROM questions

    WHERE exam_id = ?

    ORDER BY id ASC
");


$stmt->execute([
    $exam_id
]);


$questions = $stmt->fetchAll();


if (!$questions) {

    die("This examination has no questions.");
}


/*
|--------------------------------------------------------------------------
| Begin Database Transaction
|--------------------------------------------------------------------------
*/

try {

    $pdo->beginTransaction();


    /*
    |--------------------------------------------------------------------------
    | Remove Any Previously Stored Answers
    |--------------------------------------------------------------------------
    |
    | This prevents duplicate answer rows if submission is retried.
    |
    */

    $stmt = $pdo->prepare("
        DELETE FROM student_answers
        WHERE attempt_id = ?
    ");

    $stmt->execute([
        $attempt_id
    ]);


    /*
    |--------------------------------------------------------------------------
    | Prepare Queries
    |--------------------------------------------------------------------------
    */

    $choiceStmt = $pdo->prepare("
        SELECT
            id,
            is_correct

        FROM choices

        WHERE id = ?
        AND question_id = ?

        LIMIT 1
    ");


    $insertAnswerStmt = $pdo->prepare("
        INSERT INTO student_answers
        (
            attempt_id,
            question_id,
            choice_id,
            is_correct,
            marks_awarded
        )

        VALUES
        (
            ?,
            ?,
            ?,
            ?,
            ?
        )
    ");


    /*
    |--------------------------------------------------------------------------
    | Calculate Score
    |--------------------------------------------------------------------------
    */

    $score = 0.0;
    $maximum_marks = 0.0;


    foreach ($questions as $question) {

        $question_id =
            (int) $question["id"];

        $question_marks =
            (float) $question["marks"];


        /*
        |--------------------------------------------------------------------------
        | Add Question Marks To Maximum Available Marks
        |--------------------------------------------------------------------------
        */

        $maximum_marks +=
            $question_marks;


        /*
        |--------------------------------------------------------------------------
        | Check Whether Student Answered This Question
        |--------------------------------------------------------------------------
        */

        if (
            !isset(
                $submitted_answers[$question_id]
            )
        ) {

            /*
            | Unanswered questions receive zero.
            | We do not need to insert a row because
            | choice_id may be NULL but no answer exists.
            */

            continue;
        }


        /*
        |--------------------------------------------------------------------------
        | Validate Choice ID
        |--------------------------------------------------------------------------
        */

        $choice_value =
            (string)
            $submitted_answers[$question_id];


        if (!ctype_digit($choice_value)) {

            continue;
        }


        $choice_id =
            (int) $choice_value;


        /*
        |--------------------------------------------------------------------------
        | Make Sure Choice Belongs To This Question
        |--------------------------------------------------------------------------
        */

        $choiceStmt->execute([
            $choice_id,
            $question_id
        ]);


        $choice =
            $choiceStmt->fetch();


        if (!$choice) {

            /*
            | Ignore manipulated or invalid choice IDs.
            */

            continue;
        }


        /*
        |--------------------------------------------------------------------------
        | Determine Whether Answer Is Correct
        |--------------------------------------------------------------------------
        */

        $is_correct =
            ((int) $choice["is_correct"] === 1)
                ? 1
                : 0;


        /*
        |--------------------------------------------------------------------------
        | Award Marks
        |--------------------------------------------------------------------------
        */

        $marks_awarded =
            $is_correct
                ? $question_marks
                : 0.0;


        /*
        |--------------------------------------------------------------------------
        | Add To Score
        |--------------------------------------------------------------------------
        */

        $score +=
            $marks_awarded;


        /*
        |--------------------------------------------------------------------------
        | Store Student Answer
        |--------------------------------------------------------------------------
        */

        $insertAnswerStmt->execute([
            $attempt_id,
            $question_id,
            $choice_id,
            $is_correct,
            $marks_awarded
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | Calculate Percentage
    |--------------------------------------------------------------------------
    */

    if ($maximum_marks > 0) {

        $percentage =
            ($score / $maximum_marks)
            * 100;

    } else {

        $percentage = 0;
    }


    /*
    |--------------------------------------------------------------------------
    | Keep Values Within Expected Range
    |--------------------------------------------------------------------------
    */

    if ($percentage < 0) {

        $percentage = 0;
    }


    if ($percentage > 100) {

        $percentage = 100;
    }


    /*
    |--------------------------------------------------------------------------
    | Round Database Values
    |--------------------------------------------------------------------------
    */

    $score =
        round(
            $score,
            2
        );


    $percentage =
        round(
            $percentage,
            2
        );


    /*
    |--------------------------------------------------------------------------
    | Update Examination Attempt
    |--------------------------------------------------------------------------
    */

    $stmt = $pdo->prepare("
        UPDATE exam_attempts

        SET
            submitted_at = NOW(),
            score = ?,
            percentage = ?,
            status = ?

        WHERE id = ?
        AND student_id = ?
        AND exam_id = ?
        AND status = 'in_progress'
    ");


    $stmt->execute([
        $score,
        $percentage,
        $submission_status,
        $attempt_id,
        $student_id,
        $exam_id
    ]);


    /*
    |--------------------------------------------------------------------------
    | Make Sure Attempt Was Actually Updated
    |--------------------------------------------------------------------------
    */

    if ($stmt->rowCount() !== 1) {

        throw new Exception(
            "Unable to finalize examination attempt."
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Commit Everything
    |--------------------------------------------------------------------------
    */

    $pdo->commit();


} catch (Throwable $e) {


    /*
    |--------------------------------------------------------------------------
    | Roll Back If Anything Failed
    |--------------------------------------------------------------------------
    */

    if ($pdo->inTransaction()) {

        $pdo->rollBack();
    }


    /*
    |--------------------------------------------------------------------------
    | Development Error
    |--------------------------------------------------------------------------
    |
    | During development this displays the actual problem.
    | Later we can replace it with a friendly error page.
    |
    */

    die(
        "Unable to submit examination: " .
        htmlspecialchars(
            $e->getMessage()
        )
    );
}


/*
|--------------------------------------------------------------------------
| Redirect To Result Page
|--------------------------------------------------------------------------
*/

header(
    "Location: result.php?attempt_id=" .
    $attempt_id
);

exit;