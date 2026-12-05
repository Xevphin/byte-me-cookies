<?php
require_once __DIR__ . '/auth_check.php';

// Restrict access to Administrators only (EI-10, SR-03)
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: /byte-me-cookies/index.php");
    exit;
}
?>