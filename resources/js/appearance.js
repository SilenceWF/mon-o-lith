// The stage (#stage) is kept between pages by wire:navigate, so a new background is applied to it in place:
// no reload, no flash. The server (App\Support\Backgrounds) decides what the variables are; the slider
// preview below repeats only the fade formula so dragging feels instant (it is saved when released).
import { rememberTheme } from './theme.js';

const VARS = ['--stage-bg', '--stage-bg-dark', '--stage-img', '--stage-img-dark', '--stage-fade-light', '--stage-fade-dark', '--stage-blur'];

// Same as Backgrounds::fade(): the stronger of what the picture needs and what the person asked for.
const fade = (base, dim) => 1 - (1 - base) * (1 - dim / 100);

const stage = () => document.getElementById('stage');

function apply({ vars = {}, drift = true, base = {}, glass } = {}) {
    if (glass !== undefined) window.hubStage?.glass(glass);
    const el = stage();
    if (!el) return;
    VARS.forEach((name) => el.style.removeProperty(name));
    Object.entries(vars).forEach(([name, value]) => el.style.setProperty(name, value));
    el.dataset.drift = drift ? 'on' : 'off';
    if (base.light !== undefined) el.dataset.fadeLight = base.light;
    if (base.dark !== undefined) el.dataset.fadeDark = base.dark;
}

window.hubStage = {
    apply,
    /** Preview the sliders: { dim?: 0-70, blur?: 0-20 }. */
    adjust({ dim, blur } = {}) {
        const el = stage();
        if (!el) return;
        if (dim !== undefined) {
            el.style.setProperty('--stage-fade-light', String(fade(parseFloat(el.dataset.fadeLight || '0'), dim)));
            // The dark theme always keeps a light veil (see Backgrounds::render()).
            el.style.setProperty('--stage-fade-dark', String(Math.max(0.12, fade(parseFloat(el.dataset.fadeDark || '0'), dim))));
        }
        if (blur !== undefined) el.style.setProperty('--stage-blur', `${blur}px`);
    },
    /** Preview the glass blur (px). It lives on <html>, not on the stage, because every glass pane reads it. */
    glass(px) {
        document.documentElement.style.setProperty('--glass-blur', `${px}px`);
    },
    drift(on) {
        const el = stage();
        if (el) el.dataset.drift = on ? 'on' : 'off';
    },
};

// Livewire\Appearance dispatches this after every change it keeps.
window.addEventListener('stage-changed', (event) => apply(event.detail));

// The style (Liquid Glass, Modern clean, …) is an attribute on <html>; CSS does the rest. Remembered so wire:navigate keeps it.
window.addEventListener('style-changed', (event) => {
    document.documentElement.dataset.style = event.detail.style;
    rememberTheme();
});
