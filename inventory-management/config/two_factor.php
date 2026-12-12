<?php
declare(strict_types=1);

/** RFC 6238 TOTP helpers. Configure TWO_FACTOR_ENCRYPTION_KEY as 32 random bytes (base64). */
function totp_base32_encode(string $data): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($data) as $char) $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function totp_base32_decode(string $value): string {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $value = strtoupper(rtrim($value, '='));
    $bits = '';
    foreach (str_split($value) as $char) {
        $position = strpos($alphabet, $char);
        if ($position === false) throw new InvalidArgumentException('Invalid Base32 secret.');
        $bits .= str_pad(decbin($position), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $out .= chr(bindec($chunk));
    return $out;
}

function totp_generate_secret(): string {
    return totp_base32_encode(random_bytes(20));
}

function totp_code(string $secret, ?int $timestamp = null): string {
    $counter = intdiv($timestamp ?? time(), 30);
    $key = totp_base32_decode($secret);
    $message = pack('N2', ($counter >> 32) & 0xffffffff, $counter & 0xffffffff);
    $hash = hash_hmac('sha1', $message, $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $binary = unpack('N', substr($hash, $offset, 4))[1] & 0x7fffffff;
    return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
}

function totp_verify(string $secret, string $code, ?int $timestamp = null): bool {
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $now = $timestamp ?? time();
    foreach ([-30, 0, 30] as $window) {
        if (hash_equals(totp_code($secret, $now + $window), $code)) return true;
    }
    return false;
}

function totp_encrypt_secret(string $secret): string {
    $key = base64_decode((string)getenv('TWO_FACTOR_ENCRYPTION_KEY'), true);
    if ($key === false || strlen($key) !== 32) throw new RuntimeException('Set TWO_FACTOR_ENCRYPTION_KEY to a base64-encoded 32-byte key.');
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) throw new RuntimeException('Could not encrypt the authenticator secret.');
    return base64_encode($iv . $tag . $cipher);
}

function totp_decrypt_secret(string $encrypted): string {
    $key = base64_decode((string)getenv('TWO_FACTOR_ENCRYPTION_KEY'), true);
    $data = base64_decode($encrypted, true);
    if ($key === false || strlen($key) !== 32 || $data === false || strlen($data) < 29) {
        throw new RuntimeException('Two-factor encryption configuration or stored secret is invalid.');
    }
    $secret = openssl_decrypt(substr($data, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($data, 0, 12), substr($data, 12, 16));
    if ($secret === false) throw new RuntimeException('Could not decrypt the authenticator secret.');
    return $secret;
}
