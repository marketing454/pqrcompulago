CREATE TABLE IF NOT EXISTS admin_account_links (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    purpose ENUM('invite', 'reset') NOT NULL,
    email VARCHAR(100) NOT NULL,
    role ENUM('agent', 'admin') DEFAULT NULL,
    user_id INT DEFAULT NULL,
    credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (token_hash),
    INDEX (expires_at),
    FOREIGN KEY (user_id) REFERENCES users_admin(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_recovery_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(100) NOT NULL,
    requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (requested_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
