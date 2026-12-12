<?php
declare(strict_types=1);

/**
 * Password reset helpers. Configure APP_BASE_URL and RESET_FROM_EMAIL on the server.
 * APP_BASE_URL must be the public URL of this application's public directory.
 */
function password_reset_request(PDO $pdo, string $email, string $ip): void {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return;

    $ip = substr($ip, 0, 45);
    $pdo->exec("DELETE FROM password_reset_tokens WHERE created_at < (NOW() - INTERVAL 2 DAY)");
    $limit = $pdo->prepare("SELECT COUNT(*) FROM password_reset_tokens WHERE email = ? AND requested_ip = ? AND created_at >= (NOW() - INTERVAL 1 HOUR)");
    $limit->execute([$email, $ip]);
    if ((int)$limit->fetchColumn() >= 3) return;

    $userQuery = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $userQuery->execute([$email]);
    $user = $userQuery->fetch();
    if (!$user) return;

    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $insert = $pdo->prepare('INSERT INTO password_reset_tokens (user_id, email, token_hash, requested_ip, expires_at) VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 30 MINUTE))');
    $insert->execute([(int)$user['id'], $email, $hash, $ip]);

    $baseUrl = rtrim((string)getenv('APP_BASE_URL'), '/');
    $from = (string)getenv('RESET_FROM_EMAIL');
    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Password reset email is not configured: set APP_BASE_URL and RESET_FROM_EMAIL.');
        return;
    }
    $link = $baseUrl . '/password-reset.php?token=' . rawurlencode($token);
    $subject = 'Password reset request';
    $body = "A password reset was requested for your account.\n\nOpen this link within 30 minutes to choose a new password:\n{$link}\n\nIf you did not request this, ignore this email.";
    $headers = "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8";
    if (!mail($email, $subject, $body, $headers)) {
        error_log('Password reset email could not be sent. Configure the server mail transport.');
    }
}

function password_reset_consume(PDO $pdo, string $token, string $password): bool {
    if (!preg_match('/^[a-f0-9]{64}$/', $token) || strlen($password) < 12 || strlen($password) > 200) return false;
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT id, user_id FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1 FOR UPDATE');
        $q->execute([hash('sha256', $token)]);
        $row = $q->fetch();
        if (!$row) {
            $pdo->rollBack();
            return false;
        }
        $updateUser = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $updateUser->execute([password_hash($password, PASSWORD_DEFAULT), (int)$row['user_id']]);
        $consume = $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL');
        $consume->execute([(int)$row['user_id']]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
