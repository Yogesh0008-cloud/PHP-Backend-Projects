ALTER TABLE users
 ADD COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 0,
 ADD COLUMN two_factor_secret TEXT NULL;
CREATE TABLE IF NOT EXISTS two_factor_attempts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 ip_address VARCHAR(45) NOT NULL,
 attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_two_factor_attempts_lookup (user_id, ip_address, attempted_at),
 CONSTRAINT fk_two_factor_attempts_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
