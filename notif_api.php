<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';

if (!isLoggedIn()) {
    jsonResponse(['ok' => false, 'error' => 'login'], 401);
}
$uid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = inputString($_POST, 'action');
    if (!verifyCsrfToken()) {
        jsonResponse(['ok' => false, 'error' => 'csrf'], 403);
    }
    session_write_close();

    if ($action === 'read') {
        markNotificationRead($conn, $uid, inputInt($_POST, 'id'));
    } elseif ($action === 'read_all') {
        markAllNotificationsRead($conn, $uid);
    } else {
        jsonResponse(['ok' => false, 'error' => 'aksi tidak dikenal'], 400);
    }
    jsonResponse(['ok' => true, 'unread' => getUnreadNotificationCount($conn, $uid)]);
}

session_write_close();
generateDueReminders($conn);

$action = inputString($_GET, 'action', 'list');

if ($action === 'poll') {
    $after = inputInt($_GET, 'after');
    $items = $after > 0 ? getNotifications($conn, $uid, 10, 0, true, $after) : [];
    $maxId = 0;
    $res = mysqli_query($conn, 'SELECT COALESCE(MAX(id), 0) AS m FROM notifications WHERE user_id = ' . $uid);
    if ($res) {
        $maxId = (int)(mysqli_fetch_assoc($res)['m'] ?? 0);
    }
    jsonResponse([
        'ok'     => true,
        'unread' => getUnreadNotificationCount($conn, $uid),
        'max_id' => $maxId,
        'items'  => array_reverse($items),
    ]);
}

$limit = min(30, max(1, inputInt($_GET, 'limit') ?: 12));
jsonResponse([
    'ok'     => true,
    'unread' => getUnreadNotificationCount($conn, $uid),
    'items'  => getNotifications($conn, $uid, $limit),
]);