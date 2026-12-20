// Taking a board out of the Hub: a picture (drawn on a canvas from the data, not a screenshot) or the data itself.

import { COLOR_HEX, hex, isDark, lineBox, mixWithWhite, resolveLine, union } from './geometry.js';

function download(blob, name) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 4000);
}

const slug = (s) => (String(s).normalize('NFKD').replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 60) || 'board').toLowerCase();

export function exportJson(title, elements) {
    const data = {
        format: 'mon-o-lith-board', version: 1, title, exported: new Date().toISOString(),
        elements: elements.map((e) => ({ id: e.id, type: e.type, x: e.x, y: e.y, w: e.w, h: e.h, z: e.z, locked: !!e.locked, props: e.props })),
    };
    download(new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }), `${slug(title)}.json`);
}

function loadImage(url) {
    return new Promise((resolve) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = url;
    });
}

function roundRect(ctx, x, y, w, h, r) {
    const rr = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + rr, y);
    ctx.arcTo(x + w, y, x + w, y + h, rr);
    ctx.arcTo(x + w, y + h, x, y + h, rr);
    ctx.arcTo(x, y + h, x, y, rr);
    ctx.arcTo(x, y, x + w, y, rr);
    ctx.closePath();
}

function wrap(ctx, text, maxWidth) {
    const lines = [];
    for (const para of String(text).split('\n')) {
        let line = '';
        for (const word of para.split(/(\s+)/)) {
            const test = line + word;
            if (line && ctx.measureText(test).width > maxWidth) {
                lines.push(line.trimEnd());
                line = word.trimStart();
                // a single very long word
                while (ctx.measureText(line).width > maxWidth && line.length > 1) {
                    let i = line.length - 1;
                    while (i > 1 && ctx.measureText(line.slice(0, i)).width > maxWidth) i--;
                    lines.push(line.slice(0, i));
                    line = line.slice(i);
                }
            } else {
                line = test;
            }
        }
        lines.push(line.trimEnd());
    }
    return lines;
}

