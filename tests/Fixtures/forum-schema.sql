-- Structure SQLite d'astral-forum, transcrite de ses migrations. Données synthétiques uniquement.
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE,
  password TEXT NOT NULL, role TEXT NOT NULL DEFAULT 'user', email_verified_at TEXT, verification_token TEXT,
  password_reset_token TEXT, password_reset_expires_at TEXT, created_at TEXT);
CREATE TABLE forums (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(160), slug VARCHAR(180), description TEXT,
  type VARCHAR(24), status VARCHAR(24), position INTEGER, created_by INTEGER, created_at TEXT, updated_at TEXT,
  allow_member_replies INTEGER);
CREATE TABLE topics (id INTEGER PRIMARY KEY AUTOINCREMENT, forum_id INTEGER, user_id INTEGER, first_post_id INTEGER,
  title VARCHAR(240), slug VARCHAR(260), status VARCHAR(24), is_pinned INTEGER, is_locked INTEGER, last_post_at TEXT,
  created_at TEXT, updated_at TEXT, reply_count INTEGER, view_count INTEGER);
CREATE TABLE posts (id INTEGER PRIMARY KEY AUTOINCREMENT, topic_id INTEGER, user_id INTEGER, content TEXT,
  status VARCHAR(24), created_at TEXT, updated_at TEXT, edited_at TEXT);
CREATE TABLE faq_submissions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, title VARCHAR(240),
  description TEXT, status VARCHAR(32), reviewed_by INTEGER, reviewed_at TEXT, review_note TEXT,
  published_topic_id INTEGER, created_at TEXT, updated_at TEXT);
CREATE TABLE forum_moderation_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, actor_user_id INTEGER, action VARCHAR(64),
  target_type VARCHAR(32), target_id INTEGER, reason TEXT, created_at TEXT);
CREATE TABLE remember_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, selector TEXT, token_hash TEXT, user_id INTEGER,
  expires_at TEXT, created_at TEXT);
CREATE TABLE topic_subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, topic_id INTEGER, user_id INTEGER,
  created_at TEXT);
CREATE TABLE migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT, batch INTEGER, executed_at TEXT);

INSERT INTO users (name, email, password) VALUES ('SENTINELLE-NOM', 'sentinelle@mask-test.invalid', 'SENTINELLE-HASH');
INSERT INTO posts (topic_id, user_id, content) VALUES (1, 1, 'SENTINELLE-CONTENU');
