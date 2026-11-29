<?php
// Sirve el preview de audio o la portada de un beat, con soporte de Range para adelantar.
declare(strict_types=1);
require __DIR__ . '/_lib.php';

$id = (string)($_GET['id'] ?? '');
$t = (string)($_GET['t'] ?? 'audio');
if (!preg_match('/^[a-z0-9-]{6,64}$/', $id) || !in_array($t, ['audio', 'cover'], true)) { http_response_code(400); exit; }

$beat = null;
foreach (load_beats() as $b) if ($b['id'] === $id) { $beat = $b; break; }
if (!$beat || (empty($beat['visible']) && !is_admin())) { http_response_code(404); exit; }

if ($t === 'audio') {
    $path = storage_dir() . '/audio/' . basename($beat['audio']);
    $type = 'audio/mpeg';
} else {
    if (empty($beat['cover'])) { http_response_code(404); exit; }
    $path = storage_dir() . '/covers/' . basename($beat['cover']);
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext] ?? 'application/octet-stream';
}
if (!is_file($path)) { http_response_code(404); exit; }

$size = filesize($path);
$start = 0; $end = $size - 1;
header('Content-Type: ' . $type);
header('Accept-Ranges: bytes');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline');
header('Cache-Control: public, max-age=86400');
if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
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
while ($len > 0 && !feof($fh)) {
    $chunk = fread($fh, (int)min(65536, $len));
    echo $chunk; $len -= strlen($chunk);
    flush();
}
fclose($fh);
