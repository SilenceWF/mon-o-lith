// Meeting rooms: the calendar grid. Click or press Enter on a free slot to book it, drag across slots (mouse or
// pen) to pick a stretch, arrow keys move between slots. The booking sheet itself is a Livewire component that
// listens for the "booking-new" event.
import { Alpine, Livewire } from '../../vendor/livewire/livewire/dist/livewire.esm';

Alpine.data('roomGrid', () => ({
    drag: null,
    skipClick: false,

    slotOf(event) {
        return event.target.closest?.('[data-slot]') ?? null;
    },

    columnSlots(col) {
        return [...col.querySelectorAll('[data-slot]:not([disabled])')];
    },

    down(event) {
        // Touch keeps scrolling; a tap still works through the click handler.
        if (event.pointerType === 'touch' || event.button !== 0) return;
        const slot = this.slotOf(event);
        if (!slot || slot.disabled) return;
        this.drag = { col: slot.closest('[data-col]'), a: slot, b: slot };
    },

    move(event) {
        if (!this.drag) return;
        const under = document.elementFromPoint(event.clientX, event.clientY)?.closest?.('[data-slot]');
        if (!under || under.disabled || under.closest('[data-col]') !== this.drag.col || under === this.drag.b) return;
        this.drag.b = under;
        this.paint();
    },

    up() {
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
}));
