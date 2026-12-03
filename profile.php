<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: auth/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$errors = [];
$successMessage = '';

function isValidNewPassword(string $password): bool
{
    return (bool) preg_match('/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9\s])[^\s]{6,8}$/', $password);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $deliveryAddress = trim($_POST['delivery_address'] ?? '');

        if ($fullName === '' || $email === '') {
            $errors[] = 'Full name and email are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (empty($errors)) {
            $stmt = $conn->prepare(
                'UPDATE `users` SET `full_name` = ?, `email` = ?, `phone` = ?, `delivery_address` = ? WHERE `id` = ?'
            );
            $stmt->bind_param('ssssi', $fullName, $email, $phone, $deliveryAddress, $userId);

            if ($stmt->execute()) {
                $successMessage = 'Profile updated successfully.';
            } else {
                $errors[] = 'Unable to update profile. That email may already be in use.';
            }
            $stmt->close();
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
            $stmt = $conn->prepare('SELECT `password_hash` FROM `users` WHERE `id` = ? LIMIT 1');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $stmt->bind_result($storedHash);
            $hasRow = $stmt->fetch();
            $stmt->close();

            if (!$hasRow || !password_verify($currentPassword, $storedHash)) {
                $errors[] = 'Current password is incorrect.';
            } else {
                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE `users` SET `password_hash` = ? WHERE `id` = ?');
                $upd->bind_param('si', $newHash, $userId);

                if ($upd->execute()) {
                    $successMessage = 'Password changed successfully.';
                } else {
                    $errors[] = 'Unable to update password.';
                }
                $upd->close();
            }
        }
    }
}

$stmt = $conn->prepare(
    'SELECT `full_name`, `email`, `phone`, `delivery_address`, `role` FROM `users` WHERE `id` = ? LIMIT 1'
);
$stmt->bind_param('i', $userId);
$stmt->execute();
$stmt->bind_result($fullName, $email, $phone, $deliveryAddress, $role);
$stmt->fetch();
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Member Profile - Byte Me Cookies</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="profile-page">
  <main class="container">
    <div class="card">
      <h1>Member Profile</h1>
      <div class="profile-meta">
        <p>Role: <strong><?php echo htmlspecialchars((string) $role, ENT_QUOTES, 'UTF-8'); ?></strong></p>
      </div>

      <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMessage, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endif; ?>

      <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></div>
      <?php endforeach; ?>

      <section>
        <h2>Edit Profile Details</h2>
        <form method="POST" action="profile.php">
          <input type="hidden" name="action" value="update_profile">

          <div class="form-group">
            <label for="full_name">Full Name</label>
            <input id="full_name" name="full_name" type="text" value="<?php echo htmlspecialchars((string) $fullName, ENT_QUOTES, 'UTF-8'); ?>" required>
          </div>

          <div class="form-group">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" value="<?php echo htmlspecialchars((string) $email, ENT_QUOTES, 'UTF-8'); ?>" required>
          </div>

          <div class="form-group">
            <label for="phone">Phone</label>
            <input id="phone" name="phone" type="text" value="<?php echo htmlspecialchars((string) $phone, ENT_QUOTES, 'UTF-8'); ?>">
          </div>

          <div class="form-group">
            <label for="delivery_address">Delivery Address</label>
            <textarea id="delivery_address" name="delivery_address" rows="3"><?php echo htmlspecialchars((string) $deliveryAddress, ENT_QUOTES, 'UTF-8'); ?></textarea>
          </div>

          <button type="submit" class="btn">Save Profile</button>
        </form>
      </section>
    </div>

    <div class="card">
      <section>
        <h2>Change Password</h2>
        <form method="POST" action="profile.php">
          <input type="hidden" name="action" value="change_password">

          <div class="form-group">
            <label for="current_password">Current Password</label>
            <input id="current_password" name="current_password" type="password" required>
          </div>

          <div class="form-group">
            <label for="new_password">New Password (6–8 chars, 1 uppercase, 1 number, 1 special char, no spaces)</label>
            <input id="new_password" name="new_password" type="password" required>
          </div>

          <div class="form-group">
            <label for="confirm_password">Confirm New Password</label>
            <input id="confirm_password" name="confirm_password" type="password" required>
          </div>

                  <button type="submit" class="btn">
              Update Password
          </button>
        </form>
      </section>

      <!-- LOGOUT INSIDE SAME CARD -->
      <div class="profile-logout">
          <form method="POST" action="auth/logout.php">
              <button type="submit" class="logout-link">
                  ↪ Log out
              </button>
          </form>
      </div>

    </div>
  </main>
</body>
</html>