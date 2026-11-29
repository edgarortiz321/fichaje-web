<?php
// Lista pública de beats visibles (JSON).
declare(strict_types=1);
require __DIR__ . '/_lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
$out = [];
foreach (load_beats() as $b) {
    if (!empty($b['visible'])) $out[] = public_beat($b);
}
echo json_encode(['beats' => $out], JSON_UNESCAPED_UNICODE);
