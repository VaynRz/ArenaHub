(function () {
    'use strict';

    var root = document.documentElement;
    var DISMISS_KEY = 'ah-install-dismissed';
    var DISMISS_MS = 7 * 24 * 60 * 60 * 1000;

    function safeGet(k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } }
    function safeSet(k, v) { try { window.localStorage.setItem(k, v); } catch (e) {  } }

    function isStandalone() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) ||
            window.navigator.standalone === true;
    }
    if (isStandalone()) { root.classList.add('is-standalone'); }

    function applySnowPref(on) {
        root.classList.toggle('ah-no-snow', !on);
        safeSet('ah-snow', on ? 'on' : 'off');
    }
    document.querySelectorAll('[data-pref-snow]').forEach(function (el) {
        el.checked = safeGet('ah-snow') !== 'off';
        el.addEventListener('change', function () { applySnowPref(el.checked); });
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('sw.js').catch(function () {  });
        });
    }

    var toastEl = null, toastTimer = null;
    function toast(msg, kind) {
        if (!toastEl) {
            toastEl = document.createElement('div');
            toastEl.className = 'ah-pwa-toast';
            toastEl.setAttribute('role', 'status');
            toastEl.setAttribute('aria-live', 'polite');
            document.body.appendChild(toastEl);
        }
        toastEl.textContent = msg;
        toastEl.setAttribute('data-kind', kind || 'info');
        toastEl.classList.add('is-visible');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { toastEl.classList.remove('is-visible'); }, 3200);
    }
    window.addEventListener('offline', function () { toast('Kamu sedang offline', 'warn'); });
    window.addEventListener('online', function () { toast('Kembali online', 'ok'); });

    var deferredPrompt = null;
    var banner = null;

    function hideBanner() { if (banner) { banner.classList.remove('is-visible'); } }

    function buildBanner() {
        banner = document.createElement('div');
        banner.className = 'ah-install';
        banner.setAttribute('role', 'dialog');
        banner.setAttribute('aria-label', 'Pasang aplikasi ArenaHub');
        banner.innerHTML =
            '<img class="ah-install__icon" src="assets/icons/icon-192.png" alt="" width="44" height="44">' +
            '<div class="ah-install__text"><strong>Pasang ArenaHub</strong>' +
            '<span>Akses cepat dari layar utama, tampil layar penuh.</span></div>' +
            '<button type="button" class="ah-install__btn" data-install>Pasang</button>' +
            '<button type="button" class="ah-install__close" data-install-close aria-label="Tutup">&times;</button>';
        document.body.appendChild(banner);

        banner.querySelector('[data-install]').addEventListener('click', function () {
            if (!deferredPrompt) { return; }
            var p = deferredPrompt;
            deferredPrompt = null;
            hideBanner();
            p.prompt();
            if (p.userChoice) { p.userChoice.then(function () {  }); }
        });
        banner.querySelector('[data-install-close]').addEventListener('click', function () {
            safeSet(DISMISS_KEY, String(Date.now()));
            hideBanner();
        });
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;

        document.querySelectorAll('[data-pwa-install]').forEach(function (el) { el.hidden = false; });

        var last = parseInt(safeGet(DISMISS_KEY) || '0', 10);
        if (last && Date.now() - last < DISMISS_MS) { return; }
        if (!banner) { buildBanner(); }
        setTimeout(function () { banner.classList.add('is-visible'); }, 1800);
    });

    document.addEventListener('click', function (ev) {
        var trigger = ev.target.closest && ev.target.closest('[data-pwa-install]');
        if (!trigger || !deferredPrompt) { return; }
        ev.preventDefault();
        var p = deferredPrompt;
        deferredPrompt = null;
        hideBanner();
        trigger.hidden = true;
        p.prompt();
    });

    window.addEventListener('appinstalled', function () {
        deferredPrompt = null;
        hideBanner();
        document.querySelectorAll('[data-pwa-install]').forEach(function (el) { el.hidden = true; });
        toast('ArenaHub terpasang', 'ok');
    });
})();
