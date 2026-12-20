// The board canvas: what is on it, how it is moved around, selected, drawn, edited, copied and saved.
//
// The page gives us a viewport (what you see), a "world" inside it that we move and scale, and an overlay in screen pixels
// for the selection, its handles and other people's pointers. Items live in `els` (id -> item) and are drawn by Renderer.
// The buttons and menus around the canvas belong to Alpine (`host`); this class tells it what it needs to show.

import {
    GRID, MAX_ZOOM, MIN_SIZE, MIN_ZOOM, SNAP, boundaryPoint, clamp, clone, contains, hits, intersects, resolveLine, simplify, snapTo, uid, union,
} from './geometry.js';
import { Renderer, defaultFs } from './render.js';
import { Social } from './social.js';
import { Sync } from './sync.js';
import { exportJson, exportPng } from './exporter.js';

const FONT_STEPS = [12, 14, 16, 18, 20, 24, 28, 32, 40, 48, 64, 80, 96];
const WIDTH_STEPS = [1, 2, 3, 4, 6, 8, 12, 16];
const SURFACES = ['dots', 'grid', 'lines', 'plain'];
const COLOR_PROP = { sticky: 'color', text: 'color', shape: 'fill', line: 'color', pen: 'color', frame: 'color' };
const COLOR_DEFAULT = { sticky: 'yellow', text: 'black', shape: 'white', line: 'black', pen: 'black', frame: 'gray' };
const PROPS_BY_TYPE = {
    kind: ['shape'], head: ['line'], tail: ['line'], curve: ['line'], dash: ['line'], width: ['line', 'pen'], fs: ['sticky', 'text', 'shape'],
    bold: ['text', 'shape'], italic: ['text'], align: ['text', 'shape'],
};
const LOCK_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M17 8V7a5 5 0 0 0-10 0v1H5v13h14V8h-2zM9 7a3 3 0 0 1 6 0v1H9V7zm4 10.7V19h-2v-1.3a2 2 0 1 1 2 0z"/></svg>';
const CURSOR_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 2l16 9-7 2-3 7z"/></svg>';

const ls = {
    get(k, d = null) {
        try {
            return localStorage.getItem(`hub.board.${k}`) ?? d;
        } catch (e) {
            return d;
        }
    },
    set(k, v) {
        try {
            localStorage.setItem(`hub.board.${k}`, v);
        } catch (e) {
            /* private mode */
        }
    },
};

const round = (v) => Math.round(v * 100) / 100;

export class Board {
    constructor(host, cfg, elements, refs) {
        this.host = host;
        this.cfg = cfg;
        this.t = cfg.i18n;
        this.stage = refs.stage;
        this.viewport = refs.viewport;
        this.world = refs.world;
        this.overlay = refs.overlay;
        this.minimapCanvas = refs.minimap;
        this.fileInput = refs.file;

        this.els = new Map();
        this.renderer = new Renderer(this.world, (id) => this.els.get(id), this.t);
        this.sel = new Set();
        this.view = { x: 0, y: 0, k: 1 };
        this.tool = 'select';
        this.shapeKind = 'rect';
        this.canEdit = cfg.canEdit && !cfg.archived;
        this.snapOn = ls.get('snap', '1') === '1';
        this.surface = SURFACES.includes(ls.get('surface')) ? ls.get('surface') : cfg.surface;
        this.showMinimap = ls.get('minimap', '0') === '1';
        this.undoStack = [];
        this.redoStack = [];
        this.pointers = new Map();
        this.drag = null;
        this.editing = null;
        this.space = false;
        this.inside = false;
        this.pointerWorld = null;
        this.people = [];
        this.cursors = new Map();
        this.last = { sticky: 'yellow', shape: 'white', frame: 'gray' };
        this.pasteCount = 0;
        this.nudge = null;
        this.raf = { mini: 0, layout: 0, save: 0 };
        this.cleanups = [];

        for (const raw of elements) this.els.set(raw.id, this.normalize(raw));

        this.selLayer = this.make('div', 'sel-layer');
        this.hintLayer = this.make('div', 'hint-layer');
        this.cursorLayer = this.make('div', 'cursor-layer');
        this.overlay.append(this.hintLayer, this.selLayer, this.cursorLayer);

        this.sync = new Sync(cfg, {
            apply: (d) => this.applyRemote(d),
            status: (s) => this.setStatus(s),
            people: (p) => this.setPeople(p),
            pointer: () => this.pointerWorld,
            lost: () => this.ui({ lost: true }),
            readonly: () => this.setCanEdit(false),
            rejected: () => this.ui({ announce: this.t.limit }),
        });
        this.social = new Social(this, cfg, refs.social);
    }

    make(tag, cls) {
        const el = document.createElement(tag);
        el.className = cls;
        return el;
    }

    ui(patch) {
        Object.assign(this.host, patch);
    }

    // ── Start and stop ──────────────────────────────────────────────────────────────────────

    start() {
        const all = [...this.els.values()];
        all.forEach((el) => this.paint(el));
        this.renderer.measure(all);
        all.forEach((el) => el.type === 'line' && this.paint(el));

        const saved = ls.get(`view.${this.cfg.id}`);
        let restored = false;
        if (saved) {
            try {
                const v = JSON.parse(saved);
                if ([v.x, v.y, v.k].every(Number.isFinite)) {
                    this.view = { x: v.x, y: v.y, k: clamp(v.k, MIN_ZOOM, MAX_ZOOM) };
                    restored = true;
                }
            } catch (e) {
                /* ignore */
            }
        }
        if (!restored) this.fit(all, 1);
        this.applyView();

        this.ui({
            tool: 'select', canEdit: this.canEdit, snap: this.snapOn, minimap: this.showMinimap, surface: this.surface,
            empty: this.els.size === 0, people: [], canUndo: false, canRedo: false, sel: null,
        });
        this.setStatus(this.canEdit ? 'saved' : this.cfg.archived ? 'archived' : 'readonly');
        this.bind();
        this.sync.start();
        this.social.start();
    }

    destroy() {
        this.cleanups.forEach((fn) => fn());
        this.social.destroy();
        this.sync.stop();
        this.persistView();
        cancelAnimationFrame(this.raf.mini);
        cancelAnimationFrame(this.raf.layout);
        if (document.fullscreenElement === this.stage) document.exitFullscreen?.();
    }

    on(target, type, fn, opts) {
        target.addEventListener(type, fn, opts);
        this.cleanups.push(() => target.removeEventListener(type, fn, opts));
    }

    bind() {
        const v = this.viewport;
        this.on(v, 'pointerdown', (e) => this.onPointerDown(e));
        this.on(v, 'pointermove', (e) => this.onPointerMove(e));
        this.on(v, 'pointerup', (e) => this.onPointerUp(e));
        this.on(v, 'pointercancel', (e) => this.onPointerUp(e, true));
        this.on(v, 'pointerenter', () => (this.inside = true));
        this.on(v, 'pointerleave', () => {
            this.inside = false;
            this.pointerWorld = null;
            this.social.stopPointing();
        });
        this.on(v, 'wheel', (e) => this.onWheel(e), { passive: false });
        this.on(v, 'dblclick', (e) => this.onDoubleClick(e));
        this.on(v, 'contextmenu', (e) => e.preventDefault());
        this.on(v, 'dragover', (e) => this.canEdit && e.dataTransfer?.types?.includes('Files') && e.preventDefault());
        this.on(v, 'drop', (e) => this.onDrop(e));
        this.on(document, 'keydown', (e) => this.onKeyDown(e));
        this.on(document, 'keyup', (e) => this.onKeyUp(e));
        this.on(document, 'copy', (e) => this.onCopy(e, false));
        this.on(document, 'cut', (e) => this.onCopy(e, true));
        this.on(document, 'paste', (e) => this.onPaste(e));
        this.on(window, 'blur', () => (this.space = false));
        this.on(document, 'fullscreenchange', () => {
            this.ui({ fullscreen: document.fullscreenElement === this.stage || this.focusMode });
            this.layout();
        });
        this.ro = new ResizeObserver(() => {
            this.layout();
            this.drawMinimap();
        });
        this.ro.observe(this.viewport);
        this.cleanups.push(() => this.ro.disconnect());
        if (this.minimapCanvas) {
            this.on(this.minimapCanvas, 'pointerdown', (e) => this.onMinimap(e));
            this.on(this.minimapCanvas, 'pointermove', (e) => e.buttons === 1 && this.onMinimap(e));
        }
    }

    // ── Items ───────────────────────────────────────────────────────────────────────────────

    normalize(raw) {
        const props = raw.props && !Array.isArray(raw.props) ? clone(raw.props) : {};
        return {
            id: raw.id, type: raw.type, x: +raw.x || 0, y: +raw.y || 0, w: +raw.w || 0, h: +raw.h || 0, z: Math.trunc(+raw.z || 0), locked: !!raw.locked, props,
        };
    }

    assetUrl = (file) => this.cfg.urls.image.replace('FILE', file);

    paint(el) {
        this.renderer.paint(el, { editing: this.editing?.id === el.id, assetUrl: this.assetUrl });
    }

    /** Draw an item again, and the arrows that are fixed to it. */
    repaint(id, measure = true) {
        const el = this.els.get(id);
        if (!el) return;
        this.paint(el);
        if (measure) this.renderer.measure([el]);
        this.refreshLinks(id);
    }

    refreshLinks(id) {
        for (const el of this.els.values()) {
            if (el.type === 'line' && (el.props.a?.id === id || el.props.b?.id === id)) this.paint(el);
        }
    }

    opOf(el) {
        return { id: el.id, type: el.type, x: round(el.x), y: round(el.y), w: round(el.w), h: round(el.h), z: el.z, locked: el.locked, props: el.props };
    }

