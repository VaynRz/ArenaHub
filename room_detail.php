<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
require_once __DIR__ . '/avatar_helper.php';

$currentUser = getCurrentUser($conn);
$roomId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($roomId <= 0) {
    setFlash('error', 'ID Room tidak valid.');
    header('Location: index.php');
    exit;
}

$sqlRoom = "
    SELECT
        r.*,
        c.name AS category_name,
        c.category_type,
        c.icon_class,
        u.name AS host_name,
        u.contact_info AS host_contact,
        u.mmr_points AS host_mmr,
        u.avatar AS host_avatar
    FROM rooms r
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    WHERE r.id = ?
    LIMIT 1
";
$stmtRoom = mysqli_prepare($conn, $sqlRoom);
mysqli_stmt_bind_param($stmtRoom, "i", $roomId);
mysqli_stmt_execute($stmtRoom);
$resRoom = mysqli_stmt_get_result($stmtRoom);
$room = mysqli_fetch_assoc($resRoom);
mysqli_stmt_close($stmtRoom);

if (!$room) {
    setFlash('error', 'Room arena tidak ditemukan.');
    header('Location: index.php');
    exit;
}

$sqlSlots = "
    SELECT
        rs.id,
        rs.room_id,
        rs.player_id,
        rs.role_needed,
        rs.team_side,
        rs.joined_at,
        u.name AS player_name,
        u.mmr_points AS player_mmr,
        u.avatar AS player_avatar
    FROM room_slots rs
    LEFT JOIN users u ON u.id = rs.player_id
    WHERE rs.room_id = ?
    ORDER BY rs.id ASC
";
$stmtSlots = mysqli_prepare($conn, $sqlSlots);
mysqli_stmt_bind_param($stmtSlots, "i", $roomId);
mysqli_stmt_execute($stmtSlots);
$resSlots = mysqli_stmt_get_result($stmtSlots);

$teamASlots = [];
$teamBSlots = [];
$filledCount = 0;
$totalSlots = 0;
$userAlreadyJoinedSlotId = null;

while ($s = mysqli_fetch_assoc($resSlots)) {
    $totalSlots++;
    if ($s['player_id'] !== null) {
        $filledCount++;
        if ($currentUser && (int)$s['player_id'] === (int)$currentUser['id']) {
            $userAlreadyJoinedSlotId = (int)$s['id'];
        }
    }
    if ($s['team_side'] === 'Tim B') {
        $teamBSlots[] = $s;
    } else {
        $teamASlots[] = $s;
    }
}
mysqli_stmt_close($stmtSlots);

