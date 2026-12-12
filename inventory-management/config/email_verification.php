<?php
declare(strict_types=1);

/** Email verification helpers. Reuses APP_BASE_URL and RESET_FROM_EMAIL mail settings. */
function email_verification_token_hash(string $token): string {
    return hash('sha256', $token);
}

function email_verification_token_format_is_valid(string $token): bool {
    return (bool)preg_match('/^[a-f0-9]{64}$/', $token);
}

function email_verification_send(PDO $pdo, int $userId, string $email, string $ip): void {
    $email = strtolower(trim($email));
    if ($userId < 1 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return;
    $ip = substr($ip, 0, 45);

    $pdo->exec("DELETE FROM email_verification_tokens WHERE created_at < (NOW() - INTERVAL 2 DAY)");
    $limit = $pdo->prepare("SELECT COUNT(*) FROM email_verification_tokens WHERE email = ? AND requested_ip = ? AND created_at >= (NOW() - INTERVAL 1 HOUR)");
    $limit->execute([$email, $ip]);
    if ((int)$limit->fetchColumn() >= 3) return;

    $check = $pdo->prepare('SELECT email_verified_at FROM users WHERE id = ? AND email = ? LIMIT 1');
    $check->execute([$userId, $email]);
    $user = $check->fetch();
    if (!$user || $user['email_verified_at'] !== null) return;

    $token = bin2hex(random_bytes(32));
    $insert = $pdo->prepare('INSERT INTO email_verification_tokens (user_id, email, token_hash, requested_ip, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))');
    $insert->execute([$userId, $email, email_verification_token_hash($token), $ip]);

    $baseUrl = rtrim((string)getenv('APP_BASE_URL'), '/');
    $from = (string)getenv('RESET_FROM_EMAIL');
    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Email verification is not configured: set APP_BASE_URL and RESET_FROM_EMAIL.');
        return;
    }
    $link = $baseUrl . '/verify-email.php?token=' . rawurlencode($token);
    $subject = 'Verify your account email';
    $body = "Welcome! Verify your email address within 24 hours by opening this link:\n{$link}\n\nIf you did not create this account, you can ignore this email.";
    $headers = "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8";
    if (!mail($email, $subject, $body, $headers)) {
        error_log('Verification email could not be sent. Configure the server mail transport.');
    }
}

function email_verification_resend(PDO $pdo, string $email, string $ip): void {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return;
    $q = $pdo->prepare('SELECT id FROM users WHERE email = ? AND email_verified_at IS NULL LIMIT 1');
    $q->execute([$email]);
    $user = $q->fetch();
    if ($user) email_verification_send($pdo, (int)$user['id'], $email, $ip);
}

function email_verification_consume(PDO $pdo, string $token): bool {
    if (!email_verification_token_format_is_valid($token)) return false;
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT id, user_id FROM email_verification_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE');
        $q->execute([email_verification_token_hash($token)]);
        $row = $q->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }
        $verify = $pdo->prepare('UPDATE users SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?');
        $verify->execute([(int)$row['user_id']]);
        $consume = $pdo->prepare('UPDATE email_verification_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
        $consume->execute([(int)$row['user_id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
