<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

// ICT Admin access restriction
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'portal_admin') {
    http_response_code(403);
    exit('Access denied.');
}

$id = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare('SELECT first_name, middle_name, last_name, email, phone FROM users WHERE id = ?');
$stmt->execute([$id]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$admin) {
    http_response_code(404);
    exit('Account not found.');
}

// Messages are kept separate per form so one never interferes with the other
$profileMsg    = '';
$profileError  = '';
$passwordMsg   = '';
$passwordError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formType = $_POST['form_type'] ?? 'profile';
    $tokenOk  = verify_csrf_token($_POST['csrf_token'] ?? '');

    if ($formType === 'password') {

        /* ---------- Change password ---------- */
        if (!$tokenOk) {
            $passwordError = 'Your session token is invalid. Please refresh and try again.';
        } else {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword     = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                $passwordError = 'Please fill in all password fields.';
            } else {
                try {
                    $pwStmt = $pdo->prepare('SELECT password FROM users WHERE id = ? LIMIT 1');
                    $pwStmt->execute([$id]);
                    $storedHash = (string) $pwStmt->fetchColumn();

                    if ($storedHash === '' || !password_verify($currentPassword, $storedHash)) {
                        $passwordError = 'Your current password is incorrect.';
                    } elseif (strlen($newPassword) < 8) {
                        $passwordError = 'Your new password must be at least 8 characters long.';
                    } elseif ($newPassword !== $confirmPassword) {
                        $passwordError = 'The new password and confirmation do not match.';
                    } elseif (password_verify($newPassword, $storedHash)) {
                        $passwordError = 'Your new password must be different from your current password.';
                    } else {
                        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

                        $upd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $upd->execute([$hashedPassword, $id]);

                        // Issue a fresh session id after a credential change
                        session_regenerate_id(true);

                        log_activity($pdo, 'password_changed', 'ICT Administrator changed their account password.', 'user', $id);

                        $passwordMsg = 'Your password has been changed successfully.';
                    }
                } catch (PDOException $ex) {
                    error_log('[OJMS Admin Settings] Password update error: ' . $ex->getMessage());
                    $passwordError = 'Unable to change your password right now. Please try again.';
                }
            }
        }

    } else {

        /* ---------- Update profile (existing behaviour) ---------- */
        if (!$tokenOk) {
            $profileError = 'Your session token is invalid. Please refresh and try again.';
        } else {
            $first  = trim($_POST['first_name'] ?? '');
            $middle = trim($_POST['middle_name'] ?? '');
            $last   = trim($_POST['last_name'] ?? '');
            $email  = trim($_POST['email'] ?? '');
            $phone  = trim($_POST['phone'] ?? '');

            if ($first === '' || $last === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $profileError = 'Please enter a valid first name, last name and email address.';
            } else {
                $check = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $check->execute([$email, $id]);

                if ($check->fetch()) {
                    $profileError = 'That email address is already used by another account.';
                } else {
                    $upd = $pdo->prepare('UPDATE users SET first_name = ?, middle_name = ?, last_name = ?, email = ?, phone = ? WHERE id = ?');
                    $upd->execute([$first, $middle, $last, $email, $phone, $id]);

                    $admin = [
                        'first_name'  => $first,
                        'middle_name' => $middle,
                        'last_name'   => $last,
                        'email'       => $email,
                        'phone'       => $phone,
                    ];

                    $_SESSION['first_name'] = $first;
                    $_SESSION['last_name']  = $last;
                    $_SESSION['email']      = $email;

                    $profileMsg = 'Your profile has been updated.';
                }
            }
        }
    }
}

