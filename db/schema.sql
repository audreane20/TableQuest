CREATE TABLE IF NOT EXISTS reservations (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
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
);
CREATE TABLE IF NOT EXISTS reservation_slots (
 location_id INTEGER NOT NULL,
 table_number INTEGER NOT NULL,
 seating VARCHAR(10) NOT NULL,
 booking_date VARCHAR(10) NOT NULL,
 booking_time VARCHAR(5) NOT NULL,
 reservation_id INTEGER NOT NULL REFERENCES reservations(id),
 PRIMARY KEY (location_id, table_number, seating, booking_date, booking_time)
);
