// Plain geometry for the board: no DOM here, so it is easy to reason about.

export const GRID = 24;
export const SNAP = 12;
export const MIN_ZOOM = 0.1;
export const MAX_ZOOM = 4;
export const MIN_SIZE = 24;

export const clamp = (v, lo, hi) => Math.min(hi, Math.max(lo, v));
export const snapTo = (v, step = SNAP) => Math.round(v / step) * step;

const ALPHABET = 'abcdefghijklmnopqrstuvwxyz0123456789';
/** A new element id: 14 letters and digits, fine for the server's [A-Za-z0-9_-]{6,26}. */
export function uid() {
    const bytes = crypto.getRandomValues(new Uint8Array(14));
    return Array.from(bytes, (b) => ALPHABET[b % ALPHABET.length]).join('');
}

export const clone = (v) => JSON.parse(JSON.stringify(v));

/** The box around a list of elements. */
export function union(list) {
    if (!list.length) return null;
    let x0 = Infinity;
    let y0 = Infinity;
    let x1 = -Infinity;
    let y1 = -Infinity;
    for (const e of list) {
        x0 = Math.min(x0, e.x);
        y0 = Math.min(y0, e.y);
        x1 = Math.max(x1, e.x + e.w);
        y1 = Math.max(y1, e.y + e.h);
    }
    return { x: x0, y: y0, w: x1 - x0, h: y1 - y0 };
}

export const intersects = (a, b) => a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
export const contains = (outer, inner) => inner.x >= outer.x && inner.y >= outer.y && inner.x + inner.w <= outer.x + outer.w && inner.y + inner.h <= outer.y + outer.h;
export const hits = (e, x, y, pad = 0) => x >= e.x - pad && x <= e.x + e.w + pad && y >= e.y - pad && y <= e.y + e.h + pad;

// ── Lines and arrows ─────────────────────────────────────────────────────────────────────────

const centre = (e) => ({ x: e.x + e.w / 2, y: e.y + e.h / 2 });

/** Where a ray from the middle of `e` towards `to` leaves its outline (a few pixels clear of it). */
export function boundaryPoint(e, to, gap = 4) {
    const c = centre(e);
    const dx = to.x - c.x;
    const dy = to.y - c.y;
    const len = Math.hypot(dx, dy);
    if (len < 0.001 || e.w < 1 || e.h < 1) return c;

    const hw = e.w / 2;
    const hh = e.h / 2;
    const kind = e.type === 'shape' ? (e.props.kind ?? 'rect') : 'rect';
    let t;
    if (kind === 'ellipse') t = 1 / Math.sqrt((dx / hw) ** 2 + (dy / hh) ** 2);
    else if (kind === 'diamond') t = 1 / (Math.abs(dx) / hw + Math.abs(dy) / hh);
    else t = Math.min(dx === 0 ? Infinity : hw / Math.abs(dx), dy === 0 ? Infinity : hh / Math.abs(dy));

    return { x: c.x + dx * t + (dx / len) * gap, y: c.y + dy * t + (dy / len) * gap };
}

/** The two ends of a line, following the things they are fixed to. @returns {{a: {x:number,y:number}, b: {x:number,y:number}, c: ?{x:number,y:number}}} */
export function resolveLine(el, get) {
    const A = el.props.a ?? { x: el.x, y: el.y };
    const B = el.props.b ?? { x: el.x + el.w, y: el.y + el.h };
    const ta = A.id ? get(A.id) : null;
    const tb = B.id ? get(B.id) : null;
    let a = { x: A.x, y: A.y };
    let b = { x: B.x, y: B.y };
    if (ta && tb) {
        const ca = centre(ta);
        const cb = centre(tb);
        a = boundaryPoint(ta, cb);
        b = boundaryPoint(tb, ca);
    } else if (ta) {
        a = boundaryPoint(ta, b);
    } else if (tb) {
        b = boundaryPoint(tb, a);
    }
    let c = null;
    if (el.props.curve) {
        const mx = (a.x + b.x) / 2;
        const my = (a.y + b.y) / 2;
        const len = Math.hypot(b.x - a.x, b.y - a.y) || 1;
        const bend = Math.min(160, len * 0.28);
        c = { x: mx - ((b.y - a.y) / len) * bend, y: my + ((b.x - a.x) / len) * bend };
    }
    return { a, b, c };
}

