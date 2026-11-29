<?php

require_once __DIR__ . '/database.php';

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
        u.mmr_points AS host_mmr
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
        u.mmr_points AS player_mmr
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

$mmrApplied = $matchResult && matchAwardsMmr($teamASlots, $teamBSlots);

$comments = [];
$sqlCom = "
    SELECT
        rc.id,
        rc.message,
        rc.created_at,
        u.id AS user_id,
        u.name AS user_name,
        u.mmr_points AS user_mmr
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

$waPhone = getWhatsAppNumber((string)$room['host_contact']);
$waText = rawurlencode("Halo " . $room['host_name'] . ", saya dari ArenaHub ingin konfirmasi di room: " . $room['title']);
$waUrl = $waPhone !== '' ? "https://wa.me/{$waPhone}?text={$waText}" : '';

$statusStyle = match ($room['status']) {
    'open'     => 'room-detail-status--open',
    'full'     => 'room-detail-status--full',
    'finished' => 'room-detail-status--finished',
    default    => 'room-detail-status--cancelled',
};

$pageTitle = $room['title'];
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="room_detail.css">

<div class="room-detail-toolbar">
    <a href="index.php" class="room-detail-toolbar__back">
        <i class="fa-solid fa-arrow-left"></i>
        <span>Explore Arena</span>
    </a>

    <?php if ($isHostOrAdmin): ?>
        <div class="room-detail-toolbar__actions">
            <?php if (!$roomLocked): ?>
                <a href="room_edit.php?id=<?= (int)$room['id'] ?>" class="room-detail-button room-detail-button--secondary">
                    <i class="fa-solid fa-pen-to-square room-detail-button__icon--accent"></i>
                    <span>Edit Room</span>
                </a>
                <a href="match_finish.php?room_id=<?= (int)$room['id'] ?>" class="room-detail-button room-detail-button--success">
                    <i class="fa-solid fa-flag-checkered"></i>
                    <span>Input Skor Akhir</span>
                </a>
            <?php endif; ?>

            <form method="POST" action="slot_action.php" onsubmit="return confirm('Hapus room ini secara permanen?');">
                <input type="hidden" name="action" value="delete_room">
                <?= csrfField() ?>
                <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                <button type="submit" class="room-detail-button room-detail-button--danger" title="Hapus Room">
                    <i class="fa-solid fa-trash-can"></i>
                </button>
            </form>
        </div>
    <?php endif; ?>
</div>

