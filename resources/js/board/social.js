// Working together on a board beyond editing it: comments pinned to the canvas, dot voting and a laser pointer.
// Everything here is drawn in its own layer above the canvas (not inside the aria-hidden overlay: pins and the thread box
// are real buttons and fields). The server decides who may do what; this only shows it. Text from people is only ever
// inserted as text (textContent), never as HTML.
import { call } from './sync.js';

const VOTABLE = ['sticky', 'text', 'shape', 'image'];
const LASER_MS = 170;
const el = (tag, cls, text) => {
    const n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text !== undefined) n.textContent = text;
    return n;
};

export class Social {
    constructor(board, cfg, layer) {
        this.b = board;
        this.cfg = cfg;
        this.t = cfg.i18n.social ?? {};
        this.layer = layer;
        this.comments = [];
        this.votes = { open: false, per: 5, left: 5, mine: {}, totals: {} };
        this.hash = null;
        this.open = null; // id of the thread being read, or 'draft'
        this.draft = null;
        this.lasers = new Map();
        this.mine = null; // {x, y} while I am pointing
        this.sent = null;
        this.fast = null;
        this.pins = new Map();
        this.chips = new Map();
        this.raf = 0;

        this.pinLayer = el('div', 'bsoc-pins');
        this.chipLayer = el('div', 'bsoc-chips');
        this.laserLayer = el('div', 'bsoc-lasers');
        this.laserLayer.setAttribute('aria-hidden', 'true');
        this.layer.append(this.chipLayer, this.pinLayer, this.laserLayer);
        this.pop = null;
    }

    start() {
        this.refresh();
    }

    destroy() {
        clearTimeout(this.fast);
        cancelAnimationFrame(this.raf);
        this.pop?.remove();
        if (this.mine) call(this.cfg.urls.laser, 'POST', { x: null, y: null }).catch(() => {});
    }

    // ── Talking to the server ───────────────────────────────────────────────────────────────

    async refresh() {
        const res = await call(this.cfg.urls.social, 'GET').catch(() => null);
        if (res?.ok) this.apply(res.json);
    }

    async send(url, method, body) {
        let res;
        try {
            res = await call(url, method, body);
        } catch (e) {
            res = { ok: false, status: 0, json: null };
        }
        if (res.ok) {
            this.apply(res.json);
            return { ok: true };
        }
        const msg = res.json?.errors ? Object.values(res.json.errors).flat()[0] : res.json?.message;
        if (res.status === 403 || res.status === 404) this.refresh();

        return { ok: false, message: msg || this.t.failed };
    }

    apply(state) {
        if (!state) return;
        this.hash = state.hash;
        this.comments = state.comments ?? [];
        this.votes = state.votes ?? this.votes;
        const open = this.comments.filter((c) => !c.resolved).length;
        this.b.ui({ votes: { open: this.votes.open, left: this.votes.left, per: this.votes.per }, commentCount: open });
        if (this.open && this.open !== 'draft' && !this.comments.some((c) => c.id === this.open)) this.closePop(false);
        this.draw();
        if (this.open && this.open !== 'draft') this.drawPop();
    }

    /** Called with every answer of the board's poll: a changed fingerprint means somebody commented or voted. */
    onPoll(d) {
        if (d.social && d.social !== this.hash) this.refresh();
        if (Array.isArray(d.lasers)) this.setLasers(d.lasers);
    }

    // ── Drawing ─────────────────────────────────────────────────────────────────────────────

    layout() {
        if (this.raf) return;
        this.raf = requestAnimationFrame(() => {
            this.raf = 0;
            this.draw();
            this.placePop();
        });
    }

    draw() {
        this.drawPins();
        this.drawChips();
        this.drawLasers();
    }

