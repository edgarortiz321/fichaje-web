<?php
// FCHJ STASH KIT: códigos de un solo uso y descarga del drumkit. Sin dependencias.
// Los códigos y el archivo viven en la carpeta privada de datos (fuera de public_html), nunca en el repositorio.
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(403); exit; }
require_once __DIR__ . '/_lib.php';

const STASH_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // sin 0/O, 1/I/L para que no se confundan
const STASH_LINK_HOURS = 48;     // horas que dura el enlace de descarga después de canjear
const STASH_MAX_DOWNLOADS = 5;   // descargas por código (por si falla o cambia de dispositivo)
const STASH_MAX_FAILS = 10;      // intentos fallidos por IP por hora

function stash_dir(): string {
    $d = storage_dir() . '/stash';
    if (!is_dir($d)) @mkdir($d, 0750, true);
    return $d;
}

/** Lee los datos, aplica $fn y guarda, con bloqueo para que dos canjes simultáneos no choquen. */
function stash_tx(callable $fn) {
    $lock = fopen(stash_dir() . '/.lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $f = stash_dir() . '/codes.json';
        $data = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
        $data += ['codes' => [], 'active' => false];
        $res = $fn($data);
        $tmp = $f . '.tmp';
        file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        rename($tmp, $f);
        return $res;
    } finally { flock($lock, LOCK_UN); fclose($lock); }
}

function stash_load(): array {
    $f = stash_dir() . '/codes.json';
    $d = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    return $d + ['codes' => [], 'active' => false];
}

/** FCHJ-ABCD-2345 a partir de lo que escriba la persona (minúsculas, sin guiones, con espacios...). */
function stash_normalize(string $raw): ?string {
    $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
    if (str_starts_with($s, 'FCHJ')) $s = substr($s, 4);
    if (strlen($s) !== 8 || strspn($s, STASH_ALPHABET) !== 8) return null;
    return 'FCHJ-' . substr($s, 0, 4) . '-' . substr($s, 4);
}

function stash_new_code(array $existing): string {
    do {
        $s = '';
        for ($i = 0; $i < 8; $i++) $s .= STASH_ALPHABET[random_int(0, strlen(STASH_ALPHABET) - 1)];
        $c = 'FCHJ-' . substr($s, 0, 4) . '-' . substr($s, 4);
    } while (isset($existing[$c]));
    return $c;
}

function stash_kit(): ?array {
    $meta = stash_dir() . '/kit.json';
    $file = stash_dir() . '/kit.zip';
    if (!is_file($meta) || !is_file($file)) return null;
    $m = json_decode((string)file_get_contents($meta), true) ?: [];
    $m['size'] = filesize($file);
    $m['path'] = $file;
    return $m;
}

function stash_ip_key(): string { return hash('sha256', 'stash|' . ($_SERVER['REMOTE_ADDR'] ?? '0')); }
