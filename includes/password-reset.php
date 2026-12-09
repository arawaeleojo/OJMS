<?php
/**
 * Password reset links (no database changes needed).
 *
 * A reset token is:  <user id>.<expiry timestamp>.<signature>
 * The signature is an HMAC keyed with the user's CURRENT password hash, so:
 *  - it cannot be forged without access to the database;
 *  - it expires after PASSWORD_RESET_TTL seconds;
 *  - it stops working as soon as the password changes (single use),
 *    because the password hash, and therefore the key, changes.
 */

const PASSWORD_RESET_TTL = 3600; // 1 hour

function password_reset_signature(int $userId, int $expires, string $email, string $passwordHash): string
{
    return hash_hmac('sha256', 'ojms-password-reset|' . $userId . '|' . $expires . '|' . strtolower($email), $passwordHash);
}

/**
 * Create a reset token for a user row (needs id, email and password).
 */
function password_reset_create_token(array $user): string
{
    $userId  = (int) $user['id'];
    $expires = time() + PASSWORD_RESET_TTL;

    return $userId . '.' . $expires . '.' .
        password_reset_signature($userId, $expires, (string) $user['email'], (string) $user['password']);
}

/**
 * Validate a reset token. Returns the user row (id, email, first_name, password)
 * when valid, or null when the token is malformed, expired, already used or forged.
 */
function password_reset_verify_token(PDO $pdo, string $token): ?array
{
    if (!preg_match('/^(\d{1,10})\.(\d{10})\.([a-f0-9]{64})$/', $token, $m)) {
        return null;
    }

    $userId    = (int) $m[1];
    $expires   = (int) $m[2];
    $signature = $m[3];

    if ($userId <= 0 || $expires < time()) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, email, first_name, password, email_verified FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user || (int) ($user['email_verified'] ?? 0) !== 1) {
        return null;
    }

    $expected = password_reset_signature($userId, $expires, (string) $user['email'], (string) $user['password']);

    return hash_equals($expected, $signature) ? $user : null;
}
