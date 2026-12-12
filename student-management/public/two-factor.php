<?php
declare(strict_types=1);
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/two_factor.php';
require_once __DIR__ . '/../config/account_notifications.php';
$pdo = database();
require_login($pdo);
$userId = (int)$_SESSION['user_id'];
$q = $pdo->prepare('SELECT email, two_factor_enabled FROM users WHERE id = ?');
$q->execute([$userId]);
$user = $q->fetch();
if (!$user) { http_response_code(403); exit('Account not found.'); }
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
$error = '';
$notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid CSRF token'); }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'start' && !(int)$user['two_factor_enabled']) {
        $_SESSION['two_factor_setup_secret'] = totp_generate_secret();
        $notice = 'Scan or enter the secret in an authenticator app, then confirm with its six-digit code.';
    } elseif ($action === 'enable' && !empty($_SESSION['two_factor_setup_secret'])) {
        $secret = (string)$_SESSION['two_factor_setup_secret'];
        if (totp_verify($secret, (string)($_POST['code'] ?? ''))) {
            $encrypted = totp_encrypt_secret($secret);
            $save = $pdo->prepare('UPDATE users SET two_factor_secret = ?, two_factor_enabled = 1 WHERE id = ?');
            $save->execute([$encrypted, $userId]);
            unset($_SESSION['two_factor_setup_secret']);
            $user['two_factor_enabled'] = 1;
            account_notification_send($pdo, $userId, 'two_factor_enabled', 'Authenticator-based two-factor authentication was enabled.');
            $notice = 'Two-factor authentication is now enabled.';
        } else $error = 'Invalid code. Check your authenticator app and try again.';
    } elseif ($action === 'disable' && (int)$user['two_factor_enabled']) {
        $q = $pdo->prepare('SELECT password_hash, two_factor_secret FROM users WHERE id = ?');
        $q->execute([$userId]); $stored = $q->fetch();
        if ($stored && password_verify((string)($_POST['password'] ?? ''), $stored['password_hash']) && totp_verify(totp_decrypt_secret($stored['two_factor_secret']), (string)($_POST['code'] ?? ''))) {
            $pdo->prepare('UPDATE users SET two_factor_secret = NULL, two_factor_enabled = 0 WHERE id = ?')->execute([$userId]);
            $user['two_factor_enabled'] = 0;
            account_notification_send($pdo, $userId, 'two_factor_disabled', 'Authenticator-based two-factor authentication was disabled.');
            $notice = 'Two-factor authentication has been disabled.';
        } else $error = 'Password or authenticator code is incorrect.';
    }
}
$secret = (string)($_SESSION['two_factor_setup_secret'] ?? '');
$issuer = 'PHP Backend Projects';
$uri = $secret !== '' ? 'otpauth://totp/' . rawurlencode($issuer . ':' . $user['email']) . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&algorithm=SHA1&digits=6&period=30' : '';
function tf_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Two-factor authentication</title>
<style>body{font:16px system-ui;max-width:560px;margin:40px auto;padding:0 16px;color:#172033}section{border:1px solid #ddd;border-radius:12px;padding:20px;margin:16px 0}input,button{padding:10px;margin:6px 0;max-width:100%}input[type=text],input[type=password]{width:100%;box-sizing:border-box}.error{color:#a11}.success{color:#176b38}code{overflow-wrap:anywhere}</style>
<h1>Two-factor authentication</h1><p>Signed in as <?=tf_e($user['email'])?></p>
<?php if($error!==''):?><p class="error" role="alert"><?=tf_e($error)?></p><?php endif;?>
<?php if($notice!==''):?><p class="success" role="status"><?=tf_e($notice)?></p><?php endif;?>
<section><h2>Status: <?=$user['two_factor_enabled']?'Enabled':'Not enabled'?></h2>
<?php if(!(int)$user['two_factor_enabled'] && $secret===''):?>
<form method="post"><input type="hidden" name="csrf" value="<?=tf_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="start"><button>Set up authenticator app</button></form>
<?php elseif(!(int)$user['two_factor_enabled']):?>
<p>In Google Authenticator, Microsoft Authenticator, Authy, or another TOTP app, add an account using this setup key:</p><p><strong>Setup key:</strong> <code><?=tf_e($secret)?></code></p><p><strong>Manual setup URI:</strong> <code><?=tf_e($uri)?></code></p>
<form method="post"><input type="hidden" name="csrf" value="<?=tf_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="enable"><label>Six-digit authenticator code<input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label><button>Confirm and enable</button></form>
<?php else:?>
<form method="post"><input type="hidden" name="csrf" value="<?=tf_e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="disable"><label>Current password<input type="password" name="password" required></label><label>Six-digit authenticator code<input type="text" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label><button>Disable two-factor authentication</button></form>
<?php endif;?></section><p><a href="index.php">Back to application</a></p></html>
