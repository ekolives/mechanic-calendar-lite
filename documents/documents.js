(function () {
    'use strict';
    var form = document.getElementById('docForm');
    if (!form) { return; }
    var body = document.getElementById('itemsBody');

    function num(v) {
        v = String(v || '').replace(/\s/g, '').replace(',', '.');
        var n = parseFloat(v);
        return isNaN(n) ? 0 : n;
    }
    function fmt(n) {
        return n.toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }
    function round2(n) { return Math.round(n * 100) / 100; }
    function priceMode() {
        var r = form.querySelector('[name="price_mode"]:checked');
        return r ? r.value : 'net';
    }
    function money(n) { return n.toFixed(2); }
    // Dwa pola ceny w wierszu: wpisywane jest tylko to, w którym liczymy (netto lub brutto), drugie jest zablokowane i wyliczane.
    // Wzory są takie same jak na serwerze (documents_lib.php), więc suma na ekranie = suma po zapisie.
    function recalc() {
        var totalNet = 0, totalGross = 0;
        var gross = priceMode() === 'gross';
        var docDisc = Math.min(100, Math.max(0, num(document.getElementById('discount_pct').value)));
        body.querySelectorAll('.docs-row').forEach(function (row) {
            var qty = num(row.querySelector('[name="item_qty[]"]').value || 1);
            var disc = Math.min(100, Math.max(0, num(row.querySelector('[name="item_disc[]"]').value)));
            var vat = num(row.querySelector('[name="item_vat[]"]').value);
            var netIn = row.querySelector('[name="item_price[]"]');
            var grossIn = row.querySelector('[name="item_gross[]"]');
            netIn.readOnly = gross;
            grossIn.readOnly = !gross;
            netIn.classList.toggle('docs-calc', gross);
            grossIn.classList.toggle('docs-calc', !gross);
            var lineNet, lineGross, fNet, fGross;
            if (gross) {
                var unitGross = num(grossIn.value);
                netIn.value = grossIn.value.trim() === '' ? '' : money(round2(unitGross / (1 + vat / 100)));
                lineGross = round2(qty * unitGross * (1 - disc / 100));
                lineNet = round2(lineGross / (1 + vat / 100));
                fGross = round2(lineGross * (1 - docDisc / 100));
                fNet = round2(fGross / (1 + vat / 100));
            } else {
                var unitNet = num(netIn.value);
                grossIn.value = netIn.value.trim() === '' ? '' : money(round2(unitNet * (1 + vat / 100)));
                lineNet = round2(qty * unitNet * (1 - disc / 100));
                lineGross = round2(lineNet * (1 + vat / 100));
                fNet = round2(lineNet * (1 - docDisc / 100));
                fGross = round2(fNet * (1 + vat / 100));
            }
            row.querySelector('.js-gross').textContent = fmt(lineGross);
            totalNet += fNet;
            totalGross += fGross;
        });
        totalNet = round2(totalNet);
        totalGross = round2(totalGross);
        document.getElementById('totalNet').textContent = fmt(totalNet);
        document.getElementById('totalVat').textContent = fmt(round2(totalGross - totalNet));
        document.getElementById('grandTotal').textContent = fmt(totalGross);
    }

    // ---- wiersze ----
    function addRow() {
        var first = body.querySelector('.docs-row');
        var row = first.cloneNode(true);
        row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
        row.querySelector('[name="item_qty[]"]').value = '1';
        row.querySelector('[name="item_kind[]"]').value = 'part';
        row.querySelector('[name="item_unit[]"]').value = 'szt.';
        row.querySelector('[name="item_vat[]"]').value = '23';
        row.querySelector('.js-gross').textContent = '0,00';
        body.appendChild(row);
        row.querySelector('[name="item_desc[]"]').focus();
    }
    document.getElementById('addRow').addEventListener('click', addRow);
    body.addEventListener('click', function (e) {
        if (!e.target.classList.contains('js-del')) { return; }
        var rows = body.querySelectorAll('.docs-row');
        var row = e.target.closest('.docs-row');
        if (rows.length === 1) {
            row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            row.querySelector('[name="item_qty[]"]').value = '1';
            row.querySelector('[name="item_vat[]"]').value = '23';
            row.querySelector('[name="item_kind[]"]').value = 'part';
            row.querySelector('[name="item_unit[]"]').value = 'szt.';
        } else {
            row.remove();
        }
        recalc();
    });
    document.getElementById('discount_pct').addEventListener('input', recalc);
    body.addEventListener('input', recalc);
    body.addEventListener('change', recalc);
    form.querySelectorAll('[name="price_mode"]').forEach(function (r) { r.addEventListener('change', recalc); });
    // zmiana rodzaju pozycji przełącza domyślną jednostkę (szt. <-> godz.), ale nie rusza ręcznie wybranej (l, kpl., m, kg)
    body.addEventListener('change', function (e) {
        if (e.target.name !== 'item_kind[]') { return; }
        var unit = e.target.closest('.docs-row').querySelector('[name="item_unit[]"]');
        if (unit.value === 'szt.' || unit.value === 'godz.') {
            unit.value = e.target.value === 'labor' ? 'godz.' : 'szt.';
        }
    });

    // ---- podpowiedzi pozycji (od 3 znaków, debounce, anulowanie poprzedniego zapytania) ----
    var box = document.createElement('div');
    box.className = 'docs-suggest';
    box.hidden = true;
    var activeInput = null, timer = null, ctrl = null, hits = [], cursor = -1;

    function hide() { box.hidden = true; hits = []; cursor = -1; }
    function pick(i) {
        var h = hits[i];
        if (!h || !activeInput) { return; }
        var row = activeInput.closest('.docs-row');
        activeInput.value = h.description;
        row.querySelector('[name="item_kind[]"]').value = h.kind === 'part' ? 'part' : 'labor';
        var uSel = row.querySelector('[name="item_unit[]"]');
        if (uSel.value === 'szt.' || uSel.value === 'godz.') { uSel.value = h.kind === 'part' ? 'szt.' : 'godz.'; }
        var inGross = priceMode() === 'gross';
        var price = row.querySelector(inGross ? '[name="item_gross[]"]' : '[name="item_price[]"]');
        if (!price.value) {
            var vatSel = row.querySelector('[name="item_vat[]"]');
            var want = String(Math.round(Number(h.last_vat)));
            if (vatSel.querySelector('option[value="' + want + '"]')) { vatSel.value = want; }
            var lastNet = Number(h.last_net);
            price.value = (inGross ? round2(lastNet * (1 + num(vatSel.value) / 100)) : lastNet).toFixed(2);
        }
        hide();
        recalc();
        price.focus();
        price.select();
    }
    function render() {
        box.innerHTML = '';
        hits.forEach(function (h, i) {
            var d = document.createElement('div');
            if (i === cursor) { d.className = 'active'; }
            var s = document.createElement('span');
            s.textContent = h.description;
            var m = document.createElement('small');
            m.textContent = (h.kind === 'part' ? 'część' : 'robocizna') + ' · ' + Number(h.last_net).toFixed(2).replace('.', ',') + ' netto';
            d.appendChild(s); d.appendChild(m);
            d.addEventListener('mousedown', function (ev) { ev.preventDefault(); pick(i); });
            box.appendChild(d);
        });
        box.hidden = hits.length === 0;
    }
    function fetchItems(input) {
        var q = input.value.trim();
        if (q.length < 3) { hide(); return; }
        if (ctrl) { ctrl.abort(); }
        ctrl = new AbortController();
        fetch('backend/search.php?kind=items&q=' + encodeURIComponent(q), { signal: ctrl.signal, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (data) {
                if (activeInput !== input) { return; }
                hits = Array.isArray(data) ? data : [];
                cursor = -1;
                input.parentNode.appendChild(box);
                render();
            })
            .catch(function () { /* przerwane lub błąd - bez podpowiedzi */ });
    }
    body.addEventListener('input', function (e) {
        if (e.target.name !== 'item_desc[]') { return; }
        activeInput = e.target;
        clearTimeout(timer);
        timer = setTimeout(function () { fetchItems(e.target); }, 250);
    });
    body.addEventListener('keydown', function (e) {
        if (e.target.name !== 'item_desc[]' || box.hidden) { return; }
        if (e.key === 'ArrowDown') { cursor = Math.min(cursor + 1, hits.length - 1); render(); e.preventDefault(); }
        else if (e.key === 'ArrowUp') { cursor = Math.max(cursor - 1, 0); render(); e.preventDefault(); }
        else if (e.key === 'Enter' && cursor >= 0) { pick(cursor); e.preventDefault(); }
        else if (e.key === 'Escape') { hide(); }
    });
    body.addEventListener('focusout', function (e) {
        if (e.target.name === 'item_desc[]') { setTimeout(hide, 150); }
    });

    // ---- uzupełnianie danych klienta / auta z poprzednich dokumentów (VIN, nr rej., telefon) ----
    var isNew = form.querySelector('[name="document_id"]').value === '0';
    var hint = document.getElementById('prefillHint');
    var ctimer = null, cctrl = null;
    function applyCustomer(c) {
        ['customer_name', 'phone', 'email', 'nip', 'address', 'vin', 'plate', 'make_model', 'odometer'].forEach(function (f) {
            var el = document.getElementById(f);
            if (el && c[f] !== undefined && c[f] !== null) { el.value = c[f]; }
        });
        hint.hidden = true;
    }
    function lookup(field) {
        var el = document.getElementById(field);
        var q = el.value.trim();
        if (!isNew || q.length < 3) { hint.hidden = true; return; }
        if (cctrl) { cctrl.abort(); }
        cctrl = new AbortController();
        fetch('backend/search.php?kind=customer&field=' + field + '&q=' + encodeURIComponent(q), { signal: cctrl.signal, credentials: 'same-origin' })
            .then(function (r) { return r.ok ? r.json() : []; })
            .then(function (data) {
                hint.innerHTML = '';
                if (!Array.isArray(data) || !data.length) { hint.hidden = true; return; }
                hint.appendChild(document.createTextNode('Znaleziono w poprzednich dokumentach – kliknij, aby uzupełnić dane: '));
                data.forEach(function (c) {
                    var a = document.createElement('a');
                    a.href = '#';
                    a.textContent = [c.customer_name, c.make_model, c.plate || c.vin].filter(Boolean).join(' · ');
                    a.style.marginRight = '12px';
                    a.addEventListener('click', function (ev) { ev.preventDefault(); applyCustomer(c); });
                    hint.appendChild(a);
                });
                hint.hidden = false;
            })
            .catch(function () { });
    }
    // VIN: wielkie litery, bez spacji i myślników; NIP: tylko cyfry (wklejone "123-456-78-90" też się oczyści)
    function sanitize(id, fn) {
        var el = document.getElementById(id);
        el.addEventListener('input', function () {
            var clean = fn(el.value), pos = el.selectionStart;
            if (clean !== el.value) {
                var removed = el.value.length - clean.length;
                el.value = clean;
                try { el.setSelectionRange(Math.max(0, pos - removed), Math.max(0, pos - removed)); } catch (e) { }
            }
        });
    }
    sanitize('vin', function (v) { return v.replace(/[\s-]+/g, '').toUpperCase().slice(0, 17); });
    sanitize('nip', function (v) { return v.replace(/^\s*PL/i, '').replace(/\D+/g, '').slice(0, 10); });

    ['vin', 'plate', 'phone'].forEach(function (f) {
        document.getElementById(f).addEventListener('input', function () {
            clearTimeout(ctimer);
            ctimer = setTimeout(function () { lookup(f); }, 300);
        });
    });

    recalc();
})();
