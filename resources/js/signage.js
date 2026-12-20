// Wall displays (see App\Livewire\Screens\Show): every slide is in the page and this only turns through them. Livewire refreshes
// the data underneath every half minute and keeps this component's state, so the slide that is showing stays put.
export default () => ({
    i: 0,
    timer: null,
    init() {
        const next = () => {
            const n = this.$root.querySelectorAll('[data-slide]').length;
            this.i = n > 1 ? (this.i + 1) % n : 0;
            this.timer = setTimeout(next, this.seconds());
        };
        this.timer = setTimeout(next, this.seconds());
    },
    destroy() {
        clearTimeout(this.timer);
    },
    seconds() {
        return Math.max(5, Number(this.$root.dataset.seconds) || 12) * 1000;
    },
    get count() {
        return this.$root.querySelectorAll('[data-slide]').length;
    },
});
