/* Digitalized Health Card System - vanilla JS */
(function () {
    'use strict';

    var TZ = 'Asia/Manila';
    var $ = function (sel, root) { return (root || document).querySelector(sel); };
    var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };
    var csrfMeta = $('meta[name="csrf-token"]');
    var csrf = csrfMeta ? csrfMeta.content : '';

    /** Saves a preference in the background (dark mode / sidebar). */
    function savePref(key, on) {
        var body = new URLSearchParams();
        body.set(key, on ? '1' : '0');
        fetch('update_preferences.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
            body: body,
            credentials: 'same-origin'
        }).catch(function () { /* preference is still applied on this page */ });
    }

    // ---------------------------------------------------------------------------
    // Live clock + date (office time, Asia/Manila) - HH:MM:SS AM/PM
    // ---------------------------------------------------------------------------
    var clockEl = $('#liveClock'), dateEl = $('#liveDate');
    if (clockEl) {
        var timeFmt = new Intl.DateTimeFormat('en-US', { timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: true });
        var dateFmt = new Intl.DateTimeFormat('en-US', { timeZone: TZ, month: 'long', day: 'numeric', year: 'numeric' });
        var tick = function () {
            var now = new Date();
            clockEl.textContent = timeFmt.format(now).replace(/[  ]/g, ' ');
            if (dateEl) {
                var d = dateFmt.format(now);
                if (dateEl.textContent !== d) { dateEl.textContent = d; }
            }
        };
        tick();
        setInterval(tick, 1000);
    }

    // ---------------------------------------------------------------------------
    // Calendar (no API, no library)
    // ---------------------------------------------------------------------------
    var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var DOW = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function ymd(y, m, d) { return y + '-' + pad(m) + '-' + pad(d); }
    function todayStr() {
        return new Intl.DateTimeFormat('en-CA', { timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
    }
    function parseYmd(s) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s || '');
        if (!m) { return null; }
        var y = +m[1], mo = +m[2], d = +m[3];
        var dt = new Date(Date.UTC(y, mo - 1, d));
        if (dt.getUTCFullYear() !== y || dt.getUTCMonth() !== mo - 1 || dt.getUTCDate() !== d) { return null; }
        return { y: y, m: mo, d: d };
    }
    function dowOf(y, m, d) { return new Date(Date.UTC(y, m - 1, d)).getUTCDay(); }
    function daysIn(y, m) { return new Date(Date.UTC(y, m, 0)).getUTCDate(); }

    /**
     * Renders a month grid into `root`.
     * opts: selected (Y-m-d), min, max (Y-m-d), weekdays (array of JS weekday numbers), onPick(ymd)
     */
    function Calendar(root, opts) {
        var self = this;
        opts = opts || {};
        var base = parseYmd(opts.selected) || parseYmd(todayStr());
        var view = { y: base.y, m: base.m };
        var selected = opts.selected || '';

        function isDisabled(s, dow) {
            if (opts.min && s < opts.min) { return true; }
            if (opts.max && s > opts.max) { return true; }
            if (opts.weekdays && opts.weekdays.length && opts.weekdays.indexOf(dow) === -1) { return true; }
            return false;
        }

        function render() {
            var today = todayStr();
            var first = dowOf(view.y, view.m, 1);
            var total = daysIn(view.y, view.m);
            var html = '<div class="cal-head">' +
                '<button type="button" class="cal-nav" data-nav="-1" aria-label="Previous month">&#8249;</button>' +
                '<div class="cal-title">' + MONTHS[view.m - 1] + ' ' + view.y + '</div>' +
                '<button type="button" class="cal-nav" data-nav="1" aria-label="Next month">&#8250;</button></div>' +
                '<div class="cal-grid cal-dow">' + DOW.map(function (d) { return '<span>' + d + '</span>'; }).join('') + '</div>' +
                '<div class="cal-grid cal-days">';
            for (var i = 0; i < first; i++) { html += '<span class="cal-blank"></span>'; }
            for (var d = 1; d <= total; d++) {
                var s = ymd(view.y, view.m, d);
                var cls = 'cal-day' + (s === today ? ' is-today' : '') + (s === selected ? ' is-selected' : '');
                var dis = isDisabled(s, dowOf(view.y, view.m, d));
                html += '<button type="button" class="' + cls + '" data-date="' + s + '"' + (dis ? ' disabled' : '') + '>' + d + '</button>';
            }
            html += '</div><div class="cal-foot"><button type="button" class="link-btn" data-today>Today</button>' +
                (opts.clearable ? '<button type="button" class="link-btn" data-clear>Clear</button>' : '') + '</div>';
            root.innerHTML = html;
        }

        root.addEventListener('click', function (e) {
            var nav = e.target.closest('[data-nav]');
            if (nav) {
                view.m += +nav.getAttribute('data-nav');
                if (view.m < 1) { view.m = 12; view.y--; }
                if (view.m > 12) { view.m = 1; view.y++; }
                render();
                return;
            }
            var day = e.target.closest('.cal-day');
            if (day && !day.disabled) {
                selected = day.getAttribute('data-date');
                render();
                if (opts.onPick) { opts.onPick(selected); }
                return;
            }
            if (e.target.closest('[data-today]')) {
                var t = parseYmd(todayStr());
                view = { y: t.y, m: t.m };
                var ts = todayStr();
                var okToday = !isDisabled(ts, dowOf(t.y, t.m, t.d));
                if (okToday) { selected = ts; }
                render();
                if (okToday && opts.onPick) { opts.onPick(ts); }
                return;
            }
            if (e.target.closest('[data-clear]')) {
                selected = '';
                render();
                if (opts.onPick) { opts.onPick(''); }
            }
        });

        self.setSelected = function (s) {
            selected = s || '';
            var p = parseYmd(selected);
            if (p) { view = { y: p.y, m: p.m }; }
            render();
        };
        self.reset = function () {
            var t = parseYmd(todayStr());
            view = { y: t.y, m: t.m };
            selected = opts.selected || '';
            render();
        };
        render();
    }

    // ---- Header calendar (view-only, always today's month) ------------------------
    var calBtn = $('#calBtn'), calPop = $('#calPop');
    if (calBtn && calPop) {
        var headerCal = new Calendar(calPop, { selected: todayStr() });
        calBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = calPop.hidden;
            calPop.hidden = !open;
            calBtn.setAttribute('aria-expanded', String(open));
            if (open) { headerCal.setSelected(todayStr()); }
        });
        document.addEventListener('click', function (e) {
            if (!calPop.hidden && !calPop.contains(e.target) && e.target !== calBtn) {
                calPop.hidden = true;
                calBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    // ---- Date pickers on inputs ([data-datepicker]) -----------------------------
    var pickerPop = null, pickerCal = null, pickerInput = null;

    function closePicker() {
        if (pickerPop) { pickerPop.hidden = true; }
        pickerInput = null;
    }

    function openPicker(input) {
        if (!pickerPop) {
            pickerPop = document.createElement('div');
            pickerPop.className = 'cal-pop cal-pop-floating';
            pickerPop.hidden = true;
            document.body.appendChild(pickerPop);
            pickerPop.addEventListener('click', function (e) { e.stopPropagation(); });
        }
        pickerInput = input;

        var weekdays = (input.getAttribute('data-weekdays') || '')
            .split(',').filter(Boolean).map(function (n) { return (+n) % 7; });
        var min = input.getAttribute('data-min') || '';
        if (min === 'today') { min = todayStr(); }
        var max = input.getAttribute('data-max') || '';
        if (max === 'today') { max = todayStr(); }

        pickerPop.innerHTML = '';
        pickerCal = new Calendar(pickerPop, {
            selected: parseYmd(input.value) ? input.value : '',
            min: min, max: max, weekdays: weekdays,
            clearable: !input.required,
            onPick: function (s) {
                input.value = s;
                input.classList.remove('is-invalid');
                input.dispatchEvent(new Event('change', { bubbles: true }));
                closePicker();
                input.focus();
            }
        });

        var r = input.getBoundingClientRect();
        pickerPop.hidden = false;
        var w = pickerPop.offsetWidth;
        var left = r.left + window.pageXOffset;
        if (left + w > document.documentElement.clientWidth - 8) {
            left = Math.max(8, document.documentElement.clientWidth - w - 8);
        }
        pickerPop.style.left = left + 'px';
        pickerPop.style.top = (r.bottom + window.pageYOffset + 6) + 'px';
    }

    $$('input[data-datepicker]').forEach(function (input) {
        var btn = input.parentNode.querySelector('.date-btn');
        if (btn) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                if (pickerInput === input && pickerPop && !pickerPop.hidden) { closePicker(); } else { openPicker(input); }
            });
        }
        input.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown') { e.preventDefault(); openPicker(input); }
        });
        input.addEventListener('input', function () {
            input.value = input.value.replace(/[^\d-]/g, '').slice(0, 10);
            input.classList.remove('is-invalid');
        });
        input.addEventListener('blur', function () {
            if (input.value && !parseYmd(input.value)) { input.classList.add('is-invalid'); }
        });
    });
    document.addEventListener('click', function (e) {
        if (pickerPop && !pickerPop.hidden && !pickerPop.contains(e.target)) { closePicker(); }
    });

    // Forms that submit as soon as a date is chosen (Reports)
    $$('form[data-autosubmit]').forEach(function (f) {
        $$('input[data-datepicker]', f).forEach(function (i) {
            i.addEventListener('change', function () { if (!i.value || parseYmd(i.value)) { f.submit(); } });
        });
    });

    // ---------------------------------------------------------------------------
    // Generic modals:  [data-open="#id"]  /  [data-close]  /  Esc
    // ---------------------------------------------------------------------------
    function openModal(modal) {
        if (!modal) { return; }
        modal.hidden = false;
        var focusable = $('input:not([type=hidden]):not([disabled]), select, textarea, button.btn-primary', modal);
        if (focusable) { setTimeout(function () { focusable.focus(); }, 30); }
    }
    function closeModal(modal) { if (modal) { modal.hidden = true; } }

    $$('[data-open]').forEach(function (btn) {
        btn.addEventListener('click', function () { openModal($(btn.getAttribute('data-open'))); });
    });
    $$('.modal').forEach(function (m) {
        $$('[data-close]', m).forEach(function (el) { el.addEventListener('click', function () { closeModal(m); }); });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            $$('.modal').forEach(closeModal);
            closePicker();
            if (calPop) { calPop.hidden = true; }
        }
    });

    // ---- Tips button ----------------------------------------------------------------
    var tipsBtn = $('#tipsBtn');
    if (tipsBtn) {
        tipsBtn.addEventListener('click', function () { openModal($('#tipsModal')); });
    }

    // ---------------------------------------------------------------------------
    // Login / auth pages
    // ---------------------------------------------------------------------------
    var pw = $('#password'), pwBtn = $('#togglePassword');
    if (pw && pwBtn) {
        pwBtn.addEventListener('click', function () {
            var show = pw.type === 'password';
            pw.type = show ? 'text' : 'password';
            $('.eye-on', pwBtn).hidden = show;
            $('.eye-off', pwBtn).hidden = !show;
            pwBtn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        });
    }
    var otp = $('#code');
    if (otp) {
        otp.addEventListener('input', function () { otp.value = otp.value.replace(/\D/g, '').slice(0, 6); });
    }

    // ---------------------------------------------------------------------------
    // Sidebar + dark mode + avatar menu
    // ---------------------------------------------------------------------------
    var sideBtn = $('#sidebarToggle');
    if (sideBtn) {
        sideBtn.addEventListener('click', function () {
            var collapsed = document.body.classList.toggle('sidebar-collapsed');
            savePref('sidebar_collapsed', collapsed);
        });
    }
    var darkBtn = $('#darkToggle');
    if (darkBtn) {
        darkBtn.addEventListener('change', function () {
            document.body.classList.toggle('dark', darkBtn.checked);
            var pref = $('#pref_dark');
            if (pref) { pref.checked = darkBtn.checked; }
            savePref('dark_mode', darkBtn.checked);
        });
    }
    var prefDark = $('#pref_dark');
    if (prefDark) {
        prefDark.addEventListener('change', function () {
            document.body.classList.toggle('dark', prefDark.checked);
            if (darkBtn) { darkBtn.checked = prefDark.checked; }
        });
    }

    var avBtn = $('#avatarBtn'), avMenu = $('#avatarMenu');
    if (avBtn && avMenu) {
        avBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            avMenu.hidden = !avMenu.hidden;
            avBtn.setAttribute('aria-expanded', String(!avMenu.hidden));
        });
        document.addEventListener('click', function (e) {
            if (!avMenu.contains(e.target)) { avMenu.hidden = true; avBtn.setAttribute('aria-expanded', 'false'); }
        });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { avMenu.hidden = true; } });
    }

    // ---------------------------------------------------------------------------
    // Tables / filters / forms
    // ---------------------------------------------------------------------------
    var fBtn = $('#filtersBtn'), fPanel = $('#filterPanel');
    if (fBtn && fPanel) {
        fBtn.addEventListener('click', function () {
            fPanel.hidden = !fPanel.hidden;
            fBtn.setAttribute('aria-expanded', String(!fPanel.hidden));
        });
    }

    $$('form[data-confirm]').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
        });
    });

    $$('input[type="file"][data-max]').forEach(function (inp) {
        inp.addEventListener('change', function () {
            var max = parseInt(inp.getAttribute('data-max'), 10);
            var f = inp.files && inp.files[0];
            if (f && f.size > max) {
                window.alert('"' + f.name + '" is larger than 5 MB. Choose a smaller file.');
                inp.value = '';
            }
        });
    });

    // ---- Encode form: fields and requirements depend on the card color ---------------
    var enc = $('#encodeForm');
    if (enc) {
        var reqMap = {};
        try { reqMap = JSON.parse(enc.getAttribute('data-req') || '{}'); } catch (err) { reqMap = {}; }
        var colorSel = $('#card_color');
        var applyColor = function () {
            var color = colorSel.value;
            var needed = reqMap[color] || [];
            // lab upload blocks
            $$('[data-req]', enc).forEach(function (el) {
                el.hidden = needed.indexOf(el.getAttribute('data-req')) === -1;
            });
            // fields that only some colors need (GRAY: barangay only)
            $$('[data-colors]', enc).forEach(function (el) {
                var show = el.getAttribute('data-colors').split(' ').indexOf(color) !== -1;
                el.hidden = !show;
                $$('input, select', el).forEach(function (inp) {
                    inp.disabled = !show;
                    if (inp.hasAttribute('data-required-when-shown')) { inp.required = show; }
                });
            });
            // an open seminar booking only counts for YELLOW cards
            var bb = $('#bookFields');
            if (bb) {
                var active = (color === 'YELLOW') && !bb.hidden;
                $$('input', bb).forEach(function (i) { i.disabled = !active; i.required = active; });
            }
        };
        if (colorSel) {
            colorSel.addEventListener('change', applyColor);
            applyColor();
        }

        // "Book now" reveals the seminar date + contact number fields (optional step)
        var bookBtn = $('#bookNowBtn'), bookBox = $('#bookFields');
        if (bookBtn && bookBox) {
            var bookLabel = $('span', bookBtn);
            var setBook = function (show) {
                bookBox.hidden = !show;
                $$('input', bookBox).forEach(function (i) { i.disabled = !show; });
                bookLabel.textContent = show ? 'Cancel booking' : bookBtn.getAttribute('data-label');
                var date = $('#seminar_date');
                if (date) { date.required = show; }
                var tel = $('#contact_number');
                if (tel) { tel.required = show; }
            };
            setBook(!bookBox.hidden);
            bookBtn.addEventListener('click', function () { setBook(bookBox.hidden); });
        }
    }

    // ---- Booking modal -----------------------------------------------------------------
    var schedModal = $('#scheduleModal');
    if (schedModal) {
        $$('.js-schedule').forEach(function (btn) {
            btn.addEventListener('click', function () {
                $('#scheduleAppId').value = btn.getAttribute('data-id');
                $('#scheduleName').textContent = btn.getAttribute('data-name');
                $('#seminarDate').value = btn.getAttribute('data-date') || '';
                $('#seminarContact').value = btn.getAttribute('data-contact') || '';
                openModal(schedModal);
            });
        });
    }

    // ---- Pending: look up OR / Health Card # and pick colors ---------------------------
    var pSearch = $('#pendingSearch');
    if (pSearch) {
        var fields = { name: $('#pf_name'), age: $('#pf_age'), gender: $('#pf_gender'), barangay: $('#pf_barangay'), stage: $('#pf_stage') };
        var idField = $('#pendingAppId'), msg = $('#pendingMsg'), submit = $('#markPendingBtn');
        var chips = $$('#pendingColors input[type="checkbox"]');
        var lastTerm = '';   // clicking away from the box fires "change" again; do not redo (and reset) a finished lookup

        var setMsg = function (text, cls) { msg.textContent = text || ''; msg.className = 'field-msg' + (cls ? ' ' + cls : ''); };
        var clearFields = function () {
            Object.keys(fields).forEach(function (k) { fields[k].value = ''; });
            idField.value = '';
            lastTerm = '';
            chips.forEach(function (c) { c.checked = false; });
            submit.disabled = true;
        };

        var lookup = function () {
            var term = pSearch.value.trim();
            if (!term) { clearFields(); setMsg(''); return; }
            if (term === lastTerm && idField.value) { return; }
            setMsg('Searching...');
            fetch('pending.php?lookup=' + encodeURIComponent(term), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
            })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.found) { clearFields(); setMsg(data.message, 'error'); return; }
                    var a = data.application;
                    fields.name.value = a.full_name;
                    fields.age.value = a.age;
                    fields.gender.value = a.gender;
                    fields.barangay.value = a.barangay;
                    fields.stage.value = a.HealthCard_Number ? 'After health card (' + a.HealthCard_Number + ')' : 'Before health card';
                    idField.value = a.id;
                    lastTerm = term;
                    chips.forEach(function (c) { c.checked = (c.value === a.card_color); });
                    submit.disabled = false;
                    setMsg('Application found (' + a.status + ').', 'ok');
                })
                .catch(function () { clearFields(); setMsg('Lookup failed. Check your connection and try again.', 'error'); });
        };

        pSearch.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); lookup(); } });
        pSearch.addEventListener('change', lookup);
        pSearch.addEventListener('input', function () { if (idField.value) { clearFields(); setMsg(''); } });

        // at least one color must stay selected
        chips.forEach(function (c) {
            c.addEventListener('change', function () {
                if (!chips.some(function (x) { return x.checked; })) { c.checked = true; }
            });
        });

        $('#clearPending').addEventListener('click', function () {
            pSearch.value = '';
            $('#reason').value = '';
            clearFields();
            setMsg('');
            pSearch.focus();
        });
    }

    // ---- Settings: password match hint ---------------------------------------------------------
    var np = $('#new_password'), npc = $('#confirm_password');
    if (np && npc) {
        var check = function () {
            npc.setCustomValidity(npc.value && np.value !== npc.value ? 'Passwords do not match' : '');
        };
        np.addEventListener('input', check);
        npc.addEventListener('input', check);
    }
})();
