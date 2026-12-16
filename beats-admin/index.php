<?php
// Panel de beats de FICHAJE: subir, ocultar, marcar vendido y eliminar beats.
declare(strict_types=1);
require __DIR__ . '/../api/_lib.php';
require __DIR__ . '/auth.php';

start_session();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sesión vencida. Recarga la página.'); }
}
function password_hash_current(): string { return load_config()['password_hash'] ?? INITIAL_PASSWORD_HASH; }
function flash(string $m, string $type = 'ok'): void { $_SESSION['flash'] = [$m, $type]; }
function go(): never { header('Location: ./'); exit; }

$ip = $_SERVER['REMOTE_ADDR'] ?? '0';
$lockFile = storage_dir() . '/login-attempts.json';
$attempts = is_file($lockFile) ? (json_decode((string)file_get_contents($lockFile), true) ?: []) : [];
$now = time();
$attempts = array_filter($attempts, fn($a) => $now - $a['t'] < 900);
$ipKey = hash('sha256', $ip);
$fails = $attempts[$ipKey]['n'] ?? 0;

$action = $_POST['action'] ?? '';

// ---- login / logout
if ($action === 'login') {
    check_csrf();
    if ($fails >= 5) { flash('Demasiados intentos. Espera 15 minutos.', 'err'); go(); }
    if (password_verify((string)($_POST['password'] ?? ''), password_hash_current())) {
        session_regenerate_id(true);
        $_SESSION['fichaje_admin'] = true;
        unset($attempts[$ipKey]);
        file_put_contents($lockFile, json_encode($attempts), LOCK_EX);
        go();
    }
    $attempts[$ipKey] = ['n' => $fails + 1, 't' => $now];
    file_put_contents($lockFile, json_encode($attempts), LOCK_EX);
    usleep(600000);
    flash('Contraseña incorrecta.', 'err'); go();
}
if ($action === 'logout') { check_csrf(); $_SESSION = []; session_destroy(); header('Location: ./'); exit; }

$admin = !empty($_SESSION['fichaje_admin']);

