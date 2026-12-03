@php
    // Each menu group's icon for its tabs (the side menu's icons), the home page's and "other" for a page outside the menu.
    $tabIcons = ['home' => 'home', 'chart' => 'book-open', 'other' => 'document'] + (array) config('navigation.icons');
@endphp

{{--
    Tabs like a browser's (finance request of 2026-12-03, in the manner of Chrome), with a split screen. Its look and its
    behaviour are written here, in the page itself, so they never depend on a rebuilt front end; kept across pages by
    @persist in the layout.

    - A normal click opens a page in the tab on screen; a middle click on a link, or "+", opens a new tab.
    - Tabs can be pinned, dragged to another place, closed with × or a middle click, and reopened from the menu.
    - Split screen: a second page beside the first, in its own pane with its own tabs, resized by its edge. A tab moves
      between the two sides by dragging it onto the other side's tabs or onto the side itself, or from its menu
      (finance request of 2026-12-03); closing the split screen brings its tabs back.
    - The side last clicked is "in focus" (the other one looks quieter): the side menu opens its pages there. The split screen's
      pages stay loaded while you work, so moving between its tabs does not load them again.
    - Dragging follows the pointer: the other tabs slide aside, and a red line shows where it lands on the other side.
    - Alt+Shift+→ / ← moves to the next / previous tab, Alt+Shift+W closes it, Alt+Shift+N opens a new one,
      Alt+Shift+S opens or closes the split screen.
--}}
<style>
    .ct-bar { position: relative; display: flex; align-items: flex-end; gap: 0; min-height: 2.6rem; padding: 0.4rem 0.5rem 0; background: var(--color-secondary-soft); user-select: none; }
    .dark .ct-bar { background: var(--color-surface-1); }
    .ct-strip { display: flex; min-width: 0; flex: 1; align-items: flex-end; overflow: hidden; }
    .ct-tab { position: relative; display: flex; touch-action: none; min-width: 2.75rem; height: 2.15rem; flex: 0 1 14.5rem; align-items: center; gap: 0.5rem; border-radius: 0.7rem 0.7rem 0 0; padding-inline: 0.75rem 0.4rem; font-size: 0.8rem; color: var(--color-secondary-medium); cursor: default; transition: background-color 0.15s, color 0.15s, flex-basis 0.18s ease, min-width 0.18s ease, opacity 0.18s ease, padding 0.18s ease; }
    .dark .ct-tab { color: var(--color-ink-muted); }
    .ct-tab:hover:not([data-active]) { background: rgb(255 255 255 / 0.55); color: var(--color-secondary-dark); }
    .dark .ct-tab:hover:not([data-active]) { background: rgb(255 255 255 / 0.06); color: var(--color-ink); }
    .ct-tab[data-active] { z-index: 2; background: var(--color-ground); color: var(--color-secondary-dark); font-weight: 600; }
    .dark .ct-tab[data-active] { background: var(--color-surface-0); color: var(--color-ink); }
    /* The active tab flows into the page with two curved feet, as in Chrome. */
    .ct-tab[data-active]::before, .ct-tab[data-active]::after { content: ''; position: absolute; bottom: 0; width: 0.7rem; height: 0.7rem; pointer-events: none; }
    .ct-tab[data-active]::before { inset-inline-start: -0.7rem; background: radial-gradient(circle at 0 0, transparent 0.7rem, var(--color-ground) 0.72rem); }
    .ct-tab[data-active]::after { inset-inline-end: -0.7rem; background: radial-gradient(circle at 100% 0, transparent 0.7rem, var(--color-ground) 0.72rem); }
    [dir='rtl'] .ct-tab[data-active]::before { background: radial-gradient(circle at 100% 0, transparent 0.7rem, var(--color-ground) 0.72rem); }
    [dir='rtl'] .ct-tab[data-active]::after { background: radial-gradient(circle at 0 0, transparent 0.7rem, var(--color-ground) 0.72rem); }
    .dark .ct-tab[data-active]::before, .dark .ct-tab[data-active]::after { --color-ground: var(--color-surface-0); }
    /* A thin line between two tabs at rest. */
    .ct-tab:not([data-active]) .ct-sep { position: absolute; inset-inline-end: 0; top: 30%; height: 40%; width: 1px; background: var(--color-secondary-light); opacity: 0.55; }
    .ct-tab:hover .ct-sep, .ct-tab:has(+ .ct-tab[data-active]) .ct-sep, .ct-tab:has(+ .ct-tab:hover) .ct-sep { opacity: 0; }
    .ct-icon { display: grid; width: 1rem; height: 1rem; flex-shrink: 0; place-items: center; color: var(--color-primary); }
    .dark .ct-icon { color: var(--color-brand-text); }
    .ct-title { min-width: 0; flex: 1; overflow: hidden; white-space: nowrap; -webkit-mask-image: linear-gradient(to right, #000 78%, transparent); mask-image: linear-gradient(to right, #000 78%, transparent); }
    [dir='rtl'] .ct-title { -webkit-mask-image: linear-gradient(to left, #000 78%, transparent); mask-image: linear-gradient(to left, #000 78%, transparent); }
    .ct-close { display: grid; width: 1.3rem; height: 1.3rem; flex-shrink: 0; place-items: center; border: 0; border-radius: 9999px; background: transparent; color: inherit; cursor: pointer; opacity: 0.75; }
    .ct-close:hover { background: var(--color-secondary-soft); opacity: 1; }
    .dark .ct-close:hover { background: rgb(255 255 255 / 0.1); }
    .ct-tab[data-pinned] { flex: 0 0 2.75rem; justify-content: center; padding: 0; }
    .ct-tab[data-dragging] { opacity: 0.3; }
    .ct-fresh { animation: ct-in 0.2s ease-out; }
    .ct-closing { flex-basis: 0 !important; min-width: 0 !important; padding: 0 !important; opacity: 0; overflow: hidden; }
    @keyframes ct-in { from { flex-basis: 0; min-width: 0; opacity: 0; } }
    .ct-spin { width: 0.9rem; height: 0.9rem; border: 2px solid currentColor; border-inline-end-color: transparent; border-radius: 9999px; animation: ct-spin 0.7s linear infinite; }
    @keyframes ct-spin { to { transform: rotate(360deg); } }
    .ct-tool { display: grid; width: 1.9rem; height: 1.9rem; flex-shrink: 0; place-items: center; margin-bottom: 0.15rem; border: 0; border-radius: 9999px; background: transparent; color: var(--color-secondary-medium); cursor: pointer; }
    .ct-tool:hover { background: rgb(255 255 255 / 0.6); color: var(--color-secondary-dark); }
    .dark .ct-tool { color: var(--color-ink-muted); }
    .dark .ct-tool:hover { background: rgb(255 255 255 / 0.08); color: var(--color-ink); }
    .ct-tool[data-on] { background: var(--color-ground); color: var(--color-primary); }
    .ct-menu { position: fixed; z-index: 70; width: 15rem; overflow: hidden; border: 1px solid var(--color-secondary-soft); border-radius: 0.75rem; background: var(--color-white); padding: 0.3rem; font-size: 0.85rem; box-shadow: 0 10px 30px rgb(16 24 40 / 0.16); }
    .dark .ct-menu { border-color: var(--color-line); background: var(--color-surface-2); }
    .ct-menu button { display: flex; width: 100%; align-items: center; justify-content: space-between; gap: 0.75rem; border: 0; border-radius: 0.5rem; background: transparent; padding: 0.4rem 0.6rem; color: var(--color-secondary-dark); text-align: start; cursor: pointer; }
    .dark .ct-menu button { color: var(--color-ink); }
    .ct-menu button:hover:not(:disabled) { background: var(--color-surface-2); }
    .dark .ct-menu button:hover:not(:disabled) { background: rgb(255 255 255 / 0.06); }
    .ct-menu button:disabled { opacity: 0.4; cursor: default; }
    .ct-menu hr { margin: 0.25rem 0; border: 0; border-top: 1px solid var(--color-secondary-soft); }
    .ct-kbd { font-size: 0.7rem; color: var(--color-secondary-light); }
    /* The split screen: the second page in a pane at the end of the screen, resized by its edge. */
    .ct-split { position: fixed; top: var(--ct-split-top, 4rem); bottom: 0; inset-inline-end: 0; z-index: 30; display: flex; width: var(--ct-split-w, 45vw); flex-direction: column; border-inline-start: 1px solid var(--color-secondary-soft); background: var(--color-ground); box-shadow: 0 0 24px rgb(16 24 40 / 0.08); }
    .dark .ct-split { border-color: var(--color-line); background: var(--color-surface-0); }
    .ct-split-head { display: flex; min-height: 2.6rem; flex-shrink: 0; align-items: flex-end; gap: 0.25rem; padding: 0.4rem 0.4rem 0; background: var(--color-secondary-soft); }
    .ct-split-head .ct-tab { height: 2rem; flex-basis: 11rem; }
    .ct-split-head .ct-strip { padding-inline-start: 0.4rem; }
    .dark .ct-split-head { background: var(--color-surface-1); color: var(--color-ink); }
    .ct-split iframe { width: 100%; min-height: 0; flex: 1; border: 0; background: var(--color-ground); }
    .ct-split-grip { position: absolute; inset-block: 0; inset-inline-start: -5px; z-index: 2; width: 10px; cursor: col-resize; }
    .ct-split-grip::after { content: ''; position: absolute; top: 50%; inset-inline-start: 3px; width: 4px; height: 2.5rem; border-radius: 4px; background: var(--color-secondary-light); transform: translateY(-50%); opacity: 0.6; }
    .ct-split-grip:hover::after { background: var(--color-primary); opacity: 1; }
    html[data-ct-resizing] .ct-split iframe { pointer-events: none; }
    html[data-ct-resizing] { cursor: col-resize; user-select: none; }
    @media (min-width: 64rem) {
        html[data-split] [data-shell-main] { padding-inline-end: calc(var(--ct-split-w, 45vw) + 0.5rem) !important; }
    }
    @media (max-width: 63.99rem) {
        .ct-split, .ct-split-tool { display: none !important; }
    }
    /* Moving a tab: the two sides light up as places to drop it. */
    .ct-drop { pointer-events: none; position: fixed; top: var(--ct-split-top, 4rem); bottom: 0; z-index: 45; display: grid; place-items: center; margin: 0.5rem; border: 2px dashed var(--color-secondary-light); border-radius: 1rem; background: rgb(255 255 255 / 0.55); font-size: 0.95rem; font-weight: 700; color: var(--color-secondary-medium); backdrop-filter: blur(2px); transition: background-color 0.12s, border-color 0.12s, color 0.12s; }
    .dark .ct-drop { background: rgb(0 0 0 / 0.35); color: var(--color-ink-muted); }
    .ct-drop[data-over] { border-color: var(--color-primary); background: rgb(190 31 36 / 0.08); color: var(--color-primary); }
    .ct-drop-main { top: var(--ct-drop-main-top, 7rem); inset-inline-start: 0; inset-inline-end: var(--ct-drop-end, 50vw); }
    .ct-drop-split { top: var(--ct-drop-split-top, 7rem); inset-inline-end: 0; width: var(--ct-drop-w, 50vw); }
    html[data-ct-dragging] .ct-split iframe { pointer-events: none; }
    html[data-ct-dragging], html[data-ct-dragging] * { cursor: grabbing !important; user-select: none; }
    .ct-ghost { position: fixed; left: 0; top: 0; transition: none !important; z-index: 80; pointer-events: none; background: var(--color-ground); color: var(--color-secondary-dark); font-weight: 600; border-radius: 0.7rem; box-shadow: 0 10px 28px rgb(16 24 40 / 0.25); opacity: 0.96; will-change: transform; }
    .dark .ct-ghost { background: var(--color-surface-2); color: var(--color-ink); }
    .ct-marker { position: fixed; z-index: 81; width: 3px; border-radius: 3px; background: var(--color-primary); pointer-events: none; box-shadow: 0 0 0 3px rgb(190 31 36 / 0.18); }
    /* With the screen split, the side out of focus is quieter, like a browser window in the background. */
    [data-unfocused] .ct-tab[data-active] { font-weight: 500; color: var(--color-secondary-medium); }
    [data-unfocused] .ct-icon { opacity: 0.55; }
    html[data-ct-dragging] .ct-tab { transition: background-color 0.15s, color 0.15s, opacity 0.15s; }
    .ct-split-head { position: relative; }
    .ct-here { flex-shrink: 0; align-self: center; margin-bottom: 0.2rem; border-radius: 9999px; background: var(--color-ground); padding: 0.15rem 0.6rem; font-size: 0.7rem; font-weight: 600; color: var(--color-secondary-medium); white-space: nowrap; }
    .dark .ct-here { background: var(--color-surface-0); color: var(--color-ink-muted); }
</style>

<script>
    // The tabs' behaviour; the tabs last as long as the browser tab (sessionStorage), per person. Each tab is on the main
    // side or on the split side; `activeId` is the main side's page, `split` the split side's, `focus` the side in focus.
    (() => {
        const KEY = 'hc.page-tabs';
        const MAX = 30;
        const FRAMES = 6;
        const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY) ?? 'null'); } catch { return null; } };
        const write = (state) => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch {} };
        const newId = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
        const embedded = () => { try { return window.self !== window.top; } catch { return true; } };
        const rtl = () => document.documentElement.dir === 'rtl';

        /** A page in the split pane hands its middle-clicked links to the tabs of the split side. */
        const bridge = () => {
            document.addEventListener('mousedown', (event) => { if (event.button === 1 && event.target.closest?.('a[href]')) { event.preventDefault(); } });
            document.addEventListener('auxclick', (event) => {
                const link = event.target.closest?.('a[href]');
                if (event.button !== 1 || ! link || link.target === '_blank' || link.hasAttribute('download')) { return; }
                const url = new URL(link.href, window.location.href);
                if (url.origin !== window.location.origin || url.pathname.startsWith('/logout')) { return; }
                event.preventDefault();
                const title = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                window.parent.postMessage({ hcTab: 'open', url: url.pathname + url.search, title }, window.location.origin);
            });
        };

        const register = () => window.Alpine.data('chromeTabs', (config) => {
            // The tab being dragged, kept outside Alpine so following the pointer costs nothing.
            let drag = null;
            let justDragged = false;
            // When the side menu was last used, so a page it opens can be sent to the side in focus.
            let menuUsedAt = 0;

            return {
                tabs: [], activeId: null, menu: null, icons: {}, loading: false, closed: [],
                split: null, splitWidth: 0, focus: 'main', frames: [],
                dragging: null, zones: false, over: null, marker: null,

                init() {
                    // Inside the split pane the page is shown bare: no second tab bar there, only the bridge for its links.
                    if (embedded()) { bridge(); return; }

                    this.icons = Object.fromEntries([...this.$el.querySelectorAll('template[data-tab-icon]')].map((t) => [t.dataset.tabIcon, t.innerHTML]));
                    const saved = read();
                    if (saved && saved.user === config.user && Array.isArray(saved.tabs) && saved.tabs.length > 0) {
                        this.tabs = saved.tabs.map((tab) => ({ ...tab, side: tab.side === 'split' || tab.id === saved.split ? 'split' : 'main', fresh: false, closing: false }));
                        this.activeId = this.tabs.some((tab) => tab.id === saved.activeId && tab.side === 'main') ? saved.activeId : (this.mainTabs()[0]?.id ?? null);
                        this.closed = Array.isArray(saved.closed) ? saved.closed.slice(-10) : [];
                        this.splitWidth = Number(saved.splitWidth) || 0;
                        const pane = this.tabs.find((tab) => tab.id === saved.split && tab.side === 'split') ?? this.splitTabs()[0];
                        if (pane) { this.showInSplit(pane, saved.focus === 'split'); }
                    }

                    this.sync();
                    this.layoutSplit();

                    document.addEventListener('livewire:navigate', () => { this.loading = true; });
                    // The new page's <html> replaces the split screen's settings; they come back at once, before it is shown.
                    document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(() => this.layoutSplit()));
                    document.addEventListener('livewire:navigated', () => { this.loading = false; this.sync(); this.layoutSplit(); });
                    document.addEventListener('auxclick', (event) => this.middleClick(event));
                    document.addEventListener('mousedown', (event) => { if (event.button === 1 && this.linkOf(event)) { event.preventDefault(); } });
                    document.addEventListener('pointerdown', (event) => this.focusFrom(event.target), true);
                    ['mousedown', 'mouseup', 'click'].forEach((type) => window.addEventListener(type, (event) => this.menuToPane(event), true));
                    document.addEventListener('pointerover', (event) => this.menuHover(event), true);
                    // Whatever way the side menu opens a page (a link, Enter in its search), it goes to the side in focus.
                    ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, (event) => { if (event.target.closest?.('[data-navigation-sidebar]')) { menuUsedAt = Date.now(); } }, true));
                    document.addEventListener('alpine:navigate', (event) => this.menuNavigate(event));
                    document.addEventListener('keydown', (event) => this.keys(event));
                    window.addEventListener('message', (event) => this.fromPane(event));
                    window.addEventListener('resize', () => this.layoutSplit());
                    window.addEventListener('scroll', () => this.closeMenu(), { passive: true });
                    window.addEventListener('blur', () => {
                        this.closeMenu();
                        // A click into the split pane moves the focus there.
                        setTimeout(() => { if (document.activeElement?.closest?.('.ct-split')) { this.focus = 'split'; this.save(); } }, 0);
                    });
                },

                /* The two sides. */
                mainTabs() { return this.tabs.filter((tab) => tab.side !== 'split'); },
                splitTabs() { return this.tabs.filter((tab) => tab.side === 'split'); },
                splitTab() { return this.tabs.find((tab) => tab.id === this.split && tab.side === 'split') ?? null; },
                mainOpen() { return this.mainTabs().filter((tab) => ! tab.closing).length; },
                sideOf(tab) { return tab.side === 'split' ? 'split' : 'main'; },
                otherSide(tab) { return tab.side === 'split' ? 'main' : 'split'; },
                focusSide() { return this.focus === 'split' && this.splitTab() ? 'split' : 'main'; },

                page() {
                    const marker = document.querySelector('[data-page-tab]');
                    const suffix = ' - ' + config.appName;
                    const title = document.title.endsWith(suffix) ? document.title.slice(0, -suffix.length).trim() : document.title.trim();

                    return { url: window.location.pathname + window.location.search, title: title || config.appName, group: marker?.dataset.group || 'other' };
                },

                /** The main side's tab follows the page on screen. */
                sync() {
                    const page = this.page();
                    let active = this.tabs.find((tab) => tab.id === this.activeId && tab.side !== 'split');
                    if (! active) {
                        active = this.make(page, 'main');
                        this.tabs.push(active);
                        this.activeId = active.id;
                    } else {
                        Object.assign(active, page);
                    }
                    this.save();
                    window.Alpine.nextTick(() => document.querySelector('[data-page-tabs] .ct-bar [data-active]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }));
                },

                make(page, side) {
                    const tab = { id: newId(), pinned: false, fresh: true, closing: false, side, url: page.url, title: page.title, group: page.group || this.groupOf(page.url), frameUrl: null };
                    setTimeout(() => { tab.fresh = false; }, 250);

                    return tab;
                },

                groupOf(url) {
                    const path = String(url).split('?')[0].replace(/^\/+/, '');

                    return config.screens[path]?.group || 'other';
                },

                titleOf(url, fallback) {
                    const path = String(url).split('?')[0].replace(/^\/+/, '');

                    return config.screens[path]?.label || fallback || path;
                },

                save() {
                    // A page stays loaded in the pane only while its tab is on the split side.
                    const kept = this.frames.filter((id) => this.tabs.some((tab) => tab.id === id && tab.side === 'split' && ! tab.closing));
                    if (kept.length !== this.frames.length) { this.frames = kept; }
                    write({ user: config.user, activeId: this.activeId, closed: this.closed, split: this.split, splitWidth: this.splitWidth, focus: this.focus,
                        tabs: this.tabs.filter((tab) => ! tab.closing).map(({ id, pinned, side, url, title, group }) => ({ id, pinned, side, url, title, group })) });
                },

                linkOf(event) {
                    const link = event.target.closest?.('a[href]');
                    if (! link || link.closest('[data-page-tabs]') || link.target === '_blank' || link.hasAttribute('download')) { return null; }
                    const url = new URL(link.href, window.location.href);
                    if (url.origin !== window.location.origin || url.pathname.startsWith('/logout')) { return null; }

                    return { link, url };
                },

                middleClick(event) {
                    if (event.button !== 1) { return; }
                    const found = this.linkOf(event);
                    if (! found) { return; }
                    event.preventDefault();
                    const { link, url } = found;
                    const text = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                    const side = link.closest('[data-navigation-sidebar]') ? this.focusSide() : 'main';
                    this.open({ url: url.pathname + url.search, title: this.titleOf(url.pathname, text) }, side);
                },

                /** The side clicked last is in focus; the side menu and the top bar leave it as it is. */
                focusFrom(target) {
                    if (! target?.closest || target.closest('[data-navigation-sidebar], [data-top-bar-actions], .ct-menu')) { return; }
                    const side = target.closest('.ct-split') ? 'split' : 'main';
                    if (this.focus !== side) { this.focus = side; this.save(); }
                },

                /**
                 * With the split side in focus, a page chosen in the side menu opens there, in place. The menu's links open
                 * their page on mouse down and up (Livewire), so all three are taken here, before the link has them.
                 */
                menuToPane(event) {
                    if (this.focusSide() !== 'split' || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) { return; }
                    const found = this.linkOf(event);
                    if (! found || ! found.link.closest('[data-navigation-sidebar]')) { return; }
                    event.stopImmediatePropagation();
                    if (event.type !== 'click') { return; }
                    event.preventDefault();
                    this.navigatePane(found.url.pathname + found.url.search);
                },

                /** A page the side menu opens by itself (Livewire.navigate) goes to the pane when the pane is in focus. */
                menuNavigate(event) {
                    if (this.focusSide() !== 'split' || Date.now() - menuUsedAt > 2000 || ! event.detail?.url) { return; }
                    const url = new URL(event.detail.url, window.location.href);
                    if (url.origin !== window.location.origin) { return; }
                    menuUsedAt = 0;
                    event.preventDefault();
                    // The main side is not moving after all.
                    setTimeout(() => { this.loading = false; }, 0);
                    this.navigatePane(url.pathname + url.search);
                },

                /** Pointing at a side menu link loads its page ahead in the pane, when that is where it will open. */
                menuHover(event) {
                    if (this.focusSide() !== 'split') { return; }
                    const link = event.target.closest?.('[data-navigation-sidebar] a[href]');
                    if (! link) { return; }
                    const url = new URL(link.href, window.location.href);
                    if (url.origin !== window.location.origin) { return; }
                    try { this.prefetch(url.pathname + url.search, this.frameEl(this.split)?.contentDocument); } catch {}
                },

                /** Loads a page ahead through Livewire's own prefetching, in this page or in a pane's page. */
                prefetch(url, page = document) {
                    const link = page?.querySelector('[data-ct-prefetch]');
                    if (! link || ! url) { return; }
                    link.setAttribute('href', url);
                    link.dispatchEvent(new Event('mouseenter'));
                },

                hovered(tab) {
                    if (tab.side !== 'split' && tab.id !== this.activeId && ! drag) { this.prefetch(tab.url); }
                },

                /** Opens a page in the pane's tab: in place, the way the main side does, without loading the whole page. */
                navigatePane(url) {
                    const tab = this.splitTab();
                    if (! tab) { return; }
                    const frame = this.frameEl(tab.id);
                    tab.url = url;
                    tab.title = this.titleOf(url, tab.title);
                    tab.group = this.groupOf(url);
                    try {
                        frame.contentWindow.Livewire.navigate(url);
                    } catch {
                        tab.frameUrl = url;
                    }
                    this.save();
                },

                /** A link middle-clicked in the split pane opens a tab on the split side. */
                fromPane(event) {
                    if (event.origin !== window.location.origin || event.data?.hcTab !== 'open') { return; }
                    this.open({ url: event.data.url, title: this.titleOf(event.data.url, event.data.title) }, 'split');
                },

                /** Adds a tab after the side's current one, without moving to it (unless asked). */
                open(page, side = 'main', go = false) {
                    if (this.tabs.length >= MAX) { return null; }
                    const tab = this.make(page, side);
                    const after = side === 'split' ? this.split : this.activeId;
                    const index = this.tabs.findIndex((item) => item.id === after);
                    const pinnedEnd = this.tabs.filter((item) => item.pinned).length;
                    this.tabs.splice(index < 0 ? this.tabs.length : Math.max(index + 1, pinnedEnd), 0, tab);
                    this.save();
                    if (go) { side === 'split' ? this.showInSplit(tab) : this.activate(tab); }

                    return tab;
                },

                newTab(side = null) {
                    this.closeMenu();
                    this.open({ url: config.home, title: config.homeTitle, group: 'home' }, side ?? this.focusSide(), true);
                },

                clicked(tab) {
                    if (justDragged) { return; }
                    this.activate(tab);
                },

                /** Shows a tab: on the main side by opening its page, on the split side in the pane. */
                activate(tab) {
                    this.closeMenu();
                    if (tab.side === 'split') { this.showInSplit(tab); return; }
                    this.focus = 'main';
                    if (tab.id === this.activeId) { this.save(); return; }
                    this.activeId = tab.id;
                    this.save();
                    window.Livewire.navigate(tab.url);
                },

                /** Shows a split tab in the pane. Its page loads once and then stays loaded, so coming back to it is instant. */
                showInSplit(tab, focus = true) {
                    this.split = tab.id;
                    if (! this.frames.includes(tab.id)) {
                        tab.frameUrl = tab.url;
                        const frames = [...this.frames, tab.id];
                        while (frames.length > FRAMES) { frames.splice(frames.findIndex((id) => id !== tab.id), 1); }
                        this.frames = frames;
                    }
                    if (focus) { this.focus = 'split'; }
                    this.save();
                    this.layoutSplit();
                },

                frameOf(id) { return this.tabs.find((tab) => tab.id === id)?.frameUrl || 'about:blank'; },
                frameEl(id) { return document.querySelector(`.ct-split iframe[data-frame="${id}"]`); },

                /** The tab that takes over when one leaves its side: the next one, else the one before. */
                neighbour(tab) {
                    const side = this.tabs.filter((item) => item.side === tab.side && ! item.closing);
                    const index = side.findIndex((item) => item.id === tab.id);

                    return side[index + 1] ?? side[index - 1] ?? null;
                },

                /** The split side shows the given tab, or closes when none is left. */
                paneAfter(tab) {
                    if (tab.id !== this.split) { return; }
                    const next = this.neighbour(tab);
                    if (next) { this.showInSplit(next, this.focus === 'split'); } else { this.split = null; this.focus = 'main'; }
                },

                close(tab) {
                    this.closeMenu();
                    if (tab.pinned || tab.closing || (tab.side !== 'split' && this.mainOpen() <= 1)) { return; }
                    this.closed.push({ url: tab.url, title: tab.title, group: tab.group });
                    this.closed = this.closed.slice(-10);

                    if (tab.side === 'split') {
                        this.paneAfter(tab);
                    } else if (tab.id === this.activeId) {
                        const next = this.neighbour(tab);
                        if (next) {
                            this.activeId = next.id;
                            window.Livewire.navigate(next.url);
                        }
                    }

                    // The tab folds away, then leaves.
                    tab.closing = true;
                    this.save();
                    this.layoutSplit();
                    setTimeout(() => { this.tabs = this.tabs.filter((item) => item.id !== tab.id); this.save(); }, 180);
                },

                reopen() {
                    this.closeMenu();
                    const page = this.closed.pop();
                    if (page) { this.open(page, this.focusSide(), true); }
                },

                closeOthers(tab) {
                    this.closeMenu();
                    const gone = this.tabs.filter((item) => item.side === tab.side && ! item.pinned && item.id !== tab.id);
                    gone.forEach((item) => this.closed.push({ url: item.url, title: item.title, group: item.group }));
                    this.closed = this.closed.slice(-10);
                    this.tabs = this.tabs.filter((item) => ! gone.includes(item));
                    this.activate(tab);
                    this.save();
                },

                closeRight(tab) {
                    this.closeMenu();
                    const side = this.tabs.filter((item) => item.side === tab.side);
                    const index = side.findIndex((item) => item.id === tab.id);
                    const gone = side.slice(index + 1).filter((item) => ! item.pinned);
                    this.tabs = this.tabs.filter((item) => ! gone.includes(item));
                    if (gone.some((item) => item.id === this.activeId || item.id === this.split)) { this.activate(tab); }
                    this.save();
                },

                reload(tab) {
                    this.closeMenu();
                    if (tab.side === 'split') {
                        if (tab.id !== this.split) { this.showInSplit(tab); return; }
                        try { this.frameEl(tab.id).contentWindow.Livewire.navigate(tab.url); } catch { this.frameEl(tab.id)?.contentWindow?.location.reload(); }
                        return;
                    }
                    if (tab.id === this.activeId) { window.Livewire.navigate(window.location.pathname + window.location.search); return; }
                    this.activate(tab);
                },

                duplicate(tab) {
                    this.closeMenu();
                    this.open({ url: tab.url, title: tab.title, group: tab.group }, tab.side);
                },

                togglePin(tab) {
                    this.closeMenu();
                    tab.pinned = ! tab.pinned;
                    this.tabs = [...this.tabs.filter((item) => item.pinned), ...this.tabs.filter((item) => ! item.pinned)];
                    this.save();
                },

                /**
                 * Moves a tab to a side, before the given tab of that side (or at its end). On the main side it opens; on the
                 * split side it shows in the pane, which opens for it. The main side always keeps a page: moving its last tab
                 * away leaves the home page there.
                 */
                moveTo(tab, side, before = null) {
                    this.closeMenu();
                    if (! tab || tab.closing) { return; }

                    if (this.sideOf(tab) === side) {
                        this.place(tab, before);
                        this.save();

                        return;
                    }

                    if (side === 'split') {
                        let next = tab.id === this.activeId ? this.neighbour(tab) : null;
                        if (tab.id === this.activeId && ! next) {
                            next = this.make({ url: config.home, title: config.homeTitle, group: 'home' }, 'main');
                            this.tabs.push(next);
                        }
                        tab.side = 'split';
                        this.place(tab, before);
                        this.showInSplit(tab);
                        if (next) {
                            this.activeId = next.id;
                            window.Livewire.navigate(next.url);
                        }
                    } else {
                        this.paneAfter(tab);
                        tab.side = 'main';
                        this.place(tab, before);
                        this.activeId = tab.id;
                        this.focus = 'main';
                        window.Livewire.navigate(tab.url);
                    }

                    this.save();
                    this.layoutSplit();
                },

                /** Puts a tab before another one (pinned tabs stay first), or at the end of its side. */
                place(tab, before) {
                    this.tabs = this.tabs.filter((item) => item.id !== tab.id);
                    let index = before ? this.tabs.findIndex((item) => item.id === before.id) : this.tabs.length;
                    if (index < 0) { index = this.tabs.length; }
                    const pinned = this.tabs.filter((item) => item.pinned).length;
                    index = tab.pinned ? Math.min(index, pinned) : Math.max(index, pinned);
                    this.tabs.splice(index, 0, tab);
                },

                /* The split screen. */
                openSplit() {
                    this.closeMenu();
                    if (this.splitTabs().length > 0) {
                        this.showInSplit(this.splitTab() ?? this.splitTabs()[0]);

                        return;
                    }
                    const others = this.mainTabs().filter((tab) => tab.id !== this.activeId && ! tab.closing);
                    const chosen = others[others.length - 1];
                    if (chosen) { this.moveTo(chosen, 'split'); return; }
                    // One page only: a copy of it opens beside it.
                    this.open({ ...this.page() }, 'split', true);
                },

                toggleSplit() { this.split ? this.closeSplit() : this.openSplit(); },

                /** Closing the split screen brings its tabs back to the main side. */
                closeSplit() {
                    this.closeMenu();
                    this.tabs.forEach((tab) => { if (tab.side === 'split') { tab.side = 'main'; } });
                    this.tabs = [...this.tabs.filter((tab) => tab.pinned), ...this.tabs.filter((tab) => ! tab.pinned)];
                    this.split = null;
                    this.focus = 'main';
                    this.save();
                    this.layoutSplit();
                },

                /** The two sides trade their pages. */
                swapSplit() {
                    const main = this.tabs.find((tab) => tab.id === this.activeId);
                    const pane = this.splitTab();
                    if (! main || ! pane) { return; }
                    main.side = 'split';
                    pane.side = 'main';
                    this.activeId = pane.id;
                    this.showInSplit(main, false);
                    this.focus = 'main';
                    this.save();
                    window.Livewire.navigate(pane.url);
                },

                layoutSplit() {
                    const root = document.documentElement;
                    const header = document.querySelector('[data-top-bar-actions]');
                    root.style.setProperty('--ct-split-top', (header ? Math.round(header.getBoundingClientRect().bottom) : 64) + 'px');
                    const width = Math.round(Math.min(Math.max(this.splitWidth || window.innerWidth * 0.45, 340), window.innerWidth * 0.7));
                    root.style.setProperty('--ct-split-w', width + 'px');
                    const open = this.split !== null && this.splitTab() !== null;
                    root.style.setProperty('--ct-drop-w', (open ? width : Math.round(window.innerWidth / 2)) + 'px');
                    root.style.setProperty('--ct-drop-end', (open ? width : Math.round(window.innerWidth / 2)) + 'px');
                    if (open) { root.dataset.split = ''; } else { delete root.dataset.split; }
                },

                resizeSplit(event) {
                    event.preventDefault();
                    const root = document.documentElement;
                    root.dataset.ctResizing = '';
                    const move = (moving) => { this.splitWidth = rtl() ? moving.clientX : window.innerWidth - moving.clientX; this.layoutSplit(); };
                    const stop = () => {
                        window.removeEventListener('pointermove', move);
                        window.removeEventListener('pointerup', stop);
                        delete root.dataset.ctResizing;
                        this.save();
                    };
                    window.addEventListener('pointermove', move);
                    window.addEventListener('pointerup', stop);
                },

                /** A page loaded in the pane: its tab follows it as it moves on, and a click in it puts the pane in focus. */
                splitLoaded(frame, id) {
                    const follow = () => {
                        const tab = this.tabs.find((item) => item.id === id);
                        if (! tab) { return; }
                        try {
                            const location = frame.contentWindow.location;
                            if (location.href === 'about:blank') { return; }
                            const title = frame.contentDocument.title;
                            const suffix = ' - ' + config.appName;
                            tab.url = location.pathname + location.search;
                            tab.title = (title.endsWith(suffix) ? title.slice(0, -suffix.length) : title).trim() || tab.title;
                            tab.group = this.groupOf(tab.url);
                            this.save();
                        } catch {}
                    };
                    follow();
                    try {
                        const page = frame.contentDocument;
                        page.addEventListener('livewire:navigated', follow);
                        page.addEventListener('pointerdown', () => { if (this.focus !== 'split') { this.focus = 'split'; this.save(); } }, true);
                        page.addEventListener('keydown', (event) => this.keys(event));
                    } catch {}
                },

                /* Dragging a tab, with the pointer: within its side the others slide aside; on the other side a line shows where it lands. */
                pointerDown(event, tab) {
                    if (event.button !== 0 || event.target.closest('.ct-close') || tab.closing) { return; }
                    // No text selection or native dragging while the tab is held; the click still comes.
                    event.preventDefault();
                    const element = event.currentTarget;
                    const box = element.getBoundingClientRect();
                    drag = { id: tab.id, x0: event.clientX, y0: event.clientY, dx: event.clientX - box.left, dy: event.clientY - box.top, width: box.width, element, started: false, ghost: null, target: null, order: null, frame: 0 };
                    const move = (moving) => this.pointerMove(moving);
                    const up = () => { finish(); this.dropTab(); };
                    const cancel = () => { finish(); this.cancelDrag(); };
                    const finish = () => {
                        window.removeEventListener('pointermove', move);
                        window.removeEventListener('pointerup', up);
                        window.removeEventListener('pointercancel', cancel);
                    };
                    drag.cancel = () => { finish(); this.cancelDrag(); };
                    window.addEventListener('pointermove', move);
                    window.addEventListener('pointerup', up);
                    window.addEventListener('pointercancel', cancel);
                },

                draggedTab() { return drag ? (this.tabs.find((tab) => tab.id === drag.id) ?? null) : null; },

                startDrag() {
                    const tab = this.draggedTab();
                    if (! tab) { return false; }
                    this.closeMenu();
                    drag.started = true;
                    drag.order = this.tabs.slice();
                    this.dragging = tab.id;
                    document.documentElement.dataset.ctDragging = '';
                    if (tab.side === 'split') { this.prefetch(tab.url); } else if (tab.id === this.activeId) { this.prefetch(this.neighbour(tab)?.url); }
                    const ghost = document.createElement('div');
                    ghost.className = 'ct-tab ct-ghost';
                    ghost.style.width = drag.width + 'px';
                    ghost.innerHTML = `<span class="ct-icon">${this.icon(tab.group)}</span><span class="ct-title"></span>`;
                    ghost.querySelector('.ct-title').textContent = tab.title;
                    document.body.appendChild(ghost);
                    drag.ghost = ghost;

                    return true;
                },

                pointerMove(event) {
                    if (! drag) { return; }
                    if (! drag.started) {
                        if (Math.hypot(event.clientX - drag.x0, event.clientY - drag.y0) < 6 || ! this.startDrag()) { return; }
                    }
                    const x = event.clientX;
                    const y = event.clientY;
                    drag.ghost.style.transform = `translate3d(${x - drag.dx}px, ${y - drag.dy}px, 0)`;
                    cancelAnimationFrame(drag.frame);
                    drag.frame = requestAnimationFrame(() => this.trackDrag(x, y));
                },

                /** Where the dragged tab would land: a place in one of the two tab strips, or one of the two sides. */
                trackDrag(x, y) {
                    const tab = this.draggedTab();
                    if (! drag || ! tab) { return; }
                    const strips = [['main', document.querySelector('[data-page-tabs] .ct-bar .ct-strip')], ['split', document.querySelector('.ct-split .ct-strip')]];
                    const hit = strips.find(([, strip]) => {
                        if (! strip) { return false; }
                        const box = strip.getBoundingClientRect();

                        return x >= box.left && x <= box.right && y >= box.top - 12 && y <= box.bottom + 18;
                    });

                    if (hit) {
                        const [side, strip] = hit;
                        const others = [...strip.querySelectorAll('[data-tab-id]')].filter((element) => element.dataset.tabId !== tab.id);
                        const beforeElement = others.find((element) => {
                            const box = element.getBoundingClientRect();
                            const middle = box.left + box.width / 2;

                            return rtl() ? x > middle : x < middle;
                        }) ?? null;
                        const before = beforeElement ? this.tabs.find((item) => item.id === beforeElement.dataset.tabId) : null;
                        this.zones = false;
                        this.over = null;

                        if (side === this.sideOf(tab)) {
                            drag.target = null;
                            this.marker = null;
                            const sideTabs = this.tabs.filter((item) => this.sideOf(item) === side);
                            const now = sideTabs[sideTabs.indexOf(tab) + 1] ?? null;
                            if ((now?.id ?? null) !== (before?.id ?? null)) { this.slide(() => this.place(tab, before)); }

                            return;
                        }

                        drag.target = { side, before };
                        const box = strip.getBoundingClientRect();
                        const last = others[others.length - 1]?.getBoundingClientRect();
                        const edge = beforeElement
                            ? (rtl() ? beforeElement.getBoundingClientRect().right : beforeElement.getBoundingClientRect().left)
                            : (last ? (rtl() ? last.left : last.right) : (rtl() ? box.right - 6 : box.left + 6));
                        this.marker = { x: Math.round(edge - 1), y: Math.round(box.top + 4), h: Math.round(box.height - 6) };

                        return;
                    }

                    drag.target = null;
                    this.marker = null;
                    this.zones = true;
                    const top = document.querySelector('[data-top-bar-actions]')?.getBoundingClientRect().bottom ?? 0;
                    const pane = document.querySelector('.ct-split')?.getBoundingClientRect();
                    const inPane = pane ? x >= pane.left && x <= pane.right : (rtl() ? x < window.innerWidth / 2 : x > window.innerWidth / 2);
                    const side = y < top ? null : (inPane ? 'split' : 'main');
                    this.over = side && side !== this.sideOf(tab) ? side : null;
                },

                /** Reorders the tabs, sliding the others to their new places. */
                slide(change) {
                    const before = new Map([...document.querySelectorAll('[data-tab-id]')].map((element) => [element.dataset.tabId, element.getBoundingClientRect().left]));
                    change();
                    window.Alpine.nextTick(() => {
                        document.querySelectorAll('[data-tab-id]').forEach((element) => {
                            const was = before.get(element.dataset.tabId);
                            const shift = was === undefined ? 0 : was - element.getBoundingClientRect().left;
                            if (shift && element.animate) { element.animate([{ transform: `translateX(${shift}px)` }, { transform: 'none' }], { duration: 160, easing: 'cubic-bezier(.2,.8,.2,1)' }); }
                        });
                    });
                },

                dropTab() {
                    const tab = this.draggedTab();
                    const started = drag?.started;
                    const target = drag?.target;
                    const over = this.over;
                    this.endDrag();
                    if (! started || ! tab) { drag = null; return; }
                    drag = null;
                    justDragged = true;
                    setTimeout(() => { justDragged = false; }, 0);
                    if (target) { this.moveTo(tab, target.side, target.before); }
                    else if (over) { this.moveTo(tab, over); }
                    else { this.save(); }
                },

                cancelDrag() {
                    if (drag?.order) { this.tabs = drag.order; }
                    this.endDrag();
                    drag = null;
                    this.save();
                },

                endDrag() {
                    if (drag) { cancelAnimationFrame(drag.frame); drag.ghost?.remove(); }
                    this.dragging = null;
                    this.zones = false;
                    this.over = null;
                    this.marker = null;
                    delete document.documentElement.dataset.ctDragging;
                },

                keys(event) {
                    if (event.key === 'Escape' && drag?.started) { event.preventDefault(); drag.cancel(); return; }
                    if (! event.altKey || ! event.shiftKey) { return; }
                    const side = this.focusSide();
                    const open = this.tabs.filter((tab) => this.sideOf(tab) === side && ! tab.closing);
                    const current = side === 'split' ? this.split : this.activeId;
                    const index = open.findIndex((tab) => tab.id === current);
                    const forward = rtl() ? 'ArrowLeft' : 'ArrowRight';
                    const backward = forward === 'ArrowLeft' ? 'ArrowRight' : 'ArrowLeft';
                    if (event.key === forward && open.length > 1) { event.preventDefault(); this.activate(open[(index + 1) % open.length]); }
                    else if (event.key === backward && open.length > 1) { event.preventDefault(); this.activate(open[(index - 1 + open.length) % open.length]); }
                    else if (event.code === 'KeyW') { event.preventDefault(); if (open[index]) { this.close(open[index]); } }
                    else if (event.code === 'KeyN') { event.preventDefault(); this.newTab(); }
                    else if (event.code === 'KeyS') { event.preventDefault(); this.toggleSplit(); }
                },

                openMenu(event, tab) {
                    const width = 248;
                    const x = rtl() ? Math.max(8, event.clientX - width) : Math.min(event.clientX, window.innerWidth - width - 8);
                    this.menu = { id: tab.id, x, y: Math.max(8, Math.min(event.clientY, window.innerHeight - 380)) };
                },

                closeMenu() { this.menu = null; },
                menuTab() { return this.tabs.find((tab) => tab.id === this.menu?.id) ?? null; },
                isActive(tab) { return tab.side === 'split' ? tab.id === this.split : tab.id === this.activeId; },
                canClose(tab) { return ! tab.pinned && (tab.side === 'split' || this.mainOpen() > 1); },
                icon(group) { return this.icons[group] ?? this.icons.other ?? ''; },
            };
        });

        if (window.Alpine) { register(); } else { document.addEventListener('alpine:init', register, { once: true }); }
    })();
