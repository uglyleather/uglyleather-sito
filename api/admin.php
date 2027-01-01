<?php
require __DIR__ . '/db.php';
session_start();
$db = ugly_db();

function setting(PDO $db, string $k) {
    $s = $db->prepare('SELECT v FROM settings WHERE k = ?');
    $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? null : $v;
}
function set_setting(PDO $db, string $k, string $v): void {
    $db->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
       ->execute([$k, $v]);
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$adminHash = setting($db, 'admin_hash');
$msg = '';

// Prima configurazione: crea la password di amministrazione
if ($adminHash === null) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'setup') {
        $p1 = $_POST['password'] ?? '';
        $p2 = $_POST['password2'] ?? '';
        if (strlen($p1) < 10) $msg = 'La password deve avere almeno 10 caratteri.';
        elseif ($p1 !== $p2) $msg = 'Le due password non coincidono.';
        else {
            set_setting($db, 'admin_hash', password_hash($p1, PASSWORD_DEFAULT));
            $_SESSION['ugly_admin'] = true;
            header('Location: admin.php'); exit;
        }
    }
    ?><!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UGLY — Area recensioni · Configurazione</title>
    <style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;display:flex;justify-content:center;padding:40px 16px}main{max-width:420px;width:100%}input,button{width:100%;padding:12px;margin:8px 0;font-size:16px}button{background:#d40000;color:#fff;border:0;cursor:pointer}.err{color:#ff8080}</style></head>
    <body><main><h1>UGLY — Area recensioni</h1>
    <p>Prima configurazione: scegli la password per entrare nell'area dove approvi e rispondi alle recensioni.</p>
    <?php if ($msg) echo '<p class="err">' . h($msg) . '</p>'; ?>
    <form method="post"><input type="hidden" name="action" value="setup">
    <input type="password" name="password" placeholder="Nuova password (min. 10 caratteri)" required>
    <input type="password" name="password2" placeholder="Ripeti la password" required>
    <button type="submit">Crea la password ed entra</button></form>
    </main></body></html><?php
    exit;
}

// Login
if (empty($_SESSION['ugly_admin'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
        if (password_verify($_POST['password'] ?? '', $adminHash)) {
            $_SESSION['ugly_admin'] = true;
            header('Location: admin.php'); exit;
        }
        $msg = 'Password errata.';
    }
    ?><!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UGLY — Area recensioni · Accesso</title>
    <style>body{font-family:system-ui,sans-serif;background:#111;color:#eee;display:flex;justify-content:center;padding:40px 16px}main{max-width:420px;width:100%}input,button{width:100%;padding:12px;margin:8px 0;font-size:16px}button{background:#d40000;color:#fff;border:0;cursor:pointer}.err{color:#ff8080}</style></head>
    <body><main><h1>UGLY — Area recensioni</h1>
    <?php if ($msg) echo '<p class="err">' . h($msg) . '</p>'; ?>
    <form method="post"><input type="hidden" name="action" value="login">
    <input type="password" name="password" placeholder="Password" required>
    <button type="submit">Entra</button></form>
    </main></body></html><?php
    exit;
}

// Azioni di moderazione
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';
    if ($act === 'approve' && $id) {
        $db->prepare('UPDATE reviews SET approved = 1 WHERE id = ?')->execute([$id]);
    } elseif ($act === 'delete' && $id) {
        $db->prepare('DELETE FROM reviews WHERE id = ?')->execute([$id]);
    } elseif ($act === 'reply' && $id) {
        $reply = trim($_POST['reply'] ?? '');
        if ($reply !== '' && mb_strlen($reply) <= 1000) {
            $db->prepare('UPDATE reviews SET reply = ?, replied_at = ? WHERE id = ?')->execute([$reply, time(), $id]);
        }
    } elseif ($act === 'logout') {
        session_destroy();
        header('Location: admin.php'); exit;
    }
    header('Location: admin.php'); exit;
}

$pending = $db->query('SELECT * FROM reviews WHERE approved = 0 ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC);
$approved = $db->query('SELECT * FROM reviews WHERE approved = 1 ORDER BY created_at DESC')->fetchAll(PDO::FETCH_ASSOC);
$likeRows = $db->query('SELECT item_id, cnt FROM likes ORDER BY cnt DESC')->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>UGLY — Area recensioni</title>
<style>
body{font-family:system-ui,sans-serif;background:#111;color:#eee;margin:0;padding:24px 16px}
main{max-width:760px;margin:0 auto}h1{font-size:22px}h2{margin-top:36px;font-size:18px}
.card{background:#1c1c1c;border:1px solid #333;border-radius:10px;padding:14px;margin:12px 0}
.stars{color:#e8b13a;letter-spacing:2px}.meta{color:#999;font-size:13px}
textarea{width:100%;min-height:60px;background:#111;color:#eee;border:1px solid #444;border-radius:6px;padding:8px}
button{background:#d40000;color:#fff;border:0;border-radius:6px;padding:8px 14px;cursor:pointer;margin:6px 6px 0 0}
button.ghost{background:#333}.reply{background:#181818;border-left:3px solid #d40000;padding:8px 12px;margin-top:10px}
form.inline{display:inline}
</style></head><body><main>
<h1>UGLY — Recensioni e like</h1>
<form method="post" class="inline"><input type="hidden" name="action" value="logout"><button class="ghost" type="submit">Esci</button></form>

<h2>Da approvare (<?= count($pending) ?>)</h2>
<?php if (!$pending) echo '<p>Nessuna recensione in attesa.</p>'; ?>
<?php foreach ($pending as $r): ?>
<div class="card">
  <div class="stars"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></div>
  <p><?= h($r['body']) ?></p>
  <p class="meta"><?= h($r['name']) ?> · <?= date('d/m/Y H:i', (int)$r['created_at']) ?></p>
  <form method="post" class="inline"><input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button type="submit">Approva e pubblica</button></form>
  <form method="post" class="inline"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="ghost" type="submit">Elimina</button></form>
</div>
<?php endforeach; ?>

<h2>Pubblicate (<?= count($approved) ?>)</h2>
<?php if (!$approved) echo '<p>Ancora nessuna recensione pubblicata.</p>'; ?>
<?php foreach ($approved as $r): ?>
<div class="card">
  <div class="stars"><?= str_repeat('★', (int)$r['rating']) . str_repeat('☆', 5 - (int)$r['rating']) ?></div>
  <p><?= h($r['body']) ?></p>
  <p class="meta"><?= h($r['name']) ?> · <?= date('d/m/Y', (int)$r['created_at']) ?></p>
  <?php if ($r['reply']): ?>
  <div class="reply"><strong>UGLY:</strong> <?= h($r['reply']) ?></div>
  <?php endif; ?>
  <form method="post">
    <input type="hidden" name="action" value="reply"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <textarea name="reply" placeholder="Scrivi o aggiorna la risposta di UGLY"><?= h($r['reply'] ?? '') ?></textarea>
    <button type="submit">Salva la risposta</button>
  </form>
  <form method="post" class="inline"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="ghost" type="submit">Elimina</button></form>
</div>
<?php endforeach; ?>

<h2>Like</h2>
<?php if (!$likeRows) echo '<p>Ancora nessun like.</p>'; ?>
<?php foreach ($likeRows as $l): ?>
<p><?= h($l['item_id']) ?> — <strong><?= (int)$l['cnt'] ?></strong> like</p>
<?php endforeach; ?>
</main></body></html>