    /** Remember that an item changed, so it is saved. */
    touch(id) {
        const el = this.els.get(id);
        if (el && this.canEdit) this.sync.queue(this.opOf(el));
        this.ui({ empty: this.els.size === 0 });
        this.drawMinimap();
    }

    topZ() {
        let z = 0;
        for (const e of this.els.values()) if (e.type !== 'frame') z = Math.max(z, e.z);
        return z + 1;
    }

    bottomZ() {
        let z = 0;
        for (const e of this.els.values()) z = Math.min(z, e.z);
        return z - 1;
    }

    add(partial) {
        const el = this.normalize({ id: uid(), z: partial.type === 'frame' ? this.bottomZ() : this.topZ(), ...partial });
        this.els.set(el.id, el);
        this.paint(el);
        this.renderer.measure([el]);
        this.touch(el.id);

        return el;
    }

    /** Take an item away (and let arrows that were fixed to it keep where they were). */
    drop(id, queue = true) {
        const el = this.els.get(id);
        if (!el) return;
        for (const line of this.els.values()) {
            if (line.type !== 'line') continue;
            for (const end of ['a', 'b']) {
                if (line.props[end]?.id !== id) continue;
                const r = resolveLine(line, (i) => this.els.get(i));
                line.props[end] = { x: round(r[end].x), y: round(r[end].y) };
                this.paint(line);
                if (queue) this.touch(line.id);
            }
        }
        this.els.delete(id);
        this.renderer.remove(id);
        this.sel.delete(id);
        if (queue && this.canEdit) this.sync.queue({ id, del: true });
        this.ui({ empty: this.els.size === 0 });
    }

    // ── History ─────────────────────────────────────────────────────────────────────────────

    snap(id) {
        const el = this.els.get(id);
        return el ? clone({ id: el.id, type: el.type, x: el.x, y: el.y, w: el.w, h: el.h, z: el.z, locked: el.locked, props: el.props }) : null;
    }

    snaps(ids) {
        return new Map([...ids].map((id) => [id, this.snap(id)]));
    }

    commit(before, ids = [...before.keys()]) {
        const after = this.snaps(ids);
        const key = (m) => JSON.stringify([...m]);
        if (key(before) === key(after)) return false;
        this.undoStack.push({ b: before, a: after });
        if (this.undoStack.length > 200) this.undoStack.shift();
        this.redoStack = [];
        this.historyUi();

        return true;
    }

    applySnaps(map) {
        for (const [id, s] of map) {
            if (!s) {
                this.drop(id);
                continue;
            }
            this.els.set(id, this.normalize(s));
            this.paint(this.els.get(id));
            this.touch(id);
        }
        const list = [...map.keys()].map((id) => this.els.get(id)).filter(Boolean);
        this.renderer.measure(list);
        [...map.keys()].forEach((id) => this.refreshLinks(id));
        for (const id of [...this.sel]) if (!this.els.has(id)) this.sel.delete(id);
        this.afterChange();
    }

    undo() {
        const h = this.undoStack.pop();
        if (!h || !this.canEdit) return;
        this.endEdit();
        this.applySnaps(h.b);
        this.select([...h.b.keys()].filter((id) => this.els.has(id)), false);
        this.redoStack.push(h);
        this.historyUi();
    }

    redo() {
        const h = this.redoStack.pop();
        if (!h || !this.canEdit) return;
        this.endEdit();
        this.applySnaps(h.a);
        this.select([...h.a.keys()].filter((id) => this.els.has(id)), false);
        this.undoStack.push(h);
        this.historyUi();
    }

    historyUi() {
        this.ui({ canUndo: this.undoStack.length > 0, canRedo: this.redoStack.length > 0 });
    }

    afterChange() {
        this.emitSelection();
        this.layout();
        this.drawMinimap();
    }

    /** Change some items and remember it as one step. */
    mutate(ids, fn, { redraw = true } = {}) {
        if (!this.canEdit) return;
        const list = [...ids].filter((id) => this.els.has(id));
        if (!list.length) return;
        const before = this.snaps(list);
        list.forEach((id) => fn(this.els.get(id)));
        if (redraw) list.forEach((id) => this.repaint(id));
        list.forEach((id) => this.touch(id));
        this.commit(before, list);
        this.afterChange();
    }

    // ── View ────────────────────────────────────────────────────────────────────────────────

    rect() {
        return this.viewport.getBoundingClientRect();
    }

    toWorld(cx, cy) {
        const r = this.rect();
        return { x: (cx - r.left - this.view.x) / this.view.k, y: (cy - r.top - this.view.y) / this.view.k };
    }

    toScreen(x, y) {
        return { x: x * this.view.k + this.view.x, y: y * this.view.k + this.view.y };
    }

    applyView() {
        const { x, y, k } = this.view;
        this.world.style.transform = `translate(${x}px, ${y}px) scale(${k})`;
        this.world.style.setProperty('--hit', `${Math.max(14, 18 / k)}px`);
        let step = GRID * k;
        while (step < 12) step *= 2;
        const off = this.surface === 'dots' ? step / 2 : 0;
        this.viewport.style.setProperty('--gs', `${step}px`);
        this.viewport.style.setProperty('--gx', `${(((x - off) % step) + step) % step}px`);
        this.viewport.style.setProperty('--gy', `${(((y - off) % step) + step) % step}px`);
        this.ui({ zoomPct: Math.round(k * 100) });
        this.layout();
        this.drawMinimap();
        clearTimeout(this.raf.save);
        this.raf.save = setTimeout(() => this.persistView(), 600);
    }

    persistView() {
        ls.set(`view.${this.cfg.id}`, JSON.stringify({ x: round(this.view.x), y: round(this.view.y), k: round(this.view.k) }));
    }

    zoomAt(factor, cx, cy) {
        const k = clamp(this.view.k * factor, MIN_ZOOM, MAX_ZOOM);
        const f = k / this.view.k;
        this.view = { x: cx - (cx - this.view.x) * f, y: cy - (cy - this.view.y) * f, k };
        this.applyView();
    }

    zoomBy(factor) {
        const r = this.rect();
        this.zoomAt(factor, r.width / 2, r.height / 2);
    }

    zoom100() {
        const r = this.rect();
        this.zoomAt(1 / this.view.k, r.width / 2, r.height / 2);
    }

    fit(list = [...this.els.values()], maxZoom = 1) {
        const r = this.rect();
        const box = union(list);
        if (!box || r.width < 10) {
            this.view = { x: r.width / 2 || 400, y: r.height / 2 || 250, k: 1 };
            return;
        }
        const pad = Math.min(90, Math.min(r.width, r.height) * 0.12);
        const k = clamp(Math.min((r.width - 2 * pad) / Math.max(box.w, 1), (r.height - 2 * pad) / Math.max(box.h, 1)), MIN_ZOOM, maxZoom);
        this.view = { k, x: r.width / 2 - (box.x + box.w / 2) * k, y: r.height / 2 - (box.y + box.h / 2) * k };
    }

    zoomFit() {
        this.fit();
        this.applyView();
    }

    zoomSelection() {
        const list = this.selected();
        if (!list.length) return;
        this.fit(list, 2);
        this.applyView();
    }

    centreOn(x, y) {
        const r = this.rect();
        this.view.x = r.width / 2 - x * this.view.k;
        this.view.y = r.height / 2 - y * this.view.k;
        this.applyView();
    }

    viewCentre() {
        const r = this.rect();
        return this.toWorld(r.left + r.width / 2, r.top + r.height / 2);
    }

    // ── Pointer ─────────────────────────────────────────────────────────────────────────────

    onWheel(e) {
        e.preventDefault();
        const r = this.rect();
        const cx = e.clientX - r.left;
        const cy = e.clientY - r.top;
        const line = e.deltaMode === 1 ? 16 : 1;
        const mouseWheel = e.deltaMode === 1 || (e.deltaX === 0 && Math.abs(e.deltaY) >= 50 && Number.isInteger(e.deltaY));
        if (e.ctrlKey || e.metaKey) {
            this.zoomAt(Math.exp((-e.deltaY * line) / 120 / 1.6), cx, cy); // pinch on a trackpad
        } else if (e.shiftKey) {
            this.view.x -= (e.deltaX || e.deltaY) * line;
            this.applyView();
        } else if (mouseWheel) {
            this.zoomAt(e.deltaY < 0 ? 1.12 : 1 / 1.12, cx, cy);
        } else {
            this.view.x -= e.deltaX * line; // two fingers on a trackpad
            this.view.y -= e.deltaY * line;
            this.applyView();
        }
    }

