<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/password-reset.php';
require_once __DIR__ . '/../includes/smtp-config.php';

require_once __DIR__ . '/../includes/PHPMailer/Exception.php';
require_once __DIR__ . '/../includes/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/../includes/PHPMailer/SMTP.php';

/**
 * Email the password reset link. Throws on failure.
 */
function send_password_reset_email(string $email, string $firstName, string $resetLink): void
{
    $greeting = $firstName !== '' ? $firstName : 'there';
    $h = static function (string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    };
    $minutes = (int) (PASSWORD_RESET_TTL / 60);

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    $mail->isSMTP();
    $mail->Host       = SMTP_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = SMTP_USER;
    $mail->Password   = SMTP_PASS;
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
    $mail->Port       = SMTP_PORT;
    $mail->CharSet    = 'UTF-8';

    $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = 'Reset Your OJMS Password';

    $mail->Body = '
        <div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1e293b;max-width:600px;">
            <p>Hello ' . $h($greeting) . ',</p>
            <p>We received a request to reset the password for your OJMS account. Click the button below to choose a new password:</p>
            <p style="margin:24px 0;">
                <a href="' . $h($resetLink) . '" style="display:inline-block;padding:12px 20px;background:#991b1b;color:#ffffff;text-decoration:none;border-radius:6px;">Reset Password</a>
            </p>
            <p>This link expires in ' . $minutes . ' minutes and can only be used once.</p>
            <p>If the button does not work, copy and paste this link into your browser:<br>
                <span style="word-break:break-all;color:#475569;">' . $h($resetLink) . '</span>
            </p>
            <p>If you did not request a password reset, you can safely ignore this email. Your current password will keep working.</p>
            <p>Kind regards,<br>OJMS Team</p>
            <p style="font-size:12px;color:#64748b;margin-top:24px;">This is an automated message. Please do not reply to this email.</p>
        </div>';

    $mail->AltBody = "Hello {$greeting},\n\n"
        . "We received a request to reset the password for your OJMS account.\n"
        . "Choose a new password using this link (expires in {$minutes} minutes, single use):\n"
        . $resetLink . "\n\n"
        . "If you did not request a password reset, you can ignore this email. Your current password will keep working.\n\n"
        . "Kind regards,\nOJMS Team";

    $mail->send();
}

$errors = [];
$successMessage = get_flash('forgot_success') ?? '';

// Same reply whether or not the email has an account, so the form
// cannot be used to discover which emails are registered.
$genericReply = 'If an account exists for that email address, a password reset link has been sent to it. '
              . 'Please check your inbox (and spam folder). The link expires in '
              . (int) (PASSWORD_RESET_TTL / 60) . ' minutes.';

$cooldownSeconds = 60;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid form submission. Please refresh and try again.';
    }

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    $lastRequest = (int) ($_SESSION['forgot_password_last'] ?? 0);
    if (empty($errors) && $lastRequest > 0 && (time() - $lastRequest) < $cooldownSeconds) {
        $errors[] = 'Please wait a minute before requesting another reset link.';
    }

    if (empty($errors)) {

        $_SESSION['forgot_password_last'] = time();

        try {
            $stmt = $pdo->prepare("
                SELECT id, email, first_name, password, email_verified
                FROM users
                WHERE email = ?
                LIMIT 1
            ");
            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Only verified accounts can log in, so only they receive a reset link
            if ($user && (int) ($user['email_verified'] ?? 0) === 1) {

                // Same fixed site address as the verification link in register.php
                $resetLink = 'https://ojms.vtenergies.com/auth/reset-password.php?token='
                           . urlencode(password_reset_create_token($user));

                try {
                    send_password_reset_email($user['email'], (string) ($user['first_name'] ?? ''), $resetLink);

                    log_activity($pdo, 'password_reset_requested', 'Password reset link emailed.', 'user', (int) $user['id']);

                } catch (\Throwable $mailError) {
                    error_log('OJMS password reset email error (user ' . (int) $user['id'] . '): ' . $mailError->getMessage());
                    $errors[] = 'We could not send the email right now. Please try again later.';
                }
            }

        } catch (PDOException $e) {
            error_log('OJMS forgot-password error: ' . $e->getMessage());
            $errors[] = 'Something went wrong. Please try again later.';
        }

        if (empty($errors)) {
            // Redirect after POST so a refresh cannot send another email
            set_flash('forgot_success', $genericReply);
            redirect('forgot-password.php');
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot password | OJMS</title>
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
    <section class="login-card" aria-labelledby="forgot-title">
      <header class="login-card-header">
        <p class="auth-eyebrow">OJMS PORTAL</p>
        <h1 id="forgot-title">Forgot password</h1>
        <p>Enter the email address for your account and we&rsquo;ll send you a link to reset your password.</p>
      </header>

      <?php if ($successMessage !== ''): ?>
      <div class="auth-feedback" data-kind="success" role="status">
        <p><?= e($successMessage) ?></p>
      </div>
      <?php endif; ?>

      <?php if (!empty($errors)): ?>
      <div class="auth-feedback" data-kind="error" role="alert">
        <?php foreach ($errors as $error): ?>
        <p><?= e($error) ?></p>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <form class="login-form" method="post" action="forgot-password.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="form-field">
          <label for="email">Email address</label>
          <input id="email" name="email" type="email" autocomplete="email" placeholder="you@institution.edu"
            value="<?= e($_POST['email'] ?? '') ?>" required>
        </div>

        <button class="login-submit" type="submit">Send reset link</button>

        <div class="Register-link">
          <p>Remembered your password?</p>
          <a href="login.php">Log in</a>
        </div>
      </form>
    </section>
  </main>

  <div id="site-footer"></div>
  <script src="../assets/js/layout.js"></script>
</body>

</html>
