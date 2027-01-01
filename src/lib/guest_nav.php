<?php
/**
 * Shared parts of the public guest pages: the guest look (iOS-like, dark), toast, tab bar, icons and
 * the guest identity (device id + name in localStorage) used by the drink API.
 */

/** Stroke icons for the guest pages (fixed markup, no user input). */
const GUEST_ICONS = [
    'camera' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
    'photos' => '<rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-9 9"/>',
    'glass' => '<path d="M7 3h10l-1.2 17H8.2z"/><path d="M7.4 8h9.2"/>',
    'flute' => '<path d="M9 3h6l-.5 7a2.5 2.5 0 0 1-5 0z"/><path d="M12 12.5V20M9 20h6"/>',
    'shot' => '<path d="M7 7h10l-1.5 12h-7z"/><path d="M7.6 11h8.8"/>',
    'gauge' => '<path d="M4 18a8 8 0 1 1 16 0"/><path d="M12 18l4-5"/>',
    'bars' => '<path d="M5 20v-6M12 20V5M19 20v-9"/>',
    'close' => '<path d="M6 6l12 12M18 6L6 18"/>',
    'chevron' => '<path d="M9 5l7 7-7 7"/>',
    'minus' => '<path d="M5 12h14"/>',
    'plus' => '<path d="M12 5v14M5 12h14"/>',
    'warning' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5v.01"/>',
];

function guestIcon(string $name, int $size = 24): string
{
    $paths = GUEST_ICONS[$name] ?? '';
    return '<svg class="g-icon" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" '
        . 'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
}

/** Which glass to draw for a drink without a photo: strong drinks a shot glass, wine and sparkling a flute, the rest a beer glass. */
function drinkIconName(?int $volumeMl, ?float $abv): string
{
    if ($abv !== null && $abv >= 20) {
        return 'shot';
    }
    if (($abv !== null && $abv >= 8) || ($volumeMl !== null && $volumeMl <= 250)) {
        return 'flute';
    }
    return 'glass';
}

