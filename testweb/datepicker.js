/* ArenaHub - Input jadwal dengan 2 mode: ketik sendiri atau pilih dari kalender.
   Pakai: <input type="text" data-ah-datetime name="match_datetime" value="25/11/2026 19:00">
   Nilai yang dikirim ke server: dd/mm/yyyy HH:mm (diterima parseMatchDatetime di database.php) */
(function () {
    'use strict';

    var MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    var DAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];


    var STYLE = [
        '.ah-dp{position:relative;color-scheme:dark;color:#e2e8f0}',
        ':where(.ah-dp button){background:transparent;border:0;cursor:pointer;font-family:inherit;color:inherit;padding:0}',
        '.ah-dp-field{position:relative}',
        '.ah-dp-field input{padding-right:2.75rem!important}',
        '.ah-dp-icon{position:absolute;top:0;right:0;bottom:0;width:2.75rem;color:#60a5fa;font-size:1rem}',
        '.ah-dp-hint{margin:.4rem 0 0;font-size:.75rem;color:#64748b}',
        '.ah-dp-hint.is-error{color:#fb7185}',
        '.ah-dp-pop{position:absolute;z-index:60;left:0;margin-top:.5rem;width:min(100%,21rem);padding:1rem;border-radius:1rem;background:#0f172a;border:1px solid #334155;box-shadow:0 1.25rem 2.5rem -.75rem rgba(0,0,0,.8)}',
        '.ah-dp-pop[hidden]{display:none}',
        '.ah-dp-head{display:flex;align-items:center;justify-content:space-between;margin-bottom:.75rem;font-size:.875rem;color:#fff}',
        '.ah-dp-head button{width:2rem;height:2rem;border-radius:.5rem;color:#94a3b8;font-size:1.25rem;line-height:1}',
        '.ah-dp-head button:hover{background:#1e293b;color:#fff}',
        '.ah-dp-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:.25rem;text-align:center}',
        '.ah-dp-dow{font-size:.625rem;text-transform:uppercase;letter-spacing:.04em;color:#64748b;padding-bottom:.25rem}',
        '.ah-dp-day{height:2.1rem;border-radius:.5rem;font-size:.8125rem;color:#e2e8f0;transition:background-color .15s}',
        '.ah-dp-day:hover{background:#1e293b}',
        '.ah-dp-day.is-today{box-shadow:inset 0 0 0 1px rgba(96,165,250,.7)}',
        '.ah-dp-day.is-selected{background:#2563eb;color:#fff;font-weight:700}',
        '.ah-dp-sec{margin-top:.85rem;padding-top:.85rem;border-top:1px solid #1e293b}',
        '.ah-dp-label{display:block;margin-bottom:.4rem;font-size:.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#94a3b8}',
        '.ah-dp-hours{display:grid;grid-template-columns:repeat(8,1fr);gap:.25rem}',
        '.ah-dp-mins{display:grid;grid-template-columns:repeat(6,1fr);gap:.25rem}',
        '.ah-dp-chip{height:1.9rem;border-radius:.5rem;background:#1e293b;color:#cbd5e1;font-size:.75rem;font-variant-numeric:tabular-nums;transition:background-color .15s}',
        '.ah-dp-chip:hover{background:#334155;color:#fff}',
        '.ah-dp-chip.is-selected{background:#2563eb;color:#fff;font-weight:700}',
        '.ah-dp-quick{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.85rem;padding-top:.85rem;border-top:1px solid #1e293b}',
        '.ah-dp-quick button{padding:.4rem .7rem;border-radius:.5rem;background:#1e293b;color:#cbd5e1;font-size:.6875rem;font-weight:600}',
        '.ah-dp-quick button:hover{background:#334155;color:#fff}',
        '.ah-dp-quick .ah-dp-close{margin-left:auto;background:#2563eb;color:#fff}',
        '@media (max-width:30rem){.ah-dp-pop{width:100%}}'
    ].join('');

    function injectStyles() {
        if (document.getElementById('ah-dp-style')) { return; }
        var el = document.createElement('style');
        el.id = 'ah-dp-style';
        el.textContent = STYLE;
        document.head.appendChild(el);
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function format(d) {
        return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + '/' + d.getFullYear() + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    // Terima dd/mm/yyyy HH:mm, dd-mm-yyyy HH.mm, atau yyyy-mm-dd[T ]HH:mm
    function parse(text) {
        var t = String(text || '').trim().replace(/\s+/g, ' ');
        var m = t.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4}) (\d{1,2})[:.](\d{2})$/);
        var y, mo, da, h, mi;
        if (m) { da = +m[1]; mo = +m[2]; y = +m[3]; h = +m[4]; mi = +m[5]; }
        else {
            m = t.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{1,2}):(\d{2})/);
            if (!m) { return null; }
            y = +m[1]; mo = +m[2]; da = +m[3]; h = +m[4]; mi = +m[5];
        }
        var d = new Date(y, mo - 1, da, h, mi);
        var ok = d.getFullYear() === y && d.getMonth() === mo - 1 && d.getDate() === da && h < 24 && mi < 60;
        return ok ? d : null;
    }

    var DEFAULT_HINT = 'Ketik langsung (dd/mm/yyyy jj:mm) atau klik kolom untuk memilih dari kalender.';

    function init(input) {
        var selected = parse(input.value);
        var view = selected ? new Date(selected.getFullYear(), selected.getMonth(), 1) : new Date(new Date().getFullYear(), new Date().getMonth(), 1);

        var wrap = document.createElement('div');
        wrap.className = 'ah-dp';
        input.parentNode.insertBefore(wrap, input);

        var field = document.createElement('div');
        field.className = 'ah-dp-field';
        wrap.appendChild(field);
        field.appendChild(input);

        var icon = document.createElement('button');
        icon.type = 'button';
        icon.className = 'ah-dp-icon';
        icon.setAttribute('aria-label', 'Buka kalender');
        icon.innerHTML = '<i class="fa-regular fa-calendar-days"></i>';
        field.appendChild(icon);

        var hint = document.createElement('p');
        hint.className = 'ah-dp-hint';
        wrap.appendChild(hint);

        var pop = document.createElement('div');
        pop.className = 'ah-dp-pop';
        pop.hidden = true;
        wrap.appendChild(pop);

        input.setAttribute('autocomplete', 'off');
        input.setAttribute('inputmode', 'numeric');
        input.setAttribute('placeholder', 'dd/mm/yyyy jj:mm  (contoh 25/11/2026 19:00)');
        input.setAttribute('pattern', '\\d{1,2}[\\/\\-]\\d{1,2}[\\/\\-]\\d{4} \\d{1,2}[:.]\\d{2}');

        function setValue(d) {
            selected = d;
            input.value = format(d);
            input.setCustomValidity('');
            hint.textContent = DEFAULT_HINT;
            hint.classList.remove('is-error');
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function validateTyped(ev) {
            if (input.value.trim() === '') { hint.textContent = DEFAULT_HINT; hint.classList.remove('is-error'); return; }
            var d = parse(input.value);
            if (d) {
                selected = d;
                view = new Date(d.getFullYear(), d.getMonth(), 1);
                input.setCustomValidity('');
                hint.textContent = DEFAULT_HINT;
                hint.classList.remove('is-error');
                if (!pop.hidden && ev && ev.type === 'input') { render(); }
            } else {
                input.setCustomValidity('Format jadwal: dd/mm/yyyy jj:mm');
                hint.textContent = 'Format belum sesuai. Contoh: 25/11/2026 19:00';
                hint.classList.add('is-error');
            }
        }

        function render() {
            var y = view.getFullYear(), mo = view.getMonth();
            var first = (new Date(y, mo, 1).getDay() + 6) % 7;      // Senin = 0
            var total = new Date(y, mo + 1, 0).getDate();
            var today = new Date();
            var html = '<div class="ah-dp-head">' +
                '<button type="button" data-nav="-1" aria-label="Bulan sebelumnya">&lsaquo;</button>' +
                '<strong>' + MONTHS[mo] + ' ' + y + '</strong>' +
                '<button type="button" data-nav="1" aria-label="Bulan berikutnya">&rsaquo;</button></div>';
            html += '<div class="ah-dp-grid">';
            DAYS.forEach(function (d) { html += '<span class="ah-dp-dow">' + d + '</span>'; });
            for (var i = 0; i < first; i++) { html += '<span></span>'; }
            for (var day = 1; day <= total; day++) {
                var cls = 'ah-dp-day';
                if (today.getFullYear() === y && today.getMonth() === mo && today.getDate() === day) { cls += ' is-today'; }
                if (selected && selected.getFullYear() === y && selected.getMonth() === mo && selected.getDate() === day) { cls += ' is-selected'; }
                html += '<button type="button" class="' + cls + '" data-day="' + day + '">' + day + '</button>';
            }
            html += '</div>';

            var hh = selected ? selected.getHours() : 19;
            var mm = selected ? selected.getMinutes() : 0;
            html += '<div class="ah-dp-sec"><span class="ah-dp-label">Jam</span><div class="ah-dp-hours">';
            for (var h = 0; h < 24; h++) {
                html += '<button type="button" class="ah-dp-chip' + (h === hh ? ' is-selected' : '') + '" data-h="' + h + '">' + pad(h) + '</button>';
            }
            html += '</div></div><div class="ah-dp-sec"><span class="ah-dp-label">Menit</span><div class="ah-dp-mins">';
            var minutes = [];
            for (var m = 0; m < 60; m += 5) { minutes.push(m); }
            if (minutes.indexOf(mm) === -1) { minutes.push(mm); minutes.sort(function (x, y) { return x - y; }); }
            minutes.forEach(function (m2) {
                html += '<button type="button" class="ah-dp-chip' + (m2 === mm ? ' is-selected' : '') + '" data-m="' + m2 + '">' + pad(m2) + '</button>';
            });
            html += '</div></div>';

            html += '<div class="ah-dp-quick">' +
                '<button type="button" data-quick="today">Malam ini 19:00</button>' +
                '<button type="button" data-quick="tomorrow">Besok 19:00</button>' +
                '<button type="button" data-quick="saturday">Sabtu 19:00</button>' +
                '<button type="button" class="ah-dp-close" data-close>Selesai</button></div>';
            pop.innerHTML = html;
        }

        function openPop() {
            render();
            pop.hidden = false;
        }
        function closePop() { pop.hidden = true; }

        icon.addEventListener('click', function () {
            if (pop.hidden) { openPop(); } else { closePop(); }
        });
        input.addEventListener('click', openPop);
        input.addEventListener('focus', openPop);
        input.addEventListener('input', validateTyped);
        input.addEventListener('blur', validateTyped);
        input.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && !pop.hidden) { ev.preventDefault(); closePop(); }
        });

        pop.addEventListener('click', function (ev) {
            var t = ev.target.closest('button');
            if (!t) { return; }
            var base = selected || new Date(view.getFullYear(), view.getMonth(), 1, 19, 0);

            if (t.hasAttribute('data-nav')) {
                view = new Date(view.getFullYear(), view.getMonth() + Number(t.getAttribute('data-nav')), 1);
                render();
            } else if (t.hasAttribute('data-day')) {
                setValue(new Date(view.getFullYear(), view.getMonth(), Number(t.getAttribute('data-day')), base.getHours(), base.getMinutes()));
                render();
            } else if (t.hasAttribute('data-h') || t.hasAttribute('data-m')) {
                var nd = new Date(base.getFullYear(), base.getMonth(), base.getDate(), base.getHours(), base.getMinutes());
                if (t.hasAttribute('data-h')) { nd.setHours(Number(t.getAttribute('data-h'))); }
                else { nd.setMinutes(Number(t.getAttribute('data-m'))); }
                setValue(nd);
                render();
            } else if (t.hasAttribute('data-quick')) {
                var d = new Date();
                d.setHours(19, 0, 0, 0);
                var q = t.getAttribute('data-quick');
                if (q === 'tomorrow') { d.setDate(d.getDate() + 1); }
                if (q === 'saturday') { d.setDate(d.getDate() + ((6 - d.getDay() + 7) % 7 || 7)); }
                view = new Date(d.getFullYear(), d.getMonth(), 1);
                setValue(d);
                render();
            } else if (t.hasAttribute('data-close')) {
                closePop();
            }
        });
        // composedPath dipakai karena popup digambar ulang saat klik (target bisa sudah lepas dari DOM)
        document.addEventListener('click', function (ev) {
            var path = ev.composedPath ? ev.composedPath() : [];
            if (path.indexOf(wrap) === -1 && !wrap.contains(ev.target)) { closePop(); }
        });
        document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { closePop(); } });

        hint.textContent = DEFAULT_HINT;
        closePop();
    }

    document.addEventListener('DOMContentLoaded', function () {
        injectStyles();
        document.querySelectorAll('input[data-ah-datetime]').forEach(init);
    });
})();