</script>

<div
    x-data="chromeTabs({{ \Illuminate\Support\Js::from([
        'user' => (int) auth()->id(),
        'appName' => __('common.app_name'),
        'home' => route('home', absolute: false),
        'homeTitle' => __('navigation.menu.home'),
        'screens' => \App\Support\Navigation::tabScreens(),
    ]) }})"
    data-page-tabs
    data-test="page-tabs"
    x-on:keydown.escape.window="closeMenu()"
    x-on:click.outside="closeMenu()"
>
    @foreach ($tabIcons as $group => $icon)
        <template data-tab-icon="{{ $group }}"><flux:icon :name="$icon" variant="micro" class="size-4" /></template>
    @endforeach

    {{-- Loads a page ahead, the way the side menu's links do, so opening it is quick. --}}
    <a hidden data-ct-prefetch x-navigate.hover tabindex="-1" aria-hidden="true"></a>

    {{-- The main side's tabs. --}}
    <div class="ct-bar" :data-unfocused="split && focusSide() !== 'main' ? '' : null">
        <div role="tablist" aria-label="{{ __('common.tabs.label') }}" class="ct-strip">
            <template x-for="tab in mainTabs()" :key="tab.id">
                @include('components.navigation.page-tab', ['side' => 'main'])
            </template>
            <button type="button" class="ct-tool" x-on:click="newTab('main')" title="{{ __('common.tabs.new_tab') }} (Alt+Shift+N)" aria-label="{{ __('common.tabs.new_tab') }}" data-test="page-tab-new">
                <flux:icon.plus variant="micro" class="size-4" />
            </button>
        </div>
        <button type="button" class="ct-tool ct-split-tool" x-on:click="toggleSplit()" :data-on="split ? '' : null" :title="split ? @js(__('common.tabs.split_close')) : @js(__('common.tabs.split')) + ' (Alt+Shift+S)'" aria-label="{{ __('common.tabs.split') }}" data-test="page-tab-split">
            <flux:icon name="view-columns" variant="micro" class="size-4" />
        </button>
    </div>

    {{-- The right-click menu of a tab. --}}
    <div x-show="menu !== null" x-cloak x-transition.opacity.duration.100ms class="ct-menu" :style="menu ? `left: ${menu.x}px; top: ${menu.y}px` : ''" role="menu" data-test="page-tab-menu">
        <template x-if="menuTab()">
            <div>
                <button type="button" role="menuitem" x-on:click="newTab(menuTab().side === 'split' ? 'split' : 'main')"><span>{{ __('common.tabs.new_tab') }}</span><span class="ct-kbd">Alt+Shift+N</span></button>
                <button type="button" role="menuitem" x-on:click="reload(menuTab())">{{ __('common.tabs.reload') }}</button>
                <button type="button" role="menuitem" x-on:click="duplicate(menuTab())">{{ __('common.tabs.duplicate') }}</button>
                <button type="button" role="menuitem" x-on:click="togglePin(menuTab())" x-text="menuTab().pinned ? @js(__('common.tabs.unpin')) : @js(__('common.tabs.pin'))"></button>
                <button type="button" role="menuitem" class="ct-split-tool" x-on:click="moveTo(menuTab(), otherSide(menuTab()))" x-text="menuTab().side === 'split' ? @js(__('common.tabs.move_main')) : @js(__('common.tabs.move_split'))" data-test="page-tab-move"></button>
                <hr>
                <button type="button" role="menuitem" :disabled="! canClose(menuTab())" x-on:click="close(menuTab())"><span>{{ __('common.tabs.close') }}</span><span class="ct-kbd">Alt+Shift+W</span></button>
                <button type="button" role="menuitem" x-on:click="closeOthers(menuTab())">{{ __('common.tabs.close_others') }}</button>
                <button type="button" role="menuitem" x-on:click="closeRight(menuTab())">{{ __('common.tabs.close_right') }}</button>
                <hr>
                <button type="button" role="menuitem" :disabled="closed.length === 0" x-on:click="reopen()">{{ __('common.tabs.reopen') }}</button>
            </div>
        </template>
    </div>

    {{-- The split screen: its own tabs above its page. --}}
    {{--
        The pane lives outside the page's body, moved there once: moving to another page replaces the body, and a pane
        moved with it (as Livewire does with kept and teleported parts) would load its pages again. Out there it stays.
    --}}
    <div data-ct-pane x-init="$el._x_dataStack = window.Alpine.closestDataStack($el.parentNode); window.Alpine.mutateDom(() => document.documentElement.appendChild($el))">
    <template x-if="split && splitTab()">
        <aside class="ct-split" aria-label="{{ __('common.tabs.split') }}" data-test="page-split">
            <div class="ct-split-grip" x-on:pointerdown="resizeSplit($event)" x-on:dblclick="splitWidth = 0; layoutSplit(); save()" title="{{ __('common.tabs.split_resize') }}"></div>
            <div class="ct-split-head" :data-unfocused="focusSide() !== 'split' ? '' : null">
                <div role="tablist" aria-label="{{ __('common.tabs.split') }}" class="ct-strip" data-test="split-tabs">
                    <template x-for="tab in splitTabs()" :key="tab.id">
                        @include('components.navigation.page-tab', ['side' => 'split'])
                    </template>
                    <button type="button" class="ct-tool" x-on:click="newTab('split')" title="{{ __('common.tabs.new_tab') }}" aria-label="{{ __('common.tabs.new_tab') }}"><flux:icon.plus variant="micro" class="size-4" /></button>
                </div>
                <span class="ct-here" x-show="focusSide() === 'split'" x-cloak data-test="split-menu-here">{{ __('common.tabs.menu_here') }}</span>
                <button type="button" class="ct-tool" x-on:click="swapSplit()" title="{{ __('common.tabs.split_swap') }}" aria-label="{{ __('common.tabs.split_swap') }}" data-test="split-swap"><flux:icon name="arrows-right-left" variant="micro" class="size-4" /></button>
                <button type="button" class="ct-tool" x-on:click="closeSplit()" title="{{ __('common.tabs.split_close') }}" aria-label="{{ __('common.tabs.split_close') }}" data-test="split-close"><flux:icon name="x-mark" variant="micro" class="size-4" /></button>
            </div>
            {{-- One page per split tab, loaded once and kept while its tab stays here; only the shown one is visible. --}}
            <template x-for="id in frames" :key="id">
                <iframe x-show="id === split" :src="frameOf(id)" :data-frame="id" x-on:load="splitLoaded($event.target, id)" title="{{ __('common.tabs.split') }}"></iframe>
            </template>
        </aside>
    </template>
    </div>

    {{-- While a tab is dragged: the two sides to drop it on. --}}
    <template x-if="zones && dragging">
        <div>
            <div class="ct-drop ct-drop-main" :data-over="over === 'main' ? '' : null" x-show="tabs.find((tab) => tab.id === dragging)?.side === 'split'" data-test="drop-main">
                {{ __('common.tabs.drop_main') }}
            </div>
            <div class="ct-drop ct-drop-split ct-split-tool" :data-over="over === 'split' ? '' : null" x-show="tabs.find((tab) => tab.id === dragging)?.side !== 'split'" data-test="drop-split">
                {{ __('common.tabs.drop_split') }}
            </div>
        </div>
    </template>
    <div class="ct-marker" x-show="marker" x-cloak :style="marker ? `left: ${marker.x}px; top: ${marker.y}px; height: ${marker.h}px` : ''"></div>
</div>
