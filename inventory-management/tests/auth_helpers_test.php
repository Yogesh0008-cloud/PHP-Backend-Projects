<?php
declare(strict_types=1);

/**
 * Lightweight CLI checks for inventory management authentication helpers.
 * Run with: php tests/auth_helpers_test.php
 */
session_id('auth-helper-tests-inventory-management');
$_SESSION = [];
require_once __DIR__ . '/../config/auth.php';

$checks = 0;
function check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $checks++;
}

check(isset($_SESSION['csrf']), 'A CSRF token is generated for a new session.');
check((bool)preg_match('/^[a-f0-9]{64}$/', $_SESSION['csrf']), 'The CSRF token is 32 random bytes encoded as hex.');
check(auth_e('<script>alert("x")</script>') === '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', 'HTML output is escaped.');

$_SESSION['user_role'] = 'staff';
require_role('staff');
$_SESSION['user_role'] = 'admin';
require_role('admin');

echo "PASS: {$checks} authentication helper checks (inventory management).\n";