function renderGuestCommon(string $eventId): void
{
?>
<style>
    /* Guest look: dark, system font, grouped cards – close to iOS so it feels familiar on a phone. */
    :root {
        --bg: #000;
        --card-bg: #1c1c1e;
        --text: #fff;
        --text-muted: rgba(235, 235, 245, 0.6);
        --primary: #d81e5b;
        --primary-glow: rgba(216, 30, 91, 0.35);
        --success: #30d158;
        --border: #2c2c2e;
        --g-fill: #2c2c2e;
        --g-fill2: #3a3a3c;
        --g-label2: rgba(235, 235, 245, 0.6);
        --g-sep: rgba(84, 84, 88, 0.65);
        --g-tint: #ff6b8e;
        --g-orange: #ff9f0a;
        --g-red: #ff453a;
    }

    body {
        background: var(--bg);
        padding: calc(env(safe-area-inset-top) + 16px) 16px calc(env(safe-area-inset-bottom) + 104px);
        align-items: stretch;
        font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, "Helvetica Neue", Roboto, sans-serif;
        -webkit-font-smoothing: antialiased;
    }

    .container {
        max-width: 560px;
        text-align: left;
    }

    button,
    input,
    select {
        font: inherit;
    }

    .g-icon {
        flex-shrink: 0;
    }

    .g-eyebrow {
        font-size: 0.8125rem;
        font-weight: 600;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--g-label2);
    }

    h1.g-title {
        margin: 2px 0 0;
        font-size: 2.125rem;
        line-height: 1.1;
        font-weight: 700;
        letter-spacing: -0.02em;
        color: #fff;
        text-transform: none;
        overflow-wrap: anywhere;
    }

    .g-lead {
        margin: 6px 0 0;
        font-size: 1.0625rem;
        line-height: 1.35;
        color: var(--g-label2);
    }

    .g-foot {
        font-size: 0.8125rem;
        line-height: 1.35;
        color: var(--g-label2);
    }

    .g-h2 {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: #fff;
    }

    .g-section-label {
        font-size: 0.8125rem;
        font-weight: 600;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--g-label2);
    }

    .g-stack {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .g-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 16px;
        border: 0;
        box-shadow: none;
        margin: 0;
    }

    .g-section {
        margin-top: 22px;
    }

    .press {
        transition: transform 120ms ease-out, opacity 120ms ease-out;
    }

    .press:active {
        transform: scale(0.97);
        opacity: 0.85;
    }

    .g-btn {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
        width: 100%;
        min-height: 56px;
        padding: 0 16px;
        box-sizing: border-box;
        border: 0;
        border-radius: 16px;
        font-size: 1.0625rem;
        font-weight: 600;
        text-decoration: none;
        cursor: pointer;
        color: #fff;
        background: var(--g-fill);
    }

    .g-btn:hover {
        color: #fff;
    }

    .g-btn-primary {
        background: var(--primary);
    }

    .g-btn-tinted {
        min-height: 50px;
        background: rgba(255, 79, 123, 0.16);
        color: var(--g-tint);
    }

    .g-btn-tinted:hover {
        color: var(--g-tint);
    }

    .g-btn:disabled {
        opacity: 0.5;
    }

    .g-btn-text {
        background: none;
        border: 0;
        color: var(--g-tint);
        font-size: 1.0625rem;
        cursor: pointer;
        padding: 10px 4px;
    }

    .g-btn-text.danger {
        color: var(--g-red);
    }

    /* Grouped list (rows separated by hairlines, like iOS settings) */
    .g-list {
        background: var(--card-bg);
        border-radius: 16px;
        overflow: hidden;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .g-list > * + * {
        box-shadow: inset 0 0.5px 0 var(--g-sep);
    }

    .g-row {
        display: flex;
        align-items: center;
        gap: 14px;
        width: 100%;
        min-height: 60px;
        padding: 10px 16px;
        box-sizing: border-box;
        background: none;
        border: 0;
        color: #fff;
        text-align: left;
        text-decoration: none;
        cursor: pointer;
    }

    .g-row:hover {
        color: #fff;
    }

    .g-row .main {
        flex: 1;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 2px;
    }

    .g-row .title {
        font-size: 1.0625rem;
        font-weight: 600;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .g-row .sub {
        font-size: 0.8125rem;
        color: var(--g-label2);
    }

    .g-row .chev {
        color: rgba(235, 235, 245, 0.45);
    }

    .g-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }

    .g-chip {
        min-height: 36px;
        padding: 0 14px;
        border: 0;
        border-radius: 18px;
        background: var(--g-fill);
        color: #fff;
        font-size: 0.9375rem;
        font-weight: 600;
        cursor: pointer;
    }

    .g-chip.on,
    .g-chip.selected {
        background: rgba(48, 209, 88, 0.18);
        color: var(--success);
    }

    .g-chip.selected::before {
        content: "✓ ";
    }

    /* Segmented control */
    .g-seg {
        position: relative;
        display: grid;
        grid-auto-columns: 1fr;
        grid-auto-flow: column;
        gap: 2px;
        padding: 2px;
        border-radius: 10px;
        background: var(--card-bg);
    }

    .g-seg button {
        min-height: 36px;
        border: 0;
        border-radius: 8px;
        background: none;
        color: #fff;
        font-size: 0.9375rem;
        font-weight: 600;
        cursor: pointer;
        position: relative;
        z-index: 1;
        transition: color 200ms ease;
    }

    /* The selection is a pill that glides to the tapped segment (Guest.segment); without JS the button itself is filled. */
    .g-seg button.active {
        background: #636366;
    }

    .g-seg.light button.active {
        background: #fff;
        color: #000;
    }

    .g-seg.has-pill button.active {
        background: none;
    }

    .g-seg-pill {
        position: absolute;
        top: 2px;
        bottom: 2px;
        left: 0;
        border-radius: 8px;
        background: #636366;
        box-shadow: 0 3px 8px rgba(0, 0, 0, 0.25);
        pointer-events: none;
        will-change: transform;
    }

    .g-seg.light .g-seg-pill {
        background: #fff;
    }

    input[type=range].g-range {
        width: 100%;
        height: 32px;
        margin: 2px 0 0;
        accent-color: var(--g-tint);
        background: none;
        border: 0;
        padding: 0;
        cursor: pointer;
    }

    .g-field {
        width: 100%;
        box-sizing: border-box;
        min-height: 44px;
        margin: 0;
        padding: 10px 12px;
        border: 0;
        border-radius: 10px;
        background: var(--g-fill);
        color: #fff;
        font-size: 1.0625rem;
    }

    .g-field:focus {
        outline: 2px solid var(--g-tint);
        outline-offset: 0;
    }

    .g-field.invalid {
        outline: 2px solid var(--g-red);
    }

    /* Stepper: − value + */
    .g-stepper {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 6px;
        border-radius: 14px;
        background: var(--g-fill);
    }

    .g-stepper output {
        font-size: 1.75rem;
        font-weight: 600;
        font-variant-numeric: tabular-nums;
        letter-spacing: -0.01em;
        color: #fff;
    }

    .g-stepper button {
        width: 52px;
        height: 44px;
        border: 0;
        border-radius: 10px;
        background: var(--g-fill2);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        touch-action: manipulation;
    }

    /* Bottom sheet */
    .g-sheet-backdrop {
        position: fixed;
        inset: 0;
        z-index: 1500;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        background: rgba(0, 0, 0, 0.55);
    }

    .g-sheet {
        width: 100%;
        max-width: 560px;
        max-height: 92vh;
        overflow-y: auto;
        box-sizing: border-box;
        padding: 8px 20px calc(env(safe-area-inset-bottom) + 24px);
        border-radius: 28px 28px 0 0;
        background: var(--card-bg);
        box-shadow: 0 -12px 40px rgba(0, 0, 0, 0.5);
        display: flex;
        flex-direction: column;
        gap: 18px;
        text-align: left;
        will-change: transform;
    }

    /* Grip and title are the handle: the sheet follows the finger and can be flicked away (Guest.sheet). */
    .g-sheet-drag {
        display: flex;
        flex-direction: column;
        gap: 18px;
        margin: -8px -20px 0;
        padding: 8px 20px 0;
        touch-action: none;
        cursor: grab;
    }

    .g-sheet-drag:active {
        cursor: grabbing;
    }

    .g-grip {
        width: 36px;
        height: 5px;
        border-radius: 3px;
        background: rgba(235, 235, 245, 0.3);
        align-self: center;
    }

    .g-sheet-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
    }

    .g-sheet-head h2 {
        margin: 0;
        font-size: 1.375rem;
        line-height: 1.2;
        font-weight: 700;
        letter-spacing: -0.01em;
        color: #fff;
    }

    .g-close {
        width: 32px;
        height: 32px;
        flex-shrink: 0;
        border: 0;
        border-radius: 16px;
        background: var(--g-fill);
        color: rgba(235, 235, 245, 0.7);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }

    .g-label-row {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        gap: 12px;
        margin-bottom: 8px;
    }

    .g-label-row output {
        font-size: 1.0625rem;
        font-weight: 600;
        color: #fff;
        font-variant-numeric: tabular-nums;
    }

    .g-banner {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 16px;
        background: rgba(255, 159, 10, 0.14);
        color: #ffd9a0;
        font-size: 0.875rem;
        line-height: 1.35;
    }

    .g-banner .g-icon {
        color: var(--g-orange);
    }

    .g-banner p {
        flex: 1;
        margin: 0;
    }

    .g-banner a {
        flex-shrink: 0;
        padding: 7px 12px;
        border-radius: 17px;
        background: var(--g-orange);
        color: #000;
        font-size: 0.875rem;
        font-weight: 600;
    }

    /* Tab bar */
    .tabbar {
        position: fixed;
        left: 0;
        right: 0;
        bottom: 0;
        z-index: 1000;
        display: grid;
        grid-auto-columns: 1fr;
        grid-auto-flow: column;
        padding: 7px 8px calc(env(safe-area-inset-bottom) + 6px);
        background: rgba(22, 22, 24, 0.72);
        -webkit-backdrop-filter: blur(24px) saturate(180%);
        backdrop-filter: blur(24px) saturate(180%);
        border-top: 0.5px solid rgba(255, 255, 255, 0.12);
    }

    .tabbar a {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 3px;
        min-height: 44px;
        color: var(--g-label2);
        font-size: 0.625rem;
        font-weight: 600;
        text-decoration: none;
    }

    .tabbar a[aria-current="page"] {
        color: var(--g-tint);
    }

    #guest-toast {
        position: fixed;
        left: 50%;
        bottom: calc(env(safe-area-inset-bottom) + 96px);
        transform: translateX(-50%);
        width: max-content;
        max-width: calc(100% - 40px);
        box-sizing: border-box;
        background: rgba(44, 44, 46, 0.92);
        -webkit-backdrop-filter: blur(20px);
        backdrop-filter: blur(20px);
        color: #fff;
        padding: 12px 18px;
        border-radius: 22px;
        z-index: 3000;
        font-size: 0.9375rem;
        font-weight: 600;
        text-align: center;
        box-shadow: 0 8px 30px rgba(0, 0, 0, 0.5);
    }

    #guest-toast.error {
        color: #ff8a80;
    }

    @media (prefers-reduced-motion: reduce) {
        .press,
        .g-seg button {
            transition: none;
        }

        .press:active {
            transform: none;
        }
    }

    @media (prefers-reduced-transparency: reduce), (prefers-contrast: more) {
        .tabbar,
        #guest-toast {
            background: #1c1c1e;
            -webkit-backdrop-filter: none;
            backdrop-filter: none;
        }
    }
