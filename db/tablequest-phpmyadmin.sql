-- TableQuest uses this schema for both the website and the API.
-- Import this file directly in phpMyAdmin. Existing rows are preserved.
-- The local SQLite connection adapts this same schema automatically.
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
 phone VARCHAR(30) NOT NULL DEFAULT '',
 requests TEXT NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'Confirmed',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
-- The key below stops two bookings from taking the same table at the same time.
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

CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(254) NOT NULL UNIQUE,
 phone VARCHAR(30) NOT NULL DEFAULT '',
 password_hash VARCHAR(255) NOT NULL,
 blocked INTEGER NOT NULL DEFAULT 0,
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

CREATE TABLE IF NOT EXISTS cart_items (
 user_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 quantity INTEGER NOT NULL CHECK (quantity > 0),
 PRIMARY KEY (user_id, game_id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS favorites (
 user_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 PRIMARY KEY (user_id, game_id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS account_security (
 user_id INTEGER PRIMARY KEY,
 verified_at VARCHAR(19) NULL,
 session_version INTEGER NOT NULL DEFAULT 0,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS account_tokens (
 token_hash VARCHAR(64) PRIMARY KEY,
 user_id INTEGER NOT NULL,
 purpose VARCHAR(10) NOT NULL,
 expires_at INTEGER NOT NULL,
 UNIQUE (user_id, purpose),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS admin_users (
 user_id INTEGER PRIMARY KEY,
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS games (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 name VARCHAR(150) NOT NULL DEFAULT '',
 price INTEGER NOT NULL DEFAULT 0,
 stock INTEGER NOT NULL DEFAULT 0,
 genre VARCHAR(64) NOT NULL DEFAULT 'family',
 players VARCHAR(150) NOT NULL DEFAULT '',
 age INTEGER NOT NULL DEFAULT 0,
 duration VARCHAR(150) NOT NULL DEFAULT '',
 publisher VARCHAR(150) NOT NULL DEFAULT '',
 languages VARCHAR(150) NOT NULL DEFAULT '',
 image VARCHAR(255) NOT NULL DEFAULT '',
 description_en TEXT NOT NULL DEFAULT '',
 description_fr TEXT NOT NULL DEFAULT '',
 contents_en TEXT NOT NULL DEFAULT '',
 contents_fr TEXT NOT NULL DEFAULT '',
 deleted INTEGER NOT NULL DEFAULT 0
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS game_locations (
 game_id INTEGER NOT NULL,
 location_id INTEGER NOT NULL,
 PRIMARY KEY (game_id,location_id),
 FOREIGN KEY (game_id) REFERENCES games(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- The patio forecast uses the latitude and longitude saved for each café.
CREATE TABLE IF NOT EXISTS locations (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 name TEXT,
 area TEXT,
 address TEXT,
 color TEXT,
 patio INTEGER,
 `accessible` INTEGER,
 latitude DECIMAL(10,7),
 longitude DECIMAL(10,7),
 deleted INTEGER NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS location_hours (
 location_id INTEGER NOT NULL,
 day_key VARCHAR(10) NOT NULL,
 opens VARCHAR(5) NOT NULL,
 closes VARCHAR(5) NOT NULL,
 PRIMARY KEY (location_id,day_key),
 FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS orders (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 user_id INTEGER NOT NULL,
 confirmation VARCHAR(32) NOT NULL UNIQUE,
 checkout_token VARCHAR(64) NOT NULL UNIQUE,
 status VARCHAR(20) NOT NULL DEFAULT 'Processing',
 tracking VARCHAR(100) NOT NULL DEFAULT '',
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 contact_name TEXT,
 contact_email TEXT,
 contact_phone TEXT,
 contact_address TEXT,
 contact_apartment TEXT,
 contact_city TEXT,
 contact_province TEXT,
 contact_postal TEXT,
 contact_comments TEXT,
 contact_method TEXT,
 contact_promo TEXT,
 contact_country TEXT,
 contact_place_id LONGTEXT,
 contact_billing_same TEXT,
 contact_billing_address TEXT,
 contact_billing_city TEXT,
 contact_billing_province TEXT,
 contact_billing_postal TEXT,
 contact_billing_place_id TEXT,
 contact_billing_apartment TEXT,
 contact_language TEXT,
 subtotal INTEGER NOT NULL,
 discount INTEGER NOT NULL,
 shipping INTEGER NOT NULL,
 tax INTEGER NOT NULL,
 gst INTEGER NOT NULL DEFAULT 0,
 qst INTEGER NOT NULL DEFAULT 0,
 total INTEGER NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS order_items (
 order_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 name VARCHAR(150) NOT NULL,
 unit_price INTEGER NOT NULL,
 quantity INTEGER NOT NULL,
 PRIMARY KEY (order_id, game_id),
 FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS order_notifications (
 id INTEGER PRIMARY KEY AUTO_INCREMENT,
 order_id INTEGER NOT NULL,
 recipient_id INTEGER NOT NULL,
 kind VARCHAR(12) NOT NULL,
 email VARCHAR(254) NOT NULL,
 status VARCHAR(12) NOT NULL DEFAULT 'pending',
 attempts INTEGER NOT NULL DEFAULT 0,
 UNIQUE (order_id, recipient_id, kind),
 FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS genres (
 code VARCHAR(64) PRIMARY KEY,
 name_en VARCHAR(80) NOT NULL,
 name_fr VARCHAR(80) NOT NULL
) ENGINE=InnoDB;
-- Hold each game in the cart for 15 minutes while the customer checks out.
CREATE TABLE IF NOT EXISTS checkout_holds (
 user_id INTEGER NOT NULL,
 game_id INTEGER NOT NULL,
 quantity INTEGER NOT NULL,
 expires_at INTEGER NOT NULL,
 PRIMARY KEY (user_id,game_id)
) ENGINE=InnoDB;
