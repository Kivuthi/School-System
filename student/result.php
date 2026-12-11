<?php
session_start();

require_once "../includes/config.php";

// ----------------------------------------------------
// SECURITY: STUDENT MUST BE LOGGED IN
// ----------------------------------------------------
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

$student_id = (int) $_SESSION['user_id'];

// ----------------------------------------------------
// GET ATTEMPT ID
// ----------------------------------------------------
if (!isset($_GET['attempt_id']) || !is_numeric($_GET['attempt_id'])) {
    header("Location: dashboard.php");
    exit;
}

$attempt_id = (int) $_GET['attempt_id'];

// ----------------------------------------------------
// GET EXAM ATTEMPT + EXAM + SUBJECT
// ----------------------------------------------------
$stmt = $pdo->prepare("
    SELECT
        ea.id AS attempt_id,
        ea.exam_id,
        ea.student_id,
        ea.started_at,
        ea.submitted_at,
        ea.score,
        ea.percentage,
        ea.status AS attempt_status,

        e.title,
        e.description,
        e.duration,
        e.total_marks,
        e.pass_mark,
        e.status AS exam_status,

        s.subject_name,
        s.subject_code

    FROM exam_attempts ea

    INNER JOIN exams e
        ON ea.exam_id = e.id

    INNER JOIN subjects s
        ON e.subject_id = s.id

    WHERE ea.id = ?
      AND ea.student_id = ?

    LIMIT 1
");

$stmt->execute([$attempt_id, $student_id]);
$result = $stmt->fetch(PDO::FETCH_ASSOC);

// ----------------------------------------------------
// ATTEMPT NOT FOUND
// ----------------------------------------------------
if (!$result) {
    die("Examination result not found.");
}

// ----------------------------------------------------
// ONLY DISPLAY SUBMITTED EXAMS
// ----------------------------------------------------
if (
    $result['attempt_status'] !== 'submitted' &&
    $result['attempt_status'] !== 'auto_submitted'
) {
    die("This examination has not been submitted yet.");
}

// ----------------------------------------------------
// RESULT VALUES
// ----------------------------------------------------
$score = (float) $result['score'];
$percentage = (float) $result['percentage'];
$total_marks = (float) $result['total_marks'];
$pass_mark = (float) $result['pass_mark'];

$passed = $percentage >= $pass_mark;

// ----------------------------------------------------
// COUNT QUESTIONS
// ----------------------------------------------------
$countStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM questions
    WHERE exam_id = ?
");

$countStmt->execute([$result['exam_id']]);
$total_questions = (int) $countStmt->fetchColumn();

// ----------------------------------------------------
// COUNT CORRECT ANSWERS
// ----------------------------------------------------
$correctStmt = $pdo->prepare("
    SELECT COUNT(*)
    FROM student_answers
    WHERE attempt_id = ?
      AND is_correct = 1
");

$correctStmt->execute([$attempt_id]);
$correct_answers = (int) $correctStmt->fetchColumn();

// ----------------------------------------------------
// GET ANSWER REVIEW
// ----------------------------------------------------
$reviewStmt = $pdo->prepare("
    SELECT
        q.id AS question_id,
        q.question_text,
        q.marks,

        sa.choice_id,
        sa.is_correct,
        sa.marks_awarded,

        selected.choice_text AS selected_answer,

        correct.choice_text AS correct_answer

    FROM questions q

    LEFT JOIN student_answers sa
        ON sa.question_id = q.id
       AND sa.attempt_id = ?

    LEFT JOIN choices selected
        ON selected.id = sa.choice_id

    LEFT JOIN choices correct
        ON correct.question_id = q.id
       AND correct.is_correct = 1

    WHERE q.exam_id = ?

    ORDER BY q.id ASC
");

$reviewStmt->execute([
    $attempt_id,
    $result['exam_id']
]);

$answers = $reviewStmt->fetchAll(PDO::FETCH_ASSOC);

// ----------------------------------------------------
// HELPER FUNCTION
// ----------------------------------------------------
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        Examination Result | ExamPortal
    </title>

    <style>

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #0d1111;
            color: #f5f5f5;
            min-height: 100vh;
        }

        /* HEADER */

        .topbar {
            height: 80px;
            background: #08111f;
            border-bottom: 1px solid #334155;

            display: flex;
            align-items: center;
            justify-content: space-between;

            padding: 0 35px;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .brand-icon {
            width: 42px;
            height: 42px;

            border-radius: 12px;

            background:
                linear-gradient(
                    135deg,
                    #4338ca,
                    #1d4ed8
                );

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 21px;
        }

        .brand h2 {
            font-size: 18px;
        }

        .brand span {
            display: block;
            color: #94a3b8;
            font-size: 12px;
            margin-top: 3px;
        }

        .dashboard-link {
            text-decoration: none;
            color: white;

            border: 1px solid #475569;
            border-radius: 8px;

            padding: 10px 16px;

            font-size: 14px;
        }

        .dashboard-link:hover {
            background: #172033;
        }

        /* PAGE */

        .container {
            width: min(1050px, 92%);
            margin: 35px auto 70px;
        }

        /* HERO */

        .result-hero {
            background:
                linear-gradient(
                    135deg,
                    #3730a3,
                    #1d4ed8
                );

            border-radius: 16px;
            padding: 30px;

            margin-bottom: 22px;
        }

        .subject-code {
            color: #bfdbfe;
            font-size: 13px;
            font-weight: bold;

            margin-bottom: 8px;
        }

        .result-hero h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .subject-name {
            color: #dbeafe;
        }

        /* RESULT CARD */

        .result-card {
            background: #131818;

            border: 1px solid #475569;
            border-radius: 14px;

            padding: 30px;

            margin-bottom: 22px;
        }

        .status {
            text-align: center;
            margin-bottom: 30px;
        }

        .status-circle {
            width: 90px;
            height: 90px;

            border-radius: 50%;

            margin: 0 auto 15px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-size: 35px;
            font-weight: bold;
        }

        .passed-circle {
            background: rgba(34, 197, 94, .15);
            border: 2px solid #22c55e;
            color: #22c55e;
        }

        .failed-circle {
            background: rgba(239, 68, 68, .15);
            border: 2px solid #ef4444;
            color: #ef4444;
        }

        .passed-text {
            color: #22c55e;
        }

        .failed-text {
            color: #ef4444;
        }

        .status h2 {
            font-size: 26px;
            margin-bottom: 7px;
        }

        .status p {
            color: #94a3b8;
        }

        /* STATISTICS */

        .stats {
            display: grid;

            grid-template-columns:
                repeat(4, 1fr);

            gap: 15px;
        }

        .stat {
            background: #101414;

            border: 1px solid #334155;
            border-radius: 10px;

            padding: 20px;

            text-align: center;
        }

        .stat span {
            display: block;

            color: #94a3b8;

            font-size: 12px;

            margin-bottom: 8px;
        }

        .stat strong {
            font-size: 23px;
        }

        /* DETAILS */

        .details {
            display: grid;

            grid-template-columns:
                repeat(2, 1fr);

            gap: 15px;

            margin-top: 25px;
        }

        .detail {
            padding: 14px 0;

            border-bottom:
                1px solid #2c3434;
        }

        .detail span {
            color: #94a3b8;

            font-size: 12px;

            display: block;

            margin-bottom: 5px;
        }

        /* REVIEW */

        .review-title {
            margin: 35px 0 15px;
        }

        .question-card {
            background: #131818;

            border: 1px solid #3f4747;
            border-radius: 12px;

            margin-bottom: 16px;

            overflow: hidden;
        }

        .question-header {
            padding: 18px 20px;

            border-bottom:
                1px solid #333c3c;

            display: flex;

            justify-content:
                space-between;

            gap: 20px;
        }

        .question-number {
            color: #60a5fa;

            font-size: 12px;
            font-weight: bold;

            margin-bottom: 7px;
        }

        .question-header h3 {
            font-size: 16px;
        }

        .marks {
            color: #cbd5e1;

            font-size: 12px;

            white-space: nowrap;
        }

        .answer-section {
            padding: 20px;
        }

        .answer-row {
            padding: 14px;

            border-radius: 8px;

            margin-bottom: 10px;
        }

        .correct-answer {
            border: 1px solid #15803d;
            background: rgba(34, 197, 94, .08);
        }

        .wrong-answer {
            border: 1px solid #b91c1c;
            background: rgba(239, 68, 68, .08);
        }

        .answer-label {
            color: #94a3b8;

            font-size: 11px;

            display: block;

            margin-bottom: 5px;
        }

        .correct {
            color: #4ade80;
        }

        .wrong {
            color: #f87171;
        }

        /* BUTTONS */

        .actions {
            display: flex;

            justify-content:
                center;

            gap: 12px;

            margin-top: 30px;
        }

        .btn {
            display: inline-block;

            padding: 12px 20px;

            border-radius: 8px;

            text-decoration: none;

            font-weight: bold;

            font-size: 14px;
        }

        .btn-primary {
            background: #3127c7;
            color: white;
        }

        .btn-primary:hover {
            background: #4338ca;
        }

        .btn-secondary {
            background: #172020;

            border:
                1px solid #475569;

            color: white;
        }

        /* RESPONSIVE */

        @media(max-width: 800px) {

            .stats {
                grid-template-columns:
                    repeat(2, 1fr);
            }

            .details {
                grid-template-columns:
                    1fr;
            }
        }

        @media(max-width: 500px) {

            .stats {
                grid-template-columns:
                    1fr;
            }

            .topbar {
                padding:
                    0 15px;
            }

            .result-hero {
                padding: 22px;
            }

            .result-hero h1 {
                font-size: 22px;
            }
        }

    </style>
</head>

<body>

<header class="topbar">

    <div class="brand">

        <div class="brand-icon">
            🎓
        </div>

        <div>
            <h2>ExamPortal</h2>
            <span>Online Examination</span>
        </div>

    </div>

    <a
        href="dashboard.php"
        class="dashboard-link"
    >
        Dashboard
    </a>

</header>


<main class="container">

    <!-- EXAM INFORMATION -->

    <section class="result-hero">

        <div class="subject-code">
            <?= e($result['subject_code']) ?>
            —
            <?= e(strtoupper($result['subject_name'])) ?>
        </div>

        <h1>
            <?= e($result['title']) ?>
        </h1>

        <div class="subject-name">
            Examination Result
        </div>

    </section>


    <!-- RESULT SUMMARY -->

    <section class="result-card">

        <div class="status">

            <div class="
                status-circle
                <?= $passed
                    ? 'passed-circle'
                    : 'failed-circle'
                ?>
            ">

                <?= $passed ? '✓' : '!' ?>

            </div>

            <h2 class="
                <?= $passed
                    ? 'passed-text'
                    : 'failed-text'
                ?>
            ">

                <?= $passed
                    ? 'Congratulations! You Passed'
                    : 'Examination Not Passed'
                ?>

            </h2>

            <p>
                You scored
                <strong>
                    <?= number_format(
                        $percentage,
                        2
                    ) ?>%
                </strong>

                in this examination.
            </p>

        </div>


        <!-- STATISTICS -->

        <div class="stats">

            <div class="stat">

                <span>
                    Your Score
                </span>

                <strong>
                    <?= number_format(
                        $score,
                        2
                    ) ?>
                    /
                    <?= number_format(
                        $total_marks,
                        2
                    ) ?>
                </strong>

            </div>


            <div class="stat">

                <span>
                    Percentage
                </span>

                <strong>
                    <?= number_format(
                        $percentage,
                        2
                    ) ?>%
                </strong>

            </div>


            <div class="stat">

                <span>
                    Correct Answers
                </span>

                <strong>
                    <?= $correct_answers ?>
                    /
                    <?= $total_questions ?>
                </strong>

            </div>


            <div class="stat">

                <span>
                    Pass Mark
                </span>

                <strong>
                    <?= number_format(
                        $pass_mark,
                        0
                    ) ?>%
                </strong>

            </div>

        </div>


        <!-- EXAM DETAILS -->

        <div class="details">

            <div class="detail">

                <span>
                    Subject
                </span>

                <strong>
                    <?= e(
                        $result[
                            'subject_name'
                        ]
                    ) ?>
                </strong>

            </div>


            <div class="detail">

                <span>
                    Subject Code
                </span>

                <strong>
                    <?= e(
                        $result[
                            'subject_code'
                        ]
                    ) ?>
                </strong>

            </div>


            <div class="detail">

                <span>
                    Started
                </span>

                <strong>
                    <?= e(
                        $result[
                            'started_at'
                        ]
                    ) ?>
                </strong>

            </div>


            <div class="detail">

                <span>
                    Submitted
                </span>

                <strong>
                    <?= e(
                        $result[
                            'submitted_at'
                        ]
                    ) ?>
                </strong>

            </div>

        </div>

    </section>


    <!-- ANSWER REVIEW -->

    <h2 class="review-title">
        Answer Review
    </h2>


    <?php if (empty($answers)): ?>

        <section class="result-card">

            <p>
                No question information
                was found for this
                examination.
            </p>

        </section>

    <?php else: ?>


        <?php
        $question_number = 1;

        foreach ($answers as $answer):
        ?>

            <section class="question-card">

                <div class="question-header">

                    <div>

                        <div class="question-number">

                            QUESTION
                            <?= $question_number ?>
                            OF
                            <?= $total_questions ?>

                        </div>

                        <h3>
                            <?= e(
                                $answer[
                                    'question_text'
                                ]
                            ) ?>
                        </h3>

                    </div>


                    <div class="marks">

                        <?= number_format(
                            (float)
                            $answer['marks'],
                            2
                        ) ?>

                        mark<?= 
                            (float)$answer['marks']
                            == 1
                            ? ''
                            : 's'
                        ?>

                    </div>

                </div>


                <div class="answer-section">


                    <?php if (
                        $answer['choice_id']
                        === null
                    ): ?>

                        <div
                            class="
                                answer-row
                                wrong-answer
                            "
                        >

                            <span
                                class="
                                    answer-label
                                "
                            >
                                YOUR ANSWER
                            </span>

                            <span class="wrong">
                                Not answered
                            </span>

                        </div>


                    <?php elseif (
                        (int)$answer[
                            'is_correct'
                        ] === 1
                    ): ?>

                        <div
                            class="
                                answer-row
                                correct-answer
                            "
                        >

                            <span
                                class="
                                    answer-label
                                "
                            >
                                YOUR ANSWER
                            </span>

                            <span class="correct">

                                ✓
                                <?= e(
                                    $answer[
                                        'selected_answer'
                                    ]
                                ) ?>

                            </span>

                        </div>


                    <?php else: ?>

                        <div
                            class="
                                answer-row
                                wrong-answer
                            "
                        >

                            <span
                                class="
                                    answer-label
                                "
                            >
                                YOUR ANSWER
                            </span>

                            <span class="wrong">

                                ✕
                                <?= e(
                                    $answer[
                                        'selected_answer'
                                    ]
                                ) ?>

                            </span>

                        </div>


                    <?php endif; ?>


                    <?php if (
                        (int)$answer[
                            'is_correct'
                        ] !== 1
                    ): ?>

                        <div
                            class="
                                answer-row
                                correct-answer
                            "
                        >

                            <span
                                class="
                                    answer-label
                                "
                            >
                                CORRECT ANSWER
                            </span>

                            <span class="correct">

                                ✓
                                <?= e(
                                    $answer[
                                        'correct_answer'
                                    ]
                                ) ?>

                            </span>

                        </div>

                    <?php endif; ?>


                    <div
                        style="
                            margin-top:15px;
                            color:#94a3b8;
                            font-size:13px;
                        "
                    >

                        Marks awarded:

                        <strong
                            style="color:white;"
                        >

                            <?= number_format(
                                (float)
                                $answer[
                                    'marks_awarded'
                                ],
                                2
                            ) ?>

                            /

                            <?= number_format(
                                (float)
                                $answer['marks'],
                                2
                            ) ?>

                        </strong>

                    </div>

                </div>

            </section>

        <?php
            $question_number++;
        endforeach;
        ?>


    <?php endif; ?>


    <!-- ACTION BUTTONS -->

    <div class="actions">

        <a
            href="dashboard.php"
            class="btn btn-primary"
        >
            Back to Dashboard
        </a>
        
<a href="history.php" class="btn btn-secondary">
    My Results
</a>

</main>

</body>
</html>