</style>

<div id="guest-toast" class="hidden" role="status" aria-live="polite"></div>

<script>
    // iOS Safari only shows :active (the press feedback) when the page listens to touches.
    document.addEventListener('touchstart', () => {}, { passive: true });
    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('.g-seg').forEach((seg) => Guest.segment(seg)));
</script>

<script>
    const Guest = {
        eventId: <?php echo json_encode($eventId); ?>,
        icons: <?php echo json_encode(GUEST_ICONS); ?>,
        /**
         * The device id is the guest's identity. It lives in localStorage with a cookie as backup, because some
         * (in-app) browsers drop one of them; another browser gets the same id via a link code (see linkDevice).
         */
        deviceId() {
            const fromCookie = (document.cookie.match(/(?:^|; )picdrop_device=([A-Za-z0-9_-]{8,64})/) || [])[1];
            let uuid = localStorage.getItem('fotobox_device_uuid') || fromCookie;
            if (!uuid) {
                uuid = 'dev_' + Date.now().toString(36) + Math.random().toString(36).substr(2);
            }
            Guest.setDevice(uuid);
            return uuid;
        },
        setDevice(uuid) {
            localStorage.setItem('fotobox_device_uuid', uuid);
            document.cookie = 'picdrop_device=' + uuid + '; max-age=31536000; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
        },
        /** Continues as the guest who showed the code on their other browser/phone. */
        async linkDevice(code) {
            const res = await Guest.api('link_device', { code });
            Guest.setDevice(res.device_uuid);
            if (res.name) Guest.setName(res.name);
            return res;
        },
        name() {
            return (localStorage.getItem('party_user') || '').trim();
        },
        setName(name) {
            localStorage.setItem('party_user', name);
        },
        /** POST to the drink API; returns the parsed JSON or throws with the server message. */
        async api(action, fields = {}, formData = null) {
            const data = formData || new FormData();
            data.append('device_uuid', Guest.deviceId());
            if (!data.has('name')) data.append('name', Guest.name());
            for (const [key, value] of Object.entries(fields)) {
                if (Array.isArray(value)) value.forEach((v) => data.append(key + '[]', v));
                else data.append(key, value);
            }
            const res = await fetch('drink_api.php?action=' + action + '&event=' + encodeURIComponent(Guest.eventId), {
                method: 'POST',
                body: data
            });
            let body = null;
            try {
                body = await res.json();
            } catch (e) {}
            if (!res.ok || !body) throw new Error((body && body.error) || 'Keine Verbindung – bitte erneut versuchen.');
            return body;
        },
        toast(text, isError = false) {
            const el = document.getElementById('guest-toast');
            el.textContent = text;
            el.className = isError ? 'error' : '';
            clearTimeout(Guest.toastTimer);
            Guest.toastTimer = setTimeout(() => el.classList.add('hidden'), 3500);
        },
        /** SVG icon element from the fixed icon set. */
        icon(name, size = 24) {
            const NS = 'http://www.w3.org/2000/svg';
            const svg = document.createElementNS(NS, 'svg');
            for (const [k, v] of Object.entries({ class: 'g-icon', width: size, height: size, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', 'stroke-width': 2, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) {
                svg.setAttribute(k, v);
            }
            svg.innerHTML = Guest.icons[name] || '';
            return svg;
        },
        /** Same rule as drinkIconName() in PHP. */
        drinkIcon(ml, abv) {
            if (abv !== null && abv >= 20) return 'shot';
            if ((abv !== null && abv >= 8) || (ml !== null && ml <= 250)) return 'flute';
            return 'glass';
        },
        /** Marks the current tab in the tab bar (the pages switch views via the URL hash). */
        setTab(id) {
            document.querySelectorAll('.tabbar a').forEach((a) => {
                if (a.dataset.tab === id) a.setAttribute('aria-current', 'page');
                else a.removeAttribute('aria-current');
            });
        },
        /** Repeats a stepper button while it is held down. */
        holdRepeat(button, fn) {
            let timer = null;
            const stop = () => {
                clearTimeout(timer);
                timer = null;
            };
            const run = (delay) => {
                fn();
                timer = setTimeout(() => run(Math.max(40, delay * 0.8)), delay);
            };
            button.addEventListener('pointerdown', (e) => {
                e.preventDefault();
                run(400);
            });
            ['pointerup', 'pointerleave', 'pointercancel'].forEach((ev) => button.addEventListener(ev, stop));
            // keyboard and assistive tech
            button.addEventListener('click', (e) => {
                if (e.detail === 0) fn();
            });
        },
        reducedMotion() {
            return matchMedia('(prefers-reduced-motion: reduce)').matches;
        },
        /**
         * Spring with Apple's two parameters: damping ratio (1 = no overshoot) and response (seconds,
         * not a duration). It starts from the current value and velocity, so a new target or a grab
         * mid-flight never jumps. Returns a handle with stop().
         */
        spring({ from, to, velocity = 0, damping = 1, response = 0.35, onUpdate, onDone }) {
            const k = (2 * Math.PI / response) ** 2;
            const c = 4 * Math.PI * damping / response;
            let x = from, v = velocity, last = null, raf = 0;
            const step = (now) => {
                const dt = last === null ? 1 / 60 : Math.min(0.064, (now - last) / 1000);
                last = now;
                const n = Math.ceil(dt / 0.004);
                for (let i = 0; i < n; i++) {
                    v += (-k * (x - to) - c * v) * (dt / n);
                    x += v * (dt / n);
                }
                if (Math.abs(v) < 4 && Math.abs(x - to) < 0.4) {
                    onUpdate(to, 0);
                    if (onDone) onDone();
                    return;
                }
                onUpdate(x, v);
                raf = requestAnimationFrame(step);
            };
            raf = requestAnimationFrame(step);
            return { stop: () => cancelAnimationFrame(raf) };
        },
        /** Where a flick would come to rest (Apple's deceleration projection), in px from the release point. */
        project(velocity, rate = 0.998) {
            return (velocity / 1000) * rate / (1 - rate);
        },
        /** Progressive resistance past a boundary instead of a hard stop. */
        rubberband(overshoot, dimension, constant = 0.55) {
            return (overshoot * dimension * constant) / (dimension + constant * Math.abs(overshoot));
        },
        /** Short vibration for meaningful moments (Android; iOS Safari has no vibration API). */
        haptic() {
            if (navigator.vibrate) navigator.vibrate(12);
        },
        /**
         * Bottom sheet that slides up from the bottom and goes back the same way. The handle (.g-sheet-drag)
         * tracks the finger 1:1; on release the velocity is projected: far enough down closes it, otherwise it
         * springs back, carrying the finger's speed. It can be grabbed again while it is still moving.
         */
        sheet(backdrop) {
            if (backdrop._sheet) return backdrop._sheet;
            const panel = backdrop.querySelector('.g-sheet');
            const handle = panel.querySelector('.g-sheet-drag');
            let y = 0, anim = null, onClosed = null, open = false;
            const height = () => panel.offsetHeight || 1;
            const apply = (val) => {
                y = val;
                panel.style.transform = `translateY(${val}px)`;
                const p = Math.min(1, Math.max(0, 1 - val / height()));
                backdrop.style.backgroundColor = `rgba(0, 0, 0, ${(0.55 * p).toFixed(3)})`;
            };
            const stop = () => {
                if (anim) anim.stop();
                anim = null;
            };
            const finishClose = () => {
                backdrop.classList.add('hidden');
                panel.style.transform = '';
                panel.style.opacity = '';
                document.body.style.overflow = '';
                if (onClosed) onClosed();
            };
            const settle = (velocity = 0) => {
                stop();
                // a flick back up may overshoot a little; a plain release settles without bounce
                anim = Guest.spring({ from: y, to: 0, velocity, damping: Math.abs(velocity) > 300 ? 0.8 : 1, response: 0.3, onUpdate: apply });
            };
            const ctl = {
                open(closedCallback = null) {
                    onClosed = closedCallback;
                    const wasOpen = open;
                    open = true;
                    backdrop.style.pointerEvents = '';
                    backdrop.classList.remove('hidden');
                    document.body.style.overflow = 'hidden';
                    if (Guest.reducedMotion()) {
                        stop();
                        apply(0);
                        panel.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 200 });
                        return;
                    }
                    if (!wasOpen && !anim) apply(height());
                    settle();
                },
                close(velocity = 0) {
                    if (!open) return;
                    open = false;
                    // taps during the slide-out reach the page underneath
                    backdrop.style.pointerEvents = 'none';
                    stop();
                    if (Guest.reducedMotion()) {
                        panel.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 200 }).onfinish = finishClose;
                        return;
                    }
                    anim = Guest.spring({ from: y, to: height(), velocity: Math.max(0, velocity), damping: 1, response: 0.3, onUpdate: apply, onDone: finishClose });
                },
                isOpen: () => open
            };

            backdrop.addEventListener('click', (e) => {
                if (e.target === backdrop) ctl.close();
            });
            backdrop.addEventListener('keydown', (e) => {
                if (e.key === 'Escape') ctl.close();
            });
            if (handle) {
                handle.addEventListener('pointerdown', (e) => {
                    if (e.button > 0 || e.target.closest('button, input, select, a')) return;
                    stop();
                    const startY = e.clientY, startVal = y, h = height();
                    let history = [{ t: e.timeStamp, y }];
                    handle.setPointerCapture(e.pointerId);
                    const move = (ev) => {
                        let val = startVal + ev.clientY - startY;
                        if (val < 0) val = -Guest.rubberband(-val, h);
                        apply(val);
                        history.push({ t: ev.timeStamp, y: val });
                        history = history.filter((p) => ev.timeStamp - p.t < 100);
                    };
                    const up = (ev) => {
                        handle.removeEventListener('pointermove', move);
                        handle.removeEventListener('pointerup', up);
                        handle.removeEventListener('pointercancel', up);
                        // velocity of the last 100 ms: a finger that stopped before lifting carries none
                        const recent = history.filter((p) => ev.timeStamp - p.t < 100);
                        const a = recent[0], b = recent[recent.length - 1];
                        const velocity = a && b && b.t > a.t ? (b.y - a.y) / ((b.t - a.t) / 1000) : 0;
                        if (y + Guest.project(velocity) > h * 0.5) ctl.close(velocity);
                        else settle(velocity);
                    };
                    handle.addEventListener('pointermove', move);
                    handle.addEventListener('pointerup', up);
                    handle.addEventListener('pointercancel', up);
                });
            }
            backdrop._sheet = ctl;
            return ctl;
        },
        /** Segmented control whose selection pill glides to the active button (class "active"). */
        segment(seg) {
            const pill = document.createElement('span');
            pill.className = 'g-seg-pill';
            seg.prepend(pill);
            seg.classList.add('has-pill');
            let x = null, w = null, ax = null, aw = null;
            const draw = () => {
                pill.style.width = w + 'px';
                pill.style.transform = `translateX(${x}px)`;
            };
            const sync = (instant) => {
                const b = seg.querySelector('button.active');
                if (!b || !b.offsetWidth) {
                    pill.style.opacity = b ? '' : '0';
                    return;
                }
                pill.style.opacity = '';
                const tx = b.offsetLeft, tw = b.offsetWidth;
                if (instant || x === null || Guest.reducedMotion()) {
                    if (ax) ax.stop();
                    if (aw) aw.stop();
                    x = tx;
                    w = tw;
                    draw();
                    return;
                }
                if (ax) ax.stop();
                if (aw) aw.stop();
                // X and width move on their own springs, each from where it is now
                ax = Guest.spring({ from: x, to: tx, response: 0.32, onUpdate: (v) => { x = v; draw(); } });
                aw = Guest.spring({ from: w, to: tw, response: 0.32, onUpdate: (v) => { w = v; draw(); } });
            };
            new MutationObserver(() => sync(false)).observe(seg, { subtree: true, attributes: true, attributeFilter: ['class'] });
            new ResizeObserver(() => sync(true)).observe(seg);
            sync(true);
        },
        formatBac(value) {
            return (value || 0).toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ‰';
        },
        formatTime(unix) {
            return new Date(unix * 1000).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
        }
    };
</script>
<?php
}

/** Tab bar at the bottom of the guest pages. Only shown when the drink mode is on – with photos alone there is nothing to switch to. */
function renderGuestTabs(string $eventId, bool $showBar, bool $showPegel): void
{
    if (!$showBar) {
        return;
    }
    $q = 'event=' . urlencode($eventId);
    $tabs = [['foto', "index.php?$q#foto", 'camera', 'Fotos'], ['drink', "index.php?$q#drink", 'glass', 'Trinken']];
    if ($showPegel) {
        $tabs[] = ['pegel', "pegel.php?$q#pegel", 'gauge', 'Pegel'];
        $tabs[] = ['rangliste', "pegel.php?$q#rangliste", 'bars', 'Rangliste'];
    }
    echo '<nav class="tabbar" aria-label="Bereiche">';
    foreach ($tabs as [$id, $href, $icon, $label]) {
        echo '<a href="' . e($href) . '" data-tab="' . e($id) . '">' . guestIcon($icon, 26) . e($label) . '</a>';
    }
    echo '</nav>';
}
