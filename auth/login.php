
<?php

// Start session
session_start();

// Connect to database
require_once __DIR__ . '/../config/db.php';

// Store messages
$error = "";
$success = "";

// Process login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    // Validate empty fields
    if ($email === "" || $password === "") {

        $error = "Please enter your email and password.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address.";

    } else {

        // Find user using prepared statement
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password_hash, role
             FROM users
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        // Verify user credentials
        if ($user = $result->fetch_assoc()) {

            if (password_verify($password, $user["password_hash"])) {

                // Regenerate session ID
                session_regenerate_id(true);

                // Store session information
                $_SESSION["user_id"] = $user["id"];
                $_SESSION["role"] = $user["role"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["email"] = $user["email"];

                $success = "Login successful! Welcome, " .
                           $user["full_name"] . ".";

            } else {

                $error = "Invalid email or password.";

            }

        } else {

            $error = "Invalid email or password.";

        }

        $stmt->close();
    }
}

// Escape output to prevent XSS
function e($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - Byte Me Cookies</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="auth-page">

<div class="auth-wrapper">

    <!-- HEADER -->
    <header class="auth-header">

        <div class="menu-icon">☰</div>

        <div class="brand">

            <img
                src="../assets/images/byte-me-cookies-logo.png"
                alt="Byte Me Cookies Logo"
                class="brand-logo"
            >

            <div>
                <div class="brand-name">Byte Me Cookies</div>
                <div class="brand-tagline">Decode your cravings!</div>
            </div>

        </div>

    </header>

    <main class="auth-content">

        <!-- LOGIN / REGISTER TABS -->
        <div class="auth-tabs">

            <a href="login.php" class="auth-tab active">
                Log in
            </a>

            <a href="register.php" class="auth-tab">
                Register
            </a>

        </div>

        <!-- COOKIE BANNER -->
        <div class="cookie-banner">
            <img
                src="../assets/images/three-cookies.png"
                alt="Three cookies"
                class="cookie-banner-image"
    >
        </div>

        <!-- LOGIN TITLE -->
        <h1 class="auth-title">Welcome back!</h1>

        <p class="auth-description">
            Log in to order cookies and track your orders.
        </p>

        <!-- ERROR MESSAGE -->
        <?php if ($error): ?>

            <div class="auth-alert error">

                <span>ⓘ</span>

                <span><?= e($error); ?></span>

            </div>

        <?php endif; ?>

        <!-- SUCCESS MESSAGE -->
        <?php if ($success): ?>

            <div class="auth-alert success">
                <?= e($success); ?>
            </div>

            <p>You are now logged in.</p>

            <form method="POST" action="logout.php">

                <button type="submit" class="auth-submit">
                    Logout
                </button>

            </form>

        <?php else: ?>

        <!-- LOGIN FORM -->
        <form method="POST" action="" class="auth-form">

            <!-- EMAIL -->
            <div class="form-group">

                <label>
                    Email Address <span class="required">*</span>
                </label>

                <input
                    type="email"
                    name="email"
                    maxlength="150"
                    autocomplete="email"
                    placeholder="Enter your email"
                    value="<?= e($_POST["email"] ?? ""); ?>"
                    required
                >

            </div>

            <!-- PASSWORD -->
            <div class="form-group">

                <label>
                    Password <span class="required">*</span>
                </label>

                <div class="password-wrap">

                    <input
                        type="password"
                        id="login_password"
                        name="password"
                        autocomplete="current-password"
                        placeholder="Enter your password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('login_password', this)"
                        aria-label="Show password"
                    >
                        👁
                    </button>

                </div>

            </div>

            <!-- LOGIN BUTTON -->
            <button type="submit" class="auth-submit">
                Log in
            </button>

        </form>

        <?php endif; ?>

        <!-- BOTTOM LINK -->
        <div class="auth-bottom-link">

            New here?

            <a href="register.php">Create an account</a>

        </div>

    </main>

    <!-- FOOTER -->
    <footer class="auth-footer">

        <strong>BYTE ME COOKIES</strong>

        <small>
            Baked fresh at UNIMAS · Group 10, 2026
        </small>

    </footer>

</div>

<!-- PASSWORD VISIBILITY -->
<script>

function togglePassword(fieldId, button) {

    const field = document.getElementById(fieldId);

    if (field.type === "password") {

        field.type = "text";
        button.textContent = "◉";
        button.setAttribute("aria-label", "Hide password");

    } else {

        field.type = "password";
        button.textContent = "👁";
        button.setAttribute("aria-label", "Show password");

    }

}

</script>

</body>
</html>
