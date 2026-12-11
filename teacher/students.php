<?php
session_start();

/*
|--------------------------------------------------------------------------
| ExamPortal - Teacher Students Page
|--------------------------------------------------------------------------
| Database: online_exam_db
| Connection: ../includes/config.php
| Database connection variable: $pdo
| Access: Teachers only
|--------------------------------------------------------------------------
*/

// 1. Verify teacher authentication
if (
    !isset($_SESSION['user_id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'teacher'
) {
    header('Location: ../login.php');
    exit;
}

// 2. Load the existing database connection
require_once __DIR__ . '/../includes/config.php';

$teacherId = (int) $_SESSION['user_id'];
$teacherName = $_SESSION['full_name'] ?? 'Teacher';

$students = [];
$errorMessage = '';
$search = trim($_GET['search'] ?? '');

$totalStudents = 0;
$totalAttempts = 0;

try {
    /*
    |--------------------------------------------------------------------------
    | Retrieve registered students
    |--------------------------------------------------------------------------
    | All student accounts are listed.
    | Attempt counts and averages include ONLY examinations belonging
    | to the currently logged-in teacher.
    |--------------------------------------------------------------------------
    */

    $sql = "
        SELECT
            u.id,
            u.full_name,
            u.email,
            u.status,

            COUNT(
                DISTINCT CASE
                    WHEN e.id IS NOT NULL
                         AND a.status IN ('submitted', 'auto_submitted')
                    THEN a.id
                    ELSE NULL
                END
            ) AS total_attempts,

            AVG(
                CASE
                    WHEN e.id IS NOT NULL
                         AND a.status IN ('submitted', 'auto_submitted')
                    THEN a.percentage
                    ELSE NULL
                END
            ) AS average_percentage,

            MAX(
                CASE
                    WHEN e.id IS NOT NULL
                    THEN a.started_at
                    ELSE NULL
                END
            ) AS last_attempt

        FROM users u

        LEFT JOIN exam_attempts a
            ON a.student_id = u.id

        LEFT JOIN exams e
            ON e.id = a.exam_id
            AND e.created_by = :teacher_id

        WHERE u.role = 'student'
          AND (
              u.full_name LIKE :search_name
              OR u.email LIKE :search_email
          )

        GROUP BY
            u.id,
            u.full_name,
            u.email,
            u.status

        ORDER BY u.full_name ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':teacher_id' => $teacherId,
        ':search_name' => '%' . $search . '%',
        ':search_email' => '%' . $search . '%'
    ]);

    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalStudents = count($students);

    foreach ($students as $student) {
        $totalAttempts += (int) $student['total_attempts'];
    }

} catch (PDOException $e) {
    // Keep technical database details out of the page.
    error_log('ExamPortal teacher students error: ' . $e->getMessage());

    $errorMessage = 'Unable to load students. Please check your database connection and try again.';
}

