ALTER TABLE users
 ADD COLUMN email_verified_at DATETIME NULL;

-- Existing accounts predate email verification. Preserve access for these accounts.
UPDATE users SET email_verified_at = created_at WHERE email_verified_at IS NULL;

CREATE TABLE IF NOT EXISTS email_verification_tokens (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 email VARCHAR(190) NOT NULL,
 token_hash CHAR(64) NOT NULL UNIQUE,
 requested_ip VARCHAR(45) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 expires_at DATETIME NOT NULL,
 used_at DATETIME NULL,
 INDEX idx_email_verification_limit (email, requested_ip, created_at),
 INDEX idx_email_verification_user (user_id, used_at),
 CONSTRAINT fk_email_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
