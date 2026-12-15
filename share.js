(function () {
    'use strict';
    var AH = window.AH;
    var doc = document;

    function buildAbsoluteUrl(path) {
        try { return new URL(path, window.location.href).href; } catch (e) { return window.location.href; }
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) { return navigator.clipboard.writeText(text); }
        return new Promise(function (resolve, reject) {
            var ta = doc.createElement('textarea');
            ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
            doc.body.appendChild(ta); ta.select();
            try { doc.execCommand('copy') ? resolve() : reject(new Error('copy')); } catch (err) { reject(err); }
            finally { doc.body.removeChild(ta); }
        });
    }

    function flashCopied(btn, label) {
        if (!btn) { return; }
        var orig = btn.getAttribute('data-orig-html') || btn.innerHTML;
        btn.setAttribute('data-orig-html', orig);
        btn.classList.add('is-copied');
        btn.innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>' + (label ? '<span>' + label + '</span>' : '');
        clearTimeout(btn._t);
        btn._t = setTimeout(function () { btn.classList.remove('is-copied'); btn.innerHTML = orig; }, 1800);
    }

    function copyWithFeedback(text, btn, label) {
        return copyText(text).then(function () {
            flashCopied(btn, label);
            if (AH) { AH.toast({ type: 'success', message: 'Tautan disalin ke papan klip.', duration: 2600 }); AH.announce('Tautan disalin'); }
        }).catch(function () {
            if (AH) { AH.toast({ type: 'error', title: 'Gagal menyalin', message: 'Salin manual dari kolom tautan.' }); }
        });
    }

    function openSheet(btn) {
        var url = buildAbsoluteUrl(btn.getAttribute('data-share-path') || '');
        var title = btn.getAttribute('data-share-title') || doc.title;
        var text = btn.getAttribute('data-share-text') || '';
        var image = btn.getAttribute('data-share-image') || '';
        var el = AH.el;
        var full = (text ? text + ' ' : '') + url;

        var content = el('div', null, []);
        var prev = el('div', { class: 'ah-share-preview' }, [
            image ? el('img', { class: 'ah-share-preview__img', src: image, alt: 'Pratinjau kartu ' + title, loading: 'lazy' }) : null,
            el('div', { class: 'ah-share-preview__meta' }, [
                el('p', { class: 'ah-share-preview__host', text: new URL(url).host }),
                el('p', { class: 'ah-share-preview__title', text: title }),
                text ? el('p', { class: 'ah-share-preview__text', text: text }) : null
            ])
        ]);
        content.appendChild(prev);

        var input = el('input', { class: 'ah-copy-field__input', type: 'text', readonly: '', value: url, 'aria-label': 'Tautan untuk dibagikan' });
        input.addEventListener('focus', function () { input.select(); });
        var copyBtn = el('button', { class: 'ah-btn ah-btn--primary ah-btn--sm ah-copy-field__btn', type: 'button' }, [el('i', { class: 'fa-regular fa-copy', 'aria-hidden': 'true' }), el('span', { text: 'Salin' })]);
        copyBtn.addEventListener('click', function () { copyWithFeedback(url, copyBtn, 'Tersalin!'); });
        content.appendChild(el('div', { class: 'ah-copy-field' }, [input, copyBtn]));

        var enc = encodeURIComponent;
        var channels = [
            { cls: 'wa', icon: 'fa-brands fa-whatsapp', label: 'WhatsApp', href: 'https://wa.me/?text=' + enc(full) },
            { cls: 'tg', icon: 'fa-brands fa-telegram', label: 'Telegram', href: 'https://t.me/share/url?url=' + enc(url) + '&text=' + enc(text || title) },
            { cls: 'x', icon: 'fa-brands fa-x-twitter', label: 'X', href: 'https://twitter.com/intent/tweet?text=' + enc(text || title) + '&url=' + enc(url) },
            { cls: 'fb', icon: 'fa-brands fa-facebook', label: 'Facebook', href: 'https://www.facebook.com/sharer/sharer.php?u=' + enc(url) }
        ];
        var grid = el('div', { class: 'ah-share-channels' });
        channels.forEach(function (c) {
            grid.appendChild(el('a', { class: 'ah-share-channel ah-share-channel--' + c.cls, href: c.href, target: '_blank', rel: 'noopener noreferrer' }, [el('i', { class: c.icon, 'aria-hidden': 'true' }), c.label]));
        });
        if (navigator.share) {
            var nat = el('button', { class: 'ah-share-channel ah-share-channel--native', type: 'button' }, [el('i', { class: 'fa-solid fa-share-from-square', 'aria-hidden': 'true' }), 'Lainnya']);
            nat.addEventListener('click', function () { navigator.share({ title: title, text: text, url: url }).catch(function () {}); });
            grid.appendChild(nat);
        }
        content.appendChild(grid);

        AH.modal.open({ title: 'Bagikan', icon: 'fa-solid fa-share-nodes', content: content, wide: true, actions: [{ label: 'Selesai', kind: 'ghost', value: null }] });
    }

    doc.addEventListener('click', function (ev) {
        var c = ev.target.closest && ev.target.closest('[data-copy-path]');
        if (c) {
            ev.preventDefault();
            copyWithFeedback(buildAbsoluteUrl(c.getAttribute('data-copy-path') || ''), c, '');
            return;
        }
        var s = ev.target.closest && ev.target.closest('[data-share-path]');
        if (s) { ev.preventDefault(); openSheet(s); }
    });
})();