// Escape output before displaying database values.
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Students | ExamPortal</title>

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --background: #0b1120;
            --panel: #111a2e;
            --panel-light: #18243a;
            --border: #26344d;
            --text: #f1f5f9;
            --muted: #94a3b8;
            --blue: #3b82f6;
            --purple: #8b5cf6;
            --green: #22c55e;
            --red: #ef4444;
            --amber: #f59e0b;
        }

        body {
            font-family: "Segoe UI", Arial, sans-serif;
            background: var(--background);
            color: var(--text);
            min-height: 100vh;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: 250px;
            padding: 28px 18px;
            background: #0d1527;
            border-right: 1px solid var(--border);
            overflow-y: auto;
        }

        .brand {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 0 10px 30px;
            border-bottom: 1px solid var(--border);
            margin-bottom: 25px;
        }

        .brand-icon {
            width: 42px;
            height: 42px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--blue), var(--purple));
            font-size: 20px;
        }

        .brand h2 {
            font-size: 19px;
        }

        .brand p {
            color: var(--muted);
            font-size: 12px;
            margin-top: 4px;
        }

        .nav-heading {
            color: #64748b;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1.5px;
            padding: 0 12px;
            margin: 25px 0 12px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 13px;
            color: #a9b7cc;
            text-decoration: none;
            padding: 13px 14px;
            border-radius: 9px;
            margin-bottom: 5px;
            font-size: 14px;
            transition: 0.2s;
        }

        .nav-link i {
            width: 19px;
            text-align: center;
        }

        .nav-link:hover,
        .nav-link.active {
            color: white;
            background: linear-gradient(
                90deg,
                rgba(59, 130, 246, 0.25),
                rgba(139, 92, 246, 0.12)
            );
        }

        .nav-link.active {
            border-left: 3px solid var(--blue);
        }

        .main {
            margin-left: 250px;
            padding: 32px;
        }

        .topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
            margin-bottom: 35px;
        }

        .topbar h1 {
            font-size: 28px;
            margin-bottom: 8px;
        }

        .subtitle {
            color: var(--muted);
            font-size: 14px;
        }

        .teacher-badge {
            display: flex;
            align-items: center;
            gap: 12px;
            background: var(--panel);
            border: 1px solid var(--border);
            padding: 10px 15px;
            border-radius: 12px;
        }

        .avatar {
            width: 40px;
            height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--blue), var(--purple));
            font-weight: 700;
        }

        .teacher-badge strong {
            display: block;
            font-size: 13px;
        }

        .teacher-badge small {
            display: block;
            margin-top: 4px;
            color: var(--muted);
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 28px;
        }

        .stat-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 23px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
        }

        .stat-card p {
            color: var(--muted);
            font-size: 13px;
            margin-bottom: 12px;
        }

        .stat-card h2 {
            font-size: 29px;
        }

        .stat-icon {
            width: 52px;
            height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 14px;
            font-size: 21px;
        }

        .icon-blue {
            background: rgba(59, 130, 246, 0.15);
            color: #60a5fa;
        }

        .icon-purple {
            background: rgba(139, 92, 246, 0.15);
            color: #a78bfa;
        }

        .icon-green {
            background: rgba(34, 197, 94, 0.15);
            color: #4ade80;
        }

        .panel {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 15px;
            overflow: hidden;
        }

        .panel-header {
            padding: 23px 25px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            flex-wrap: wrap;
            border-bottom: 1px solid var(--border);
        }

        .panel-header h2 {
            font-size: 18px;
            margin-bottom: 7px;
        }

        .panel-header p {
            color: var(--muted);
            font-size: 13px;
        }

        .search-form {
            display: flex;
            gap: 8px;
        }

        .search-input {
            width: 250px;
            max-width: 100%;
            background: #0b1221;
            border: 1px solid var(--border);
            color: white;
            padding: 11px 13px;
            border-radius: 8px;
            outline: none;
        }

        .search-input:focus {
            border-color: var(--blue);
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 11px 15px;
            border: none;
            border-radius: 8px;
            background: var(--blue);
            color: white;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn:hover {
            background: #2563eb;
        }

        .btn-secondary {
            background: var(--panel-light);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: #26344d;
        }

        .table-wrapper {
            width: 100%;
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        thead {
            background: rgba(255, 255, 255, 0.025);
        }

        th {
            color: var(--muted);
            text-transform: uppercase;
            font-size: 11px;
            letter-spacing: 0.8px;
            font-weight: 700;
            text-align: left;
            padding: 16px 20px;
        }

        td {
            padding: 18px 20px;
            border-top: 1px solid var(--border);
            font-size: 13px;
            vertical-align: middle;
        }

        tbody tr:hover {
            background: rgba(255, 255, 255, 0.025);
        }

        .student-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .student-avatar {
            flex-shrink: 0;
            width: 39px;
            height: 39px;
            border-radius: 11px;
            background: linear-gradient(
                135deg,
                rgba(59, 130, 246, 0.25),
                rgba(139, 92, 246, 0.25)
            );
            display: flex;
            align-items: center;
            justify-content: center;
            color: #c4b5fd;
            font-weight: 700;
        }

        .student-name {
            font-weight: 600;
            margin-bottom: 5px;
        }

        .student-email {
            color: var(--muted);
            font-size: 12px;
        }

        .badge {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .badge-active {
            background: rgba(34, 197, 94, 0.12);
            color: #4ade80;
        }

        .badge-inactive {
            background: rgba(239, 68, 68, 0.12);
            color: #f87171;
        }

        .badge-other {
            background: rgba(148, 163, 184, 0.12);
            color: #cbd5e1;
        }

        .percentage {
            font-weight: 700;
            color: #60a5fa;
        }

        .muted {
            color: var(--muted);
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }

        .empty-state i {
            font-size: 42px;
            color: #64748b;
            margin-bottom: 18px;
        }

        .empty-state h3 {
            margin-bottom: 10px;
        }

        .empty-state p {
            color: var(--muted);
            font-size: 13px;
            line-height: 1.7;
        }

        .alert {
            padding: 16px 18px;
            margin-bottom: 22px;
            border-radius: 10px;
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #fca5a5;
            font-size: 14px;
        }

        .footer {
            color: #64748b;
            text-align: center;
            font-size: 12px;
            padding: 25px 0 10px;
        }

        @media (max-width: 1000px) {
            .sidebar {
                width: 210px;
            }

            .main {
                margin-left: 210px;
                padding: 24px;
            }

            .stats {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 700px) {
            .sidebar {
                position: static;
                width: 100%;
                padding: 15px;
            }

            .brand {
                padding-bottom: 15px;
                margin-bottom: 10px;
            }

            .sidebar .nav-heading {
                margin-top: 15px;
            }

            .main {
                margin-left: 0;
                padding: 18px;
            }

            .topbar {
                align-items: flex-start;
                flex-direction: column;
            }

            .topbar h1 {
                font-size: 24px;
            }

            .panel-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .search-form {
                width: 100%;
            }

            .search-input {
                width: 100%;
                min-width: 0;
            }
        }
    </style>
</head>

<body>

<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>

        <div>
            <h2>ExamPortal</h2>
            <p>Teacher Workspace</p>
        </div>
    </div>

    <div class="nav-heading">MAIN MENU</div>

    <a href="dashboard.php" class="nav-link">
        <i class="fa-solid fa-gauge-high"></i>
        Dashboard
    </a>

    <a href="examinations.php" class="nav-link">
        <i class="fa-solid fa-file-circle-check"></i>
        My Examinations
    </a>

    <a href="create_exam.php" class="nav-link">
        <i class="fa-solid fa-circle-plus"></i>
        Create Examination
    </a>

    <a href="questions.php" class="nav-link">
        <i class="fa-solid fa-list-check"></i>
        Questions
    </a>

    <a href="students.php" class="nav-link active">
        <i class="fa-solid fa-users"></i>
        Students
    </a>

    <a href="results.php" class="nav-link">
        <i class="fa-solid fa-chart-column"></i>
        Results
    </a>

    <a href="performance.php" class="nav-link">
        <i class="fa-solid fa-chart-line"></i>
        Performance
    </a>

    <div class="nav-heading">ACCOUNT</div>

    <a href="profile.php" class="nav-link">
        <i class="fa-solid fa-user-gear"></i>
        My Profile
    </a>

    <a href="../logout.php" class="nav-link">
        <i class="fa-solid fa-right-from-bracket"></i>
        Logout
    </a>

</aside>

<main class="main">

    <header class="topbar">

        <div>
            <h1>Students</h1>

            <p class="subtitle">
                View registered students and their activity in your examinations.
            </p>
        </div>

        <div class="teacher-badge">
            <div class="avatar">
                <?php
                $initial = strtoupper(substr(trim($teacherName), 0, 1));
                echo e($initial);
                ?>
            </div>

            <div>
                <strong><?php echo e($teacherName); ?></strong>
                <small>Teacher Account</small>
            </div>
        </div>

    </header>

    <?php if ($errorMessage !== ''): ?>

        <div class="alert">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <?php echo e($errorMessage); ?>
        </div>

    <?php else: ?>

        <section class="stats">

            <div class="stat-card">
                <div>
                    <p>Students Found</p>
                    <h2><?php echo number_format($totalStudents); ?></h2>
                </div>

                <div class="stat-icon icon-blue">
                    <i class="fa-solid fa-users"></i>
                </div>
            </div>

            <div class="stat-card">
                <div>
                    <p>Completed Attempts</p>
                    <h2><?php echo number_format($totalAttempts); ?></h2>
                </div>

                <div class="stat-icon icon-purple">
                    <i class="fa-solid fa-file-circle-check"></i>
                </div>
            </div>

            <div class="stat-card">
                <div>
                    <p>Search Results</p>
                    <h2><?php echo number_format($totalStudents); ?></h2>
                </div>

                <div class="stat-icon icon-green">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </div>
            </div>

        </section>

        <section class="panel">

            <div class="panel-header">

                <div>
                    <h2>Registered Students</h2>

                    <p>
                        Student accounts and completed attempts on your examinations.
                    </p>
                </div>

                <form method="GET" action="students.php" class="search-form">

                    <input
                        type="search"
                        name="search"
                        class="search-input"
                        placeholder="Search name or email..."
                        value="<?php echo e($search); ?>"
                    >

                    <button type="submit" class="btn">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        Search
                    </button>

                    <?php if ($search !== ''): ?>
                        <a href="students.php" class="btn btn-secondary" title="Clear search">
                            <i class="fa-solid fa-xmark"></i>
                        </a>
                    <?php endif; ?>

                </form>

            </div>

            <?php if (count($students) > 0): ?>

                <div class="table-wrapper">

                    <table>

                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Account Status</th>
                                <th>Completed Attempts</th>
                                <th>Average Score</th>
                                <th>Last Activity</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($students as $student): ?>

                            <?php
                            $studentName = $student['full_name'] ?? 'Unnamed Student';
                            $studentStatus = strtolower(
                                trim((string) ($student['status'] ?? 'unknown'))
                            );

                            $statusClass = 'badge-other';

                            if ($studentStatus === 'active') {
                                $statusClass = 'badge-active';
                            } elseif (
                                $studentStatus === 'inactive' ||
                                $studentStatus === 'disabled'
                            ) {
                                $statusClass = 'badge-inactive';
                            }

                            $studentInitial = strtoupper(
                                substr(trim($studentName), 0, 1)
                            );

                            $average = $student['average_percentage'];
                            ?>

                            <tr>

                                <td>
                                    <div class="student-info">

                                        <div class="student-avatar">
                                            <?php echo e($studentInitial); ?>
                                        </div>

                                        <div>
                                            <div class="student-name">
                                                <?php echo e($studentName); ?>
                                            </div>

                                            <div class="student-email">
                                                <?php echo e($student['email']); ?>
                                            </div>
                                        </div>

                                    </div>
                                </td>

                                <td>
                                    <span class="badge <?php echo e($statusClass); ?>">
                                        <?php echo e($student['status'] ?? 'Unknown'); ?>
                                    </span>
                                </td>

                                <td>
                                    <?php echo number_format((int) $student['total_attempts']); ?>
                                </td>

                                <td>
                                    <?php if ($average !== null): ?>

                                        <span class="percentage">
                                            <?php echo number_format((float) $average, 2); ?>%
                                        </span>

                                    <?php else: ?>

                                        <span class="muted">No completed attempts</span>

                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?php if (!empty($student['last_attempt'])): ?>

                                        <?php
                                        $timestamp = strtotime($student['last_attempt']);

                                        echo $timestamp !== false
                                            ? e(date('d M Y, H:i', $timestamp))
                                            : '—';
                                        ?>

                                    <?php else: ?>

                                        <span class="muted">No activity</span>

                                    <?php endif; ?>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="empty-state">

                    <i class="fa-solid fa-users"></i>

                    <h3>No Students Found</h3>

                    <?php if ($search !== ''): ?>

                        <p>
                            No student accounts matched
                            <strong><?php echo e($search); ?></strong>.
                            Try another name or email address.
                        </p>

                    <?php else: ?>

                        <p>
                            There are currently no student accounts in the database,
                            or no student accounts match the current query.
                        </p>

                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

    <footer class="footer">
        ExamPortal &copy; <?php echo date('Y'); ?> |
        Online Examination and Assessment System
    </footer>

</main>

</body>
</html>