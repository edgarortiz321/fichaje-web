<?php
// FCHJ STASH KIT · API pública.
// GET  → {active, ready}: si la promo está activa y el kit subido (la web muestra la sección solo entonces).
// POST {code} → canjea el código y devuelve un enlace de descarga temporal.
declare(strict_types=1);
require __DIR__ . '/_stash.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(array $d, int $status = 200): never { http_response_code($status); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

$kit = stash_kit();
$active = (bool)stash_load()['active'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(['active' => $active && $kit !== null, 'ready' => $kit !== null,
         'sizeMB' => $kit ? round($kit['size'] / 1048576) : null,
         'hours' => STASH_LINK_HOURS, 'maxDownloads' => STASH_MAX_DOWNLOADS]);
}

// Admin puede probar el canje aunque la promo esté apagada.
if (!$kit) out(['error' => 'El kit todavía no está disponible. Guarda tu código y vuelve pronto.'], 503);
if (!$active && !is_admin()) out(['error' => 'La promo no está activa en este momento.'], 403);

$in = json_decode((string)file_get_contents('php://input'), true);
$raw = is_array($in) ? (string)($in['code'] ?? '') : (string)($_POST['code'] ?? '');

$res = stash_tx(function (array &$d) use ($raw) {
    $now = time();
    $key = stash_ip_key();
    $d['fails'] = array_filter($d['fails'] ?? [], fn($f) => $now - $f['t'] < 3600);
    if (($d['fails'][$key]['n'] ?? 0) >= STASH_MAX_FAILS) {
        return [429, ['error' => 'Demasiados intentos. Espera una hora y vuelve a probar.']];
    }
    $fail = function (string $msg) use (&$d, $key, $now) {
        $d['fails'][$key] = ['n' => ($d['fails'][$key]['n'] ?? 0) + 1, 't' => $now];
        return [400, ['error' => $msg]];
    };
    $code = stash_normalize($raw);
    if ($code === null || !isset($d['codes'][$code])) return $fail('Ese código no existe. Revísalo: tiene la forma FCHJ-XXXX-XXXX.');
    $c = &$d['codes'][$code];
    if (($c['s'] ?? '') === 'anulado') return $fail('Ese código fue anulado. Escríbele a @fichaje.als por Instagram.');

    if (($c['s'] ?? '') === 'canjeado') {
        // Mismo código otra vez: si todavía está dentro del plazo, se reemite el enlace (por si falló la descarga).
        if ($now > ($c['exp'] ?? 0) || ($c['dl'] ?? 0) >= STASH_MAX_DOWNLOADS) {
            return $fail('Este código ya se usó. Cada código sirve para una sola persona.');
        }
    } else {
        $c['s'] = 'canjeado';
        $c['used'] = date('Y-m-d H:i');
        $c['exp'] = $now + STASH_LINK_HOURS * 3600;
        $c['dl'] = 0;
    }
    $tok = bin2hex(random_bytes(20));
    $c['tok'] = hash('sha256', $tok);
    unset($d['fails'][$key]);
    return [200, ['ok' => true, 'url' => '/api/stash-file.php?t=' . $tok,
        'expires' => date('Y-m-d H:i', $c['exp']), 'left' => STASH_MAX_DOWNLOADS - ($c['dl'] ?? 0)]];
});
if ($res[0] === 400) usleep(400000);
out($res[1], $res[0]);
