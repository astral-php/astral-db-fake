-- Schéma d'astral-shop, produit par ses migrations.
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
    , shipping_name TEXT NOT NULL DEFAULT '', shipping_line1 TEXT NOT NULL DEFAULT '', shipping_postal TEXT NOT NULL DEFAULT '', shipping_city TEXT NOT NULL DEFAULT '', shipping_country TEXT NOT NULL DEFAULT 'FR', billing_same_as_shipping INTEGER NOT NULL DEFAULT 1, billing_name TEXT NOT NULL DEFAULT '', billing_line1 TEXT NOT NULL DEFAULT '', billing_postal TEXT NOT NULL DEFAULT '', billing_city TEXT NOT NULL DEFAULT '', billing_country TEXT NOT NULL DEFAULT 'FR');
CREATE TABLE categories (
        id          INTEGER PRIMARY KEY,
        name        TEXT    NOT NULL,
        slug        TEXT    NOT NULL UNIQUE,
        description TEXT    NULL,
        sort_order  INTEGER NOT NULL DEFAULT 0,
        active      INTEGER NOT NULL DEFAULT 1,
        created_at  TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at  TEXT    NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE products (
        id           INTEGER PRIMARY KEY,
        category_id  INTEGER NULL,
        name         TEXT    NOT NULL,
        slug         TEXT    NOT NULL UNIQUE,
        description  TEXT    NULL,
        price_cents  INTEGER NOT NULL,
        currency     TEXT    NOT NULL DEFAULT 'EUR',
        stock        INTEGER NOT NULL DEFAULT 0,
        sku          TEXT    NULL UNIQUE,
        image_path   TEXT    NULL,
        image_url    TEXT    NULL,
        active       INTEGER NOT NULL DEFAULT 1,
        created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
        updated_at   TEXT    NOT NULL DEFAULT (datetime('now')), weight_g INTEGER NOT NULL DEFAULT 0,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    );
CREATE TABLE orders (
        id                INTEGER PRIMARY KEY,
        user_id           INTEGER NOT NULL,
        total_cents       INTEGER NOT NULL DEFAULT 0,
        currency          TEXT    NOT NULL DEFAULT 'eur',
        status            TEXT    NOT NULL DEFAULT 'pending',
        stripe_intent_id  TEXT    NULL UNIQUE,
        shipping_name     TEXT    NOT NULL DEFAULT '',
        shipping_line1    TEXT    NOT NULL DEFAULT '',
        shipping_postal     TEXT    NOT NULL DEFAULT '',
        shipping_city     TEXT    NOT NULL DEFAULT '',
        shipping_country  TEXT    NOT NULL DEFAULT 'FR',
        created_at        TEXT    NOT NULL DEFAULT (datetime('now'))
    , stock_applied INTEGER NOT NULL DEFAULT 0, payment_method TEXT NOT NULL DEFAULT 'card', fulfillment_status TEXT NOT NULL DEFAULT 'awaiting', subtotal_cents INTEGER NOT NULL DEFAULT 0, shipping_cents INTEGER NOT NULL DEFAULT 0, invoice_path TEXT NULL, payment_due_at TEXT NULL, billing_name TEXT NOT NULL DEFAULT '', billing_line1 TEXT NOT NULL DEFAULT '', billing_postal TEXT NOT NULL DEFAULT '', billing_city TEXT NOT NULL DEFAULT '', billing_country TEXT NOT NULL DEFAULT 'FR', refund_iban TEXT NOT NULL DEFAULT '', refund_bic TEXT NOT NULL DEFAULT '', refund_holder TEXT NOT NULL DEFAULT '', refund_reference TEXT NOT NULL DEFAULT '', refunded_at TEXT NULL, refund_request_status TEXT NOT NULL DEFAULT 'none', refund_request_reason TEXT NOT NULL DEFAULT '', refund_request_at TEXT NULL, refund_reject_reason TEXT NOT NULL DEFAULT '', refund_rejected_at TEXT NULL, refund_accepted_at TEXT NULL, return_status TEXT NOT NULL DEFAULT 'none', return_due_at TEXT NULL, returned_at TEXT NULL, shipped_at TEXT NULL, paypal_order_id TEXT NULL, paypal_capture_id TEXT NULL);
CREATE TABLE order_items (
        id                 INTEGER PRIMARY KEY,
        order_id           INTEGER NOT NULL,
        product_id         INTEGER NULL,
        product_name       TEXT    NOT NULL,
        unit_price_cents   INTEGER NOT NULL,
        quantity           INTEGER NOT NULL,
        line_total_cents   INTEGER NOT NULL,
        FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
    );
CREATE TABLE payments (
        id                INTEGER  PRIMARY KEY AUTOINCREMENT,
        order_id          INTEGER  NOT NULL,
        stripe_intent_id  TEXT     NOT NULL,
        amount_cents      INTEGER  NOT NULL DEFAULT 0,
        currency          TEXT     NOT NULL DEFAULT 'eur',
        status            TEXT     NOT NULL DEFAULT 'pending',
        created_at        TEXT     NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE shipping_rates (
        id             INTEGER PRIMARY KEY,
        method_code    TEXT    NOT NULL,
        country_code   TEXT    NOT NULL DEFAULT '*',
        min_weight_g   INTEGER NOT NULL DEFAULT 0,
        max_weight_g   INTEGER NOT NULL,
        price_cents    INTEGER NOT NULL,
        estimated_days INTEGER NULL,
        active         INTEGER NOT NULL DEFAULT 1
    );
CREATE TABLE order_shipments (
        id                 INTEGER PRIMARY KEY,
        order_id           INTEGER NOT NULL,
        method_code        TEXT    NOT NULL,
        carrier            TEXT    NOT NULL,
        label              TEXT    NOT NULL,
        price_cents        INTEGER NOT NULL,
        currency           TEXT    NOT NULL DEFAULT 'EUR',
        pickup_point_id    TEXT    NULL,
        pickup_point_label TEXT    NULL,
        tracking_number    TEXT    NULL,
        status             TEXT    NOT NULL DEFAULT 'pending',
        created_at         TEXT    NOT NULL DEFAULT (datetime('now'))
    );
CREATE TABLE jobs (
        id           INTEGER PRIMARY KEY AUTOINCREMENT,
        queue        TEXT    NOT NULL DEFAULT 'default',
        job_class    TEXT    NOT NULL,
        payload      TEXT    NOT NULL,
        attempts     INTEGER NOT NULL DEFAULT 0,
        available_at INTEGER NOT NULL,
        reserved_at  INTEGER NULL,
        created_at   INTEGER NOT NULL
    );
CREATE TABLE failed_jobs (
        id        INTEGER PRIMARY KEY AUTOINCREMENT,
        queue     TEXT    NOT NULL DEFAULT 'default',
        job_class TEXT    NOT NULL,
        payload   TEXT    NOT NULL,
        attempts  INTEGER NOT NULL DEFAULT 0,
        exception TEXT    NOT NULL,
        failed_at INTEGER NOT NULL
    );
CREATE INDEX products_active_idx ON products (active);
CREATE INDEX products_category_idx ON products (category_id);
CREATE INDEX idx_orders_user_id ON orders (user_id);
CREATE INDEX idx_orders_status ON orders (status);
CREATE INDEX idx_order_items_order ON order_items (order_id);
CREATE INDEX idx_shipping_rates_lookup ON shipping_rates (method_code, country_code);
CREATE INDEX idx_order_shipments_order ON order_shipments (order_id);
CREATE INDEX jobs_queue_available_idx ON jobs (queue, available_at);
