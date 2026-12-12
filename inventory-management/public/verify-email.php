<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/email_verification.php';
$pdo = database();
$token = (string)($_GET['token'] ?? '');
$success = email_verification_consume($pdo, $token);
function verify_e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Email verification</title>
<style>body{font:16px system-ui;max-width:460px;margin:50px auto;padding:0 16px;color:#172033}section{border:1px solid #ddd;border-radius:12px;padding:20px}.success{color:#176b38}.error{color:#a11}</style>
<h1>Email verification</h1><section>
<?php if ($success): ?><p class="success" role="status">Your email address is verified. You can now sign in.</p>
<?php else: ?><p class="error" role="alert">This verification link is invalid, expired, or already used. Request a new link from the login page.</p><?php endif; ?>
<p><a href="index.php">Return to login</a></p></section></html>
