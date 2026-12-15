// Formularz zgłoszeń: tylko udogodnienia. Bez JS formularz też działa (serwer waliduje wszystko).
(function () {
    'use strict';
    document.documentElement.classList.add('js');

    // chipsy objawów: dopisują słowo do opisu
    var desc = document.getElementById('f-desc');
    document.querySelectorAll('[data-chip]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!desc) { return; }
            var word = btn.getAttribute('data-chip') || '';
            var cur = desc.value.replace(/\s+$/, '');
            if (cur.toLowerCase().indexOf(word.toLowerCase()) !== -1) { desc.focus(); return; }
            desc.value = cur === '' ? word + ': ' : cur + '\n' + word + ': ';
            desc.focus();
            desc.setSelectionRange(desc.value.length, desc.value.length);
        });
    });

    // VIN: wielkie litery i ostrzeżenie (nie blokada) przy nietypowym formacie
    var vin = document.getElementById('f-vin');
    var warn = document.querySelector('[data-vin-warn]');
    function checkVin() {
        if (!vin || !warn) { return; }
        var clean = vin.value.replace(/[\s\-.]+/g, '').toUpperCase();
        var typical = /^[A-HJ-NPR-Z0-9]{17}$/.test(clean);
        warn.hidden = clean === '' || typical;
    }
    if (vin) {
        vin.addEventListener('input', function () { vin.value = vin.value.toUpperCase(); });
        vin.addEventListener('blur', checkVin);
        checkVin();
    }
    var plate = document.getElementById('f-plate');
    if (plate) { plate.addEventListener('input', function () { plate.value = plate.value.toUpperCase(); }); }

    // drukowanie potwierdzenia
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.print(); });
    });
})();
