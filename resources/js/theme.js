// Keeps the theme, font and style on <html> across page changes.
//
// The first paint is handled by an inline script in <head> (partials/theme-boot). After that, wire:navigate swaps
// <html>'s attributes for the ones of the page it fetched, which carry none of them (a visitor's choice lives only in
// this browser), and re-runs head scripts only when their text changed. So the choice is remembered here and put back
// the moment something removes or overwrites it: a MutationObserver runs before the browser paints, so nothing flashes.
const root = document.documentElement;
const KEYS = ['theme', 'themePref', 'font', 'dock', 'style'];
const ATTRS = ['data-theme', 'data-theme-pref', 'data-font', 'data-dock', 'data-style'];

let kept = {};

/** Call after changing the theme on purpose, so the new choice is the one kept. */
export function rememberTheme() {
    kept = Object.fromEntries(KEYS.filter((k) => root.dataset[k]).map((k) => [k, root.dataset[k]]));
}

rememberTheme();

new MutationObserver(() => {
    for (const key of KEYS) {
        if (kept[key] && root.dataset[key] !== kept[key]) root.dataset[key] = kept[key];
    }
}).observe(root, { attributes: true, attributeFilter: ATTRS });
