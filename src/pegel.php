<?php
// "Mein Pegel": personal BAC estimate, stats, history, badges and ranking for guests (drink mode).
require_once __DIR__ . '/lib/auth.php';

$eventId = $_GET['event'] ?? '';
$eventName = getEventOrDie($conn, $eventId);

$stmt = $conn->prepare("SELECT setting_show_bar AND setting_show_pegel AS enabled FROM events WHERE uuid = ?");
$stmt->bind_param("s", $eventId);
$stmt->execute();
if (empty($stmt->get_result()->fetch_assoc()['enabled'])) {
    header("Location: index.php?event=" . urlencode($eventId));
    exit;
}

$pageTitle = "Mein Pegel – " . $eventName;
require __DIR__ . '/lib/header.php';
require_once __DIR__ . '/lib/guest_nav.php';
renderGuestCommon($eventId);
?>

<style>
    .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
    }

    .hero {
        margin-top: 4px;
    }

    #bac-now {
        display: flex;
        align-items: baseline;
        gap: 6px;
        margin: 2px 0 4px;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    #bac-now .num {
        font-size: 4.5rem;
        line-height: 1;
        letter-spacing: -0.03em;
        font-family: ui-rounded, -apple-system, system-ui, sans-serif;
    }

    #bac-now .unit {
        font-size: 1.875rem;
        color: var(--g-label2);
    }

    #bac-sub {
        font-size: 0.9375rem;
        color: var(--g-label2);
        min-height: 1.3em;
    }

    .tiles {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .tile {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 12px 14px;
        min-width: 0;
    }

    .tile .k {
        font-size: 0.8125rem;
        color: var(--g-label2);
    }

    .tile .v {
        font-size: 1.125rem;
        font-weight: 700;
        margin-top: 2px;
        font-variant-numeric: tabular-nums;
        overflow-wrap: anywhere;
    }

    #chart {
        width: 100%;
        height: 190px;
        display: block;
        touch-action: pan-y;
    }

    #chart text {
        fill: rgba(235, 235, 245, 0.6);
        font-size: 0.6875rem;
    }

    .chart-legend {
        display: flex;
        gap: 14px;
        flex-wrap: wrap;
        margin-top: 6px;
        font-size: 0.75rem;
        color: var(--g-label2);
    }

    .calc summary {
        list-style: none;
    }

    .calc summary::-webkit-details-marker {
        display: none;
    }

    .calc .chev {
        transition: transform 250ms cubic-bezier(0.2, 0.9, 0.3, 1);
    }

    .calc[open] .chev {
        transform: rotate(90deg);
    }

    .calc .body {
        padding: 0 16px 14px;
        font-size: 0.9375rem;
        line-height: 1.45;
        color: var(--g-label2);
    }

    .calc .body p {
        margin: 0 0 8px;
    }

    .calc code {
        color: #fff;
        font-family: inherit;
        font-weight: 600;
    }

    .section-head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 12px;
        padding: 0 4px;
        margin-bottom: 8px;
    }

    .history .time {
        width: 44px;
        flex-shrink: 0;
        font-size: 0.9375rem;
        color: var(--g-label2);
        font-variant-numeric: tabular-nums;
    }

    .history .thumb {
        width: 36px;
        height: 36px;
        flex-shrink: 0;
        border-radius: 10px;
        object-fit: cover;
        background: var(--g-fill);
        color: var(--g-tint);
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .history .title {
        font-weight: 500;
    }

    .empty-state {
        padding: 16px;
        text-align: center;
        color: var(--g-label2);
    }

    .stats-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 8px;
    }

    .stats-grid .tile {
        padding: 10px 12px;
    }

    .stats-grid .tile .v {
        font-size: 1.0625rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    #metric .g-chip.on {
        background: #fff;
        color: #000;
    }

    .badges {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(96px, 1fr));
        gap: 8px;
    }

    .badge {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 12px 6px;
        text-align: center;
    }

    .badge .icon {
        font-size: 1.875rem;
    }

    .badge .t {
        overflow-wrap: anywhere;
        font-size: 0.8125rem;
        font-weight: 600;
        margin-top: 4px;
    }

    .badge .d {
        font-size: 0.6875rem;
        line-height: 1.25;
        color: var(--g-label2);
        margin-top: 2px;
    }

    .badge.locked {
        opacity: 0.4;
        filter: grayscale(1);
    }

    .badge.earned {
        box-shadow: inset 0 0 0 1.5px rgba(255, 107, 142, 0.55);
    }

    .story-icon {
        width: 40px;
        height: 40px;
        flex-shrink: 0;
        border-radius: 12px;
        background: rgba(255, 79, 123, 0.16);
        color: var(--g-tint);
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .profile-row {
        display: flex;
        align-items: center;
        gap: 12px;
        min-height: 52px;
        padding: 8px 16px;
        box-sizing: border-box;
    }

    .profile-row > label:first-child,
    .profile-row > .k {
        width: 76px;
        flex-shrink: 0;
        font-size: 1.0625rem;
        color: #fff;
    }

    .profile-row .g-field {
        background: transparent;
        padding: 8px 0;
    }

    .profile-row select.g-field {
        appearance: auto;
    }

    #p-weight-out {
        width: 60px;
        flex-shrink: 0;
        text-align: right;
        font-weight: 600;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .profile-row .g-seg {
        flex: 1;
        background: var(--g-fill);
    }

    .disclaimer {
        margin: 24px 8px 8px;
        font-size: 0.75rem;
        line-height: 1.4;
        text-align: center;
        color: var(--g-label2);
    }

    /* Ranking */
    .rank-row {
        cursor: default;
    }

    .rank-row.me {
        background: rgba(255, 79, 123, 0.12);
    }

    .rank-row .pos {
        width: 28px;
        height: 28px;
        flex-shrink: 0;
        border-radius: 14px;
        background: var(--g-fill);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.9375rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }

    .rank-row .pos.first {
        background: #ffd60a;
        color: #000;
    }

    .rank-row .val {
        font-size: 1.0625rem;
        font-weight: 600;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }
</style>

<div class="container">
    <div id="view-pegel">
        <h1 class="sr-only">Mein Pegel</h1>
        <div class="hero">
            <div class="g-eyebrow">Geschätzt · jetzt</div>
            <div id="bac-now"><span class="num">–</span></div>
            <div id="bac-sub">Lade …</div>
        </div>

        <div class="g-banner g-section hidden" id="profile-warning">
            <?php echo guestIcon('warning', 22); ?>
            <p><strong>Dein Pegel ist noch geraten.</strong> Bis du Gewicht und Geschlecht einstellst, rechnen wir mit 75 kg, männlich.</p>
            <a href="#profile">Eintragen</a>
        </div>

        <div class="g-card g-section">
            <svg id="chart" viewBox="0 0 520 190" role="img" aria-label="Promille-Verlauf"></svg>
            <div class="chart-legend">
                <span><span style="color:#ff4f7b">━</span> bisher</span>
                <span><span style="color:#ff4f7b">┅</span> Prognose</span>
                <span><span style="color:var(--g-orange)">┅</span> 0,5 ‰</span>
            </div>
        </div>

        <div class="tiles" style="margin-top:10px;">
            <div class="tile">
                <div class="k">Vielleicht unter 0,5 ‰ ab</div>
                <div class="v" id="t-limit">–</div>
            </div>
            <div class="tile">
                <div class="k">Vielleicht nüchtern ab</div>
                <div class="v" id="t-sober">–</div>
            </div>
        </div>

        <details class="calc g-list" style="margin-top:10px;">
            <summary class="g-row press">
                <span class="main"><span class="title">So rechnen wir</span><span class="sub" id="bac-basis"></span></span>
                <span class="chev"><?php echo guestIcon('chevron', 14); ?></span>
            </summary>
            <div class="body">
                <p>Jedes Getränk zählt mit seinem reinen Alkohol: <code>Menge × Vol-% × 0,8 g/ml</code>.
                    Etwa <span id="c-deficit"></span> davon kommen nie im Blut an, der Rest wird über <span id="c-absorb"></span> Minuten aufgenommen.</p>
                <p>Verteilt wird der Alkohol auf dein Körperwasser: <code id="c-water"></code>.
                    So ergeben 10 g Alkohol bei dir etwa <code id="c-per10"></code>.</p>
                <p>Dein Körper baut pro Stunde etwa <code id="c-elim"></code> ab. Deshalb liegt jemand, der gleich viel, aber langsamer getrunken hat, niedriger.</p>
                <p style="margin:0">Leichtere Menschen und Frauen (weniger Körperwasser) haben bei gleicher Menge deutlich höhere Werte. Stimmen Menge und Vol-% in deinen Einträgen nicht, stimmt auch der Pegel nicht – tippe sie unten an, um sie zu korrigieren.</p>
            </div>
        </details>

        <div class="g-section">
            <div class="section-head">
                <h2 class="g-h2">Heute</h2>
                <span class="g-foot">Antippen zum Ändern</span>
            </div>
            <ul class="g-list history" id="history"></ul>
        </div>

        <div class="g-section">
            <div class="section-head">
                <h2 class="g-h2">Statistik</h2>
            </div>
            <div class="stats-grid" id="stats"></div>
        </div>

        <div class="g-section">
            <div class="section-head">
                <h2 class="g-h2">Abzeichen</h2>
                <span class="g-foot" id="badge-count"></span>
            </div>
            <div class="badges" id="badges"></div>
        </div>

        <a class="g-list g-section press" style="display:block" href="story.php?event=<?php echo e(urlencode($eventId)); ?>">
            <span class="g-row">
                <span class="story-icon"><?php echo guestIcon('photos', 22); ?></span>
                <span class="main"><span class="title">Dein Abend als Story</span><span class="sub">Statistiken und Fotos als Bild zum Teilen</span></span>
                <span class="chev"><?php echo guestIcon('chevron', 14); ?></span>
            </span>
        </a>

        <div class="g-section" id="profile">
            <div class="section-head">
                <h2 class="g-h2">Für die Berechnung</h2>
            </div>
            <div class="g-list">
                <div class="profile-row">
                    <label for="p-name">Name</label>
                    <input type="text" id="p-name" class="g-field" maxlength="100" placeholder="Dein Name">
                </div>
                <div class="profile-row">
                    <label for="p-weight">Gewicht</label>
                    <input type="range" id="p-weight" class="g-range" min="40" max="150" step="1">
                    <output id="p-weight-out" for="p-weight"></output>
                </div>
                <div class="profile-row">
                    <span class="k" id="p-sex-label">Geschlecht</span>
                    <div class="g-seg light" id="p-sex" role="group" aria-labelledby="p-sex-label">
                        <button type="button" data-sex="m">männlich</button>
                        <button type="button" data-sex="f">weiblich</button>
                    </div>
                </div>
                <div class="profile-row">
                    <label for="p-team">Team</label>
                    <select id="p-team" class="g-field"></select>
                </div>
                <div class="profile-row">
                    <span class="k">Anderes Gerät</span>
                    <span style="flex:1; min-width:0;">
                        <button type="button" class="g-btn-text" id="link-show" style="padding:6px 0;">Code anzeigen</button>
                        <span id="link-box" class="hidden">
                            <strong id="link-code" style="display:block; font-size:1.5rem; letter-spacing:0.08em; font-variant-numeric:tabular-nums;"></strong>
                            <span class="g-foot">Im anderen Browser oder auf dem anderen Handy unter „Mit Code weitermachen“ eingeben. Gilt 10 Minuten und nur einmal.</span>
                        </span>
                    </span>
                </div>
                <div class="profile-row hidden" id="new-team-row">
                    <label for="p-new-team">Neues Team</label>
                    <input type="text" id="p-new-team" class="g-field" maxlength="40" placeholder="Teamname">
                    <button type="button" class="g-btn-text" onclick="createTeam()">Gründen</button>
                </div>
            </div>
        </div>

        <p class="disclaimer">Alle Werte sind grobe Schätzungen nach der Widmark-Formel und können stark abweichen.
            Verwende sie niemals, um zu entscheiden, ob du fahren kannst – im Zweifel: Taxi, Öffis oder Schlafen.</p>
    </div>

    <div id="view-rank" class="hidden">
        <div class="g-eyebrow"><?php echo e($eventName); ?> · live</div>
        <h1 class="g-title">Rangliste</h1>

        <div class="g-seg g-section" role="tablist" aria-label="Ansicht">
            <button type="button" class="active" data-board="people" role="tab" aria-selected="true">Personen</button>
            <button type="button" data-board="teams" role="tab" aria-selected="false">Teams</button>
        </div>

        <div style="margin-top:16px;">
            <div id="metric-wrap" class="hidden" style="margin-bottom:8px;">
                <div class="g-section-label" style="margin-bottom:8px;">Gewertet nach</div>
                <div class="g-chips" id="metric" role="radiogroup" aria-label="Gewertet nach"></div>
            </div>
            <p class="g-foot" id="rank-hint" style="margin:0;"></p>
        </div>

        <div class="g-list g-section" id="board"></div>
        <p class="g-foot" style="margin:10px 4px 0;">Gleicher Name auf zwei Handys zählt als eine Person.</p>
    </div>

    <div id="edit-sheet" class="g-sheet-backdrop hidden">
        <div class="g-sheet" role="dialog" aria-modal="true" aria-labelledby="e-title">
            <div class="g-sheet-drag">
            <div class="g-grip"></div>
            <div class="g-sheet-head">
                <div>
                    <h2 id="e-title">Eintrag ändern</h2>
                    <div class="g-foot" id="e-from"></div>
                </div>
                <button type="button" class="g-close press" aria-label="Schließen" onclick="closeEdit()"><?php echo guestIcon('close', 14); ?></button>
            </div>
            </div>
            <div class="g-stack">
                <label class="g-section-label" for="e-drink">Getränk</label>
                <select id="e-drink" class="g-field"></select>
                <label class="g-section-label" for="e-time" style="margin-top:6px;">Uhrzeit</label>
                <input type="time" id="e-time" class="g-field" required>
            </div>
            <div>
                <div class="g-label-row">
                    <label class="g-section-label" for="e-ml">Menge</label>
                    <output id="e-ml-out" for="e-ml"></output>
                </div>
                <input type="range" class="g-range" id="e-ml" min="10" max="1500" step="10">
            </div>
            <div>
                <div class="g-label-row">
                    <span class="g-section-label" id="e-abv-label">Alkoholgehalt</span>
                    <span class="g-foot">in 0,1-Schritten</span>
                </div>
                <div class="g-stepper" role="group" aria-labelledby="e-abv-label">
                    <button type="button" class="step-btn press" data-step="-0.1" aria-label="0,1 % weniger"><?php echo guestIcon('minus', 18); ?></button>
                    <output id="e-abv-out" aria-live="polite"></output>
                    <button type="button" class="step-btn press" data-step="0.1" aria-label="0,1 % mehr"><?php echo guestIcon('plus', 18); ?></button>
                </div>
                <input type="hidden" id="e-abv">
            </div>
            <button type="button" class="g-btn g-btn-primary press" id="e-save" onclick="saveEdit()">Speichern</button>
            <button type="button" class="g-btn-text danger" id="e-delete" onclick="deleteEntry()" style="align-self:center; margin-top:-8px;">Eintrag löschen</button>
        </div>
    </div>
</div>

<?php renderGuestTabs($eventId, true, true); ?>

<script>
    let state = null;
    let boardTab = 'people';
    let metric = null;

    async function load(action = 'state', fields = {}) {
        try {
            state = await Guest.api(action, fields);
            render();
        } catch (e) {
            Guest.toast(e.message, true);
        }
    }

    function el(tag, attrs = {}, text = null) {
        const node = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, v);
        if (text !== null) node.textContent = text;
        return node;
    }

    const de = (n, d = 1) => Number(n).toLocaleString('de-DE', { maximumFractionDigits: d });

    function bacColor(v) {
        if (v >= 1.1) return '#ff453a';
        if (v >= 0.5) return '#ff9f0a';
        if (v > 0) return '#30d158';
        return '#fff';
    }

    function relTime(unix) {
        const min = Math.round((unix - Date.now() / 1000) / 60);
        if (min < 60) return `in ${min} min`;
        return `in ${Math.floor(min / 60)} h ${String(min % 60).padStart(2, '0')} min`;
    }

    // --- Views: "Mein Pegel" / ranking (switched via #pegel / #rangliste, like the tab bar) ---
    function showView() {
        const rank = location.hash === '#rangliste';
        document.getElementById('view-pegel').classList.toggle('hidden', rank);
        document.getElementById('view-rank').classList.toggle('hidden', !rank);
        Guest.setTab(rank ? 'rangliste' : 'pegel');
        if (location.hash !== '#profile') window.scrollTo(0, 0);
        if (state && !rank) drawChart();
    }
    window.addEventListener('hashchange', showView);
    showView();

    function render() {
        const b = state.bac;
        const now = document.getElementById('bac-now');
        now.replaceChildren(el('span', { class: 'num' }, Guest.formatBac(b.current).replace(' ‰', '')), el('span', { class: 'unit' }, '‰'));
        now.firstChild.style.color = bacColor(b.current);

        let sub = 'Noch nichts eingecheckt – Prost!';
        if (b.peak) {
            const peakFuture = b.peak.ts > state.now;
            sub = (peakFuture ? 'Höchstwert erwartet ' : 'Höchstwert ') + Guest.formatBac(b.peak.value) + ' um ' + Guest.formatTime(b.peak.ts);
        }
        document.getElementById('bac-sub').textContent = sub;

        document.getElementById('t-limit').textContent = b.below_limit_at ? 'ca. ' + Guest.formatTime(b.below_limit_at) + ' Uhr' : (b.current < state.limit && !(b.peak && b.peak.value >= state.limit && b.peak.ts > state.now) ? 'vermutlich jetzt' : '–');
        document.getElementById('t-sober').textContent = b.sober_at ? 'ca. ' + Guest.formatTime(b.sober_at) + ' Uhr' : (b.current === 0 ? 'vermutlich jetzt' : '–');
        document.getElementById('t-limit').title = b.below_limit_at ? relTime(b.below_limit_at) : '';
        document.getElementById('t-sober').title = b.sober_at ? relTime(b.sober_at) : '';

        const p = state.profile, c = state.calc;
        document.getElementById('profile-warning').classList.toggle('hidden', p.body_set);
        document.getElementById('bac-basis').textContent = `aus ${de(state.stats.grams, 0)} g Alkohol · ${de(p.weight_kg, 0)} kg · ${p.sex === 'f' ? 'weiblich' : 'männlich'}` + (p.body_set ? '' : ' (Standardwerte)');
        document.getElementById('c-deficit').textContent = de(c.deficit * 100, 0) + ' %';
        document.getElementById('c-absorb').textContent = c.absorption_min;
        document.getElementById('c-water').textContent = `${de(p.weight_kg, 0)} kg × ${de(c.r, 2)} = ${de(c.body_water_l)} l`;
        document.getElementById('c-per10').textContent = de(10 * (1 - c.deficit) / c.body_water_l, 2) + ' ‰';
        document.getElementById('c-elim').textContent = de(c.elimination, 2) + ' ‰';

        drawChart();
        renderHistory();
        renderStats();
        renderBadges();
        renderBoard();
        renderProfile();
    }

    function drawChart() {
        const svg = document.getElementById('chart');
        svg.replaceChildren();
        const series = state.bac.series;
        // Draw in CSS pixels so the labels aren't stretched on narrow screens.
        const W = Math.max(280, Math.round(svg.getBoundingClientRect().width)), H = 190, L = 34, R = 8, T = 10, B = 24;
        svg.setAttribute('viewBox', `0 0 ${W} ${H}`);
        const NS = 'http://www.w3.org/2000/svg';
        const add = (tag, attrs, text) => {
            const node = document.createElementNS(NS, tag);
            for (const [k, v] of Object.entries(attrs)) node.setAttribute(k, v);
            if (text) node.textContent = text;
            svg.appendChild(node);
            return node;
        };

        if (series.length < 2) {
            add('text', { x: W / 2, y: H / 2, 'text-anchor': 'middle' }, 'Noch keine Daten');
            return;
        }
        const t0 = series[0][0];
        // Finished evenings end with the curve; don't stretch the axis up to today.
        const seriesEnd = series[series.length - 1][0];
        const t1 = state.now <= seriesEnd ? seriesEnd : (state.now - seriesEnd < 3600 ? state.now + 1800 : seriesEnd);
        const maxV = Math.max(0.8, ...series.map((p) => p[1])) * 1.15;
        const x = (t) => L + (t - t0) / (t1 - t0) * (W - L - R);
        const y = (v) => T + (1 - v / maxV) * (H - T - B);

        // grid + y labels
        const step = maxV > 2 ? 0.5 : (maxV > 1 ? 0.25 : 0.2);
        for (let v = 0; v <= maxV; v += step) {
            add('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), stroke: '#2c2c2e' });
            add('text', { x: L - 5, y: y(v) + 4, 'text-anchor': 'end' }, v.toLocaleString('de-DE', { maximumFractionDigits: 2 }));
        }
        // x labels every full hour
        const hour = 3600;
        for (let t = Math.ceil(t0 / hour) * hour; t <= t1; t += hour * Math.ceil((t1 - t0) / hour / 6)) {
            add('text', { x: x(t), y: H - 6, 'text-anchor': 'middle' }, Guest.formatTime(t));
        }
        // 0.5 limit
        add('line', { x1: L, x2: W - R, y1: y(state.limit), y2: y(state.limit), stroke: '#ff9f0a', 'stroke-dasharray': '4 4', 'stroke-width': 1.5 });

        const past = series.filter((p) => p[0] <= state.now);
        const future = series.filter((p) => p[0] >= state.now);
        const path = (pts) => pts.map((p, i) => (i ? 'L' : 'M') + x(p[0]).toFixed(1) + ' ' + y(p[1]).toFixed(1)).join(' ');
        if (past.length > 1) {
            add('path', { d: path(past) + ` L${x(past[past.length - 1][0])} ${y(0)} L${x(past[0][0])} ${y(0)} Z`, fill: 'rgba(255,79,123,0.14)' });
            add('path', { d: path(past), fill: 'none', stroke: '#ff4f7b', 'stroke-width': 3, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' });
        }
        if (future.length > 1) {
            add('path', { d: path(future), fill: 'none', stroke: 'rgba(255,79,123,0.6)', 'stroke-width': 3, 'stroke-dasharray': '2 6', 'stroke-linecap': 'round' });
        }
        // now marker
        if (state.now >= t0 && state.now <= t1) {
            add('line', { x1: x(state.now), x2: x(state.now), y1: T, y2: H - B, stroke: 'rgba(235,235,245,0.3)', 'stroke-dasharray': '2 3' });
            add('circle', { cx: x(state.now), cy: y(state.bac.current), r: 5, fill: bacColor(state.bac.current), stroke: '#1c1c1e', 'stroke-width': 2 });
            add('text', { x: Math.min(x(state.now) + 4, W - 30), y: T + 10 }, 'jetzt');
        }
        // drink markers
        state.history.forEach((d) => {
            if (d.ts >= t0) add('circle', { cx: x(d.ts), cy: H - B, r: 3, fill: '#30d158' });
        });
    }

    function renderHistory() {
        const list = document.getElementById('history');
        list.replaceChildren();
        if (state.history.length === 0) {
            list.appendChild(el('li', { class: 'empty-state' }, 'Hier erscheinen deine Getränke.'));
            return;
        }
        state.history.forEach((d) => {
            const li = el('li');
            // the whole row opens the edit sheet (which can also delete the entry)
            const row = el('button', { type: 'button', class: 'g-row press', 'aria-label': `${d.drink} um ${Guest.formatTime(d.ts)} – Eintrag ändern` });
            row.appendChild(el('span', { class: 'time' }, Guest.formatTime(d.ts)));
            if (d.img) {
                row.appendChild(el('img', { class: 'thumb', src: d.img, alt: '' }));
            } else {
                const thumb = el('span', { class: 'thumb' });
                thumb.appendChild(Guest.icon(Guest.drinkIcon(d.known ? d.volume_ml : null, d.known ? d.abv : null), 20));
                row.appendChild(thumb);
            }
            const main = el('span', { class: 'main' });
            main.appendChild(el('span', { class: 'title' }, d.drink + (d.has_photo ? ' · Foto' : '')));
            let meta = d.known ? `${d.volume_ml} ml · ${d.abv.toLocaleString('de-DE')} % · ${d.grams.toLocaleString('de-DE')} g` : 'Menge & Alkohol unbekannt';
            if (d.from) meta += ` · von ${d.from}`;
            main.appendChild(el('span', { class: 'sub' }, meta));
            row.appendChild(main);
            const chev = el('span', { class: 'chev' });
            chev.appendChild(Guest.icon('chevron', 14));
            row.appendChild(chev);
            row.addEventListener('click', () => openEdit(d));
            li.appendChild(row);
            list.appendChild(li);
        });
    }

    function renderStats() {
        const s = state.stats;
        const tiles = [
            ['Getränke', s.count],
            ['Reiner Alkohol', de(s.grams, 0) + ' g'],
            ['Menge', de(s.volume_l, 2) + ' l'],
            ['Tempo', s.per_hour !== null ? de(s.per_hour) + ' / h' : '–'],
            ['Dauer', s.duration_min >= 60 ? Math.floor(s.duration_min / 60) + ' h ' + (s.duration_min % 60) + ' min' : s.duration_min + ' min'],
            ['Liebling', s.favorite ? s.favorite.name : '–'],
            ['Platz', s.rank ? s.rank + '.' : '–'],
            ['Team-Platz', s.team_rank ? s.team_rank + '.' : '–'],
            ['Fotos', s.photos],
            ['Runden', s.rounds_given],
            ['Eingeladen', s.received_rounds + '×'],
        ];
        const box = document.getElementById('stats');
        box.replaceChildren();
        tiles.forEach(([k, v]) => {
            const t = el('div', { class: 'tile' });
            t.appendChild(el('div', { class: 'k' }, k));
            t.appendChild(el('div', { class: 'v', title: String(v) }, String(v)));
            box.appendChild(t);
        });
    }

    function renderBadges() {
        const box = document.getElementById('badges');
        box.replaceChildren();
        const earned = state.badges.filter((b) => b.earned).length;
        document.getElementById('badge-count').textContent = `${earned} von ${state.badges.length}`;
        [...state.badges].sort((a, b) => b.earned - a.earned).forEach((b) => {
            const card = el('div', { class: 'badge ' + (b.earned ? 'earned' : 'locked') });
            card.appendChild(el('div', { class: 'icon' }, b.icon));
            card.appendChild(el('div', { class: 't' }, b.title));
            card.appendChild(el('div', { class: 'd' }, b.desc));
            box.appendChild(card);
        });
    }

    // Others' peak values are only sent when the organizer ranks by peak, so only then can guests switch.
    function renderMetric() {
        const canPeak = state.rank_by === 'peak';
        if (!canPeak || metric === null) metric = state.rank_by;
        const box = document.getElementById('metric');
        box.replaceChildren();
        document.getElementById('metric-wrap').classList.toggle('hidden', !canPeak);
        const options = canPeak ? [['peak', 'Höchster Pegel'], ['grams', 'Reiner Alkohol']] : [];
        options.forEach(([id, label]) => {
            const b = el('button', { type: 'button', class: 'g-chip press' + (metric === id ? ' on' : ''), role: 'radio', 'aria-checked': String(metric === id) }, label);
            if (canPeak) {
                b.addEventListener('click', () => {
                    metric = id;
                    renderBoard();
                });
            }
            box.appendChild(b);
        });
        document.getElementById('rank-hint').textContent = boardTab === 'teams'
            ? (metric === 'peak' ? 'Teams nach Ø höchstem Pegel pro Person' : 'Teams nach Ø reinem Alkohol pro Person') + ' – große Teams haben keinen Vorteil.'
            : (metric === 'peak' ? 'Höchster geschätzter Pegel des Abends.' : 'Gramm reiner Alkohol aus allen Getränken des Abends.');
    }

    function renderBoard() {
        renderMetric();
        const box = document.getElementById('board');
        box.replaceChildren();
        const byPeak = metric === 'peak';
        const key = boardTab === 'teams' ? (byPeak ? 'avg_peak' : 'avg_grams') : (byPeak ? 'peak' : 'grams');
        const rows = [...state.board[boardTab]].sort((a, b) => (b[key] || 0) - (a[key] || 0));
        if (rows.length === 0) {
            box.appendChild(el('p', { class: 'empty-state', style: 'margin:0' }, boardTab === 'teams' ? 'Noch keine Teams am Start.' : 'Noch keine Daten.'));
            return;
        }
        rows.forEach((r, i) => {
            const row = el('div', { class: 'g-row rank-row' + (r.me ? ' me' : '') });
            row.appendChild(el('span', { class: 'pos' + (i === 0 ? ' first' : '') }, String(i + 1)));
            const main = el('span', { class: 'main' });
            main.appendChild(el('span', { class: 'title' }, r.name));
            const detail = boardTab === 'teams'
                ? `${r.members} ${r.members === 1 ? 'Person' : 'Leute'} · zusammen ${de(r.grams, 0)} g`
                : (r.team ? `${r.team} · ` : '') + `${r.drinks} ${r.drinks === 1 ? 'Getränk' : 'Getränke'}`;
            main.appendChild(el('span', { class: 'sub' }, detail));
            row.appendChild(main);
            const value = boardTab === 'teams'
                ? (byPeak ? 'Ø ' + Guest.formatBac(r.avg_peak) : `Ø ${de(r.avg_grams, 0)} g`)
                : (byPeak ? Guest.formatBac(r.peak) : `${de(r.grams, 0)} g`);
            row.appendChild(el('span', { class: 'val' }, value));
            box.appendChild(row);
        });
    }

    document.querySelectorAll('[data-board]').forEach((b) => b.addEventListener('click', () => {
        boardTab = b.dataset.board;
        document.querySelectorAll('[data-board]').forEach((x) => {
            x.classList.toggle('active', x === b);
            x.setAttribute('aria-selected', String(x === b));
        });
        renderBoard();
    }));

    // --- Profile (weight/sex/team/name) ---
    const nameField = document.getElementById('p-name');
    const weightField = document.getElementById('p-weight');
    const teamField = document.getElementById('p-team');

    function renderProfile() {
        const p = state.profile;
        if (document.activeElement !== nameField) nameField.value = Guest.name() || p.name;
        if (document.activeElement !== weightField) weightField.value = p.weight_kg;
        document.getElementById('p-weight-out').textContent = Math.round(weightField.value) + ' kg';
        document.querySelectorAll('#p-sex button').forEach((b) => {
            b.classList.toggle('active', b.dataset.sex === p.sex);
            b.setAttribute('aria-pressed', String(b.dataset.sex === p.sex));
        });

        teamField.replaceChildren(el('option', { value: '' }, '– kein Team –'));
        state.teams.forEach((t) => {
            const o = el('option', { value: t.id }, `${t.name} (${t.members})`);
            if (t.id === p.team_id) o.selected = true;
            teamField.appendChild(o);
        });
        teamField.appendChild(el('option', { value: 'new' }, 'Neues Team gründen …'));
    }

    nameField.addEventListener('change', () => {
        const name = nameField.value.trim();
        Guest.setName(name);
        if (name) load('profile', { name });
    });
    weightField.addEventListener('input', () => {
        document.getElementById('p-weight-out').textContent = Math.round(weightField.value) + ' kg';
    });
    weightField.addEventListener('change', () => load('profile', { weight_kg: weightField.value }));
    document.getElementById('p-sex').addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (b) load('profile', { sex: b.dataset.sex });
    });
    teamField.addEventListener('change', () => {
        const isNew = teamField.value === 'new';
        document.getElementById('new-team-row').classList.toggle('hidden', !isNew);
        if (isNew) {
            document.getElementById('p-new-team').focus();
            return;
        }
        load('profile', { team_id: teamField.value || '0' }).then(() => Guest.toast(teamField.value ? 'Willkommen im Team! 🤝' : 'Team verlassen'));
    });

    // Same person in another browser or on another phone: it takes over this device id with the code.
    document.getElementById('link-show').addEventListener('click', async () => {
        try {
            const res = await Guest.api('link_code');
            document.getElementById('link-code').textContent = res.code;
            document.getElementById('link-box').classList.remove('hidden');
            document.getElementById('link-show').textContent = 'Neuen Code anzeigen';
        } catch (e) {
            Guest.toast(e.message, true);
        }
    });

    async function createTeam() {
        const name = document.getElementById('p-new-team').value.trim();
        if (!name) return;
        await load('profile', { new_team: name });
        document.getElementById('new-team-row').classList.add('hidden');
        document.getElementById('p-new-team').value = '';
        Guest.toast('Team „' + name + '“ gegründet! 🤝');
    }

    // --- Edit or delete a check-in ---
    const edit = { entry: null, drink: document.getElementById('e-drink'), ml: document.getElementById('e-ml'), abv: document.getElementById('e-abv') };

    function updateEditLabels() {
        const ml = Number(edit.ml.value);
        document.getElementById('e-ml-out').textContent = ml >= 1000 ? (ml / 1000).toLocaleString('de-DE') + ' l' : ml + ' ml';
        document.getElementById('e-abv-out').textContent = Number(edit.abv.value).toLocaleString('de-DE', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' %';
    }

    function openEdit(d) {
        edit.entry = d;
        edit.drink.replaceChildren();
        const menu = state.menu.some((m) => m.id === d.drink_id) ? state.menu : [{ id: d.drink_id, name: d.drink }, ...state.menu];
        menu.forEach((m) => {
            const o = el('option', { value: m.id }, m.name);
            if (m.id === d.drink_id) o.selected = true;
            edit.drink.appendChild(o);
        });
        document.getElementById('e-time').value = Guest.formatTime(d.ts);
        document.getElementById('e-from').textContent = d.from ? `Runde von ${d.from}` : '';
        edit.ml.value = d.known ? d.volume_ml : 500;
        edit.abv.value = d.known ? d.abv : 5;
        updateEditLabels();
        editSheet.open();
    }

    const editSheet = Guest.sheet(document.getElementById('edit-sheet'));

    function closeEdit() {
        editSheet.close();
    }

    async function saveEdit() {
        const btn = document.getElementById('e-save');
        btn.disabled = true;
        try {
            state = await Guest.api('update_checkin', {
                id: edit.entry.id, drink_id: edit.drink.value, volume_ml: edit.ml.value, abv: edit.abv.value,
                time: document.getElementById('e-time').value
            });
            closeEdit();
            render();
            Guest.haptic();
            Guest.toast('Gespeichert ✅');
        } catch (e) {
            Guest.toast(e.message, true);
        } finally {
            btn.disabled = false;
        }
    }

    async function deleteEntry() {
        const d = edit.entry;
        if (!confirm(`„${d.drink}“ um ${Guest.formatTime(d.ts)} löschen?`)) return;
        try {
            await Guest.api('delete_checkin', { id: d.id });
            closeEdit();
            load();
        } catch (e) {
            Guest.toast(e.message, true);
        }
    }

    edit.ml.addEventListener('input', updateEditLabels);
    // switching the drink suggests its default amount and alcohol
    edit.drink.addEventListener('change', () => {
        const m = state.menu.find((x) => x.id === Number(edit.drink.value));
        if (m && m.volume_ml !== null) edit.ml.value = m.volume_ml;
        if (m && m.abv !== null) edit.abv.value = m.abv;
        updateEditLabels();
    });
    document.querySelectorAll('#edit-sheet .step-btn').forEach((b) => Guest.holdRepeat(b, () => {
        const next = Math.round((Number(edit.abv.value) + Number(b.dataset.step)) * 10) / 10;
        edit.abv.value = Math.min(80, Math.max(0, next)).toFixed(1);
        updateEditLabels();
    }));

    window.addEventListener('resize', () => state && drawChart());
    load();
    // keep the curve moving while the page is open
    setInterval(() => {
        if (!document.hidden && document.activeElement?.tagName !== 'INPUT' && !editSheet.isOpen()) load();
    }, 60000);
</script>
</body>

</html>
