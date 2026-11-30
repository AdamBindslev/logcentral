<?php
/**
 * SQLite databaseforbindelse og automatisk skemaoprettelse
 */

function get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    if (!is_dir(DATA_DIR)) {
        @mkdir(DATA_DIR, 0775, true);
    }
    if (!is_dir(THUMBS_DIR)) {
        @mkdir(THUMBS_DIR, 0775, true);
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');
    $pdo->exec('PRAGMA journal_mode = WAL;');

    init_schema($pdo);
    return $pdo;
}

function init_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS feeds (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            slug TEXT NOT NULL UNIQUE,
            title TEXT NOT NULL,
            author TEXT NOT NULL DEFAULT '',
            site_url TEXT NOT NULL DEFAULT '',
            feed_url TEXT NOT NULL UNIQUE,
            description TEXT NOT NULL DEFAULT '',
            is_active INTEGER NOT NULL DEFAULT 1,
            last_fetched_at TEXT DEFAULT NULL,
            last_status TEXT DEFAULT NULL,
            last_error TEXT DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            feed_id INTEGER NOT NULL,
            guid TEXT NOT NULL,
            title TEXT NOT NULL,
            link TEXT NOT NULL,
            author TEXT NOT NULL DEFAULT '',
            location TEXT NOT NULL DEFAULT '',
            image_url TEXT NOT NULL,
            thumb_file TEXT DEFAULT NULL,
            published_at TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now')),
            UNIQUE(feed_id, guid),
            FOREIGN KEY (feed_id) REFERENCES feeds(id) ON DELETE CASCADE
        );

        CREATE INDEX IF NOT EXISTS idx_items_published ON items(published_at DESC);
        CREATE INDEX IF NOT EXISTS idx_items_feed_published ON items(feed_id, published_at DESC);

        CREATE TABLE IF NOT EXISTS submissions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            site_url TEXT NOT NULL DEFAULT '',
            feed_url TEXT NOT NULL,
            note TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'pending',
            ip_hash TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS login_attempts (
            ip_hash TEXT PRIMARY KEY,
            attempts INTEGER NOT NULL DEFAULT 0,
            locked_until INTEGER NOT NULL DEFAULT 0,
            updated_at INTEGER NOT NULL DEFAULT 0
        );
    ");

    // Initialisér standardindstillinger ved første kørsel
    $defaults = [
        'pin_hash' => password_hash(DEFAULT_PIN, PASSWORD_DEFAULT),
        'pin_is_default' => '1',
        'auth_secret' => bin2hex(random_bytes(32)),
        'lockdown_mode' => '0',
        'cron_token' => bin2hex(random_bytes(16)),
        'site_title' => SITE_TITLE,
        'site_subtitle' => SITE_SUBTITLE,
        'allow_submissions' => '1',
    ];

    $stmt = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (:k, :v)');
    foreach ($defaults as $k => $v) {
        $stmt->execute([':k' => $k, ':v' => $v]);
    }
}

function get_setting(string $key, string $default = ''): string {
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT value FROM settings WHERE key = :k');
    $stmt->execute([':k' => $key]);
    $row = $stmt->fetch();
    return $row !== false ? (string)$row['value'] : $default;
}

function set_setting(string $key, string $value): void {
    $pdo = get_db();
    $stmt = $pdo->prepare('INSERT INTO settings (key, value) VALUES (:k, :v) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    $stmt->execute([':k' => $key, ':v' => $value]);
}
