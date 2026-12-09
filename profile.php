<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/config/locations.php';
require_member();

$userId = current_user_id();
$errors = [];
$successMessage = '';

function isValidNewPassword(string $password): bool
{
    return (bool) preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])[^\s]{6,8}$/', $password);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_valid($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please refresh the page and try again.';
    } elseif ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $campus = trim($_POST['delivery_address'] ?? '');

        if ($fullName === '') {
            $errors[] = 'Full name is required.';
        } elseif (!preg_match('/^[A-Za-z\s]+$/', $fullName)) {
            $errors[] = 'Full name must contain alphabet letters and spaces only.';
        }

        if ($phone !== '' && !preg_match('/^01\d-?\d{7,8}$/', $phone)) {
            $errors[] = 'Please enter a valid Malaysian phone number (e.g. 012-3456789).';
        }

        if ($campus !== '' && !in_array($campus, unimas_campus_flat_list(), true)) {
            $errors[] = 'Please select a valid UNIMAS Kolej or Faculty.';
        }

        if (empty($errors)) {
            try {
                // Username and Email are locked and excluded from UPDATE
                $stmt = $conn->prepare(
                    'UPDATE `USER` SET `full_name` = ?, `phone` = ?, `campus` = ? WHERE `user_id` = ?'
                );
                $stmt->bind_param('sssi', $fullName, $phone, $campus, $userId);
                $stmt->execute();
                $stmt->close();

                $_SESSION['full_name'] = $fullName;
                $successMessage = 'Profile updated successfully.';
            } catch (mysqli_sql_exception $e) {
                $errors[] = 'Unable to update profile right now. Please try again.';
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'All password fields are required.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirmation do not match.';
        } elseif (!isValidNewPassword($newPassword)) {
            $errors[] = 'New password must be 6–8 characters with at least 1 uppercase letter, 1 number, 1 special character, and no spaces.';
        }

        if (empty($errors)) {
            $stmt = $conn->prepare('SELECT `password_hash` FROM `USER` WHERE `user_id` = ? LIMIT 1');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->bind_result($storedHash);
            $hasRow = $stmt->fetch();
            $stmt->close();

            if (!$hasRow || !password_verify($currentPassword, $storedHash)) {
                $errors[] = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE `USER` SET `password_hash` = ? WHERE `user_id` = ?');
                $upd->bind_param('si', $newHash, $userId);
                $upd->execute();
                $upd->close();
                $successMessage = 'Password changed successfully.';
            }
        }
    }
}

$username = '';
$fullName = '';
$email = '';
$phone = '';
$deliveryAddress = '';
$role = 'member';

