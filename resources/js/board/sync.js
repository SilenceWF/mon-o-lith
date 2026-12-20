// Keeping the board in step with the server: changes are saved in small batches, other people's changes come from
// asking "what is new since revision N". No sockets: a poll every few seconds while the tab is visible (faster when
// somebody else is on the board). The last save of an item wins.

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';

export async function call(url, method, body) {
    const res = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
        body: body ? JSON.stringify(body) : undefined,
        keepalive: method === 'POST' && body && JSON.stringify(body).length < 60000,
    });
    let json = null;
    try {
        json = await res.json();
    } catch (e) {
        /* empty or not JSON */
    }
    return { ok: res.ok, status: res.status, json };
}

export class Sync {
    /**
     * @param {{urls: {changes: string}, rev: number, pollSeconds: number}} cfg
     * @param {{apply: Function, status: Function, people: Function, pointer: Function, lost: Function, readonly: Function, rejected: Function}} hooks
     */
    constructor(cfg, hooks) {
        this.cfg = cfg;
        this.hooks = hooks;
        this.rev = cfg.rev;
        this.pending = new Map();
        this.inflight = null;
        this.timer = null;
        this.pollTimer = null;
        this.failures = 0;
        this.stopped = false;
        this.others = false;
        this.onVisible = () => {
            if (!document.hidden) this.pollSoon(0);
        };
        this.onUnload = (e) => {
            if (this.pending.size || this.inflight) {
                this.flush(true);
                e.preventDefault();
                e.returnValue = '';
            }
        };
    }

    start() {
        document.addEventListener('visibilitychange', this.onVisible);
        window.addEventListener('beforeunload', this.onUnload);
        window.addEventListener('online', this.onVisible);
        this.pollSoon(this.interval());
    }

    stop() {
        this.stopped = true;
        clearTimeout(this.timer);
        clearTimeout(this.pollTimer);
        document.removeEventListener('visibilitychange', this.onVisible);
        window.removeEventListener('beforeunload', this.onUnload);
        window.removeEventListener('online', this.onVisible);
        if (this.pending.size) this.flush(true);
    }

    /** Is there a change of this item that the server has not confirmed? */
    dirty(id) {
        return this.pending.has(id) || (this.inflight?.has(id) ?? false);
    }

    get busy() {
        return this.pending.size > 0 || this.inflight !== null;
    }

    queue(op) {
        if (this.stopped) return;
        this.pending.set(op.id, op);
        this.hooks.status('saving');
        this.schedule(450);
    }

    schedule(ms) {
        if (this.timer || this.stopped) return;
        this.timer = setTimeout(() => {
            this.timer = null;
            this.flush();
        }, ms);
    }

    async flush(leaving = false) {
        if (this.inflight || !this.pending.size) return;
        const batch = new Map([...this.pending].slice(0, 300));
        batch.forEach((_, id) => this.pending.delete(id));
        this.inflight = batch;

        let res;
        try {
            res = await call(this.cfg.urls.changes, 'POST', { since: this.rev, ops: [...batch.values()] });
        } catch (e) {
            res = { ok: false, status: 0, json: null };
        }
        this.inflight = null;

        if (res.status === 404) return this.hooks.lost();
        if (res.status === 403) {
            this.pending.clear();
            return this.hooks.readonly();
        }
        if (res.status === 401 || res.status === 419) {
            batch.forEach((op, id) => !this.pending.has(id) && this.pending.set(id, op));
            window.dispatchEvent(new CustomEvent('hub:signin'));
            return this.hooks.status('error');
        }
        if (!res.ok) {
            // Put it back (newer edits of the same item stay) and try again, a little later each time.
            batch.forEach((op, id) => !this.pending.has(id) && this.pending.set(id, op));
            this.failures++;
            this.hooks.status(res.status === 0 ? 'offline' : 'error');
            if (!leaving) this.schedule(Math.min(20000, 1500 * 2 ** Math.min(this.failures, 4)));
            return undefined;
        }

        this.failures = 0;
        const d = res.json;
        this.rev = Math.max(this.rev, d.rev);
        this.hooks.apply(d);
        this.hooks.people(d.people ?? []);
        if (d.rejected?.length) this.hooks.rejected(d.rejected);

        if (this.pending.size) this.schedule(this.pending.size > 60 ? 0 : 200);
        else this.hooks.status('saved');
        return undefined;
    }

    interval() {
        const base = this.others ? 1500 : Math.max(2, this.cfg.pollSeconds) * 1000;
        return this.failures ? Math.min(30000, base * 2 ** Math.min(this.failures, 4)) : base;
    }

    pollSoon(ms) {
        if (this.stopped) return;
        clearTimeout(this.pollTimer);
        this.pollTimer = setTimeout(async () => {
            if (!document.hidden && !this.inflight) await this.pull();
            this.pollSoon(this.interval());
        }, ms);
    }

    async pull() {
        const pointer = this.hooks.pointer();
        const q = new URLSearchParams({ since: String(this.rev) });
        if (pointer) {
            q.set('x', pointer.x.toFixed(1));
            q.set('y', pointer.y.toFixed(1));
        }
        let res;
        try {
            res = await call(`${this.cfg.urls.changes}?${q}`, 'GET');
        } catch (e) {
            res = { ok: false, status: 0, json: null };
        }
        if (res.status === 404) return this.hooks.lost();
        if (!res.ok) {
            this.failures++;
            if (!this.busy) this.hooks.status(res.status === 0 ? 'offline' : 'error');
            return undefined;
        }
        if (this.failures) {
            this.failures = 0;
            if (!this.busy) this.hooks.status('saved');
        }
        const d = res.json;
        this.hooks.people(d.people ?? []);
        this.others = (d.people ?? []).length > 0;
        // A slow answer to an old question must not move us backwards.
        if (d.full || d.rev >= this.rev) {
            this.rev = d.rev;
            this.hooks.apply(d);
        } else {
            this.hooks.apply({ ...d, elements: [], removed: [] });
        }
        return undefined;
    }
}
