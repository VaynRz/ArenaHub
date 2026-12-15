<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
require_once __DIR__ . '/avatar_helper.php';

$allRanked = getRankedPlayers($conn);

$searchQuery = safeSubstr(trim(inputString($_GET, 'q')), 0, 60);
$filterTier = strtolower(inputString($_GET, 'tier'));
if (!in_array($filterTier, ['bronze', 'silver', 'gold', 'mythic'], true)) {
    $filterTier = '';
}
$filterRole = inputString($_GET, 'role');
$roleOptions = [];
foreach ($allRanked as $rp) {
    if (trim((string)$rp['fav_role']) !== '') {
        $roleOptions[(string)$rp['fav_role']] = true;
    }
}
$roleOptions = array_keys($roleOptions);
sort($roleOptions, SORT_NATURAL | SORT_FLAG_CASE);
if ($filterRole !== '' && !in_array($filterRole, $roleOptions, true)) {
    $filterRole = '';
}
$hasFilter = $searchQuery !== '' || $filterTier !== '' || $filterRole !== '';

$filtered = array_values(array_filter($allRanked, static function (array $p) use ($searchQuery, $filterTier, $filterRole): bool {
    if ($searchQuery !== '' && safeStripos((string)$p['name'] . ' ' . (string)$p['game_nick'], $searchQuery) === false) {
        return false;
    }
    if ($filterTier !== '' && strtolower(explode(' ', getTierProgress((int)$p['mmr_points'])['current'])[0]) !== $filterTier) {
        return false;
    }
    if ($filterRole !== '' && (string)$p['fav_role'] !== $filterRole) {
        return false;
    }
    return true;
}));

$totalPlayers = count($filtered);
$totalPages = max(1, (int)ceil($totalPlayers / LEADERBOARD_PER_PAGE));
$page = getPageNumber($_GET, $totalPages);
$pageOffset = ($page - 1) * LEADERBOARD_PER_PAGE;
$players = array_slice($filtered, $pageOffset, LEADERBOARD_PER_PAGE);

$paginationQuery = array_filter(['q' => $searchQuery, 'tier' => $filterTier, 'role' => $filterRole], static fn($v) => $v !== '');
$myId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
$myRanked = $myId > 0 ? findRankedPlayer($conn, $myId) : null;
$myPage = $myRanked ? (int)ceil($myRanked['rank'] / LEADERBOARD_PER_PAGE) : 0;

$podium = $allRanked;
$showPodium = $page === 1 && !$hasFilter && count($podium) >= 3;

$avatarIds = array_map(static fn(array $row): int => (int)$row['id'], $players);
if ($showPodium) {
    foreach ([0, 1, 2] as $podiumIndex) {
        $avatarIds[] = (int)$podium[$podiumIndex]['id'];
    }
}
$avatarMap = getAvatarMap($conn, $avatarIds);

$pageTitle = 'Leaderboard MMR';
$pageDescription = 'Peringkat MMR pemain ArenaHub' . (count($allRanked) > 0 ? ': juara saat ini ' . $allRanked[0]['name'] . ' dengan ' . (int)$allRanked[0]['mmr_points'] . ' MMR.' : '.');
$ogImage = 'og_image.php?type=leaderboard';
$ogTitle = 'Leaderboard MMR - ArenaHub';
require_once __DIR__ . '/header.php';
?>

<link rel="stylesheet" href="leaderboard.css?v=<?= (int)@filemtime(__DIR__ . '/leaderboard.css') ?>">

<div class="leaderboard-header">
    <div>
        <h1 class="leaderboard-header__title">Leaderboard MMR</h1>
    </div>

    <div class="leaderboard-legend font-mono-num">
        <span class="leaderboard-legend__item leaderboard-legend__item--bronze">Bronze &lt;1000</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--silver">Silver 1000+</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--gold">Gold 1200+</span>
        <span class="leaderboard-legend__item leaderboard-legend__item--mythic">Mythic 1500+</span>
    </div>
</div>

<div class="ah-page-actions" style="display:flex;flex-wrap:wrap;gap:.5rem;align-items:center;margin-bottom:1rem">
    <?= renderCopyLinkButton('leaderboard.php', 'Salin Link') ?>
    <?= renderShareButton('leaderboard.php', 'Leaderboard MMR ArenaHub', $pageDescription, 'Bagikan', 'left', absoluteUrl($ogImage)) ?>
    <?php if ($myRanked): ?>
        <a class="ah-btn ah-btn--ghost ah-btn--sm" href="<?= e(buildPageUrl('leaderboard.php', [], $myPage)) ?>#me"><i class="fa-solid fa-location-crosshairs" aria-hidden="true"></i>Peringkatku: #<?= (int)$myRanked['rank'] ?></a>
    <?php endif; ?>
    <span class="ah-live" data-live-indicator title="Peringkat diperbarui otomatis"><span class="ah-live__dot" aria-hidden="true"></span><span class="ah-live__label">LIVE</span></span>