<section class="room-detail-hero">
    <div class="room-detail-hero__grid">
        <div class="room-detail-hero__main">
            <div class="room-detail-hero__badges">
                <span class="room-detail-hero__category">
                    <i class="<?= e($room['icon_class']) ?>"></i>
                    <span><?= e($room['category_name']) ?></span>
                </span>
                <span class="room-detail-status font-mono-num <?= $statusStyle ?>">
                    <?= e($room['status']) ?>
                </span>
            </div>

            <h1 class="room-detail-hero__title">
                <?= e($room['title']) ?>
            </h1>

            <div class="room-detail-info">
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Waktu Tanding</span>
                    <span class="room-detail-info__value">
                        <i class="fa-regular fa-clock room-detail-info__icon--blue"></i>
                        <?= date('d M Y, H:i', strtotime($room['match_datetime'])) ?> WIB
                    </span>
                    <?php if (!isRoomLocked((string)$room['status'])): ?>
                        <span class="room-detail-info__countdown"><?= e(timeUntilLabel((string)$room['match_datetime'])) ?></span>
                    <?php endif; ?>
                </div>
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Server / Lobby</span>
                    <span class="room-detail-info__value room-detail-info__value--truncate">
                        <i class="fa-solid fa-server room-detail-info__icon--blue"></i>
                        <?= e($room['location_server']) ?>
                    </span>
                </div>
                <div class="room-detail-info__item">
                    <span class="room-detail-info__label">Kapasitas Roster</span>
                    <span class="room-detail-info__value font-mono-num">
                        <i class="fa-solid fa-users room-detail-info__icon--green"></i>
                        <?= $filledCount ?> / <?= max(1, $totalSlots) ?> Pemain
                    </span>
                </div>
            </div>
        </div>

        <div class="room-detail-host">
            <div class="room-detail-host__profile">
                <div class="room-detail-host__avatar">
                    <?= e(initialOf($room['host_name'])) ?>
                </div>
                <div>
                    <span class="room-detail-host__label font-mono-num">Host Room</span>
                    <p class="room-detail-host__name">
                        <a href="player.php?id=<?= (int)$room['host_id'] ?>" class="room-detail-host__name-link"><?= e($room['host_name']) ?></a>
                    </p>
                    <p class="room-detail-host__mmr <?= e($hostBadge['text']) ?> font-mono-num">
                        <?= (int)$room['host_mmr'] ?> MMR &middot; <?= e($hostBadge['tier']) ?>
                    </p>
                </div>
            </div>

            <?php if (!$currentUser): ?>
                <a href="login.php" class="room-detail-contact room-detail-contact--login">
                    <i class="fa-solid fa-lock room-detail-contact__icon room-detail-contact__icon--muted"></i>
                    <span>Masuk untuk melihat kontak host</span>
                </a>
            <?php elseif ($waUrl !== ''): ?>
                <a
                    href="<?= e($waUrl) ?>"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="room-detail-contact room-detail-contact--whatsapp"
                >
                    <i class="fa-brands fa-whatsapp room-detail-contact__icon"></i>
                    <span>Chat Host (<?= e($room['host_contact']) ?>)</span>
                </a>
            <?php elseif (trim((string)$room['host_contact']) !== ''): ?>
                <div class="room-detail-contact room-detail-contact--info">
                    <i class="fa-solid fa-address-book room-detail-contact__icon room-detail-contact__icon--blue"></i>
                    <span>Kontak Host: <strong class="room-detail-contact__value font-mono-num"><?= e($room['host_contact']) ?></strong></span>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($matchResult): ?>