    onPointerDown(e) {
        // Pins, vote chips and the comment box handle their own clicks.
        if (e.target.closest?.('.board-social .bpin, .board-social .vchip, .board-social .bpop')) return;
        if (e.pointerType === 'mouse' && e.button > 1) return;
        this.viewport.focus({ preventScroll: true });
        if (this.editing && !e.target.closest('.txt.is-editing')) this.endEdit();
        this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });

        if (this.pointers.size === 2) {
            this.cancelDrag();
            const [a, b] = [...this.pointers.values()];
            this.drag = { type: 'pinch', d0: Math.hypot(a.x - b.x, a.y - b.y) || 1, view0: { ...this.view }, mid0: { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 } };
            return;
        }
        if (this.pointers.size > 2 || this.drag) return;

        const w = this.toWorld(e.clientX, e.clientY);
        this.pointerWorld = w;
        const wantsPan = (e.pointerType === 'mouse' && e.button === 1) || this.tool === 'hand' || this.space;
        if (wantsPan) {
            e.preventDefault();
            this.viewport.setPointerCapture(e.pointerId);
            this.drag = { type: 'pan', sx: e.clientX, sy: e.clientY, view0: { ...this.view } };
            this.ui({ panning: true });
            return;
        }
        // Comments and the laser pointer are for everybody who can see the board, not only for those who may edit it.
        if (this.tool === 'comment') {
            e.preventDefault();
            this.social.place(w);
            return;
        }
        if (this.tool === 'laser') {
            this.viewport.setPointerCapture(e.pointerId);
            this.social.point(w);
            return;
        }
        this.viewport.setPointerCapture(e.pointerId);

        const handle = e.target.closest?.('.hdl');
        if (handle && this.canEdit) return this.pressHandle(handle, e, w);

        if (this.tool === 'select' || !this.canEdit) return this.pressSelect(e, w);
        if (['sticky', 'text', 'shape', 'frame'].includes(this.tool)) {
            this.drag = { type: 'create', tool: this.tool, start: w, sx: e.clientX, sy: e.clientY, el: null };
        } else if (this.tool === 'arrow' || this.tool === 'line') {
            const target = this.linkTarget(w);
            this.drag = { type: 'line', tool: this.tool, a: target ? { ...this.edgePoint(target, w), id: target.id } : { x: this.snapV(w.x, e), y: this.snapV(w.y, e) }, el: null, sx: e.clientX, sy: e.clientY };
        } else if (this.tool === 'pen') {
            this.drag = { type: 'pen', abs: [[w.x, w.y]], el: null };
        }
        return undefined;
    }

    pressSelect(e, w) {
        const node = e.target.closest?.('.bel');
        const id = node?.dataset.id;
        if (!id || !this.els.has(id)) {
            if (!e.shiftKey && this.sel.size) this.select([]);
            this.drag = { type: 'marquee', start: w, base: e.shiftKey ? new Set(this.sel) : new Set(), box: null };
            return;
        }
        const was = this.sel.has(id);
        let release = null;
        if (e.shiftKey) {
            if (was) release = 'toggle';
            else this.select([...this.sel, id]);
        } else if (!was) {
            this.select([id]);
        } else if (this.sel.size > 1) {
            release = 'reduce';
        }
        if (!this.canEdit) return;
        this.beginMove(w, id, release, e);
    }

    beginMove(w, primary, release, e) {
        const items = new Map();
        const selected = [...this.sel].map((i) => this.els.get(i)).filter((x) => x && !x.locked);
        for (const el of selected) items.set(el.id, el);
        for (const frame of selected.filter((x) => x.type === 'frame')) {
            for (const el of this.els.values()) {
                if (!items.has(el.id) && !el.locked && el.id !== frame.id && contains(frame, el)) items.set(el.id, el);
            }
        }
        if (!items.size) {
            this.drag = { type: 'idle', release, primary };
            return;
        }
        const start = new Map();
        for (const [id, el] of items) {
            const s = this.snap(id);
            if (el.type === 'line') {
                const r = resolveLine(el, (i) => this.els.get(i));
                s.ra = r.a;
                s.rb = r.b;
            }
            start.set(id, s);
        }
        this.drag = { type: 'move', start: w, primary, release, items: start, before: this.snaps(items.keys()), moved: false, sx: e.clientX, sy: e.clientY };
    }

    pressHandle(handle, e, w) {
        const ids = [...this.sel].filter((i) => this.els.has(i) && !this.els.get(i).locked);
        if (handle.classList.contains('ep')) {
            const id = [...this.sel][0];
            this.drag = { type: 'endpoint', id, which: handle.dataset.h, before: this.snaps([id]) };
            return;
        }
        const list = ids.map((i) => this.els.get(i));
        const items0 = new Map();
        for (const el of list) {
            const s = this.snap(el.id);
            if (el.type === 'line') {
                const r = resolveLine(el, (i) => this.els.get(i));
                s.props.a = { x: r.a.x, y: r.a.y };
                s.props.b = { x: r.b.x, y: r.b.y };
            }
            items0.set(el.id, s);
        }
        this.drag = {
            type: 'resize', h: handle.dataset.h, start: w, box0: union(list), items0, before: this.snaps(ids), moved: false,
            keepRatio: list.length === 1 && list[0].type === 'image',
        };
    }

    onPointerMove(e) {
        if (this.pointers.has(e.pointerId)) this.pointers.set(e.pointerId, { x: e.clientX, y: e.clientY });
        const w = this.toWorld(e.clientX, e.clientY);
        if (this.inside || this.drag) this.pointerWorld = w;
        if (this.tool === 'laser' && (this.inside || this.pointers.size)) this.social.point(w);
        const d = this.drag;
        if (!d) return;

        switch (d.type) {
            case 'pan':
                this.view.x = d.view0.x + (e.clientX - d.sx);
                this.view.y = d.view0.y + (e.clientY - d.sy);
                this.applyView();
                break;
            case 'pinch': {
                if (this.pointers.size < 2) break;
                const [a, b] = [...this.pointers.values()];
                const dist = Math.hypot(a.x - b.x, a.y - b.y) || 1;
                const mid = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
                const r = this.rect();
                const k = clamp(d.view0.k * (dist / d.d0), MIN_ZOOM, MAX_ZOOM);
                const f = k / d.view0.k;
                const cx0 = d.mid0.x - r.left;
                const cy0 = d.mid0.y - r.top;
                this.view = { k, x: mid.x - r.left - (cx0 - d.view0.x) * f, y: mid.y - r.top - (cy0 - d.view0.y) * f };
                this.applyView();
                break;
            }
            case 'marquee':
                this.moveMarquee(d, w);
                break;
            case 'move':
                this.moveItems(d, w, e);
                break;
            case 'resize':
                this.resizeItems(d, w, e);
                break;
            case 'endpoint':
                this.moveEndpoint(d, w, e);
                break;
            case 'create':
                this.dragCreate(d, w, e);
                break;
            case 'line':
                this.dragLine(d, w, e);
                break;
            case 'pen':
                this.dragPen(d, w);
                break;
        }
    }

    onPointerUp(e, cancelled = false) {
        this.pointers.delete(e.pointerId);
        if (this.tool === 'laser' && e.pointerType !== 'mouse') this.social.stopPointing(); // a finger lifted: nothing to point with
        try {
            this.viewport.releasePointerCapture(e.pointerId);
        } catch (err) {
            /* not captured */
        }
        const d = this.drag;
        if (!d) return;
        if (d.type === 'pinch') {
            if (this.pointers.size < 2) this.drag = null;
            return;
        }
        this.drag = null;
        this.ui({ panning: false });
        this.hintLayer.replaceChildren();

        if (cancelled) {
            this.revert(d);
            return;
        }
        switch (d.type) {
            case 'marquee':
                d.box?.remove();
                break;
            case 'idle':
            case 'move':
                if (d.moved) {
                    this.commit(d.before, [...d.items.keys()]);
                } else if (d.release === 'toggle') {
                    this.select([...this.sel].filter((i) => i !== d.primary));
                } else if (d.release === 'reduce') {
                    this.select([d.primary]);
                }
                break;
            case 'resize':
                if (d.moved) this.commit(d.before, [...d.items0.keys()]);
                break;
            case 'endpoint':
                this.commit(d.before, [d.id]);
                break;
            case 'create':
                this.finishCreate(d, e);
                break;
            case 'line':
                this.finishLine(d);
                break;
            case 'pen':
                this.finishPen(d);
                break;
        }
        this.afterChange();
    }

    cancelDrag() {
        const d = this.drag;
        this.drag = null;
        this.ui({ panning: false });
        this.hintLayer.replaceChildren();
        if (d) this.revert(d);
    }

    revert(d) {
        if (d.type === 'marquee') d.box?.remove();
        if ((d.type === 'move' || d.type === 'resize' || d.type === 'endpoint') && d.before) this.applySnaps(d.before);
        if ((d.type === 'create' || d.type === 'line' || d.type === 'pen') && d.el) this.drop(d.el.id);
        this.afterChange();
    }

    snapV(v, e) {
        return this.snapOn && !e?.altKey ? snapTo(v) : v;
    }

    // ── Marquee and selection ───────────────────────────────────────────────────────────────

    moveMarquee(d, w) {
        const x = Math.min(d.start.x, w.x);
        const y = Math.min(d.start.y, w.y);
        const box = { x, y, w: Math.abs(w.x - d.start.x), h: Math.abs(w.y - d.start.y) };
        if (!d.box) {
            if (box.w * this.view.k < 4 && box.h * this.view.k < 4) return;
            d.box = this.make('div', 'marquee');
            this.selLayer.appendChild(d.box);
        }
        const a = this.toScreen(box.x, box.y);
        Object.assign(d.box.style, { left: `${a.x}px`, top: `${a.y}px`, width: `${box.w * this.view.k}px`, height: `${box.h * this.view.k}px` });
        const ids = new Set(d.base);
        for (const el of this.els.values()) {
            const inside = el.type === 'frame' ? contains(box, el) : intersects(box, { x: el.x, y: el.y, w: Math.max(el.w, 1), h: Math.max(el.h, 1) });
            if (inside) ids.add(el.id);
        }
        this.select([...ids], false);
    }

    select(ids, announce = true) {
        this.sel = new Set(ids.filter((i) => this.els.has(i)));
        this.afterChange();
        if (!announce) return;
        const list = this.selected();
        this.ui({ announce: list.length === 1 ? this.t.selected_one.replace(':what', this.renderer.label(list[0])) : list.length ? this.t.selected_many.replace(':count', list.length) : this.t.deselected });
    }

    selected() {
        return [...this.sel].map((i) => this.els.get(i)).filter(Boolean);
    }

    /** What the buttons around the canvas should show for the selection. */
    emitSelection() {
        const list = this.selected();
        if (!list.length) return this.ui({ sel: null });
        const same = (vals) => (vals.every((v) => v === vals[0]) ? vals[0] : null);
        const colored = list.filter((e) => COLOR_PROP[e.type]);
        const texty = list.filter((e) => PROPS_BY_TYPE.fs.includes(e.type));
        const lines = list.filter((e) => e.type === 'line');
        const wide = list.filter((e) => PROPS_BY_TYPE.width.includes(e.type));
        const first = (arr) => arr[0];
        return this.ui({
            sel: {
                count: list.length,
                hasColor: colored.length > 0,
                color: same(colored.map((e) => e.props[COLOR_PROP[e.type]] ?? COLOR_DEFAULT[e.type])),
                canClear: colored.length > 0 && colored.every((e) => e.type === 'shape'),
                hasText: texty.length > 0,
                fs: texty.length ? texty[0].props.fs ?? defaultFs(texty[0].type) : 0,
                isText: list.some((e) => e.type === 'text'),
                bold: !!first(list.filter((e) => PROPS_BY_TYPE.bold.includes(e.type)))?.props.bold,
                italic: !!first(list.filter((e) => e.type === 'text'))?.props.italic,
                align: first(list.filter((e) => PROPS_BY_TYPE.align.includes(e.type)))?.props.align ?? (list[0].type === 'text' ? 'left' : 'center'),
                isShape: list.some((e) => e.type === 'shape'),
                kind: first(list.filter((e) => e.type === 'shape'))?.props.kind ?? 'rect',
                isLine: lines.length > 0,
                head: lines[0]?.props.head ?? 'arrow',
                tail: lines[0]?.props.tail ?? 'none',
                curve: !!lines[0]?.props.curve,
                dash: !!lines[0]?.props.dash,
                hasWidth: wide.length > 0,
                width: wide[0]?.props.width ?? (wide[0]?.type === 'pen' ? 4 : 3),
                locked: list.every((e) => e.locked),
            },
        });
    }

    // ── Selection on screen ─────────────────────────────────────────────────────────────────

    layout() {
        if (this.raf.layout) return;
        this.raf.layout = requestAnimationFrame(() => {
            this.raf.layout = 0;
            this.drawSelection();
            this.drawCursors();
            this.social.draw();
            this.social.placePop();
        });
    }

    drawSelection() {
        const layer = this.selLayer;
        // The marquee is owned by the drag; keep it.
        for (const child of [...layer.children]) if (!child.classList.contains('marquee')) child.remove();
        const list = this.selected();
        if (!list.length || this.drag?.type === 'pen') return;
        const k = this.view.k;
        const place = (node, box) => {
            const p = this.toScreen(box.x, box.y);
            Object.assign(node.style, { left: `${p.x}px`, top: `${p.y}px`, width: `${box.w * k}px`, height: `${box.h * k}px` });
        };
        const editable = this.canEdit && !this.editing;

        if (list.length === 1 && list[0].type === 'line') {
            const el = list[0];
            const r = resolveLine(el, (i) => this.els.get(i));
            const one = this.make('div', 'sel-one');
            place(one, { x: el.x - 3, y: el.y - 3, w: el.w + 6, h: el.h + 6 });
            layer.appendChild(one);
            if (editable && !el.locked) {
                for (const which of ['a', 'b']) {
                    const h = this.make('div', 'hdl ep');
                    h.dataset.h = which;
                    const p = this.toScreen(r[which].x, r[which].y);
                    Object.assign(h.style, { left: `${p.x}px`, top: `${p.y}px` });
                    layer.appendChild(h);
                }
            }
            return;
        }

        const box = union(list);
        if (list.length > 1) {
            for (const el of list) {
                const one = this.make('div', 'sel-one');
                place(one, { x: el.x, y: el.y, w: Math.max(el.w, 2), h: Math.max(el.h, 2) });
                layer.appendChild(one);
            }
        }
        const allLocked = list.every((e) => e.locked);
        const sel = this.make('div', `sel-box${allLocked ? ' is-locked' : ''}`);
        place(sel, { x: box.x, y: box.y, w: Math.max(box.w, 2), h: Math.max(box.h, 2) });
        if (allLocked) {
            const lock = this.make('span', 'lock');
            lock.innerHTML = LOCK_ICON;
            sel.appendChild(lock);
        }
        if (editable && !allLocked) {
            const only = list.length === 1 ? list[0] : null;
            const handles = only?.type === 'text' ? ['w', 'e'] : ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];
            const pos = { nw: [0, 0], n: [50, 0], ne: [100, 0], e: [100, 50], se: [100, 100], s: [50, 100], sw: [0, 100], w: [0, 50] };
            for (const h of handles) {
                const node = this.make('div', 'hdl');
                node.dataset.h = h;
                node.style.pointerEvents = 'auto';
                node.style.left = `${pos[h][0]}%`;
                node.style.top = `${pos[h][1]}%`;
                sel.appendChild(node);
            }
        }
        layer.appendChild(sel);
    }

    // ── Moving, resizing ────────────────────────────────────────────────────────────────────

    moveItems(d, w, e) {
        let dx = w.x - d.start.x;
        let dy = w.y - d.start.y;
        if (!d.moved) {
            if (Math.hypot(e.clientX - d.sx, e.clientY - d.sy) < 4) return;
            d.moved = true;
        }
        const primary = d.items.get(d.primary) ?? [...d.items.values()][0];
        if (this.snapOn && !e.altKey && primary.type !== 'line') {
            dx = snapTo(primary.x + dx) - primary.x;
            dy = snapTo(primary.y + dy) - primary.y;
        }
        for (const [id, s] of d.items) {
            const el = this.els.get(id);
            if (!el) continue;
            if (el.type === 'line') {
                const keep = (end) => end.id && d.items.has(end.id);
                el.props.a = keep(s.props.a) ? { ...s.props.a } : { x: s.ra.x + dx, y: s.ra.y + dy };
                el.props.b = keep(s.props.b) ? { ...s.props.b } : { x: s.rb.x + dx, y: s.rb.y + dy };
            } else {
                el.x = s.x + dx;
                el.y = s.y + dy;
            }
        }
        for (const id of d.items.keys()) {
            this.paint(this.els.get(id));
            this.refreshLinks(id);
            this.touch(id);
        }
        this.layout();
    }

    resizeItems(d, w, e) {
        const dx = w.x - d.start.x;
        const dy = w.y - d.start.y;
        if (!d.moved) {
            if (Math.hypot(dx, dy) * this.view.k < 2) return;
            d.moved = true;
        }
        const b = d.box0;
        const h = d.h;
        const snap = (v) => this.snapV(v, e);
        let x0 = b.x;
        let y0 = b.y;
        let x1 = b.x + b.w;
        let y1 = b.y + b.h;
        if (h.includes('w')) x0 = Math.min(snap(b.x + dx), x1 - MIN_SIZE);
        if (h.includes('e')) x1 = Math.max(snap(b.x + b.w + dx), x0 + MIN_SIZE);
        if (h.includes('n')) y0 = Math.min(snap(b.y + dy), y1 - MIN_SIZE);
        if (h.includes('s')) y1 = Math.max(snap(b.y + b.h + dy), y0 + MIN_SIZE);
        if (d.keepRatio || (e.shiftKey && h.length === 2)) {
            const ratio = b.w / Math.max(b.h, 1);
            const nw = x1 - x0;
            const nh = y1 - y0;
            if (nw / nh > ratio) {
                const adj = nh * ratio;
                if (h.includes('w')) x0 = x1 - adj;
                else x1 = x0 + adj;
            } else {
                const adj = nw / ratio;
                if (h.includes('n')) y0 = y1 - adj;
                else y1 = y0 + adj;
            }
        }
        const sx = (x1 - x0) / Math.max(b.w, 1);
        const sy = (y1 - y0) / Math.max(b.h, 1);
        for (const [id, s] of d.items0) {
            const el = this.els.get(id);
            if (!el) continue;
            if (el.type === 'line') {
                const map = (p) => ({ x: x0 + (p.x - b.x) * sx, y: y0 + (p.y - b.y) * sy });
                el.props.a = map(s.props.a);
                el.props.b = map(s.props.b);
            } else {
                el.x = x0 + (s.x - b.x) * sx;
                el.y = y0 + (s.y - b.y) * sy;
                el.w = Math.max(el.type === 'pen' ? 1 : MIN_SIZE, s.w * sx);
                if (el.type !== 'text') el.h = Math.max(el.type === 'pen' ? 1 : MIN_SIZE, s.h * sy);
                if (el.type === 'pen') el.props.pts = s.props.pts.map(([px, py]) => [round(px * sx), round(py * sy)]);
            }
            this.paint(el);
            this.renderer.measure([el]);
            this.refreshLinks(id);
            this.touch(id);
        }
        this.layout();
    }

    // ── Arrows ──────────────────────────────────────────────────────────────────────────────

    /** The item under a point that an arrow may be fixed to (not frames, drawings or other arrows). */
    linkTarget(w, exclude = null) {
        let best = null;
        for (const el of this.els.values()) {
            if (['frame', 'pen', 'line'].includes(el.type) || el.id === exclude) continue;
            if (hits(el, w.x, w.y, 6 / this.view.k) && (!best || el.z >= best.z)) best = el;
        }
        return best;
    }

    edgePoint(target, toward) {
        return boundaryPoint(target, toward, 0);
    }

    showHint(target) {
        this.hintLayer.replaceChildren();
        if (!target) return;
        const hint = this.make('div', 'link-hint');
        const p = this.toScreen(target.x, target.y);
        Object.assign(hint.style, { left: `${p.x - 4}px`, top: `${p.y - 4}px`, width: `${target.w * this.view.k + 8}px`, height: `${target.h * this.view.k + 8}px` });
        this.hintLayer.appendChild(hint);
    }

    moveEndpoint(d, w, e) {
        const el = this.els.get(d.id);
        if (!el) return;
        const target = this.linkTarget(w, el.id);
        this.showHint(target);
        const other = d.which === 'a' ? 'b' : 'a';
        const free = { x: this.snapV(w.x, e), y: this.snapV(w.y, e) };
        el.props[d.which] = target ? { x: round(free.x), y: round(free.y), id: target.id } : free;
        if (target) {
            const otherEnd = resolveLine({ ...el, props: { ...el.props, [d.which]: free } }, (i) => this.els.get(i))[other];
            const p = boundaryPoint(target, otherEnd, 0);
            el.props[d.which] = { x: round(p.x), y: round(p.y), id: target.id };
        }
        this.paint(el);
        this.touch(el.id);
        this.layout();
    }

    dragLine(d, w, e) {
        if (!d.el) {
            if (Math.hypot(e.clientX - d.sx, e.clientY - d.sy) < 6) return;
            d.el = this.add({
                type: 'line', x: d.a.x, y: d.a.y, w: 1, h: 1,
                props: { a: d.a, b: { x: w.x, y: w.y }, color: 'black', width: 3, head: d.tool === 'arrow' ? 'arrow' : 'none', tail: 'none' },
            });
        }
        const target = this.linkTarget(w);
        this.showHint(target);
        let b = { x: this.snapV(w.x, e), y: this.snapV(w.y, e) };
        if (target) {
            const p = boundaryPoint(target, d.a, 0);
            b = { x: p.x, y: p.y, id: target.id };
        }
        d.el.props.b = b;
        this.paint(d.el);
        this.touch(d.el.id);
        this.layout();
    }

    finishLine(d) {
        if (!d.el) return;
        this.commit(new Map([[d.el.id, null]]), [d.el.id]);
        this.finishTool(d.el.id);
    }

    // ── Pen ─────────────────────────────────────────────────────────────────────────────────

    dragPen(d, w) {
        d.abs.push([w.x, w.y]);
        if (!d.el) d.el = this.add({ type: 'pen', x: w.x, y: w.y, w: 1, h: 1, props: { pts: [[0, 0]], color: this.penColor ?? 'black', width: this.penWidth ?? 4 } });
        this.shapePen(d.el, d.abs);
        this.paint(d.el);
        this.touch(d.el.id);
    }

    shapePen(el, abs) {
        const pad = (el.props.width ?? 4) / 2;
        const xs = abs.map((p) => p[0]);
        const ys = abs.map((p) => p[1]);
        el.x = Math.min(...xs) - pad;
        el.y = Math.min(...ys) - pad;
        el.w = Math.max(...xs) - Math.min(...xs) + 2 * pad;
        el.h = Math.max(...ys) - Math.min(...ys) + 2 * pad;
        el.props.pts = abs.map((p) => [round(p[0] - el.x), round(p[1] - el.y)]);
    }

    finishPen(d) {
        if (!d.el) {
            // a click: a dot
            const p = d.abs[0];
            d.el = this.add({ type: 'pen', x: p[0], y: p[1], w: 1, h: 1, props: { pts: [[0, 0]], color: this.penColor ?? 'black', width: this.penWidth ?? 4 } });
            d.abs.push([p[0] + 0.1, p[1] + 0.1]);
        }
        const abs = simplify(d.abs, 1.2 / this.view.k);
        this.shapePen(d.el, abs);
        this.paint(d.el);
        this.touch(d.el.id);
        this.commit(new Map([[d.el.id, null]]), [d.el.id]);
    }

    // ── Creating ────────────────────────────────────────────────────────────────────────────

    dragCreate(d, w, e) {
        const dist = Math.hypot(e.clientX - d.sx, e.clientY - d.sy);
        if (!d.el) {
            if (dist < 8) return;
            d.el = this.add(this.blueprint(d.tool, d.start.x, d.start.y, 1, 1));
        }
        let x0 = Math.min(d.start.x, w.x);
        let y0 = Math.min(d.start.y, w.y);
        let w1 = Math.abs(w.x - d.start.x);
        let h1 = Math.abs(w.y - d.start.y);
        if (d.tool === 'sticky' && !e.altKey) h1 = w1 = Math.max(w1, h1);
        x0 = this.snapV(x0, e);
        y0 = this.snapV(y0, e);
        d.el.x = x0;
        d.el.y = y0;
        d.el.w = Math.max(MIN_SIZE, this.snapV(w1, e));
        d.el.h = Math.max(MIN_SIZE, this.snapV(h1, e));
        this.paint(d.el);
        this.touch(d.el.id);
        this.layout();
    }

    blueprint(tool, x, y, w, h) {
        if (tool === 'sticky') return { type: 'sticky', x, y, w, h, props: { text: '', color: this.last.sticky, fs: 20 } };
        if (tool === 'text') return { type: 'text', x, y, w, h: 32, props: { text: '', fs: 24, color: 'black' } };
        if (tool === 'frame') return { type: 'frame', x, y, w, h, props: { title: '', color: this.last.frame } };
        return { type: 'shape', x, y, w, h, props: { kind: this.shapeKind, fill: this.last.shape, text: '', fs: 22 } };
    }

    finishCreate(d, e) {
        let el = d.el;
        if (!el) {
            const sizes = { sticky: [200, 200], text: [260, 32], frame: [480, 320], shape: [180, 120] };
            const [w, h] = sizes[d.tool];
            const x = this.snapV(d.start.x - w / 2, e);
            const y = this.snapV(d.start.y - (d.tool === 'text' ? 16 : h / 2), e);
            el = this.add(this.blueprint(d.tool, x, y, w, h));
        }
        this.commit(new Map([[el.id, null]]), [el.id]);
        this.finishTool(el.id);
        this.beginEdit(el.id, true);
    }

    finishTool(id) {
        this.setTool('select');
        this.select([id]);
    }

    onDoubleClick(e) {
        if (!this.canEdit || this.tool !== 'select') return;
        const node = e.target.closest?.('.bel');
        const id = node?.dataset.id;
        if (id && this.els.has(id)) return this.beginEdit(id);
        if (e.target.closest('.hdl')) return undefined;
        const w = this.toWorld(e.clientX, e.clientY);
        const el = this.add(this.blueprint('sticky', this.snapV(w.x - 100, e), this.snapV(w.y - 100, e), 200, 200));
        this.commit(new Map([[el.id, null]]), [el.id]);
        this.select([el.id]);
        return this.beginEdit(el.id, true);
    }

    // ── Text ────────────────────────────────────────────────────────────────────────────────

    textNode(el) {
        const node = this.renderer.node(el.id);
        return node?.querySelector(el.type === 'frame' ? '.frame-title .txt' : ':scope > .txt') ?? null;
    }

    beginEdit(id, fresh = false) {
        const el = this.els.get(id);
        if (!el || !this.canEdit || el.locked || !['sticky', 'text', 'shape', 'frame'].includes(el.type)) return;
        if (this.editing) this.endEdit();
        const txt = this.textNode(el);
        if (!txt) return;
        this.select([id], false);
        this.editing = { id, fresh, before: this.snaps([id]) };
        this.paint(el);
        txt.classList.add('is-editing');
        try {
            txt.contentEditable = 'plaintext-only';
        } catch (e) {
            /* not supported */
        }
        if (txt.contentEditable !== 'plaintext-only') txt.contentEditable = 'true';
        txt.setAttribute('role', 'textbox');
        txt.setAttribute('aria-label', this.renderer.label(el));
        txt.focus({ preventScroll: true });
        const range = document.createRange();
        range.selectNodeContents(txt);
        const s = window.getSelection();
        s.removeAllRanges();
        s.addRange(range);

        const onInput = () => this.syncText(el, txt);
        const onKey = (ev) => {
            if (ev.key === 'Escape') {
                ev.preventDefault();
                ev.stopPropagation();
                this.endEdit();
                this.viewport.focus({ preventScroll: true });
            } else if (ev.key === 'Enter' && (el.type === 'frame' || ev.ctrlKey || ev.metaKey)) {
                ev.preventDefault();
                this.endEdit();
                this.viewport.focus({ preventScroll: true });
            } else if ((ev.ctrlKey || ev.metaKey) && ['b', 'i'].includes(ev.key.toLowerCase())) {
                ev.preventDefault();
            }
            ev.stopPropagation();
        };
        const onPaste = (ev) => {
            ev.preventDefault();
            ev.stopPropagation();
            const text = (ev.clipboardData?.getData('text/plain') ?? '').slice(0, 4000);
            document.execCommand('insertText', false, el.type === 'frame' ? text.replace(/\s+/g, ' ') : text);
        };
        const onBlur = () => this.endEdit();
        txt.addEventListener('input', onInput);
        txt.addEventListener('keydown', onKey);
        txt.addEventListener('paste', onPaste);
        txt.addEventListener('blur', onBlur);
        this.editing.off = () => {
            txt.removeEventListener('input', onInput);
            txt.removeEventListener('keydown', onKey);
            txt.removeEventListener('paste', onPaste);
            txt.removeEventListener('blur', onBlur);
        };
        this.layout();
    }

    readText(el, txt) {
        let value = txt.innerText.replace(/\r/g, '').replace(/\n$/, '');
        if (el.type === 'frame') value = value.replace(/\s+/g, ' ');
        return value.slice(0, el.type === 'frame' ? 160 : 4000);
    }

    syncText(el, txt) {
        const value = this.readText(el, txt);
        el.props[el.type === 'frame' ? 'title' : 'text'] = value;
        if (el.type === 'text') {
            const node = this.renderer.node(el.id);
            node.style.height = 'auto';
            el.h = Math.max(24, Math.ceil(node.offsetHeight));
        }
        this.refreshLinks(el.id);
        this.touch(el.id);
        this.layout();
    }

    endEdit() {
        const ed = this.editing;
        if (!ed) return;
        this.editing = null;
        ed.off?.();
        const el = this.els.get(ed.id);
        const node = el && this.renderer.node(el.id);
        const txt = el && this.textNode(el);
        if (!el || !txt) return;
        const value = this.readText(el, txt);
        el.props[el.type === 'frame' ? 'title' : 'text'] = value;
        txt.classList.remove('is-editing');
        txt.removeAttribute('contenteditable');
        txt.removeAttribute('role');
        txt.removeAttribute('aria-label');
        node.setAttribute('aria-label', this.renderer.label(el));

        if (ed.fresh && el.type === 'text' && value.trim() === '') {
            // an empty text box that nobody wrote in is not worth keeping
            this.undoStack = this.undoStack.filter((h) => !h.b.has(el.id) || h.b.get(el.id) !== null);
            this.drop(el.id);
            this.historyUi();
            this.afterChange();
            return;
        }
        this.paint(el);
        this.renderer.measure([el]);
        this.refreshLinks(el.id);
        this.touch(el.id);
        if (ed.fresh) {
            const entry = this.undoStack.at(-1);
            if (entry?.b.get(el.id) === null) entry.a = this.snaps([el.id]); // creating it and writing in it is one step
        } else {
            this.commit(ed.before, [el.id]);
        }
        this.afterChange();
    }

    // ── Items: change, order, delete, copy ──────────────────────────────────────────────────

    setColor(color) {
        const ids = [...this.sel].filter((i) => !this.els.get(i)?.locked);
        this.mutate(ids, (el) => {
            const key = COLOR_PROP[el.type];
            if (!key || (color === 'none' && el.type !== 'shape')) return;
            el.props[key] = color;
            if (el.type === 'sticky' || el.type === 'frame' || el.type === 'shape') this.last[el.type] = color;
            if (el.type === 'pen') this.penColor = color;
        });
    }

    setProp(name, value) {
        const ids = [...this.sel].filter((i) => !this.els.get(i)?.locked && PROPS_BY_TYPE[name]?.includes(this.els.get(i)?.type));
        this.mutate(ids, (el) => {
            el.props[name] = value;
            if (name === 'width' && el.type === 'pen') this.penWidth = value;
        });
    }

    toggleProp(name) {
        const first = this.selected().find((e) => PROPS_BY_TYPE[name]?.includes(e.type));
        if (first) this.setProp(name, !first.props[name]);
    }

    cycleAlign() {
        const order = ['left', 'center', 'right'];
        const first = this.selected().find((e) => PROPS_BY_TYPE.align.includes(e.type));
        if (first) this.setProp('align', order[(order.indexOf(first.props.align ?? (first.type === 'text' ? 'left' : 'center')) + 1) % 3]);
    }

    stepFont(dir) {
        const ids = [...this.sel].filter((i) => !this.els.get(i)?.locked && PROPS_BY_TYPE.fs.includes(this.els.get(i)?.type));
        this.mutate(ids, (el) => {
            el.props.fs = this.step(FONT_STEPS, el.props.fs ?? defaultFs(el.type), dir);
        });
    }

    stepWidth(dir) {
        const ids = [...this.sel].filter((i) => !this.els.get(i)?.locked && PROPS_BY_TYPE.width.includes(this.els.get(i)?.type));
        this.mutate(ids, (el) => {
            el.props.width = this.step(WIDTH_STEPS, el.props.width ?? (el.type === 'pen' ? 4 : 3), dir);
            if (el.type === 'pen') {
                this.penWidth = el.props.width;
                this.shapePen(el, el.props.pts.map(([px, py]) => [px + el.x, py + el.y]));
            }
        });
    }

    /** The next (or previous) value in a list of allowed sizes. */
    step(list, cur, dir) {
        if (dir > 0) {
            const i = list.findIndex((s) => s > cur);
            return list[i === -1 ? list.length - 1 : i];
        }
        const i = list.findLastIndex((s) => s < cur);
        return list[i === -1 ? 0 : i];
    }

    arrange(where) {
        const ids = [...this.sel];
        const before = this.snaps(ids);
        const list = this.selected().sort((a, b) => a.z - b.z);
        let z = where === 'front' ? this.topZ() : this.bottomZ() - list.length + 1;
        for (const el of list) {
            if (el.locked) continue;
            el.z = el.type === 'frame' && where === 'front' ? el.z : z;
            z++;
            this.paint(el);
            this.touch(el.id);
        }
        this.commit(before, ids);
        this.afterChange();
    }

    toggleLock() {
        const list = this.selected();
        const lock = !list.every((e) => e.locked);
        this.mutate(this.sel, (el) => (el.locked = lock));
        this.ui({ announce: lock ? this.t.locked_item : '' });
    }

    remove() {
        if (!this.canEdit) return;
        const list = this.selected();
        const locked = list.filter((e) => e.locked);
        const ids = list.filter((e) => !e.locked).map((e) => e.id);
        if (locked.length && !ids.length) return this.ui({ announce: this.t.locked_note });
        if (!ids.length) return undefined;
        this.endEdit();
        const touched = new Set(ids);
        for (const e of this.els.values()) if (e.type === 'line') for (const end of ['a', 'b']) if (touched.has(e.props[end]?.id)) touched.add(e.id);
        const before = this.snaps(touched);
        ids.forEach((id) => this.drop(id));
        this.commit(before, [...touched]);
        this.select([]);
        return undefined;
    }

    duplicate() {
        if (!this.canEdit) return;
        const list = this.selected();
        if (!list.length) return;
        this.insert(list.map((e) => this.snap(e.id)), { dx: 24, dy: 24 });
    }

    /** Add copies of items (new ids), keeping arrows between them connected. */
    insert(snaps, { dx = 0, dy = 0, centreOn = null } = {}) {
        const map = new Map(snaps.map((s) => [s.id, uid()]));
        const box = union(snaps);
        if (centreOn && box) {
            dx = centreOn.x - (box.x + box.w / 2);
            dy = centreOn.y - (box.y + box.h / 2);
            if (this.snapOn) {
                dx = snapTo(dx);
                dy = snapTo(dy);
            }
        }
        const made = [];
        let z = this.topZ();
        for (const s of snaps) {
            const el = this.normalize({ ...clone(s), id: map.get(s.id), x: s.x + dx, y: s.y + dy, z: s.type === 'frame' ? this.bottomZ() - made.length : z++, locked: false });
            if (el.type === 'line') {
                for (const end of ['a', 'b']) {
                    const p = el.props[end];
                    el.props[end] = p.id && map.has(p.id) ? { x: p.x + dx, y: p.y + dy, id: map.get(p.id) } : { x: p.x + dx, y: p.y + dy };
                }
            }
            this.els.set(el.id, el);
            made.push(el);
        }
        made.forEach((el) => this.paint(el));
        this.renderer.measure(made);
        made.forEach((el) => this.touch(el.id));
        this.commit(new Map(made.map((e) => [e.id, null])), made.map((e) => e.id));
        this.select(made.map((e) => e.id));
        return made;
    }

    onCopy(e, cut) {
        if (!this.wantsKeys(e) || this.editing || window.getSelection()?.toString()) return;
        const list = this.selected();
        if (!list.length) return;
        e.preventDefault();
        const snaps = list.map((el) => this.snap(el.id));
        const payload = JSON.stringify({ v: 1, board: this.cfg.id, els: snaps });
        ls.set('clip', payload);
        e.clipboardData?.setData('text/plain', list.map((el) => el.props.text ?? el.props.title ?? '').filter(Boolean).join('\n') || this.t.picture);
        this.pasteCount = 0;
        this.ui({ announce: this.t.copied });
        if (cut) this.remove();
    }

    async onPaste(e) {
        if (!this.wantsKeys(e) || this.editing || !this.canEdit) return;
        const files = [...(e.clipboardData?.files ?? [])].filter((f) => f.type.startsWith('image/'));
        const text = e.clipboardData?.getData('text/plain') ?? '';
        const clip = ls.get('clip');
        const at = this.pointerWorld ?? this.viewCentre();
        if (files.length) {
            e.preventDefault();
            await this.addImages(files, at);
            return;
        }
        let parsed = null;
        if (clip) {
            try {
                parsed = JSON.parse(clip);
            } catch (err) {
                /* ignore */
            }
        }
        // our own clipboard is used when the system clipboard still holds what we put there
        const ours = parsed?.els?.length && (!text || parsed.els.map((s) => s.props.text ?? s.props.title ?? '').filter(Boolean).join('\n') === text || text === this.t.picture);
        if (ours) {
            e.preventDefault();
            await this.pasteSnaps(parsed, at);
            return;
        }
        if (text.trim()) {
            e.preventDefault();
            const long = text.length > 200 || text.includes('\n\n');
            const el = this.add(long
                ? { type: 'text', x: snapTo(at.x - 130), y: snapTo(at.y - 16), w: 320, h: 40, props: { text: text.slice(0, 4000), fs: 20, color: 'black' } }
                : { type: 'sticky', x: snapTo(at.x - 100), y: snapTo(at.y - 100), w: 200, h: 200, props: { text, color: this.last.sticky, fs: 20 } });
            this.commit(new Map([[el.id, null]]), [el.id]);
            this.select([el.id]);
        }
    }

    async pasteSnaps(parsed, at) {
        const snaps = clone(parsed.els);
        if (parsed.board !== this.cfg.id) {
            // pictures belong to the board they were on: bring them over
            for (const s of snaps) {
                if (s.type !== 'image') continue;
                try {
                    const src = this.cfg.urls.image.replace(`/boards/${this.cfg.id}/`, `/boards/${parsed.board}/`).replace('FILE', s.props.file);
                    const blob = await (await fetch(src, { credentials: 'same-origin' })).blob();
                    s.props.file = (await this.upload(new File([blob], 'copy.webp', { type: blob.type }))).file;
                } catch (err) {
                    s.props.file = null;
                }
            }
        }
        const usable = snaps.filter((s) => s.type !== 'image' || s.props.file);
        if (!usable.length) return;
        this.pasteCount++;
        if (parsed.board === this.cfg.id) this.insert(usable, { dx: 24 * this.pasteCount, dy: 24 * this.pasteCount });
        else this.insert(usable, { centreOn: at });
        this.ui({ announce: this.t.pasted });
    }

    // ── Pictures ────────────────────────────────────────────────────────────────────────────

    async shrink(file) {
        if (!file.type.startsWith('image/') || file.type === 'image/gif' || file.size < 700 * 1024) return file;
        try {
            const bmp = await createImageBitmap(file);
            const scale = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
            const c = document.createElement('canvas');
            c.width = Math.max(1, Math.round(bmp.width * scale));
            c.height = Math.max(1, Math.round(bmp.height * scale));
            c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
            const blob = await new Promise((resolve) => c.toBlob(resolve, 'image/webp', 0.85));
            return blob ? new File([blob], 'picture.webp', { type: 'image/webp' }) : file;
        } catch (e) {
            return file;
        }
    }

    async upload(file) {
        const body = new FormData();
        body.append('image', await this.shrink(file));
        const res = await fetch(this.cfg.urls.upload, {
            method: 'POST', body, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', 'X-Requested-With': 'XMLHttpRequest' },
        });
        const json = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(json.message || this.t.upload_failed);

        return json;
    }

    async addImages(files, at) {
        const added = [];
        let i = 0;
        for (const file of files.slice(0, 10)) {
            try {
                const up = await this.upload(file);
                const scale = Math.min(1, 480 / up.w, 360 / up.h);
                const el = this.add({
                    type: 'image', x: snapTo(at.x - (up.w * scale) / 2 + i * 24), y: snapTo(at.y - (up.h * scale) / 2 + i * 24), w: Math.round(up.w * scale), h: Math.round(up.h * scale),
                    props: { file: up.file, alt: file.name?.replace(/\.[^.]+$/, '').slice(0, 120) ?? '' },
                });
                added.push(el.id);
                i++;
            } catch (err) {
                this.ui({ announce: err.message });
                window.dispatchEvent(new CustomEvent('toast', { detail: err.message }));
            }
        }
        if (added.length) {
            this.commit(new Map(added.map((id) => [id, null])), added);
            this.select(added);
        }
    }

    pickImage() {
        this.fileInput?.click();
    }

    filePicked(files) {
        const list = [...files].filter((f) => f.type.startsWith('image/'));
        if (list.length) this.addImages(list, this.viewCentre());
    }

    onDrop(e) {
        const files = [...(e.dataTransfer?.files ?? [])].filter((f) => f.type.startsWith('image/'));
        if (!files.length || !this.canEdit) return;
        e.preventDefault();
        this.addImages(files, this.toWorld(e.clientX, e.clientY));
    }

    // ── Align and spread ────────────────────────────────────────────────────────────────────

    shift(el, dx, dy) {
        if (el.type === 'line') {
            const r = resolveLine(el, (i) => this.els.get(i));
            el.props.a = { x: r.a.x + dx, y: r.a.y + dy };
            el.props.b = { x: r.b.x + dx, y: r.b.y + dy };
        } else {
            el.x += dx;
            el.y += dy;
        }
    }

    align(how) {
        const list = this.selected().filter((e) => !e.locked);
        if (list.length < 2) return;
        const b = union(list);
        this.mutate(list.map((e) => e.id), (el) => {
            if (how === 'left') this.shift(el, b.x - el.x, 0);
            if (how === 'center') this.shift(el, b.x + b.w / 2 - (el.x + el.w / 2), 0);
            if (how === 'top') this.shift(el, 0, b.y - el.y);
            if (how === 'middle') this.shift(el, 0, b.y + b.h / 2 - (el.y + el.h / 2));
        });
    }

    distribute(axis) {
        const list = this.selected().filter((e) => !e.locked && e.type !== 'line');
        if (list.length < 3) return;
        const [pos, size] = axis === 'x' ? ['x', 'w'] : ['y', 'h'];
        list.sort((a, b) => a[pos] - b[pos]);
        const total = list.at(-1)[pos] + list.at(-1)[size] - list[0][pos];
        const gap = (total - list.reduce((s, e) => s + e[size], 0)) / (list.length - 1);
        let at = list[0][pos];
        const target = new Map();
        for (const e of list) {
            target.set(e.id, at);
            at += e[size] + gap;
        }
        this.mutate(list.map((e) => e.id), (el) => this.shift(el, axis === 'x' ? target.get(el.id) - el.x : 0, axis === 'y' ? target.get(el.id) - el.y : 0));
    }

    // ── Keyboard ────────────────────────────────────────────────────────────────────────────

    /** Keys and clipboard events belong to the canvas when it has focus, or nothing else does and the pointer is over it. */
    wantsKeys(e) {
        const t = e.target;
        if (t instanceof Element && t.closest('.board-stage') && !t.closest('input, textarea, select, [contenteditable="true"], [contenteditable="plaintext-only"], [role="dialog"], [role="menu"]')) return true;
        const body = t === document.body || t === document.documentElement;
        return body && this.inside;
    }

    onKeyUp(e) {
        if (e.code === 'Space') {
            this.space = false;
            this.ui({ panning: false });
        }
    }

    onKeyDown(e) {
        if (!this.wantsKeys(e) || e.isComposing) return;
        const mod = e.ctrlKey || e.metaKey;
        const key = e.key.length === 1 ? e.key.toLowerCase() : e.key;
        const tag = e.target instanceof Element ? e.target.tagName : '';
        const onButton = tag === 'BUTTON' || tag === 'A';

        if (e.code === 'Space' && !onButton) {
            this.space = true;
            e.preventDefault();
            return;
        }
        if (mod) {
            const handled = this.shortcut(e, key);
            if (handled) e.preventDefault();
            return;
        }
        // Plain keys belong to the canvas while it has the focus. A toolbar button that was just pressed keeps the letter
        // shortcuts working, but not the keys it needs itself (Tab, Enter, Space, arrows).
        const onCanvas = e.target === this.viewport || e.target === document.body || e.target === document.documentElement;
        const onChrome = !onCanvas && e.target instanceof Element && !!e.target.closest('.board-stage button');
        if (!onCanvas && !(onChrome && !['Tab', 'Enter', ' ', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(e.key))) return;

        if (key === 'Escape') {
            if (this.focusMode && !this.drag && !this.sel.size && this.tool === 'select') this.toggleFullscreen();
            else if (this.drag) this.cancelDrag();
            else if (this.tool !== 'select') this.setTool('select');
            else if (this.sel.size) this.select([]);
            return;
        }
        if (key === 'Tab') return this.tabThrough(e);
        if (key === 'Enter' && this.sel.size === 1 && this.canEdit) {
            e.preventDefault();
            this.beginEdit([...this.sel][0]);
            return;
        }
        if ((key === 'Delete' || key === 'Backspace') && this.sel.size) {
            e.preventDefault();
            this.remove();
            return;
        }
        if (key.startsWith('Arrow')) return this.arrowKey(e, key);
        if (e.shiftKey && e.code === 'Digit1') return this.zoomFit();
        if (e.shiftKey && e.code === 'Digit2') return this.zoomSelection();
        if (e.shiftKey && e.code === 'Digit0') return this.zoom100();
        if (key === '+' || key === '=') return this.zoomBy(1.25);
        if (key === '-' || key === '_') return this.zoomBy(1 / 1.25);
        if (key === '?' || key === '/') return this.ui({ helpOpen: true });
        if (key === '[' && this.sel.size) return this.arrange('back');
        if (key === ']' && this.sel.size) return this.arrange('front');
        const tools = { v: 'select', h: 'hand', s: 'sticky', t: 'text', r: 'shape', o: 'shape', a: 'arrow', l: 'line', p: 'pen', f: 'frame', i: 'image', c: 'comment', k: 'laser' };
        if (tools[key] && !e.shiftKey && !e.altKey) {
            if (!this.canEdit && !['select', 'hand', 'comment', 'laser'].includes(tools[key])) return;
            if (key === 'r') this.shapeKind = 'rect';
            if (key === 'o') this.shapeKind = 'ellipse';
            this.setTool(tools[key], true);
        }
    }

    shortcut(e, key) {
        if (key === 'z') return e.shiftKey ? this.redo() ?? true : this.undo() ?? true;
        if (key === 'y') return this.redo() ?? true;
        if (key === 'a') {
            this.select([...this.els.keys()]);
            return true;
        }
        if (key === 'd') return this.duplicate() ?? true;
        if (key === 'l') return this.sel.size && this.canEdit ? this.toggleLock() ?? true : false;
        if (key === 'b' && this.sel.size) return this.toggleProp('bold') ?? true;
        if (key === 'i' && this.sel.size) return this.toggleProp('italic') ?? true;
        if (key === '0') return this.zoom100() ?? true;
        if (key === '=' || key === '+') return this.zoomBy(1.25) ?? true;
        if (key === '-') return this.zoomBy(1 / 1.25) ?? true;
        return false;
    }

    tabThrough(e) {
        const all = [...this.els.values()].sort((a, b) => a.y - b.y || a.x - b.x);
        if (!all.length) return;
        const cur = this.sel.size === 1 ? all.findIndex((x) => x.id === [...this.sel][0]) : -1;
        const next = cur + (e.shiftKey ? -1 : 1);
        if (next < 0 || next >= all.length) {
            if (this.sel.size) this.select([]);
            return; // let focus leave the canvas
        }
        e.preventDefault();
        this.select([all[next].id]);
        const el = all[next];
        const p = this.toScreen(el.x + el.w / 2, el.y + el.h / 2);
        const r = this.rect();
        if (p.x < 40 || p.y < 40 || p.x > r.width - 40 || p.y > r.height - 40) this.centreOn(el.x + el.w / 2, el.y + el.h / 2);
    }

    arrowKey(e, key) {
        e.preventDefault();
        const step = e.shiftKey ? 24 : 4;
        const dx = key === 'ArrowLeft' ? -step : key === 'ArrowRight' ? step : 0;
        const dy = key === 'ArrowUp' ? -step : key === 'ArrowDown' ? step : 0;
        const list = this.selected().filter((x) => !x.locked);
        if (!list.length || !this.canEdit) {
            this.view.x -= dx * 3;
            this.view.y -= dy * 3;
            this.applyView();
            return;
        }
        const ids = list.map((x) => x.id);
        const now = performance.now();
        if (!this.nudge || now - this.nudge.at > 700 || this.nudge.key !== ids.join()) this.nudge = { key: ids.join(), before: this.snaps(ids), at: now };
        this.nudge.at = now;
        list.forEach((el) => {
            this.shift(el, dx, dy);
            this.repaint(el.id, false);
            this.touch(el.id);
        });
        const entry = this.undoStack.at(-1);
        if (entry && entry.nudge === this.nudge) {
            entry.a = this.snaps(ids);
        } else if (this.commit(this.nudge.before, ids)) {
            this.undoStack.at(-1).nudge = this.nudge;
        }
        this.afterChange();
    }

    // ── Tools and settings ──────────────────────────────────────────────────────────────────

    setTool(tool, fromKey = false) {
        if (!this.canEdit && !['select', 'hand', 'comment', 'laser'].includes(tool)) return this.ui({ announce: this.t.no_edit });
        if (tool !== 'laser') this.social.stopPointing();
        if (tool !== 'comment' && this.social.draft) this.social.closePop(false);
        if (tool === 'image') {
            this.pickImage();
            return undefined;
        }
        this.endEdit();
        if (tool === 'shape' && this.tool === 'shape' && !fromKey) this.ui({ shapesOpen: !this.host.shapesOpen });
        else this.ui({ shapesOpen: tool === 'shape' && !fromKey });
        this.tool = tool;
        this.ui({ tool });
        if (!['select', 'hand'].includes(tool) && this.sel.size) this.select([]);
        return undefined;
    }

    pickShape(kind) {
        this.shapeKind = kind;
        this.ui({ shapesOpen: false });
        this.tool = 'shape';
        this.ui({ tool: 'shape' });
    }

    setCanEdit(can) {
        if (can === this.canEdit) return;
        this.canEdit = can;
        this.ui({ canEdit: can });
        if (!can) {
            this.endEdit();
            this.cancelDrag();
            if (!['select', 'hand'].includes(this.tool)) this.setTool('select');
            this.sync.pending.clear();
            this.setStatus(this.cfg.archived ? 'archived' : 'readonly');
        } else {
            this.setStatus('saved');
        }
        this.afterChange();
    }

    setStatus(s) {
        if (!this.canEdit && ['saved', 'saving'].includes(s)) s = this.cfg.archived ? 'archived' : 'readonly';
        this.ui({ status: s, statusText: this.t.status[s] ?? s });
    }

    toggleSnap() {
        this.snapOn = !this.snapOn;
        ls.set('snap', this.snapOn ? '1' : '0');
        this.ui({ snap: this.snapOn });
    }

    toggleMinimap() {
        this.showMinimap = !this.showMinimap;
        ls.set('minimap', this.showMinimap ? '1' : '0');
        this.ui({ minimap: this.showMinimap });
        this.drawMinimap();
    }

    cycleSurface() {
        this.surface = SURFACES[(SURFACES.indexOf(this.surface) + 1) % SURFACES.length];
        ls.set('surface', this.surface);
        this.ui({ surface: this.surface });
        this.applyView();
    }

    toggleFullscreen() {
        if (document.fullscreenElement) {
            document.exitFullscreen();
        } else if (this.focusMode) {
            this.focusMode = false;
            this.ui({ fullscreen: false });
            this.layout();
        } else if (this.stage.requestFullscreen) {
            this.stage.requestFullscreen().catch(() => this.enterFocus());
        } else {
            this.enterFocus();
        }
    }

    /** Where the Fullscreen API is missing (iPhones): fill the window instead. */
    enterFocus() {
        this.focusMode = true;
        this.ui({ fullscreen: true });
        this.layout();
        this.drawMinimap();
    }

    // ── Other people ────────────────────────────────────────────────────────────────────────

    setPeople(list) {
        this.people = list;
        this.ui({ people: list });
        this.drawCursors();
    }

    drawCursors() {
        const seen = new Set();
        for (const p of this.people) {
            if (p.x == null || p.y == null || this.social.lasers.has(p.id)) continue; // somebody pointing with the laser is shown by that
            seen.add(p.id);
            let node = this.cursors.get(p.id);
            if (!node) {
                node = this.make('div', 'rcursor');
                node.innerHTML = CURSOR_ICON;
                node.appendChild(document.createElement('span'));
                this.cursorLayer.appendChild(node);
                this.cursors.set(p.id, node);
            }
            node.style.setProperty('--cc', `var(--bp${p.color})`);
            node.lastChild.textContent = p.name;
            const s = this.toScreen(p.x, p.y);
            node.style.transform = `translate(${s.x}px, ${s.y}px)`;
        }
        for (const [id, node] of this.cursors) {
            if (!seen.has(id)) {
                node.remove();
                this.cursors.delete(id);
            }
        }
    }

    // ── Changes from other people ───────────────────────────────────────────────────────────

    busyWith(id) {
        if (this.sync.dirty(id) || this.editing?.id === id) return true;
        const d = this.drag;
        return !!d && ((d.items?.has(id)) || (d.items0?.has(id)) || d.id === id || d.el?.id === id);
    }

    applyRemote(d) {
        this.social.onPoll(d);
        if (d.archived !== undefined) this.cfg.archived = d.archived;
        if (d.canEdit !== undefined && d.canEdit !== this.canEdit) this.setCanEdit(d.canEdit);
        const touched = [];
        if (d.full) {
            const keep = new Set(d.elements.map((e) => e.id));
            for (const id of [...this.els.keys()]) if (!keep.has(id) && !this.busyWith(id)) this.drop(id, false);
        }
        for (const raw of d.elements ?? []) {
            if (this.busyWith(raw.id)) continue;
            const el = this.normalize(raw);
            this.els.set(el.id, el);
            this.paint(el);
            touched.push(el);
        }
        for (const id of d.removed ?? []) if (!this.busyWith(id)) this.drop(id, false);
        if (touched.length) {
            this.renderer.measure(touched);
            touched.forEach((el) => this.refreshLinks(el.id));
            for (const id of [...this.sel]) if (!this.els.has(id)) this.sel.delete(id);
            this.ui({ empty: this.els.size === 0 });
            this.afterChange();
        } else if (d.removed?.length || d.full) {
            this.ui({ empty: this.els.size === 0 });
            this.afterChange();
        }
    }

    // ── Overview map ────────────────────────────────────────────────────────────────────────

    drawMinimap() {
        if (!this.showMinimap || !this.minimapCanvas || this.raf.mini) return;
        this.raf.mini = requestAnimationFrame(() => {
            this.raf.mini = 0;
            const c = this.minimapCanvas;
            const ctx = c.getContext('2d');
            const r = this.rect();
            const vp = { x: -this.view.x / this.view.k, y: -this.view.y / this.view.k, w: r.width / this.view.k, h: r.height / this.view.k };
            const all = [...this.els.values()];
            const box = union([...all, vp]);
            const pad = 40;
            const s = Math.min((c.width - 12) / (box.w + pad), (c.height - 12) / (box.h + pad));
            const ox = (c.width - box.w * s) / 2 - box.x * s;
            const oy = (c.height - box.h * s) / 2 - box.y * s;
            this.mini = { s, ox, oy };
            ctx.clearRect(0, 0, c.width, c.height);
            ctx.globalAlpha = 0.55;
            for (const el of all) {
                ctx.fillStyle = this.paintColor(el);
                ctx.fillRect(el.x * s + ox, el.y * s + oy, Math.max(2, el.w * s), Math.max(2, el.h * s));
            }
            ctx.globalAlpha = 1;
            ctx.strokeStyle = getComputedStyle(this.stage).getPropertyValue('--brand') || '#f08a24';
            ctx.lineWidth = 2;
            ctx.strokeRect(vp.x * s + ox, vp.y * s + oy, vp.w * s, vp.h * s);
        });
    }

    paintColor(el) {
        const hexOf = { yellow: '#ffd84d', orange: '#ff9f43', red: '#ff6b6b', pink: '#ff8ac4', purple: '#b388ff', blue: '#5aa9ff', teal: '#3ed6c4', green: '#7bd957', gray: '#aeb4c0', white: '#ffffff', black: '#2a2530' };
        if (el.type === 'frame') return 'rgba(140,140,150,.3)';
        const c = el.props.color ?? el.props.fill;
        if (hexOf[c]) return hexOf[c];
        if (/^#[0-9a-f]{6}$/i.test(c ?? '')) return c;
        return el.type === 'sticky' ? hexOf.yellow : '#8a8290';
    }

    onMinimap(e) {
        if (!this.mini) return;
        const r = this.minimapCanvas.getBoundingClientRect();
        const x = ((e.clientX - r.left) * this.minimapCanvas.width) / r.width;
        const y = ((e.clientY - r.top) * this.minimapCanvas.height) / r.height;
        this.centreOn((x - this.mini.ox) / this.mini.s, (y - this.mini.oy) / this.mini.s);
    }

    // ── Out of the Hub ──────────────────────────────────────────────────────────────────────

    exportJson() {
        exportJson(this.cfg.title, [...this.els.values()]);
        this.ui({ announce: this.t.exported });
    }

    async exportPng() {
        const cs = getComputedStyle(this.stage);
        const ok = await exportPng({
            title: this.cfg.title,
            elements: [...this.els.values()],
            get: (id) => this.els.get(id),
            assetUrl: this.assetUrl,
            font: getComputedStyle(document.body).fontFamily || 'sans-serif',
            ink: cs.color,
            paper: getComputedStyle(document.documentElement).getPropertyValue('--surface').trim() || '#ffffff',
        });
        this.ui({ announce: ok ? this.t.exported : this.t.empty_view });
    }
}
