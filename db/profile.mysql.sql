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
