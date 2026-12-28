BEGIN IMMEDIATE;

CREATE TABLE users_next (
    id INTEGER PRIMARY KEY,
    username TEXT UNIQUE NOT NULL,
    display_name TEXT NOT NULL,
    password_hash TEXT,
    name_key TEXT UNIQUE,
    active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0, 1))
);

INSERT INTO users_next (id, username, display_name, password_hash, active)
SELECT id, username, display_name, password_hash, password_hash IS NOT NULL FROM users;

DROP TABLE users;
ALTER TABLE users_next RENAME TO users;
