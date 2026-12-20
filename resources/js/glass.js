// The glass engine: what makes a pane look like Apple's Liquid Glass instead of a frosted card.
//
// It is TrueGlass (MIT, https://github.com/kicode01/trueglass): the optics (Snell's law on a squircle bevel, RGB dispersion, a
// painted specular rim) are drawn for every pane, and two engines carry the refraction:
//
//   Chromium   an SVG displacement map used as a backdrop-filter: it bends whatever is really behind the pane, the
//              page's own content included.
//   Others     (Safari, Firefox, phones) a shared WebGL2 stage that draws the background (#stage) bent and softened
//              behind each pane. Content that sits between the background and a pane is only blurred there.
//
// Everything else is CSS (see the Glass section of app.css). Thick floating chrome (top bar, rail, tab bar, menus, the board
// tools) is refracted; ordinary panels and tiles only get the painted rim. This only runs for the glass styles, never when the
// device asks for less transparency, and everything falls back to plain CSS frost when something is missing.
import { attachRefraction, refractsBackdrop } from 'trueglass/core';

const CHROME = '.glass-clear, .glass-strong, .dock-panel, .tabbar, .board-tools, .board-bar, .board-context, .tool-pop';
const PANELS = '.glass, .glass-tint, .tile, .tile-soon, .card, .card-click';
const STYLES = ['glass', 'pastel'];

const root = document.documentElement;
const handles = new Map(); // element -> handle
let queued = false;

const wanted = () => {
    try {
        return STYLES.includes(root.dataset.style ?? 'glass') && !matchMedia('(prefers-reduced-transparency: reduce)').matches;
    } catch (e) {
        return false;
    }
};

function backdrop() {
    // Chromium bends the real backdrop. Elsewhere the background layer is what the WebGL stage draws.
    const stage = document.getElementById('stage');
    if (!stage) return;
    if (refractsBackdrop()) stage.removeAttribute('data-fluid-backdrop');
    else stage.setAttribute('data-fluid-backdrop', '');
}

function attach(el) {
    const lens = el.matches(CHROME);
    if (lens && refractsBackdrop()) el.setAttribute('data-svg-backdrop', '');
    try {
        handles.set(el, attachRefraction(el, false, lens));
    } catch (e) {
        /* a pane that cannot be measured simply stays frosted */
    }
}

function scan() {
    queued = false;
    for (const [el, handle] of handles) {
        if (!el.isConnected || !wanted()) {
            handle.destroy();
            handles.delete(el);
        }
    }
    if (!wanted()) return;
    backdrop();
    document.querySelectorAll(`${CHROME}, ${PANELS}`).forEach((el) => {
        if (!handles.has(el)) attach(el);
    });
}

function schedule() {
    if (!queued) {
        queued = true;
        requestAnimationFrame(scan);
    }
}

// Panes come and go as Livewire renders (a menu opens, a booking sheet appears), so look again when the page changes.
new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
document.addEventListener('livewire:navigated', schedule);
window.addEventListener('style-changed', schedule);
window.addEventListener('themechange', () => handles.forEach((h) => h.repaintRim()));
window.addEventListener('resize', schedule);
schedule();