/** The box around a line (and its bend). */
export function lineBox({ a, b, c }) {
    const xs = [a.x, b.x, ...(c ? [(a.x + 2 * c.x + b.x) / 4] : [])];
    const ys = [a.y, b.y, ...(c ? [(a.y + 2 * c.y + b.y) / 4] : [])];
    const x = Math.min(...xs);
    const y = Math.min(...ys);
    return { x, y, w: Math.max(...xs) - x, h: Math.max(...ys) - y };
}

/** The line as an SVG path, relative to (ox, oy). */
export function linePath({ a, b, c }, ox, oy) {
    const f = (n) => Math.round(n * 10) / 10;
    const start = `M${f(a.x - ox)} ${f(a.y - oy)}`;
    return c ? `${start}Q${f(c.x - ox)} ${f(c.y - oy)} ${f(b.x - ox)} ${f(b.y - oy)}` : `${start}L${f(b.x - ox)} ${f(b.y - oy)}`;
}

/** The direction a line is heading as it reaches its end (`atEnd`) or leaves its start. */
export function lineDirection({ a, b, c }, atEnd) {
    const [from, to] = atEnd ? [c ?? a, b] : [c ?? b, a];
    const len = Math.hypot(to.x - from.x, to.y - from.y) || 1;
    return { x: (to.x - from.x) / len, y: (to.y - from.y) / len };
}

/** A freehand stroke as a smooth path (points are relative to the element). */
export function penPath(pts) {
    const f = (n) => Math.round(n * 10) / 10;
    if (pts.length < 2) return '';
    if (pts.length === 2) return `M${f(pts[0][0])} ${f(pts[0][1])}L${f(pts[1][0])} ${f(pts[1][1])}`;
    let d = `M${f(pts[0][0])} ${f(pts[0][1])}`;
    for (let i = 1; i < pts.length - 1; i++) {
        const mx = (pts[i][0] + pts[i + 1][0]) / 2;
        const my = (pts[i][1] + pts[i + 1][1]) / 2;
        d += `Q${f(pts[i][0])} ${f(pts[i][1])} ${f(mx)} ${f(my)}`;
    }
    const last = pts[pts.length - 1];
    return `${d}L${f(last[0])} ${f(last[1])}`;
}

/** Thin a stroke to at most `max` points, keeping its shape (drops points closer than `tol`). */
export function simplify(points, tol = 1.2, max = 1200) {
    let out = [points[0]];
    for (let i = 1; i < points.length - 1; i++) {
        const p = out[out.length - 1];
        if (Math.hypot(points[i][0] - p[0], points[i][1] - p[1]) >= tol) out.push(points[i]);
    }
    out.push(points[points.length - 1]);
    while (out.length > max) out = out.filter((_, i) => i % 2 === 0 || i === out.length - 1);
    return out;
}

// ── Colours ──────────────────────────────────────────────────────────────────────────────────

export const COLOR_HEX = {
    yellow: '#ffd84d', orange: '#ff9f43', red: '#ff6b6b', pink: '#ff8ac4', purple: '#b388ff', blue: '#5aa9ff', teal: '#3ed6c4',
    green: '#7bd957', gray: '#aeb4c0', white: '#ffffff', black: '#2a2530',
};
export const COLOR_KEYS = Object.keys(COLOR_HEX);

/** A colour from the palette (or #rrggbb) as CSS, or null for anything else. `ink` makes "black" follow the theme. */
export function css(color, ink = false) {
    if (color === 'none') return 'none';
    if (ink && color === 'black') return 'var(--ink)';
    if (COLOR_HEX[color]) return `var(--bc-${color})`;
    return /^#[0-9a-f]{6}$/i.test(color ?? '') ? color : null;
}

export function hex(color) {
    return COLOR_HEX[color] ?? (/^#[0-9a-f]{6}$/i.test(color ?? '') ? color : null);
}

/** Is a colour dark enough that text on it should be white? */
export function isDark(color) {
    const h = hex(color);
    if (!h) return false;
    const [r, g, b] = [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b < 0.18;
}

export function mixWithWhite(color, amount) {
    const h = hex(color);
    if (!h) return '#ffffff';
    const c = [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
    return `rgb(${c.map((v) => Math.round(v + (255 - v) * amount)).join(',')})`;
}
