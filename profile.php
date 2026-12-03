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
        $username = trim($_POST['username'] ?? '');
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
                'UPDATE `users` SET `username` = ?, `full_name` = ?, `email` = ?, `phone` = ?, `delivery_address` = ? WHERE `id` = ?'
            );
            if ($stmt) {
                $stmt->bind_param('sssssi', $username, $fullName, $email, $phone, $deliveryAddress, $userId);
                if ($stmt->execute()) {
                    $successMessage = 'Profile updated successfully.';
                } else {
                    $errors[] = 'Unable to update profile. That email or username may already be in use.';
                }
                $stmt->close();
            } else {
                $errors[] = 'Unable to prepare profile update query.';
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

$username = '';
$fullName = '';
$email = '';
$phone = '';
$deliveryAddress = '';
$role = 'member';

$stmt = $conn->prepare(
    'SELECT `username`, `full_name`, `email`, `phone`, `delivery_address`, `role` FROM `users` WHERE `id` = ? LIMIT 1'
);
if ($stmt) {
    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $stmt->bind_result($username, $fullName, $email, $phone, $deliveryAddress, $role);
    $stmt->fetch();
    $stmt->close();
}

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
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="app-body">
  <div id="sidebar-backdrop" class="sidebar-backdrop" hidden></div>

  <aside id="sidebar-drawer" class="sidebar-drawer" aria-label="Sidebar Navigation" hidden>
    <div class="sidebar-header">
      <div>
        <h2 class="sidebar-brand">Byte Me Cookies</h2>
        <p class="sidebar-tagline">Dough your cravings!</p>
      </div>
      <button type="button" id="close-sidebar-btn" class="sidebar-close-btn" aria-label="Close navigation">&times;</button>
    </div>

    <p class="sidebar-section-label">EXPLORE</p>
    <nav class="sidebar-nav">
      <a href="index.php" class="sidebar-link">Home <span>&rsaquo;</span></a>
      <a href="menu.php" class="sidebar-link">Shop cookies <span>&rsaquo;</span></a>
      <a href="promotions.php" class="sidebar-link">Promotions <span>&rsaquo;</span></a>
      <a href="baking-schedule.php" class="sidebar-link">Baking schedule <span>&rsaquo;</span></a>
      <a href="profile.php" class="sidebar-link is-active">Profile <span>&rsaquo;</span></a>
    </nav>

    <div class="sidebar-promo-card">
      <h3>Fresh from the oven</h3>
      <p>Check the next baking session before placing your order.</p>
      <a href="baking-schedule.php" class="sidebar-promo-link">View baking session &rarr;</a>
    </div>

    <div class="sidebar-footer-note">
      <strong>Baked fresh at UNIMAS</strong>
      <span>Byte-sized joy, baked for you.</span>
    </div>
  </aside>

  <div class="phone-shell">
    <header class="topbar">
      <button type="button" id="open-sidebar-btn" class="icon-btn" aria-label="Open navigation">
        <span></span>
        <span></span>
        <span></span>
      </button>

      <a href="index.php" class="brand-lockup">
        <img src="assets/images/logo.png" alt="Byte Me Cookies" class="brand-logo" onerror="this.style.display='none'">
        <div>
          <div class="brand-title">Byte Me Cookies</div>
          <div class="brand-subtitle">Decode your cravings!</div>
        </div>
      </a>

      <div class="topbar-actions">
        <a href="cart.php" class="icon-link" aria-label="Cart">&#128717;</a>
        <a href="profile.php" class="icon-link" aria-label="Member Profile">&#128100;</a>
      </div>
    </header>

    <main class="page-content">
      <section class="profile-hero">
        <div class="profile-avatar"><?php echo htmlspecialchars($initials, ENT_QUOTES, 'UTF-8'); ?></div>
        <div class="profile-hero-info">
          <h1><?php echo htmlspecialchars((string) $fullName !== '' ? (string) $fullName : 'Member', ENT_QUOTES, 'UTF-8'); ?></h1>
          <p>
            <?php if (trim((string) $username) !== ''): ?>
              @<?php echo htmlspecialchars((string) $username, ENT_QUOTES, 'UTF-8'); ?> &middot;
            <?php endif; ?>
            <?php echo htmlspecialchars(ucfirst((string) $role), ENT_QUOTES, 'UTF-8'); ?> Member
          </p>
        </div>
      </section>

      <div class="status-banner">
        <span class="status-icon">&#128293;</span>
        <div class="status-copy">
          <strong>Account ready &middot; <?php echo htmlspecialchars(ucfirst((string) $role), ENT_QUOTES, 'UTF-8'); ?></strong>
          <a href="orders.php">View order history &rarr;</a>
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

          <div class="form-group">
            <label for="username">Username</label>
            <input
              id="username"
              name="username"
              type="text"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $username, ENT_QUOTES, 'UTF-8'); ?>"
            >
          </div>

          <div class="form-group">
            <label for="email">Email <span class="req-star">*</span></label>
            <input
              id="email"
              name="email"
              type="email"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $email, ENT_QUOTES, 'UTF-8'); ?>"
              required
            >
          </div>

          <div class="form-group">
            <label for="full_name">Full name <span class="req-star">*</span></label>
            <input
              id="full_name"
              name="full_name"
              type="text"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $fullName, ENT_QUOTES, 'UTF-8'); ?>"
              required
            >
          </div>

          <div class="form-group">
            <label for="phone">Phone number <span class="req-star">*</span></label>
            <input
              id="phone"
              name="phone"
              type="text"
              class="input-control"
              value="<?php echo htmlspecialchars((string) $phone, ENT_QUOTES, 'UTF-8'); ?>"
            >
          </div>

          <div class="form-group">
            <label for="delivery_address">Default delivery location</label>
            <textarea
              id="delivery_address"
              name="delivery_address"
              rows="3"
              class="input-control textarea-control"
            ><?php echo htmlspecialchars((string) $deliveryAddress, ENT_QUOTES, 'UTF-8'); ?></textarea>
          </div>

          <button type="submit" class="btn btn-primary">Save Changes</button>
        </form>
      </section>

      <section class="form-section">
        <h2 class="section-heading">Change password</h2>

        <form method="POST" action="profile.php" class="profile-form">
          <input type="hidden" name="action" value="change_password">

          <div class="form-group">
            <label for="current_password">Current password <span class="req-star">*</span></label>
            <input
              id="current_password"
              name="current_password"
              type="password"
              class="input-control"
              required
            >
          </div>

          <div class="form-group">
            <label for="new_password">New password <span class="req-star">*</span></label>
            <input
              id="new_password"
              name="new_password"
              type="password"
              class="input-control"
              placeholder="6–8 chars, 1 uppercase, 1 number, 1 special char, no spaces"
              required
            >
          </div>

          <div class="form-group">
            <label for="confirm_password">Confirm new password <span class="req-star">*</span></label>
            <input
              id="confirm_password"
              name="confirm_password"
              type="password"
              class="input-control"
              required
            >
          </div>

          <button type="submit" class="btn btn-outline">Update Password</button>
        </form>
      </section>

      <div class="logout-row">
        <a href="auth/logout.php" class="logout-link">&#8618; Log out</a>
      </div>
    </main>

    <footer class="scallop-footer">
      <div class="footer-title">BYTE ME COOKIES</div>
      <div class="footer-sub">Baked fresh at UNIMAS &middot; Group 10, 2026</div>
    </footer>
  </div>

  <script>
    (function () {
      const openBtn = document.getElementById('open-sidebar-btn');
      const closeBtn = document.getElementById('close-sidebar-btn');
      const drawer = document.getElementById('sidebar-drawer');
      const backdrop = document.getElementById('sidebar-backdrop');

      function openDrawer() {
        drawer.hidden = false;
        backdrop.hidden = false;
        requestAnimationFrame(() => drawer.classList.add('is-open'));
      }

      function closeDrawer() {
        drawer.classList.remove('is-open');
        backdrop.hidden = true;
        setTimeout(() => {
          if (!drawer.classList.contains('is-open')) {
            drawer.hidden = true;
          }
        }, 200);
      }

      openBtn?.addEventListener('click', openDrawer);
      closeBtn?.addEventListener('click', closeDrawer);
      backdrop?.addEventListener('click', closeDrawer);
    })();
  </script>
</body>
</html>