// Admin identity (same logic as the dashboard header)
$adminName = trim(($_SESSION['first_name'] ?? '') . ' ' . ($_SESSION['last_name'] ?? ''));
if ($adminName === '') {
    $adminName = $_SESSION['email'] ?? 'Administrator';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profile &amp; Settings | OJMS</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            font-family: Inter, sans-serif;
            background: #f8f7f5;
            color: #1e293b;
            padding-top: 78px;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        /* ================================
           ICT ADMIN NAVBAR (matches dashboard.php)
        ================================ */

        .admin-header {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 1000;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            padding: 16px clamp(24px, 5vw, 80px);
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 20px;
        }

        .admin-brand {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 600;
            flex-shrink: 0;
            text-decoration: none;
        }

        .admin-logo {
            background: #991b1b;
            color: white;
            height: 42px;
            width: 42px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            font-weight: 700;
        }

        .admin-brand-text {
            font-size: 16px;
            font-weight: 700;
            color: #1e293b;
        }

        .admin-nav {
            display: flex;
            align-items: center;
            gap: 24px;
        }

        .admin-nav > a:not(.admin-profile-pill) {
            font-size: 14px;
            font-weight: 500;
            color: #64748b;
            text-decoration: none;
            transition: color 0.2s;
        }

        .admin-nav > a:not(.admin-profile-pill):hover,
        .admin-nav > a:not(.admin-profile-pill).active {
            color: #991b1b;
        }

        .admin-profile-pill {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            padding: 9px 14px;
            border: 1px solid #e2e8f0;
            border-radius: 999px;
            background: #f8fafc;
            color: #334155;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            max-width: 220px;
            transition: border-color 0.2s, color 0.2s, background 0.2s;
        }

        /* Active state for the Profile & Settings page */
        .admin-profile-pill:hover,
        .admin-profile-pill.active {
            color: #991b1b;
            border-color: #fecaca;
            background: #fef2f2;
        }

        .admin-profile-pill span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .admin-profile-pill svg {
            flex-shrink: 0;
        }

        .admin-logout-form {
            margin: 0;
        }

        .admin-nav .admin-logout-form .admin-logout-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 18px;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            border-radius: 999px;
            font: 600 14px Inter, sans-serif;
            cursor: pointer;
            white-space: nowrap;
            transition: background 0.2s ease, border-color 0.2s ease;
        }

        .admin-nav .admin-logout-form .admin-logout-btn:hover {
            background: #fee2e2;
            border-color: #fca5a5;
        }

        /* HAMBURGER */

        .admin-menu-toggle {
            display: none;
            flex-direction: column;
            justify-content: center;
            gap: 5px;
            width: 44px;
            height: 44px;
            padding: 11px;
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            cursor: pointer;
        }

        .admin-menu-toggle span {
            display: block;
            width: 20px;
            height: 2px;
            background: #1e293b;
            border-radius: 2px;
        }

        /* ================================
           PAGE CONTENT
        ================================ */

        .admin-main {
            width: 100%;
            max-width: 1440px;
            margin: 0 auto;
            padding: 40px clamp(24px, 5vw, 80px);
            min-height: 70vh;
        }

        .admin-heading {
            margin-bottom: 30px;
        }

        .admin-heading h1 {
            margin: 0 0 8px;
            font-size: 28px;
        }

        .admin-heading p {
            color: #64748b;
            margin: 0;
            font-size: 14px;
        }

        /* Two forms side by side on desktop */
        .settings-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr);
            gap: 24px;
            align-items: start;
        }

        .settings-card {
            background: #fff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 28px;
            box-shadow: 0 3px 12px rgba(15, 23, 42, 0.03);
        }

        .settings-card h2 {
            font-size: 18px;
            margin: 0 0 6px;
        }

        .settings-card .sub {
            font-size: 14px;
            color: #64748b;
            margin: 0 0 24px;
            line-height: 1.5;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 18px;
        }

        .form-stack {
            display: grid;
            gap: 18px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-width: 0;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        .field label {
            font-size: 13px;
            font-weight: 600;
            color: #334155;
        }

        .field input {
            width: 100%;
            padding: 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font: inherit;
            font-size: 14px;
            outline: none;
        }

        .field input:focus {
            border-color: #991b1b;
            box-shadow: 0 0 0 3px rgba(153, 27, 27, 0.08);
        }

        .field-hint {
            font-size: 12px;
            color: #64748b;
            margin: 0;
        }

        .actions {
            margin-top: 24px;
        }

        .save-btn {
            border: 0;
            border-radius: 8px;
            background: #991b1b;
            color: #fff;
            padding: 12px 18px;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s ease;
        }

        .save-btn:hover {
            background: #7f1d1d;
        }

        .alert {
            padding: 13px 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        /* SIMPLE FOOTER (matches dashboard.php) */

        .admin-footer.admin-footer-simple {
            width: 100%;
            margin-top: 50px;
            padding: 24px clamp(24px, 5vw, 80px);
            background: #1e293b;
            color: #cbd5e1;
            text-align: center;
        }

        .admin-footer.admin-footer-simple p {
            margin: 0;
            font-size: 13px;
            color: #cbd5e1;
        }

        /* ================================
           RESPONSIVE
        ================================ */

        @media (max-width: 1024px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 900px) {

            .admin-header {
                padding: 14px 24px;
            }

            .admin-menu-toggle {
                display: flex;
                flex-shrink: 0;
            }

            .admin-nav {
                display: none;
                position: absolute;
                top: 100%;
                left: 0;
                width: 100%;
                background: #fff;
                border-top: 1px solid #e2e8f0;
                border-bottom: 1px solid #e2e8f0;
                padding: 24px;
                flex-direction: column;
                align-items: flex-start;
                gap: 20px;
                box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
            }

            .admin-nav.is-open {
                display: flex;
            }

            .admin-nav > a {
                width: 100%;
            }

            .admin-profile-pill {
                max-width: 100%;
                width: fit-content;
            }

            .admin-logout-form,
            .admin-nav .admin-logout-form .admin-logout-btn {
                width: 100%;
            }

            .admin-main {
                padding: 28px 24px;
            }
        }

        @media (max-width: 600px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .settings-card {
                padding: 22px;
            }
        }

        @media (max-width: 480px) {

            .admin-header {
                padding: 12px 18px;
            }

            .admin-brand-text {
                font-size: 14px;
            }

            .admin-logo {
                width: 38px;
                height: 38px;
            }

            .admin-main {
                padding: 28px 18px;
            }

            .save-btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>

<header class="admin-header">

    <a href="dashboard.php" class="admin-brand">
        <span class="admin-logo">OJ</span>
        <span class="admin-brand-text">Admin Dashboard</span>
    </a>

    <button type="button"
        class="admin-menu-toggle"
        id="admin-menu-toggle"
        aria-label="Toggle navigation"
        aria-expanded="false"
        aria-controls="admin-nav">
        <span></span>
        <span></span>
        <span></span>
    </button>

    <nav class="admin-nav" id="admin-nav" aria-label="Admin navigation">

        <a href="dashboard.php">Dashboard</a>
        <a href="reviewers.php">Manage Accounts</a>
        <a href="users.php">Users</a>
        <a href="logs.php">Activity Logs</a>

        <a href="settings.php" class="admin-profile-pill active" aria-current="page" title="Profile &amp; Settings">
            <svg xmlns="http://www.w3.org/2000/svg"
                width="18" height="18" viewBox="0 0 24 24"
                fill="none" stroke="currentColor"
                stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="8" r="4"/>
                <path d="M6 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/>
            </svg>
            <span><?= e($adminName) ?></span>
        </a>

        <form action="../auth/logout.php" method="post" class="admin-logout-form">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="admin-logout-btn">Log out</button>
        </form>

    </nav>

</header>


<main class="admin-main">

    <section class="admin-heading">
        <h1>Profile &amp; Settings</h1>
        <p>Manage your ICT Administrator account details and password.</p>
    </section>

    <div class="settings-grid">

        <!-- Profile information (existing form) -->
        <section class="settings-card" aria-labelledby="profile-heading">
            <h2 id="profile-heading">Personal information</h2>
            <p class="sub">Update the contact and account information associated with your administrator profile.</p>

            <?php if ($profileMsg): ?>
                <div class="alert success" role="status"><?= e($profileMsg) ?></div>
            <?php endif; ?>
            <?php if ($profileError): ?>
                <div class="alert error" role="alert"><?= e($profileError) ?></div>
            <?php endif; ?>

            <form method="post" action="settings.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="form_type" value="profile">

                <div class="form-grid">
                    <div class="field">
                        <label for="first_name">First name *</label>
                        <input id="first_name" name="first_name" required value="<?= e($admin['first_name']) ?>">
                    </div>
                    <div class="field">
                        <label for="middle_name">Middle name</label>
                        <input id="middle_name" name="middle_name" value="<?= e($admin['middle_name']) ?>">
                    </div>
                    <div class="field">
                        <label for="last_name">Last name *</label>
                        <input id="last_name" name="last_name" required value="<?= e($admin['last_name']) ?>">
                    </div>
                    <div class="field">
                        <label for="phone">Phone number</label>
                        <input id="phone" name="phone" value="<?= e($admin['phone']) ?>">
                    </div>
                    <div class="field full">
                        <label for="email">Email address *</label>
                        <input type="email" id="email" name="email" required value="<?= e($admin['email']) ?>">
                    </div>
                </div>

                <div class="actions">
                    <button class="save-btn" type="submit">Save changes</button>
                </div>
            </form>
        </section>

        <!-- Change password -->
        <section class="settings-card" aria-labelledby="password-heading">
            <h2 id="password-heading">Change password</h2>
            <p class="sub">Enter your current password, then choose a new password of at least 8 characters.</p>

            <?php if ($passwordMsg): ?>
                <div class="alert success" role="status"><?= e($passwordMsg) ?></div>
            <?php endif; ?>
            <?php if ($passwordError): ?>
                <div class="alert error" role="alert"><?= e($passwordError) ?></div>
            <?php endif; ?>

            <form method="post" action="settings.php" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="form_type" value="password">

                <div class="form-stack">
                    <div class="field">
                        <label for="current_password">Current password *</label>
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="field">
                        <label for="new_password">New password *</label>
                        <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password" aria-describedby="new-password-hint">
                        <p class="field-hint" id="new-password-hint">Minimum 8 characters.</p>
                    </div>
                    <div class="field">
                        <label for="confirm_password">Confirm new password *</label>
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="8" autocomplete="new-password">
                    </div>
                </div>

                <div class="actions">
                    <button class="save-btn" type="submit">Change Password</button>
                </div>
            </form>
        </section>

    </div>

</main>


<footer class="admin-footer admin-footer-simple">
    <p>&copy; <?= date('Y') ?> OJMS. All rights reserved.</p>
</footer>


<script>
const adminToggle = document.getElementById('admin-menu-toggle');
const adminNav = document.getElementById('admin-nav');

if (adminToggle && adminNav) {
    adminToggle.addEventListener('click', function() {
        const isOpen = adminNav.classList.toggle('is-open');
        adminToggle.setAttribute('aria-expanded', isOpen);
    });

    adminNav.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', function() {
            adminNav.classList.remove('is-open');
            adminToggle.setAttribute('aria-expanded', 'false');
        });
    });

    document.addEventListener('click', function(event) {
        if (!adminNav.contains(event.target) &&
            !adminToggle.contains(event.target)) {
            adminNav.classList.remove('is-open');
            adminToggle.setAttribute('aria-expanded', 'false');
        }
    });
}
</script>

</body>
</html>
