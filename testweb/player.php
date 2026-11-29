<?php

require_once __DIR__ . '/database.php';

$currentUser = getCurrentUser($conn);
$playerId = inputInt($_GET, 'id');

if ($playerId <= 0) {
    setFlash('error', 'ID pemain tidak valid.');
    header('Location: leaderboard.php');
    exit;
}

$stmtPlayer = mysqli_prepare($conn, "SELECT id, name, role, fav_role, bio, game_nick, mmr_points, created_at FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmtPlayer, "i", $playerId);
mysqli_stmt_execute($stmtPlayer);
$player = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtPlayer));
mysqli_stmt_close($stmtPlayer);

if (!$player) {
    setFlash('error', 'Pemain tidak ditemukan.');
    header('Location: leaderboard.php');
    exit;
}

$isOwnProfile = $currentUser && (int)$currentUser['id'] === (int)$player['id'];
$isAdminAccount = $player['role'] === 'admin';
$badge = getTierBadge((int)$player['mmr_points']);
$stats = getPlayerWinStats($conn, $playerId);

$stmtRecord = mysqli_prepare($conn, "
    SELECT
        SUM(CASE WHEN mr.winner_side = 'Draw' THEN 1 ELSE 0 END) AS draws,
        SUM(CASE WHEN mr.winner_side <> 'Draw' AND mr.winner_side = rs.team_side THEN 1 ELSE 0 END) AS wins,
        SUM(CASE WHEN mr.winner_side <> 'Draw' AND mr.winner_side <> rs.team_side THEN 1 ELSE 0 END) AS losses
    FROM room_slots rs
    INNER JOIN match_results mr ON mr.room_id = rs.room_id
    WHERE rs.player_id = ?
");
mysqli_stmt_bind_param($stmtRecord, "i", $playerId);
mysqli_stmt_execute($stmtRecord);
$record = mysqli_fetch_assoc(mysqli_stmt_get_result($stmtRecord));
mysqli_stmt_close($stmtRecord);
$recordWins = (int)($record['wins'] ?? 0);
$recordLosses = (int)($record['losses'] ?? 0);
$recordDraws = (int)($record['draws'] ?? 0);

$recentMatches = [];
$stmtRecent = mysqli_prepare($conn, "
    SELECT
        r.id AS room_id,
        r.title,
        r.match_datetime,
        c.name AS category_name,
        c.icon_class,
        rs.role_needed,
        rs.team_side,
        mr.score_team_a,
        mr.score_team_b,
        mr.winner_side,
        mr.mvp_player_id
    FROM room_slots rs
    INNER JOIN rooms r ON r.id = rs.room_id
    INNER JOIN match_results mr ON mr.room_id = r.id
    INNER JOIN categories c ON c.id = r.category_id
    WHERE rs.player_id = ?
    ORDER BY mr.completed_at DESC, mr.id DESC
    LIMIT 8
");
mysqli_stmt_bind_param($stmtRecent, "i", $playerId);
mysqli_stmt_execute($stmtRecent);
$resRecent = mysqli_stmt_get_result($stmtRecent);
while ($row = mysqli_fetch_assoc($resRecent)) {
    $recentMatches[] = $row;
}
mysqli_stmt_close($stmtRecent);

$activeRooms = [];
$stmtActive = mysqli_prepare($conn, "
    SELECT
        r.id,
        r.title,
        r.match_datetime,
        r.status,
        c.name AS category_name,
        c.icon_class,
        rs.role_needed,
        rs.team_side
    FROM room_slots rs
    INNER JOIN rooms r ON r.id = rs.room_id
    INNER JOIN categories c ON c.id = r.category_id
    WHERE rs.player_id = ? AND r.status IN ('open', 'full')
    ORDER BY r.match_datetime ASC, r.id ASC
    LIMIT 5
");
mysqli_stmt_bind_param($stmtActive, "i", $playerId);
mysqli_stmt_execute($stmtActive);
$resActive = mysqli_stmt_get_result($stmtActive);
while ($row = mysqli_fetch_assoc($resActive)) {
    $activeRooms[] = $row;
}
mysqli_stmt_close($stmtActive);

$pageTitle = 'Profil ' . $player['name'];
$pageDescription = $player['name'] . ' di ArenaHub: ' . (int)$player['mmr_points'] . ' MMR, tier ' . $badge['tier'] . ', win rate ' . $stats['win_rate'] . '% dari ' . $stats['finished_matches'] . ' pertandingan.';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="player.css">

<div class="player-toolbar">
    <a href="leaderboard.php" class="player-toolbar__back">
        <i class="fa-solid fa-arrow-left"></i>
        <span>Leaderboard</span>
    </a>
    <div class="player-toolbar__actions">
        <?= renderShareButton(
            'player.php?id=' . (int)$player['id'],
            'Profil ' . $player['name'] . ' di ArenaHub',
            (int)$player['mmr_points'] . ' MMR, tier ' . $badge['tier'] . ', win rate ' . $stats['win_rate'] . '%. Ajak main bareng!',
            'Bagikan Profil'
        ) ?>
        <?php if ($isOwnProfile): ?>
            <a href="profile.php" class="player-toolbar__edit">
                <i class="fa-solid fa-pen-to-square player-toolbar__edit-icon"></i>
                <span>Edit Profil Saya</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<div class="player-layout">
    <div class="player-layout__side">
        <div class="player-card player-card--profile">
            <div class="player-profile__avatar">
                <?= e(initialOf($player['name'])) ?>
            </div>
            <h1 class="player-profile__name"><?= e($player['name']) ?></h1>
            <div class="player-profile__tags">
                <span class="player-tag player-tag--role">
                    <i class="fa-solid fa-crosshairs player-tag__icon"></i><?= e($player['fav_role']) ?>
                </span>
                <?php if ($isAdminAccount): ?>
                    <span class="player-tag player-tag--admin">
                        <i class="fa-solid fa-screwdriver-wrench player-tag__icon"></i>Administrator
                    </span>
                <?php endif; ?>
            </div>
            <?php if (trim((string)($player['game_nick'] ?? '')) !== ''): ?>
                <p class="player-profile__nick font-mono-num"><i class="fa-solid fa-gamepad player-profile__nick-icon"></i><?= e($player['game_nick']) ?></p>
            <?php endif; ?>
            <?php if (trim((string)($player['bio'] ?? '')) !== ''): ?>
                <p class="player-profile__bio">&ldquo;<?= e($player['bio']) ?>&rdquo;</p>
            <?php elseif ($isOwnProfile): ?>
                <a href="profile.php" class="player-profile__add-bio">Tambahkan bio singkat</a>
            <?php endif; ?>
            <p class="player-profile__joined">Bergabung sejak <?= date('d M Y', strtotime((string)$player['created_at'])) ?></p>

            <div class="player-mmr">
                <span class="player-mmr__value font-mono-num"><?= (int)$player['mmr_points'] ?> MMR</span>
                <span class="player-mmr__tier <?= e($badge['bg']) ?> <?= e($badge['text']) ?> <?= e($badge['border']) ?>">
                    <i class="<?= e($badge['icon']) ?>"></i>
                    <span>Tier <?= e($badge['tier']) ?></span>
                </span>
            </div>

            <?php if (count($recentMatches) > 0): ?>
                <div class="player-form" aria-label="Form 8 pertandingan terakhir">
                    <span class="player-form__label">Form</span>
                    <?php foreach (array_reverse($recentMatches) as $fm):
                        if ($fm['winner_side'] === 'Draw') { $fc = 'player-form__dot--draw'; $fl = 'S'; }
                        elseif ($fm['winner_side'] === $fm['team_side']) { $fc = 'player-form__dot--win'; $fl = 'M'; }
                        else { $fc = 'player-form__dot--loss'; $fl = 'K'; }
                    ?>
                        <span class="player-form__dot <?= $fc ?> font-mono-num"><?= $fl ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="player-stats">
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--win font-mono-num"><?= $recordWins ?></span>
                    <span class="player-stats__label">Menang</span>
                </div>
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--loss font-mono-num"><?= $recordLosses ?></span>
                    <span class="player-stats__label">Kalah</span>
                </div>
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--draw font-mono-num"><?= $recordDraws ?></span>
                    <span class="player-stats__label">Seri</span>
                </div>
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--rate font-mono-num"><?= $stats['win_rate'] ?>%</span>
                    <span class="player-stats__label">Win Rate</span>
                </div>
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--total font-mono-num"><?= $stats['finished_matches'] ?></span>
                    <span class="player-stats__label">Match</span>
                </div>
                <div class="player-stats__item">
                    <span class="player-stats__value player-stats__value--mvp font-mono-num"><i class="fa-solid fa-star player-stats__icon"></i><?= $stats['mvp_count'] ?></span>
                    <span class="player-stats__label">MVP</span>
                </div>
            </div>
        </div>

        <div class="player-card">
            <h2 class="player-card__title">Room Aktif</h2>
            <?php if (count($activeRooms) === 0): ?>
                <p class="player-empty-note">Belum bergabung di room yang sedang aktif.</p>
            <?php else: ?>
                <div class="player-active-list">
                    <?php foreach ($activeRooms as $ar): ?>
                        <a href="room_detail.php?id=<?= (int)$ar['id'] ?>" class="player-active-item">
                            <div class="player-active-item__top">
                                <span class="player-active-item__category"><i class="<?= e($ar['icon_class']) ?> player-active-item__category-icon"></i><?= e($ar['category_name']) ?></span>
                                <span class="player-active-item__countdown"><?= e(timeUntilLabel((string)$ar['match_datetime'])) ?></span>
                            </div>
                            <p class="player-active-item__title"><?= e($ar['title']) ?></p>
                            <p class="player-active-item__meta"><?= e($ar['role_needed']) ?> &middot; <?= e($ar['team_side']) ?> &middot; <?= date('d M, H:i', strtotime((string)$ar['match_datetime'])) ?> WIB</p>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <div class="player-layout__main">
        <div class="player-card">
            <h2 class="player-card__title">Pertandingan Terakhir</h2>

            <?php if (count($recentMatches) === 0): ?>
                <div class="player-empty">
                    <i class="fa-solid fa-clock-rotate-left player-empty__icon"></i>
                    <p class="player-empty__title">Belum ada pertandingan selesai</p>
                    <p class="player-empty__text">Hasil pertandingan akan muncul di sini setelah Host menginput skor akhir.</p>
                </div>
            <?php else: ?>
                <div class="player-match-list">
                    <?php foreach ($recentMatches as $m):
                        if ($m['winner_side'] === 'Draw') {
                            $resultLabel = 'SERI';
                            $resultStyle = 'player-match__result--draw';
                        } elseif ($m['winner_side'] === $m['team_side']) {
                            $resultLabel = 'MENANG';
                            $resultStyle = 'player-match__result--win';
                        } else {
                            $resultLabel = 'KALAH';
                            $resultStyle = 'player-match__result--loss';
                        }
                    ?>
                        <div class="player-match">
                            <div class="player-match__info">
                                <div class="player-match__head">
                                    <span class="player-match__result font-mono-num <?= $resultStyle ?>"><?= $resultLabel ?></span>
                                    <span class="player-match__category"><i class="<?= e($m['icon_class']) ?> player-match__category-icon"></i><?= e($m['category_name']) ?></span>
                                    <?php if ((int)$m['mvp_player_id'] === $playerId): ?>
                                        <span class="player-match__mvp font-mono-num"><i class="fa-solid fa-star player-match__mvp-icon"></i>MVP</span>
                                    <?php endif; ?>
                                </div>
                                <a href="room_detail.php?id=<?= (int)$m['room_id'] ?>" class="player-match__title"><?= e($m['title']) ?></a>
                                <p class="player-match__meta">
                                    <?= e($m['role_needed']) ?> &middot; <?= e($m['team_side']) ?> &middot; <?= date('d M Y', strtotime((string)$m['match_datetime'])) ?>
                                </p>
                            </div>
                            <div class="player-match__score">
                                <span class="player-match__score-label font-mono-num">Skor A - B</span>
                                <span class="player-match__score-value font-mono-num"><?= (int)$m['score_team_a'] ?> - <?= (int)$m['score_team_b'] ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>