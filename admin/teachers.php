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
| CREATE TEACHER
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_teacher"])) {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = strtolower(trim($_POST["email"] ?? ""));
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        $full_name === "" ||
        $email === "" ||
        $password === "" ||
        $confirm_password === ""
    ) {

        $message = "Please complete all required fields.";
        $message_type = "error";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Please enter a valid email address.";
        $message_type = "error";

    } elseif (strlen($password) < 8) {

        $message = "Password must contain at least 8 characters.";
        $message_type = "error";

    } elseif ($password !== $confirm_password) {

        $message = "Passwords do not match.";
        $message_type = "error";

    } else {

        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
        ");

        $check->execute([$email]);

        if ($check->fetch()) {

            $message = "An account with this email already exists.";
            $message_type = "error";

        } else {

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare("
                INSERT INTO users
                (
                    full_name,
                    email,
                    student_number,
                    password,
                    role,
                    status
                )
                VALUES
                (?, ?, NULL, ?, 'teacher', 'active')
            ");

            $stmt->execute([
                $full_name,
                $email,
                $hashed_password
            ]);

            $message = "Teacher account created successfully.";
            $message_type = "success";
        }
    }
}


/*
|--------------------------------------------------------------------------
| EDIT TEACHER
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["edit_teacher"])) {

    $teacher_id = (int)($_POST["teacher_id"] ?? 0);
    $full_name = trim($_POST["edit_full_name"] ?? "");
    $email = strtolower(trim($_POST["edit_email"] ?? ""));

    if ($teacher_id <= 0 || $full_name === "" || $email === "") {
        $message = "Please complete all required teacher details.";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address.";
        $message_type = "error";
    } else {
        $check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE email = ?
            AND id <> ?
        ");
        $check->execute([$email, $teacher_id]);

        if ($check->fetch()) {
            $message = "Another account is already using this email address.";
            $message_type = "error";
        } else {
            $update = $pdo->prepare("
                UPDATE users
                SET full_name = ?, email = ?
                WHERE id = ?
                AND role = 'teacher'
            ");
            $update->execute([$full_name, $email, $teacher_id]);

            $message = "Teacher details updated successfully.";
            $message_type = "success";
        }
    }
}


/*
|--------------------------------------------------------------------------
| RESET TEACHER PASSWORD
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["reset_password"])) {

    $teacher_id = (int)($_POST["teacher_id"] ?? 0);
    $new_password = $_POST["new_password"] ?? "";
    $confirm_new_password = $_POST["confirm_new_password"] ?? "";

    if ($teacher_id <= 0 || $new_password === "" || $confirm_new_password === "") {
        $message = "Please enter and confirm the new password.";
        $message_type = "error";
    } elseif (strlen($new_password) < 8) {
        $message = "The new password must contain at least 8 characters.";
        $message_type = "error";
    } elseif ($new_password !== $confirm_new_password) {
        $message = "The new passwords do not match.";
        $message_type = "error";
    } else {
        $teacher_check = $pdo->prepare("
            SELECT id
            FROM users
            WHERE id = ?
            AND role = 'teacher'
        ");
        $teacher_check->execute([$teacher_id]);

        if (!$teacher_check->fetch()) {
            $message = "Teacher account not found.";
            $message_type = "error";
        } else {
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            $update = $pdo->prepare("
                UPDATE users
                SET password = ?
                WHERE id = ?
                AND role = 'teacher'
            ");
            $update->execute([$hashed_password, $teacher_id]);

            $message = "Teacher password reset successfully.";
            $message_type = "success";
        }
    }
}


/*
|--------------------------------------------------------------------------
| CHANGE TEACHER STATUS
|--------------------------------------------------------------------------
*/

