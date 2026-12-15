(function () {
    'use strict';
    var AH = window.AH;
    if (!AH) { return; }
    var doc = document;
    var qs = AH.qs, qsa = AH.qsa, el = AH.el;

    var HTML_HEADERS = { 'X-Requested-With': 'fetch' };

    function fetchHtml(url, signal) {
        return fetch(url, { credentials: 'same-origin', headers: HTML_HEADERS, signal: signal })
            .then(function (r) {
                if (!r.ok) { throw new Error('http ' + r.status); }
                return r.text();
            })
            .then(function (html) { return new DOMParser().parseFromString(html, 'text/html'); });
    }

    function normalizeHtml(html) {
        return html.replace(/\s+/g, ' ').replace(/> </g, '><').trim();
    }

    var Live = AH.live = {
        root: null, scope: '', id: '', version: null, timer: null, backoff: 0, busy: false,
        indicator: null, lastOk: 0, selfUntil: 0, baseInterval: 6000
    };

    function setIndicator(state) {
        if (!Live.indicator) { return; }
        var ind = Live.indicator;
        ind.classList.toggle('is-offline', state === 'offline');
        ind.classList.toggle('is-syncing', state === 'syncing');
        var label = qs('.ah-live__label', ind);
        if (!label) { return; }
        if (state === 'offline') { label.textContent = 'Offline - mencoba lagi'; }
        else if (state === 'syncing') { label.textContent = 'Memperbarui...'; }
        else { label.textContent = 'LIVE'; }
    }

    Live.markSelf = function () { Live.selfUntil = Date.now() + 4000; };

    function schedule(delay) {
        clearTimeout(Live.timer);
        Live.timer = setTimeout(poll, delay);
    }

    function poll() {
        if (doc.hidden) { schedule(Live.baseInterval); return; }
        var url = 'live_state.php?scope=' + encodeURIComponent(Live.scope) + (Live.id ? '&id=' + encodeURIComponent(Live.id) : '');
        fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.json(); })
            .then(function (data) {
                Live.backoff = 0;
                Live.lastOk = Date.now();
                setIndicator('ok');
                if (data.version === 'gone') {
                    AH.toast({ type: 'warn', title: 'Room tidak lagi tersedia', message: 'Room ini telah dihapus oleh host atau admin.', action: { label: 'Ke Explore', href: 'index.php' }, duration: 0 });
                    return;
                }
                if (Live.version === null) { Live.version = data.version; }
                else if (data.version !== Live.version) {
                    return Live.refresh().then(function () { Live.version = data.version; });
                }
            })
            .catch(function () {
                Live.backoff = Math.min(Live.backoff ? Live.backoff * 2 : Live.baseInterval, 60000);
                setIndicator('offline');
            })
            .then(function () { schedule(Live.backoff || Live.baseInterval); });
    }

    Live.refresh = function () {
        if (Live.busy) { return Promise.resolve(); }
        Live.busy = true;
        setIndicator('syncing');
        return fetchHtml(window.location.href)
            .then(function (newDoc) { applyRegions(newDoc); setIndicator('ok'); })
            .catch(function () { setIndicator('offline'); })
            .then(function () { Live.busy = false; });
    };

    function slotMap(root) {
        var map = {};
        qsa('[data-slot-id]', root).forEach(function (n) {
            map[n.getAttribute('data-slot-id')] = {
                node: n,
                player: n.getAttribute('data-player-id') || '0',
                name: n.getAttribute('data-player-name') || '',
                role: n.getAttribute('data-role') || ''
            };
        });
        return map;
    }

    function applyRegions(newDoc) {
        var meId = (doc.body.getAttribute('data-user-id') || '0');
        var self = Date.now() < Live.selfUntil;
        var regions = qsa('[data-live-region]');
        var changedAny = false;

        regions.forEach(function (region) {
            var name = region.getAttribute('data-live-region');
            var fresh = qs('[data-live-region="' + name + '"]', newDoc);
            if (!fresh) { return; }
            if (normalizeHtml(region.innerHTML) === normalizeHtml(fresh.innerHTML)) { return; }
            changedAny = true;

            if (name === 'lineup') {
                var before = slotMap(region);
                var scrollY = window.scrollY;
                region.innerHTML = fresh.innerHTML;
                var after = slotMap(region);
                Object.keys(after).forEach(function (sid) {
                    var a = after[sid], b = before[sid];
                    if (!b) { a.node.classList.add('is-flash'); return; }
                    if (a.player !== b.player) {
                        a.node.classList.add('is-flash');
                        if (!self) {
                            if (b.player === '0' && a.player !== meId) {
                                AH.toast({ type: 'info', title: 'Slot diambil', message: a.name + ' mengambil slot ' + a.role + '.' });
                            } else if (a.player === '0' && b.player !== meId) {
                                AH.toast({ type: 'warn', title: 'Slot kosong', message: b.name + ' meninggalkan slot ' + a.role + '.' });
                            } else if (a.player !== '0' && b.player !== '0' && a.player !== meId) {
                                AH.toast({ type: 'info', title: 'Roster berubah', message: 'Slot ' + a.role + ' kini diisi ' + a.name + '.' });
                            }
                            if (a.player === '0' && b.player === meId) {
                                AH.toast({ type: 'error', title: 'Slot kamu dikosongkan', message: 'Host mengosongkan slot ' + a.role + ' milikmu.' });
                            }
                        }
                    }
                });
                window.scrollTo(0, scrollY);
            } else if (name === 'comments') {
                var list = qs('[data-comment-list]', region) || region;
                var nearBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
                var oldIds = {};
                qsa('[data-comment-id]', region).forEach(function (n) { oldIds[n.getAttribute('data-comment-id')] = true; });
                region.innerHTML = fresh.innerHTML;
                var newList = qs('[data-comment-list]', region) || region;
                var lastAuthor = '', lastIsMe = false, fresh_ = 0;
                qsa('[data-comment-id]', region).forEach(function (n) {
                    if (!oldIds[n.getAttribute('data-comment-id')]) {
                        n.classList.add('is-new');
                        fresh_++;
                        lastAuthor = n.getAttribute('data-comment-author') || '';
                        lastIsMe = n.getAttribute('data-comment-user') === meId;
                    }
                });
                if (nearBottom || self) { newList.scrollTop = newList.scrollHeight; }
                if (fresh_ > 0 && !self && !lastIsMe) {
                    AH.toast({ type: 'info', title: 'Pesan koordinasi baru', message: lastAuthor + (fresh_ > 1 ? ' dan ' + (fresh_ - 1) + ' pesan lain' : ' mengirim pesan.') });
                }
            } else if (name === 'summary') {
                var oldStatus = region.getAttribute('data-status');
                region.innerHTML = fresh.innerHTML;
                var newStatus = fresh.getAttribute('data-status');
                region.setAttribute('data-status', newStatus || '');
                if (oldStatus && newStatus && oldStatus !== newStatus && !self) {
                    var labels = { open: 'dibuka kembali', full: 'penuh', finished: 'selesai', cancelled: 'dibatalkan' };
                    AH.toast({ type: newStatus === 'full' ? 'success' : 'info', title: 'Status room berubah', message: 'Room kini ' + (labels[newStatus] || newStatus) + '.' });
                }
            } else if (name === 'result') {
                var hadResult = !!qs('[data-match-result]', region);
                region.innerHTML = fresh.innerHTML;
                if (!hadResult && qs('[data-match-result]', region)) {
                    AH.toast({ type: 'success', title: 'Pertandingan selesai', message: 'Hasil akhir sudah dicatat.', duration: 6500 });
                }
            } else {
                region.innerHTML = fresh.innerHTML;
                if (region.hasAttribute('data-flash-rows')) {
                    qsa('[data-flash-on-change]', region).forEach(function (n) { n.classList.add('is-flash'); });
                }
            }
            AH.init(region);
        });

        if (changedAny && Live.scope === 'leaderboard') { trendLeaderboard(true); }
    }

    function initLive() {
        var root = qs('[data-live-scope]');
        if (!root) { return; }
        Live.root = root;
        Live.scope = root.getAttribute('data-live-scope');
        Live.id = root.getAttribute('data-live-id') || '';
        Live.baseInterval = Live.scope === 'room' ? 5000 : 12000;
        Live.indicator = qs('[data-live-indicator]');
        schedule(Live.baseInterval);
        doc.addEventListener('visibilitychange', function () { if (!doc.hidden) { schedule(300); } });
        window.addEventListener('online', function () { schedule(300); });
        window.addEventListener('offline', function () { setIndicator('offline'); });
    }

    function initLiveForms() {
        qsa('form[data-live-form]').forEach(function (form) {
            if (form._ahLive) { return; }
            form._ahLive = true;
            var targetSel = form.getAttribute('data-live-form') || '[data-live-target]';
            var abortCtl = null;
            var skeletonTpl = qs('template[data-skeleton]');
            var searchInput = qs('[data-search-input]', form);
            var clearBtn = qs('[data-search-clear]', form);

            function currentTarget() { return qs(targetSel); }

            function buildUrl(extra) {
                var params = new URLSearchParams();
                new FormData(form).forEach(function (v, k) {
                    if (k === 'csrf_token') { return; }
                    var s = String(v).trim();
                    if (s === '' || s === '0') { return; }
                    params.append(k, s);
                });
                if (extra) { Object.keys(extra).forEach(function (k) { params.set(k, extra[k]); }); }
                var action = form.getAttribute('action') || window.location.pathname.split('/').pop() || 'index.php';
                var qsStr = params.toString();
                return action + (qsStr ? '?' + qsStr : '');
            }

            function run(url, push) {
                var target = currentTarget();
                if (!target) { form.submit(); return; }
                if (abortCtl) { abortCtl.abort(); }
                abortCtl = new AbortController();
                var started = Date.now();
                var skelTimer = setTimeout(function () {
                    if (skeletonTpl) { target.innerHTML = ''; target.appendChild(skeletonTpl.content.cloneNode(true)); }
                    else { target.classList.add('is-loading-state'); }
                }, 140);
                target.setAttribute('aria-busy', 'true');
                if (!skeletonTpl) { target.classList.add('is-loading-state'); }

                fetchHtml(url, abortCtl.signal).then(function (newDoc) {
                    var fresh = qs(targetSel, newDoc);
                    if (!fresh) { throw new Error('target hilang'); }
                    clearTimeout(skelTimer);
                    var minWait = skeletonTpl && (Date.now() - started) > 140 ? 0 : 0;
                    setTimeout(function () {
                        target.innerHTML = fresh.innerHTML;
                        target.classList.remove('is-loading-state');
                        target.removeAttribute('aria-busy');
                        target.classList.remove('is-swapped');
                        void target.offsetWidth;
                        target.classList.add('is-swapped');
                        var count = fresh.getAttribute('data-result-count');
                        if (count !== null) { AH.announce(count + ' ' + (fresh.getAttribute('data-result-noun') || 'hasil') + ' ditemukan'); }
                        AH.init(target);
                        if (push === 'push') { history.pushState({ ahLive: true }, '', url); }
                        else { history.replaceState({ ahLive: true }, '', url); }
                        if (Live.scope) { Live.version = null; }
                        if (Live.scope === 'leaderboard') { trendLeaderboard(false); }
                    }, minWait);
                }).catch(function (err) {
                    clearTimeout(skelTimer);
                    if (err && err.name === 'AbortError') { return; }
                    target.classList.remove('is-loading-state');
                    target.removeAttribute('aria-busy');
                    AH.toast({ type: 'error', title: 'Gagal memuat hasil', message: 'Periksa koneksi lalu coba lagi.' });
                });
            }

            var debounced = AH.debounce(function () { run(buildUrl(), 'replace'); }, 280);

            form.addEventListener('submit', function (ev) { ev.preventDefault(); run(buildUrl(), 'push'); });
            form.addEventListener('input', function (ev) {
                if (ev.target === searchInput) {
                    if (clearBtn) { clearBtn.hidden = searchInput.value === ''; }
                    debounced();
                }
            });
            form.addEventListener('change', function (ev) {
                if (ev.target === searchInput) { return; }
                run(buildUrl(), 'push');
            });
            if (clearBtn) {
                clearBtn.addEventListener('click', function () {
                    searchInput.value = '';
                    clearBtn.hidden = true;
                    searchInput.focus();
                    run(buildUrl(), 'replace');
                });
            }
            doc.addEventListener('click', function (ev) {
                var reset = ev.target.closest && ev.target.closest('[data-live-reset]');
                if (reset && form.contains(reset) || (reset && reset.getAttribute('data-live-reset') === form.id)) {
                    ev.preventDefault();
                    qsa('input[type="text"], input[type="search"]', form).forEach(function (i) { i.value = ''; });
                    qsa('select', form).forEach(function (s) { s.selectedIndex = 0; });
                    qsa('input[type="checkbox"]', form).forEach(function (c) { c.checked = false; });
                    qsa('input[type="radio"]', form).forEach(function (r) { r.checked = r.defaultValue === '' || r.defaultValue === '0' && r.hasAttribute('data-default'); });
                    qsa('input[type="radio"][data-default]', form).forEach(function (r) { r.checked = true; });
                    if (clearBtn) { clearBtn.hidden = true; }
                    run(buildUrl(), 'push');
                }

                var pg = ev.target.closest && ev.target.closest('nav[aria-label="Navigasi halaman"] a');
                var tgt = currentTarget();
                if (pg && tgt && tgt.contains(pg) && !ev.metaKey && !ev.ctrlKey) {
                    ev.preventDefault();
                    run(pg.getAttribute('href'), 'push');
                    tgt.scrollIntoView({ behavior: AH.reduceMotion ? 'auto' : 'smooth', block: 'start' });
                }
            });
            window.addEventListener('popstate', function () {
                if (window.location.search !== undefined) { window.location.reload(); }
            });
        });
    }

    doc.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.matches || !form.matches('form[data-ajax]') || ev.defaultPrevented) { return; }
        ev.preventDefault();
        if (form._ahBusy) { return; }
        form._ahBusy = true;
        var submitter = ev.submitter || qs('button[type="submit"]', form);
        var data = new FormData(form);
        if (submitter && submitter.name) { data.set(submitter.name, submitter.value); }
        AH.setLoading(submitter, true);
        Live.markSelf();

        fetch(form.getAttribute('action') || window.location.href, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
        }).then(function (r) {
            return r.json().catch(function () { throw new Error('bukan json'); });
        }).then(function (res) {
            if (res && res.ok) {
                if (res.message) { AH.toast({ type: 'success', message: res.message }); }
                if (form.hasAttribute('data-ajax-reset')) { form.reset(); var f = qs('input[type="text"], textarea', form); if (f) { f.focus(); } }
                if (res.redirect) { setTimeout(function () { window.location.href = res.redirect; }, 650); return; }
            } else {
                AH.toast({ type: 'error', title: 'Tidak berhasil', message: (res && res.message) || 'Permintaan gagal diproses.' });
            }
            Live.markSelf();
            if (Live.scope === 'room') { return Live.refresh(); }
        }).catch(function () {

            form.removeAttribute('data-ajax');
            AH.setLoading(submitter, false);
            form.submit();
        }).then(function () {
            form._ahBusy = false;
            AH.setLoading(submitter, false);
        });
    });

    doc.addEventListener('click', function (ev) {
        var a = ev.target.closest && ev.target.closest('a[data-player-drawer]');
        if (!a || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.button > 0) { return; }
        ev.preventDefault();
        var id = a.getAttribute('data-player-drawer');
        AH.drawer.open({ title: 'Profil Pemain', url: 'player_card.php?id=' + encodeURIComponent(id) });
    });

    var TREND_KEY = 'ah_rank_snapshot_v1';
    function trendLeaderboard(flash) {
        var rows = qsa('[data-rank-row]');
        if (!rows.length) { return; }
        var prev = {};
        try { prev = JSON.parse(AH.storage.get(TREND_KEY) || '{}'); } catch (e) { prev = {}; }
        var snapshot = {};
        var hasPrev = Object.keys(prev).length > 0;
        rows.forEach(function (row) {
            var id = row.getAttribute('data-player-id');
            var rank = parseInt(row.getAttribute('data-rank'), 10);
            snapshot[id] = rank;
            var slot = qs('[data-rank-trend]', row);
            if (!slot) { return; }
            slot.innerHTML = '';
            if (!hasPrev || prev[id] === undefined) { return; }
            var diff = prev[id] - rank;
            if (diff === 0) { return; }
            var up = diff > 0;
            slot.appendChild(el('span', { class: 'ah-rank-move ah-rank-move--' + (up ? 'up' : 'down'), title: (up ? 'Naik ' : 'Turun ') + Math.abs(diff) + ' peringkat sejak kunjungan terakhir' }, [
                el('i', { class: 'fa-solid fa-caret-' + (up ? 'up' : 'down'), 'aria-hidden': 'true' }),
                String(Math.abs(diff)),
                el('span', { class: 'ah-sr-only', text: up ? ' naik' : ' turun' })
            ]));
            if (flash) { row.classList.add('is-flash'); }
        });

        var merged = Object.assign({}, prev, snapshot);
        AH.storage.set(TREND_KEY, JSON.stringify(merged));
    }
    AH.trendLeaderboard = trendLeaderboard;

    function boot() {
        initLive();
        initLiveForms();
        if (qs('[data-rank-row]')) { setTimeout(function () { trendLeaderboard(false); }, 0); }
        var meRow = qs('.leaderboard-table__row--me');
        if (meRow && window.location.hash === '#me') {
            setTimeout(function () { meRow.scrollIntoView({ behavior: AH.reduceMotion ? 'auto' : 'smooth', block: 'center' }); }, 300);
        }
        var comments = qs('[data-comment-list]');
        if (comments) { comments.scrollTop = comments.scrollHeight; }
    }
    if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();