/** @param {{title: string, elements: object[], get: Function, assetUrl: Function, font: string, ink: string, paper: string}} o */
export async function exportPng(o) {
    const els = [...o.elements].sort((a, b) => a.z - b.z);
    const box = union(els.map((e) => (e.type === 'line' ? { ...e, ...lineBox(resolveLine(e, o.get)) } : e)));
    if (!box) return false;
    const pad = 48;
    const scale = Math.min(2, 4096 / Math.max(box.w + 2 * pad, box.h + 2 * pad));
    const canvas = document.createElement('canvas');
    canvas.width = Math.ceil((box.w + 2 * pad) * scale);
    canvas.height = Math.ceil((box.h + 2 * pad) * scale);
    const ctx = canvas.getContext('2d');
    ctx.scale(scale, scale);
    ctx.translate(pad - box.x, pad - box.y);
    ctx.fillStyle = o.paper;
    ctx.fillRect(box.x - pad, box.y - pad, box.w + 2 * pad, box.h + 2 * pad);
    ctx.textBaseline = 'top';

    const images = new Map();
    await Promise.all(els.filter((e) => e.type === 'image').map(async (e) => images.set(e.id, await loadImage(o.assetUrl(e.props.file)))));

    const ink = (c) => (c === 'black' || !hex(c) ? o.ink : hex(c));
    const text = (str, x, y, w, h, { fs, bold, italic, align, color, middle }) => {
        ctx.font = `${italic ? 'italic ' : ''}${bold ? 800 : 600} ${fs}px ${o.font}`;
        ctx.fillStyle = color;
        ctx.textAlign = align;
        const lines = wrap(ctx, str, w);
        const lh = fs * 1.28;
        let ty = middle ? y + Math.max(0, (h - lines.length * lh) / 2) : y;
        const tx = align === 'center' ? x + w / 2 : align === 'right' ? x + w : x;
        for (const line of lines) {
            if (ty + lh > y + h + lh * 0.5 && !middle) break;
            ctx.fillText(line, tx, ty);
            ty += lh;
        }
    };

    for (const e of els) {
        const p = e.props;
        ctx.save();
        ctx.shadowColor = 'transparent';
        if (e.type === 'frame') {
            const c = hex(p.color ?? 'gray') ?? COLOR_HEX.gray;
            roundRect(ctx, e.x, e.y, e.w, e.h, 14);
            ctx.fillStyle = `${c}22`;
            ctx.fill();
            ctx.strokeStyle = `${c}99`;
            ctx.lineWidth = 2;
            ctx.stroke();
            ctx.save();
            roundRect(ctx, e.x, e.y, e.w, 38, 14);
            ctx.clip();
            ctx.fillStyle = `${c}66`;
            ctx.fillRect(e.x, e.y, e.w, 38);
            ctx.restore();
            text(p.title ?? '', e.x + 14, e.y + 9, e.w - 28, 24, { fs: 17, bold: true, align: 'left', color: o.ink });
        } else if (e.type === 'sticky') {
            ctx.shadowColor = 'rgba(0,0,0,.28)';
            ctx.shadowBlur = 14;
            ctx.shadowOffsetY = 6;
            roundRect(ctx, e.x, e.y, e.w, e.h, 8);
            ctx.fillStyle = mixWithWhite(p.color ?? 'yellow', 0.2);
            ctx.fill();
            ctx.shadowColor = 'transparent';
            ctx.save();
            roundRect(ctx, e.x, e.y, e.w, e.h, 8);
            ctx.clip();
            text(p.text ?? '', e.x + 16, e.y + 14, e.w - 32, e.h - 28, { fs: p.fs ?? 20, bold: false, align: 'left', color: '#2a2530' });
            ctx.restore();
        } else if (e.type === 'text') {
            text(p.text ?? '', e.x + 4, e.y + 2, e.w - 8, e.h, { fs: p.fs ?? 24, bold: p.bold, italic: p.italic, align: p.align ?? 'left', color: ink(p.color ?? 'black') });
        } else if (e.type === 'shape') {
            const fill = p.fill ?? 'white';
            const c = hex(fill);
            const kind = p.kind ?? 'rect';
            ctx.beginPath();
            if (kind === 'ellipse') ctx.ellipse(e.x + e.w / 2, e.y + e.h / 2, e.w / 2 - 1.5, e.h / 2 - 1.5, 0, 0, Math.PI * 2);
            else if (kind === 'diamond' || kind === 'triangle') {
                const pts = kind === 'diamond'
                    ? [[e.w / 2, 1.5], [e.w - 1.5, e.h / 2], [e.w / 2, e.h - 1.5], [1.5, e.h / 2]]
                    : [[e.w / 2, 1.5], [e.w - 1.5, e.h - 1.5], [1.5, e.h - 1.5]];
                pts.forEach(([px, py], i) => (i ? ctx.lineTo(e.x + px, e.y + py) : ctx.moveTo(e.x + px, e.y + py)));
                ctx.closePath();
            }
            else roundRect(ctx, e.x + 1.5, e.y + 1.5, e.w - 3, e.h - 3, kind === 'round' ? Math.min(e.w, e.h) * 0.22 : 4);
            if (fill !== 'none' && c) {
                ctx.fillStyle = mixWithWhite(fill, 0.2);
                ctx.fill();
            }
            ctx.strokeStyle = fill === 'none' || fill === 'white' || !c ? o.ink : c;
            ctx.lineWidth = 2.5;
            ctx.stroke();
            text(p.text ?? '', e.x + e.w * 0.1, e.y + e.h * 0.08, e.w * 0.8, e.h * 0.84, {
                fs: p.fs ?? 22, bold: p.bold ?? true, align: p.align ?? 'center', color: isDark(fill) ? '#ffffff' : '#2a2530', middle: true,
            });
        } else if (e.type === 'image') {
            const img = images.get(e.id);
            if (img) {
                roundRect(ctx, e.x, e.y, e.w, e.h, 6);
                ctx.clip();
                ctx.drawImage(img, e.x, e.y, e.w, e.h);
            }
        } else if (e.type === 'pen') {
            const pts = p.pts ?? [];
            if (pts.length) {
                ctx.beginPath();
                ctx.moveTo(e.x + pts[0][0], e.y + pts[0][1]);
                for (let i = 1; i < pts.length - 1; i++) ctx.quadraticCurveTo(e.x + pts[i][0], e.y + pts[i][1], e.x + (pts[i][0] + pts[i + 1][0]) / 2, e.y + (pts[i][1] + pts[i + 1][1]) / 2);
                if (pts.length > 1) ctx.lineTo(e.x + pts.at(-1)[0], e.y + pts.at(-1)[1]);
                ctx.strokeStyle = ink(p.color ?? 'black');
                ctx.lineWidth = p.width ?? 4;
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.stroke();
            }
        } else if (e.type === 'line') {
            const { a, b, c } = resolveLine(e, o.get);
            const colour = ink(p.color ?? 'black');
            const width = p.width ?? 3;
            ctx.strokeStyle = colour;
            ctx.fillStyle = colour;
            ctx.lineWidth = width;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            if (p.dash) ctx.setLineDash([width * 3, width * 2.2]);
            ctx.beginPath();
            ctx.moveTo(a.x, a.y);
            if (c) ctx.quadraticCurveTo(c.x, c.y, b.x, b.y);
            else ctx.lineTo(b.x, b.y);
            ctx.stroke();
            ctx.setLineDash([]);
            for (const [end, key] of [[true, 'head'], [false, 'tail']]) {
                const kind = p[key] ?? (end ? 'arrow' : 'none');
                if (kind === 'none') continue;
                const pt = end ? b : a;
                const from = end ? (c ?? a) : (c ?? b);
                const len = Math.hypot(pt.x - from.x, pt.y - from.y) || 1;
                const d = { x: (pt.x - from.x) / len, y: (pt.y - from.y) / len };
                if (kind === 'dot') {
                    ctx.beginPath();
                    ctx.arc(pt.x, pt.y, Math.max(4, width * 1.6), 0, Math.PI * 2);
                    ctx.fill();
                } else {
                    const s = Math.max(11, width * 3.6);
                    ctx.lineWidth = Math.max(2, width * 0.9);
                    ctx.beginPath();
                    ctx.moveTo(pt.x - d.x * s - d.y * s * 0.5, pt.y - d.y * s + d.x * s * 0.5);
                    ctx.lineTo(pt.x, pt.y);
                    ctx.lineTo(pt.x - d.x * s + d.y * s * 0.5, pt.y - d.y * s - d.x * s * 0.5);
                    ctx.stroke();
                }
            }
        }
        ctx.restore();
    }

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
    if (!blob) return false;
    download(blob, `${slug(o.title)}.png`);
    return true;
}
