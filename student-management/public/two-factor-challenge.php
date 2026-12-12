<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/two_factor.php';
require_once __DIR__ . '/../config/account_notifications.php';
$pdo = database();
if (empty($_SESSION['pending_2fa_user_id'])) { header('Location: index.php', true, 303); exit; }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid CSRF token'); }
    $pendingUserId = (int)$_SESSION['pending_2fa_user_id'];
    $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    $pdo->exec('DELETE FROM two_factor_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
    $attempts = $pdo->prepare('SELECT COUNT(*) FROM two_factor_attempts WHERE user_id = ? AND ip_address = ? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)');
    $attempts->execute([$pendingUserId, $ip]);
    if ((int)$attempts->fetchColumn() >= 5) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
        http_response_code(429);
        exit('Too many authenticator attempts. Please sign in again later.');
    }
    $q = $pdo->prepare('SELECT id, email, role, two_factor_enabled, two_factor_secret FROM users WHERE id = ?');
    $q->execute([$pendingUserId]); $user = $q->fetch();
    if ($user && (int)$user['two_factor_enabled'] === 1 && totp_verify(totp_decrypt_secret($user['two_factor_secret']), (string)($_POST['code'] ?? ''))) {
        $pdo->prepare('DELETE FROM two_factor_attempts WHERE user_id = ? AND ip_address = ?')->execute([$pendingUserId, $ip]);
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['user_email'] = $user['email'];
        $_SESSION['user_role'] = $user['role'];
        account_notification_send($pdo, (int)$user['id'], 'new_login', 'Source IP: ' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown') . ' (authenticator verified)');
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
        header('Location: index.php', true, 303); exit;
    }
    $pdo->prepare('INSERT INTO two_factor_attempts (user_id, ip_address) VALUES (?, ?)')->execute([$pendingUserId, $ip]);
    $_SESSION['pending_2fa_attempts'] = (int)($_SESSION['pending_2fa_attempts'] ?? 0) + 1;
    if ($_SESSION['pending_2fa_attempts'] >= 5) {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at'], $_SESSION['pending_2fa_attempts']);
        header('Location: index.php', true, 303); exit;
    }
    $error = 'Invalid authenticator code. Please try again.';
}
if (!empty($_SESSION['pending_2fa_at']) && time() - (int)$_SESSION['pending_2fa_at'] > 300) {
    unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_at']);
    header('Location: index.php', true, 303); exit;
}
function challenge_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Authenticator verification</title>
<style>body{font:16px system-ui;max-width:440px;margin:60px auto;padding:0 16px}input,button{display:block;width:100%;box-sizing:border-box;padding:11px;margin:10px 0}.error{color:#a11}</style>
<h1>Two-factor verification</h1><p>Enter the six-digit code from your authenticator app.</p><p class="error" role="alert"><?=challenge_e($error)?></p>
<form method="post"><input type="hidden" name="csrf" value="<?=challenge_e($_SESSION['csrf'])?>"><label>Authenticator code<input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label><button>Verify and sign in</button></form>
<form method="post" action="index.php"><input type="hidden" name="csrf" value="<?=challenge_e($_SESSION['csrf'])?>"><input type="hidden" name="auth_action" value="logout"><button type="submit">Cancel sign in</button></form></html>
