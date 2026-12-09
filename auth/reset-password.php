<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/password-reset.php';

$token = trim((string) ($_POST['token'] ?? $_GET['token'] ?? ''));
$errors = [];
$user = null;
$linkError = '';

try {
    $user = $token !== '' ? password_reset_verify_token($pdo, $token) : null;
} catch (PDOException $e) {
    error_log('OJMS reset-password lookup error: ' . $e->getMessage());
}

if ($user === null) {
    $linkError = 'This password reset link is invalid, has expired or has already been used. Please request a new one.';
}

if ($user !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid form submission. Please refresh and try again.';
    }

    $newPassword = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm-password'] ?? '');

    if (strlen($newPassword) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    } elseif ($newPassword !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    } elseif (password_verify($newPassword, (string) $user['password'])) {
        $errors[] = 'Your new password must be different from your current password.';
    }

    if (empty($errors)) {
        try {
            // Only succeeds if the password has not changed since the link was checked,
            // so the same link cannot be used twice.
            $update = $pdo->prepare('UPDATE users SET password = ? WHERE id = ? AND password = ?');
            $update->execute([
                password_hash($newPassword, PASSWORD_DEFAULT),
                (int) $user['id'],
                (string) $user['password'],
            ]);

            if ($update->rowCount() === 1) {
                log_activity($pdo, 'password_reset_completed', 'Password changed using a reset link.', 'user', (int) $user['id']);

                set_flash('login_success', 'Your password has been reset. You can now log in with your new password.');
                redirect('login.php');
            }

            $linkError = 'This password reset link has already been used. Please request a new one.';

        } catch (PDOException $e) {
            error_log('OJMS reset-password update error: ' . $e->getMessage());
            $errors[] = 'Something went wrong. Please try again later.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="referrer" content="no-referrer">
  <title>Reset password | OJMS</title>
  <!-- Font -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Lora:wght@500;600;700&display=swap"
    rel="stylesheet">
  <!-- Styles -->
  <link rel="stylesheet" href="../assets/css/styles.css">
  <link rel="stylesheet" href="auth.css?v=2">
</head>

<body class="login-page" data-page="login" data-root="../">
  <div id="site-header"></div>

  <main class="login-main">
    <section class="login-card" aria-labelledby="reset-title">
      <header class="login-card-header">
        <p class="auth-eyebrow">OJMS PORTAL</p>
        <h1 id="reset-title">Reset password</h1>
        <?php if ($linkError === ''): ?>
        <p>Choose a new password for your account.</p>
        <?php endif; ?>
      </header>

      <?php if ($linkError !== ''): ?>

      <div class="auth-feedback" data-kind="error" role="alert">
        <p><?= e($linkError) ?></p>
      </div>

      <div class="login-form">
        <a class="login-submit" href="forgot-password.php">Request a new reset link</a>
        <div class="Register-link">
          <p>Remembered your password?</p>
          <a href="login.php">Log in</a>
        </div>
      </div>

      <?php else: ?>

      <?php if (!empty($errors)): ?>
      <div class="auth-feedback" data-kind="error" role="alert">
        <?php foreach ($errors as $error): ?>
        <p><?= e($error) ?></p>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <form class="login-form" method="post" action="reset-password.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">

        <div class="form-field">
          <label for="password">New password</label>
          <div class="password-field">
            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" aria-describedby="password-hint" required>
            <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">
              <svg class="icon-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
              <svg class="icon-eye-off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" /><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" /><path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" /><line x1="2" y1="2" x2="22" y2="22" /></svg>
            </button>
          </div>
          <span class="field-hint" id="password-hint">Must be at least 8 characters.</span>
        </div>

        <div class="form-field">
          <label for="confirm-password">Confirm new password</label>
          <div class="password-field">
            <input id="confirm-password" name="confirm-password" type="password" autocomplete="new-password" minlength="8" required>
            <button class="password-toggle" type="button" aria-label="Show password" aria-pressed="false">
              <svg class="icon-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" /><circle cx="12" cy="12" r="3" /></svg>
              <svg class="icon-eye-off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" hidden><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" /><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c6.5 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" /><path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61" /><line x1="2" y1="2" x2="22" y2="22" /></svg>
            </button>
          </div>
        </div>

        <button class="login-submit" type="submit">Reset password</button>

        <div class="Register-link">
          <p>Remembered your password?</p>
          <a href="login.php">Log in</a>
        </div>
      </form>

      <?php endif; ?>
    </section>
  </main>

  <div id="site-footer"></div>
  <script src="../assets/js/layout.js"></script>
  <script>
  document.querySelectorAll('.password-toggle').forEach(function (button) {
    button.addEventListener('click', function () {
      const input = button.parentElement.querySelector('input');
      const eye = button.querySelector('.icon-eye');
      const eyeOff = button.querySelector('.icon-eye-off');
      const isShowing = input.type === 'password';

      input.type = isShowing ? 'text' : 'password';
      if (eye) eye.hidden = isShowing;
      if (eyeOff) eyeOff.hidden = !isShowing;
      button.setAttribute('aria-pressed', String(isShowing));
      button.setAttribute('aria-label', isShowing ? 'Hide password' : 'Show password');
    });
  });
  </script>
</body>

</html>
