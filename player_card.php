<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/room_helper.php';
require_once __DIR__ . '/avatar_helper.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: private, max-age=30');

$pid = inputInt($_GET, 'id');
$stmt = mysqli_prepare($conn, "SELECT id, name, role, fav_role, game_nick, bio, mmr_points, avatar FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $pid);
mysqli_stmt_execute($stmt);
$p = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
mysqli_stmt_close($stmt);

if (!$p) {
    http_response_code(404);
    echo '<p class="ah-hint">Pemain tidak ditemukan.</p>';
    exit;
}

$badge = getTierBadge((int)$p['mmr_points']);
$stats = getTournamentStats($conn, $pid);
$tier = getTierProgress((int)$p['mmr_points']);
$results = getTournamentResultsForPlayers($conn, [$pid]);
$streak = summarizeStreak($results[$pid] ?? []);
$ranked = findRankedPlayer($conn, $pid);
?>
<div class="ah-pcard">
    <div class="ah-pcard__top">
        <div class="ah-pcard__avatar">
            <?php $cardAvatar = avatarUrl(isset($p['avatar']) ? (string)$p['avatar'] : null); ?>
            <?php if ($cardAvatar !== null): ?>
                <img src="<?= e($cardAvatar) ?>" alt="Foto <?= e((string)$p['name']) ?>" class="avatar-img">
            <?php else: ?>
                <?= e(initialOf((string)$p['name'])) ?>
            <?php endif; ?>
        </div>
        <div>
            <p class="ah-pcard__name"><?= e((string)$p['name']) ?></p>
            <p class="ah-pcard__role"><?= e((string)$p['fav_role']) ?><?= trim((string)$p['game_nick']) !== '' ? ' &middot; ' . e((string)$p['game_nick']) : '' ?></p>
        </div>
    </div>
    <?php if (trim((string)$p['bio']) !== ''): ?><p class="ah-pcard__role">&ldquo;<?= e(truncateText((string)$p['bio'], 140)) ?>&rdquo;</p><?php endif; ?>

    <div class="ah-tier">
        <div class="ah-tier__top">
            <span><?= (int)$p['mmr_points'] ?> MMR &middot; <?= e($tier['current']) ?><?= $ranked ? ' &middot; #' . (int)$ranked['rank'] : '' ?></span>
            <span><?= $tier['next'] !== null ? e($tier['next']) : 'MAX' ?></span>
        </div>
        <div class="ah-tier__bar"><div class="ah-tier__fill" data-pct="<?= (int)$tier['percent'] ?>" style="width:<?= (int)$tier['percent'] ?>%"></div></div>
    </div>

    <div class="ah-pcard__stats">
        <div class="ah-pcard__stat"><b><?= (int)$stats['finished_matches'] ?></b><span>Match</span></div>
        <div class="ah-pcard__stat"><b><?= (int)$stats['total_wins'] ?></b><span>Menang</span></div>
        <div class="ah-pcard__stat"><b><?= (int)$stats['win_rate'] ?>%</b><span>Win Rate</span></div>
        <div class="ah-pcard__stat"><b><?= (int)$stats['mvp_count'] ?></b><span>MVP</span></div>
    </div>

    <?php if (count($streak['last5']) > 0): ?>
        <div>
            <p class="ah-pcard__label">Form terakhir</p>
            <span class="ah-form-dots">
                <?php foreach ($streak['last5'] as $r): ?><span class="ah-form-dot ah-form-dot--<?= e($r) ?>"><?= e($r) ?></span><?php endforeach; ?>
            </span>
            <?php if ($streak['current_type'] === 'W' && $streak['current_count'] >= 2): ?>
                <span class="ah-streak ah-streak--win" style="margin-left:.5rem"><i class="fa-solid fa-fire" aria-hidden="true"></i><?= (int)$streak['current_count'] ?>W</span>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <a class="ah-btn ah-btn--primary" href="player.php?id=<?= (int)$p['id'] ?>">Lihat profil lengkap</a>
</div>