<section class="room-detail-result">
    <div class="room-detail-result__inner">
        <span class="room-detail-result__badge font-mono-num">
            <i class="fa-solid fa-trophy room-detail-result__badge-icon"></i>Final Scoreboard
        </span>
        <div class="room-detail-result__scores">
            <div class="room-detail-result__team <?= $matchResult['winner_side'] === 'Tim A' ? 'room-detail-result__team--winner' : '' ?>">
                <p class="room-detail-result__team-name room-detail-result__team-name--a">Tim A</p>
                <p class="room-detail-result__score font-mono-num"><?= (int)$matchResult['score_team_a'] ?></p>
                <?php if ($mmrApplied): $deltaA = getMmrDelta((string)$matchResult['winner_side'], 'Tim A'); ?>
                    <span class="room-detail-result__delta font-mono-num <?= $deltaA > 0 ? 'room-detail-result__delta--gain' : 'room-detail-result__delta--loss' ?>"><?= sprintf('%+d', $deltaA) ?> MMR</span>
                <?php endif; ?>
            </div>

            <div>
                <span class="room-detail-result__versus-label font-mono-num">VS</span>
                <span class="room-detail-result__versus-winner">
                    <?= $matchResult['winner_side'] === 'Draw' ? 'DRAW' : e($matchResult['winner_side']) . ' WIN' ?>
                </span>
            </div>

            <div class="room-detail-result__team <?= $matchResult['winner_side'] === 'Tim B' ? 'room-detail-result__team--winner' : '' ?>">
                <p class="room-detail-result__team-name room-detail-result__team-name--b">Tim B</p>
                <p class="room-detail-result__score font-mono-num"><?= (int)$matchResult['score_team_b'] ?></p>
                <?php if ($mmrApplied): $deltaB = getMmrDelta((string)$matchResult['winner_side'], 'Tim B'); ?>
                    <span class="room-detail-result__delta font-mono-num <?= $deltaB > 0 ? 'room-detail-result__delta--gain' : 'room-detail-result__delta--loss' ?>"><?= sprintf('%+d', $deltaB) ?> MMR</span>
                <?php endif; ?>
            </div>
        </div>
        <?php if (!empty($matchResult['mvp_player_id']) && !empty($matchResult['mvp_name'])): ?>
            <p class="room-detail-result__mvp">
                <i class="fa-solid fa-star room-detail-result__mvp-icon"></i>
                <span>MVP:
                    <a href="player.php?id=<?= (int)$matchResult['mvp_player_id'] ?>" class="room-detail-result__mvp-link"><?= e($matchResult['mvp_name']) ?></a>
                </span>
            </p>
        <?php endif; ?>
        <?php if (!empty($matchResult['match_notes'])): ?>
            <p class="room-detail-result__notes">
                "<?= e($matchResult['match_notes']) ?>"
            </p>
        <?php endif; ?>
        <?php if (!$mmrApplied): ?>
            <p class="room-detail-result__note">
                <i class="fa-solid fa-circle-info room-detail-result__note-icon"></i>Pertandingan ini tidak mengubah MMR karena salah satu tim tidak memiliki pemain terdaftar.
            </p>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<section class="room-detail-lineup">
    <div class="room-detail-lineup__header">
        <h2 class="room-detail-lineup__title">Lineup &amp; Slot Role</h2>
        <?php if ($userAlreadyJoinedSlotId !== null && !$roomLocked): ?>
            <span class="room-detail-lineup__hint">
                Klik <strong class="room-detail-lineup__hint-strong">Pindah</strong> pada slot kosong jika ingin berganti role
            </span>
        <?php endif; ?>
    </div>

    <div class="room-detail-lineup__teams">
        <div class="room-detail-team room-detail-team--a">
            <div class="room-detail-team__header">
                <div class="room-detail-team__heading">
                    <span class="room-detail-team__dot"></span>
                    <h3 class="room-detail-team__name">Skuad Tim A</h3>
                </div>
                <span class="room-detail-team__count font-mono-num"><?= count($teamASlots) ?> Slot</span>
            </div>

            <div class="room-detail-team__slots">
                <?php foreach ($teamASlots as $slot): ?>
                    <?php
                    $isOccupied = ($slot['player_id'] !== null);
                    $isMySlot = $currentUser && ((int)$slot['player_id'] === (int)$currentUser['id']);
                    $pBadge = $isOccupied ? getTierBadge((int)$slot['player_mmr']) : null;
                    ?>
                    <div class="room-detail-slot <?= $isOccupied ? 'room-detail-slot--filled' : 'room-detail-slot--empty' ?>">
                        <div class="room-detail-slot__info">
                            <div class="room-detail-slot__avatar <?= $isOccupied ? 'room-detail-slot__avatar--filled' : 'room-detail-slot__avatar--empty' ?>">
                                <i class="fa-solid <?= $isOccupied ? 'fa-user-check' : 'fa-plus' ?>"></i>
                            </div>
                            <div>
                                <div class="room-detail-slot__role-row">
                                    <span class="room-detail-slot__role">
                                        <?= e($slot['role_needed']) ?>
                                    </span>
                                    <?php if ($isOccupied && (int)$slot['player_id'] === (int)$room['host_id']): ?>
                                        <span class="room-detail-tag font-mono-num">HOST</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($isOccupied): ?>
                                    <p class="room-detail-slot__player">
                                        <a href="player.php?id=<?= (int)$slot['player_id'] ?>" class="room-detail-slot__player-link"><?= e($slot['player_name']) ?></a>
                                        <?php if ($matchResult && (int)$matchResult['mvp_player_id'] === (int)$slot['player_id']): ?>
                                            <span class="room-detail-tag room-detail-tag--mvp font-mono-num"><i class="fa-solid fa-star room-detail-tag__icon"></i>MVP</span>
                                        <?php endif; ?>
                                    </p>
                                    <p class="room-detail-slot__mmr font-mono-num <?= e($pBadge['text']) ?>">
                                        <?= (int)$slot['player_mmr'] ?> MMR &middot; <?= e($pBadge['tier']) ?>
                                    </p>
                                <?php else: ?>
                                    <p class="room-detail-slot__available font-mono-num">AVAILABLE</p>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <?php if (!$isOccupied && !$roomLocked): ?>
                                <?php if ($currentUser): ?>
                                    <?php if ($userAlreadyJoinedSlotId === null): ?>
                                        <form method="POST" action="slot_action.php">
                                            <input type="hidden" name="action" value="claim_slot">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                            <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                            <button type="submit" class="room-detail-slot__button room-detail-slot__button--claim">
                                                Ambil Slot
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="slot_action.php">
                                            <input type="hidden" name="action" value="switch_slot">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                            <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                            <button type="submit" class="room-detail-slot__button room-detail-slot__button--switch">
                                                Pindah
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <a href="login.php" class="room-detail-slot__button room-detail-slot__button--login">
                                        Masuk
                                    </a>
                                <?php endif; ?>
                            <?php elseif ($isMySlot && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                                <form method="POST" action="slot_action.php">
                                    <input type="hidden" name="action" value="leave_slot">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                    <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                    <button type="submit" class="room-detail-slot__button room-detail-slot__button--leave">
                                        Lepas
                                    </button>
                                </form>
                            <?php elseif ($isOccupied && $isHostOrAdmin && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                                <form method="POST" action="slot_action.php">
                                    <input type="hidden" name="action" value="kick_slot">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                    <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                    <button type="submit" class="room-detail-slot__button room-detail-slot__button--kick" title="Kosongkan Slot">
                                        <i class="fa-solid fa-user-xmark"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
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
                    <p class="room-detail-team__empty">
                        Mode Mabar Satu Tim (Seluruh slot berada di Skuad Tim A).
                    </p>
                <?php else: ?>
                    <?php foreach ($teamBSlots as $slot): ?>
                        <?php
                        $isOccupied = ($slot['player_id'] !== null);
                        $isMySlot = $currentUser && ((int)$slot['player_id'] === (int)$currentUser['id']);
                        $pBadge = $isOccupied ? getTierBadge((int)$slot['player_mmr']) : null;
                        ?>
                        <div class="room-detail-slot <?= $isOccupied ? 'room-detail-slot--filled' : 'room-detail-slot--empty' ?>">
                            <div class="room-detail-slot__info">
                                <div class="room-detail-slot__avatar <?= $isOccupied ? 'room-detail-slot__avatar--filled' : 'room-detail-slot__avatar--empty' ?>">
                                    <i class="fa-solid <?= $isOccupied ? 'fa-user-check' : 'fa-plus' ?>"></i>
                                </div>
                                <div>
                                    <div class="room-detail-slot__role-row">
                                        <span class="room-detail-slot__role">
                                            <?= e($slot['role_needed']) ?>
                                        </span>
                                        <?php if ($isOccupied && (int)$slot['player_id'] === (int)$room['host_id']): ?>
                                            <span class="room-detail-tag font-mono-num">HOST</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isOccupied): ?>
                                        <p class="room-detail-slot__player">
                                            <a href="player.php?id=<?= (int)$slot['player_id'] ?>" class="room-detail-slot__player-link"><?= e($slot['player_name']) ?></a>
                                            <?php if ($matchResult && (int)$matchResult['mvp_player_id'] === (int)$slot['player_id']): ?>
                                                <span class="room-detail-tag room-detail-tag--mvp font-mono-num"><i class="fa-solid fa-star room-detail-tag__icon"></i>MVP</span>
                                            <?php endif; ?>
                                        </p>
                                        <p class="room-detail-slot__mmr font-mono-num <?= e($pBadge['text']) ?>">
                                            <?= (int)$slot['player_mmr'] ?> MMR &middot; <?= e($pBadge['tier']) ?>
                                        </p>
                                    <?php else: ?>
                                        <p class="room-detail-slot__available font-mono-num">AVAILABLE</p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div>
                                <?php if (!$isOccupied && !$roomLocked): ?>
                                    <?php if ($currentUser): ?>
                                        <?php if ($userAlreadyJoinedSlotId === null): ?>
                                            <form method="POST" action="slot_action.php">
                                                <input type="hidden" name="action" value="claim_slot">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                                <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                                <button type="submit" class="room-detail-slot__button room-detail-slot__button--claim">
                                                    Ambil Slot
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <form method="POST" action="slot_action.php">
                                                <input type="hidden" name="action" value="switch_slot">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                                <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                                <button type="submit" class="room-detail-slot__button room-detail-slot__button--switch">
                                                    Pindah
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <a href="login.php" class="room-detail-slot__button room-detail-slot__button--login">
                                            Masuk
                                        </a>
                                    <?php endif; ?>
                                <?php elseif ($isMySlot && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                                    <form method="POST" action="slot_action.php">
                                        <input type="hidden" name="action" value="leave_slot">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                        <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                        <button type="submit" class="room-detail-slot__button room-detail-slot__button--leave">
                                            Lepas
                                        </button>
                                    </form>
                                <?php elseif ($isOccupied && $isHostOrAdmin && !$roomLocked && (int)$slot['player_id'] !== (int)$room['host_id']): ?>
                                    <form method="POST" action="slot_action.php">
                                        <input type="hidden" name="action" value="kick_slot">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
                                        <input type="hidden" name="slot_id" value="<?= (int)$slot['id'] ?>">
                                        <button type="submit" class="room-detail-slot__button room-detail-slot__button--kick" title="Kosongkan Slot">
                                            <i class="fa-solid fa-user-xmark"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<section class="room-detail-comments">
    <h2 class="room-detail-comments__title">
        <i class="fa-regular fa-comments room-detail-comments__title-icon"></i>Ruang Koordinasi
    </h2>

    <div class="room-detail-comments__list">
        <?php if (count($comments) === 0): ?>
            <p class="room-detail-comments__empty">
                Belum ada pesan koordinasi di room ini.
            </p>
        <?php else: ?>
            <?php foreach ($comments as $com): 
                $cBadge = getTierBadge((int)$com['user_mmr']);
            ?>
                <div class="room-detail-comment">
                    <div class="room-detail-comment__head">
                        <div class="room-detail-comment__author">
                            <a href="player.php?id=<?= (int)$com['user_id'] ?>" class="room-detail-comment__name"><?= e($com['user_name']) ?></a>
                            <span class="room-detail-comment__mmr font-mono-num <?= e($cBadge['bg']) ?> <?= e($cBadge['text']) ?>">
                                <?= (int)$com['user_mmr'] ?> MMR
                            </span>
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

    <?php if ($currentUser): ?>
        <form method="POST" action="slot_action.php" class="room-detail-comment-form">
            <input type="hidden" name="action" value="post_comment">
            <?= csrfField() ?>
            <input type="hidden" name="room_id" value="<?= (int)$room['id'] ?>">
            <input
                type="text"
                name="message"
                required
                maxlength="<?= (int)FIELD_MAX['comment'] ?>"
                placeholder="Tulis pesan koordinasi tim..."
                class="room-detail-comment-form__input"
            >
            <button type="submit" class="room-detail-comment-form__submit">
                <i class="fa-solid fa-paper-plane"></i>
                <span>Kirim</span>
            </button>
        </form>
    <?php else: ?>
        <div class="room-detail-comments__login">
            <a href="login.php" class="room-detail-comments__login-link">Masuk</a> untuk mengirim pesan koordinasi.
        </div>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>