$stmtRes = mysqli_prepare($conn, "SELECT mr.*, mu.name AS mvp_name FROM match_results mr LEFT JOIN users mu ON mu.id = mr.mvp_player_id WHERE mr.room_id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtRes, "i", $roomId);
mysqli_stmt_execute($stmtRes);
$resMatch = mysqli_stmt_get_result($stmtRes);
$matchResult = mysqli_fetch_assoc($resMatch);
mysqli_stmt_close($stmtRes);

$roomType = (string)$room['room_type'];
$isTournament = $roomType === ROOM_TYPE_TURNAMEN;
$mmrApplied = $matchResult && roomAwardsMmr($roomType, $teamASlots, $teamBSlots);

$comments = [];
$sqlCom = "
    SELECT
        rc.id,
        rc.message,
        rc.created_at,
        u.id AS user_id,
        u.name AS user_name,
        u.mmr_points AS user_mmr,
        u.avatar AS user_avatar
    FROM room_comments rc
    INNER JOIN users u ON u.id = rc.user_id
    WHERE rc.room_id = ?
    ORDER BY rc.created_at ASC, rc.id ASC
";
$stmtCom = mysqli_prepare($conn, $sqlCom);
mysqli_stmt_bind_param($stmtCom, "i", $roomId);
mysqli_stmt_execute($stmtCom);
$resCom = mysqli_stmt_get_result($stmtCom);
while ($c = mysqli_fetch_assoc($resCom)) {
    $comments[] = $c;
}
mysqli_stmt_close($stmtCom);

$isHostOrAdmin = $currentUser && ((int)$currentUser['id'] === (int)$room['host_id'] || isAdmin());
$hostBadge = getTierBadge((int)$room['host_mmr']);
$roomLocked = isRoomLocked((string)$room['status']);

$adminObserver = isAdmin() && $isTournament;

$lineupSlotsA = $isTournament ? $teamASlots : array_merge($teamASlots, $teamBSlots);

$roomGameCover = getGameCoverPath((string)$room['category_name']);

$statusStyle = match ($room['status']) {
    'open'     => 'room-detail-status--open',
    'full'     => 'room-detail-status--full',
    'finished' => 'room-detail-status--finished',
    default    => 'room-detail-status--cancelled',
};

$myTeamSide = '';
foreach (array_merge($teamASlots, $teamBSlots) as $sl) {
    if ($currentUser && $sl['player_id'] !== null && (int)$sl['player_id'] === (int)$currentUser['id']) {
        $myTeamSide = (string)$sl['team_side'];
    }
}
$myVerdict = '';
if ($matchResult && $isTournament && $myTeamSide !== '') {
    $myVerdict = $matchResult['winner_side'] === 'Draw' ? 'draw' : ($matchResult['winner_side'] === $myTeamSide ? 'win' : 'loss');
}

$matchEvidence = $matchResult ? getRoomEvidence($conn, $roomId, null, true) : [];
$disputeList = [];
if ($matchResult && $currentUser) {
    $disputeList = $isHostOrAdmin ? getRoomDisputes($conn, $roomId) : getRoomDisputes($conn, $roomId, (int)$currentUser['id']);
}
$canDispute = [false, ''];
if ($currentUser && $matchResult) {
    $canDispute = canFileDispute($conn, $room, (int)$currentUser['id'], $matchResult);
}

$roomPath = 'room_detail.php?id=' . $roomId;
$statusLabelId = ['open' => 'Open', 'full' => 'Penuh', 'finished' => 'Selesai', 'cancelled' => 'Dibatalkan'][(string)$room['status']] ?? (string)$room['status'];
$pageDescription = roomTypeLabel($roomType) . ' ' . $room['category_name'] . ' - ' . date('d M Y, H:i', (int)strtotime((string)$room['match_datetime'])) . ' WIB. Roster ' . $filledCount . '/' . max(1, $totalSlots) . ' (' . $statusLabelId . '). Host: ' . $room['host_name'] . '.';
$ogImage = 'og_image.php?type=room&id=' . $roomId;
$ogUrl = $roomPath;
$ogTitle = $room['title'] . ' - ArenaHub';

$renderSlot = function (array $slot) use ($currentUser, $room, $roomLocked, $adminObserver, $userAlreadyJoinedSlotId, $isHostOrAdmin, $matchResult): void {
    $isOccupied = ($slot['player_id'] !== null);
    $isMySlot = $currentUser && ((int)$slot['player_id'] === (int)$currentUser['id']);
    $pBadge = $isOccupied ? getTierBadge((int)$slot['player_mmr']) : null;
    $rid = (int)$room['id'];
    $sid = (int)$slot['id'];
    ?>
    <div class="room-detail-slot <?= $isOccupied ? 'room-detail-slot--filled' : 'room-detail-slot--empty' ?>"
         data-slot-id="<?= $sid ?>" data-player-id="<?= (int)($slot['player_id'] ?? 0) ?>"
         data-player-name="<?= e((string)($slot['player_name'] ?? '')) ?>" data-role="<?= e($slot['role_needed']) ?>">
        <div class="room-detail-slot__info">
            <div class="room-detail-slot__avatar <?= $isOccupied ? 'room-detail-slot__avatar--filled' : 'room-detail-slot__avatar--empty' ?>">
                <?php $slotAvatar = $isOccupied ? avatarUrl($slot['player_avatar'] ?? null) : null; ?>
                <?php if ($slotAvatar !== null): ?>
                    <img src="<?= e($slotAvatar) ?>" alt="" class="avatar-img">
                <?php else: ?>
                    <i class="fa-solid <?= $isOccupied ? 'fa-user-check' : 'fa-plus' ?>" aria-hidden="true"></i>
                <?php endif; ?>
            </div>
            <div>
                <div class="room-detail-slot__role-row">
                    <span class="room-detail-slot__role"><?= e($slot['role_needed']) ?></span>
                    <?php if ($isOccupied && (int)$slot['player_id'] === (int)$room['host_id']): ?>
                        <span class="room-detail-tag font-mono-num">HOST</span>
                    <?php endif; ?>
                    <?php if ($isMySlot): ?><span class="room-detail-tag font-mono-num">KAMU</span><?php endif; ?>
                </div>
                <?php if ($isOccupied): ?>
                    <p class="room-detail-slot__player">
                        <a href="player.php?id=<?= (int)$slot['player_id'] ?>" data-player-drawer="<?= (int)$slot['player_id'] ?>" class="room-detail-slot__player-link"><?= e($slot['player_name']) ?></a>
                        <?php if ($matchResult && (int)$matchResult['mvp_player_id'] === (int)$slot['player_id']): ?>
                            <span class="room-detail-tag room-detail-tag--mvp font-mono-num"><i class="fa-solid fa-star room-detail-tag__icon" aria-hidden="true"></i>MVP</span>
                        <?php endif; ?>
                    </p>
                    <p class="room-detail-slot__mmr font-mono-num <?= e($pBadge['text']) ?>"><?= (int)$slot['player_mmr'] ?> MMR &middot; <?= e($pBadge['tier']) ?></p>
                <?php else: ?>
                    <p class="room-detail-slot__available font-mono-num">AVAILABLE</p>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <?php if (!$isOccupied && !$roomLocked): ?>
                <?php if ($adminObserver): ?>
                <?php elseif ($currentUser): ?>
                    <?php $act = $userAlreadyJoinedSlotId === null ? 'claim_slot' : 'switch_slot'; ?>
                    <form method="POST" action="slot_action.php" data-ajax>
                        <input type="hidden" name="action" value="<?= $act ?>">
                        <?= csrfField() ?>
                        <input type="hidden" name="room_id" value="<?= $rid ?>">
                        <input type="hidden" name="slot_id" value="<?= $sid ?>">
                        <button type="submit" class="room-detail-slot__button <?= $act === 'claim_slot' ? 'room-detail-slot__button--claim' : 'room-detail-slot__button--switch' ?>" aria-label="<?= $act === 'claim_slot' ? 'Ambil' : 'Pindah ke' ?> slot <?= e($slot['role_needed']) ?>">
                            <?= $act === 'claim_slot' ? 'Ambil Slot' : 'Pindah' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <a href="login.php" class="room-detail-slot__button room-detail-slot__button--login">Masuk</a>
                <?php endif; ?>
            <?php elseif ($isMySlot && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                <form method="POST" action="slot_action.php" data-ajax data-confirm="Slot <?= e($slot['role_needed']) ?> akan dikosongkan dan bisa diambil pemain lain." data-confirm-title="Lepas slot ini?" data-confirm-label="Ya, lepas slot" data-confirm-tone="danger">
                    <input type="hidden" name="action" value="leave_slot">
                    <?= csrfField() ?>
                    <input type="hidden" name="room_id" value="<?= $rid ?>">
                    <input type="hidden" name="slot_id" value="<?= $sid ?>">
                    <button type="submit" class="room-detail-slot__button room-detail-slot__button--leave">Lepas</button>
                </form>
            <?php elseif ($isOccupied && $isHostOrAdmin && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                <form method="POST" action="slot_action.php" data-ajax data-confirm="<?= e($slot['player_name']) ?> akan dikeluarkan dari slot <?= e($slot['role_needed']) ?> dan diberi tahu lewat notifikasi." data-confirm-title="Kosongkan slot?" data-confirm-label="Ya, kosongkan" data-confirm-tone="danger">
                    <input type="hidden" name="action" value="kick_slot">
                    <?= csrfField() ?>
                    <input type="hidden" name="room_id" value="<?= $rid ?>">
                    <input type="hidden" name="slot_id" value="<?= $sid ?>">
                    <button type="submit" class="room-detail-slot__button room-detail-slot__button--kick" title="Kosongkan Slot" aria-label="Kosongkan slot <?= e($slot['role_needed']) ?> milik <?= e($slot['player_name']) ?>">
                        <i class="fa-solid fa-user-xmark" aria-hidden="true"></i>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <?php
};

$renderMabarBanner = function (array $slot, int $index) use ($currentUser, $room, $roomLocked, $adminObserver, $userAlreadyJoinedSlotId, $isHostOrAdmin, $matchResult): void {
    $isOccupied = ($slot['player_id'] !== null);
    $isMySlot = $currentUser && ((int)$slot['player_id'] === (int)$currentUser['id']);
    $isHostSlot = $isOccupied && ((int)$slot['player_id'] === (int)$room['host_id']);
    $isMvpSlot = $isOccupied && $matchResult && ((int)$matchResult['mvp_player_id'] === (int)$slot['player_id']);
    $pBadge = $isOccupied ? getTierBadge((int)$slot['player_mmr']) : null;
    $tierSlug = $isOccupied ? strtolower((string)$pBadge['tier']) : 'empty';
    $rid = (int)$room['id'];
    $sid = (int)$slot['id'];
    ?>
    <article class="room-detail-slot mabar-banner mabar-banner--<?= e($tierSlug) ?> <?= $isOccupied ? 'room-detail-slot--filled mabar-banner--filled' : 'room-detail-slot--empty mabar-banner--empty' ?> <?= $isMySlot ? 'mabar-banner--me' : '' ?>"
             data-slot-id="<?= $sid ?>" data-player-id="<?= (int)($slot['player_id'] ?? 0) ?>"
             data-player-name="<?= e((string)($slot['player_name'] ?? '')) ?>" data-role="<?= e($slot['role_needed']) ?>">
        <div class="mabar-banner__top">
            <div class="mabar-banner__badges">
                <span class="mabar-banner__slotnum font-mono-num">#<?= $index ?></span>
                <?php if ($isHostSlot): ?>
                    <span class="room-detail-tag font-mono-num">HOST</span>
                <?php endif; ?>
                <?php if ($isMySlot): ?>
                    <span class="room-detail-tag mabar-banner__tag-me font-mono-num">KAMU</span>
                <?php endif; ?>
                <?php if ($isMvpSlot): ?>
                    <span class="room-detail-tag font-mono-num"><i class="fa-solid fa-star room-detail-tag__icon" aria-hidden="true"></i>MVP</span>
                <?php endif; ?>
            </div>
            <?php if ($isOccupied && $isHostOrAdmin && !$roomLocked && !$isHostSlot): ?>
                <form method="POST" action="slot_action.php" data-ajax data-confirm="<?= e($slot['player_name']) ?> akan dikeluarkan dari slot <?= e($slot['role_needed']) ?> dan diberi tahu lewat notifikasi." data-confirm-title="Kosongkan slot?" data-confirm-label="Ya, kosongkan" data-confirm-tone="danger">
                    <input type="hidden" name="action" value="kick_slot">
                    <?= csrfField() ?>
                    <input type="hidden" name="room_id" value="<?= $rid ?>">
                    <input type="hidden" name="slot_id" value="<?= $sid ?>">
                    <button type="submit" class="room-detail-slot__button room-detail-slot__button--kick mabar-banner__kick" title="Kosongkan Slot" aria-label="Kosongkan slot <?= e($slot['role_needed']) ?> milik <?= e($slot['player_name']) ?>">
                        <i class="fa-solid fa-user-xmark" aria-hidden="true"></i>
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <div class="mabar-banner__body">
            <?php if ($isOccupied): ?>
                <div class="mabar-banner__avatar">
                    <?php $bannerAvatar = avatarUrl($slot['player_avatar'] ?? null); ?>
                    <?php if ($bannerAvatar !== null): ?>
                        <img src="<?= e($bannerAvatar) ?>" alt="" class="avatar-img">
                    <?php else: ?>
                        <span class="mabar-banner__initial"><?= e(initialOf((string)$slot['player_name'])) ?></span>
                    <?php endif; ?>
                </div>
                <h4 class="mabar-banner__name">
                    <a href="player.php?id=<?= (int)$slot['player_id'] ?>" data-player-drawer="<?= (int)$slot['player_id'] ?>" class="room-detail-slot__player-link" title="<?= e($slot['player_name']) ?>"><?= e($slot['player_name']) ?></a>
                </h4>
                <div class="mabar-banner__emblem">
                    <i class="<?= e($pBadge['icon']) ?> mabar-banner__emblem-icon <?= e($pBadge['text']) ?>" aria-hidden="true"></i>
                    <span class="mabar-banner__mmr font-mono-num"><?= (int)$slot['player_mmr'] ?> MMR</span>
                    <span class="mabar-banner__tier <?= e($pBadge['text']) ?>"><?= e($pBadge['tier']) ?></span>
                </div>
            <?php else: ?>
                <div class="mabar-banner__avatar mabar-banner__avatar--empty">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                </div>
                <p class="mabar-banner__open-label font-mono-num">SLOT TERBUKA</p>
                <p class="mabar-banner__open-sub">Siap bergabung ke skuad</p>
            <?php endif; ?>
        </div>

        <div class="mabar-banner__foot">
            <span class="mabar-banner__role font-mono-num"><?= e($slot['role_needed']) ?></span>
            <div class="mabar-banner__action">
                <?php if (!$isOccupied && !$roomLocked): ?>
                    <?php if ($adminObserver): ?>
                    <?php elseif ($currentUser): ?>
                        <?php $act = $userAlreadyJoinedSlotId === null ? 'claim_slot' : 'switch_slot'; ?>
                        <form method="POST" action="slot_action.php" data-ajax class="mabar-banner__form">
                            <input type="hidden" name="action" value="<?= $act ?>">
                            <?= csrfField() ?>
                            <input type="hidden" name="room_id" value="<?= $rid ?>">
                            <input type="hidden" name="slot_id" value="<?= $sid ?>">
                            <button type="submit" class="room-detail-slot__button mabar-banner__btn <?= $act === 'claim_slot' ? 'room-detail-slot__button--claim' : 'room-detail-slot__button--switch' ?>" aria-label="<?= $act === 'claim_slot' ? 'Ambil' : 'Pindah ke' ?> slot <?= e($slot['role_needed']) ?>">
                                <i class="fa-solid <?= $act === 'claim_slot' ? 'fa-right-to-bracket' : 'fa-arrows-left-right' ?>" aria-hidden="true"></i>
                                <span><?= $act === 'claim_slot' ? 'Ambil Slot' : 'Pindah' ?></span>
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="login.php" class="room-detail-slot__button room-detail-slot__button--login mabar-banner__btn">Masuk</a>
                    <?php endif; ?>
                <?php elseif ($isMySlot && !$roomLocked && !$isHostSlot): ?>
                    <form method="POST" action="slot_action.php" data-ajax class="mabar-banner__form" data-confirm="Slot <?= e($slot['role_needed']) ?> akan dikosongkan dan bisa diambil pemain lain." data-confirm-title="Lepas slot ini?" data-confirm-label="Ya, lepas slot" data-confirm-tone="danger">
                        <input type="hidden" name="action" value="leave_slot">
                        <?= csrfField() ?>
                        <input type="hidden" name="room_id" value="<?= $rid ?>">
                        <input type="hidden" name="slot_id" value="<?= $sid ?>">
                        <button type="submit" class="room-detail-slot__button room-detail-slot__button--leave mabar-banner__btn">
                            <i class="fa-solid fa-door-open" aria-hidden="true"></i>
                            <span>Lepas Slot</span>
                        </button>
                    </form>
                <?php elseif ($isOccupied): ?>
                    <span class="mabar-banner__ready font-mono-num"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Ready</span>
                <?php endif; ?>
            </div>
        </div>
    </article>
    <?php
};

$pageTitle = $room['title'];
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="room_detail.css?v=<?= (int)@filemtime(__DIR__ . '/room_detail.css') ?>">

<div data-live-scope="room" data-live-id="<?= (int)$room['id'] ?>">

<div class="room-detail-toolbar">
    <a href="index.php" class="room-detail-toolbar__back">
        <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
        <span>Explore Arena</span>
    </a>

    <div class="room-detail-toolbar__actions">
        <span class="ah-viewers font-mono-num" data-viewers hidden aria-live="polite"></span>
        <span class="ah-live" data-live-indicator title="Roster dan pesan diperbarui otomatis"><span class="ah-live__dot" aria-hidden="true"></span><span class="ah-live__label">LIVE</span></span>
        <?= renderCopyLinkButton($roomPath, 'Salin Link') ?>
        <?= renderShareButton($roomPath, (string)$room['title'], $pageDescription, 'Bagikan', 'right', absoluteUrl($ogImage)) ?>
        <?php if ($isHostOrAdmin): ?>
            <?php if (!$roomLocked): ?>
                <a href="room_edit.php?id=<?= (int)$room['id'] ?>" class="room-detail-button room-detail-button--secondary">
                    <i class="fa-solid fa-pen-to-square room-detail-button__icon--accent" aria-hidden="true"></i>
                    <span>Edit Room</span>
                </a>
                <a href="match_finish.php?room_id=<?= (int)$room['id'] ?>" class="room-detail-button room-detail-button--success">
                    <i class="fa-solid fa-flag-checkered" aria-hidden="true"></i>
                    <span><?= $isTournament ? 'Input Skor Akhir' : 'Tandai Selesai' ?></span>
                </a>
                <form method="POST" action="slot_action.php" data-confirm="Room akan ditandai sebagai dibatalkan dan slot dikunci. Peserta akan menerima notifikasi." data-confirm-title="Batalkan room ini?" data-confirm-label="Ya, batalkan" data-confirm-tone="danger">
                    <input type="hidden" name="action" value="cancel_room">
                    <?= csrfField() ?>
                    <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                    <button type="submit" class="room-detail-button room-detail-button--secondary" title="Batalkan Room" aria-label="Batalkan room">
                        <i class="fa-solid fa-ban" aria-hidden="true"></i>
                        <span>Batalkan</span>
                    </button>
                </form>
            <?php endif; ?>

            <?php if ($room['status'] !== 'finished'): ?>
                <form method="POST" action="slot_action.php" data-confirm="Room beserta seluruh slot, pesan, dan bukti akan dihapus permanen. Peserta akan menerima notifikasi." data-confirm-title="Hapus room ini?" data-confirm-label="Ya, hapus permanen" data-confirm-tone="danger">
                    <input type="hidden" name="action" value="delete_room">
                    <?= csrfField() ?>
                    <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                    <button type="submit" class="room-detail-button room-detail-button--danger" title="Hapus Room" aria-label="Hapus room">
                        <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                    </button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<section class="room-detail-hero<?= $roomGameCover !== null ? ' room-detail-hero--has-cover' : '' ?>"<?php if ($roomGameCover !== null): ?> style="background-image:url('<?= e($roomGameCover) ?>')"<?php endif; ?> data-live-region="summary" data-status="<?= e((string)$room['status']) ?>">
    <div class="room-detail-hero__grid">
        <div class="room-detail-hero__main">
            <div class="room-detail-hero__badges">
                <span class="room-detail-hero__category">
                    <i class="<?= e($room['icon_class']) ?>" aria-hidden="true"></i>
                    <span><?= e($room['category_name']) ?></span>
                </span>
                <span class="room-detail-type room-detail-type--<?= e($roomType) ?> font-mono-num"><?= e(roomTypeLabel($roomType)) ?></span>
                <span class="room-detail-status font-mono-num <?= $statusStyle ?>"><?= e($room['status']) ?></span>
            </div>

            <h1 class="room-detail-hero__title"><?= e($room['title']) ?></h1>

            <div class="room-detail-info">
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Waktu Tanding</span>
                    <span class="room-detail-info__value">
                        <i class="fa-regular fa-clock room-detail-info__icon--blue" aria-hidden="true"></i>
                        <?= date('d M Y, H:i', strtotime($room['match_datetime'])) ?> WIB
                    </span>
                    <?php if (!$roomLocked): ?>
                        <?= renderCountdownPill((string)$room['match_datetime']) ?>
                    <?php endif; ?>
                </div>
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Server / Lobby</span>
                    <div class="room-detail-info__lobby-row">
                        <span class="room-detail-info__value room-detail-info__value--truncate" title="<?= e($room['location_server']) ?>">
                            <i class="fa-solid fa-server room-detail-info__icon--blue" aria-hidden="true"></i>
                            <?= e($room['location_server']) ?>
                        </span>
                        <button type="button" class="room-detail-lobby-copy" data-copy-lobby="<?= e($room['location_server']) ?>" title="Salin kode lobby" aria-label="Salin kode lobby">
                            <i class="fa-regular fa-copy" aria-hidden="true"></i>
                            <span>Salin</span>
                        </button>
                    </div>
                </div>
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Kapasitas Roster</span>
                    <span class="room-detail-info__value font-mono-num">
                        <i class="fa-solid fa-users room-detail-info__icon--green" aria-hidden="true"></i>
                        <span data-countup="<?= $filledCount ?>"><?= $filledCount ?></span> / <?= max(1, $totalSlots) ?> Pemain
                    </span>
                </div>
            </div>
        </div>

        <div class="room-detail-host">
            <div class="room-detail-host__profile">
                <div class="room-detail-host__avatar">
                    <?php $hostAvatarUrl = avatarUrl($room['host_avatar'] ?? null); ?>
                    <?php if ($hostAvatarUrl !== null): ?>
                        <img src="<?= e($hostAvatarUrl) ?>" alt="Foto <?= e($room['host_name']) ?>" class="avatar-img">
                    <?php else: ?>
                        <?= e(initialOf($room['host_name'])) ?>
                    <?php endif; ?>
                </div>
                <div>
                    <span class="room-detail-host__label font-mono-num"><?= $isTournament ? 'Penyelenggara' : 'Host Room' ?></span>
                    <p class="room-detail-host__name">
                        <a href="player.php?id=<?= (int)$room['host_id'] ?>" data-player-drawer="<?= (int)$room['host_id'] ?>" class="room-detail-host__name-link"><?= e($room['host_name']) ?></a>
                    </p>
                    <p class="room-detail-host__mmr <?= e($hostBadge['text']) ?> font-mono-num"><?= (int)$room['host_mmr'] ?> MMR &middot; <?= e($hostBadge['tier']) ?></p>
                </div>
            </div>

            <?php if (!$currentUser): ?>
                <a href="login.php" class="room-detail-contact room-detail-contact--login">
                    <i class="fa-solid fa-lock room-detail-contact__icon room-detail-contact__icon--muted" aria-hidden="true"></i>
                    <span>Masuk untuk gabung Voice Discord</span>
                </a>
            <?php else: ?>
                <a href="<?= e(DISCORD_VOICE_URL) ?>" target="_blank" rel="noopener noreferrer" class="room-detail-contact room-detail-contact--discord">
                    <i class="fa-brands fa-discord room-detail-contact__icon" aria-hidden="true"></i>
                    <span>Gabung Voice Discord</span>
                </a>
                <?php if (trim((string)$room['host_contact']) !== ''): ?>
                    <p class="room-detail-host__contact">
                        <i class="fa-solid fa-address-card" aria-hidden="true"></i>
                        <span>Kontak Host: <strong><?= e((string)$room['host_contact']) ?></strong></span>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<div data-live-region="result">
<?php if ($matchResult): ?>
<section class="room-detail-result" data-match-result>
    <div class="room-detail-result__inner">
        <?php if ($myVerdict !== ''):
            $myDelta = $mmrApplied ? getMmrDelta((string)$matchResult['winner_side'], $myTeamSide) + ((int)($matchResult['mvp_player_id'] ?? 0) === (int)$currentUser['id'] ? (int)MMR_MVP_BONUS : 0) : 0;
            ?>
            <div class="ah-verdict ah-verdict--<?= $myVerdict ?>" role="status" <?= $myVerdict === 'win' ? 'data-celebrate="win" data-room="' . (int)$room['id'] . '"' : '' ?>>
                <i class="fa-solid <?= $myVerdict === 'win' ? 'fa-trophy' : ($myVerdict === 'loss' ? 'fa-flag' : 'fa-handshake') ?>" aria-hidden="true"></i>
                <span><?= $myVerdict === 'win' ? 'Kamu Menang!' : ($myVerdict === 'loss' ? 'Kamu Kalah - Bangkit Lagi!' : 'Hasil Seri') ?></span>
                <?php if ($mmrApplied && $myDelta !== 0): ?>
                    <span class="font-mono-num" data-countup="<?= $myDelta ?>" data-prefix="<?= $myDelta > 0 ? '+' : '' ?>" data-suffix=" MMR"><?= sprintf('%+d', $myDelta) ?> MMR</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <span class="room-detail-result__badge font-mono-num">
            <i class="fa-solid fa-trophy room-detail-result__badge-icon" aria-hidden="true"></i><?= $isTournament ? 'Final Scoreboard' : 'Mabar Selesai' ?>
        </span>
        <?php if (!$isTournament): ?>
            <p class="room-detail-result__done">Mabar ini sudah selesai dan tercatat di riwayat, tanpa skor.</p>
        <?php else: ?>
        <div class="room-detail-result__scores">
            <div class="room-detail-result__team <?= $matchResult['winner_side'] === 'Tim A' ? 'room-detail-result__team--winner' : '' ?>">
                <p class="room-detail-result__team-name room-detail-result__team-name--a">Tim A</p>
                <p class="room-detail-result__score font-mono-num" data-countup="<?= (int)$matchResult['score_team_a'] ?>"><?= (int)$matchResult['score_team_a'] ?></p>
                <?php if ($mmrApplied): $deltaA = getMmrDelta((string)$matchResult['winner_side'], 'Tim A'); ?>
                    <span class="room-detail-result__delta font-mono-num <?= $deltaA > 0 ? 'room-detail-result__delta--gain' : 'room-detail-result__delta--loss' ?>"><?= sprintf('%+d', $deltaA) ?> MMR</span>
                <?php endif; ?>
            </div>

            <div>
                <span class="room-detail-result__versus-label font-mono-num">VS</span>
                <span class="room-detail-result__versus-winner"><?= $matchResult['winner_side'] === 'Draw' ? 'DRAW' : e($matchResult['winner_side']) . ' WIN' ?></span>
            </div>

            <div class="room-detail-result__team <?= $matchResult['winner_side'] === 'Tim B' ? 'room-detail-result__team--winner' : '' ?>">
                <p class="room-detail-result__team-name room-detail-result__team-name--b">Tim B</p>
                <p class="room-detail-result__score font-mono-num" data-countup="<?= (int)$matchResult['score_team_b'] ?>"><?= (int)$matchResult['score_team_b'] ?></p>
                <?php if ($mmrApplied): $deltaB = getMmrDelta((string)$matchResult['winner_side'], 'Tim B'); ?>
                    <span class="room-detail-result__delta font-mono-num <?= $deltaB > 0 ? 'room-detail-result__delta--gain' : 'room-detail-result__delta--loss' ?>"><?= sprintf('%+d', $deltaB) ?> MMR</span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!empty($matchResult['mvp_player_id']) && !empty($matchResult['mvp_name'])): ?>
            <p class="room-detail-result__mvp">
                <i class="fa-solid fa-star room-detail-result__mvp-icon" aria-hidden="true"></i>
                <span>MVP:
                    <a href="player.php?id=<?= (int)$matchResult['mvp_player_id'] ?>" data-player-drawer="<?= (int)$matchResult['mvp_player_id'] ?>" class="room-detail-result__mvp-link"><?= e($matchResult['mvp_name']) ?></a>
                </span>
                <?php if ($mmrApplied): ?>
                    <span class="room-detail-result__mvp-bonus font-mono-num">+<?= (int)MMR_MVP_BONUS ?> MMR</span>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php if (!empty($matchResult['match_notes'])): ?>
            <p class="room-detail-result__notes">"<?= e($matchResult['match_notes']) ?>"</p>
        <?php endif; ?>
        <?php if (!$mmrApplied): ?>
            <p class="room-detail-result__note">
                <i class="fa-solid fa-circle-info room-detail-result__note-icon" aria-hidden="true"></i><?= $isTournament ? 'Pertandingan ini tidak mengubah MMR karena salah satu tim tidak memiliki pemain terdaftar.' : 'Mabar tidak menghasilkan poin MMR. Hasilnya hanya tercatat di riwayat.' ?>
            </p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>
</div>

<section class="room-detail-lineup" aria-label="Lineup dan slot role">
    <div class="room-detail-lineup__header">
        <h2 class="room-detail-lineup__title">Lineup &amp; Slot Role</h2>
        <?php if ($userAlreadyJoinedSlotId !== null && !$roomLocked): ?>
            <span class="room-detail-lineup__hint">Klik <strong class="room-detail-lineup__hint-strong">Pindah</strong> pada slot kosong jika ingin berganti role</span>
        <?php endif; ?>
    </div>

    <div data-live-region="lineup">
    <?php if (!$isTournament): ?>
    <div class="room-detail-lineup__teams room-detail-lineup__teams--single">
        <div class="room-detail-team room-detail-team--a room-detail-team--mabar">
            <div class="room-detail-team__header">
                <div class="room-detail-team__heading">
                    <span class="room-detail-team__dot"></span>
                    <h3 class="room-detail-team__name">Skuad Mabar &middot; <?= e($room['category_name']) ?></h3>
                </div>
                <span class="room-detail-team__count font-mono-num"><?= $filledCount ?> / <?= count($lineupSlotsA) ?> Terisi</span>
            </div>
            <div class="mabar-lobby-grid" style="--lobby-cols: <?= min(5, max(2, count($lineupSlotsA))) ?>">
                <?php foreach ($lineupSlotsA as $idx => $slot) { $renderMabarBanner($slot, $idx + 1); } ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="room-detail-lineup__teams">
        <div class="room-detail-team room-detail-team--a">
            <div class="room-detail-team__header">
                <div class="room-detail-team__heading">
                    <span class="room-detail-team__dot"></span>
                    <h3 class="room-detail-team__name">Skuad Tim A</h3>
                </div>
                <span class="room-detail-team__count font-mono-num"><?= count($lineupSlotsA) ?> Slot</span>
            </div>
            <div class="room-detail-team__slots">
                <?php foreach ($lineupSlotsA as $slot) { $renderSlot($slot); } ?>
            </div>
        </div>

        <div class="room-detail-team room-detail-team--b">
            <div class="room-detail-team__header">
                <div class="room-detail-team__heading">
                    <span class="room-detail-team__dot"></span>
                    <h3 class="room-detail-team__name">Skuad Tim B</h3>
                </div>
                <span class="room-detail-team__count font-mono-num"><?= count($teamBSlots) ?> Slot</span>
            </div>
            <div class="room-detail-team__slots">
                <?php if (count($teamBSlots) === 0): ?>
                    <p class="room-detail-team__empty">Belum ada slot untuk Tim B.</p>
                <?php else: ?>
                    <?php foreach ($teamBSlots as $slot) { $renderSlot($slot); } ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    </div>
</section>

<?php if ($matchResult): ?>
<section class="ah-section" aria-labelledby="evidence-title">
    <div data-live-region="evidence">
        <div class="ah-section__head">
            <h2 class="ah-section__title" id="evidence-title"><i class="fa-solid fa-camera-retro" aria-hidden="true"></i>Bukti Pertandingan</h2>
            <?php if ($currentUser && $canDispute[0]): ?>
                <a href="dispute.php?room_id=<?= (int)$room['id'] ?>" class="ah-btn ah-btn--ghost ah-btn--sm"><i class="fa-solid fa-flag" aria-hidden="true"></i>Ajukan Dispute</a>
            <?php endif; ?>
        </div>

        <?php if (count($matchEvidence) === 0): ?>
            <p class="ah-hint" style="color:var(--ah-text-faint);font-size:.8rem;margin:0 0 1rem">Belum ada bukti terlampir. Host dapat melampirkan tangkapan layar skor saat menyimpan hasil.</p>
        <?php else: ?>
            <div class="ah-evidence-grid">
                <?php foreach ($matchEvidence as $ev): ?>
                    <?php if ($ev['kind'] === 'image'): ?>
                        <div class="ah-evidence">
                            <img class="ah-evidence__thumb" src="<?= e($ev['path']) ?>" alt="Bukti dari <?= e((string)$ev['user_name']) ?>" loading="lazy">
                            <a class="ah-evidence__open" href="<?= e($ev['path']) ?>" data-lightbox="evidence" data-caption="<?= e(($ev['caption'] !== '' ? $ev['caption'] . ' - ' : '') . 'oleh ' . (string)$ev['user_name']) ?>" aria-label="Perbesar bukti dari <?= e((string)$ev['user_name']) ?>"></a>
                            <span class="ah-evidence__cap"><?= e($ev['caption'] !== '' ? $ev['caption'] : 'oleh ' . (string)$ev['user_name']) ?></span>
                        </div>
                    <?php else: ?>
                        <a class="ah-evidence ah-evidence--link" href="<?= e($ev['path']) ?>" target="_blank" rel="noopener noreferrer nofollow">
                            <i class="fa-solid fa-link" aria-hidden="true"></i>
                            <strong><?= e(evidenceHostLabel((string)$ev['path'])) ?></strong>
                            <span class="ah-evidence__cap" style="padding:0"><?= e($ev['caption'] !== '' ? $ev['caption'] : 'Tautan bukti') ?></span>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($currentUser && !$canDispute[0] && $canDispute[1] !== '' && count($disputeList) === 0 && $myTeamSide !== ''): ?>
            <p class="ah-hint" style="color:var(--ah-text-faint);font-size:.75rem;margin:1rem 0 0"><i class="fa-solid fa-circle-info" aria-hidden="true"></i> <?= e($canDispute[1]) ?></p>
        <?php endif; ?>

        <?php if (count($disputeList) > 0): ?>
            <h3 class="ah-pcard__label" style="margin-top:1.5rem">Dispute <?= $isHostOrAdmin ? 'pada room ini' : 'milikmu' ?></h3>
            <?php foreach ($disputeList as $d): $dEv = getRoomEvidence($conn, $roomId, (int)$d['id']); ?>
                <article class="ah-dispute">
                    <div class="ah-dispute__head">
                        <span class="ah-dispute__reason"><?= e(DISPUTE_REASONS[$d['reason']] ?? $d['reason']) ?></span>
                        <span class="ah-pill ah-pill--<?= e($d['status']) ?>"><?= e(DISPUTE_STATUSES[$d['status']] ?? $d['status']) ?></span>
                    </div>
                    <p class="ah-dispute__meta">Oleh <?= e($d['reporter_name']) ?> &middot; <?= e(timeAgo((string)$d['created_at'])) ?></p>
                    <p class="ah-dispute__text"><?= e($d['description']) ?></p>
                    <?php if (count($dEv) > 0): ?>
                        <div class="ah-evidence-grid" style="margin-top:.75rem">
                            <?php foreach ($dEv as $ev): ?>
                                <?php if ($ev['kind'] === 'image'): ?>
                                    <div class="ah-evidence"><img class="ah-evidence__thumb" src="<?= e($ev['path']) ?>" alt="Bukti dispute" loading="lazy"><a class="ah-evidence__open" href="<?= e($ev['path']) ?>" data-lightbox="dispute-<?= (int)$d['id'] ?>" data-caption="Bukti dispute oleh <?= e($d['reporter_name']) ?>" aria-label="Perbesar bukti dispute"></a></div>
                                <?php else: ?>
                                    <a class="ah-evidence ah-evidence--link" href="<?= e($ev['path']) ?>" target="_blank" rel="noopener noreferrer nofollow"><i class="fa-solid fa-link" aria-hidden="true"></i><strong><?= e(evidenceHostLabel((string)$ev['path'])) ?></strong></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($d['admin_note'])): ?>
                        <p class="ah-dispute__note"><strong>Catatan admin<?= !empty($d['handler_name']) ? ' (' . e($d['handler_name']) . ')' : '' ?>:</strong> <?= e($d['admin_note']) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<section class="room-detail-comments" aria-labelledby="comments-title">
    <h2 class="room-detail-comments__title" id="comments-title">
        <i class="fa-regular fa-comments room-detail-comments__title-icon" aria-hidden="true"></i>Ruang Koordinasi
    </h2>

    <div data-live-region="comments">
    <div class="room-detail-comments__list" data-comment-list role="log" aria-live="off" tabindex="0" aria-label="Riwayat pesan koordinasi">
        <?php if (count($comments) === 0): ?>
            <p class="room-detail-comments__empty">Belum ada pesan koordinasi di room ini.</p>
        <?php else: ?>
            <?php foreach ($comments as $com):
                $cBadge = getTierBadge((int)$com['user_mmr']);
            ?>
                <div class="room-detail-comment" data-comment-id="<?= (int)$com['id'] ?>" data-comment-author="<?= e($com['user_name']) ?>" data-comment-user="<?= (int)$com['user_id'] ?>">
                    <div class="room-detail-comment__head">
                        <div class="room-detail-comment__author">
                            <?php $commentAvatar = avatarUrl($com['user_avatar'] ?? null); ?>
                            <span class="room-detail-comment__avatar">
                                <?php if ($commentAvatar !== null): ?>
                                    <img src="<?= e($commentAvatar) ?>" alt="" class="avatar-img">
                                <?php else: ?>
                                    <?= e(initialOf((string)$com['user_name'])) ?>
                                <?php endif; ?>
                            </span>
                            <a href="player.php?id=<?= (int)$com['user_id'] ?>" data-player-drawer="<?= (int)$com['user_id'] ?>" class="room-detail-comment__name"><?= e($com['user_name']) ?></a>
                            <span class="room-detail-comment__mmr font-mono-num <?= e($cBadge['bg']) ?> <?= e($cBadge['text']) ?>"><?= (int)$com['user_mmr'] ?> MMR</span>
                            <?php if ((int)$com['user_id'] === (int)$room['host_id']): ?>
                                <span class="room-detail-tag font-mono-num">HOST</span>
                            <?php endif; ?>
                        </div>
                        <span class="room-detail-comment__time"><?= date('d M H:i', strtotime($com['created_at'])) ?></span>
                    </div>
                    <p class="room-detail-comment__message"><?= e($com['message']) ?></p>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    </div>

    <?php if ($currentUser): ?>
        <form method="POST" action="slot_action.php" class="room-detail-comment-form" data-ajax data-ajax-reset>
            <input type="hidden" name="action" value="post_comment">
            <?= csrfField() ?>
            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
            <label for="comment-message" class="ah-sr-only">Pesan koordinasi</label>
            <input type="text" id="comment-message" name="message" required maxlength="<?= (int)FIELD_MAX['comment'] ?>" autocomplete="off"
                   placeholder="Tulis pesan koordinasi tim..." class="room-detail-comment-form__input">
            <button type="submit" class="room-detail-comment-form__submit">
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                <span>Kirim</span>
            </button>
        </form>
    <?php else: ?>
        <div class="room-detail-comments__login">
            <a href="login.php" class="room-detail-comments__login-link">Masuk</a> untuk mengirim pesan koordinasi.
        </div>
    <?php endif; ?>
</section>

</div>

<script>
document.addEventListener('click', function (ev) {
    var btn = ev.target.closest && ev.target.closest('[data-copy-lobby]');
    if (!btn) { return; }
    var text = btn.getAttribute('data-copy-lobby') || '';
    if (!text) { return; }
    var done = function () {
        var orig = btn.innerHTML;
        btn.classList.add('is-copied');
        btn.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i><span>Disalin</span>';
        if (window.AH && typeof window.AH.toast === 'function') {
            window.AH.toast('Kode lobby disalin: ' + text, 'success');
        }
        setTimeout(function () { btn.classList.remove('is-copied'); btn.innerHTML = orig; }, 1800);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(done).catch(function () {});
    } else {
        var ta = document.createElement('textarea');
        ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); done(); } catch (e) {}
        document.body.removeChild(ta);
    }
});
</script>

<?php require_once __DIR__ . '/footer.php'; ?>