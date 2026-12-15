// Zgłoszenia od klientów: skróty do wyboru terminu kontaktu i podpowiedź, kiedy pole terminu jest potrzebne.
(function () {
    'use strict';
    var input = document.getElementById('rq-callback');
    if (!input) { return; }

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function fmt(d) {
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) + 'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }
    // dni robocze: sobota i niedziela są poza kalendarzem warsztatu, więc "jutro" z piątku to poniedziałek
    function nextWorkday(from) {
        var d = new Date(from.getTime());
        do { d.setDate(d.getDate() + 1); } while (d.getDay() === 0 || d.getDay() === 6);
        return d;
    }

    document.querySelectorAll('[data-in-hours]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = new Date();
            d.setMinutes(Math.ceil(d.getMinutes() / 15) * 15, 0, 0);
            d.setHours(d.getHours() + parseInt(btn.getAttribute('data-in-hours'), 10));
            input.value = fmt(d);
            selectKind('callback');
        });
    });
    document.querySelectorAll('[data-tomorrow]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var d = nextWorkday(new Date());
            d.setHours(parseInt(btn.getAttribute('data-tomorrow'), 10), 0, 0, 0);
            input.value = fmt(d);
            selectKind('callback');
        });
    });
    input.addEventListener('change', function () { if (input.value) { selectKind('callback', true); } });

    // wybór terminu kontaktu przełącza rodzaj wpisu na "Zaplanowałem kontakt" (chyba że to rozmowa / brak odpowiedzi)
    function selectKind(kind, onlyIfNote) {
        var radios = document.querySelectorAll('input[name="kind"]');
        var current = '';
        radios.forEach(function (r) { if (r.checked) { current = r.value; } });
        if (onlyIfNote && current !== 'note') { return; }
        radios.forEach(function (r) { r.checked = r.value === kind; });
    }
})();
