
<?php

require_once __DIR__ . '/config/auth_check.php';

echo "<h2>Session Test Successful!</h2>";

echo "User ID: " . htmlspecialchars((string)$_SESSION['user_id']) . "<br>";

echo "Role: " . htmlspecialchars($_SESSION['role']) . "<br>";

echo "Full Name: " . htmlspecialchars($_SESSION['full_name']) . "<br>";

echo "Email: " . htmlspecialchars($_SESSION['email']) . "<br>";

?>
