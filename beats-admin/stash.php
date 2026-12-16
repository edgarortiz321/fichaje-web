<?php
// Panel de la promo FCHJ STASH KIT: subir el kit, generar y entregar códigos, ver canjes. Usa el mismo login del panel de beats.
declare(strict_types=1);
require __DIR__ . '/../api/_stash.php';

start_session();
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
if (empty($_SESSION['fichaje_admin'])) { header('Location: ./'); exit; }

function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Sesión vencida. Recarga la página.'); }
}
function flash(string $m, string $type = 'ok'): void { $_SESSION['flash'] = [$m, $type]; }
function go(): never { header('Location: stash.php'); exit; }
function ini_bytes(string $v): int {
    $v = trim($v); $n = (int)$v; $u = strtolower(substr($v, -1));
    return $u === 'g' ? $n << 30 : ($u === 'm' ? $n << 20 : ($u === 'k' ? $n << 10 : $n));
}
function mb(int $b): string { return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, round($b / 1024)) . ' KB'; }

$site = 'https://' . preg_replace('/[^a-z0-9.:-]/i', '', $_SERVER['HTTP_HOST'] ?? 'fchj.studio');
$chunk = max(262144, min(4 << 20, (int)(min(ini_bytes((string)ini_get('upload_max_filesize')), ini_bytes((string)ini_get('post_max_size'))) * 0.8)));
$action = $_POST['action'] ?? '';

// ---- subida del kit por partes (JSON): esquiva el límite de tamaño de subida de PHP
if ($action === 'chunk') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('{"error":"Sesión vencida. Recarga la página."}'); }
    $uid = (string)($_POST['uid'] ?? ''); $off = (int)($_POST['offset'] ?? -1); $total = (int)($_POST['total'] ?? 0);
    $name = basename((string)($_POST['name'] ?? 'kit.zip'));
    $f = $_FILES['chunk'] ?? null;
    if (!preg_match('/^[a-f0-9]{16}$/', $uid) || $off < 0 || $total <= 0 || !$f || $f['error'] !== UPLOAD_ERR_OK) { http_response_code(400); exit('{"error":"No llegó la parte del archivo."}'); }
    if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'zip') { http_response_code(400); exit('{"error":"El kit debe ser un archivo .zip."}'); }
    $part = stash_dir() . "/up-$uid.part";
    $have = is_file($part) ? filesize($part) : 0;
    if ($off !== $have) { http_response_code(409); exit(json_encode(['error' => 'desfase', 'have' => $have])); }
    if ($off === 0) {
        $head = (string)file_get_contents($f['tmp_name'], false, null, 0, 4);
        if ($head !== "PK\x03\x04") { http_response_code(400); exit('{"error":"El archivo no es un ZIP válido."}'); }
        foreach (glob(stash_dir() . '/up-*.part') ?: [] as $old) if ($old !== $part) @unlink($old);
    }
    file_put_contents($part, file_get_contents($f['tmp_name']), FILE_APPEND | LOCK_EX);
    clearstatcache();
    $have = filesize($part);
    if ($have > $total) { @unlink($part); http_response_code(400); exit('{"error":"El archivo llegó con un tamaño distinto. Vuelve a intentarlo."}'); }
    if ($have === $total) {
        rename($part, stash_dir() . '/kit.zip');
        file_put_contents(stash_dir() . '/kit.json', json_encode(['name' => $name, 'uploaded' => date('Y-m-d H:i')], JSON_UNESCAPED_UNICODE));
        exit(json_encode(['done' => true]));
    }
    exit(json_encode(['have' => $have]));
}

// ---- exportar CSV
if (($_GET['csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="codigos-stash-kit-' . date('Y-m-d') . '.csv"');
    $o = fopen('php://output', 'w');
    fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['codigo', 'estado', 'para', 'entregado', 'canjeado', 'descargas', 'enlace']);
    foreach (stash_load()['codes'] as $code => $c) {
        fputcsv($o, [$code, $c['s'], $c['to'] ?? '', $c['given'] ?? '', $c['used'] ?? '', $c['dl'] ?? 0, "$site/?codigo=$code#stash"]);
    }
    exit;
}

