<?php

require_once __DIR__ . '/database.php';

$currentUser = getCurrentUser($conn);

$categories = [];
$resCat = mysqli_query($conn, "SELECT id, name, category_type, icon_class FROM categories ORDER BY id ASC");
if ($resCat) {
    while ($row = mysqli_fetch_assoc($resCat)) {
        $categories[] = $row;
    }
}

$statOpenRooms = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM rooms WHERE status = 'open'"))['c'] ?? 0);
$statTotalPlayers = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'user'"))['c'] ?? 0);
$statFinishedMatches = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM rooms WHERE status = 'finished'"))['c'] ?? 0);

$recommendedRooms = [];
if ($currentUser) {
    $favRole = $currentUser['fav_role'];
    $uid = (int)$currentUser['id'];

    $sqlRec = "
        SELECT DISTINCT
            r.id,
            r.title,
            r.match_datetime,
            r.location_server,
            r.max_slots,
            r.status,
            c.name AS category_name,
            c.icon_class,
            u.name AS host_name
        FROM rooms r
        INNER JOIN room_slots rs ON rs.room_id = r.id
        INNER JOIN categories c ON c.id = r.category_id
        INNER JOIN users u ON u.id = r.host_id
        WHERE r.status = 'open'
          AND rs.player_id IS NULL
          AND LOWER(rs.role_needed) = LOWER(?)
          AND r.id NOT IN (
              SELECT room_id FROM room_slots WHERE player_id = ?
          )
        ORDER BY r.match_datetime ASC
        LIMIT 3
    ";
    $stmtRec = mysqli_prepare($conn, $sqlRec);
    mysqli_stmt_bind_param($stmtRec, "si", $favRole, $uid);
    mysqli_stmt_execute($stmtRec);
    $resRec = mysqli_stmt_get_result($stmtRec);
    while ($row = mysqli_fetch_assoc($resRec)) {
        $recommendedRooms[] = $row;
    }
    mysqli_stmt_close($stmtRec);
}

$filterCat = inputInt($_GET, 'category');
$filterStatus = inputString($_GET, 'status');
$searchQuery = inputString($_GET, 'q');

$whereClauses = ["r.status != 'cancelled'"];
$params = [];
$types = "";

if ($filterCat > 0) {
    $whereClauses[] = "r.category_id = ?";
    $params[] = $filterCat;
    $types .= "i";
}

if (in_array($filterStatus, ['open', 'full', 'finished'], true)) {
    $whereClauses[] = "r.status = ?";
    $params[] = $filterStatus;
    $types .= "s";
}

if ($searchQuery !== '') {
    $whereClauses[] = "(r.title LIKE ? ESCAPE '!' OR r.location_server LIKE ? ESCAPE '!' OR u.name LIKE ? ESCAPE '!')";
    $likeParam = '%' . escapeLike($searchQuery) . '%';
    $params[] = $likeParam;
    $params[] = $likeParam;
    $params[] = $likeParam;
    $types .= "sss";
}

$whereSql = implode(' AND ', $whereClauses);

$stmtCount = mysqli_prepare($conn, "SELECT COUNT(*) AS c FROM rooms r INNER JOIN users u ON u.id = r.host_id WHERE $whereSql");
if ($types !== '') {
    mysqli_stmt_bind_param($stmtCount, $types, ...$params);
}
mysqli_stmt_execute($stmtCount);
$totalRooms = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCount))['c'] ?? 0);
mysqli_stmt_close($stmtCount);

$totalPages = max(1, (int)ceil($totalRooms / ITEMS_PER_PAGE));
$page = getPageNumber($_GET, $totalPages);
$pageLimit = ITEMS_PER_PAGE;
$pageOffset = ($page - 1) * ITEMS_PER_PAGE;

$paginationQuery = [];
if ($filterCat > 0) {
    $paginationQuery['category'] = $filterCat;
}
if (in_array($filterStatus, ['open', 'full', 'finished'], true)) {
    $paginationQuery['status'] = $filterStatus;
}
if ($searchQuery !== '') {
    $paginationQuery['q'] = $searchQuery;
}

