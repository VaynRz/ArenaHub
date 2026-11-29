<?php

require_once __DIR__ . '/database.php';

$totalMatches = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM match_results"))['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalMatches / ITEMS_PER_PAGE));
$page = getPageNumber($_GET, $totalPages);
$pageLimit = ITEMS_PER_PAGE;
$pageOffset = ($page - 1) * ITEMS_PER_PAGE;

$sqlHistory = "
    SELECT
        mr.id,
        mr.room_id,
        mr.score_team_a,
        mr.score_team_b,
        mr.winner_side,
        mr.mvp_player_id,
        mr.match_notes,
        mr.completed_at,
        r.title AS room_title,
        r.match_datetime,
        r.location_server,
        c.name AS category_name,
        c.category_type,
        c.icon_class,
        u.name AS host_name,
        mu.name AS mvp_name
    FROM match_results mr
    INNER JOIN rooms r ON r.id = mr.room_id
    INNER JOIN categories c ON c.id = r.category_id
    INNER JOIN users u ON u.id = r.host_id
    LEFT JOIN users mu ON mu.id = mr.mvp_player_id
    ORDER BY mr.completed_at DESC, mr.id DESC
    LIMIT $pageLimit OFFSET $pageOffset
";
$resHistory = mysqli_query($conn, $sqlHistory);

$matches = [];
if ($resHistory) {
    while ($row = mysqli_fetch_assoc($resHistory)) {
        $matches[] = $row;
    }
}

$pageTitle = 'Riwayat Skor Pertandingan';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="history.css?v=<?= (int)@filemtime(__DIR__ . '/history.css') ?>">

<div class="history-header">
    <div>
        <h1 class="history-title">Riwayat Skor Pertandingan Resmi</h1>
        <p class="history-subtitle">Arsip hasil scrim dan mabar esports yang telah diselesaikan beserta catatan skor akhirnya</p>
    </div>
    <a href="index.php" class="history-cta">
        <i class="fa-solid fa-compass history-cta__icon"></i>Cari Arena Aktif
    </a>
</div>

<?php if (count($matches) === 0): ?>
    <div class="history-empty">
        <i class="fa-solid fa-clock-rotate-left history-empty__icon"></i>
        <h2 class="history-empty__title">Belum Ada Riwayat Pertandingan Selesai</h2>
        <p class="history-empty__text">Pertandingan yang telah diinput skor akhirnya oleh Host akan otomatis tercatat di halaman ini.</p>
    </div>
<?php else: ?>
    <div class="history-list">
        <?php foreach ($matches as $m): ?>
            <article class="history-card">
                <div class="history-card__grid">
                    <div class="history-card__info">
                        <div class="history-meta">
                            <span class="history-badge">
                                <i class="<?= e($m['icon_class']) ?>"></i>
                                <span><?= e($m['category_name']) ?></span>
                            </span>
                            <span class="history-date">
                                <i class="fa-regular fa-calendar history-date__icon"></i><?= date('d M Y, H:i', strtotime($m['match_datetime'])) ?> WIB
                            </span>
                        </div>

                        <h2 class="history-room-title">
                            <a href="room_detail.php?id=<?= (int)$m['room_id'] ?>" class="history-room-title__link">
                                <?= e($m['room_title']) ?>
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
                    </div>

                    <div class="history-card__action">
                        <a href="room_detail.php?id=<?= (int)$m['room_id'] ?>" class="history-roster-button">
                            Lihat Roster <i class="fa-solid fa-arrow-right history-roster-button__icon"></i>
                        </a>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
    <?= renderPagination($page, $totalPages, 'history.php') ?>
<?php endif; ?>

<?php require_once __DIR__ . '/footer.php'; ?>