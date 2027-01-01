<?php
require __DIR__ . '/db.php';

$db = ugly_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $rows = $db->query('SELECT id, name, rating, body, created_at, reply, replied_at
                        FROM reviews WHERE approved = 1 ORDER BY created_at DESC LIMIT 100')
               ->fetchAll(PDO::FETCH_ASSOC);
    $out = array_map(function ($r) {
        return [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'rating' => (int)$r['rating'],
            'body' => $r['body'],
            'date' => date('d/m/Y', (int)$r['created_at']),
            'reply' => $r['reply'],
            'reply_date' => $r['replied_at'] ? date('d/m/Y', (int)$r['replied_at']) : null,
        ];
    }, $rows);
    ugly_json(['reviews' => $out]);
}

if ($method === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true);
    // Honeypot antispam: il campo "website" deve restare vuoto
    if (!empty($in['website'])) ugly_json(['ok' => true]);
    $name = trim($in['name'] ?? '');
    $body = trim($in['body'] ?? '');
    $rating = (int)($in['rating'] ?? 5);
    if ($name === '' || mb_strlen($name) > 60) ugly_json(['error' => 'Nome non valido'], 400);
    if ($body === '' || mb_strlen($body) > 1000) ugly_json(['error' => 'Recensione non valida'], 400);
    if ($rating < 1 || $rating > 5) $rating = 5;
    // Limite semplice: max 3 recensioni all'ora dallo stesso IP
    $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? '');
    $key = 'rl_' . $ip;
    $stmt = $db->prepare('SELECT v FROM settings WHERE k = ?');
    $stmt->execute([$key]);
    $hits = json_decode($stmt->fetchColumn() ?: '[]', true);
    $hits = array_filter($hits, fn($t) => $t > time() - 3600);
    if (count($hits) >= 3) ugly_json(['error' => 'Troppe recensioni in poco tempo: riprova più tardi'], 429);
    $hits[] = time();
    $db->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
       ->execute([$key, json_encode(array_values($hits))]);
    $db->prepare('INSERT INTO reviews (name, rating, body, created_at, approved) VALUES (?, ?, ?, ?, 0)')
       ->execute([$name, $rating, $body, time()]);
    ugly_json(['ok' => true, 'pending' => true]);
}

ugly_json(['error' => 'metodo non consentito'], 405);
