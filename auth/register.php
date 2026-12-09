<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/locations.php';

$errors = [];
$success = "";

$username = "";
$full_name = "";
$email = "";
$phone = "";
$campus = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $campus = trim($_POST["campus"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    if ($username === "" || $full_name === "" || $email === "" || $password === "" || $confirm_password === "") {
        $errors[] = "Please fill in all required fields.";
    }

    if ($username !== "" && !preg_match('/^[A-Za-z0-9._]{3,30}$/', $username)) {
        $errors[] = "Username must be 3–30 characters (letters, numbers, dots, or underscores only).";
    }

    if ($full_name !== "" && !preg_match('/^[A-Za-z\s]+$/', $full_name)) {
        $errors[] = "Full name must contain alphabet letters and spaces only.";
    }

    if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($phone !== "" && !preg_match('/^01\d-?\d{7,8}$/', $phone)) {
        $errors[] = "Please enter a valid Malaysian phone number (e.g. 012-3456789).";
    }

    if ($campus !== "" && !in_array($campus, unimas_campus_flat_list(), true)) {
        $errors[] = "Please select a valid UNIMAS Kolej or Faculty.";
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
        $checkUser = $conn->prepare("SELECT user_id FROM `USER` WHERE username = ? LIMIT 1");
        $checkUser->bind_param("s", $username);
        $checkUser->execute();
        if ($checkUser->get_result()->num_rows > 0) {
            $errors[] = "This username is already taken.";
        }
        $checkUser->close();

        $checkEmail = $conn->prepare("SELECT user_id FROM `USER` WHERE email = ? LIMIT 1");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        if ($checkEmail->get_result()->num_rows > 0) {
            $errors[] = "This email is already registered.";
        }
        $checkEmail->close();
    }

    if (empty($errors)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $conn->prepare(
            "INSERT INTO `USER` (username, email, password_hash, full_name, phone, campus)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->bind_param("ssssss", $username, $email, $password_hash, $full_name, $phone, $campus);

        if ($stmt->execute()) {
            $success = "Registration successful! You can now log in with your username.";
            $username = $full_name = $email = $phone = $campus = "";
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
            <span class="auth-desktop-page-label">Register</span>
        </a>
        <a href="../index.php" class="auth-desktop-back">&larr; Back to Storefront</a>
    </div>
</header>

<div class="auth-stage">
<div class="auth-stage-inner">

    <!-- DESKTOP LEFT HERO COPY OVER WALLPAPER (shown >= 900px) -->
    <section class="auth-hero-copy" aria-label="Join Byte Me Cookies">
        <span class="auth-hero-eyebrow">UNIMAS Campus Bakery</span>
        <h2>Warm, gooey cookies baked fresh for your study nights.</h2>
        <p>Create your free member account in seconds to save your Kolej or Faculty location, pre-order every baking session, and view your order history.</p>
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

                <?php $fromCheckout = in_array($_GET['next'] ?? '', ['checkout.php', 'cart.php'], true); ?>

        <!-- INFORMATION MESSAGE (only when redirected from Cart / Checkout) -->
        <?php if ($fromCheckout): ?>
        <div class="auth-alert info">
            <span>ⓘ</span>
            <span>
                Please log in or register to continue to checkout.
            </span>
        </div>
        <?php endif; ?>

        <!-- LOGIN / REGISTER TABS -->
        <div class="auth-tabs">

            <a href="login.php<?= $fromCheckout ? '?next=' . urlencode($_GET['next']) : '' ?>" class="auth-tab">
                Log in
            </a>

            <a href="register.php<?= $fromCheckout ? '?next=' . urlencode($_GET['next']) : '' ?>" class="auth-tab active">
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

                <!-- USERNAME -->
            <div class="form-group">
                <label>
                    Username <span class="required">*</span>
                </label>
                <input
                    type="text"
                    name="username"
                    value="<?= e($username); ?>"
                    maxlength="30"
                    autocomplete="username"
                    placeholder="e.g. aina_bites"
                    required
                >
            </div>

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
                    pattern="[A-Za-z\s]+"
                    title="Full name must contain alphabet letters and spaces only"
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
                    type="tel"
                    name="phone"
                    value="<?= e($phone); ?>"
                    maxlength="12"
                    pattern="01[0-9]-?[0-9]{7,8}"
                    title="Use Malaysian mobile format, e.g. 012-3456789 or 011-22334455"
                    autocomplete="tel"
                    placeholder="e.g. 012-3456789"
                >
            </div>

                        <!-- CAMPUS / DELIVERY LOCATION -->
            <div class="form-group">
                <label>
                    Campus / Default Delivery Location
                </label>
                <select name="campus" class="input-control">
                    <?= render_campus_options($campus, 'Select your Kolej or Faculty'); ?>
                </select>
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

                    <a href="#" onclick="openPrivacyModal(); return false;">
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
</div>
</div>

<!-- DESKTOP FOOTER (shown >= 900px) -->
<footer class="auth-desktop-footer">
    <strong>BYTE ME COOKIES</strong>
    <span>Baked fresh at UNIMAS &middot; Group 10, 2026</span>
</footer>

<!-- PDPA 2010 Privacy Notice Modal -->
<div id="privacyModal"
     onclick="if (event.target === this) closePrivacyModal();"
     style="display:none;position:fixed;inset:0;background:rgba(42,22,18,0.58);z-index:200;align-items:center;justify-content:center;padding:20px;">
    <div role="dialog" aria-modal="true" aria-labelledby="privacyModalTitle"
         style="background:#FFFDF8;border:1.5px solid #7B2D3A;border-radius:20px;padding:24px;max-width:440px;width:100%;box-shadow:0 20px 48px rgba(0,0,0,0.28);">
        <h3 id="privacyModalTitle" style="font-family:Georgia,serif;color:#692536;margin:0 0 10px;font-size:1.25rem;">
            Privacy Notice (PDPA 2010)
        </h3>
        <p style="font-size:0.86rem;line-height:1.55;color:#5C4740;margin:0 0 12px;">
            Byte Me Cookies collects your name, username, email, phone number, and UNIMAS campus location strictly to process your cookie pre-orders, verify DuitNow payments, and arrange Campus Carting pickup or Campus Runner delivery.
        </p>
        <p style="font-size:0.86rem;line-height:1.55;color:#5C4740;margin:0 0 18px;">
            Your personal data is never sold or shared with third parties and is protected in accordance with Malaysia's Personal Data Protection Act 2010 (PDPA).
        </p>
        <button type="button" class="auth-submit" style="margin:0;" onclick="closePrivacyModal();">
            I Understand
        </button>
    </div>
</div>

<!-- PASSWORD VISIBILITY & PRIVACY MODAL -->
<script>
function openPrivacyModal() {
    document.getElementById('privacyModal').style.display = 'flex';
}
function closePrivacyModal() {
    document.getElementById('privacyModal').style.display = 'none';
}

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
