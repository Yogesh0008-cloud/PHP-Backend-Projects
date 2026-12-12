<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
require_once __DIR__ . '/email_verification.php';
require_once __DIR__ . '/account_notifications.php';
require_once __DIR__ . '/two_factor.php';
function auth_e(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function require_role(string $role): void {
    if (($_SESSION['user_role'] ?? 'staff') !== $role) {
        http_response_code(403);
        exit('Access denied: administrator permission required.');
    }
}
function require_login(PDO $pdo): void {
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['auth_action'])) {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403); exit('Invalid CSRF token');
        }
        $action = (string)$_POST['auth_action'];
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 200) {
            $error = 'Enter a valid email and a password of 8 to 200 characters.';
        } elseif ($action === 'register') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            try {
                $q = $pdo->prepare("INSERT INTO users (email, password_hash, role) VALUES (?, ?, 'staff')");
                $q->execute([$email, $hash]);
                $newUserId = (int)$pdo->lastInsertId();
                email_verification_send($pdo, $newUserId, $email, (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
                $error = 'Account created. Check your email for a verification link before signing in.';
            } catch (PDOException $e) {
                $error = $e->getCode() === '23000' ? 'An account with this email already exists.' : 'Registration failed. Check the users table migration.';
            }
        } elseif ($action === 'login') {
            $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
            $limit = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip_address = ? AND attempted_at >= (NOW() - INTERVAL 15 MINUTE)');
            $limit->execute([$email, $ip]);
            if ((int)$limit->fetchColumn() >= 5) {
                $error = 'Too many failed login attempts. Please try again after 15 minutes.';
            } else {
                $q = $pdo->prepare('SELECT id, email, password_hash, role, email_verified_at FROM users WHERE email = ?');
                $q->execute([$email]); $user = $q->fetch();
                if ($user && password_verify($password, $user['password_hash'])) {
                    if ($user['email_verified_at'] === null) {
                        $error = 'Please verify your email address before signing in. Use the resend verification link if needed.';
                    } else {
                    $clear = $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip_address = ?');
                    $clear->execute([$email, $ip]);
                    session_regenerate_id(true);
                    if ((int)($user['two_factor_enabled'] ?? 0) === 1) {
                        $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
                        $_SESSION['pending_2fa_at'] = time();
                        header('Location: two-factor-challenge.php', true, 303); exit;
                    }
                    $_SESSION['user_id'] = (int)$user['id'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role'] = $user['role'];
                    account_notification_send($pdo, (int)$user['id'], 'new_login', 'Source IP: ' . (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
                    header('Location: '.$_SERVER['PHP_SELF'], true, 303); exit;
                    }
                } else {
                    $record = $pdo->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
                    $record->execute([$email, $ip]);
                    $error = 'Incorrect email or password.';
                }
            }
        }
    }
    if (isset($_POST['auth_action']) && $_POST['auth_action'] === 'logout') {
        if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
            http_response_code(403); exit('Invalid CSRF token');
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
        header('Location: '.$_SERVER['PHP_SELF'], true, 303); exit;
    }
    if (empty($_SESSION['user_id']) && !empty($_SESSION['pending_2fa_user_id'])) { header('Location: two-factor-challenge.php', true, 303); exit; }
    if (empty($_SESSION['user_id'])) {
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Account access</title><style>body{font:16px system-ui;max-width:440px;margin:60px auto;padding:0 16px}input,button{display:block;width:100%;box-sizing:border-box;padding:11px;margin:10px 0}section{border:1px solid #ddd;border-radius:10px;padding:20px}.error{color:#a11}</style><h1>Project account</h1><p class="error">'.auth_e($error).'</p><section><h2>Login</h2><form method="post"><input type="hidden" name="csrf" value="'.auth_e($_SESSION['csrf']).'"><input type="hidden" name="auth_action" value="login"><input type="email" name="email" placeholder="Email" required><input type="password" name="password" minlength="8" maxlength="200" placeholder="Password" required><button>Login</button></form><h2>Create staff account</h2><form method="post"><input type="hidden" name="csrf" value="'.auth_e($_SESSION['csrf']).'"><input type="hidden" name="auth_action" value="register"><input type="email" name="email" placeholder="Email" required><input type="password" name="password" minlength="8" maxlength="200" placeholder="Password (8+ characters)" required><button>Register as staff</button></form><p><a href="password-reset.php">Forgot your password?</a> | <a href="resend-verification.php">Resend verification email</a></p></section></html>';
        exit;
    }
    echo '<p>Signed in as '.auth_e((string)$_SESSION['user_email']).' ('.auth_e((string)$_SESSION['user_role']).')';
    echo ' | <a href="two-factor.php">Two-factor authentication</a>';
    if (($_SESSION['user_role'] ?? '') === 'admin') echo ' | <a href="admin-dashboard.php">Admin Dashboard</a>';
    echo ' <form method="post" style="display:inline"><input type="hidden" name="csrf" value="'.auth_e($_SESSION['csrf']).'"><input type="hidden" name="auth_action" value="logout"><button>Logout</button></form></p>';
}