$stmt = $conn->prepare(
    'SELECT `username`, `full_name`, `email`, `phone`, `campus`, `role` FROM `USER` WHERE `user_id` = ? LIMIT 1'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$stmt->bind_result($username, $fullName, $email, $phone, $deliveryAddress, $role);
$stmt->fetch();
$stmt->close();

$initialsSource = trim((string) $fullName) !== '' ? trim((string) $fullName) : 'BM';
$nameParts = preg_split('/\s+/', $initialsSource);
$initials = strtoupper(
    substr($nameParts[0] ?? 'B', 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : substr($nameParts[0] ?? 'M', 1, 1))
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Member Profile - Byte Me Cookies</title>
  <link rel="stylesheet" href="assets/css/fonts.css">
  <link rel="stylesheet" href="assets/css/style.css?v=3">
  <link rel="stylesheet" href="assets/css/storefront.css">
</head>
<body class="app-body store">
  <?php include __DIR__ . '/includes/header.php'; ?>

  <main class="page-content">
    <section class="profile-hero">
      <div class="profile-avatar"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
      <div class="profile-hero-info">
        <h1><?php echo htmlspecialchars((string) $fullName !== '' ? (string) $fullName : 'Member', ENT_QUOTES, 'UTF-8'); ?></h1>
        <p>@<?php echo htmlspecialchars((string) $username, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo htmlspecialchars(ucfirst((string) $role), ENT_QUOTES, 'UTF-8'); ?> Member</p>
      </div>
    </section>

    <div class="status-banner">
      <span class="status-icon">&#128293;</span>
      <div class="status-copy">
        <strong>Account ready &middot; <?php echo htmlspecialchars(ucfirst((string) $role), ENT_QUOTES, 'UTF-8'); ?></strong>
        <a href="my-orders.php">View order history &rarr;</a>
      </div>
    </div>

    <?php if ($successMessage !== ''): ?>
      <div class="alert alert-success"><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
      <div class="alert alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endforeach; ?>

    <section class="form-section">
      <h2 class="section-heading">Personal details</h2>

      <form method="POST" action="profile.php" class="profile-form">
        <input type="hidden" name="action" value="update_profile">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-group">
          <label for="username">Username</label>
          <div class="input-locked-wrap">
            <svg class="input-lock-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <input
              id="username"
              type="text"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $username, ENT_QUOTES, 'UTF-8'); ?>"
              readonly
              aria-readonly="true"
            >
          </div>
          <small class="field-helper">Username cannot be changed</small>
        </div>

        <div class="form-group">
          <label for="email">Email</label>
          <div class="input-locked-wrap">
            <svg class="input-lock-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
            </svg>
            <input
              id="email"
              type="email"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $email, ENT_QUOTES, 'UTF-8'); ?>"
              readonly
              aria-readonly="true"
            >
          </div>
          <small class="field-helper">Email cannot be changed</small>
        </div>

                <div class="form-group">
          <label for="full_name">Full name <span class="req-star">*</span></label>
          <input
            id="full_name"
            name="full_name"
            type="text"
            class="input-control"
            pattern="[A-Za-z\s]+"
            title="Alphabet letters and spaces only"
            value="<?php echo htmlspecialchars((string) $fullName, ENT_QUOTES, 'UTF-8'); ?>"
            required
          >
        </div>

        <div class="form-group">
          <label for="phone">Phone number</label>
          <input
            id="phone"
            name="phone"
            type="text"
            class="input-control"
            placeholder="012-3456789"
            pattern="01\d-?\d{7,8}"
            title="Malaysian mobile number, e.g. 012-3456789"
            value="<?php echo htmlspecialchars((string) $phone, ENT_QUOTES, 'UTF-8'); ?>"
          >
        </div>

        <div class="form-group">
          <label for="delivery_address">Default delivery location / Campus</label>
          <select id="delivery_address" name="delivery_address" class="input-control">
            <?php echo render_campus_options((string) $deliveryAddress, 'Select your Kolej or Faculty'); ?>
          </select>
        </div>

        <button type="submit" class="btn btn-primary">Save Changes</button>
      </form>
    </section>

    <section class="form-section">
      <h2 class="section-heading">Change password</h2>

      <form method="POST" action="profile.php" class="profile-form">
        <input type="hidden" name="action" value="change_password">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-group">
          <label for="current_password">Current password <span class="req-star">*</span></label>
          <input id="current_password" name="current_password" type="password" class="input-control" required>
        </div>

        <div class="form-group">
          <label for="new_password">New password <span class="req-star">*</span></label>
          <input id="new_password" name="new_password" type="password" class="input-control"
                 placeholder="6–8 chars, 1 uppercase, 1 number, 1 special char, no spaces"
                 minlength="6" maxlength="8" required>
        </div>

        <div class="form-group">
          <label for="confirm_password">Confirm new password <span class="req-star">*</span></label>
          <input id="confirm_password" name="confirm_password" type="password" class="input-control"
                 minlength="6" maxlength="8" required>
        </div>

        <button type="submit" class="btn btn-outline">Update Password</button>
      </form>
    </section>

    <div class="logout-row">
      <a href="auth/logout.php" class="logout-link">&#8618; Log out</a>
    </div>
  </main>

  <?php include __DIR__ . '/includes/footer.php'; ?>
</body>
</html>