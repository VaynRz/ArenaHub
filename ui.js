(function () {
    'use strict';

    var AH = window.AH = window.AH || {};
    var doc = document;
    var reduceMotion = !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    AH.reduceMotion = reduceMotion;
    doc.documentElement.classList.add('ah-js');

    function qs(sel, root) { return (root || doc).querySelector(sel); }
    function qsa(sel, root) { return Array.prototype.slice.call((root || doc).querySelectorAll(sel)); }
    function el(tag, attrs, children) {
        var node = doc.createElement(tag);
        if (attrs) {
            Object.keys(attrs).forEach(function (k) {
                var v = attrs[k];
                if (v === null || v === undefined || v === false) { return; }
                if (k === 'class') { node.className = v; }
                else if (k === 'text') { node.textContent = v; }
                else if (k === 'html') { node.innerHTML = v; }
                else if (k.slice(0, 2) === 'on' && typeof v === 'function') { node.addEventListener(k.slice(2), v); }
                else { node.setAttribute(k, v === true ? '' : v); }
            });
        }
        (children || []).forEach(function (c) {
            if (c === null || c === undefined) { return; }
            node.appendChild(typeof c === 'string' ? doc.createTextNode(c) : c);
        });
        return node;
    }
    AH.qs = qs; AH.qsa = qsa; AH.el = el;
    AH.csrf = function () {
        var m = qs('meta[name="csrf-token"]');
        return m ? m.getAttribute('content') : '';
    };
    AH.debounce = function (fn, wait) {
        var t;
        return function () {
            var args = arguments, ctx = this;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(ctx, args); }, wait);
        };
    };
    AH.storage = {
        get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) {  } }
    };

    var serverNow = parseInt((doc.body && doc.body.getAttribute('data-now')) || '0', 10);
    AH.clockOffset = serverNow ? (serverNow * 1000 - Date.now()) : 0;
    AH.now = function () { return Date.now() + AH.clockOffset; };

    var srLive = el('div', { class: 'ah-sr-only', id: 'ah-sr-live', role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true' });
    function ensureSrLive() { if (!srLive.parentNode) { doc.body.appendChild(srLive); } }
    AH.announce = function (msg) {
        ensureSrLive();
        srLive.textContent = '';
        setTimeout(function () { srLive.textContent = msg; }, 60);
    };

    var toastRoot = null;
    var TOAST_ICON = {
        success: 'fa-solid fa-circle-check',
        error: 'fa-solid fa-triangle-exclamation',
        warn: 'fa-solid fa-circle-exclamation',
        info: 'fa-solid fa-circle-info'
    };
    var lastToast = { key: '', at: 0 };

    function ensureToastRoot() {
        if (toastRoot && toastRoot.parentNode) { return toastRoot; }
        toastRoot = el('div', { class: 'ah-toast-root', id: 'ah-toast-root', role: 'region', 'aria-label': 'Pemberitahuan' });
        doc.body.appendChild(toastRoot);
        return toastRoot;
    }

    AH.toast = function (opts) {
        opts = opts || {};
        var type = TOAST_ICON[opts.type] ? opts.type : 'info';
        var key = type + '|' + (opts.title || '') + '|' + (opts.message || '');
        var now = Date.now();
        if (key === lastToast.key && now - lastToast.at < 1200) { return function () {}; }
        lastToast = { key: key, at: now };

        var root = ensureToastRoot();
        var duration = opts.duration === 0 ? 0 : (opts.duration || (type === 'error' ? 7000 : 5000));
        var node = el('div', {
            class: 'ah-toast ah-toast--' + type,
            role: type === 'error' ? 'alert' : 'status'
        });
        if (duration) { node.style.setProperty('--toast-duration', duration + 'ms'); }

        var body = el('div', null, [
            opts.title ? el('strong', { class: 'ah-toast__title', text: opts.title }) : null,
            opts.message ? el('span', { class: 'ah-toast__msg', text: opts.message }) : null
        ]);
        if (opts.action && opts.action.label) {
            var act = opts.action.href
                ? el('a', { class: 'ah-toast__action', href: opts.action.href, text: opts.action.label })
                : el('button', { class: 'ah-toast__action', type: 'button', text: opts.action.label });
            act.addEventListener('click', function () {
                if (typeof opts.action.onClick === 'function') { opts.action.onClick(); }
                dismiss();
            });
            body.appendChild(el('div', { class: 'ah-toast__actions' }, [act]));
        }

        var closeBtn = el('button', { class: 'ah-toast__close', type: 'button', 'aria-label': 'Tutup pemberitahuan' }, [
            el('i', { class: 'fa-solid fa-xmark', 'aria-hidden': 'true' })
        ]);
        node.appendChild(el('i', { class: 'ah-toast__icon ' + TOAST_ICON[type], 'aria-hidden': 'true' }));
        node.appendChild(body);
        node.appendChild(closeBtn);
        if (duration) { node.appendChild(el('span', { class: 'ah-toast__bar', 'aria-hidden': 'true' })); }

        var timer = null, gone = false;
        function dismiss() {
            if (gone) { return; }
            gone = true;
            clearTimeout(timer);
            node.classList.add('is-leaving');
            setTimeout(function () { if (node.parentNode) { node.parentNode.removeChild(node); } }, 230);
        }
        function arm() { if (duration) { clearTimeout(timer); timer = setTimeout(dismiss, duration); } }
        closeBtn.addEventListener('click', dismiss);
        node.addEventListener('mouseenter', function () { clearTimeout(timer); node.classList.add('is-paused'); });
        node.addEventListener('mouseleave', function () { node.classList.remove('is-paused'); arm(); });
        node.addEventListener('animationend', function (ev) { if (ev.target === node.querySelector('.ah-toast__bar')) { dismiss(); } });

        root.appendChild(node);

        var all = qsa('.ah-toast:not(.is-leaving)', root);
        while (all.length > 4) {
            var old = all.shift();
            if (old.parentNode) { old.parentNode.removeChild(old); }
        }
        arm();
        return dismiss;
    };
    ['success', 'error', 'warn', 'info'].forEach(function (t) {
        AH.toast[t] = function (message, title, extra) {
            return AH.toast(Object.assign({ type: t, message: message, title: title }, extra || {}));
        };
    });

    function convertFlashes() {
        qsa('[data-flash-type]').forEach(function (n) {
            var type = n.getAttribute('data-flash-type');
            var msg = (n.textContent || '').replace(/\s+/g, ' ').trim();
            if (msg) {
                AH.toast({ type: type === 'success' ? 'success' : (type === 'error' ? 'error' : 'info'), message: msg });
            }
            if (n.parentNode) { n.parentNode.removeChild(n); }
        });
    }

    var layers = [];
    var FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

    function lockScroll(on) {
        if (on) {
            var sbw = window.innerWidth - doc.documentElement.clientWidth;
            doc.body.classList.add('ah-lock');
            if (sbw > 0) { doc.body.style.paddingRight = sbw + 'px'; }
        } else if (!layers.length) {
            doc.body.classList.remove('ah-lock');
            doc.body.style.paddingRight = '';
        }
    }

    function openLayer(overlay, panel, opts) {
        opts = opts || {};
        var layer = { overlay: overlay, panel: panel, opener: doc.activeElement, dismissible: opts.dismissible !== false, onClose: opts.onClose, closed: false };
        layers.push(layer);
        doc.body.appendChild(overlay);
        lockScroll(true);

        overlay.addEventListener('mousedown', function (ev) {
            if (ev.target === overlay && layer.dismissible) { closeLayer(layer); }
        });

        var focusTarget = qs('[data-autofocus]', panel) || qs(FOCUSABLE, panel) || panel;
        if (!panel.hasAttribute('tabindex')) { panel.setAttribute('tabindex', '-1'); }
        setTimeout(function () { try { focusTarget.focus({ preventScroll: true }); } catch (e) {  } }, 30);
        return layer;
    }

    function closeLayer(layer, result) {
        if (layer.closed) { return; }
        layer.closed = true;
        var idx = layers.indexOf(layer);
        if (idx > -1) { layers.splice(idx, 1); }
        layer.overlay.classList.add('is-leaving');
        setTimeout(function () {
            if (layer.overlay.parentNode) { layer.overlay.parentNode.removeChild(layer.overlay); }
            lockScroll(false);
            if (layer.opener && layer.opener.focus && doc.contains(layer.opener)) {
                try { layer.opener.focus({ preventScroll: true }); } catch (e) {  }
            }
            if (typeof layer.onClose === 'function') { layer.onClose(result); }
        }, reduceMotion ? 0 : 200);
    }

    doc.addEventListener('keydown', function (ev) {
        var top = layers[layers.length - 1];
        if (!top) { return; }
        if (ev.key === 'Escape' && top.dismissible) {
            ev.preventDefault();
            closeLayer(top);
            return;
        }
        if (ev.key === 'Tab') {
            var items = qsa(FOCUSABLE, top.panel).filter(function (n) { return n.offsetParent !== null; });
            if (!items.length) { ev.preventDefault(); top.panel.focus(); return; }
            var first = items[0], last = items[items.length - 1];
            if (ev.shiftKey && (doc.activeElement === first || doc.activeElement === top.panel)) { ev.preventDefault(); last.focus(); }
            else if (!ev.shiftKey && doc.activeElement === last) { ev.preventDefault(); first.focus(); }
        }
    });

    var uid = 0;
    function nextId(p) { uid += 1; return p + uid; }

    AH.modal = {
        open: function (opts) {
            opts = opts || {};
            return new Promise(function (resolve) {
                var titleId = nextId('ah-modal-title-');
                var tone = opts.tone || 'info';
                var iconClass = opts.icon || (tone === 'danger' ? 'fa-solid fa-triangle-exclamation' : (tone === 'success' ? 'fa-solid fa-circle-check' : 'fa-solid fa-circle-info'));
                var layerRef;
                var settled = false;
                function done(v) { if (!settled) { settled = true; resolve(v); } }

                var head = el('div', { class: 'ah-modal__head' }, [
                    opts.hideIcon ? null : el('span', { class: 'ah-modal__icon', 'aria-hidden': 'true' }, [el('i', { class: iconClass })]),
                    el('h2', { class: 'ah-modal__title', id: titleId, text: opts.title || '' }),
                    opts.dismissible === false ? null : el('button', { class: 'ah-modal__close', type: 'button', 'aria-label': 'Tutup dialog', onclick: function () { closeLayer(layerRef, null); } }, [
                        el('i', { class: 'fa-solid fa-xmark', 'aria-hidden': 'true' })
                    ])
                ]);

                var body = el('div', { class: 'ah-modal__body' + (opts.hideIcon ? ' ah-modal__body--flush' : '') });
                if (opts.content instanceof Node) { body.appendChild(opts.content); }
                else if (typeof opts.content === 'string') { body.innerHTML = opts.content; }
                else if (opts.message) { body.textContent = opts.message; }

                var foot = null;
                if (opts.actions && opts.actions.length) {
                    foot = el('div', { class: 'ah-modal__foot' });
                    opts.actions.forEach(function (a) {
                        var btn = el('button', {
                            type: 'button',
                            class: 'ah-btn ah-btn--' + (a.kind || 'ghost'),
                            'data-autofocus': a.autofocus ? '' : null,
                            text: a.label
                        });
                        btn.addEventListener('click', function () {
                            if (typeof a.onClick === 'function' && a.onClick(btn) === false) { return; }
                            closeLayer(layerRef, a.value === undefined ? null : a.value);
                        });
                        foot.appendChild(btn);
                    });
                }

                var panel = el('div', {
                    class: 'ah-modal ah-modal--' + tone + (opts.wide ? ' ah-modal--wide' : ''),
                    role: opts.role || 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId
                }, [head, body, foot]);
                var overlay = el('div', { class: 'ah-overlay' }, [panel]);
                layerRef = openLayer(overlay, panel, { dismissible: opts.dismissible, onClose: function (r) { done(r === undefined ? null : r); if (typeof opts.onClose === 'function') { opts.onClose(); } } });
                if (typeof opts.onOpen === 'function') { opts.onOpen(panel, function (v) { closeLayer(layerRef, v === undefined ? null : v); }); }
            });
        },
        close: function () { var top = layers[layers.length - 1]; if (top) { closeLayer(top, null); } }
    };

    AH.confirm = function (opts) {
        opts = opts || {};
        var tone = opts.tone || 'info';
        return AH.modal.open({
            title: opts.title || 'Konfirmasi',
            tone: tone,
            icon: opts.icon,
            content: opts.content,
            message: opts.message,
            actions: [
                { label: opts.cancelLabel || 'Batal', kind: 'ghost', value: false },
                { label: opts.confirmLabel || 'Ya, lanjutkan', kind: tone === 'danger' ? 'danger' : 'primary', value: true, autofocus: tone !== 'danger' }
            ]
        }).then(function (v) { return v === true; });
    };

    AH.drawer = {
        open: function (opts) {
            opts = opts || {};
            var titleId = nextId('ah-drawer-title-');
            var layerRef;
            var body = el('div', { class: 'ah-drawer__body', 'aria-busy': 'true' }, [
                el('div', { class: 'ah-skel ah-skel--title' }), el('div', { class: 'ah-skel ah-skel--line', style: 'margin-top:.9rem;width:90%' }),
                el('div', { class: 'ah-skel ah-skel--line', style: 'margin-top:.6rem;width:75%' }), el('div', { class: 'ah-skel ah-skel--circle', style: 'margin-top:1.2rem;width:100%;height:6rem' })
            ]);
            var panel = el('aside', { class: 'ah-drawer', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId }, [
                el('div', { class: 'ah-drawer__head' }, [
                    el('h2', { class: 'ah-drawer__title', id: titleId, text: opts.title || 'Detail' }),
                    el('button', { class: 'ah-modal__close', type: 'button', 'aria-label': 'Tutup panel', onclick: function () { closeLayer(layerRef); } }, [el('i', { class: 'fa-solid fa-xmark', 'aria-hidden': 'true' })])
                ]),
                body
            ]);
            var overlay = el('div', { class: 'ah-overlay ah-overlay--drawer' }, [panel]);
            layerRef = openLayer(overlay, panel, { onClose: opts.onClose });

            function setBody(content) {
                body.removeAttribute('aria-busy');
                body.innerHTML = '';
                if (content instanceof Node) { body.appendChild(content); } else { body.innerHTML = content; }
                AH.init(body);
                if (typeof opts.onLoad === 'function') { opts.onLoad(body); }
            }
            if (opts.node) { setBody(opts.node); }
            else if (opts.html) { setBody(opts.html); }
            else if (opts.url) {
                fetch(opts.url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
                    .then(function (r) { if (!r.ok) { throw new Error('http ' + r.status); } return r.text(); })
                    .then(setBody)
                    .catch(function () {
                        setBody('<div class="ah-notif-empty"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>Konten tidak dapat dimuat. Coba lagi sebentar lagi.</div>');
                    });
            }
            return { close: function () { closeLayer(layerRef); }, setBody: setBody };
        }
    };

    doc.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.matches || !form.matches('form[data-confirm]') || form._ahConfirmed) { return; }
        ev.preventDefault();
        ev.stopImmediatePropagation();
        var submitter = ev.submitter || null;
        AH.confirm({
            title: form.getAttribute('data-confirm-title') || 'Konfirmasi',
            message: form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?',
            confirmLabel: form.getAttribute('data-confirm-label') || 'Ya, lanjutkan',
            tone: form.getAttribute('data-confirm-tone') || 'info'
        }).then(function (ok) {
            if (!ok) { return; }
            form._ahConfirmed = true;
            if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitter || undefined); }
            else { form.submit(); }
        });
    }, true);

    doc.addEventListener('click', function (ev) {
        var a = ev.target.closest && ev.target.closest('a[data-confirm]');
        if (!a || a._ahConfirmed) { return; }
        ev.preventDefault();
        AH.confirm({
            title: a.getAttribute('data-confirm-title') || 'Konfirmasi',
            message: a.getAttribute('data-confirm'),
            confirmLabel: a.getAttribute('data-confirm-label') || 'Ya, lanjutkan',
            tone: a.getAttribute('data-confirm-tone') || 'info'
        }).then(function (ok) { if (ok) { window.location.href = a.href; } });
    });

    doc.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.matches || ev.defaultPrevented || form.hasAttribute('data-ajax') || form.hasAttribute('data-live-form') || form.hasAttribute('data-no-loading')) { return; }
        if (form.getAttribute('method') && form.getAttribute('method').toLowerCase() === 'get') { return; }
        if (form._ahSubmitting) { ev.preventDefault(); return; }
        form._ahSubmitting = true;
        var btn = ev.submitter || qs('button[type="submit"], input[type="submit"]', form);
        setTimeout(function () {
            if (btn && btn.classList) { btn.classList.add('is-loading'); btn.setAttribute('aria-busy', 'true'); }
            qsa('button[type="submit"]', form).forEach(function (b) { b.disabled = true; });
        }, 0);
    });
    window.addEventListener('pageshow', function (ev) {
        if (!ev.persisted) { return; }
        qsa('form').forEach(function (f) { f._ahSubmitting = false; f._ahConfirmed = false; });
        qsa('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); b.removeAttribute('aria-busy'); b.disabled = false; });
    });

    AH.setLoading = function (btn, on) {
        if (!btn) { return; }
        btn.classList.toggle('is-loading', !!on);
        if (on) { btn.setAttribute('aria-busy', 'true'); } else { btn.removeAttribute('aria-busy'); }
        btn.disabled = !!on;
    };

    var RIPPLE = 'button:not(.ah-search__clear):not(.ah-toast__close):not(.ah-modal__close), a[class*="button"], a[class*="submit"], a[class*="__enter"], .btn, .ah-btn, .ah-share-channel, a.ah-my-rank';
    doc.addEventListener('pointerdown', function (ev) {
        if (reduceMotion || ev.button > 0) { return; }
        var host = ev.target.closest && ev.target.closest(RIPPLE);
        if (!host || host.disabled || host.classList.contains('is-loading')) { return; }
        var rect = host.getBoundingClientRect();
        var size = Math.max(rect.width, rect.height) * 2;
        if (getComputedStyle(host).position === 'static') { host.style.position = 'relative'; }
        host.classList.add('ah-ripple-host');
        var dot = el('span', { class: 'ah-ripple-dot', 'aria-hidden': 'true' });
        dot.style.width = dot.style.height = size + 'px';
        dot.style.left = (ev.clientX - rect.left - size / 2) + 'px';
        dot.style.top = (ev.clientY - rect.top - size / 2) + 'px';
        host.appendChild(dot);
        setTimeout(function () { if (dot.parentNode) { dot.parentNode.removeChild(dot); } }, 650);
    }, { passive: true });

    var revealObserver = null;
    function initReveal(root) {
        qsa('[data-stagger]', root).forEach(function (group) {
            Array.prototype.forEach.call(group.children, function (child, i) {
                if (!child.classList.contains('ah-reveal')) { child.classList.add('ah-reveal'); }
                child.style.setProperty('--ah-i', Math.min(i, 10));
            });
        });
        var items = qsa('.ah-reveal:not(.is-in)', root);
        if (!items.length) { return; }
        if (reduceMotion || !('IntersectionObserver' in window)) {
            items.forEach(function (n) { n.classList.add('is-in'); });
            return;
        }
        if (!revealObserver) {
            revealObserver = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) {
                    if (en.isIntersecting) { en.target.classList.add('is-in'); revealObserver.unobserve(en.target); }
                });
            }, { rootMargin: '0px 0px -6% 0px', threshold: 0.05 });
        }
        items.forEach(function (n) { revealObserver.observe(n); });
    }

    function formatNum(n, decimals) {
        return Number(n).toLocaleString('id-ID', { minimumFractionDigits: decimals || 0, maximumFractionDigits: decimals || 0 });
    }
    function runCountUp(node) {
        if (node._ahCounted) { return; }
        node._ahCounted = true;
        var target = parseFloat(node.getAttribute('data-countup'));
        if (isNaN(target)) { return; }
        var prefix = node.getAttribute('data-prefix') || '';
        var suffix = node.getAttribute('data-suffix') || '';
        var decimals = parseInt(node.getAttribute('data-decimals') || '0', 10);
        var from = parseFloat(node.getAttribute('data-from') || '0');
        if (reduceMotion || from === target) { node.textContent = prefix + formatNum(target, decimals) + suffix; return; }
        var duration = parseInt(node.getAttribute('data-duration') || '1000', 10);
        var start = null;
        function step(ts) {
            if (start === null) { start = ts; }
            var p = Math.min(1, (ts - start) / duration);
            var eased = 1 - Math.pow(1 - p, 3);
            node.textContent = prefix + formatNum(from + (target - from) * eased, decimals) + suffix;
            if (p < 1) { requestAnimationFrame(step); }
        }
        requestAnimationFrame(step);
    }
    function initCountUp(root) {
        var items = qsa('[data-countup]:not([data-counted])', root);
        items.forEach(function (n) {
            var prefix = n.getAttribute('data-prefix') || '', suffix = n.getAttribute('data-suffix') || '';
            var from = parseFloat(n.getAttribute('data-from') || '0');
            n.textContent = prefix + formatNum(reduceMotion ? parseFloat(n.getAttribute('data-countup')) : from, parseInt(n.getAttribute('data-decimals') || '0', 10)) + suffix;
            n.setAttribute('data-counted', '1');
            if (!('IntersectionObserver' in window)) { runCountUp(n); return; }
            var io = new IntersectionObserver(function (entries) {
                entries.forEach(function (en) { if (en.isIntersecting) { runCountUp(n); io.disconnect(); } });
            }, { threshold: 0.3 });
            io.observe(n);
        });
        qsa('.ah-tier__fill[data-pct]', root).forEach(function (bar) {
            requestAnimationFrame(function () { setTimeout(function () { bar.style.width = bar.getAttribute('data-pct') + '%'; }, 60); });
        });
    }

    var countdownTimer = null;
    function pad(n) { return n < 10 ? '0' + n : '' + n; }
    function renderCountdown(node) {
        var ts = parseInt(node.getAttribute('data-countdown'), 10) * 1000;
        var done = node.getAttribute('data-countdown-done') || 'Sudah dimulai';
        var diff = Math.floor((ts - AH.now()) / 1000);
        var label, cls = '';
        if (diff <= 0) { label = done; cls = 'is-live'; }
        else if (diff <= 600) { label = 'Siap tanding! ' + pad(Math.floor(diff / 60)) + ':' + pad(diff % 60); cls = 'is-ready'; }
        else if (diff < 3600) { label = 'Mulai ' + Math.floor(diff / 60) + ' menit lagi'; cls = 'is-soon'; }
        else if (diff < 86400) { label = 'Mulai ' + Math.floor(diff / 3600) + ' jam ' + Math.floor((diff % 3600) / 60) + ' menit lagi'; }
        else { var d = Math.floor(diff / 86400); label = d < 30 ? 'Mulai ' + d + ' hari ' + Math.floor((diff % 86400) / 3600) + ' jam lagi' : 'Mulai lebih dari sebulan lagi'; }
        if (node.getAttribute('data-countdown-state') !== cls + label) {
            node.setAttribute('data-countdown-state', cls + label);
            var txt = node.querySelector('.ah-countdown__txt');
            if (txt) { txt.textContent = label; } else { node.textContent = label; }
            node.classList.remove('is-soon', 'is-ready', 'is-live');
            if (cls) { node.classList.add(cls); }
        }
    }
    function tickCountdowns() {
        var nodes = qsa('[data-countdown]');
        if (!nodes.length) { clearInterval(countdownTimer); countdownTimer = null; return; }
        nodes.forEach(renderCountdown);
    }
    function initCountdown(root) {
        qsa('[data-countdown]', root).forEach(renderCountdown);
        if (!countdownTimer && qs('[data-countdown]')) { countdownTimer = setInterval(function () { if (!doc.hidden) { tickCountdowns(); } }, 1000); }
    }

    AH.confetti = function () {
        if (reduceMotion) { return; }
        var colors = ['#3b82f6', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#38bdf8'];
        var box = el('div', { class: 'ah-confetti', 'aria-hidden': 'true' });
        for (var i = 0; i < 70; i++) {
            var p = el('i');
            p.style.left = (Math.random() * 100) + '%';
            p.style.background = colors[i % colors.length];
            p.style.setProperty('--x', (Math.random() * 240 - 120) + 'px');
            p.style.setProperty('--r', (Math.random() * 900 - 450) + 'deg');
            p.style.setProperty('--d', (2 + Math.random() * 1.8) + 's');
            p.style.setProperty('--delay', (Math.random() * 0.5) + 's');
            box.appendChild(p);
        }
        doc.body.appendChild(box);
        setTimeout(function () { if (box.parentNode) { box.parentNode.removeChild(box); } }, 4800);
    };
    function initResultEffects(root) {
        var verdict = qs('[data-celebrate="win"]', root);
        if (verdict && !verdict._ahCelebrated) {
            verdict._ahCelebrated = true;
            var key = 'ah_celebrated_' + (verdict.getAttribute('data-room') || '');
            if (!AH.storage.get(key)) { AH.storage.set(key, '1'); setTimeout(AH.confetti, 450); }
        }
    }

    doc.addEventListener('click', function (ev) {
        var a = ev.target.closest && ev.target.closest('a[data-lightbox]');
        if (!a || ev.metaKey || ev.ctrlKey || ev.shiftKey) { return; }
        ev.preventDefault();
        var group = a.getAttribute('data-lightbox');
        var items = qsa('a[data-lightbox="' + group + '"]');
        var index = Math.max(0, items.indexOf(a));
        var img = el('img', { class: 'ah-lightbox__img', alt: '' });
        var cap = el('p', { class: 'ah-lightbox__cap' });
        var counter = el('span', { class: 'ah-lightbox__cap' });
        var wrap = el('div', { class: 'ah-lightbox' }, [img, cap]);
        function show(i) {
            index = (i + items.length) % items.length;
            var node = items[index];
            img.src = node.getAttribute('href');
            img.alt = node.getAttribute('data-caption') || 'Bukti pertandingan';
            cap.textContent = (node.getAttribute('data-caption') || 'Bukti pertandingan') + (items.length > 1 ? '  (' + (index + 1) + '/' + items.length + ')' : '');
        }
        show(index);
        if (items.length > 1) {
            wrap.appendChild(el('div', { class: 'ah-lightbox__nav' }, [
                el('button', { class: 'ah-btn ah-btn--ghost ah-btn--sm', type: 'button', onclick: function () { show(index - 1); } }, [el('i', { class: 'fa-solid fa-angle-left', 'aria-hidden': 'true' }), 'Sebelumnya']),
                el('button', { class: 'ah-btn ah-btn--ghost ah-btn--sm', type: 'button', onclick: function () { show(index + 1); } }, ['Berikutnya', el('i', { class: 'fa-solid fa-angle-right', 'aria-hidden': 'true' })])
            ]));
        }
        AH.modal.open({ title: 'Bukti Pertandingan', hideIcon: true, wide: true, content: wrap, actions: [{ label: 'Tutup', kind: 'ghost', value: null, autofocus: true }] });
    });

    function initFilePreview(root) {
        qsa('input[type="file"][data-preview]', root).forEach(function (input) {
            if (input._ahPrev) { return; }
            input._ahPrev = true;
            var target = qs(input.getAttribute('data-preview'));
            var max = parseInt(input.getAttribute('data-max-files') || '3', 10);
            var maxBytes = parseInt(input.getAttribute('data-max-bytes') || '3145728', 10);
            var zone = input.closest('.ah-dropzone');
            function render() {
                if (!target) { return; }
                target.innerHTML = '';
                var files = Array.prototype.slice.call(input.files || []);
                var bad = [];
                files.forEach(function (f, i) {
                    if (i >= max) { bad.push(f.name + ' (melebihi ' + max + ' berkas)'); return; }
                    if (f.size > maxBytes) { bad.push(f.name + ' (> ' + Math.round(maxBytes / 1048576) + ' MB)'); return; }
                    if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { bad.push(f.name + ' (bukan JPG/PNG/WebP)'); return; }
                    var url = URL.createObjectURL(f);
                    var img = el('img', { src: url, alt: 'Pratinjau ' + f.name });
                    img.addEventListener('load', function () { URL.revokeObjectURL(url); });
                    target.appendChild(el('div', { class: 'ah-preview' }, [img, el('span', { text: f.name })]));
                });
                if (bad.length) {
                    AH.toast({ type: 'warn', title: 'Sebagian berkas tidak dapat dipakai', message: bad.join(', ') });
                }
            }
            input.addEventListener('change', render);
            if (zone) {
                ['dragenter', 'dragover'].forEach(function (n) { zone.addEventListener(n, function (e) { e.preventDefault(); zone.classList.add('is-over'); }); });
                ['dragleave', 'drop'].forEach(function (n) { zone.addEventListener(n, function () { zone.classList.remove('is-over'); }); });
                zone.addEventListener('drop', function (e) {
                    e.preventDefault();
                    if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length) {
                        input.files = e.dataTransfer.files;
                        render();
                    }
                });
            }
        });
    }
    function initCounters(root) {
        qsa('textarea[maxlength][data-counter], input[maxlength][data-counter]', root).forEach(function (field) {
            if (field._ahCounter) { return; }
            field._ahCounter = true;
            var out = qs(field.getAttribute('data-counter'));
            if (!out) { return; }
            var max = parseInt(field.getAttribute('maxlength'), 10);
            function update() {
                var len = field.value.length;
                out.textContent = len + '/' + max;
                out.classList.toggle('is-near', len > max * 0.85 && len < max);
                out.classList.toggle('is-over', len >= max);
            }
            field.addEventListener('input', update);
            update();
        });
    }

    doc.addEventListener('keydown', function (ev) {
        if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
        var t = ev.target;
        if (t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName))) { return; }
        var search = qs('[data-search-input]');
        if (search) { ev.preventDefault(); search.focus(); search.select(); }
    });

    AH.init = function (root) {
        root = root || doc;
        initReveal(root);
        initCountUp(root);
        initCountdown(root);
        initFilePreview(root);
        initCounters(root);
        initResultEffects(root);
        AH.initHooks.forEach(function (fn) { try { fn(root); } catch (e) {  } });
    };
    AH.initHooks = [];

    function boot() {
        ensureSrLive();
        ensureToastRoot();
        convertFlashes();
        AH.init(doc);
    }
    if (doc.readyState === 'loading') { doc.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
