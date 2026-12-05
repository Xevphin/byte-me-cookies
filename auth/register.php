<?php
require_once __DIR__ . '/../config/db.php';

$errors = [];
$success = "";

$full_name = "";
$email = "";
$phone = "";
$campus = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $campus = trim($_POST["campus"] ?? $_POST["delivery_address"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($full_name === "" || $email === "" || $password === "" || $confirm_password === "") {
        $errors[] = "Please fill in all required fields.";
    }

    if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    // Strict SRS Password Rule: 6–8 chars, 1 uppercase, 1 number, 1 special char, no spaces
    $password_pattern = '/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])[^\s]{6,8}$/';
    if (!preg_match($password_pattern, $password)) {
        $errors[] = "Password must be 6–8 characters with at least 1 uppercase letter, 1 number, 1 special character, and no spaces.";
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }

    if (!isset($_POST["privacy_notice"]) || $_POST["privacy_notice"] !== "1") {
        $errors[] = "Please agree to the Privacy Notice.";
    }

    if (empty($errors)) {
        $check = $conn->prepare("SELECT user_id FROM `USER` WHERE email = ? LIMIT 1");
        $check->bind_param("s", $email);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $errors[] = "This email is already registered.";
        }
        $check->close();
    }

    if (empty($errors)) {
        $baseUser = preg_replace('/[^a-zA-Z0-9_]/', '', strstr($email, '@', true)) ?: 'member';
        $username = substr($baseUser, 0, 15) . '_' . random_int(100, 999);
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO `USER` (username, email, password_hash, full_name, phone, campus)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssss", $username, $email, $password_hash, $full_name, $phone, $campus);

        if ($stmt->execute()) {
            $success = "Registration successful! You can now log in.";
            $full_name = $email = $phone = $campus = "";
        } else {
            $errors[] = "Registration failed. Please try again.";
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

    <title>Register - Byte Me Cookies</title>

    <link rel="stylesheet" href="../assets/css/style.css">

</head>

<body class="auth-page">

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

        <!-- INFORMATION MESSAGE -->
        <div class="auth-alert info">

            <span>ⓘ</span>

            <span>
                Please log in or register to add cookies to your cart.
            </span>

        </div>

        <!-- LOGIN / REGISTER TABS -->
        <div class="auth-tabs">

            <a href="login.php" class="auth-tab">
                Log in
            </a>

            <a href="register.php" class="auth-tab active">
                Register
            </a>

        </div>

        <!-- REGISTER TITLE -->
        <h1 class="auth-title">
            Create your account
        </h1>

        <p class="auth-description">
            Create your Byte Me Cookies account below.
        </p>

        <!-- SUCCESS MESSAGE -->
        <?php if ($success): ?>

            <div class="auth-alert success">
                <?= e($success); ?>
            </div>

            <a href="login.php"
               class="auth-submit"
               style="display:block;text-align:center;text-decoration:none;">

                Go to Login

            </a>

        <?php endif; ?>

        <!-- ERROR MESSAGES -->
        <?php if (!empty($errors)): ?>

            <div class="auth-alert error">

                <div>

                    <?php foreach ($errors as $error): ?>

                        <p><?= e($error); ?></p>

                    <?php endforeach; ?>

                </div>

            </div>

        <?php endif; ?>

        <!-- REGISTRATION FORM -->
        <?php if (!$success): ?>

        <form method="POST" action="" class="auth-form">

            <!-- FULL NAME -->
            <div class="form-group">

                <label>
                    Full Name <span class="required">*</span>
                </label>

                <input
                    type="text"
                    name="full_name"
                    value="<?= e($full_name); ?>"
                    maxlength="100"
                    autocomplete="name"
                    placeholder="Enter your full name"
                    required
                >

            </div>

            <!-- EMAIL -->
            <div class="form-group">

                <label>
                    Email <span class="required">*</span>
                </label>

                <input
                    type="email"
                    name="email"
                    value="<?= e($email); ?>"
                    maxlength="150"
                    autocomplete="email"
                    placeholder="Enter your email"
                    required
                >

            </div>

            <!-- PHONE -->
            <div class="form-group">
                <label>
                    Phone Number
                </label>
                <input
                    type="text"
                    name="phone"
                    value="<?= e($phone); ?>"
                    maxlength="25"
                    autocomplete="tel"
                    placeholder="e.g. 012-3456789"
                >
            </div>

            <!-- CAMPUS / DELIVERY LOCATION -->
            <div class="form-group">
                <label>
                    Campus / Default Delivery Location
                </label>
                <input
                    type="text"
                    name="campus"
                    value="<?= e($campus); ?>"
                    maxlength="100"
                    placeholder="e.g. Kolej Rafflesia / FCSIT UNIMAS"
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
                        id="password"
                        name="password"
                        minlength="6"
                        maxlength="8"
                        autocomplete="new-password"
                        placeholder="Enter password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('password', this)"
                        aria-label="Show password"
                        title="Show password"
                    >

                        <svg viewBox="0 0 24 24"
                             width="20"
                             height="20"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round">

                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>

                            <circle cx="12" cy="12" r="3"/>

                        </svg>

                    </button>

                </div>

                <small class="password-hint">
                    6–8 characters with at least 1 uppercase letter, 1 number, 1 special character, and no spaces.
                </small>

            </div>

            <!-- CONFIRM PASSWORD -->
            <div class="form-group">

                <label>
                    Confirm Password <span class="required">*</span>
                </label>

                <div class="password-wrap">

                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        minlength="6"
                        maxlength="8"
                        autocomplete="new-password"
                        placeholder="Re-enter password"
                        required
                    >

                    <button
                        type="button"
                        class="password-toggle"
                        onclick="togglePassword('confirm_password', this)"
                        aria-label="Show password"
                        title="Show password"
                    >

                        <svg viewBox="0 0 24 24"
                             width="20"
                             height="20"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.8"
                             stroke-linecap="round"
                             stroke-linejoin="round">

                            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>

                            <circle cx="12" cy="12" r="3"/>

                        </svg>

                    </button>

                </div>

            </div>

            <!-- PRIVACY NOTICE -->
            <div class="privacy-row">

                <input
                    type="checkbox"
                    id="privacy_notice"
                    name="privacy_notice"
                    value="1"
                    required
                >

                <label for="privacy_notice">

                    I agree to the

                    <a href="#" onclick="return false;">
                        Privacy Notice
                    </a>.

                    My data is used only to process my orders
                    (PDPA 2010).

                </label>

            </div>

            <!-- SUBMIT BUTTON -->
            <button type="submit" class="auth-submit">
                Create Account
            </button>

        </form>

        <?php endif; ?>

        <!-- BOTTOM LINK -->
        <div class="auth-bottom-link">

            Already a member?

            <a href="login.php">Log in</a>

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

        button.setAttribute("aria-label", "Hide password");
        button.setAttribute("title", "Hide password");

        button.innerHTML = `
            <svg viewBox="0 0 24 24"
                 width="20"
                 height="20"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.8"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                <path d="M3 3l18 18"/>

                <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>

                <path d="M9.9 5.2A11 11 0 0 1 12 5c6.5 0 10 7 10 7a16 16 0 0 1-3.2 3.9"/>

                <path d="M6.2 6.2C3.5 8 2 12 2 12s3.5 7 10 7c1.3 0 2.5-.3 3.5-.8"/>

            </svg>
        `;

    } else {

        field.type = "password";

        button.setAttribute("aria-label", "Show password");
        button.setAttribute("title", "Show password");

        button.innerHTML = `
            <svg viewBox="0 0 24 24"
                 width="20"
                 height="20"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.8"
                 stroke-linecap="round"
                 stroke-linejoin="round">

                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>

                <circle cx="12" cy="12" r="3"/>

            </svg>
        `;

    }

}

</script>

</body>
</html>