</div>

<div data-live-scope="leaderboard">
<form method="GET" action="leaderboard.php" id="lb-filter" class="ah-filterbar" data-live-form="#lb-results" role="search">
    <div class="ah-filterbar__row">
        <div class="ah-search">
            <label for="lb-search" class="ah-sr-only">Cari pemain</label>
            <i class="fa-solid fa-magnifying-glass ah-search__icon" aria-hidden="true"></i>
            <input type="search" id="lb-search" name="q" value="<?= e($searchQuery) ?>" placeholder="Cari nama atau nickname pemain..." class="ah-search__input" autocomplete="off" data-search-input>
            <kbd class="ah-search__kbd" aria-hidden="true">/</kbd>
            <button type="button" class="ah-search__clear" data-search-clear aria-label="Hapus pencarian" <?= $searchQuery === '' ? 'hidden' : '' ?>><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <label class="ah-sr-only" for="lb-role">Role favorit</label>
        <select name="role" id="lb-role" class="ah-select">
            <option value="">Semua Role</option>
            <?php foreach ($roleOptions as $ro): ?>
                <option value="<?= e($ro) ?>" <?= $filterRole === $ro ? 'selected' : '' ?>><?= e($ro) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="ah-btn ah-btn--primary">Filter</button></noscript>
    </div>
    <div class="ah-filterbar__row">
        <fieldset class="ah-chips"><legend class="ah-sr-only">Tier</legend>
            <?php foreach (['' => 'Semua Tier', 'bronze' => 'Bronze', 'silver' => 'Silver', 'gold' => 'Gold', 'mythic' => 'Mythic'] as $val => $lab): ?>
                <label class="ah-chip"><input type="radio" name="tier" value="<?= e($val) ?>" <?= $filterTier === $val ? 'checked' : '' ?> <?= $val === '' ? 'data-default' : '' ?>><span><?= e($lab) ?></span></label>
            <?php endforeach; ?>
        </fieldset>
        <button type="button" class="ah-reset-link" data-live-reset><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Reset filter</button>
    </div>
</form>
<template data-skeleton>
    <div aria-hidden="true">
        <?php for ($i = 0; $i < 8; $i++): ?>
            <div class="ah-skel-row"><span class="ah-skel ah-skel--circle"></span><span style="flex:1"><span class="ah-skel ah-skel--line" style="width:40%"></span><span class="ah-skel ah-skel--line" style="width:25%;margin-top:.5rem"></span></span></div>
        <?php endfor; ?>
    </div>
</template>

<div id="lb-results" data-live-target data-live-region="leaderboard" data-result-count="<?= $totalPlayers ?>" data-result-noun="pemain">
<?php if ($showPodium): ?>
<section class="leaderboard-podium" data-stagger>
    <?php
    $podiumOrder = [
        ['idx' => 1, 'rank' => 2, 'label' => 'RANK #2', 'ring' => 'leaderboard-podium__card--silver', 'medal' => 'leaderboard-podium__rank--silver'],
        ['idx' => 0, 'rank' => 1, 'label' => 'CHAMPION #1', 'ring' => 'leaderboard-podium__card--gold', 'medal' => 'leaderboard-podium__rank--gold'],
        ['idx' => 2, 'rank' => 3, 'label' => 'RANK #3', 'ring' => 'leaderboard-podium__card--bronze', 'medal' => 'leaderboard-podium__rank--bronze'],
    ];
    foreach ($podiumOrder as $pod):
        $p = $podium[$pod['idx']];
        $badge = getTierBadge((int)$p['mmr_points']);
    ?>
        <div data-rank-row data-rank="<?= (int)$p['rank'] ?>" data-player-id="<?= (int)$p['id'] ?>" class="ah-card leaderboard-podium__card <?= $pod['ring'] ?> <?= $pod['rank'] === 1 ? 'leaderboard-podium__card--champion' : '' ?>">
            <div class="leaderboard-podium__rank font-mono-num <?= $pod['medal'] ?>">
                <i class="fa-solid fa-trophy"></i>
                <span><?= $pod['label'] ?></span>
            </div>

            <div class="leaderboard-podium__avatar">
                <?php $podiumAvatar = avatarUrl($avatarMap[(int)$p['id']] ?? null); ?>
                <?php if ($podiumAvatar !== null): ?>
                    <img src="<?= e($podiumAvatar) ?>" alt="Foto <?= e($p['name']) ?>" class="avatar-img">
                <?php else: ?>
                    <?= e(initialOf($p['name'])) ?>
                <?php endif; ?>
            </div>

            <h2 class="leaderboard-podium__name">
                <a href="player.php?id=<?= (int)$p['id'] ?>" data-player-drawer="<?= (int)$p['id'] ?>" class="leaderboard-podium__name-link"><?= e($p['name']) ?></a>
            </h2>
            <p class="leaderboard-podium__role"><?= e($p['fav_role']) ?></p>

            <div class="leaderboard-podium__mmr-box">
                <span class="leaderboard-podium__mmr font-mono-num"><span data-countup="<?= (int)$p['mmr_points'] ?>"><?= (int)$p['mmr_points'] ?></span> MMR</span><span data-rank-trend></span>
                <span class="leaderboard-podium__tier <?= e($badge['text']) ?>">
                    <i class="<?= e($badge['icon']) ?>"></i>
                    <span><?= e($badge['tier']) ?></span>
                </span>
            </div>

            <div class="leaderboard-podium__stats font-mono-num">
                <span><?= (int)$p['finished_matches'] ?> Match</span>
                <span>&middot;</span>
                <span class="leaderboard-podium__win-rate"><?= (int)$p['win_rate'] ?>% WR</span>
                <?php if ($p['streak']['current_type'] === 'W' && $p['streak']['current_count'] >= 2): ?>
                    <span class="ah-streak ah-streak--win"><i class="fa-solid fa-fire" aria-hidden="true"></i><?= (int)$p['streak']['current_count'] ?>W</span>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if (count($players) === 0): ?>
