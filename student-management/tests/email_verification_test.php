<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/email_verification.php';
$checks = 0;
function verify_check(bool $condition, string $message): void {
    global $checks;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $checks++;
}

$token = bin2hex(random_bytes(32));
verify_check(email_verification_token_format_is_valid($token), 'A 32-byte hexadecimal token is accepted.');
verify_check(!email_verification_token_format_is_valid('short-token'), 'A short token is rejected.');
verify_check(!email_verification_token_format_is_valid(str_repeat('g', 64)), 'Non-hexadecimal token characters are rejected.');
verify_check(email_verification_token_hash($token) === hash('sha256', $token), 'Only the SHA-256 token digest is used for storage.');
verify_check(email_verification_token_hash($token) !== $token, 'The stored token digest differs from the raw token.');

echo "PASS: {$checks} email verification helper checks.\n";
