(function () {
    'use strict';
    var AH = window.AH;
    if (!AH) { return; }
    var doc = document, qs = AH.qs, qsa = AH.qsa, el = AH.el;

    var bell = qs('#notif-bell');
    var panel = qs('#notif-panel');
    var badge = qs('#notif-badge');
    if (!bell || !panel) { return; }

    var list = qs('.ah-notif-panel__list', panel);
    var lastId = parseInt(bell.getAttribute('data-max-id') || '0', 10);
    var unread = parseInt(bell.getAttribute('data-unread') || '0', 10);
    var baseTitle = doc.title;
    var open = false;

    function postForm(data) {
        var fd = new FormData();
        Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        fd.append('csrf_token', AH.csrf());
        return fetch('notif_api.php', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); });
    }

    function setUnread(n, bump) {
        unread = n;
        badge.hidden = n <= 0;
        badge.textContent = n > 99 ? '99+' : String(n);
        bell.setAttribute('aria-label', n > 0 ? 'Notifikasi, ' + n + ' belum dibaca' : 'Notifikasi');
        doc.title = (n > 0 ? '(' + n + ') ' : '') + baseTitle;
        if (bump && !AH.reduceMotion) {
            badge.classList.remove('is-bump'); void badge.offsetWidth; badge.classList.add('is-bump');
            bell.classList.remove('is-ringing'); void bell.offsetWidth; bell.classList.add('is-ringing');
        }
    }

    function renderItem(n) {
        var node = el(n.link ? 'a' : 'div', {
            class: 'ah-notif ah-notif--' + n.tone + (n.read ? ' is-read' : ''),
            href: n.link || null, 'data-id': n.id, role: n.link ? null : 'listitem'
        }, [
            el('span', { class: 'ah-notif__icon', 'aria-hidden': 'true' }, [el('i', { class: n.icon })]),
            el('span', null, [
                el('span', { class: 'ah-notif__title', text: n.title }),
                n.body ? el('span', { class: 'ah-notif__body', text: n.body }) : null,
                el('span', { class: 'ah-notif__time', text: n.ago })
            ]),
            el('span', { class: 'ah-notif__dot', 'aria-hidden': 'true' })
        ]);
        node.addEventListener('click', function () {
            if (!n.read) { n.read = true; node.classList.add('is-read'); postForm({ action: 'read', id: n.id }); }
        });
        var li = el('li', null, [node]);
        return li;
    }

    function skeleton() {
        list.innerHTML = '';
        for (var i = 0; i < 3; i++) {
            list.appendChild(el('li', { class: 'ah-skel-row' }, [
                el('span', { class: 'ah-skel ah-skel--circle' }),
                el('span', { style: 'flex:1' }, [el('span', { class: 'ah-skel ah-skel--line', style: 'width:80%' }), el('span', { class: 'ah-skel ah-skel--line', style: 'width:55%;margin-top:.5rem' })])
            ]));
        }
    }

    function load() {
        skeleton();
        list.setAttribute('aria-busy', 'true');
        fetch('notif_api.php?action=list&limit=10', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                list.innerHTML = '';
                list.removeAttribute('aria-busy');
                if (!d.items.length) {
                    list.appendChild(el('li', { class: 'ah-notif-empty' }, [el('i', { class: 'fa-regular fa-bell-slash', 'aria-hidden': 'true' }), 'Belum ada notifikasi.']));
                } else {
                    d.items.forEach(function (n) { list.appendChild(renderItem(n)); });
                }
                setUnread(d.unread, false);
            })
            .catch(function () {
                list.innerHTML = '';
                list.appendChild(el('li', { class: 'ah-notif-empty' }, ['Gagal memuat notifikasi.']));
            });
    }

    function setOpen(on) {
        open = on;
        panel.hidden = !on;
        bell.setAttribute('aria-expanded', on ? 'true' : 'false');
        if (on) { load(); }
    }

    bell.addEventListener('click', function (ev) { ev.stopPropagation(); setOpen(!open); });
    doc.addEventListener('click', function (ev) { if (open && !panel.contains(ev.target) && !bell.contains(ev.target)) { setOpen(false); } });
    doc.addEventListener('keydown', function (ev) { if (open && ev.key === 'Escape') { setOpen(false); bell.focus(); } });

    var readAll = qs('[data-notif-read-all]', panel);
    if (readAll) {
        readAll.addEventListener('click', function () {
            postForm({ action: 'read_all' }).then(function (d) {
                if (d && d.ok) {
                    qsa('.ah-notif', panel).forEach(function (n) { n.classList.add('is-read'); });
                    setUnread(0, false);
                    AH.toast({ type: 'success', message: 'Semua notifikasi ditandai sudah dibaca.' });
                }
            });
        });
    }

    function poll() {
        if (doc.hidden) { return; }
        fetch('notif_api.php?action=poll&after=' + lastId, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
            .then(function (d) {
                if (!d.ok) { return; }
                var grew = d.unread > unread;
                setUnread(d.unread, grew);
                if (d.max_id > lastId) { lastId = d.max_id; }
                var items = d.items || [];
                items.slice(0, 3).forEach(function (n) {
                    AH.toast({ type: n.tone === 'danger' ? 'error' : (n.tone === 'warn' ? 'warn' : (n.tone === 'success' ? 'success' : 'info')), title: n.title, message: n.body, action: n.link ? { label: 'Lihat', href: n.link } : null, duration: 7000 });
                });
                if (items.length > 3) { AH.toast({ type: 'info', message: '+' + (items.length - 3) + ' notifikasi baru lainnya.' }); }
                if (open && items.length) { load(); }
            })
            .catch(function () {  });
    }
    AH.notifPoll = poll;
    setInterval(poll, 20000);
    doc.addEventListener('visibilitychange', function () { if (!doc.hidden) { poll(); } });
    setUnread(unread, false);
})();