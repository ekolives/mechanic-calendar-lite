/* Okno wyboru terminu rezerwacji z wyceny: kalendarz miesiąca (kolor = ile wolnego) + oś czasu dnia (przeciągnij wolny przedział). */
(function () {
    'use strict';
    var openBtn = document.getElementById('openReserve');
    if (!openBtn || !window.RSV) { return; }

    var overlay = document.getElementById('rsvOverlay');
    var grid = document.getElementById('rsvGrid');
    var monthLabel = document.getElementById('rsvMonthLabel');
    var chips = document.getElementById('rsvChips');
    var timeline = document.getElementById('rsvTimeline');
    var dayHead = document.getElementById('rsvDayHead');
    var hint = document.getElementById('rsvHint');
    var startIn = document.getElementById('rsvStart');
    var endIn = document.getElementById('rsvEnd');
    var summary = document.getElementById('rsvSummary');
    var submit = document.getElementById('rsvSubmit');
    var errBox = document.getElementById('rsvError');

    // adresy i nazwa pola id można podmienić (okno jest używane także w zgłoszeniach od klientów)
    var AVAIL_URL = RSV.availUrl || 'backend/availability.php';
    var CREATE_URL = RSV.createUrl || 'backend/create_reservation.php';
    var ID_FIELD = RSV.idField || 'document_id';

    var STEP = 30; // minut
    var MONTHS = ['styczeń', 'luty', 'marzec', 'kwiecień', 'maj', 'czerwiec', 'lipiec', 'sierpień', 'wrzesień', 'październik', 'listopad', 'grudzień'];
    var DAYS = ['niedziela', 'poniedziałek', 'wtorek', 'środa', 'czwartek', 'piątek', 'sobota'];

    var state = { month: null, mechanic: 0, date: null, day: null, mechId: 0, from: null, to: null, mechanics: [], today: '' };
    var req = null;

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function toMin(t) { var p = t.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); }
    function toTime(m) { return pad(Math.floor(m / 60)) + ':' + pad(m % 60); }
    function el(tag, cls, text) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (text !== undefined) { e.textContent = text; } return e; }
    function monthKey(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1); }
    function showError(msg) { errBox.textContent = msg || ''; errBox.hidden = !msg; }

    function getJson(url) {
        if (req) { req.abort(); }
        req = new AbortController();
        return fetch(url, { credentials: 'same-origin', signal: req.signal }).then(function (r) { return r.ok ? r.json() : Promise.reject(new Error('http ' + r.status)); });
    }

    // ---------- kalendarz miesiąca ----------
    function loadMonth() {
        var q = AVAIL_URL + '?kind=month&month=' + state.month + (state.mechanic ? '&mechanic_id=' + state.mechanic : '');
        grid.classList.add('rsv-loading');
        getJson(q).then(function (data) {
            grid.classList.remove('rsv-loading');
            state.today = data.today;
            state.mechanics = data.mechanics;
            renderChips();
            renderMonth(data.days);
        }).catch(function (e) { if (e.name !== 'AbortError') { grid.classList.remove('rsv-loading'); showError('Nie udało się pobrać kalendarza.'); } });
    }

    function renderChips() {
        chips.innerHTML = '';
        var all = el('button', 'rsv-chip' + (state.mechanic === 0 ? ' active' : ''), 'Wszyscy');
        all.type = 'button';
        all.addEventListener('click', function () { state.mechanic = 0; loadMonth(); if (state.date) { loadDay(state.date); } });
        chips.appendChild(all);
        state.mechanics.forEach(function (m) {
            var c = el('button', 'rsv-chip' + (state.mechanic === m.id ? ' active' : ''));
            c.type = 'button';
            var dot = el('i', 'rsv-chipdot'); dot.style.background = m.color;
            c.appendChild(dot); c.appendChild(document.createTextNode(m.name));
            c.addEventListener('click', function () { state.mechanic = m.id; loadMonth(); if (state.date) { loadDay(state.date); } });
            chips.appendChild(c);
        });
    }

    function renderMonth(days) {
        var parts = state.month.split('-');
        var y = parseInt(parts[0], 10), mo = parseInt(parts[1], 10) - 1;
        monthLabel.textContent = MONTHS[mo] + ' ' + y;
        grid.innerHTML = '';
        var first = new Date(y, mo, 1);
        var offset = (first.getDay() + 6) % 7; // pon = 0
        var last = new Date(y, mo + 1, 0).getDate();
        var lead = offset > 4 ? 0 : offset; // kalendarz pokazuje tylko pon-pt
        for (var i = 0; i < lead; i++) { grid.appendChild(el('span', 'rsv-cell rsv-empty')); }
        for (var d = 1; d <= last; d++) {
            var dt = new Date(y, mo, d);
            var dow = (dt.getDay() + 6) % 7;
            if (dow > 4) { continue; }
            var key = y + '-' + pad(mo + 1) + '-' + pad(d);
            var info = days[key];
            var cell = el('button', 'rsv-cell');
            cell.type = 'button';
            cell.appendChild(el('span', 'rsv-num', String(d)));
            var past = key < state.today;
            if (past || !info || info.total === 0) {
                cell.classList.add('rsv-past'); cell.disabled = true;
            } else {
                var ratio = info.free / info.total;
                cell.classList.add(ratio === 0 ? 'rsv-full' : (ratio < 0.34 ? 'rsv-some' : 'rsv-free'));
                cell.appendChild(el('span', 'rsv-free-h', info.free > 0 ? (Math.round(info.free / 6) / 10) + ' h' : 'brak'));
                cell.title = 'Wolne: ' + (Math.round(info.free / 6) / 10) + ' h z ' + (Math.round(info.total / 6) / 10) + ' h';
            }
            if (key === state.today) { cell.classList.add('rsv-today'); }
            if (key === state.date) { cell.classList.add('rsv-selected'); }
            (function (k) { cell.addEventListener('click', function () { selectDate(k); }); })(key);
            grid.appendChild(cell);
        }
    }

    // ---------- oś czasu dnia ----------
    function selectDate(date) {
        state.date = date; state.from = state.to = null; state.mechId = 0;
        updateSummary();
        Array.prototype.forEach.call(grid.querySelectorAll('.rsv-selected'), function (c) { c.classList.remove('rsv-selected'); });
        loadMonthSelectionMark();
        loadDay(date);
    }
    function loadMonthSelectionMark() {
        Array.prototype.forEach.call(grid.querySelectorAll('.rsv-cell'), function (c) {
            var n = c.querySelector('.rsv-num');
            if (!n) { return; }
            var key = state.month + '-' + pad(parseInt(n.textContent, 10));
            c.classList.toggle('rsv-selected', key === state.date);
        });
    }
    function loadDay(date) {
        var q = AVAIL_URL + '?kind=day&date=' + date + (state.mechanic ? '&mechanic_id=' + state.mechanic : '');
        timeline.classList.add('rsv-loading');
        getJson(q).then(function (data) {
            timeline.classList.remove('rsv-loading');
            state.day = data;
            renderDay();
        }).catch(function (e) { if (e.name !== 'AbortError') { timeline.classList.remove('rsv-loading'); showError('Nie udało się pobrać dnia.'); } });
    }

    function renderDay() {
        var data = state.day;
        var p = state.date.split('-');
        var dt = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1, parseInt(p[2], 10));
        dayHead.textContent = DAYS[dt.getDay()] + ', ' + parseInt(p[2], 10) + ' ' + MONTHS[dt.getMonth()] + ' ' + p[0];
        timeline.innerHTML = '';
        hint.hidden = !data.mechanics.length;
        if (!data.mechanics.length) { timeline.appendChild(el('p', 'docs-muted', 'Brak mechaników z godzinami pracy.')); return; }

        var min = Math.min.apply(null, data.mechanics.map(function (m) { return toMin(m.start); }));
        var max = Math.max.apply(null, data.mechanics.map(function (m) { return toMin(m.end); }));
        var cells = (max - min) / STEP;

        var head = el('div', 'rsv-row rsv-hours');
        head.appendChild(el('div', 'rsv-name'));
        var hb = el('div', 'rsv-track rsv-track-head');
        for (var t = min; t < max; t += 60) {
            var lab = el('span', 'rsv-hour', toTime(t));
            lab.style.left = ((t - min) / (max - min) * 100) + '%';
            hb.appendChild(lab);
        }
        head.appendChild(hb);
        timeline.appendChild(head);

        data.mechanics.forEach(function (m) {
            var row = el('div', 'rsv-row');
            var name = el('div', 'rsv-name');
            var dot = el('i', 'rsv-chipdot'); dot.style.background = m.color;
            name.appendChild(dot); name.appendChild(document.createTextNode(m.name));
            row.appendChild(name);
            var track = el('div', 'rsv-track');
            track.dataset.mech = m.id;
            var ws = toMin(m.start), we = toMin(m.end);
            // poza godzinami pracy mechanika
            if (ws > min) { track.appendChild(block('rsv-off', min, ws, min, max)); }
            if (we < max) { track.appendChild(block('rsv-off', we, max, min, max)); }
            // wolne półgodziny (klikalne / do przeciągania)
            var busy = m.slots.map(function (s) { return [toMin(s.start), toMin(s.end)]; });
            for (var c = 0; c < cells; c++) {
                var a = min + c * STEP, b = a + STEP;
                if (a < ws || b > we) { continue; }
                var taken = busy.some(function (r) { return r[0] < b && r[1] > a; });
                if (!taken) {
                    var f = block('rsv-slot', a, b, min, max);
                    f.dataset.from = a; f.dataset.to = b;
                    track.appendChild(f);
                }
            }
            // rezerwacje
            m.slots.forEach(function (s) {
                var bk = block('rsv-busy', toMin(s.start), toMin(s.end), min, max);
                bk.title = s.title + ' (' + s.start + '–' + s.end + ')';
                bk.style.background = m.color; bk.style.color = m.font;
                bk.appendChild(el('span', 'rsv-busy-t', s.title));
                track.appendChild(bk);
            });
            if (state.mechId === m.id && state.from !== null) { track.appendChild(selection(min, max)); }
            attachDrag(track, m, min, max);
            row.appendChild(track);
            timeline.appendChild(row);
        });
    }

    function block(cls, from, to, min, max) {
        var b = el('div', cls);
        b.style.left = ((from - min) / (max - min) * 100) + '%';
        b.style.width = ((to - from) / (max - min) * 100) + '%';
        return b;
    }
    function selection(min, max) {
        var s = block('rsv-sel', state.from, state.to, min, max);
        s.appendChild(el('span', 'rsv-sel-t', toTime(state.from) + '–' + toTime(state.to)));
        return s;
    }

    function attachDrag(track, mech, min, max) {
        var dragging = false, anchor = null;
        function minuteAt(ev) {
            var r = track.getBoundingClientRect();
            var x = Math.min(Math.max(ev.clientX - r.left, 0), r.width);
            return min + Math.floor(x / r.width * (max - min) / STEP) * STEP;
        }
        function freeCell(a) { return !!track.querySelector('.rsv-slot[data-from="' + a + '"]'); }
        function apply(cur) {
            var from = Math.min(anchor, cur), to = Math.max(anchor, cur) + STEP;
            // przycinamy do ciągłego wolnego przedziału wokół punktu startowego
            var lo = anchor, hi = anchor;
            while (lo - STEP >= from && freeCell(lo - STEP)) { lo -= STEP; }
            while (hi + STEP < to && freeCell(hi + STEP)) { hi += STEP; }
            state.mechId = mech.id; state.from = lo; state.to = hi + STEP;
            Array.prototype.forEach.call(timeline.querySelectorAll('.rsv-sel'), function (n) { n.remove(); });
            track.appendChild(selection(min, max));
            updateSummary();
        }
        track.addEventListener('pointerdown', function (ev) {
            var a = minuteAt(ev);
            if (!freeCell(a)) { return; }
            // kliknięcie w inny rząd czyści poprzedni wybór
            Array.prototype.forEach.call(timeline.querySelectorAll('.rsv-sel'), function (n) { n.remove(); });
            dragging = true; anchor = a;
            try { track.setPointerCapture(ev.pointerId); } catch (e) { }
            apply(a);
            ev.preventDefault();
        });
        track.addEventListener('pointermove', function (ev) { if (dragging) { apply(minuteAt(ev)); } });
        function stop() { dragging = false; }
        track.addEventListener('pointerup', stop);
        track.addEventListener('pointercancel', stop);
    }

    // ---------- podsumowanie i zapis ----------
    function updateSummary() {
        showError('');
        if (state.mechId && state.from !== null && state.date) {
            var m = state.day.mechanics.filter(function (x) { return x.id === state.mechId; })[0];
            startIn.value = toTime(state.from); endIn.value = toTime(state.to);
            summary.textContent = state.date + ', ' + m.name + ', ' + toTime(state.from) + '–' + toTime(state.to) + ' (' + ((state.to - state.from) / 60).toString().replace('.', ',') + ' h)';
            submit.disabled = false;
        } else {
            summary.textContent = state.date ? 'Zaznacz wolny przedział u mechanika.' : 'Nie wybrano terminu.';
            submit.disabled = true;
        }
    }
    function manualTimes() {
        if (!state.mechId || !startIn.value || !endIn.value) { return; }
        var f = toMin(startIn.value), t = toMin(endIn.value);
        if (t > f) { state.from = f; state.to = t; renderDay(); updateSummaryManual(); }
    }
    function updateSummaryManual() {
        var m = state.day.mechanics.filter(function (x) { return x.id === state.mechId; })[0];
        if (m) { summary.textContent = state.date + ', ' + m.name + ', ' + toTime(state.from) + '–' + toTime(state.to) + ' (' + ((state.to - state.from) / 60).toString().replace('.', ',') + ' h)'; }
        submit.disabled = false;
    }
    startIn.addEventListener('change', manualTimes);
    endIn.addEventListener('change', manualTimes);

    document.getElementById('rsvForm').addEventListener('submit', function (ev) {
        ev.preventDefault();
        if (!state.mechId || state.from === null) { return; }
        if (openBtn.dataset.replace === '1' && !confirm(RSV.replaceMessage || 'Wycena ma już rezerwację. Utworzyć nową na wybrany termin? Stara rezerwacja zostanie w kalendarzu, usuń ją ręcznie jeśli niepotrzebna.')) { return; }
        submit.disabled = true;
        var body = new URLSearchParams();
        body.set('csrf_token', RSV.csrf);
        body.set(ID_FIELD, RSV.documentId);
        body.set('mechanic_id', state.mechId);
        body.set('slot_date', state.date);
        body.set('slot_start', toTime(state.from));
        body.set('slot_time_end', toTime(state.to));
        if (openBtn.dataset.replace === '1') { body.set('replace', '1'); }
        fetch(CREATE_URL, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.ok) { window.location.reload(); return; }
                showError(res.message || 'Nie udało się utworzyć rezerwacji.');
                if (state.date) { loadDay(state.date); loadMonth(); }
            })
            .catch(function () { showError('Błąd połączenia.'); submit.disabled = false; });
    });

    // ---------- otwieranie / zamykanie ----------
    function open() {
        overlay.hidden = false;
        document.body.classList.add('rsv-open');
        var now = new Date();
        state.month = monthKey(now); state.mechanic = 0; state.date = null; state.mechId = 0; state.from = state.to = null;
        timeline.innerHTML = ''; dayHead.textContent = 'Wybierz dzień z kalendarza'; hint.hidden = true;
        updateSummary(); loadMonth();
    }
    function close() { overlay.hidden = true; document.body.classList.remove('rsv-open'); if (req) { req.abort(); } }
    openBtn.addEventListener('click', open);
    document.getElementById('rsvClose').addEventListener('click', close);
    overlay.addEventListener('mousedown', function (e) { if (e.target === overlay) { close(); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !overlay.hidden) { close(); } });
    function shift(n) {
        var p = state.month.split('-');
        var d = new Date(parseInt(p[0], 10), parseInt(p[1], 10) - 1 + n, 1);
        state.month = monthKey(d); loadMonth();
    }
    document.getElementById('rsvPrev').addEventListener('click', function () { shift(-1); });
    document.getElementById('rsvNext').addEventListener('click', function () { shift(1); });
})();
