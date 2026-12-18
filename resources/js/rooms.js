// Meeting rooms: the calendar grid. Click or press Enter on a free slot to book it, drag across slots (mouse or
// pen) to pick a stretch, arrow keys move between slots. The booking sheet itself is a Livewire component that
// listens for the "booking-new" event.
import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';
import { toast } from './http';

// "2026-12-18T10:00" plus minutes, as the same kind of string. Times are local wall-clock times; plain arithmetic is enough.
const addMin = (stamp, minutes) => {
    const d = new Date(`${stamp}:00Z`);
    d.setUTCMinutes(d.getUTCMinutes() + minutes);
    return d.toISOString().slice(0, 16);
};
const clamp = (n, lo, hi) => Math.max(lo, Math.min(hi, n));

Alpine.data('roomGrid', () => ({
    drag: null,
    skipClick: false,
    ev: null, // a booking being dragged or resized
    justDragged: false,
    busy: false,

    init() {
        // A drag ends with a click on the booking; that click must not open it.
        this.$root.addEventListener('click', (event) => {
            if (this.justDragged) {
                event.stopPropagation();
                event.preventDefault();
            }
        }, true);
    },

    slotOf(event) {
        return event.target.closest?.('[data-slot]') ?? null;
    },

    columnSlots(col) {
        return [...col.querySelectorAll('[data-slot]:not([disabled])')];
    },

    down(event) {
        if (this.evDown(event)) return;
        // Touch keeps scrolling; a tap still works through the click handler.
        if (event.pointerType === 'touch' || event.button !== 0) return;
        const slot = this.slotOf(event);
        if (!slot || slot.disabled) return;
        this.drag = { col: slot.closest('[data-col]'), a: slot, b: slot };
    },

    move(event) {
        if (this.ev) return this.evMove(event);
        if (!this.drag) return;
        const under = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-slot]');
        if (!under || under.disabled || under.closest('[data-col]') !== this.drag.col || under === this.drag.b) return;
        this.drag.b = under;
        this.paint();
    },

    up() {
        if (this.ev) return this.evUp();
        const drag = this.drag;
        this.drag = null;
        if (!drag) return;
        this.clear(drag.col);
        if (drag.a === drag.b) return; // a plain click: handled by click()
        const slots = this.columnSlots(drag.col);
        const [first, last] = [drag.a, drag.b].sort((x, y) => slots.indexOf(x) - slots.indexOf(y));
        // Only free, uninterrupted slots in between count as one stretch.
        this.skipClick = true;
        setTimeout(() => (this.skipClick = false), 0);
        Livewire.dispatch('booking-new', { room: Number(first.dataset.room), start: first.dataset.start, end: last.dataset.end });
    },

    click(event) {
        if (this.skipClick) return;
        const slot = this.slotOf(event);
        if (!slot || slot.disabled) return;
        Livewire.dispatch('booking-new', { room: Number(slot.dataset.room), start: slot.dataset.start, end: slot.dataset.end });
    },

    // The selection is drawn into an element Livewire does not touch (wire:ignore), so polling cannot erase it.
    paint() {
        const { col, a, b } = this.drag;
        const layer = col.querySelector('[data-sel]');
        if (!layer) return;
        const slots = this.columnSlots(col);
        const [first, last] = [a, b].sort((x, y) => slots.indexOf(x) - slots.indexOf(y));
        let box = layer.firstElementChild;
        if (!box) {
            box = document.createElement('div');
            box.className = 'rg-sel';
            layer.appendChild(box);
        }
        box.style.top = `${first.offsetTop}px`;
        box.style.height = `${last.offsetTop + last.offsetHeight - first.offsetTop}px`;
    },

    clear(col) {
        col?.querySelector('[data-sel]')?.replaceChildren();
    },

    key(event) {
        if (this.evKey(event)) return;
        const slot = this.slotOf(event);
        if (!slot) return;
        const col = slot.closest('[data-col]');
        const cols = [...col.parentElement.querySelectorAll('[data-col]')].filter((c) => c.offsetParent !== null);
        const slots = this.columnSlots(col);
        const i = slots.indexOf(slot);
        let target = null;
        if (event.key === 'ArrowDown') target = slots[i + 1];
        if (event.key === 'ArrowUp') target = slots[i - 1];
        if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
            const next = cols[cols.indexOf(col) + (event.key === 'ArrowRight' ? 1 : -1)];
            target = next?.querySelector(`[data-slot][data-hour]:not([disabled])`) && [...next.querySelectorAll('[data-slot]:not([disabled])')].find((s) => s.dataset.start.slice(-5) === slot.dataset.start.slice(-5));
        }
        if (target) {
            event.preventDefault();
            target.focus();
        }
    },

    // ── Moving and resizing bookings ────────────────────────────────────────────────
    // Drag a booking you may edit to another time or room, or its bottom edge to change its length. Mouse and pen only
    // (touch keeps scrolling; use the booking sheet there). Alt + arrows do the same from the keyboard. The server
    // checks everything again (who may edit, opening hours, clashes, approval) and says why when it refuses.

    visibleCols() {
        return [...this.$root.querySelectorAll('[data-col]')].filter((c) => c.offsetParent !== null);
    },

    /** Minutes per row of a column. */
    step(slots) {
        return slots.length > 1 ? Math.round((new Date(`${slots[1].dataset.start}:00Z`) - new Date(`${slots[0].dataset.start}:00Z`)) / 60000) || 30 : 30;
    },

    evDown(event) {
        const el = event.target.closest?.('.rg-ev[data-movable]');
        if (!el || event.pointerType === 'touch' || event.button !== 0 || this.busy) return false;
        const rect = el.getBoundingClientRect();
        this.ev = {
            el, col: el.closest('[data-col]'), grip: !!event.target.closest('[data-grip]'), active: false, target: null,
            x: event.clientX, y: event.clientY, grab: event.clientY - rect.top,
            id: Number(el.dataset.id), room: Number(el.dataset.room), start: el.dataset.start, minutes: Number(el.dataset.minutes),
        };
        return true;
    },

    evMove(event) {
        const s = this.ev;
        if (!s.active) {
            if (Math.hypot(event.clientX - s.x, event.clientY - s.y) < 5) return;
            s.active = true;
            s.el.setAttribute('data-dragging', '');
            this.$root.classList.add('rg-dragging');
        }
        const under = this.visibleCols().find((c) => {
            const r = c.getBoundingClientRect();
            return event.clientX >= r.left && event.clientX < r.right;
        });
        const col = s.grip ? s.col : under ?? s.target?.col ?? s.col;
        const slots = [...col.querySelectorAll('[data-slot]')];
        if (!slots.length) return;
        const rect = col.getBoundingClientRect();
        const rowH = slots[0].offsetHeight || 1;
        const step = this.step(slots);

        let first;
        let last;
        let minutes = s.minutes;
        if (s.grip) {
            first = Math.max(0, slots.findIndex((sl) => sl.dataset.start >= s.start));
            last = clamp(Math.floor((event.clientY - rect.top) / rowH), first, slots.length - 1);
            minutes = (last - first + 1) * step;
        } else {
            const rows = Math.max(1, Math.round(s.minutes / step));
            const max = Math.max(0, slots.length - rows);
            first = clamp(Math.round((event.clientY - s.grab - rect.top) / rowH), 0, max);
            // A row the room does not accept next to one it does (rooms booked by the hour skip the half hours) snaps to
            // it. Further away it stays where it is, and the ghost turns red.
            if (slots[first].disabled) {
                const near = [first - 1, first + 1].find((i) => i >= 0 && i <= max && !slots[i].disabled);
                if (near !== undefined) first = near;
            }
            last = first + rows - 1;
        }
        const start = slots[first].dataset.start;
        const end = addMin(start, minutes);
        const invalid = s.grip ? slots[last].disabled : slots[first].disabled || end.slice(0, 10) !== start.slice(0, 10);
        s.target = { col, start, end, minutes, invalid, room: Number(slots[first].dataset.room) };

        this.$root.querySelectorAll('.rg-ghost').forEach((g) => g.remove());
        const ghost = document.createElement('div');
        ghost.className = 'rg-ghost';
        if (invalid) ghost.setAttribute('data-invalid', '');
        ghost.style.top = `${slots[first].offsetTop}px`;
        ghost.style.height = `${(last - first + 1) * rowH - 2}px`;
        ghost.textContent = `${start.slice(11)}–${end.slice(11)}`;
        col.querySelector('[data-sel]').appendChild(ghost);
    },

    stopDrag() {
        const s = this.ev;
        this.ev = null;
        this.$root.querySelectorAll('.rg-ghost').forEach((g) => g.remove());
        this.$root.classList.remove('rg-dragging');
        s?.el.removeAttribute('data-dragging');
        return s;
    },

    async evUp() {
        const s = this.stopDrag();
        if (!s?.active) return; // a plain click: the booking opens as usual
        this.justDragged = true;
        setTimeout(() => (this.justDragged = false), 0);
        const t = s.target;
        if (!t || t.invalid || (t.start === s.start && t.minutes === s.minutes && t.room === s.room)) return;
        await this.commit(s.id, t.room, t.start, t.end);
    },

    async commit(id, room, start, end) {
        if (this.busy) return;
        this.busy = true;
        try {
            const result = await this.$wire.moveBooking(id, room, start.slice(0, 10), start.slice(11), end.slice(11));
            if (result?.message) toast(result.message);
        } catch (e) {
            toast(window.__i18n?.error ?? 'Error');
        } finally {
            this.busy = false;
        }
    },

    /** Alt + arrows on a focused booking: up/down move by one row, left/right to the next column, with Shift up/down change the length. */
    evKey(event) {
        const el = event.target.closest?.('.rg-ev[data-movable]');
        if (!el || !event.altKey || !event.key.startsWith('Arrow')) return false;
        event.preventDefault();
        const id = Number(el.dataset.id);
        const room = Number(el.dataset.room);
        const start = el.dataset.start;
        const minutes = Number(el.dataset.minutes);
        const col = el.closest('[data-col]');
        const step = this.step([...col.querySelectorAll('[data-slot]')]);
        if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            const dir = event.key === 'ArrowUp' ? -1 : 1;
            if (event.shiftKey) {
                if (minutes + dir * step >= step) this.commit(id, room, start, addMin(start, minutes + dir * step));
            } else {
                const moved = addMin(start, dir * step);
                this.commit(id, room, moved, addMin(moved, minutes));
            }
            return true;
        }
        const cols = this.visibleCols();
        const next = cols[cols.indexOf(col) + (event.key === 'ArrowRight' ? 1 : -1)];
        const slot = next && [...next.querySelectorAll('[data-slot]')].find((sl) => sl.dataset.start.slice(11) === start.slice(11));
        if (slot) this.commit(id, Number(slot.dataset.room), slot.dataset.start, addMin(slot.dataset.start, minutes));
        return true;
    },
}));
