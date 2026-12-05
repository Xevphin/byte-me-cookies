<?php
/**
 * Page start for the storefront pages (Track A): <head> + the team's shared header (includes/header.php).
 * Set $pageTitle before including. Loads Pair 1's style.css first, then storefront.css on top.
 */
$pageTitle = $pageTitle ?? 'Byte Me Cookies';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <title><?= e($pageTitle) ?> - Byte Me Cookies</title>
  <link rel="icon" href="assets/images/byte-me-cookies-logo.png">
  <link rel="stylesheet" href="assets/css/fonts.css">
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/css/storefront.css?v=<?= filemtime(__DIR__ . "/../assets/css/storefront.css") ?>">
  <?php if (!empty($extraCss)): ?>
    <link rel="stylesheet" href="<?= e($extraCss) ?>?v=<?= filemtime(__DIR__ . '/../' . $extraCss) ?>">
  <?php endif; ?>
</head>
<body class="app-body store">
  <a class="skip-link" href="#main">Skip to content</a>
  <?php include __DIR__ . '/header.php'; ?>
  <main id="main" class="page-content store-main">
