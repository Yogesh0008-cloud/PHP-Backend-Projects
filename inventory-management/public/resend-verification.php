<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/email_verification.php';
$pdo = database();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
    email_verification_resend($pdo, (string)($_POST['email'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    $message = 'If this account exists and still needs verification, a new link will be sent if email delivery is configured.';
}
function resend_e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Resend verification</title>
<style>body{font:16px system-ui;max-width:460px;margin:50px auto;padding:0 16px;color:#172033}section{border:1px solid #ddd;border-radius:12px;padding:20px}input,button{display:block;width:100%;box-sizing:border-box;padding:11px;margin:10px 0}.success{color:#176b38}</style>
<h1>Resend verification email</h1><section>
<?php if ($message !== ''): ?><p class="success" role="status"><?=resend_e($message)?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=resend_e($_SESSION['csrf'])?>"><label>Email address<input type="email" name="email" maxlength="190" required autocomplete="email"></label><button type="submit">Send verification link</button></form>
<p><a href="index.php">Return to login</a></p></section></html>
