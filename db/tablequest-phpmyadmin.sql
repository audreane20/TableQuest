-- Create a separate TableQuest database; never import into the reference projects.
CREATE DATABASE IF NOT EXISTS tablequest CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tablequest;
CREATE TABLE IF NOT EXISTS reservations (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 confirmation VARCHAR(24) NOT NULL UNIQUE,
 owner_token VARCHAR(64) NOT NULL,
 location_id INTEGER NOT NULL,
 table_number INTEGER NOT NULL,
 seating VARCHAR(10) NOT NULL,
 booking_date VARCHAR(10) NOT NULL,
 booking_time VARCHAR(5) NOT NULL,
 guests INTEGER NOT NULL,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(254) NOT NULL,
 requests TEXT NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'Confirmed',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS reservation_slots (
 location_id INTEGER NOT NULL,
 table_number INTEGER NOT NULL,
 seating VARCHAR(10) NOT NULL,
 booking_date VARCHAR(10) NOT NULL,
 booking_time VARCHAR(5) NOT NULL,
 reservation_id INTEGER NOT NULL,
 PRIMARY KEY (location_id, table_number, seating, booking_date, booking_time),
 FOREIGN KEY (reservation_id) REFERENCES reservations(id)
) ENGINE=InnoDB;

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

USE tablequest;
CREATE TABLE IF NOT EXISTS cart_items (
 user_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 quantity INTEGER NOT NULL,
 PRIMARY KEY (user_id, game_id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS favorites (
 user_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 PRIMARY KEY (user_id, game_id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
