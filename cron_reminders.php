<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Skrip ini hanya dapat dijalankan dari command line.\n");
}

$created = generateDueReminders($conn, true);
echo date('Y-m-d H:i:s') . ' - ' . $created . " pengingat baru dibuat.\n";