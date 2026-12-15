<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';

session_write_close();

$scope = inputString($_GET, 'scope');
$id = inputInt($_GET, 'id');

if (!in_array($scope, ['room', 'rooms', 'leaderboard'], true)) {
    jsonResponse(['ok' => false, 'error' => 'scope tidak dikenal'], 400);
}
if ($scope === 'room' && $id <= 0) {
    jsonResponse(['ok' => false, 'error' => 'id room wajib'], 400);
}

$now = time();
$cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'arenahub_live_' . md5($scope . ':' . $id) . '.cache';
$version = null;
if (is_file($cacheFile) && ($now - (int)@filemtime($cacheFile)) < 3) {
    $cached = @file_get_contents($cacheFile);
    if (is_string($cached) && $cached !== '') {
        $version = $cached;
    }
}

if ($version === null) {
    generateDueReminders($conn);
    $version = getLiveVersion($conn, $scope, $id);
    @file_put_contents($cacheFile, $version, LOCK_EX);
}

jsonResponse([
    'ok'      => true,
    'scope'   => $scope,
    'version' => $version,
    'now'     => $now,
]);
