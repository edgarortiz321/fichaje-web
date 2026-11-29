<?php
// Utilidades compartidas de la tienda de beats. Sin dependencias.
declare(strict_types=1);

date_default_timezone_set('America/Guayaquil');
const MAX_AUDIO = 20 * 1024 * 1024;   // 20 MB por preview
const MAX_COVER = 4 * 1024 * 1024;    // 4 MB por portada

/** Carpeta de datos: fuera de public_html para que los despliegues de GitHub no la toquen. */
function storage_dir(): string {
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('FICHAJE_STORAGE');
    $docroot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__), '/');
    $candidates = array_filter([$env ?: null, dirname($docroot) . '/fichaje-beats', $docroot . '/beats-data']);
    foreach ($candidates as $c) {
        if (is_dir($c) || @mkdir($c, 0750, true)) {
            if (is_writable($c)) {
                foreach (['audio', 'covers'] as $sub) if (!is_dir("$c/$sub")) @mkdir("$c/$sub", 0750, true);
                if (str_ends_with($c, '/beats-data') && !file_exists("$c/.htaccess")) {
                    file_put_contents("$c/.htaccess", "Require all denied\n");
                }
                return $dir = $c;
            }
        }
    }
    http_response_code(500);
    exit('No hay una carpeta con permisos de escritura para guardar los beats.');
}

function load_beats(): array {
    $f = storage_dir() . '/beats.json';
    if (!is_file($f)) return [];
    $d = json_decode((string)file_get_contents($f), true);
    return is_array($d) ? $d : [];
}

function save_beats(array $beats): void {
    $f = storage_dir() . '/beats.json';
    $tmp = $f . '.tmp';
    file_put_contents($tmp, json_encode(array_values($beats), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX);
    rename($tmp, $f);
}

function load_config(): array {
    $f = storage_dir() . '/config.json';
    $d = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    return is_array($d) ? $d : [];
}

function save_config(array $c): void {
    file_put_contents(storage_dir() . '/config.json', json_encode($c, JSON_PRETTY_PRINT), LOCK_EX);
}

function public_beat(array $b): array {
    return [
        'id' => $b['id'], 'title' => $b['title'], 'bpm' => $b['bpm'] ?? null, 'key' => $b['key'] ?? '',
        'tags' => $b['tags'] ?? [], 'status' => $b['status'] ?? 'disponible',
        'audio' => '/api/beat-file.php?id=' . rawurlencode($b['id']) . '&t=audio',
        'cover' => !empty($b['cover']) ? '/api/beat-file.php?id=' . rawurlencode($b['id']) . '&t=cover' : null,
        'created' => $b['created'] ?? null,
    ];
}

function is_admin(): bool {
    if (session_status() === PHP_SESSION_NONE) start_session();
    return !empty($_SESSION['fichaje_admin']);
}

function start_session(): void {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('fchj_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
}
