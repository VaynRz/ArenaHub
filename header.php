<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/avatar_helper.php';
if (is_file(__DIR__ . '/share_widget.php')) {
    require_once __DIR__ . '/share_widget.php';
} elseif (!function_exists('renderShareButton')) {

    function renderShareButton(string $path, string $title, string $text = '', string $label = 'Bagikan', string $align = 'right'): string {
        return '';
    }
}
$currentUser = getCurrentUser($conn);
$headerAvatarUrl = $currentUser ? getCachedAvatarUrl($conn, (int)$currentUser['id']) : null;
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();

$ahUnread = 0; $ahMaxNotifId = 0;
if ($currentUser) {
    generateDueReminders($conn);
    $ahUnread = getUnreadNotificationCount($conn, (int)$currentUser['id']);
    $resMax = mysqli_query($conn, 'SELECT COALESCE(MAX(id), 0) AS m FROM notifications WHERE user_id = ' . (int)$currentUser['id']);
    $ahMaxNotifId = $resMax ? (int)(mysqli_fetch_assoc($resMax)['m'] ?? 0) : 0;
}

$documentTitle = isset($pageTitle) ? $pageTitle . ' - ArenaHub' : 'ArenaHub - Platform Scrim, Mabar & Matchmaking Esports';
$metaDescription = isset($pageDescription) ? (string)$pageDescription : 'Temukan skuad scrim dan mabar esports sesuai role kamu, bangun tim, dan naikkan peringkat MMR di ArenaHub.';
$ogTitleFinal = isset($ogTitle) ? (string)$ogTitle : $documentTitle;
$ogUrlFinal = isset($ogUrl) ? absoluteUrl((string)$ogUrl) : absoluteUrl(ltrim((string)basename($_SERVER['PHP_SELF']) . (($_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . ($_SERVER['QUERY_STRING'] ?? '') : ''), '/'));
$ogImageFinal = isset($ogImage) ? absoluteUrl((string)$ogImage) : (function_exists('imagecreatetruecolor') ? absoluteUrl('og_image.php') : '');
$ogTypeFinal = isset($ogType) ? (string)$ogType : 'website';
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($documentTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta name="theme-color" content="#0b0f19">
    <meta name="color-scheme" content="dark">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="ArenaHub">
    <meta name="application-name" content="ArenaHub">
    <meta name="format-detection" content="telephone=no">
    <link rel="manifest" href="manifest.webmanifest">
    <link rel="apple-touch-icon" href="assets/icons/apple-touch-icon.png">
    <meta property="og:type" content="<?= e($ogTypeFinal) ?>">
    <meta property="og:site_name" content="ArenaHub">
    <meta property="og:locale" content="id_ID">
    <meta property="og:title" content="<?= e($ogTitleFinal) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <meta property="og:url" content="<?= e($ogUrlFinal) ?>">
    <link rel="canonical" href="<?= e($ogUrlFinal) ?>">
    <?php if ($ogImageFinal !== ''): ?>
    <meta property="og:image" content="<?= e($ogImageFinal) ?>">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="<?= e($ogTitleFinal) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="<?= $ogImageFinal !== '' ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= e($ogTitleFinal) ?>">
    <meta name="twitter:description" content="<?= e($metaDescription) ?>">
    <?php if ($ogImageFinal !== ''): ?><meta name="twitter:image" content="<?= e($ogImageFinal) ?>"><?php endif; ?>
    <script>try{if(localStorage.getItem('ah-snow')==='off'){document.documentElement.classList.add('ah-no-snow');}}catch(e){}</script>
    <meta name="csrf-token" content="<?= e(csrfToken()) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%232563eb'/%3E%3Cpath d='M36 8 16 36h14l-4 20 22-30H34z' fill='white'/%3E%3C/svg%3E">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="style.css?v=<?= (int)@filemtime(__DIR__ . '/style.css') ?>">
    <link rel="stylesheet" href="header.css?v=<?= (int)@filemtime(__DIR__ . '/header.css') ?>">
    <link rel="stylesheet" href="ui.css?v=<?= (int)@filemtime(__DIR__ . '/ui.css') ?>">
    <link rel="stylesheet" href="avatar.css?v=<?= (int)@filemtime(__DIR__ . '/avatar.css') ?>">
    <link rel="stylesheet" href="snow.css?v=<?= (int)@filemtime(__DIR__ . '/snow.css') ?>">
    <link rel="stylesheet" href="pwa.css?v=<?= (int)@filemtime(__DIR__ . '/pwa.css') ?>">
</head>
<body class="header-body" data-now="<?= time() ?>" data-user-id="<?= $currentUser ? (int)$currentUser['id'] : 0 ?>">
    <div class="ah-orbs" aria-hidden="true"><i></i><i></i><i></i></div>

    <a href="#main-content" class="header-skip-link">Lewati ke konten utama</a>

    <header id="site-header" class="header-wrapper ah-header">
        <div class="header-container">
            <div class="header-bar">

                <div class="header-start">
                    <a href="index.php" class="header-brand">
                        <img src="assets/icons/arenabiru.jpeg" alt="ArenaHub" class="header-logo-img w-9 h-9 rounded-xl object-cover">
                        <div>
                            <span class="header-brand__name text-xl font-bold">Arena<span class="header-brand__name-accent">Hub</span></span>
                        </div>
                    </a>

                    <nav class="header-nav">
                        <a href="index.php" class="ah-nav-link header-nav-link <?= $currentPage === 'index.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-compass header-nav-link__icon"></i>Explore Arena
                        </a>
                        <?php if (isLoggedIn()): ?>
                        <a href="room_create.php" class="ah-nav-link header-nav-link <?= $currentPage === 'room_create.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-plus-circle header-nav-link__icon"></i><?= isAdmin() ? 'Buat Turnamen' : 'Buat Room' ?>
                        </a>
                        <?php endif; ?>
                        <a href="leaderboard.php" class="ah-nav-link header-nav-link <?= $currentPage === 'leaderboard.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-ranking-star header-nav-link__icon"></i>Leaderboard
                        </a>
                        <a href="history.php" class="ah-nav-link header-nav-link <?= $currentPage === 'history.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-clock-rotate-left header-nav-link__icon"></i>Riwayat Skor
                        </a>
                        <?php if (isAdmin()): ?>
                        <a href="admin_dashboard.php" class="ah-nav-link header-nav-link header-nav-link--admin <?= $currentPage === 'admin_dashboard.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-screwdriver-wrench header-nav-link__icon"></i>Panel Admin
                        </a>
                        <?php endif; ?>
                    </nav>
                </div>

                <div class="header-end">
                    <?php if ($currentUser):
                        $headerBadge = getTierBadge((int)$currentUser['mmr_points']);
                    ?>
                        <?php if (!isAdmin()): ?>
                        <div class="header-mmr">
                            <i class="header-mmr__icon <?= e($headerBadge['icon']) ?>"></i>
                            <div class="header-mmr__info">
                                <span class="header-mmr__value font-mono-num"><?= (int)$currentUser['mmr_points'] ?> MMR</span>
                                <span class="header-mmr__tier <?= e($headerBadge['text']) ?>"><?= e($headerBadge['tier']) ?></span>
                            </div>
                        </div>
                        <?php endif; ?>

                        <a href="profile.php" class="header-profile-link" title="Profil &amp; Pengaturan">
                            <div class="header-profile-link__avatar">
                                <?php if ($headerAvatarUrl !== null): ?>
                                    <img src="<?= e($headerAvatarUrl) ?>" alt="" class="header-profile-link__image">
                                <?php else: ?>
                                    <?= e(initialOf($currentUser['name'])) ?>
                                <?php endif; ?>
                            </div>
                            <div class="header-profile-link__text">
                                <p class="header-profile-link__name"><?= e($currentUser['name']) ?></p>
                                <p class="header-profile-link__role">Role: <?= e($currentUser['fav_role']) ?></p>
                            </div>
                        </a>

                        <div class="ah-bell-wrap">
                            <button type="button" id="notif-bell" class="ah-bell" aria-haspopup="dialog" aria-expanded="false" aria-controls="notif-panel"
                                    aria-label="<?= $ahUnread > 0 ? 'Notifikasi, ' . $ahUnread . ' belum dibaca' : 'Notifikasi' ?>"
                                    data-unread="<?= $ahUnread ?>" data-max-id="<?= $ahMaxNotifId ?>">
                                <i class="fa-solid fa-bell" aria-hidden="true"></i>
                                <span id="notif-badge" class="ah-bell__badge" <?= $ahUnread > 0 ? '' : 'hidden' ?>><?= $ahUnread > 99 ? '99+' : $ahUnread ?></span>
                            </button>
                            <div id="notif-panel" class="ah-notif-panel" role="dialog" aria-label="Notifikasi" hidden>
                                <div class="ah-notif-panel__head">
                                    <h2 class="ah-notif-panel__title">Notifikasi</h2>
                                    <button type="button" class="ah-linkbtn" data-notif-read-all>Tandai semua dibaca</button>
                                </div>
                                <ul class="ah-notif-panel__list"></ul>
                                <a href="notifications.php" class="ah-notif-panel__foot">Lihat semua notifikasi</a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="login.php" class="header-button header-button--ghost">
                            Masuk
                        </a>
                        <a href="register.php" class="header-button header-button--primary">
                            Daftar Akun
                        </a>
                    <?php endif; ?>
                </div>

            </div>
        </div>

        <nav class="header-mobile-nav" aria-label="Navigasi utama">
            <div class="header-mobile-nav__list">
                <a href="index.php" class="header-mobile-nav__link <?= $currentPage === 'index.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-compass header-mobile-nav__icon"></i><span class="header-mobile-nav__label">Explore</span>
                </a>
                <?php if (isLoggedIn()): ?>
                <a href="room_create.php" class="header-mobile-nav__link <?= $currentPage === 'room_create.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-plus-circle header-mobile-nav__icon"></i><span class="header-mobile-nav__label"><?= isAdmin() ? 'Turnamen' : 'Buat Room' ?></span>
                </a>
                <?php endif; ?>
                <a href="leaderboard.php" class="header-mobile-nav__link <?= $currentPage === 'leaderboard.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-ranking-star header-mobile-nav__icon"></i><span class="header-mobile-nav__label">Leaderboard</span>
                </a>
                <a href="history.php" class="header-mobile-nav__link <?= $currentPage === 'history.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-clock-rotate-left header-mobile-nav__icon"></i><span class="header-mobile-nav__label">Riwayat</span>
                </a>
                <?php if (isAdmin()): ?>
                <a href="admin_dashboard.php" class="header-mobile-nav__link header-mobile-nav__link--admin <?= $currentPage === 'admin_dashboard.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-screwdriver-wrench header-mobile-nav__icon"></i><span class="header-mobile-nav__label">Admin</span>
                </a>
                <?php endif; ?>
            </div>
        </nav>
    </header>

    <main id="main-content" class="header-main">
        <?php if ($flash): ?>
            <?php
            $alertStyle = match ($flash['type']) {
                'success' => 'header-flash--success',
                'error'   => 'header-flash--error',
                default   => 'header-flash--info',
            };
            $alertIcon = match ($flash['type']) {
                'success' => 'fa-solid fa-circle-check',
                'error'   => 'fa-solid fa-triangle-exclamation',
                default   => 'fa-solid fa-circle-info',
            };
            ?>
            <div role="status" data-flash-type="<?= e($flash['type']) ?>" class="ah-flash header-flash <?= $alertStyle ?>">
                <div class="header-flash__content">
                    <i class="header-flash__icon <?= $alertIcon ?>"></i>
                    <span class="header-flash__message"><?= e($flash['message']) ?></span>
                </div>
            </div>
        <?php endif; ?>
