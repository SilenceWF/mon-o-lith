// Drawing board items as DOM. One function per kind; everything written to the page is a number, a colour from the
// palette or text set with textContent, so a stored item can never inject markup.

import { css, isDark, lineBox, lineDirection, linePath, penPath, resolveLine } from './geometry.js';

const SVG = 'http://www.w3.org/2000/svg';
const DEFAULT_FS = { sticky: 20, text: 24, shape: 22 };
export const defaultFs = (type) => DEFAULT_FS[type] ?? 20;

const n = (v) => Math.round(v * 10) / 10;

function svgEl(tag, attrs = {}) {
    const el = document.createElementNS(SVG, tag);
    for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, String(v));
    return el;
}

export class Renderer {
    /** @param {HTMLElement} world @param {(id: string) => ?object} get */
    constructor(world, get, i18n) {
        this.world = world;
        this.get = get;
        this.i18n = i18n;
        this.nodes = new Map();
    }

    node(id) {
        return this.nodes.get(id) ?? null;
    }

    remove(id) {
        this.nodes.get(id)?.remove();
        this.nodes.delete(id);
    }

    clear() {
        this.nodes.forEach((node) => node.remove());
        this.nodes.clear();
    }

    /** Draw (or redraw) one item. Never touches the text of the item being edited. */
    paint(el, { editing = false, assetUrl = (f) => f } = {}) {
        let node = this.nodes.get(el.id);
        if (node && node.dataset.type !== el.type) {
            node.remove();
            node = null;
        }
        if (!node) {
            node = document.createElement('div');
            node.className = `bel bel-${el.type}`;
            node.dataset.id = el.id;
            node.dataset.type = el.type;
            node.setAttribute('role', 'group');
            this.world.appendChild(node);
            this.nodes.set(el.id, node);
        }

        const p = el.props;
        node.style.transform = `translate(${n(el.x)}px, ${n(el.y)}px)`;
        node.style.zIndex = el.z;
        node.classList.toggle('is-locked', !!el.locked);
        node.style.width = `${n(el.w)}px`;
        node.style.height = el.type === 'text' ? 'auto' : `${n(el.h)}px`;

        switch (el.type) {
            case 'sticky':
                this.sticky(node, p, editing);
                break;
            case 'text':
                this.text(node, p, editing);
                break;
            case 'shape':
                this.shape(el, node, p, editing);
                break;
            case 'frame':
                this.frame(node, p, editing);
                break;
            case 'image':
                this.image(node, p, assetUrl);
                break;
            case 'line':
                this.line(el, node, p);
                break;
            case 'pen':
                this.pen(node, p);
                break;
        }
        node.setAttribute('aria-label', this.label(el));
        return node;
    }

    /** What a screen reader hears for an item. */
    label(el) {
        const t = this.i18n;
        const kinds = { sticky: t.sticky, text: t.text_item, shape: t.shape_item, line: t.line_item, pen: t.pen_item, frame: t.frame_item, image: t.image_item };
        const text = String(el.props.text ?? el.props.title ?? el.props.alt ?? '').trim().replace(/\s+/g, ' ').slice(0, 80);
        return `${kinds[el.type] ?? el.type}${text ? `: ${text}` : ''}${el.locked ? `, ${t.locked_item}` : ''}`;
    }

    /** Text boxes grow with their text: measure after painting a batch (reading layout once, not per item). */
    measure(list, notify) {
        for (const el of list) {
            if (el.type !== 'text') continue;
            const node = this.nodes.get(el.id);
            if (!node) continue;
            const h = Math.max(24, Math.ceil(node.offsetHeight));
            if (Math.abs(h - el.h) > 0.5) {
                el.h = h;
                notify?.(el);
            }
        }
    }

    txt(node, text, placeholder, editing, fs, extra = {}) {
        let t = node.querySelector(':scope > .txt');
        if (!t) {
            t = document.createElement('div');
            t.className = 'txt';
            node.appendChild(t);
        }
        if (!editing) {
            if (t.textContent !== text) t.textContent = text;
            t.dataset.ph = placeholder;
        }
        t.style.fontSize = `${fs}px`;
        for (const [k, v] of Object.entries(extra)) t.style[k] = v;
        return t;
    }

    sticky(node, p, editing) {
        node.style.setProperty('--c', css(p.color ?? 'yellow') ?? 'var(--bc-yellow)');
        this.txt(node, p.text ?? '', '', editing, p.fs ?? DEFAULT_FS.sticky);
    }

    text(node, p, editing) {
        node.style.setProperty('--tc', css(p.color ?? 'black', true) ?? 'var(--ink)');
        this.txt(node, p.text ?? '', this.i18n.text_item, editing, p.fs ?? DEFAULT_FS.text, {
            fontWeight: p.bold ? '800' : '500', fontStyle: p.italic ? 'italic' : 'normal', textAlign: p.align ?? 'left',
        });
    }

