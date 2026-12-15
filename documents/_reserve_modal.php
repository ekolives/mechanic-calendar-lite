<?php
/** Okno wyboru terminu rezerwacji (wspólne dla wycen i zgłoszeń od klientów). Wymaga documents.css i reservation.js. */
?>
<div class="rsv-overlay" id="rsvOverlay" hidden>
    <div class="rsv-modal" role="dialog" aria-modal="true" aria-labelledby="rsvTitle">
        <div class="rsv-head">
            <h2 id="rsvTitle">Wybierz termin rezerwacji</h2>
            <button type="button" class="rsv-close" id="rsvClose" aria-label="Zamknij">×</button>
        </div>
        <div class="rsv-chips" id="rsvChips"></div>
        <div class="rsv-body">
            <div class="rsv-month">
                <div class="rsv-month-nav">
                    <button type="button" class="settings-btn" id="rsvPrev" aria-label="Poprzedni miesiąc">‹</button>
                    <strong id="rsvMonthLabel"></strong>
                    <button type="button" class="settings-btn" id="rsvNext" aria-label="Następny miesiąc">›</button>
                </div>
                <div class="rsv-dow"><span>Pn</span><span>Wt</span><span>Śr</span><span>Cz</span><span>Pt</span></div>
                <div class="rsv-grid" id="rsvGrid"></div>
                <div class="rsv-legend">
                    <span><i class="rsv-dot rsv-free"></i> dużo wolnego</span>
                    <span><i class="rsv-dot rsv-some"></i> mało</span>
                    <span><i class="rsv-dot rsv-full"></i> brak</span>
                </div>
            </div>
            <div class="rsv-day">
                <div class="rsv-day-head" id="rsvDayHead">Wybierz dzień z kalendarza</div>
                <div class="rsv-timeline" id="rsvTimeline"></div>
                <p class="settings-hint" id="rsvHint" hidden>Zaznacz myszą (lub palcem) wolny przedział u wybranego mechanika, albo wpisz godziny poniżej.</p>
            </div>
        </div>
        <form class="rsv-foot" id="rsvForm">
            <div class="rsv-summary" id="rsvSummary">Nie wybrano terminu.</div>
            <label>Od <input type="time" id="rsvStart" step="1800" required></label>
            <label>Do <input type="time" id="rsvEnd" step="1800" required></label>
            <button type="submit" class="settings-btn settings-btn-primary" id="rsvSubmit" disabled>Zarezerwuj</button>
        </form>
        <div class="rsv-error" id="rsvError" role="alert" hidden></div>
    </div>
</div>
