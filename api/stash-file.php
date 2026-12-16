<?php
// FCHJ STASH KIT · descarga con el enlace temporal que entrega api/stash.php. Admite reanudar (Range).
declare(strict_types=1);
require __DIR__ . '/_stash.php';

function fail_page(string $msg, int $status): never {
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
       . '<title>FCHJ STASH KIT</title><body style="margin:0;background:#0c0b0a;color:#ece6dc;font:17px/1.6 system-ui,sans-serif;padding:12vw 6vw">'
       . '<h1 style="font:900 44px/1 Impact,sans-serif;margin:0 0 16px">FCHJ STASH KIT</h1><p>' . htmlspecialchars($msg) . '</p>'
       . '<p><a style="color:#e9b949" href="/#stash">Volver a la página de descarga</a></p></body>';
    exit;
}

$tok = (string)($_GET['t'] ?? '');
if (!preg_match('/^[a-f0-9]{40}$/', $tok)) fail_page('Este enlace no es válido.', 400);
$kit = stash_kit();
if (!$kit) fail_page('El kit no está disponible en este momento.', 503);

$range = $_SERVER['HTTP_RANGE'] ?? '';
$isFirstByte = $range === '' || preg_match('/^bytes=0-/', $range);
$h = hash('sha256', $tok);

$ok = stash_tx(function (array &$d) use ($h, $isFirstByte) {
    foreach ($d['codes'] as &$c) {
        if (($c['tok'] ?? '') !== $h) continue;
        if (time() > ($c['exp'] ?? 0)) return 'expired';
        if ($isFirstByte) {
            if (($c['dl'] ?? 0) >= STASH_MAX_DOWNLOADS) return 'limit';
            $c['dl'] = ($c['dl'] ?? 0) + 1;
        }
        return 'ok';
    }
    return 'none';
});
if ($ok === 'expired') fail_page('Este enlace venció. Si todavía no descargaste el kit, escríbele a @fichaje.als por Instagram.', 410);
if ($ok === 'limit') fail_page('Este enlace ya llegó al máximo de descargas.', 410);
if ($ok !== 'ok') fail_page('Este enlace no es válido o fue reemplazado por uno más nuevo. Vuelve a ingresar tu código en la página.', 404);

$path = $kit['path'];
$size = (int)$kit['size'];
$name = preg_replace('/[^A-Za-z0-9 ._-]/', '', (string)($kit['name'] ?? '')) ?: 'FCHJ STASH KIT VOL.1.zip';
$start = 0; $end = $size - 1;
@set_time_limit(0);
while (ob_get_level()) ob_end_clean();
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Accept-Ranges: bytes');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
if ($range !== '' && preg_match('/bytes=(\d*)-(\d*)/', $range, $m)) {
    if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
    else { $start = (int)$m[1]; if ($m[2] !== '') $end = min((int)$m[2], $size - 1); }
    if ($start > $end || $start >= $size) { http_response_code(416); header("Content-Range: bytes */$size"); exit; }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$len = $end - $start + 1;
header('Content-Length: ' . $len);
$fh = fopen($path, 'rb');
fseek($fh, $start);
while ($len > 0 && !feof($fh) && !connection_aborted()) {
    $chunk = fread($fh, (int)min(1048576, $len));
    echo $chunk; $len -= strlen($chunk);
    flush();
}
fclose($fh);
