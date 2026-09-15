CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 owner_token VARCHAR(64) NOT NULL UNIQUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS auth_attempts (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 identity_key VARCHAR(64) NOT NULL,
 ip_key VARCHAR(64) NOT NULL,
 attempted_at INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS auth_attempt_identity ON auth_attempts(identity_key, attempted_at);
CREATE INDEX IF NOT EXISTS auth_attempt_ip ON auth_attempts(ip_key, attempted_at);
