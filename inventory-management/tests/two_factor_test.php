<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/two_factor.php';
$checks = 0;
function totp_check(bool $ok, string $message): void {
    global $checks;
    if (!$ok) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
    $checks++;
}
$secret = totp_generate_secret();
$decoded = totp_base32_decode($secret);
totp_check(strlen($decoded) === 20, 'Generated TOTP secret contains 160 bits.');
totp_check(totp_base32_encode($decoded) === $secret, 'Base32 encode/decode round trip succeeds.');
$timestamp = 1700000000;
$code = totp_code($secret, $timestamp);
totp_check((bool)preg_match('/^\d{6}$/', $code), 'TOTP code contains six digits.');
totp_check(totp_verify($secret, $code, $timestamp), 'Correct current TOTP code is accepted.');
totp_check(!totp_verify($secret, 'abcdef', $timestamp), 'Non-numeric TOTP code is rejected.');
totp_check(!totp_verify($secret, '12345', $timestamp), 'Short TOTP code is rejected.');
echo "PASS: {$checks} TOTP helper checks.\n";