if ($action !== '') {
    check_csrf();
    if ($action === 'toggle') {
        $on = stash_tx(function (array &$d) { $d['active'] = !$d['active']; return $d['active']; });
        flash($on ? 'Promo activada: la sección ya se ve en la web.' : 'Promo pausada: la sección se ocultó y nadie puede canjear.');
    }
    if ($action === 'generate') {
        $n = max(1, min(1000, (int)($_POST['n'] ?? 0)));
        stash_tx(function (array &$d) use ($n) {
            for ($i = 0; $i < $n; $i++) $d['codes'][stash_new_code($d['codes'])] = ['s' => 'disponible', 'created' => date('Y-m-d')];
        });
        flash("Se generaron $n códigos nuevos.");
    }
    if ($action === 'give') {
        $to = mb_substr(trim((string)($_POST['to'] ?? '')), 0, 60);
        $code = stash_tx(function (array &$d) use ($to) {
            foreach ($d['codes'] as $k => &$c) if ($c['s'] === 'disponible') { $c['s'] = 'entregado'; $c['to'] = $to; $c['given'] = date('Y-m-d H:i'); return $k; }
            return null;
        });
        if ($code) $_SESSION['given'] = [$code, $to]; else flash('No quedan códigos disponibles. Genera más abajo.', 'err');
    }
    if ($action === 'release') {
        $code = (string)($_POST['code'] ?? '');
        stash_tx(function (array &$d) use ($code) {
            if (($d['codes'][$code]['s'] ?? '') !== 'canjeado') return;
            $c = &$d['codes'][$code];
            $c['s'] = 'entregado'; $c['released'] = date('Y-m-d H:i'); unset($c['tok'], $c['exp'], $c['used'], $c['dl']);
        });
        flash("Código $code liberado: la persona puede canjearlo otra vez.");
    }
    if (in_array($action, ['void', 'restore'], true)) {
        $code = (string)($_POST['code'] ?? '');
        stash_tx(function (array &$d) use ($code, $action) {
            if (!isset($d['codes'][$code])) return;
            $c = &$d['codes'][$code];
            if ($action === 'void') { $c['prev'] = $c['s']; $c['s'] = 'anulado'; unset($c['tok']); }
            else { $c['s'] = ($c['prev'] ?? 'disponible') === 'canjeado' ? 'canjeado' : ($c['prev'] ?? 'disponible'); }
        });
        flash($action === 'void' ? "Código $code anulado." : "Código $code reactivado.");
    }
    if ($action === 'delete_kit') {
        @unlink(stash_dir() . '/kit.zip'); @unlink(stash_dir() . '/kit.json');
        flash('Kit eliminado del servidor. La sección se ocultó hasta que subas otro.');
    }
    go();
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$given = $_SESSION['given'] ?? null; unset($_SESSION['given']);
$d = stash_load();
$kit = stash_kit();
$count = ['disponible' => 0, 'entregado' => 0, 'canjeado' => 0, 'anulado' => 0];
$downloads = 0;
foreach ($d['codes'] as $c) { $count[$c['s']] = ($count[$c['s']] ?? 0) + 1; $downloads += $c['dl'] ?? 0; }
$dm = fn(string $code) => "¡Gracias por participar! 🔥 Tu código para el FCHJ STASH KIT VOL.1 es: $code\n\nDescárgalo aquí: $site/?codigo=$code#stash\n\nEs de un solo uso, no lo compartas.";
?><!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>FCHJ STASH KIT — Panel</title>
<link href="https://fonts.googleapis.com/css2?family=Big+Shoulders+Display:wght@900&family=Archivo:wght@400;600&display=swap" rel="stylesheet">
<style>
:root{--bg:#0c0b0a;--bg2:#171412;--ink:#ece6dc;--mute:#a59d92;--line:#2b2723;--y:#e9b949;--r:#c0392b}
*{box-sizing:border-box;min-width:0}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 Archivo,system-ui,sans-serif}
.w{max-width:920px;margin:0 auto;padding:24px 18px 60px}h1,h2{font-family:'Big Shoulders Display',Impact,sans-serif;text-transform:uppercase;margin:0;line-height:1}
h1{font-size:44px}h2{font-size:28px;margin:36px 0 14px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
.card{background:var(--bg2);border:1px solid var(--line);padding:18px}label{display:flex;flex-direction:column;gap:6px;font-size:14px;color:var(--mute)}
input,select,textarea{font:16px Archivo,sans-serif;background:var(--bg);color:var(--ink);border:1px solid var(--line);padding:12px;min-height:46px}
button,.btn{font:600 15px Archivo,sans-serif;min-height:44px;padding:0 16px;border:1px solid var(--ink);background:var(--ink);color:var(--bg);cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:8px}
button.y,.btn.y{background:var(--y);border-color:var(--y);color:#120f0c}button.g2,.btn.g2{background:none;color:var(--ink);border-color:var(--line)}button.d{background:none;color:#ff8a80;border-color:#5a2a26}
.msg{padding:12px 14px;margin:16px 0;border-left:4px solid var(--y);background:#1f1b16}.msg.err{border-color:var(--r)}
.row{display:flex;flex-wrap:wrap;gap:10px;align-items:end}.row label{flex:1 1 200px}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;margin-top:20px}
.stats div{background:var(--bg2);border:1px solid var(--line);padding:14px}.stats b{display:block;font:900 34px/1 'Big Shoulders Display',Impact,sans-serif}.stats span{color:var(--mute);font-size:13px}
.pill{display:inline-block;font-size:12px;font-weight:600;padding:2px 8px;border:1px solid var(--line)}
.s-disponible{color:var(--mute)}.s-entregado{color:#8fc1ff;border-color:#2c4a6b}.s-canjeado{color:var(--y);border-color:#6b5420}.s-anulado{color:#ff8a80;border-color:#5a2a26}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:9px 8px;border-bottom:1px solid var(--line);vertical-align:middle}th{color:var(--mute);font-weight:600}
td code{font:600 15px ui-monospace,Menlo,monospace;letter-spacing:.04em}td form{margin:0}td button{min-height:34px;padding:0 10px;font-size:13px}
.given{border:2px solid var(--y);padding:18px;margin:16px 0;background:#1f1b16}.given code{font:700 28px ui-monospace,Menlo,monospace;color:var(--y);letter-spacing:.05em}
.given textarea{width:100%;min-height:120px;margin:12px 0}
.bar{height:10px;background:#ffffff14;margin-top:12px}.bar i{display:block;height:100%;width:0;background:var(--y);transition:width .2s}
.hint{font-size:13px;color:var(--mute);margin:8px 0 0}.on{color:#7ee2a8;font-weight:600}.offc{color:#ff8a80;font-weight:600}
.scroll{overflow-x:auto}
</style></head><body><div class="w">
<div class="top"><h1>FCHJ Stash Kit</h1>
<div style="display:flex;gap:8px;flex-wrap:wrap"><a class="btn g2" href="./">← Beats</a><a class="btn g2" href="/?stash=1#stash" target="_blank">Probar la sección</a></div></div>
<?php if ($flash): ?><div class="msg <?= $flash[1] === 'err' ? 'err' : '' ?>"><?= h($flash[0]) ?></div><?php endif; ?>

<div class="stats">
  <div><b><?= $count['disponible'] ?></b><span>Disponibles</span></div>
  <div><b><?= $count['entregado'] ?></b><span>Entregados</span></div>
  <div><b><?= $count['canjeado'] ?></b><span>Canjeados</span></div>
  <div><b><?= $downloads ?></b><span>Descargas</span></div>
</div>

<?php if ($given): ?>
<div class="given">
  <p style="margin:0 0 4px;color:var(--mute)">Código entregado<?= $given[1] !== '' ? ' a ' . h($given[1]) : '' ?>:</p>
  <code id="gc"><?= h($given[0]) ?></code>
  <textarea id="gm" readonly><?= h($dm($given[0])) ?></textarea>
  <div class="row"><button class="y" type="button" data-copy="gm">Copiar mensaje para el DM</button><button class="g2" type="button" data-copy="gc">Copiar solo el código</button></div>
  <p class="hint">El enlace ya lleva el código: la persona solo toca el enlace y presiona Descargar.</p>
</div>
<?php endif; ?>

<h2>1 · Entregar un código</h2>
<form method="post" class="card row">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Para (usuario de Instagram, opcional)<input name="to" maxlength="60" placeholder="@usuario" autocomplete="off"></label>
  <button class="y" name="action" value="give" <?= $count['disponible'] ? '' : 'disabled' ?>>Dar el siguiente código</button>
</form>
<p class="hint">Toma el siguiente código libre, lo marca como entregado y te deja el mensaje listo para pegar en el DM.</p>

<h2>2 · Estado de la promo</h2>
<div class="card">
  <p style="margin-top:0">Kit: <?php if ($kit): ?><b><?= h($kit['name'] ?? 'kit.zip') ?></b> · <?= mb((int)$kit['size']) ?> · subido <?= h($kit['uploaded'] ?? '') ?><?php else: ?><span class="offc">todavía no subido</span><?php endif; ?></p>
  <p>Sección en la web: <?php if ($d['active'] && $kit): ?><span class="on">visible, se puede canjear</span><?php elseif ($d['active']): ?><span class="offc">activada, pero oculta hasta que subas el kit</span><?php else: ?><span class="offc">oculta (promo pausada)</span><?php endif; ?></p>
  <form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <button class="<?= $d['active'] ? 'g2' : 'y' ?>" name="action" value="toggle"><?= $d['active'] ? 'Pausar promo' : 'Activar promo' ?></button></form>
  <p class="hint">Mientras está pausada, solo tú (con la sesión abierta) puedes probar el canje desde “Probar la sección”. Cada código se canjea una sola vez. Al canjearlo, la persona recibe un enlace que dura <?= STASH_LINK_HOURS ?> h y admite <?= STASH_MAX_DOWNLOADS ?> intentos por si la descarga se corta. Si alguien te escribe porque no pudo descargar, usa “Liberar” en su código.</p>
</div>

<h2>3 · Archivo del kit</h2>
<div class="card">
  <label>Archivo .zip del drumkit<input type="file" id="kitfile" accept=".zip,application/zip"></label>
  <div class="row" style="margin-top:12px"><button class="y" type="button" id="kitup"><?= $kit ? 'Reemplazar kit' : 'Subir kit' ?></button><span id="kitst" class="hint" style="margin:0"></span></div>
  <div class="bar" hidden id="kitbar"><i></i></div>
  <p class="hint">Se sube por partes de <?= mb($chunk) ?>, así que sirve para archivos grandes. No cierres la pestaña hasta que diga “Listo”. El nombre del archivo es el que verán al descargar (ej.: FCHJ STASH KIT VOL.1.zip).</p>
  <?php if ($kit): ?><form method="post" onsubmit="return confirm('¿Eliminar el kit del servidor? Nadie podrá descargarlo hasta que subas otro.')" style="margin-top:12px"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><button class="d" name="action" value="delete_kit">Eliminar kit</button></form><?php endif; ?>
</div>

<h2>4 · Códigos (<?= count($d['codes']) ?>)</h2>
<form method="post" class="card row">
  <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
  <label>Cuántos generar<input name="n" type="number" min="1" max="1000" value="50" inputmode="numeric"></label>
  <button class="g2" name="action" value="generate">Generar códigos</button>
  <a class="btn g2" href="?csv=1">Descargar lista (CSV)</a>
</form>
<?php if ($d['codes']): ?>
<div class="row" style="margin:14px 0">
  <label>Buscar<input id="q" type="search" placeholder="Código o @usuario"></label>
  <label>Estado<select id="fs"><option value="">Todos</option><option>disponible</option><option>entregado</option><option>canjeado</option><option>anulado</option></select></label>
</div>
<div class="card scroll"><table id="tb"><thead><tr><th>Código</th><th>Estado</th><th>Para</th><th>Entregado</th><th>Canjeado</th><th>Desc.</th><th></th></tr></thead><tbody>
<?php foreach (array_reverse($d['codes'], true) as $code => $c): ?>
<tr data-s="<?= h($c['s']) ?>"><td><code><?= h($code) ?></code></td><td><span class="pill s-<?= h($c['s']) ?>"><?= h($c['s']) ?></span></td>
<td><?= h($c['to'] ?? '') ?></td><td><?= h($c['given'] ?? '') ?></td><td><?= h($c['used'] ?? '') ?></td><td><?= (int)($c['dl'] ?? 0) ?></td>
<td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="code" value="<?= h($code) ?>">
<?php if ($c['s'] === 'canjeado'): ?><button class="g2" name="action" value="release" title="Permite canjearlo otra vez (si la descarga le falló)">Liberar</button> <?php endif; ?><?php if ($c['s'] === 'anulado'): ?><button class="g2" name="action" value="restore">Reactivar</button><?php else: ?><button class="d" name="action" value="void">Anular</button><?php endif; ?></form></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div>
<script>
document.querySelectorAll('[data-copy]').forEach(b=>b.onclick=async()=>{const el=document.getElementById(b.dataset.copy);const t=el.value??el.textContent;try{await navigator.clipboard.writeText(t)}catch(e){el.select&&el.select();document.execCommand('copy')}const o=b.textContent;b.textContent='¡Copiado!';setTimeout(()=>b.textContent=o,1500)});
const q=document.getElementById('q'),fs=document.getElementById('fs');
function filt(){const v=(q.value||'').toLowerCase(),s=fs.value;document.querySelectorAll('#tb tbody tr').forEach(r=>{r.hidden=!((!s||r.dataset.s===s)&&r.textContent.toLowerCase().includes(v))})}
if(q){q.oninput=filt;fs.onchange=filt}
const CH=<?= $chunk ?>,CSRF=<?= json_encode(csrf()) ?>;
document.getElementById('kitup').onclick=async()=>{
  const f=document.getElementById('kitfile').files[0],st=document.getElementById('kitst'),bar=document.getElementById('kitbar'),btn=document.getElementById('kitup');
  if(!f){st.textContent='Elige primero el archivo .zip.';return}
  if(!/\.zip$/i.test(f.name)){st.textContent='El kit debe ser un archivo .zip.';return}
  const uid=[...crypto.getRandomValues(new Uint8Array(8))].map(x=>x.toString(16).padStart(2,'0')).join('');
  btn.disabled=true;bar.hidden=false;let off=0,tries=0;
  while(off<f.size){
    const fd=new FormData();fd.append('action','chunk');fd.append('csrf',CSRF);fd.append('uid',uid);fd.append('offset',off);fd.append('total',f.size);fd.append('name',f.name);fd.append('chunk',f.slice(off,off+CH),'part');
    let j={};try{const r=await fetch('stash.php',{method:'POST',body:fd});j=await r.json().catch(()=>({error:'Respuesta inesperada del servidor ('+r.status+').'}));}catch(e){j={error:'Se cortó la conexión.'}}
    if(j.done){off=f.size;break}
    if(j.have!==undefined){off=j.have;tries=0}
    else if(++tries>4){st.textContent='No se pudo subir: '+(j.error||'error')+' Vuelve a intentarlo.';btn.disabled=false;return}
    else{st.textContent='Reintentando…';await new Promise(r=>setTimeout(r,1500*tries))}
    bar.firstElementChild.style.width=(off/f.size*100).toFixed(1)+'%';st.textContent=Math.floor(off/f.size*100)+'% · '+(off/1048576).toFixed(1)+' de '+(f.size/1048576).toFixed(1)+' MB';
  }
  bar.firstElementChild.style.width='100%';st.textContent='Listo. Recargando…';setTimeout(()=>location.reload(),800);
};
</script>
</body></html>