    shape(el, node, p, editing) {
        const fill = p.fill ?? 'white';
        const colour = css(fill) ?? 'var(--bc-white)';
        node.style.setProperty('--c', colour);
        node.classList.toggle('on-dark', fill === 'black' || isDark(fill));
        const align = p.align ?? 'center';
        const w = Math.max(1, el.w);
        const h = Math.max(1, el.h);
        const kind = p.kind ?? 'rect';

        let svg = node.querySelector(':scope > svg');
        if (!svg) {
            svg = svgEl('svg', { 'aria-hidden': 'true' });
            node.prepend(svg);
        }
        svg.setAttribute('width', n(w));
        svg.setAttribute('height', n(h));
        svg.replaceChildren();
        const paint = {
            fill: fill === 'none' ? 'none' : `color-mix(in srgb, ${colour} 80%, white)`,
            stroke: p.stroke ? css(p.stroke, true) : fill === 'none' || fill === 'white' ? 'var(--ink)' : `color-mix(in srgb, ${colour} 72%, black)`,
            'stroke-width': 2.5,
        };
        const inset = 1.5;
        let shape;
        if (kind === 'ellipse') shape = svgEl('ellipse', { cx: n(w / 2), cy: n(h / 2), rx: n(Math.max(0.5, w / 2 - inset)), ry: n(Math.max(0.5, h / 2 - inset)) });
        else if (kind === 'diamond') shape = svgEl('polygon', { points: `${n(w / 2)},${inset} ${n(w - inset)},${n(h / 2)} ${n(w / 2)},${n(h - inset)} ${inset},${n(h / 2)}` });
        else if (kind === 'triangle') shape = svgEl('polygon', { points: `${n(w / 2)},${inset} ${n(w - inset)},${n(h - inset)} ${inset},${n(h - inset)}` });
        else shape = svgEl('rect', { x: inset, y: inset, width: n(Math.max(1, w - 2 * inset)), height: n(Math.max(1, h - 2 * inset)), rx: kind === 'round' ? n(Math.min(w, h) * 0.22) : 4 });
        for (const [k, v] of Object.entries(paint)) shape.setAttribute(k, v);
        svg.appendChild(shape);

        this.txt(node, p.text ?? '', '', editing, p.fs ?? DEFAULT_FS.shape, {
            fontWeight: p.bold ? '800' : '700', justifyContent: align === 'left' ? 'flex-start' : align === 'right' ? 'flex-end' : 'center', textAlign: align,
            padding: kind === 'triangle' ? '32% 18% 4%' : kind === 'diamond' ? '14% 20%' : kind === 'ellipse' ? '10% 14%' : '6% 8%', overflow: 'hidden',
        });
    }

    frame(node, p, editing) {
        node.style.setProperty('--c', css(p.color ?? 'gray') ?? 'var(--bc-gray)');
        let bar = node.querySelector(':scope > .frame-title');
        if (!bar) {
            bar = document.createElement('div');
            bar.className = 'frame-title';
            node.appendChild(bar);
        }
        let t = bar.querySelector('.txt');
        if (!t) {
            t = document.createElement('div');
            t.className = 'txt';
            bar.appendChild(t);
        }
        if (!editing) {
            if (t.textContent !== (p.title ?? '')) t.textContent = p.title ?? '';
            t.dataset.ph = this.i18n.new_frame;
        }
    }

    image(node, p, assetUrl) {
        let img = node.querySelector(':scope > img');
        if (!img) {
            img = document.createElement('img');
            img.draggable = false;
            node.appendChild(img);
        }
        const src = assetUrl(p.file ?? '');
        if (img.getAttribute('src') !== src) img.setAttribute('src', src);
        img.alt = p.alt ?? '';
    }

    line(el, node, p) {
        const geo = resolveLine(el, this.get);
        const box = lineBox(geo);
        el.x = box.x;
        el.y = box.y;
        el.w = box.w;
        el.h = box.h;
        node.style.transform = `translate(${n(el.x)}px, ${n(el.y)}px)`;
        node.style.width = `${n(el.w)}px`;
        node.style.height = `${n(el.h)}px`;

        const colour = css(p.color ?? 'black', true) ?? 'var(--ink)';
        const width = p.width ?? 3;
        const d = linePath(geo, el.x, el.y);
        let svg = node.querySelector(':scope > svg');
        if (!svg) {
            svg = svgEl('svg', { 'aria-hidden': 'true', width: 1, height: 1 });
            node.appendChild(svg);
        }
        svg.replaceChildren(svgEl('path', { class: 'hit', d }));
        const ink = svgEl('path', { class: 'ink', d, stroke: colour, 'stroke-width': width });
        if (p.dash) ink.setAttribute('stroke-dasharray', `${width * 3} ${width * 2.2}`);
        svg.appendChild(ink);

        for (const [end, key] of [[true, 'head'], [false, 'tail']]) {
            const kind = p[key] ?? (end ? 'arrow' : 'none');
            if (kind === 'none') continue;
            const pt = end ? geo.b : geo.a;
            const dir = lineDirection(geo, end);
            const px = pt.x - el.x;
            const py = pt.y - el.y;
            if (kind === 'dot') {
                svg.appendChild(svgEl('circle', { cx: n(px), cy: n(py), r: n(Math.max(4, width * 1.6)), fill: colour }));
            } else {
                const s = Math.max(11, width * 3.6);
                const nx = -dir.y;
                const ny = dir.x;
                const bx = px - dir.x * s;
                const by = py - dir.y * s;
                svg.appendChild(svgEl('path', {
                    d: `M${n(bx + nx * s * 0.5)} ${n(by + ny * s * 0.5)}L${n(px)} ${n(py)}L${n(bx - nx * s * 0.5)} ${n(by - ny * s * 0.5)}`,
                    fill: 'none', stroke: colour, 'stroke-width': Math.max(2, width * 0.9), 'stroke-linecap': 'round', 'stroke-linejoin': 'round',
                }));
            }
        }
    }

    pen(node, p) {
        const d = penPath(p.pts ?? []);
        let svg = node.querySelector(':scope > svg');
        if (!svg) {
            svg = svgEl('svg', { 'aria-hidden': 'true', width: 1, height: 1 });
            node.appendChild(svg);
        }
        const colour = css(p.color ?? 'black', true) ?? 'var(--ink)';
        svg.replaceChildren(svgEl('path', { class: 'hit', d }), svgEl('path', { class: 'ink', d, stroke: colour, 'stroke-width': p.width ?? 4 }));
    }
}
