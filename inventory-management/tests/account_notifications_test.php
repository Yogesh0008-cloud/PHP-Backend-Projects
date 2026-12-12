<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/account_notifications.php';
$checks = 0;
function notification_check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    $checks++;
}
notification_check(account_notification_subject('new_login') !== null, 'New login event is supported.');
notification_check(account_notification_subject('password_changed') !== null, 'Password change event is supported.');
notification_check(account_notification_subject('two_factor_enabled') !== null, '2FA enable event is supported.');
notification_check(account_notification_subject('two_factor_disabled') !== null, '2FA disable event is supported.');
notification_check(account_notification_subject('unknown_event') === null, 'Unknown events are rejected.');
echo "PASS: {$checks} account notification helper checks.\n";
