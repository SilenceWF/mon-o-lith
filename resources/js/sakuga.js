// Press effects for the Cartoon style: things you press squash and spring back, and the big ones (primary buttons, launcher
// tiles) pop a drawn impact burst with a comic sound word. Everything here is drawn by this file, with no dependencies.
// It only acts while <html data-style="cartoon"> is set, never when the device asks for reduced motion, and the person can
// switch it off in Appearance (localStorage "hub.fx" = "0").

const PRESSABLE = '.btn, .btn-primary, .btn-dark, .btn-ghost, .btn-danger, .chip, .tile, .card-click, .icon-btn, .dock-link, .tab, button.tool, .style-card, .bswatch, .switch';
const BURSTS = '.btn-primary, .tile, .card-click, [data-fx="burst"]';
const WORDS = ['POW!', 'BAM!', 'ZAP!', 'WHAM!', 'BOOM!', 'POP!', 'BANG!'];
const SVG = 'http://www.w3.org/2000/svg';

const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;

function active() {
    try {
        return document.documentElement.dataset.style === 'cartoon' && localStorage.getItem('hub.fx') !== '0' && !reduced();
    } catch (e) {
        return false;
    }
}

let pressed = null;

/** The press: squash wide and flat, held while the pointer is down. */
function press(el) {
    release(false);
    const hold = el.animate([{ scale: '1 1' }, { scale: '1.06 0.9' }], { duration: 90, easing: 'ease-out', fill: 'forwards' });
    pressed = { el, hold };
}

/** The release: stretch tall, overshoot, settle. */
function release(spring = true) {
    if (!pressed) return;
    const { el, hold } = pressed;
    pressed = null;
    hold.cancel();
    if (spring && el.isConnected) {
        el.animate(
            [{ scale: '0.92 1.14' }, { scale: '1.07 0.94' }, { scale: '0.98 1.03' }, { scale: '1 1' }],
            { duration: 440, easing: 'cubic-bezier(.2,.8,.3,1)' },
        );
    }
}

function layer() {
    let box = document.getElementById('sakuga-fx');
    if (!box) {
        box = document.createElement('div');
        box.id = 'sakuga-fx';
        box.setAttribute('aria-hidden', 'true');
        document.body.appendChild(box);
    }
    return box;
}

/** A spiky comic burst, as an SVG star with ragged rays. */
function burstSvg() {
    const n = 12;
    const pts = [];
    for (let i = 0; i < n * 2; i++) {
        const a = (Math.PI * i) / n;
        const r = i % 2 ? 26 + Math.random() * 8 : 58 + Math.random() * 16;
        pts.push(`${(75 + Math.cos(a) * r).toFixed(1)},${(75 + Math.sin(a) * r).toFixed(1)}`);
    }
    const svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 150 150');
    const star = document.createElementNS(SVG, 'polygon');
    star.setAttribute('points', pts.join(' '));
    star.setAttribute('fill', '#ffd84d');
    star.setAttribute('stroke', 'currentColor');
    star.setAttribute('stroke-width', '5');
    star.setAttribute('stroke-linejoin', 'round');
    svg.appendChild(star);

    return svg;
}

let lastBurst = 0;

function burst(x, y) {
    const now = performance.now();
    if (now - lastBurst < 260) return;
    lastBurst = now;

    const box = layer();
    const b = document.createElement('div');
    b.className = 'burst';
    b.style.left = `${x}px`;
    b.style.top = `${y}px`;
    b.style.rotate = `${Math.round(Math.random() * 30 - 15)}deg`;
    b.appendChild(burstSvg());
    box.appendChild(b);
    b.animate(
        [{ scale: '0.2', opacity: 1 }, { scale: '1.12', opacity: 1, offset: 0.35 }, { scale: '1.35', opacity: 0 }],
        { duration: 560, easing: 'cubic-bezier(.2,.8,.3,1)', fill: 'forwards' },
    );

    const word = document.createElement('div');
    word.className = 'sfx';
    word.textContent = WORDS[Math.floor(Math.random() * WORDS.length)];
    word.style.left = `${Math.min(window.innerWidth - 70, Math.max(70, x + 34))}px`;
    word.style.top = `${Math.max(40, y - 46)}px`;
    const tilt = Math.round(Math.random() * 20 - 10);
    box.appendChild(word);
    word.animate(
        [
            { transform: `rotate(${tilt}deg) scale(0.2)`, opacity: 0 },
            { transform: `rotate(${tilt}deg) scale(1.3)`, opacity: 1, offset: 0.3 },
            { transform: `rotate(${tilt}deg) scale(1)`, opacity: 1, offset: 0.55 },
            { transform: `rotate(${tilt}deg) scale(1) translateY(-10px)`, opacity: 0 },
        ],
        { duration: 760, easing: 'ease-out', fill: 'forwards' },
    );
    setTimeout(() => {
        b.remove();
        word.remove();
    }, 800);
}

export function initSakuga() {
    document.addEventListener('pointerdown', (e) => {
        if (!active() || e.button > 0) return;
        const el = e.target.closest?.(PRESSABLE);
        if (el && !el.disabled) press(el);
    }, true);
    const up = () => release(true);
    document.addEventListener('pointerup', up, true);
    document.addEventListener('pointercancel', () => release(false), true);
    document.addEventListener('click', (e) => {
        if (!active()) return;
        const el = e.target.closest?.(BURSTS);
        if (!el || el.disabled) return;
        const r = el.getBoundingClientRect();
        // a click with a pointer bursts where it landed; the keyboard bursts from the middle of the thing pressed
        e.detail > 0 ? burst(e.clientX, e.clientY) : burst(r.left + r.width / 2, r.top + r.height / 2);
    }, true);
}
