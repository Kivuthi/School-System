<?php
session_start();
require_once "includes/config.php";

$message = "";
$message_type = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $student_number = trim($_POST["student_number"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if (
        empty($full_name) ||
        empty($email) ||
        empty($student_number) ||
        empty($password) ||
        empty($confirm_password)
    ) {
        $message = "Please complete all fields.";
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

        $check = $pdo->prepare(
            "SELECT id FROM users
             WHERE email = ? OR student_number = ?"
        );

        $check->execute([$email, $student_number]);

        if ($check->fetch()) {
            $message = "Email address or student number already exists.";
            $message_type = "error";

        } else {

            $hashed_password = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $stmt = $pdo->prepare(
                "INSERT INTO users
                (full_name, email, student_number, password, role)
                VALUES (?, ?, ?, ?, 'student')"
            );

            $stmt->execute([
                $full_name,
                $email,
                $student_number,
                $hashed_password
            ]);

            $_SESSION["registration_success"] =
                "Account created successfully. You can now log in.";

            header("Location: login.php");
            exit;
        }
    }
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

    <title>Create Account | Online Examination System</title>

    <link rel="stylesheet" href="css/style.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >
</head>

<body class="auth-body">

<div class="auth-container">

    <div class="auth-brand">

        <div class="brand-content">

            <div class="brand-icon">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>

            <h1>
                Online Examination
                <span>& Assessment System</span>
            </h1>

            <p>
                A secure and efficient platform for online
                examinations, automated assessment and instant results.
            </p>

            <div class="feature-list">

                <div>
                    <i class="fa-solid fa-circle-check"></i>
                    Secure examinations
                </div>

                <div>
                    <i class="fa-solid fa-circle-check"></i>
                    Automated marking
                </div>

                <div>
                    <i class="fa-solid fa-circle-check"></i>
                    Instant results
                </div>

                <div>
                    <i class="fa-solid fa-circle-check"></i>
                    Performance tracking
                </div>

            </div>

        </div>

    </div>


    <div class="auth-form-section">

        <div class="auth-form-box">

            <div class="mobile-logo">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>

            <h2>Create Student Account</h2>

            <p class="form-subtitle">
                Register to access your examinations and assessments.
            </p>

            <?php if (!empty($message)): ?>

                <div class="alert <?= htmlspecialchars($message_type) ?>">
                    <?= htmlspecialchars($message) ?>
                </div>

            <?php endif; ?>


            <form method="POST" action="">

                <div class="form-group">

                    <label>Full Name</label>

                    <div class="input-box">

                        <i class="fa-solid fa-user"></i>

                        <input
                            type="text"
                            name="full_name"
                            placeholder="Enter your full name"
                            value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label>Email Address</label>

                    <div class="input-box">

                        <i class="fa-solid fa-envelope"></i>

                        <input
                            type="email"
                            name="email"
                            placeholder="Enter your email address"
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label>Student Number</label>

                    <div class="input-box">

                        <i class="fa-solid fa-id-card"></i>

                        <input
                            type="text"
                            name="student_number"
                            placeholder="Example: STU001"
                            value="<?= htmlspecialchars($_POST['student_number'] ?? '') ?>"
                            required
                        >

                    </div>

                </div>


                <div class="form-group">

                    <label>Password</label>

                    <div class="input-box">

                        <i class="fa-solid fa-lock"></i>

                        <input
                            type="password"
                            name="password"
                            id="password"
                            placeholder="Minimum 8 characters"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            onclick="togglePassword('password', this)"
                        >
                            <i class="fa-solid fa-eye"></i>
                        </button>

                    </div>

                </div>


                <div class="form-group">

                    <label>Confirm Password</label>

                    <div class="input-box">

                        <i class="fa-solid fa-lock"></i>

                        <input
                            type="password"
                            name="confirm_password"
                            id="confirm_password"
                            placeholder="Enter password again"
                            required
                        >

                        <button
                            type="button"
                            class="password-toggle"
                            onclick="togglePassword('confirm_password', this)"
                        >
                            <i class="fa-solid fa-eye"></i>
                        </button>

                    </div>

                </div>


                <button class="auth-button" type="submit">

                    Create Account

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>


            <p class="auth-switch">

                Already have an account?

                <a href="login.php">
                    Sign In
                </a>

            </p>

        </div>

    </div>

</div>


<script>

function togglePassword(fieldId, button) {

    const field = document.getElementById(fieldId);
    const icon = button.querySelector("i");

    if (field.type === "password") {

        field.type = "text";

        icon.classList.remove("fa-eye");
        icon.classList.add("fa-eye-slash");

    } else {

        field.type = "password";

        icon.classList.remove("fa-eye-slash");
        icon.classList.add("fa-eye");
    }
}

</script>

</body>
</html>