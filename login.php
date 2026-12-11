<?php

session_start();
require_once "includes/config.php";

$message = "";
$message_type = "";

/*
|--------------------------------------------------------------------------
| Registration success message
|--------------------------------------------------------------------------
*/

if (isset($_SESSION["registration_success"])) {

    $message = $_SESSION["registration_success"];
    $message_type = "success";

    unset($_SESSION["registration_success"]);
}


/*
|--------------------------------------------------------------------------
| Login
|--------------------------------------------------------------------------
*/

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if (empty($email) || empty($password)) {

        $message = "Please enter your email address and password.";
        $message_type = "error";

    } else {

        $stmt = $pdo->prepare(
            "SELECT * FROM users
             WHERE email = ?
             LIMIT 1"
        );

        $stmt->execute([$email]);

        $user = $stmt->fetch();

        if ($user && password_verify($password, $user["password"])) {

            if ($user["status"] !== "active") {

                $message = "Your account is currently inactive.";
                $message_type = "error";

            } else {

                session_regenerate_id(true);

                $_SESSION["user_id"] = $user["id"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["role"] = $user["role"];

                /*
                |--------------------------------------------------------------------------
                | Redirect according to role
                |--------------------------------------------------------------------------
                */

                if ($user["role"] === "admin") {

                    header("Location: admin/dashboard.php");
                    exit;

                } elseif ($user["role"] === "teacher") {

                    header("Location: teacher/dashboard.php");
                    exit;

                } else {

                    header("Location: student/dashboard.php");
                    exit;
                }
            }

        } else {

            $message = "Invalid email address or password.";
            $message_type = "error";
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

    <title>Login | Online Examination System</title>

    <link rel="stylesheet" href="css/style.css">

    <link
        rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css"
    >

</head>

<body class="auth-body">

<div class="auth-container">


    <!-- LEFT SIDE -->

    <div class="auth-brand">

        <div class="brand-content">

            <div class="brand-icon">

                <i class="fa-solid fa-graduation-cap"></i>

            </div>


            <h1>

                Online Examination

                <span>
                    & Assessment System
                </span>

            </h1>


            <p>

                Secure examinations, automated assessment and
                instant academic results from one powerful platform.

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


    <!-- RIGHT SIDE -->

    <div class="auth-form-section">

        <div class="auth-form-box">


            <div class="mobile-logo">

                <i class="fa-solid fa-graduation-cap"></i>

            </div>


            <h2>Welcome Back</h2>


            <p class="form-subtitle">

                Sign in to continue to your examination portal.

            </p>


            <?php if (!empty($message)): ?>

                <div class="alert <?= htmlspecialchars($message_type) ?>">

                    <?= htmlspecialchars($message) ?>

                </div>

            <?php endif; ?>


            <form method="POST" action="">


                <!-- EMAIL -->

                <div class="form-group">

                    <label>Email Address</label>

                    <div class="input-box">

                        <i class="fa-solid fa-envelope"></i>

                        <input
                            type="email"
                            name="email"
                            placeholder="Enter your email address"
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            autocomplete="email"
                            required
                        >

                    </div>

                </div>


                <!-- PASSWORD -->

                <div class="form-group">

                    <label>Password</label>

                    <div class="input-box">

                        <i class="fa-solid fa-lock"></i>

                        <input
                            type="password"
                            name="password"
                            id="password"
                            placeholder="Enter your password"
                            autocomplete="current-password"
                            required
                        >


                        <button
                            type="button"
                            class="password-toggle"
                            onclick="togglePassword()"
                            aria-label="Show password"
                        >

                            <i
                                class="fa-solid fa-eye"
                                id="passwordIcon"
                            ></i>

                        </button>

                    </div>

                </div>


                <!-- LOGIN BUTTON -->

                <button
                    type="submit"
                    class="auth-button"
                >

                    Sign In

                    <i class="fa-solid fa-arrow-right"></i>

                </button>

            </form>


            <p class="auth-switch">

                Don't have an account?

                <a href="register.php">

                    Create Account

                </a>

            </p>


        </div>

    </div>

</div>


<script>

function togglePassword() {

    const password =
        document.getElementById("password");

    const icon =
        document.getElementById("passwordIcon");


    if (password.type === "password") {

        password.type = "text";

        icon.classList.remove("fa-eye");

        icon.classList.add("fa-eye-slash");

    } else {

        password.type = "password";

        icon.classList.remove("fa-eye-slash");

        icon.classList.add("fa-eye");
    }
}

</script>

</body>

</html>