$sqlRooms = "
    SELECT
        r.*,
        c.name AS category_name,
        c.category_type,
        c.icon_class,
        u.name AS host_name,
        u.mmr_points AS host_mmr
    FROM rooms r
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    WHERE $whereSql
    ORDER BY
        CASE r.status
            WHEN 'open' THEN 1
            WHEN 'full' THEN 2
            WHEN 'finished' THEN 3
            ELSE 4
        END ASC,
        r.match_datetime ASC,
        r.id ASC
    LIMIT $pageLimit OFFSET $pageOffset
";

$stmtRooms = mysqli_prepare($conn, $sqlRooms);
if ($types !== '') {
    mysqli_stmt_bind_param($stmtRooms, $types, ...$params);
}
mysqli_stmt_execute($stmtRooms);
$resRooms = mysqli_stmt_get_result($stmtRooms);

$rooms = [];
while ($row = mysqli_fetch_assoc($resRooms)) {
    $rooms[] = $row;
}
mysqli_stmt_close($stmtRooms);

$slotsByRoom = [];
if (count($rooms) > 0) {
    $roomIds = array_map(static fn(array $r): int => (int)$r['id'], $rooms);
    $placeholders = implode(',', array_fill(0, count($roomIds), '?'));
    $stmtAllSlots = mysqli_prepare($conn, "SELECT room_id, role_needed, player_id FROM room_slots WHERE room_id IN ($placeholders) ORDER BY id ASC");
    mysqli_stmt_bind_param($stmtAllSlots, str_repeat('i', count($roomIds)), ...$roomIds);
    mysqli_stmt_execute($stmtAllSlots);
    $resAllSlots = mysqli_stmt_get_result($stmtAllSlots);
    while ($s = mysqli_fetch_assoc($resAllSlots)) {
        $slotsByRoom[(int)$s['room_id']][] = $s;
    }
    mysqli_stmt_close($stmtAllSlots);
}

foreach ($rooms as $i => $row) {
    $roomSlots = $slotsByRoom[(int)$row['id']] ?? [];
    $filledCount = 0;
    $emptyRoles = [];
    foreach ($roomSlots as $s) {
        if ($s['player_id'] !== null) {
            $filledCount++;
        } else {
            $emptyRoles[] = $s['role_needed'];
        }
    }

    $rooms[$i]['total_slots'] = count($roomSlots) > 0 ? count($roomSlots) : (int)$row['max_slots'];
    $rooms[$i]['filled_slots'] = $filledCount;
    $rooms[$i]['empty_roles'] = array_values(array_unique($emptyRoles));
}

$pageTitle = 'Explore Arena';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="index.css">

<section class="index-hero ah-hero">
    <div class="index-hero__grid">
        <div class="index-hero__content">
            <div class="index-hero__eyebrow font-mono-num">
                <i class="fa-solid fa-bolt"></i>
                <span>Competitive Esports Matchmaking</span>
            </div>
            <h1 class="index-hero__title">
                Temukan Lawan Scrim &amp; Skuad Esports Sesuai <span class="ah-gradient-text">Role Kamu</span>
            </h1>
            <p class="index-hero__text">
                Pilih slot role yang tersedia, bangun skuad mabar atau scrim esports bersama komunitas, dan raih peringkat MMR tertinggi.
            </p>
            <div class="index-hero__actions">
                <?php if ($currentUser): ?>
                    <a href="room_create.php" class="index-button index-button--primary">
                        <i class="fa-solid fa-plus"></i>
                        <span>Buat Room Baru</span>
                    </a>
                    <a href="profile.php" class="index-button index-button--secondary">
                        <i class="fa-solid fa-crosshairs index-button__icon--accent"></i>
                        <span>Role: <?= e($currentUser['fav_role']) ?></span>
                    </a>
                <?php else: ?>
                    <a href="register.php" class="index-button index-button--primary">
                        <i class="fa-solid fa-user-plus"></i>
                        <span>Daftar Akun Pemain</span>
                    </a>
                    <a href="login.php" class="index-button index-button--secondary">
                        Masuk Akun
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="index-hero__stats">
            <div class="index-stat">
                <p class="index-stat__value index-stat__value--success font-mono-num"><?= $statOpenRooms ?></p>
                <p class="index-stat__label">Room Open</p>
            </div>
            <div class="index-stat">
                <p class="index-stat__value index-stat__value--info font-mono-num"><?= $statTotalPlayers ?></p>
                <p class="index-stat__label">Pemain</p>
            </div>
            <div class="index-stat">
                <p class="index-stat__value index-stat__value--warning font-mono-num"><?= $statFinishedMatches ?></p>
                <p class="index-stat__label">Match Selesai</p>
            </div>
        </div>
    </div>
