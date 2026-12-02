aza-database-auth

<?php

$host = "localhost";
$username = "root";
$password = "";
$database = "byte_me_cookies";

// Create database connection
$conn = new mysqli(
    $host,
    $username,
    $password,
    $database
);

// Check connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// Set character encoding
$conn->set_charset("utf8mb4");

?>
=======
<?php
$host = '127.0.0.1';
$dbName = 'byte_me_cookies';
$username = 'root';
$password = '';

$conn = new mysqli($host, $username, $password, $dbName);

if ($conn->connect_error) {
    die('Database connection failed.');
}

$conn->set_charset('utf8mb4');
syifaa-member-profile
