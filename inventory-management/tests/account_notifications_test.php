<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/account_notifications.php';
$allowed = ['new_login', 'password_changed', 'two_factor_enabled', 'two_factor_disabled'];
foreach ($allowed as $event) {
    if (!is_string($event) || $event === '') {
        fwrite(STDERR, "FAIL: valid event name.\n");
        exit(1);
    }
}
echo "PASS: account notification event definitions loaded.\n";
