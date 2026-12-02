/**
 * Resizing a home page panel by dragging its corner (finance feedback of 2026-12-02: like other programs). While the
 * corner is dragged the panel shows the size it will take, snapped to a third, half, two thirds or the full width of
 * the desk; letting go keeps it (Home::setSize). Right-to-left pages measure from the panel's right edge.
 */
const SIZES = [
    ['third', 1 / 3],
    ['half', 1 / 2],
    ['two_thirds', 2 / 3],
    ['full', 1],
];

document.addEventListener('alpine:init', () => {
    window.Alpine.data('deskResize', (panel, size) => ({
        resizing: false,
        preview: size,

        start(event) {
            const grid = this.$root.closest('[data-desk-grid]');
            const box = this.$root.getBoundingClientRect();

            if (! grid) {
                return;
            }

            event.preventDefault();
            this.resizing = true;
            const width = grid.getBoundingClientRect().width;
            const rtl = getComputedStyle(this.$root).direction === 'rtl';

            const move = (moving) => {
                const span = rtl ? box.right - moving.clientX : moving.clientX - box.left;
                const share = Math.max(0, span) / width;
                this.preview = SIZES.reduce((best, [name, part]) => (Math.abs(part - share) < Math.abs(best[1] - share) ? [name, part] : best), SIZES[0])[0];
            };

            const stop = () => {
                window.removeEventListener('pointermove', move);
                window.removeEventListener('pointerup', stop);
                this.resizing = false;

                if (this.preview !== size) {
                    this.$wire.setSize(panel, this.preview);
                }
            };

            window.addEventListener('pointermove', move);
            window.addEventListener('pointerup', stop);
        },
    }));
});
