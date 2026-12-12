<?php
declare(strict_types=1);

function account_notification_subject(string $event): ?string {
    $subjects = ['new_login' => 'New sign-in to your account', 'password_changed' => 'Your account password was changed', 'two_factor_enabled' => 'Two-factor authentication enabled', 'two_factor_disabled' => 'Two-factor authentication disabled'];
    return $subjects[$event] ?? null;
}

/** Send non-sensitive account security alerts using the configured mail transport. */
function account_notification_send(PDO $pdo, int $userId, string $event, string $details = ''): bool {
    $subject = account_notification_subject($event);
    if ($userId < 1 || $subject === null) return false;
    $q = $pdo->prepare('SELECT email FROM users WHERE id = ? LIMIT 1');
    $q->execute([$userId]);
    $email = $q->fetchColumn();
    if (!is_string($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

    $baseUrl = rtrim((string)getenv('APP_BASE_URL'), '/');
    $from = (string)getenv('RESET_FROM_EMAIL');
    if ($baseUrl === '' || !filter_var($baseUrl, FILTER_VALIDATE_URL) || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        error_log('Account security notifications are not configured: set APP_BASE_URL and RESET_FROM_EMAIL.');
        return false;
    }
    $safeDetails = trim(preg_replace('/[\r\n\x00-\x1F]+/', ' ', $details) ?? '');
    $body = "A security-related change occurred on your account.\n\nEvent: {$subjects[$event]}\nTime (UTC): " . gmdate('Y-m-d H:i:s') . "\n";
    if ($safeDetails !== '') $body .= "Details: {$safeDetails}\n";
    $body .= "\nIf you did not perform this action, sign in, secure your account, and contact your administrator.\n\nApplication: {$baseUrl}";
    $headers = "From: {$from}\r\nContent-Type: text/plain; charset=UTF-8";
    if (!mail($email, $subject, $body, $headers)) {
        error_log('Account security notification could not be sent. Check the configured mail transport.');
        return false;
    }
    return true;
}
