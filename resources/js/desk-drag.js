/**
 * Moving the home page's panels (finance feedback of 2026-12-02, after HC Tracking's desk-grid.js): the panel's whole
 * header bar is its handle. A mouse picks the panel up after a few pixels of travel; touch and pen pick it up after a
 * short press and hold, so a swipe still scrolls. While it is carried, a label follows the pointer and the panel it is
 * over is outlined; letting go there puts it in that panel's place (Home::sortPanels). Esc puts it back.
 *
 * Delegated from the document, so the panels Livewire re-renders keep working. The buttons in the bar keep working
 * as buttons: a press on one never picks the panel up.
 */

const moveThreshold = 6;
const holdDelay = 350;
const interactive = 'a, button, input, select, textarea, label, [role="menu"], [role="menuitem"], [data-flux-dropdown]';

let move = null;

function panelOf(target) {
    return target instanceof Element ? target.closest('[data-desk-grid] > [data-desk-panel]') : null;
}

function panelsIn(grid) {
    return [...grid.querySelectorAll(':scope > [data-desk-panel]')];
}

/** The Livewire page the grid belongs to (the home page), to tell it where the panel went. */
function hostOf(grid) {
    const host = grid.closest('[wire\\:id]');

    return host ? window.Livewire?.find(host.getAttribute('wire:id')) : null;
}

function pickUp() {
    if (! move) {
        return;
    }

    clearTimeout(move.hold);
    move.active = true;
    move.panel.dataset.dragging = '';
    document.documentElement.dataset.deskDragging = '';

    move.ghost = document.createElement('div');
    move.ghost.className = 'desk-ghost';
    move.ghost.textContent = move.panel.dataset.title ?? '';
    document.body.appendChild(move.ghost);
    follow();
}

function follow() {
    if (! move?.ghost) {
        return;
    }

    move.ghost.style.transform = `translate(${move.x + 14}px, ${move.y + 14}px)`;

    const target = panelOf(document.elementFromPoint(move.x, move.y));
    const over = target && target !== move.panel && target.parentElement === move.grid ? target : null;

    if (over !== move.over) {
        move.over?.removeAttribute('data-drop-target');
        over?.setAttribute('data-drop-target', '');
        move.over = over;
    }
}

function endMove(drop) {
    if (! move) {
        return;
    }

    const { panel, grid, over, active } = move;
    clearTimeout(move.hold);
    move.ghost?.remove();
    over?.removeAttribute('data-drop-target');
    delete panel.dataset.dragging;
    delete document.documentElement.dataset.deskDragging;
    move = null;

    if (drop && active && over) {
        const position = panelsIn(grid).indexOf(over);
        hostOf(grid)?.sortPanels(panel.dataset.deskPanel, position);
    }
}

document.addEventListener('pointerdown', (event) => {
    const handle = event.target instanceof Element ? event.target.closest('[data-desk-handle]') : null;
    const panel = handle ? panelOf(handle) : null;

    if (! panel || event.button !== 0 || move || event.target.closest(interactive)) {
        return;
    }

    move = {
        panel,
        grid: panel.parentElement,
        pointer: event.pointerType,
        startX: event.clientX,
        startY: event.clientY,
        x: event.clientX,
        y: event.clientY,
        active: false,
        hold: 0,
        over: null,
        ghost: null,
    };

    if (event.pointerType !== 'mouse') {
        move.hold = setTimeout(() => move && ! move.active && pickUp(), holdDelay);
    }
});

document.addEventListener('pointermove', (event) => {
    if (! move) {
        return;
    }

    // The button was let go outside the window: the panel is put down, not left stuck to the pointer.
    if (event.pointerType === 'mouse' && event.buttons === 0) {
        endMove(false);

        return;
    }

    move.x = event.clientX;
    move.y = event.clientY;

    if (! move.active) {
        const travelled = Math.hypot(event.clientX - move.startX, event.clientY - move.startY);

        if (move.pointer === 'mouse' && travelled > moveThreshold) {
            pickUp();
        } else if (move.pointer !== 'mouse' && travelled > 10) {
            endMove(false);
        }

        return;
    }

    event.preventDefault();
    follow();
});

// Once a panel is held on touch, the finger moves it instead of the page.
document.addEventListener('touchmove', (event) => {
    if (move?.active) {
        event.preventDefault();
    }
}, { passive: false });

document.addEventListener('pointerup', () => endMove(true));
document.addEventListener('pointercancel', () => endMove(false));
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        endMove(false);
    }
});