    drawPins() {
        const seen = new Set();
        const list = this.draft ? [...this.comments, { id: 'draft', x: this.draft.x, y: this.draft.y, by: { initials: this.b.cfg.me.initials, color: this.b.cfg.me.id % 8 }, body: '', replies: [], resolved: false, draft: true }] : this.comments;
        for (const c of list) {
            if (c.resolved && this.open !== c.id) continue;
            seen.add(c.id);
            let node = this.pins.get(c.id);
            if (!node) {
                node = el('button', 'bpin');
                node.type = 'button';
                node.append(el('span'));
                node.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.toggle(c.id);
                });
                this.pinLayer.append(node);
                this.pins.set(c.id, node);
            }
            const n = c.replies?.length ?? 0;
            node.firstChild.textContent = c.by.initials;
            node.style.setProperty('--cc', `var(--bp${c.by.color})`);
            node.classList.toggle('is-open', this.open === c.id);
            node.classList.toggle('is-resolved', !!c.resolved);
            node.dataset.count = n ? String(n + 1) : '';
            node.setAttribute('aria-label', c.draft ? this.t.new_comment : `${this.t.comment_by.replace(':name', c.by.name)}: ${c.body.slice(0, 60)}${n ? `, ${n} ${this.t.replies}` : ''}`);
            node.setAttribute('aria-expanded', this.open === c.id ? 'true' : 'false');
            const s = this.b.toScreen(c.x, c.y);
            node.style.transform = `translate(${s.x}px, ${s.y}px)`;
        }
        for (const [id, node] of this.pins) {
            if (!seen.has(id)) {
                node.remove();
                this.pins.delete(id);
            }
        }
    }

    drawChips() {
        const showing = this.votes.open || Object.keys(this.votes.totals).length > 0;
        const seen = new Set();
        if (showing) {
            const r = this.b.rect();
            for (const item of this.b.els.values()) {
                if (!VOTABLE.includes(item.type)) continue;
                const total = this.votes.totals[item.id] ?? 0;
                if (!this.votes.open && total === 0) continue;
                const s = this.b.toScreen(item.x + item.w, item.y);
                if (s.x < -40 || s.y < -40 || s.x > r.width + 40 || s.y > r.height + 40) continue;
                seen.add(item.id);
                let node = this.chips.get(item.id);
                if (!node) {
                    node = el('button', 'vchip');
                    node.type = 'button';
                    node.addEventListener('click', (e) => {
                        e.stopPropagation();
                        this.vote(item.id, e.shiftKey || e.altKey ? -1 : 1);
                    });
                    node.addEventListener('contextmenu', (e) => {
                        e.preventDefault();
                        this.vote(item.id, -1);
                    });
                    this.chipLayer.append(node);
                    this.chips.set(item.id, node);
                }
                const mine = this.votes.mine[item.id] ?? 0;
                node.textContent = total > 0 ? String(total) : '+';
                node.classList.toggle('is-mine', mine > 0);
                node.classList.toggle('is-zero', total === 0);
                node.disabled = !this.votes.open;
                node.setAttribute('aria-label', `${this.t.votes_on.replace(':count', total)}${this.votes.open ? `. ${this.t.vote_hint}` : ''}`);
                node.style.transform = `translate(${s.x}px, ${s.y}px)`;
            }
        }
        for (const [id, node] of this.chips) {
            if (!seen.has(id)) {
                node.remove();
                this.chips.delete(id);
            }
        }
    }

    // ── Comments ────────────────────────────────────────────────────────────────────────────

    /** The comment tool: a click on the canvas puts down a pin and opens the box to write in. */
    place(w) {
        this.draft = { x: w.x, y: w.y };
        this.open = 'draft';
        this.draw();
        this.drawPop();
    }

    toggle(id) {
        if (this.open === id) return this.closePop();
        if (id !== 'draft') this.draft = null;
        this.open = id;
        this.draw();
        this.drawPop();
        return undefined;
    }

    closePop(refocus = true) {
        this.open = null;
        this.draft = null;
        this.pop?.remove();
        this.pop = null;
        this.draw();
        if (refocus) this.b.viewport.focus({ preventScroll: true });
    }

    drawPop() {
        const thread = this.open === 'draft' ? null : this.comments.find((c) => c.id === this.open);
        if (this.open !== 'draft' && !thread) return;
        const keepText = this.pop?.querySelector('textarea')?.value ?? '';
        const hadFocus = this.pop?.contains(document.activeElement);
        this.pop?.remove();

        const pop = el('div', 'bpop glass-strong');
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-label', this.t.thread);
        pop.addEventListener('pointerdown', (e) => e.stopPropagation());
        pop.addEventListener('keydown', (e) => {
            e.stopPropagation();
            if (e.key === 'Escape') this.closePop();
        });

        const head = el('div', 'bpop-head');
        head.append(el('strong', '', thread ? this.t.thread : this.t.new_comment));
        const close = el('button', 'bpop-x');
        close.type = 'button';
        close.setAttribute('aria-label', this.t.close);
        close.textContent = '×';
        close.addEventListener('click', () => this.closePop());
        head.append(close);
        pop.append(head);

        const msg = el('p', 'bpop-msg');
        msg.setAttribute('role', 'alert');
        const note = (m) => (msg.textContent = m ?? '');

        if (thread) {
            const list = el('div', 'bpop-list');
            for (const c of [thread, ...thread.replies]) list.append(this.commentNode(c, note, c === thread));
            pop.append(list);
        }

        const box = el('textarea', 'bpop-box');
        box.rows = 2;
        box.maxLength = 1000;
        box.placeholder = thread ? this.t.reply_placeholder : this.t.placeholder;
        box.setAttribute('aria-label', thread ? this.t.reply_placeholder : this.t.placeholder);
        box.value = keepText;
        const sendBtn = el('button', 'bpop-send btn-primary btn-sm', thread ? this.t.reply : this.t.send);
        sendBtn.type = 'button';
        const submit = async () => {
            const body = box.value.trim();
            if (!body) return;
            sendBtn.disabled = true;
            const payload = thread ? { body, parent: thread.id } : { body, x: this.draft.x, y: this.draft.y };
            box.value = ''; // gone from the box at once; it comes back if it could not be sent
            const res = await this.send(this.cfg.urls.comments, 'POST', payload);
            sendBtn.disabled = false;
            if (!res.ok) {
                const again = this.pop?.querySelector('textarea');
                if (again && !again.value) again.value = body;
                return this.pop?.querySelector('.bpop-msg') && (this.pop.querySelector('.bpop-msg').textContent = res.message);
            }
            if (!thread) {
                // the draft became a real comment: open it
                const mine = this.comments.filter((c) => c.mine).sort((a, b) => b.id - a.id)[0];
                this.draft = null;
                this.open = mine ? mine.id : null;
                this.draw();
                this.drawPop();
            }
            return undefined;
        };
        sendBtn.addEventListener('click', submit);
        box.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
                e.preventDefault();
                submit();
            }
        });
        const row = el('div', 'bpop-row');
        if (thread?.canResolve) {
            const res = el('button', 'btn-ghost btn-sm', thread.resolved ? this.t.reopen : this.t.resolve);
            res.type = 'button';
            res.addEventListener('click', async () => {
                const r = await this.send(this.cfg.urls.comments + `/${thread.id}`, 'PATCH', { resolved: !thread.resolved });
                if (!r.ok) note(r.message);
                else if (!thread.resolved) this.closePop();
            });
            row.append(res);
        }
        row.append(el('span', 'grow'), sendBtn);
        pop.append(box, msg, row);

        this.layer.append(pop);
        this.pop = pop;
        this.placePop();
        if (!thread || hadFocus || keepText) box.focus({ preventScroll: true });
    }

    commentNode(c, note, isRoot) {
        const art = el('article', 'bc');
        const who = el('span', 'board-avatar', c.by.initials);
        who.style.setProperty('--cc', `var(--bp${c.by.color})`);
        who.setAttribute('aria-hidden', 'true');
        const meta = el('div', 'bc-meta');
        meta.append(el('strong', '', c.by.name), el('span', '', this.when(c.at)));
        const body = el('p', 'bc-body', c.body); // text, never HTML
        const bar = el('div', 'bc-bar');
        if (c.mine) bar.append(this.link(this.t.edit, () => this.edit(c, body, note)));
        if (c.canDelete) {
            bar.append(this.link(this.t.delete, async () => {
                if (isRoot && c.id && !window.confirm(this.t.delete_confirm)) return;
                const r = await this.send(this.cfg.urls.comments + `/${c.id}`, 'DELETE');
                if (!r.ok) note(r.message);
            }));
        }
        const top = el('div', 'bc-top');
        top.append(who, meta);
        art.append(top, body, bar);

        return art;
    }

    link(text, fn) {
        const b = el('button', 'bc-link', text);
        b.type = 'button';
        b.addEventListener('click', fn);

        return b;
    }

    edit(c, bodyNode, note) {
        const box = el('textarea', 'bpop-box');
        box.value = c.body;
        box.maxLength = 1000;
        box.rows = 2;
        const save = el('button', 'btn-primary btn-sm', this.t.save);
        save.type = 'button';
        save.addEventListener('click', async () => {
            const r = await this.send(this.cfg.urls.comments + `/${c.id}`, 'PATCH', { body: box.value });
            if (!r.ok) note(r.message);
        });
        bodyNode.replaceWith(box);
        box.after(save);
        box.focus();
    }

    when(iso) {
        try {
            return new Date(iso).toLocaleString(document.documentElement.lang || undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        } catch (e) {
            return '';
        }
    }

    placePop() {
        if (!this.pop || !this.open) return;
        const at = this.open === 'draft' ? this.draft : this.comments.find((c) => c.id === this.open);
        if (!at) return;
        const s = this.b.toScreen(at.x, at.y);
        const r = this.b.rect();
        const w = this.pop.offsetWidth || 300;
        const h = this.pop.offsetHeight || 200;
        const left = Math.max(8, Math.min(r.width - w - 8, s.x + 22));
        const top = Math.max(8, Math.min(r.height - h - 8, s.y - 36));
        this.pop.style.transform = `translate(${left}px, ${top}px)`;
    }

    /** Jump to the next comment nobody has settled yet. */
    next() {
        const open = this.comments.filter((c) => !c.resolved);
        if (!open.length) return;
        const i = open.findIndex((c) => c.id === this.open);
        const c = open[(i + 1) % open.length];
        this.b.centreOn(c.x, c.y);
        this.draft = null;
        this.open = c.id;
        this.draw();
        this.drawPop();
    }

    // ── Dot voting ──────────────────────────────────────────────────────────────────────────

    async vote(eid, delta) {
        if (!this.votes.open) return;
        const r = await this.send(this.cfg.urls.votes, 'POST', { eid, delta });
        if (!r.ok) this.b.ui({ announce: r.message });
    }

    async session(action, per) {
        const r = await this.send(this.cfg.urls.voteSession, 'POST', { action, per });
        if (!r.ok) this.b.ui({ announce: r.message });
    }

    // ── Laser pointer ───────────────────────────────────────────────────────────────────────

    /** The laser tool is on and the pointer moved. */
    point(w) {
        this.mine = w;
        this.paintMine();
        this.speed();
    }

    stopPointing() {
        if (!this.mine) return;
        this.mine = null;
        this.mineNode?.remove();
        this.mineNode = null;
        this.sent = null;
        call(this.cfg.urls.laser, 'POST', { x: null, y: null }).catch(() => {});
    }

    paintMine() {
        if (!this.mine) return;
        this.mineNode ??= this.laserLayer.appendChild(el('div', 'blaser is-mine'));
        const s = this.b.toScreen(this.mine.x, this.mine.y);
        this.mineNode.style.transform = `translate(${s.x}px, ${s.y}px)`;
    }

    setLasers(list) {
        const now = performance.now();
        for (const p of list) {
            const known = this.lasers.get(p.id) ?? { node: null };
            known.p = p;
            known.seen = now;
            this.lasers.set(p.id, known);
        }
        const ids = new Set(list.map((p) => p.id));
        for (const [id, l] of this.lasers) {
            if (!ids.has(id) && now - l.seen > 600) {
                l.node?.remove();
                this.lasers.delete(id);
            }
        }
        this.drawLasers();
        if (this.lasers.size) this.speed();
    }

    drawLasers() {
        for (const l of this.lasers.values()) {
            if (!l.node) {
                l.node = el('div', 'blaser');
                l.node.append(el('span', 'blaser-name'));
                this.laserLayer.append(l.node);
            }
            l.node.style.setProperty('--cc', `var(--bp${l.p.color})`);
            l.node.firstChild.textContent = l.p.name;
            const s = this.b.toScreen(l.p.x, l.p.y);
            l.node.style.transform = `translate(${s.x}px, ${s.y}px)`;
        }
        this.paintMine();
    }

    /** While anybody is pointing (me or somebody else) ask often; otherwise the normal poll is enough. */
    speed() {
        if (this.fast) return; // already going: this.fast stays set for the whole of a round, so there is only ever one loop
        this.fast = setTimeout(() => this.tick(), 0);
    }

    async tick() {
        if (!this.mine && !this.lasers.size) {
            this.fast = null;
            return;
        }
        let body = {};
        if (this.mine) {
            body = { x: Math.round(this.mine.x * 10) / 10, y: Math.round(this.mine.y * 10) / 10 }; // also keeps it alive when it does not move
            this.sent = { ...this.mine };
        }
        const res = await call(this.cfg.urls.laser, 'POST', body).catch(() => null);
        if (res?.ok) this.setLasers(res.json.lasers ?? []);
        this.fast = this.mine || this.lasers.size ? setTimeout(() => this.tick(), LASER_MS) : null;
    }
}
