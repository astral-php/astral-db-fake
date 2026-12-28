-- Schéma d'astral-starter, produit par ses migrations.
CREATE TABLE migrations (
        id            INTEGER  PRIMARY KEY,
        migration     TEXT     NOT NULL UNIQUE,
        batch         INTEGER  NOT NULL DEFAULT 1,
        executed_at   TEXT     NOT NULL
    );
CREATE TABLE users (
        id                        INTEGER  PRIMARY KEY,
        name                      TEXT     NOT NULL,
        email                     TEXT     NOT NULL UNIQUE,
        password                  TEXT     NOT NULL,
        role                      TEXT     NOT NULL DEFAULT 'user',
        email_verified_at         TEXT     NULL,
        verification_token        TEXT     NULL,
        password_reset_token      TEXT     NULL,
        password_reset_expires_at TEXT     NULL,
        created_at                TEXT     NOT NULL DEFAULT (datetime('now'))
    );
