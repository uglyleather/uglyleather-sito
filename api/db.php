<?php
// UGLY — database SQLite (file fuori dalla cartella pubblica del sito)
function ugly_db(): PDO {
    static $db = null;
    if ($db === null) {
        $path = dirname(__DIR__, 2) . '/private/ugly.sqlite';
        $db = new PDO('sqlite:' . $path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE IF NOT EXISTS likes (
            item_id TEXT PRIMARY KEY,
            cnt INTEGER NOT NULL DEFAULT 0
        )');
        $db->exec('CREATE TABLE IF NOT EXISTS like_votes (
            item_id TEXT NOT NULL,
            voter TEXT NOT NULL,
            ts INTEGER NOT NULL,
            PRIMARY KEY (item_id, voter)
        )');
        $db->exec('CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            rating INTEGER NOT NULL DEFAULT 5,
            body TEXT NOT NULL,
            created_at INTEGER NOT NULL,
            approved INTEGER NOT NULL DEFAULT 0,
            reply TEXT,
            replied_at INTEGER
        )');
        $db->exec('CREATE TABLE IF NOT EXISTS settings (
            k TEXT PRIMARY KEY,
            v TEXT
        )');
    }
    return $db;
}

function ugly_json($data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function ugly_voter(): string {
    // Identifica il visitatore con un cookie casuale (nessun account, nessun dato personale)
    if (!empty($_COOKIE['ugly_voter'])) {
        return hash('sha256', $_COOKIE['ugly_voter']);
    }
    $token = bin2hex(random_bytes(16));
    setcookie('ugly_voter', $token, [
        'expires' => time() + 365 * 24 * 3600,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    return hash('sha256', $token);
}
