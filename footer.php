</main>

<link rel="stylesheet" href="footer.css?v=<?= (int)@filemtime(__DIR__ . '/footer.css') ?>">

<footer class="ah-footer footer-shell">
    <div class="footer-container">
        <div class="footer-grid">
            <div class="footer-brand-column">
                <div class="footer-brand">
                    <img src="assets/icons/arenabiru.jpeg" alt="ArenaHub" class="w-9 h-9 rounded-xl object-cover">
                    <span class="footer-brand-name">Arena<span class="footer-brand-accent">Hub</span></span>
                </div>
                <button type="button" class="footer-install-btn" data-pwa-install hidden>
                    <i class="fa-solid fa-mobile-screen-button"></i>Pasang Aplikasi
                </button>
            </div>

            <div class="footer-nav-column">
                <h3 class="footer-section-title">Navigasi</h3>
                <ul class="footer-nav-list">
                    <li><a href="index.php" class="footer-nav-link"><i class="fa-solid fa-compass footer-nav-icon"></i>Explore Arena</a></li>
                    <li><a href="leaderboard.php" class="footer-nav-link"><i class="fa-solid fa-ranking-star footer-nav-icon"></i>Leaderboard</a></li>
                    <li><a href="history.php" class="footer-nav-link"><i class="fa-solid fa-clock-rotate-left footer-nav-icon"></i>Riwayat Skor</a></li>
                    <?php if (isLoggedIn()): ?><li><a href="notifications.php" class="footer-nav-link"><i class="fa-solid fa-bell footer-nav-icon"></i>Notifikasi</a></li><?php endif; ?>
                </ul>
            </div>

            <div class="footer-team-column">
                <h3 class="footer-section-title">Tim Pengembang</h3>
                <p class="footer-team-class">Kelompok 7 &middot; TI 2025 F</p>
                <p class="footer-team-members">Andrean &middot; Viandika &middot; Naufal &middot; Gabriel</p>
            </div>
        </div>
    </div>
</footer>

<button type="button" id="to-top" class="ah-to-top" aria-label="Kembali ke atas" title="Kembali ke atas">
    <i class="fa-solid fa-arrow-up"></i>
</button>

<script src="snow.js?v=<?= (int)@filemtime(__DIR__ . '/snow.js') ?>" defer></script>
<script src="pwa.js?v=<?= (int)@filemtime(__DIR__ . '/pwa.js') ?>" defer></script>
<script src="ui.js?v=<?= (int)@filemtime(__DIR__ . '/ui.js') ?>"></script>
<script src="live.js?v=<?= (int)@filemtime(__DIR__ . '/live.js') ?>"></script>
<?php if (isLoggedIn()): ?><script src="notif.js?v=<?= (int)@filemtime(__DIR__ . '/notif.js') ?>"></script><?php endif; ?>
<script src="share.js?v=<?= (int)@filemtime(__DIR__ . '/share.js') ?>"></script>
<script src="datepicker.js?v=<?= (int)@filemtime(__DIR__ . '/datepicker.js') ?>"></script>
<script>
(function () {
    var header = document.getElementById('site-header');
    var toTop = document.getElementById('to-top');

    function onScroll() {
        var y = window.scrollY || document.documentElement.scrollTop;
        if (header) { header.classList.toggle('is-scrolled', y > 8); }
        if (toTop) { toTop.classList.toggle('is-visible', y > 400); }
    }

    if (toTop) {
        toTop.addEventListener('click', function () {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }

    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();
})();
</script>

</body>
</html>