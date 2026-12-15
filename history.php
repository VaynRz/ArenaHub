<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';

$filterType = inputString($_GET, 'type');
if (!in_array($filterType, [ROOM_TYPE_TURNAMEN, ROOM_TYPE_MABAR], true)) {
    $filterType = '';
}
$filterCat = inputInt($_GET, 'category');
$searchQuery = safeSubstr(trim(inputString($_GET, 'q')), 0, 60);

$categories = [];
$resCats = mysqli_query($conn, "SELECT id, name FROM categories ORDER BY name ASC");
while ($resCats && ($cRow = mysqli_fetch_assoc($resCats))) {
    $categories[] = $cRow;
}
if ($filterCat > 0 && !in_array($filterCat, array_map(static fn($c) => (int)$c['id'], $categories), true)) {
    $filterCat = 0;
}

$where = [];
$types = '';
$params = [];
if ($filterType !== '') {
    $where[] = 'r.room_type = ?';
    $types .= 's';
    $params[] = $filterType;
}
if ($filterCat > 0) {
    $where[] = 'r.category_id = ?';
    $types .= 'i';
    $params[] = $filterCat;
}
if ($searchQuery !== '') {
    $like = '%' . addcslashes($searchQuery, '%_\\') . '%';
    $where[] = '(r.title LIKE ? OR r.location_server LIKE ? OR u.name LIKE ? OR mu.name LIKE ?)';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$hasActiveFilter = $where !== [];

$fromSql = "
    FROM match_results mr
    INNER JOIN rooms r ON r.id = mr.room_id
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    LEFT JOIN users mu ON mu.id = mr.mvp_player_id
    $whereSql
";

$stmtCount = mysqli_prepare($conn, "SELECT COUNT(*) AS c $fromSql");
if ($types !== '') {
    mysqli_stmt_bind_param($stmtCount, $types, ...$params);
}
mysqli_stmt_execute($stmtCount);
$totalMatches = (int)(mysqli_fetch_assoc(mysqli_stmt_get_result($stmtCount))['c'] ?? 0);
mysqli_stmt_close($stmtCount);

$totalPages = max(1, (int)ceil($totalMatches / ITEMS_PER_PAGE));
$page = getPageNumber($_GET, $totalPages);
$pageLimit = ITEMS_PER_PAGE;
$pageOffset = ($page - 1) * ITEMS_PER_PAGE;

$sqlHistory = "
    SELECT mr.id, mr.room_id, mr.score_team_a, mr.score_team_b, mr.winner_side, mr.mvp_player_id, mr.match_notes, mr.completed_at,
        r.title AS room_title, r.match_datetime, r.location_server, r.room_type,
        c.name AS category_name, c.category_type, c.icon_class, u.name AS host_name, mu.name AS mvp_name
    $fromSql
    ORDER BY mr.completed_at DESC, mr.id DESC
    LIMIT ? OFFSET ?
";
$stmtHistory = mysqli_prepare($conn, $sqlHistory);
mysqli_stmt_bind_param($stmtHistory, $types . 'ii', ...array_merge($params, [$pageLimit, $pageOffset]));
mysqli_stmt_execute($stmtHistory);
$resHistory = mysqli_stmt_get_result($stmtHistory);

$matches = [];
while ($resHistory && ($row = mysqli_fetch_assoc($resHistory))) {
    $matches[] = $row;
}
mysqli_stmt_close($stmtHistory);

$paginationQuery = array_filter(['q' => $searchQuery, 'type' => $filterType, 'category' => $filterCat > 0 ? (string)$filterCat : ''], static fn($v) => $v !== '');
$pageDescription = 'Arsip ' . $totalMatches . ' hasil scrim dan mabar esports di ArenaHub.';
$ogImage = 'og_image.php';

$pageTitle = 'Riwayat Skor Pertandingan';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="history.css?v=<?= (int)@filemtime(__DIR__ . '/history.css') ?>">

<div class="history-header">
    <div>
        <h1 class="history-title">Riwayat Skor Pertandingan Resmi</h1>
    </div>
    <a href="index.php" class="history-cta">
        <i class="fa-solid fa-compass history-cta__icon"></i>Cari Arena Aktif
    </a>
</div>

<form method="GET" action="history.php" id="history-filter" class="ah-filterbar" data-live-form="#history-results" role="search">
    <div class="ah-filterbar__row">
        <div class="ah-search">
            <label for="history-search" class="ah-sr-only">Cari pertandingan</label>
            <i class="fa-solid fa-magnifying-glass ah-search__icon" aria-hidden="true"></i>
            <input type="search" id="history-search" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari judul, server, host, atau MVP..." class="ah-search__input" autocomplete="off" data-search-input>
            <kbd class="ah-search__kbd" aria-hidden="true">/</kbd>
            <button type="button" class="ah-search__clear" data-search-clear aria-label="Hapus pencarian" <?= $searchQuery === '' ? 'hidden' : '' ?>><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <label class="ah-sr-only" for="history-cat">Game</label>
        <select name="category" id="history-cat" class="ah-select">
            <option value="0">Semua Game</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int)$cat['id'] ?>" <?= $filterCat === (int)$cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="ah-btn ah-btn--primary">Filter</button></noscript>
    </div>
    <div class="ah-filterbar__row">
        <fieldset class="ah-chips"><legend class="ah-sr-only">Jenis pertandingan</legend>
            <?php foreach (['' => 'Semua', 'turnamen' => 'Turnamen', 'mabar' => 'Mabar'] as $val => $lab): ?>
                <label class="ah-chip"><input type="radio" name="type" value="<?= e($val) ?>" <?= $filterType === $val ? 'checked' : '' ?> <?= $val === '' ? 'data-default' : '' ?>><span><?= e($lab) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <button type="button" class="ah-reset-link" data-live-reset><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset filter</button>
    </div>
