<?php

require_once __DIR__ . '/database.php';
if (is_file(__DIR__ . '/share_widget.php')) { //ini gk ada filenya
    require_once __DIR__ . '/share_widget.php'; // gk ada filenya
} elseif (!function_exists('renderShareButton')) {
    // Cadangan: jika share_widget.php belum disalin, halaman tetap jalan tanpa tombol bagikan
    function renderShareButton(string $path, string $title, string $text = '', string $label = 'Bagikan', string $align = 'right'): string {
        return '';
    }
}
$currentUser = getCurrentUser($conn);
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();
$documentTitle = isset($pageTitle) ? $pageTitle . ' - ArenaHub' : 'ArenaHub - Platform Scrim, Mabar & Matchmaking Esports';
$metaDescription = isset($pageDescription) ? (string)$pageDescription : 'Temukan skuad scrim dan mabar esports sesuai role kamu, bangun tim, dan naikkan peringkat MMR di ArenaHub.';
?>
<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($documentTitle) ?></title>
    <meta name="description" content="<?= e($metaDescription) ?>">
    <meta name="theme-color" content="#0b0f19">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="ArenaHub">
    <meta property="og:title" content="<?= e($documentTitle) ?>">
    <meta property="og:description" content="<?= e($metaDescription) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 64 64'%3E%3Crect width='64' height='64' rx='14' fill='%232563eb'/%3E%3Cpath d='M36 8 16 36h14l-4 20 22-30H34z' fill='white'/%3E%3C/svg%3E">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="stylesheet" href="style.css?v=<?= (int)@filemtime(__DIR__ . '/style.css') ?>"> //ini gk ada filenya
    <link rel="stylesheet" href="header.css">
</head>
<body class="header-body">

    <a href="#main-content" class="header-skip-link">Lewati ke konten utama</a>

    <header id="site-header" class="header-wrapper ah-header">
        <div class="header-container">
            <div class="header-bar">

                <div class="header-start">
                    <a href="index.php" class="header-brand">
                        <div class="header-logo-mark ah-logo-mark">
                            <i class="fa-solid fa-bolt header-logo-mark__icon"></i>
                        </div>
                        <div>
                            <span class="header-brand__name">Arena<span class="header-brand__name-accent">Hub</span></span>
                            <span class="header-brand__badge font-mono-num">Esports</span>
                        </div>
                    </a>

                    <nav class="header-nav">
                        <a href="index.php" class="ah-nav-link header-nav-link <?= $currentPage === 'index.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-compass header-nav-link__icon"></i>Explore Arena
                        </a>
                        <?php if (isLoggedIn()): ?>
                        <a href="room_create.php" class="ah-nav-link header-nav-link <?= $currentPage === 'room_create.php' ? 'header-nav-link--active' : '' ?>">
                            <i class="fa-solid fa-plus-circle header-nav-link__icon"></i>Buat Room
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
                        $headerbadge = getTierBadge((int)$currentUser['mmr_points']);
                    ?>
                        <div class="header-mmr">
                            <i class="header-mmr__icon <?= e($headerbadge['icon']) ?>"></i>
                            <div class="header-mmr__info">
                                <span class="header-mmr__value font-mono-num"><?= (int)$currentUser['mmr_points'] ?> MMR</span>
                                <span class="header-mmr__tier <?= e($headerbadge['text']) ?>"><?= e($headerbadge['tier']) ?></span>
                            </div>
                        </div>

                        <a href="profile.php" class="header-profile-link" title="Profil & Role Favorit">
                            <div class="header-profile-link__avatar">
                                <?= e(initialOf($currentUser['name'])) ?>
                            </div>
                            <div class="header-profile-link__text">
                                <p class="header-profile-link__name"><?= e($currentUser['name']) ?></p>
                                <p class="header-profile-link__role">Role: <?= e($currentUser['fav_role']) ?></p>
                            </div>
                        </a>

                        <a href="logout.php" class="header-logout-button" title="Keluar / Logout">
                            <i class="fa-solid fa-right-from-bracket"></i>
                        </a>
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
                    <i class="fa-solid fa-compass header-mobile-nav__icon"></i>Explore
                </a>
                <?php if (isLoggedIn()): ?>
                <a href="room_create.php" class="header-mobile-nav__link <?= $currentPage === 'room_create.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-plus-circle header-mobile-nav__icon"></i>Buat Room
                </a>
                <?php endif; ?>
                <a href="leaderboard.php" class="header-mobile-nav__link <?= $currentPage === 'leaderboard.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-ranking-star header-mobile-nav__icon"></i>Leaderboard
                </a>
                <a href="history.php" class="header-mobile-nav__link <?= $currentPage === 'history.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-clock-rotate-left header-mobile-nav__icon"></i>Riwayat
                </a>
                <?php if (isAdmin()): ?>
                <a href="admin_dashboard.php" class="header-mobile-nav__link header-mobile-nav__link--admin <?= $currentPage === 'admin_dashboard.php' ? 'header-mobile-nav__link--active' : '' ?>">
                    <i class="fa-solid fa-screwdriver-wrench header-mobile-nav__icon"></i>Admin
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
            <div role="status" class="ah-flash header-flash <?= $alertStyle ?>">
                <div class="header-flash__content">
                    <i class="header-flash__icon <?= $alertIcon ?>"></i>
                    <span class="header-flash__message"><?= e($flash['message']) ?></span>
                </div>
            </div>
        <?php endif; ?>