<div class="index-empty">
    <i class="fa-solid fa-user-slash index-empty__icon" aria-hidden="true"></i>
    <h3 class="index-empty__title">Pemain Tidak Ditemukan</h3>
    <p class="index-empty__text">Tidak ada pemain yang cocok dengan filter ini. Coba kata kunci atau tier lain.</p>
</div>
<?php else: ?>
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
                <?php foreach ($players as $player):
                    $rank = (int)$player['rank'];
                    $badge = getTierBadge((int)$player['mmr_points']);
                    $isMe = $myId > 0 && ($myId === (int)$player['id']);
                    $stk = $player['streak'];
                ?>
                    <tr class="leaderboard-table__row <?= $isMe ? 'leaderboard-table__row--me' : '' ?>" <?= $isMe ? 'id="me"' : '' ?> data-rank-row data-rank="<?= $rank ?>" data-player-id="<?= (int)$player['id'] ?>">
                        <td class="leaderboard-table__cell leaderboard-table__cell--rank font-mono-num">
                            <?php if ($rank <= 3): ?>
                                <span class="leaderboard-rank-badge">#<?= $rank ?></span>
                            <?php else: ?>
                                <span class="leaderboard-rank-number">#<?= $rank ?></span>
                            <?php endif; ?>
                            <span data-rank-trend></span>
                        </td>
                        <td class="leaderboard-table__cell">
                            <div class="leaderboard-player">
                                <div class="leaderboard-player__avatar">
                                    <?php $rowAvatar = avatarUrl($avatarMap[(int)$player['id']] ?? null); ?>
                                    <?php if ($rowAvatar !== null): ?>
                                        <img src="<?= e($rowAvatar) ?>" alt="" class="avatar-img">
                                    <?php else: ?>
                                        <?= e(initialOf($player['name'])) ?>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <a href="player.php?id=<?= (int)$player['id'] ?>" data-player-drawer="<?= (int)$player['id'] ?>" class="leaderboard-player__name"><?= $searchQuery !== '' ? highlightTerm((string)$player['name'], $searchQuery) : e($player['name']) ?></a>
                                    <?php if ($stk['current_type'] === 'W' && $stk['current_count'] >= 2): ?>
                                        <span class="ah-streak ah-streak--win" title="<?= (int)$stk['current_count'] ?> kemenangan beruntun"><i class="fa-solid fa-fire" aria-hidden="true"></i><?= (int)$stk['current_count'] ?>W</span>
                                    <?php elseif ($stk['current_type'] === 'L' && $stk['current_count'] >= 3): ?>
                                        <span class="ah-streak ah-streak--loss" title="<?= (int)$stk['current_count'] ?> kekalahan beruntun"><i class="fa-solid fa-arrow-trend-down" aria-hidden="true"></i><?= (int)$stk['current_count'] ?>L</span>
                                    <?php endif; ?>
                                    <?php if (count($stk['last5']) > 0): ?>
                                        <span class="ah-form-dots" aria-label="Form 5 laga terakhir: <?= e(implode(' ', $stk['last5'])) ?>">
                                            <?php foreach ($stk['last5'] as $r): ?><span class="ah-form-dot ah-form-dot--<?= e($r) ?>" aria-hidden="true"><?= e($r) ?></span><?php endforeach; ?>
                                        </span>
                                    <?php endif; ?>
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
                            <span data-countup="<?= (int)$player['mmr_points'] ?>"><?= (int)$player['mmr_points'] ?></span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?= renderPagination($page, $totalPages, 'leaderboard.php', $paginationQuery) ?>
</div>
</div>

<?php require_once __DIR__ . '/footer.php'; ?>