</form>
<template data-skeleton>
    <div aria-hidden="true">
        <?php for ($i = 0; $i < 3; $i++): ?>
            <div class="ah-skel-card" style="margin-bottom:1rem"><span class="ah-skel ah-skel--pill"></span><span class="ah-skel ah-skel--title"></span><span class="ah-skel ah-skel--line" style="width:50%"></span></div>
        <?php endfor; ?>
    </div>
</template>

<div id="history-results" data-live-target data-result-count="<?= $totalMatches ?>" data-result-noun="pertandingan">
<?php if (count($matches) === 0): ?>
    <div class="history-empty">
        <i class="fa-solid fa-clock-rotate-left history-empty__icon"></i>
        <h2 class="history-empty__title"><?= $hasActiveFilter ? 'Tidak Ada Hasil' : 'Belum Ada Riwayat Pertandingan Selesai' ?></h2>
        <p class="history-empty__text"><?= $hasActiveFilter ? 'Tidak ada pertandingan yang cocok dengan filter ini. Coba longgarkan pencarian.' : 'Pertandingan yang telah diinput skor akhirnya oleh Host akan otomatis tercatat di halaman ini.' ?></p>
    </div>
<?php else: ?>
    <div class="history-list">
        <?php foreach ($matches as $m): ?>
            <article class="history-card" data-match-result>
                <div class="history-card__grid">
                    <div class="history-card__info">
                        <div class="history-meta">
                            <span class="history-badge">
                                <i class="<?= e($m['icon_class']) ?>"></i>
                                <span><?= e($m['category_name']) ?></span>
                            </span>
                            <span class="history-type history-type--<?= e((string)$m['room_type']) ?>">
                                <?= e(roomTypeLabel((string)$m['room_type'])) ?><?= $m['room_type'] === ROOM_TYPE_MABAR ? ' &middot; tanpa poin' : '' ?>
                            </span>
                            <span class="history-date">
                                <i class="fa-regular fa-calendar history-date__icon"></i><?= date('d M Y, H:i', strtotime($m['match_datetime'])) ?> WIB
                            </span>
                        </div>

                        <h2 class="history-room-title">
                            <a href="room_detail.php?id=<?= (int)$m['room_id'] ?>" class="history-room-title__link">
                                <?= highlightTerm((string)$m['room_title'], $searchQuery) ?>
                            </a>
                        </h2>

                        <p class="history-server">
                            <i class="fa-solid fa-server history-server__icon"></i><?= e($m['location_server']) ?>
                            <span class="history-server__divider">|</span>
                            <span>Host: <strong class="history-server__host"><?= e($m['host_name']) ?></strong></span>
                        </p>

                        <?php if (!empty($m['mvp_player_id']) && !empty($m['mvp_name'])): ?>
                            <p class="history-mvp">
                                <i class="fa-solid fa-star history-mvp__icon"></i>MVP:
                                <a href="player.php?id=<?= (int)$m['mvp_player_id'] ?>" class="history-mvp__link"><?= e($m['mvp_name']) ?></a>
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($m['match_notes'])): ?>
                            <p class="history-notes">
                                "<?= e($m['match_notes']) ?>"
                            </p>
                        <?php endif; ?>
                    </div>

                    <div class="history-card__score">
                        <?php if ($m['room_type'] === ROOM_TYPE_MABAR): ?>
                        <div class="history-mabar-done">
                            <i class="fa-solid fa-circle-check history-mabar-done__icon"></i>
                            <span class="history-mabar-done__title">Mabar selesai</span>
                            <span class="history-mabar-done__text">Tanpa skor dan tanpa poin MMR</span>
                        </div>
                        <?php else: ?>
                        <div class="history-scoreboard">
                            <div>
                                <span class="history-scoreboard__label history-scoreboard__label--team-a">Tim A</span>
                                <span class="ah-score history-score font-mono-num"><?= (int)$m['score_team_a'] ?></span>
                            </div>
                            <div>
                                <span class="history-scoreboard__final font-mono-num">FINAL</span>
                                <span class="history-scoreboard__winner">
                                    <?= $m['winner_side'] === 'Draw' ? 'SERI' : e($m['winner_side']) . ' WIN' ?>
                                </span>
                            </div>
                            <div>
                                <span class="history-scoreboard__label history-scoreboard__label--team-b">Tim B</span>
                                <span class="ah-score history-score font-mono-num"><?= (int)$m['score_team_b'] ?></span>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="history-card__action" style="display:flex;gap:.5rem;flex-wrap:wrap;justify-content:flex-end">
                        <?= renderCopyLinkButton('room_detail.php?id=' . (int)$m['room_id'], 'Salin Link', 'history-roster-button') ?>
                        <a href="room_detail.php?id=<?= (int)$m['room_id'] ?>" class="history-roster-button">
                            Lihat Roster <i class="fa-solid fa-arrow-right history-roster-button__icon"></i>
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?= renderPagination($page, $totalPages, 'history.php', $paginationQuery) ?>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>