-- Schéma d'astral-blog, produit par ses migrations.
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
CREATE TABLE blog_categories (
        id         INTEGER PRIMARY KEY,
        name       TEXT    NOT NULL,
        slug       TEXT    NOT NULL UNIQUE,
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE blog_posts (
        id           INTEGER PRIMARY KEY,
        category_id  INTEGER NULL REFERENCES blog_categories(id) ON DELETE SET NULL,
        title        TEXT    NOT NULL,
        slug         TEXT    NOT NULL UNIQUE,
        excerpt      TEXT    NOT NULL DEFAULT '',
        body         TEXT    NOT NULL DEFAULT '',
        status       TEXT    NOT NULL DEFAULT 'draft',
        published_at TEXT    NULL,
        created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at   TEXT    NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE blog_tags (
        id         INTEGER PRIMARY KEY,
        name       TEXT NOT NULL,
        slug       TEXT NOT NULL UNIQUE,
        created_at TEXT NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE blog_post_tag (
        post_id INTEGER NOT NULL REFERENCES blog_posts(id) ON DELETE CASCADE,
        tag_id  INTEGER NOT NULL REFERENCES blog_tags(id) ON DELETE CASCADE,
        PRIMARY KEY (post_id, tag_id)
    );
CREATE TABLE blog_comments (
        id         INTEGER PRIMARY KEY,
        post_id    INTEGER NOT NULL REFERENCES blog_posts(id) ON DELETE CASCADE,
        author     TEXT    NOT NULL,
        email      TEXT    NOT NULL DEFAULT '',
        body       TEXT    NOT NULL,
        status     TEXT    NOT NULL DEFAULT 'pending',
        created_at TEXT    NOT NULL DEFAULT (datetime('now'))
    );
CREATE INDEX blog_posts_status_idx ON blog_posts (status);
CREATE INDEX blog_posts_category_idx ON blog_posts (category_id);
CREATE INDEX blog_post_tag_tag_idx ON blog_post_tag (tag_id);
CREATE INDEX blog_comments_post_idx ON blog_comments (post_id);
CREATE INDEX blog_comments_status_idx ON blog_comments (status);
