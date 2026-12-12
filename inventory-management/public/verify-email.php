<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/email_verification.php';

$pdo = database();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$token = (string)($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
    if ((string)($_POST['action'] ?? '') !== 'verify') {
        http_response_code(400);
        exit('Invalid request');
    }
    $token = (string)($_POST['token'] ?? '');
    $success = email_verification_consume($pdo, $token);
    if (!$success) {
        $error = 'This verification link is invalid, expired, or already used. Request a new link from the login page.';
    }
}

function verify_e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email verification</title>
<style>body{font:16px system-ui;max-width:460px;margin:50px auto;padding:0 16px;color:#172033}section{border:1px solid #ddd;border-radius:12px;padding:20px}button{padding:11px 16px;cursor:pointer}.success{color:#176b38}.error{color:#a11}</style>
<h1>Email verification</h1><section>
<?php if ($success): ?>
<p class="success" role="status">Your email address is verified. You can now sign in.</p>
<?php elseif ($error !== ''): ?>
<p class="error" role="alert"><?=verify_e($error)?></p>
<?php elseif (!email_verification_token_format_is_valid($token)): ?>
<p class="error" role="alert">This verification link is invalid. Request a new link from the login page.</p>
<?php else: ?>
<p>Please confirm that you want to verify this email address.</p>
<form method="post">
<input type="hidden" name="csrf" value="<?=verify_e($_SESSION['csrf'])?>">
<input type="hidden" name="action" value="verify">
<input type="hidden" name="token" value="<?=verify_e($token)?>">
<button type="submit">Confirm email address</button>
</form>
<?php endif; ?>
<p><a href="index.php">Return to login</a></p></section></html>
