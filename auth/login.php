
<?php

// Start session
session_start();

// Connect to database
require_once __DIR__ . '/../config/db.php';

// Store error and success messages
$error = "";
$success = "";

// Process login form
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Get form values
    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    // Validate empty fields
    if ($email === "" || $password === "") {

        $error = "Please enter your email and password.";

    } else {

        // Find user by email
        $stmt = $conn->prepare(
            "SELECT id, full_name, email, password_hash, role
             FROM users
             WHERE email = ?"
        );

        $stmt->bind_param("s", $email);
        $stmt->execute();

        $result = $stmt->get_result();

        // Check whether user exists
        if ($user = $result->fetch_assoc()) {

            // Verify password
            if (password_verify($password, $user["password_hash"])) {

                // Regenerate session ID for security
                session_regenerate_id(true);

                // Store user information in session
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

<body>

<div class="container">

    <div class="card" style="max-width: 450px; margin: 60px auto;">

        <h1>Welcome Back!</h1>

        <p>Login to your Byte Me Cookies account.</p>

        <!-- Error Message -->
        <?php if ($error): ?>

            <p style="color: red;">
                <?= e($error); ?>
            </p>

        <?php endif; ?>

        <!-- Success Message -->
        <?php if ($success): ?>

            <p style="color: green;">
                <?= e($success); ?>
            </p>

            <p>You are now logged in.</p>

            <form method="POST" action="logout.php">
                <button type="submit" class="btn">
                    Logout
                </button>
            </form>
            
        <?php else: ?>

            <form method="POST" action="">

                <div class="form-group">

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        maxlength="150"
                        autocomplete="email"
                        required
                    >

                </div>

                <div class="form-group">

                    <label>Password</label>

                    <input
                        type="password"
                        name="password"
                        autocomplete="current-password"
                        required
                    >

                </div>

                <button type="submit" class="btn">
                    Login
                </button>

            </form>

        <?php endif; ?>

        <p style="margin-top: 20px;">

            Don't have an account?

            <a href="register.php">Register here</a>

        </p>

    </div>

</div>

</body>
</html>
