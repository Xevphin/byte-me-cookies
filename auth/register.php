
<?php

// Connect to database
require_once __DIR__ . '/../config/db.php';

// Store messages
$errors = [];
$success = "";

// Form values
$full_name = "";
$email = "";
$phone = "";
$delivery_address = "";

// Process registration form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get form values
    $full_name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $delivery_address = trim($_POST["delivery_address"] ?? "");

    $password = $_POST["password"] ?? "";
    $confirm_password = $_POST["confirm_password"] ?? "";

    // 1. Validate required fields
    if ($full_name === "" || $email === "" || $password === "") {
        $errors[] = "Please fill in all required fields.";
    }

    // 2. Validate email
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    // 3. Validate password
    $password_pattern = '/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])[^\s]{6,8}$/';

    if (!preg_match($password_pattern, $password)) {
        $errors[] = "Password must be 6-8 characters and contain at least 1 uppercase letter, 1 number and 1 special character. No spaces allowed.";
    }

    // 4. Confirm password
    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match.";
    }

    // 5. Check duplicate email
    if (empty($errors)) {

        $check = $conn->prepare(
            "SELECT id FROM users WHERE email = ?"
        );

        $check->bind_param("s", $email);
        $check->execute();

        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $errors[] = "This email is already registered.";
        }

        $check->close();
    }

    // 6. Save user into database
    if (empty($errors)) {

        // Hash password before saving
        $password_hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        $stmt = $conn->prepare(
            "INSERT INTO users
            (full_name, email, password_hash, phone, delivery_address)
            VALUES (?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "sssss",
            $full_name,
            $email,
            $password_hash,
            $phone,
            $delivery_address
        );

        if ($stmt->execute()) {

            $success = "Registration successful! You can now log in.";

            // Clear form values
            $full_name = "";
            $email = "";
            $phone = "";
            $delivery_address = "";

        } else {
            $errors[] = "Registration failed. Please try again.";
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

    <title>Register - Byte Me Cookies</title>

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body>

<div class="container">

    <div class="card" style="max-width: 500px; margin: 40px auto;">

        <h1>Join Byte Me Cookies</h1>

        <p>Create your account below.</p>

        <!-- Success Message -->
        <?php if ($success): ?>

            <p style="color: green;">
                <?= e($success); ?>
            </p>

            <a href="login.php" class="btn">Go to Login</a>

        <?php endif; ?>

        <!-- Error Messages -->
        <?php if (!empty($errors)): ?>

            <div style="color: red; margin-bottom: 15px;">

                <?php foreach ($errors as $error): ?>
                    <p><?= e($error); ?></p>
                <?php endforeach; ?>

            </div>

        <?php endif; ?>

        <?php if (!$success): ?>

        <form method="POST" action="">

            <div class="form-group">
                <label>Full Name *</label>

                <input
                    type="text"
                    name="full_name"
                    value="<?= e($full_name); ?>"
                    maxlength="100"
                    autocomplete="name"
                    required
                >
            </div>

            <div class="form-group">
                <label>Email Address *</label>

                <input
                    type="email"
                    name="email"
                    value="<?= e($email); ?>"
                    maxlength="150"
                    autocomplete="email"
                    required
                >
            </div>

            <div class="form-group">
                <label>Phone Number</label>

                <input
                    type="tel"
                    name="phone"
                    value="<?= e($phone); ?>"
                    maxlength="20"
                    autocomplete="tel"
                >
            </div>

            <div class="form-group">
                <label>Delivery Address</label>

                <textarea
                    name="delivery_address"
                    rows="3"
                    autocomplete="street-address"
                ><?= e($delivery_address); ?></textarea>
            </div>

            <div class="form-group">
                <label>Password *</label>

                <input
                    type="password"
                    name="password"
                    minlength="6"
                    maxlength="8"
                    autocomplete="new-password"
                    required
                >

                <small>
                    6-8 characters, 1 uppercase,
                    1 number and 1 special character.
                    No spaces.
                </small>
            </div>

            <div class="form-group">
                <label>Confirm Password *</label>

                <input
                    type="password"
                    name="confirm_password"
                    minlength="6"
                    maxlength="8"
                    autocomplete="new-password"
                    required
                >
            </div>

            <button type="submit" class="btn">
                Create Account
            </button>

        </form>

        <?php endif; ?>

        <p style="margin-top: 20px;">
            Already have an account?
            <a href="login.php">Login here</a>
        </p>

    </div>

</div>

</body>
</html>
