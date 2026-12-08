<?php
session_start();
require_once __DIR__ . '/../config/db.php';

$error = "";
$success = "";
$info = (($_GET["logout"] ?? "") === "success") ? "You have been logged out." : "";

// Safe allow-list for post-login ?next= redirects (blocks open redirects)
$allowedNext = [
    'index.php', 'cookies.php', 'menu.php', 'cookie-details.php',
    'cart.php', 'checkout.php', 'my-orders.php', 'orders.php', 'profile.php'
];
$rawNext = $_POST["next"] ?? $_GET["next"] ?? "";
$nextPage = in_array(basename($rawNext), $allowedNext, true) ? basename($rawNext) : "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $identifier = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($identifier === "" || $password === "") {
        $error = "Please enter your username and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT user_id, username, full_name, email, password_hash, role
             FROM `USER`
             WHERE username = ? OR email = ?
             LIMIT 1"
        );
        $stmt->bind_param("ss", $identifier, $identifier);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($user = $result->fetch_assoc()) {
            if (password_verify($password, $user["password_hash"])) {
                session_regenerate_id(true);
                $_SESSION["user_id"] = $user["user_id"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["role"] = $user["role"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["email"] = $user["email"];

                if ($nextPage !== "") {
                    $redirectTo = "../" . $nextPage;
                } elseif ($user["role"] === "admin") {
                    $redirectTo = "../admin/dashboard.php";
                } else {
                    $redirectTo = "../profile.php";
                }
                header("Location: " . $redirectTo);
                exit;
            } else {
                $error = "Incorrect username or password.";
            }
        } else {
            $error = "Incorrect username or password.";
        }
        $stmt->close();
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - Byte Me Cookies</title>

    <link rel="stylesheet" href="../assets/css/style.css?v=2">

</head>

<body class="auth-page">

<!-- DESKTOP TOPBAR (Shopee-style concept, shown >= 900px) -->
<header class="auth-desktop-topbar">
    <div class="auth-desktop-topbar-inner">
        <a href="../index.php" class="auth-desktop-brand">
            <img src="../assets/images/byte-me-cookies-logo.png" alt="Byte Me Cookies Logo">
            <span class="auth-desktop-brand-name">Byte Me Cookies</span>
            <span class="auth-desktop-divider" aria-hidden="true"></span>
            <span class="auth-desktop-page-label">Log In</span>
        </a>
        <a href="../index.php" class="auth-desktop-back">&larr; Back to Storefront</a>
    </div>
</header>

<div class="auth-stage">
<div class="auth-stage-inner">

    <!-- DESKTOP LEFT HERO COPY OVER WALLPAPER (shown >= 900px) -->
    <section class="auth-hero-copy" aria-label="Welcome to Byte Me Cookies">
        <span class="auth-hero-eyebrow">Decode your cravings!</span>
        <h2>Freshly baked, byte-sized joy at UNIMAS.</h2>
        <p>Sign in to pre-order small-batch cookies, upload your DuitNow receipt, and follow your batch live from the oven to pickup or campus delivery.</p>
        <div class="auth-hero-pills">
            <span class="auth-hero-pill">Campus Carting Pickup · RM0</span>
            <span class="auth-hero-pill">Free Runner Delivery RM20+</span>
            <span class="auth-hero-pill">Live Order Tracking</span>
        </div>
    </section>

<div class="auth-wrapper">

    <!-- HEADER -->
    <header class="auth-header">

        <a href="../index.php" class="icon-link" aria-label="Back to Home" title="Back to Home">&larr;</a>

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

        <!-- LOGOUT INFO MESSAGE -->
        <?php if ($info && !$error): ?>

            <div class="auth-alert info">

                <span>ⓘ</span>

                <span><?= e($info); ?></span>

            </div>

        <?php endif; ?>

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
            <?php if ($nextPage !== ""): ?>
                <input type="hidden" name="next" value="<?= e($nextPage); ?>">
            <?php endif; ?>

                        <!-- USERNAME -->
            <div class="form-group">

                <label>
                    Username <span class="required">*</span>
                </label>

                <input
                    type="text"
                    name="username"
                    maxlength="150"
                    autocomplete="username"
                    placeholder="Enter your username (or email)"
                    value="<?= e($_POST["username"] ?? ""); ?>"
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
</div>
</div>

<!-- DESKTOP FOOTER (shown >= 900px) -->
<footer class="auth-desktop-footer">
    <strong>BYTE ME COOKIES</strong>
    <span>Baked fresh at UNIMAS &middot; Group 10, 2026</span>
</footer>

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
