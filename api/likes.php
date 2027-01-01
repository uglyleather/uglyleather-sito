<?php
require __DIR__ . '/db.php';

$db = ugly_db();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $items = array_filter(array_map('trim', explode(',', $_GET['items'] ?? '')));
    if (!$items) ugly_json(['error' => 'items mancanti'], 400);
    $voter = ugly_voter();
    $out = [];
    $q = $db->prepare('SELECT cnt FROM likes WHERE item_id = ?');
    $qv = $db->prepare('SELECT 1 FROM like_votes WHERE item_id = ? AND voter = ?');
    foreach ($items as $item) {
        $q->execute([$item]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        $qv->execute([$item, $voter]);
        $out[$item] = [
            'count' => $row ? (int)$row['cnt'] : 0,
            'liked' => (bool)$qv->fetch(),
        ];
    }
    ugly_json($out);
}

if ($method === 'POST') {
    $in = json_decode(file_get_contents('php://input'), true);
    $item = trim($in['item'] ?? '');
    if ($item === '' || strlen($item) > 80) ugly_json(['error' => 'item non valido'], 400);
    $voter = ugly_voter();
    $db->beginTransaction();
    $qv = $db->prepare('SELECT 1 FROM like_votes WHERE item_id = ? AND voter = ?');
    $qv->execute([$item, $voter]);
    $already = (bool)$qv->fetch();
    if ($already) {
        $db->prepare('DELETE FROM like_votes WHERE item_id = ? AND voter = ?')->execute([$item, $voter]);
        $db->prepare('UPDATE likes SET cnt = MAX(cnt - 1, 0) WHERE item_id = ?')->execute([$item]);
        $liked = false;
    } else {
        $db->prepare('INSERT INTO like_votes (item_id, voter, ts) VALUES (?, ?, ?)')->execute([$item, $voter, time()]);
        $db->prepare('INSERT INTO likes (item_id, cnt) VALUES (?, 1) ON CONFLICT(item_id) DO UPDATE SET cnt = cnt + 1')->execute([$item]);
        $liked = true;
    }
    $db->commit();
    $q = $db->prepare('SELECT cnt FROM likes WHERE item_id = ?');
    $q->execute([$item]);
    $row = $q->fetch(PDO::FETCH_ASSOC);
    ugly_json(['item' => $item, 'count' => $row ? (int)$row['cnt'] : 0, 'liked' => $liked]);
}

ugly_json(['error' => 'metodo non consentito'], 405);
