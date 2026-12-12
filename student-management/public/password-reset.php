<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/password_reset.php';
require_once __DIR__ . '/../config/account_notifications.php';
$pdo = database();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$error = '';
$message = '';
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'request') {
        password_reset_request($pdo, (string)($_POST['email'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $message = 'If an account matches that email, a reset link will be sent if email delivery is configured.';
    } elseif ($action === 'reset') {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if ($password !== $confirm) {
            $error = 'The passwords do not match.';
        } else {
            $owner = $pdo->prepare('SELECT user_id FROM password_reset_tokens WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
            $owner->execute([hash('sha256', $token)]);
            $resetUserId = (int)($owner->fetchColumn() ?: 0);
            if (!password_reset_consume($pdo, $token, $password)) {
                $error = 'This reset link is invalid, expired, or already used. Request a new link.';
            } else {
                account_notification_send($pdo, $resetUserId, 'password_changed', 'Your password was changed using an email reset link.');
                $message = 'Your password has been changed. You can now return to the login page.';
                $token = '';
            }
        }
    }
}
function reset_e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Password reset</title>
<style>body{font:16px system-ui;max-width:460px;margin:50px auto;padding:0 16px;color:#172033}section{border:1px solid #ddd;border-radius:12px;padding:20px}input,button{display:block;width:100%;box-sizing:border-box;padding:11px;margin:10px 0}button{cursor:pointer}.error{color:#a11}.success{color:#176b38}</style>
<h1>Password reset</h1><section>
<?php if ($error !== ''): ?><p class="error" role="alert"><?=reset_e($error)?></p><?php endif; ?>
<?php if ($message !== ''): ?><p class="success" role="status"><?=reset_e($message)?></p><?php endif; ?>
<?php if ($token !== '' && $message === ''): ?>
<form method="post"><input type="hidden" name="csrf" value="<?=reset_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="reset"><input type="hidden" name="token" value="<?=reset_e($token)?>">
<label>New password (12–200 characters)<input type="password" name="password" minlength="12" maxlength="200" required autocomplete="new-password"></label>
<label>Confirm password<input type="password" name="confirm_password" minlength="12" maxlength="200" required autocomplete="new-password"></label><button type="submit">Change password</button></form>
<?php elseif ($message === '' && $token === ''): ?>
<form method="post"><input type="hidden" name="csrf" value="<?=reset_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="request"><label>Email address<input type="email" name="email" maxlength="190" required autocomplete="email"></label><button type="submit">Send reset link</button></form>
<?php endif; ?>
<p><a href="index.php">Return to login</a></p></section></html>
