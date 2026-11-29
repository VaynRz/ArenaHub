<?php

require_once __DIR__ . '/database.php';

$totalPlayers = (int)(mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS c FROM users WHERE role = 'user'"))['c'] ?? 0);
$totalPages = max(1, (int)ceil($totalPlayers / LEADERBOARD_PER_PAGE));
$page = getPageNumber($_GET, $totalPages);
$pageLimit = LEADERBOARD_PER_PAGE;
$pageOffset = ($page - 1) * LEADERBOARD_PER_PAGE;

$sqlLeaderboard = "
    SELECT
        u.id,
        u.name,
        u.role,
        u.fav_role,
        u.mmr_points,
        SUM(CASE WHEN mr.id IS NOT NULL THEN 1 ELSE 0 END) AS finished_matches,
        SUM(CASE WHEN mr.id IS NOT NULL AND mr.winner_side = rs.team_side THEN 1 ELSE 0 END) AS total_wins,
        (SELECT COUNT(*) FROM match_results mx WHERE mx.mvp_player_id = u.id) AS mvp_count
    FROM users u
    LEFT JOIN room_slots rs ON rs.player_id = u.id
    LEFT JOIN match_results mr ON mr.room_id = rs.room_id
    WHERE u.role = 'user'
    GROUP BY u.id, u.name, u.role, u.fav_role, u.mmr_points
    ORDER BY u.mmr_points DESC, total_wins DESC, finished_matches DESC, u.id ASC
    LIMIT $pageLimit OFFSET $pageOffset
";
$resLead = mysqli_query($conn, $sqlLeaderboard);

$players = [];
if ($resLead) {
    while ($row = mysqli_fetch_assoc($resLead)) {
        $fin = (int)($row['finished_matches'] ?? 0);
        $wins = (int)($row['total_wins'] ?? 0);
        $row['win_rate'] = $fin > 0 ? (int)round(($wins / $fin) * 100) : 0;
        $players[] = $row;
    }
}

$pageTitle = 'Leaderboard MMR';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="leaderboard.css">

<div class="leaderboard-header">
    <div>
        <span class="leaderboard-header__eyebrow font-mono-num">
            <i class="fa-solid fa-ranking-star"></i>
            <span>Official Standings</span>
        </span>
        <h1 class="leaderboard-header__title">Leaderboard Peringkat MMR</h1>
    </div>

    <div class="leaderboard-legend font-mono-num">
        <span class="leaderboard-legend__item leaderboard-legend__item--bronze">Bronze &lt;1000</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--silver">Silver 1000+</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--gold">Gold 1200+</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--mythic">Mythic 1500+</span>
    </div>
</div>

<?php if ($page === 1 && count($players) >= 3): ?>
<section class="leaderboard-podium">
    <?php
    $podiumOrder = [
        ['idx' => 1, 'rank' => 2, 'label' => 'RANK #2', 'ring' => 'leaderboard-podium__card--silver', 'medal' => 'leaderboard-podium__rank--silver'],
        ['idx' => 0, 'rank' => 1, 'label' => 'CHAMPION #1', 'ring' => 'leaderboard-podium__card--gold', 'medal' => 'leaderboard-podium__rank--gold'],
        ['idx' => 2, 'rank' => 3, 'label' => 'RANK #3', 'ring' => 'leaderboard-podium__card--bronze', 'medal' => 'leaderboard-podium__rank--bronze'],
    ];
    foreach ($podiumOrder as $pod):
        $p = $players[$pod['idx']];
        $badge = getTierBadge((int)$p['mmr_points']);
    ?>
        <div class="ah-card leaderboard-podium__card <?= $pod['ring'] ?> <?= $pod['rank'] === 1 ? 'leaderboard-podium__card--champion' : '' ?>">
            <div class="leaderboard-podium__rank font-mono-num <?= $pod['medal'] ?>">
                <i class="fa-solid fa-trophy"></i>
                <span><?= $pod['label'] ?></span>
            </div>

            <div class="leaderboard-podium__avatar">
                <?= e(initialOf($p['name'])) ?>
            </div>

            <h2 class="leaderboard-podium__name">
                <a href="player.php?id=<?= (int)$p['id'] ?>" class="leaderboard-podium__name-link"><?= e($p['name']) ?></a>
            </h2>
            <p class="leaderboard-podium__role"><?= e($p['fav_role']) ?></p>

            <div class="leaderboard-podium__mmr-box">
                <span class="leaderboard-podium__mmr font-mono-num"><?= (int)$p['mmr_points'] ?> MMR</span>
                <span class="leaderboard-podium__tier <?= e($badge['text']) ?>">
                    <i class="<?= e($badge['icon']) ?>"></i>
                    <span><?= e($badge['tier']) ?></span>
                </span>
            </div>

            <div class="leaderboard-podium__stats font-mono-num">
                <span><?= (int)$p['finished_matches'] ?> Match</span>
                <span>&middot;</span>
                <span class="leaderboard-podium__win-rate"><?= (int)$p['win_rate'] ?>% WR</span>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<section class="leaderboard-table-card">
    <div class="leaderboard-table-card__scroll">
        <table class="leaderboard-table">
            <thead>
                <tr class="leaderboard-table__head-row font-mono-num">
                    <th class="leaderboard-table__th">Rank</th>
                    <th class="leaderboard-table__th">Pemain</th>
                    <th class="leaderboard-table__th">Role</th>
                    <th class="leaderboard-table__th">Tier</th>
                    <th class="leaderboard-table__th leaderboard-table__th--center">Match</th>
                    <th class="leaderboard-table__th leaderboard-table__th--center">Win Rate</th>
                    <th class="leaderboard-table__th leaderboard-table__th--center">MVP</th>
                    <th class="leaderboard-table__th leaderboard-table__th--right">MMR</th>
                </tr>
            </thead>
            <tbody class="leaderboard-table__body">
                <?php foreach ($players as $index => $player): 
                    $rank = $pageOffset + $index + 1;
                    $badge = getTierBadge((int)$player['mmr_points']);
                    $isMe = isset($_SESSION['user_id']) && ((int)$_SESSION['user_id'] === (int)$player['id']);
                ?>
                    <tr class="leaderboard-table__row <?= $isMe ? 'leaderboard-table__row--me' : '' ?>">
                        <td class="leaderboard-table__cell leaderboard-table__cell--rank font-mono-num">
                            <?php if ($rank <= 3): ?>
                                <span class="leaderboard-rank-badge">#<?= $rank ?></span>
                            <?php else: ?>
                                <span class="leaderboard-rank-number">#<?= $rank ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="leaderboard-table__cell">
                            <div class="leaderboard-player">
                                <div class="leaderboard-player__avatar">
                                    <?= e(initialOf($player['name'])) ?>
                                </div>
                                <div>
                                    <a href="player.php?id=<?= (int)$player['id'] ?>" class="leaderboard-player__name"><?= e($player['name']) ?></a>
                                    <?php if ($isMe): ?>
                                        <span class="leaderboard-player__you font-mono-num">YOU</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td class="leaderboard-table__cell leaderboard-table__cell--role">
                            <span class="leaderboard-role-chip">
                                <?= e($player['fav_role']) ?>
                            </span>
                        </td>
                        <td class="leaderboard-table__cell">
                            <span class="leaderboard-tier-badge <?= e($badge['bg']) ?> <?= e($badge['text']) ?> <?= e($badge['border']) ?>">
                                <i class="<?= e($badge['icon']) ?>"></i>
                                <span><?= e($badge['tier']) ?></span>
                            </span>
                        </td>
                        <td class="leaderboard-table__cell leaderboard-table__cell--match font-mono-num">
                            <?= (int)$player['finished_matches'] ?>
                        </td>
                        <td class="leaderboard-table__cell leaderboard-table__cell--win-rate font-mono-num">
                            <span class="leaderboard-win-rate"><?= (int)$player['win_rate'] ?>%</span>
                            <span class="leaderboard-win-count">(<?= (int)$player['total_wins'] ?>W)</span>
                        </td>
                        <td class="leaderboard-table__cell leaderboard-table__cell--mvp font-mono-num">
                            <?php if ((int)$player['mvp_count'] > 0): ?>
                                <span class="leaderboard-mvp"><i class="fa-solid fa-star leaderboard-mvp__icon"></i><?= (int)$player['mvp_count'] ?></span>
                            <?php else: ?>
                                <span class="leaderboard-mvp-empty">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="leaderboard-table__cell leaderboard-table__cell--mmr font-mono-num">
                            <?= (int)$player['mmr_points'] ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?= renderPagination($page, $totalPages, 'leaderboard.php') ?>

<?php require_once __DIR__ . '/footer.php'; ?>