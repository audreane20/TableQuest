-- Run once on existing MySQL installations; SQLite upgrades automatically.
USE tablequest;
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 owner_token VARCHAR(64) NOT NULL UNIQUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS auth_attempts (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 identity_key VARCHAR(64) NOT NULL,
 ip_key VARCHAR(64) NOT NULL,
 attempted_at INTEGER NOT NULL,
 INDEX auth_attempt_identity (identity_key, attempted_at),
 INDEX auth_attempt_ip (ip_key, attempted_at)
) ENGINE=InnoDB;