// ---- acciones de administrador
if ($admin && $action !== '') {
    check_csrf();
    $beats = load_beats();
    $id = (string)($_POST['id'] ?? '');
    $idx = null;
    foreach ($beats as $i => $b) if ($b['id'] === $id) $idx = $i;

    if ($action === 'upload') {
        $title = trim((string)($_POST['title'] ?? ''));
        $bpm = (int)($_POST['bpm'] ?? 0);
        $key = trim((string)($_POST['key'] ?? ''));
        $tags = array_slice(array_values(array_filter(array_map(fn($t) => mb_substr(trim($t), 0, 24), explode(',', (string)($_POST['tags'] ?? ''))))), 0, 6);
        $a = $_FILES['audio'] ?? null;
        if ($title === '' || mb_strlen($title) > 80) { flash('Escribe un nombre de hasta 80 caracteres.', 'err'); go(); }
        if (!$a || $a['error'] !== UPLOAD_ERR_OK) { flash('No llegó el MP3. Revisa que pese menos de 20 MB.', 'err'); go(); }
        if ($a['size'] > MAX_AUDIO) { flash('El MP3 pesa más de 20 MB.', 'err'); go(); }
        $head = (string)file_get_contents($a['tmp_name'], false, null, 0, 3);
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($a['tmp_name']);
        $isMp3 = str_starts_with($head, 'ID3') || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
        if (strtolower(pathinfo($a['name'], PATHINFO_EXTENSION)) !== 'mp3' || !$isMp3 || !in_array($mime, ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg', 'application/octet-stream'], true)) {
            flash('El archivo debe ser un MP3.', 'err'); go();
        }
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $title) ?: 'beat')), '-') ?: 'beat';
        $bid = substr($slug, 0, 40) . '-' . bin2hex(random_bytes(3));
        $audioName = $bid . '.mp3';
        if (!move_uploaded_file($a['tmp_name'], storage_dir() . '/audio/' . $audioName)) { flash('No se pudo guardar el MP3.', 'err'); go(); }
        $coverName = null;
        $c = $_FILES['cover'] ?? null;
        if ($c && $c['error'] === UPLOAD_ERR_OK) {
            $info = @getimagesize($c['tmp_name']);
            $ext = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
            if ($c['size'] <= MAX_COVER && $ext) {
                $coverName = $bid . '.' . $ext;
                move_uploaded_file($c['tmp_name'], storage_dir() . '/covers/' . $coverName);
            } else { flash('Beat subido, pero la portada no es JPG/PNG/WebP de hasta 4 MB.', 'err'); }
        }
        array_unshift($beats, ['id' => $bid, 'title' => $title, 'bpm' => $bpm > 0 && $bpm < 400 ? $bpm : null, 'key' => mb_substr($key, 0, 16),
            'tags' => $tags, 'audio' => $audioName, 'cover' => $coverName, 'visible' => true, 'status' => 'disponible', 'created' => date('Y-m-d')]);
        save_beats($beats);
        if (empty($_SESSION['flash'])) flash('Beat "' . $title . '" publicado.');
        go();
    }
    if ($idx !== null && $action === 'toggle') { $beats[$idx]['visible'] = empty($beats[$idx]['visible']); save_beats($beats); flash($beats[$idx]['visible'] ? 'Beat visible en la web.' : 'Beat oculto.'); go(); }
    if ($idx !== null && $action === 'sold') { $beats[$idx]['status'] = ($beats[$idx]['status'] ?? '') === 'vendido' ? 'disponible' : 'vendido'; save_beats($beats); flash('Estado actualizado.'); go(); }
    if ($idx !== null && in_array($action, ['up', 'down'], true)) {
        $j = $action === 'up' ? $idx - 1 : $idx + 1;
        if (isset($beats[$j])) { [$beats[$idx], $beats[$j]] = [$beats[$j], $beats[$idx]]; save_beats($beats); }
        go();
    }
    if ($idx !== null && $action === 'delete') {
        $b = $beats[$idx];
        @unlink(storage_dir() . '/audio/' . basename($b['audio']));
        if (!empty($b['cover'])) @unlink(storage_dir() . '/covers/' . basename($b['cover']));
        array_splice($beats, $idx, 1);
        save_beats($beats);
        flash('Beat "' . $b['title'] . '" eliminado.'); go();
    }
    if ($action === 'password') {
        $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? '');
        if (!password_verify($cur, password_hash_current())) { flash('La contraseña actual no coincide.', 'err'); go(); }
        if (mb_strlen($new) < 10) { flash('La nueva contraseña debe tener al menos 10 caracteres.', 'err'); go(); }
        $cfg = load_config(); $cfg['password_hash'] = password_hash($new, PASSWORD_DEFAULT); save_config($cfg);
        flash('Contraseña cambiada.'); go();
    }
    go();
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$beats = $admin ? load_beats() : [];
$maxUp = ini_get('upload_max_filesize');
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Panel de beats — FICHAJE</title>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@900&family=Archivo:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0c0b0a;--bg2:#171412;--ink:#ece6dc;--mute:#a59d92;--line:#2b2723;--y:#e9b949;--r:#c0392b}
*{box-sizing:border-box;min-width:0}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 Archivo,system-ui,sans-serif}
.w{max-width:880px;margin:0 auto;padding:24px 18px 60px}h1,h2{font-family:'Big Shoulders Display',Impact,sans-serif;text-transform:uppercase;margin:0;line-height:1}
h1{font-size:44px}h2{font-size:28px;margin:36px 0 14px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.card{background:var(--bg2);border:1px solid var(--line);padding:18px}label{display:flex;flex-direction:column;gap:6px;font-size:14px;color:var(--mute)}
input,select{font:16px Archivo,sans-serif;background:var(--bg);color:var(--ink);border:1px solid var(--line);padding:12px;min-height:46px}
.g{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}.full{grid-column:1/-1}
button,.btn{font:600 15px Archivo,sans-serif;min-height:44px;padding:0 16px;border:1px solid var(--ink);background:var(--ink);color:var(--bg);cursor:pointer;text-decoration:none;display:inline-flex;align-items:center}
button.y{background:var(--y);border-color:var(--y);color:#120f0c}button.g2{background:none;color:var(--ink);border-color:var(--line)}button.d{background:none;color:#ff8a80;border-color:#5a2a26}
.msg{padding:12px 14px;margin:16px 0;border-left:4px solid var(--y);background:#1f1b16}.msg.err{border-color:var(--r)}
.beat{display:grid;grid-template-columns:64px minmax(0,1fr);gap:14px;padding:14px 0;border-bottom:1px solid var(--line)}
.beat img,.ph{width:64px;height:64px;object-fit:cover;background:#2a2119}.beat b{font-size:17px}.meta{color:var(--mute);font-size:14px}
.acts{display:flex;flex-wrap:wrap;gap:8px;margin-top:10px}.acts form{margin:0}audio{width:100%;margin-top:8px;height:36px}
.tag{display:inline-block;font-size:12px;padding:2px 8px;border:1px solid var(--line);margin-right:4px}.off{opacity:.55}.sold{color:var(--y);font-weight:600}
.hint{font-size:13px;color:var(--mute);margin:6px 0 0}
</style></head><body><div class="w">
<div class="top"><h1>Beats · FICHAJE</h1>
<?php if ($admin): ?><div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn" href="stash.php" style="background:var(--y);border-color:var(--y);color:#120f0c">Stash Kit (códigos)</a><a class="btn" href="/#beats" target="_blank" style="background:none;color:var(--ink)">Ver en la web</a>
<form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><button class="g2" name="action" value="logout">Salir</button></form></div><?php endif; ?></div>
<?php if ($flash): ?><div class="msg <?= $flash[1] === 'err' ? 'err' : '' ?>"><?= h($flash[0]) ?></div><?php endif; ?>

<?php if (!$admin): ?>
<form method="post" class="card" style="max-width:420px;margin-top:28px">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Contraseña<input type="password" name="password" required autocomplete="current-password" autofocus></label>
  <p><button class="y" name="action" value="login">Entrar</button></p>
</form>
<?php else: ?>

<h2>Subir beat</h2>
<form method="post" enctype="multipart/form-data" class="card g">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label class="full">Nombre del beat<input name="title" required maxlength="80" placeholder="Ej.: Villa Crespo Nights"></label>
  <label>BPM<input name="bpm" type="number" min="40" max="300" inputmode="numeric"></label>
  <label>Tono<input name="key" maxlength="16" placeholder="Ej.: Am"></label>
  <label class="full">Estilo / etiquetas (separadas por coma)<input name="tags" maxlength="160" placeholder="trap, oscuro, drill"></label>
  <label class="full">Preview MP3 (máx. 20 MB)<input type="file" name="audio" accept=".mp3,audio/mpeg" required></label>
  <label class="full">Portada (opcional, JPG/PNG/WebP, máx. 4 MB)<input type="file" name="cover" accept="image/jpeg,image/png,image/webp"></label>
  <div class="full"><button class="y" name="action" value="upload">Publicar beat</button>
  <p class="hint">Sube solo un preview con tu tag de voz, nunca el archivo final: cualquiera que escuche en la web podría grabarlo. Límite del servidor: <?= h($maxUp) ?>.</p></div>
</form>

<h2>Tus beats (<?= count($beats) ?>)</h2>
<div class="card">
<?php if (!$beats): ?><p class="meta">Todavía no hay beats. Sube el primero arriba.</p><?php endif; ?>
<?php foreach ($beats as $b): $vis = !empty($b['visible']); $pb = public_beat($b); ?>
  <div class="beat <?= $vis ? '' : 'off' ?>">
    <?php if ($pb['cover']): ?><img src="<?= h($pb['cover']) ?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
    <div>
      <b><?= h($b['title']) ?></b> <?php if (($b['status'] ?? '') === 'vendido'): ?><span class="sold">· Vendido</span><?php endif; ?><?php if (!$vis): ?><span class="meta"> · Oculto</span><?php endif; ?>
      <div class="meta"><?= $b['bpm'] ? h((string)$b['bpm']) . ' BPM · ' : '' ?><?= h($b['key'] ?? '') ?> · subido <?= h($b['created'] ?? '') ?></div>
      <div><?php foreach ($b['tags'] ?? [] as $t): ?><span class="tag"><?= h($t) ?></span><?php endforeach; ?></div>
      <audio controls preload="none" src="<?= h($pb['audio']) ?>"></audio>
      <div class="acts">
        <?php foreach ([['toggle', $vis ? 'Ocultar' : 'Mostrar', 'g2'], ['sold', ($b['status'] ?? '') === 'vendido' ? 'Marcar disponible' : 'Marcar vendido', 'g2'], ['up', '↑', 'g2'], ['down', '↓', 'g2']] as [$a, $l, $cl]): ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="id" value="<?= h($b['id']) ?>"><button class="<?= $cl ?>" name="action" value="<?= $a ?>" aria-label="<?= h($l) ?>"><?= h($l) ?></button></form>
        <?php endforeach; ?>
        <form method="post" onsubmit="return confirm('¿Eliminar «<?= h(addslashes($b['title'])) ?>» para siempre? No se puede deshacer.')"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="id" value="<?= h($b['id']) ?>"><button class="d" name="action" value="delete">Eliminar</button></form>
      </div>
    </div>
  </div>
<?php endforeach; ?>
</div>

<h2>Cambiar contraseña</h2>
<form method="post" class="card g">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Actual<input type="password" name="current" required autocomplete="current-password"></label>
  <label>Nueva (mín. 10 caracteres)<input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
  <div class="full"><button class="g2" name="action" value="password">Cambiar</button></div>
</form>
<?php endif; ?>
</div></body></html>