if (isset($_GET["toggle"])) {

    $teacher_id = (int)$_GET["toggle"];

    $stmt = $pdo->prepare("
        SELECT status
        FROM users
        WHERE id = ?
        AND role = 'teacher'
    ");

    $stmt->execute([$teacher_id]);

    $teacher = $stmt->fetch();

    if ($teacher) {

        $new_status =
            $teacher["status"] === "active"
                ? "inactive"
                : "active";

        $update = $pdo->prepare("
            UPDATE users
            SET status = ?
            WHERE id = ?
            AND role = 'teacher'
        ");

        $update->execute([
            $new_status,
            $teacher_id
        ]);

        header("Location: teachers.php");
        exit;
    }
}


/*
|--------------------------------------------------------------------------
| GET TEACHERS
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT
        id,
        full_name,
        email,
        status,
        created_at

    FROM users

    WHERE role = 'teacher'

    ORDER BY created_at DESC
");

$teachers = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Teachers | ExamPortal</title>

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
        .teacher-actions { display: flex; align-items: center; gap: 8px; }
        .teacher-action-button { width: 36px; height: 36px; border: 1px solid #2d3748; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; background: #151b23; color: #9fb3c8; cursor: pointer; text-decoration: none; transition: .2s ease; }
        .teacher-action-button:hover { transform: translateY(-1px); }
        .edit-action:hover { color: #60a5fa; border-color: #3b82f6; background: rgba(59,130,246,.12); }
        .password-action:hover { color: #fbbf24; border-color: #f59e0b; background: rgba(245,158,11,.12); }
        .status-action:hover { color: #f87171; border-color: #ef4444; background: rgba(239,68,68,.12); }
        .modal-teacher-name { margin-top: 6px; color: #8ea3b7; font-size: 13px; }
    </style>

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


            <a
                href="teachers.php"
                class="menu-item active"
            >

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

            <a
                href="../logout.php"
                class="menu-item logout"
            >

                <i class="fa-solid fa-arrow-right-from-bracket"></i>

                <span>Logout</span>

            </a>

        </div>


    </aside>


    <!-- MAIN CONTENT -->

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

                    <h1>Teacher Management</h1>

                    <p>
                        Create and manage teacher accounts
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

                    <h2>Teachers</h2>

                    <p>
                        Manage teaching staff and system access.
                    </p>

                </div>


                <button
                    class="primary-button"
                    onclick="openTeacherModal()"
                >

                    <i class="fa-solid fa-user-plus"></i>

                    Add Teacher

                </button>

            </div>


            <?php if ($message): ?>

                <div class="page-alert <?= htmlspecialchars($message_type) ?>">

                    <?= htmlspecialchars($message) ?>

                </div>

            <?php endif; ?>


            <div class="table-card">


                <div class="table-header">

                    <div>

                        <h3>Teaching Staff</h3>

                        <p>

                            <?= count($teachers) ?>

                            teacher<?= count($teachers) === 1 ? "" : "s" ?>

                            registered

                        </p>

                    </div>


                    <div class="search-box">

                        <i class="fa-solid fa-magnifying-glass"></i>

                        <input
                            type="text"
                            id="teacherSearch"
                            placeholder="Search teachers..."
                            onkeyup="searchTeachers()"
                        >

                    </div>

                </div>


                <?php if (empty($teachers)): ?>


                    <div class="large-empty-state">

                        <div class="empty-circle">

                            <i class="fa-solid fa-chalkboard-user"></i>

                        </div>

                        <h3>No teachers registered</h3>

                        <p>
                            Create your first teacher account
                            to begin managing examinations.
                        </p>

                        <button
                            class="primary-button"
                            onclick="openTeacherModal()"
                        >

                            <i class="fa-solid fa-user-plus"></i>

                            Add First Teacher

                        </button>

                    </div>


                <?php else: ?>


                    <div class="table-responsive">

                        <table id="teachersTable">

                            <thead>

                            <tr>

                                <th>Teacher</th>

                                <th>Email</th>

                                <th>Status</th>

                                <th>Created</th>

                                <th>Actions</th>

                            </tr>

                            </thead>


                            <tbody>


                            <?php foreach ($teachers as $teacher): ?>


                                <tr>

                                    <td>

                                        <div class="subject-name">

                                            <div class="table-icon">

                                                <?= strtoupper(
                                                    substr(
                                                        $teacher["full_name"],
                                                        0,
                                                        1
                                                    )
                                                ) ?>

                                            </div>

                                            <strong>

                                                <?= htmlspecialchars(
                                                    $teacher["full_name"]
                                                ) ?>

                                            </strong>

                                        </div>

                                    </td>


                                    <td>

                                        <?= htmlspecialchars(
                                            $teacher["email"]
                                        ) ?>

                                    </td>


                                    <td>

                                        <span
                                            class="teacher-status <?= htmlspecialchars(
                                                $teacher["status"]
                                            ) ?>"
                                        >

                                            <?= htmlspecialchars(
                                                ucfirst(
                                                    $teacher["status"]
                                                )
                                            ) ?>

                                        </span>

                                    </td>


                                    <td>

                                        <?= date(
                                            "d M Y",
                                            strtotime(
                                                $teacher["created_at"]
                                            )
                                        ) ?>

                                    </td>


                                    <td>

                                        <div class="teacher-actions">

                                            <button
                                                type="button"
                                                class="teacher-action-button edit-action"
                                                title="Edit Teacher"
                                                onclick='openEditTeacherModal(<?= (int)$teacher["id"] ?>, <?= json_encode($teacher["full_name"]) ?>, <?= json_encode($teacher["email"]) ?>)'
                                            >
                                                <i class="fa-solid fa-pen-to-square"></i>
                                            </button>

                                            <button
                                                type="button"
                                                class="teacher-action-button password-action"
                                                title="Reset Password"
                                                onclick='openPasswordModal(<?= (int)$teacher["id"] ?>, <?= json_encode($teacher["full_name"]) ?>)'
                                            >
                                                <i class="fa-solid fa-key"></i>
                                            </button>

                                            <a
                                                href="teachers.php?toggle=<?= (int)$teacher["id"] ?>"
                                                class="teacher-action-button status-action"
                                                title="<?= $teacher["status"] === "active" ? "Deactivate Teacher" : "Activate Teacher" ?>"
                                                onclick="return confirm('Change this teacher account status?');"
                                            >
                                                <?php if ($teacher["status"] === "active"): ?>
                                                    <i class="fa-solid fa-user-lock"></i>
                                                <?php else: ?>
                                                    <i class="fa-solid fa-user-check"></i>
                                                <?php endif; ?>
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


<!-- ADD TEACHER MODAL -->

<div
    class="modal-overlay"
    id="teacherModal"
>

    <div class="modal-box">


        <div class="modal-header">

            <div>

                <h3>Add New Teacher</h3>

                <p>
                    Create login credentials for a teacher.
                </p>

            </div>

            <button
                class="close-modal"
                type="button"
                onclick="closeTeacherModal()"
            >

                <i class="fa-solid fa-xmark"></i>

            </button>

        </div>


        <form method="POST">

            <div class="modal-body">


                <div class="page-form-group">

                    <label>Full Name</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Teacher's full name"
                        required
                    >

                </div>


                <div class="page-form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="teacher@school.com"
                        required
                    >

                </div>


                <div class="page-form-group">

                    <label>Password</label>

                    <input
                        type="password"
                        name="password"
                        placeholder="Minimum 8 characters"
                        required
                    >

                </div>


                <div class="page-form-group">

                    <label>Confirm Password</label>

                    <input
                        type="password"
                        name="confirm_password"
                        placeholder="Enter password again"
                        required
                    >

                </div>


            </div>


            <div class="modal-footer">

                <button
                    type="button"
                    class="secondary-button"
                    onclick="closeTeacherModal()"
                >
                    Cancel
                </button>


                <button
                    type="submit"
                    name="add_teacher"
                    class="primary-button"
                >

                    <i class="fa-solid fa-user-plus"></i>

                    Create Teacher

                </button>

            </div>

        </form>

    </div>

</div>


<!-- EDIT TEACHER MODAL -->
<div class="modal-overlay" id="editTeacherModal">
    <div class="modal-box">
        <div class="modal-header">
            <div>
                <h3>Edit Teacher</h3>
                <p>Update the teacher's name and email address.</p>
            </div>
            <button class="close-modal" type="button" onclick="closeEditTeacherModal()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST">
            <input type="hidden" name="teacher_id" id="editTeacherId">
            <div class="modal-body">
                <div class="page-form-group">
                    <label>Full Name</label>
                    <input type="text" name="edit_full_name" id="editTeacherName" required>
                </div>
                <div class="page-form-group">
                    <label>Email Address</label>
                    <input type="email" name="edit_email" id="editTeacherEmail" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="secondary-button" onclick="closeEditTeacherModal()">Cancel</button>
                <button type="submit" name="edit_teacher" class="primary-button">
                    <i class="fa-solid fa-floppy-disk"></i> Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<!-- RESET PASSWORD MODAL -->
<div class="modal-overlay" id="passwordModal">
    <div class="modal-box">
        <div class="modal-header">
            <div>
                <h3>Reset Teacher Password</h3>
                <p>Set a new login password for this teacher.</p>
                <div class="modal-teacher-name" id="passwordTeacherName"></div>
            </div>
            <button class="close-modal" type="button" onclick="closePasswordModal()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST">
            <input type="hidden" name="teacher_id" id="passwordTeacherId">
            <div class="modal-body">
                <div class="page-form-group">
                    <label>New Password</label>
                    <input type="password" name="new_password" id="newTeacherPassword" placeholder="Minimum 8 characters" minlength="8" required>
                </div>
                <div class="page-form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="confirm_new_password" placeholder="Enter new password again" minlength="8" required>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="secondary-button" onclick="closePasswordModal()">Cancel</button>
                <button type="submit" name="reset_password" class="primary-button" onclick="return confirm('Reset this teacher password?');">
                    <i class="fa-solid fa-key"></i> Reset Password
                </button>
            </div>
        </form>
    </div>
</div>

<script>

const teacherModal =
    document.getElementById("teacherModal");


function openTeacherModal() {

    teacherModal.classList.add("show");

}


function closeTeacherModal() {

    teacherModal.classList.remove("show");

}

const editTeacherModal = document.getElementById("editTeacherModal");
const passwordModal = document.getElementById("passwordModal");

function openEditTeacherModal(id, name, email) {
    document.getElementById("editTeacherId").value = id;
    document.getElementById("editTeacherName").value = name;
    document.getElementById("editTeacherEmail").value = email;
    editTeacherModal.classList.add("show");
}

function closeEditTeacherModal() {
    editTeacherModal.classList.remove("show");
}

function openPasswordModal(id, name) {
    document.getElementById("passwordTeacherId").value = id;
    document.getElementById("passwordTeacherName").textContent = "Teacher: " + name;
    passwordModal.classList.add("show");
    setTimeout(() => document.getElementById("newTeacherPassword").focus(), 100);
}

function closePasswordModal() {
    passwordModal.classList.remove("show");
}


window.addEventListener("click", function(event) {

    if (event.target === teacherModal) {
        closeTeacherModal();
    }

    if (event.target === editTeacherModal) {
        closeEditTeacherModal();
    }

    if (event.target === passwordModal) {
        closePasswordModal();
    }

});


const menuButton =
    document.getElementById("menuButton");

const sidebar =
    document.getElementById("sidebar");


menuButton.addEventListener("click", function() {

    sidebar.classList.toggle("show");

});


function searchTeachers() {

    const filter =
        document
            .getElementById("teacherSearch")
            .value
            .toLowerCase();

    const table =
        document.getElementById("teachersTable");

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

openTeacherModal();

</script>

<?php endif; ?>


</body>
</html>