</section>

<?php if ($currentUser && count($recommendedRooms) > 0): ?>
<section class="index-recommend">
    <div class="index-recommend__header">
        <div class="index-recommend__heading">
            <span class="index-recommend__icon">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
            </span>
            <div>
                <h2 class="index-recommend__title">
                    <span>Rekomendasi Role Kamu</span>
                    <span class="index-recommend__role font-mono-num">
                        <?= e($currentUser['fav_role']) ?>
                    </span>
                </h2>
            </div>
        </div>
        <a href="profile.php" class="index-recommend__link">
            Ganti Role <i class="fa-solid fa-angle-right index-recommend__link-icon"></i>
        </a>
    </div>

    <div class="index-recommend__grid">
        <?php foreach ($recommendedRooms as $rec): ?>
            <a href="room_detail.php?id=<?= (int)$rec['id'] ?>" class="index-rec-card">
                <div>
                    <div class="index-rec-card__meta">
                        <span class="index-rec-card__category">
                            <i class="<?= e($rec['icon_class']) ?> index-rec-card__icon"></i><?= e($rec['category_name']) ?>
                        </span>
                        <span class="index-rec-card__slot font-mono-num">SLOT TERSEDIA</span>
                    </div>
                    <h3 class="index-rec-card__title"><?= e($rec['title']) ?></h3>
                </div>
                <div class="index-rec-card__footer">
                    <span><i class="fa-regular fa-clock index-rec-card__icon"></i><?= date('d M, H:i', strtotime($rec['match_datetime'])) ?></span>
                    <span class="index-rec-card__cta">Masuk <i class="fa-solid fa-arrow-right index-recommend__link-icon"></i></span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="index-filter">
    <form method="GET" action="index.php" class="index-filter__form">
        <div class="index-filter__search">
            <span class="index-filter__search-icon">
                <i class="fa-solid fa-magnifying-glass"></i>
            </span>
            <input
                type="text"
                name="q"
                value="<?= e($searchQuery) ?>"
                placeholder="Cari room, server/lobby, atau host..."
                class="index-filter__input"
            >
        </div>

        <div class="index-filter__category">
            <select name="category" class="index-filter__select">
                <option value="0">Semua Game</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int)$cat['id'] ?>" <?= $filterCat === (int)$cat['id'] ? 'selected' : '' ?>>
                        <?= e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="index-filter__status">
            <select name="status" class="index-filter__select">
                <option value="">Semua Status</option>
                <option value="open" <?= $filterStatus === 'open' ? 'selected' : '' ?>>Open</option>
                <option value="full" <?= $filterStatus === 'full' ? 'selected' : '' ?>>Full</option>
                <option value="finished" <?= $filterStatus === 'finished' ? 'selected' : '' ?>>Finished</option>
            </select>
        </div>

        <div class="index-filter__actions">
            <button type="submit" class="index-filter__submit">
                Filter
            </button>
            <?php if ($filterCat > 0 || $filterStatus !== '' || $searchQuery !== ''): ?>
                <a href="index.php" class="index-filter__reset" title="Reset">
                    <i class="fa-solid fa-rotate-left"></i>
                </a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section>
    <div class="index-arenas__header">
        <h2 class="index-arenas__title">
            Daftar Arena
            <span class="index-arenas__count font-mono-num"><?= $totalRooms ?></span>
        </h2>
        <?= renderShareButton(
            'index.php' . (count($paginationQuery) > 0 ? '?' . http_build_query($paginationQuery) : ''),
            'Cari lawan & scrim di ArenaHub',
            $totalRooms . ' room tersedia' . ($searchQuery !== '' ? ' untuk "' . $searchQuery . '"' : '') . '. Yuk gabung dan naikkan MMR!',
            'Bagikan Pencarian'
        ) ?>
    </div>

    <?php if (count($rooms) === 0): ?>
        <div class="index-empty">
            <i class="fa-solid fa-compass index-empty__icon"></i>
            <h3 class="index-empty__title">Belum Ada Room yang Sesuai</h3>
            <p class="index-empty__text">Ubah filter pencarian atau buka jadwal baru sekarang.</p>
            <a href="room_create.php" class="index-empty__button">
                <i class="fa-solid fa-plus"></i>
                <span>Buat Room</span>
            </a>
        </div>
    <?php else: ?>
        <div class="index-room-grid">
            <?php foreach ($rooms as $room): 
                $totalSlots = max(1, (int)$room['total_slots']);
                $filledSlots = (int)$room['filled_slots'];
                $percentFilled = min(100, (int)round(($filledSlots / $totalSlots) * 100));
                $hostBadge = getTierBadge((int)$room['host_mmr']);

                $statusStyle = match ($room['status']) {
                    'open'     => 'index-room-card__status--open',
                    'full'     => 'index-room-card__status--full',
                    'finished' => 'index-room-card__status--finished',
                    default    => 'index-room-card__status--cancelled',
                };
            ?>
                <article class="index-room-card ah-card">
                    <div>
                        <div class="index-room-card__top">
                            <span class="index-room-card__category">
                                <i class="<?= e($room['icon_class']) ?>"></i>
                                <span><?= e($room['category_name']) ?></span>
                            </span>
                            <span class="index-room-card__status font-mono-num <?= $statusStyle ?>">
                                <?= e($room['status']) ?>
                            </span>
                        </div>

                        <h3 class="index-room-card__title">
                            <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="index-room-card__title-link">
                                <?= e($room['title']) ?>
                            </a>
                        </h3>

                        <div class="index-room-card__info">
                            <div class="index-room-card__info-row">
                                <i class="fa-regular fa-clock index-room-card__info-icon"></i>
                                <span><?= date('d M Y, H:i', strtotime($room['match_datetime'])) ?> WIB</span>
                                <?php if (!isRoomLocked((string)$room['status'])): ?>
                                    <span class="index-room-card__countdown"><?= e(timeUntilLabel((string)$room['match_datetime'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="index-room-card__info-row">
                                <i class="fa-solid fa-server index-room-card__info-icon"></i>
                                <span class="index-room-card__server"><?= e($room['location_server']) ?></span>
                            </div>
                        </div>
                        
                        <div class="index-roster">
                            <div class="index-roster__header">
                                <span class="index-roster__label">Roster</span>
                                <span class="index-roster__count font-mono-num"><?= $filledSlots ?> / <?= $totalSlots ?> Pemain</span>
                            </div>
                            <div class="index-roster__bar">
                                <div class="index-roster__fill <?= $room['status'] === 'open' ? 'index-roster__fill--open' : 'index-roster__fill--closed' ?>" style="width: <?= $percentFilled ?>%"></div>
                            </div>

                            <?php if (count($room['empty_roles']) > 0 && $room['status'] === 'open'): ?>
                                <div class="index-roster__empty-slots">
                                    <span class="index-roster__empty-label">Slot Kosong:</span>
                                    <div class="index-roster__empty-list">
                                        <?php foreach (array_slice($room['empty_roles'], 0, 3) as $emptyRole): ?>
                                            <span class="index-roster__role-chip">
                                                <?= e($emptyRole) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="index-room-card__footer">
                        <div class="index-room-card__host">
                            <span class="index-room-card__host-name"><?= e($room['host_name']) ?></span>
                            <span class="index-room-card__host-mmr font-mono-num <?= e($hostBadge['text']) ?>"><?= (int)$room['host_mmr'] ?> MMR</span>
                        </div>

                        <button type="button" data-copy-path="room_detail.php?id=<?= (int)$room['id'] ?>" class="ah-copy-btn index-room-card__copy-button" title="Salin link room" aria-label="Salin link room">
                            <i class="fa-regular fa-copy"></i>
                        </button>
                        <a href="room_detail.php?id=<?= (int)$room['id'] ?>" class="index-room-card__enter">
                            <span>Masuk</span>
                            <i class="fa-solid fa-arrow-right index-room-card__enter-icon"></i>
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <?= renderPagination($page, $totalPages, 'index.php', $paginationQuery) ?>
    <?php endif; ?>
</section>

<?php require_once __DIR__ . '/footer.php'; ?>