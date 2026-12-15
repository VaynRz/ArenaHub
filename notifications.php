<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
requireLogin();

$currentUser = getCurrentUser($conn);
$uid = (int)$currentUser['id'];

$openId = inputInt($_GET, 'open');
if ($openId > 0) {
    $stmt = mysqli_prepare($conn, "SELECT link FROM notifications WHERE id = ? AND user_id = ? LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'ii', $openId, $uid);
    mysqli_stmt_execute($stmt);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    markNotificationRead($conn, $uid, $openId);
    $to = (string)($row['link'] ?? '');
    if ($to === '' || preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $to) === 1) {
        $to = 'notifications.php';
    }
    header('Location: ' . $to);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireCsrf('notifications.php');
    if (inputString($_POST, 'action') === 'read_all') {
        markAllNotificationsRead($conn, $uid);
        setFlash('success', 'Semua notifikasi ditandai sudah dibaca.');
    }
    header('Location: notifications.php');
    exit;
}

$onlyUnread = inputString($_GET, 'filter') === 'unread';
$total = countNotifications($conn, $uid, $onlyUnread);
$totalPages = max(1, (int)ceil($total / NOTIF_PAGE_SIZE));
$page = getPageNumber($_GET, $totalPages);
$items = getNotifications($conn, $uid, NOTIF_PAGE_SIZE, ($page - 1) * NOTIF_PAGE_SIZE, $onlyUnread);
$unread = getUnreadNotificationCount($conn, $uid);

$pageTitle = 'Notifikasi';
require_once __DIR__ . '/header.php';
?>

<div class="ah-page-head">
    <div>
        <h1 class="ah-page-title"><i class="fa-regular fa-bell" aria-hidden="true"></i> Notifikasi</h1>
        <p class="ah-page-sub"><?= $unread > 0 ? $unread . ' belum dibaca' : 'Semua sudah dibaca' ?>. Pengingat jadwal otomatis muncul 24 jam, 1 jam, dan 10 menit sebelum tanding.</p>
    </div>
    <?php if ($unread > 0): ?>
        <form method="POST" action="notifications.php">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="read_all">
            <button type="submit" class="ah-btn ah-btn--ghost ah-btn--sm"><i class="fa-solid fa-check-double" aria-hidden="true"></i>Tandai semua dibaca</button>
        </form>
    <?php endif; ?>
</div>

<form method="GET" action="notifications.php" id="notif-filter" class="ah-filterbar" data-live-form="#notif-results">
    <div class="ah-filterbar__row">
        <fieldset class="ah-chips"><legend class="ah-sr-only">Filter notifikasi</legend>
            <label class="ah-chip"><input type="radio" name="filter" value="" data-default <?= !$onlyUnread ? 'checked' : '' ?>><span>Semua</span></label>
            <label class="ah-chip"><input type="radio" name="filter" value="unread" <?= $onlyUnread ? 'checked' : '' ?>><span>Belum dibaca</span></label>
        </fieldset>
        <noscript><button type="submit" class="ah-btn ah-btn--primary ah-btn--sm">Terapkan</button></noscript>
    </div>
</form>
<template data-skeleton>
    <div class="ah-panel" aria-hidden="true">
        <?php for ($i = 0; $i < 5; $i++): ?>
            <div class="ah-skel-row" style="padding:1rem 1.25rem"><span class="ah-skel ah-skel--circle"></span><span style="flex:1"><span class="ah-skel ah-skel--line" style="width:60%"></span><span class="ah-skel ah-skel--line" style="width:40%;margin-top:.5rem"></span></span></div>
        <?php endfor; ?>
    </div>
</template>

<div id="notif-results" data-live-target data-result-count="<?= $total ?>" data-result-noun="notifikasi">
<?php if (count($items) === 0): ?>
    <div class="index-empty">
        <i class="fa-regular fa-bell-slash index-empty__icon" aria-hidden="true"></i>
        <h2 class="index-empty__title"><?= $onlyUnread ? 'Tidak ada yang belum dibaca' : 'Belum ada notifikasi' ?></h2>
        <p class="index-empty__text">Aktivitas room, hasil pertandingan, dan pengingat jadwal akan muncul di sini.</p>
    </div>
<?php else: ?>
    <ul class="ah-panel" style="list-style:none;margin:0;padding:0" data-stagger>
        <?php foreach ($items as $n): ?>
            <li>
                <a class="ah-notif ah-notif--<?= e($n['tone']) ?> <?= $n['read'] ? 'is-read' : '' ?>" href="notifications.php?open=<?= (int)$n['id'] ?>">
                    <span class="ah-notif__icon" aria-hidden="true"><i class="<?= e($n['icon']) ?>"></i></span>
                    <span>
                        <span class="ah-notif__title"><?= e($n['title']) ?></span>
                        <?php if ($n['body'] !== ''): ?><span class="ah-notif__body"><?= e($n['body']) ?></span><?php endif; ?>
                        <span class="ah-notif__time"><?= e($n['ago']) ?></span>
                    </span>
                    <span class="ah-notif__dot" aria-hidden="true"></span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?= renderPagination($page, $totalPages, 'notifications.php', $onlyUnread ? ['filter' => 'unread'] : []) ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>