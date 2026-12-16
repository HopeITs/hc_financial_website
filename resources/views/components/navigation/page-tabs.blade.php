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
    - Every tab keeps its page loaded, like a browser's (finance request of 2026-12-16): moving between tabs, or a tab
      between the two sides, shows it at once, as it was left. The side last clicked is "in focus" (the other one looks
      quieter): the side menu, the top bar and the search open their pages there. Up to 8 pages stay loaded; an older
      one sleeps until it is shown again, never one with changes not saved.
    - Dragging follows the pointer: the other tabs slide aside, and a red line shows where it lands on the other side.
    - Alt+Shift+→ / ← moves to the next / previous tab, Alt+Shift+W closes it, Alt+Shift+N opens a new one,
      Alt+Shift+S opens or closes the split screen, Alt+Shift+R reloads the tab.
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
    /* The pane draws its tabs and edge; its page is a tab's frame laid over its body, so the body lets it through. */
    .ct-split { position: fixed; top: var(--ct-split-top, 4rem); bottom: 0; inset-inline-end: 0; z-index: 32; display: flex; width: var(--ct-split-w, 45vw); flex-direction: column; border-inline-start: 1px solid var(--color-secondary-soft); box-shadow: 0 0 24px rgb(16 24 40 / 0.08); pointer-events: none; }
    .dark .ct-split { border-color: var(--color-line); }
    .ct-split-head, .ct-split-grip { pointer-events: auto; }
    .ct-split-body { min-height: 0; flex: 1; }
    .ct-split-head { display: flex; min-height: 2.6rem; flex-shrink: 0; align-items: flex-end; gap: 0.25rem; padding: 0.4rem 0.4rem 0; background: var(--color-secondary-soft); }
    .ct-split-head .ct-tab { height: 2rem; flex-basis: 11rem; }
    .ct-split-head .ct-strip { padding-inline-start: 0.4rem; }
    .dark .ct-split-head { background: var(--color-surface-1); color: var(--color-ink); }
    .ct-split-grip { position: absolute; inset-block: 0; inset-inline-start: -5px; z-index: 2; width: 10px; cursor: col-resize; }
    .ct-split-grip::after { content: ''; position: absolute; top: 50%; inset-inline-start: 3px; width: 4px; height: 2.5rem; border-radius: 4px; background: var(--color-secondary-light); transform: translateY(-50%); opacity: 0.6; }
    .ct-split-grip:hover::after { background: var(--color-primary); opacity: 1; }
    /* Each tab's page, kept loaded: shown over the main area or the pane's body, hidden otherwise. */
    .ct-frames { position: fixed; inset: 0; z-index: 31; pointer-events: none; }
    .ct-frame { position: fixed; border: 0; background: var(--color-ground); visibility: hidden; pointer-events: none; }
    .dark .ct-frame { background: var(--color-surface-0); }
    .ct-frame[data-shown] { visibility: visible; pointer-events: auto; }
    html[data-ct-resizing] .ct-frame, html[data-ct-dragging] .ct-frame, html[data-ct-press] .ct-frame { pointer-events: none !important; }
    /* Once the first tab's page is up, it is what is on screen: the window's own page and footer step aside. */
    html[data-ct-host] [data-shell-content], html[data-ct-host] [data-shell-footer] { display: none !important; }
    html[data-ct-host], html[data-ct-host] body { overflow: hidden; }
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
    // The tabs' behaviour; the tabs last as long as the browser tab (sessionStorage), per person.
    //
    // Every tab keeps its own page loaded, as a browser's tabs do (finance request of 2026-12-16): its page is a frame of
    // its own, so moving between tabs, and between the two sides, shows it at once, as it was left: what was typed,
    // where it was scrolled, its filters. This page itself is the shell around them: the side menu, the top bar, the
    // search and the links in them open their page in the tab in focus. On a narrow screen (below 768px) the tabs work
    // as before: one page, which the tabs move between.
    (() => {
        const KEY = 'hc.page-tabs';
        const MAX = 30;
        // The most pages kept loaded at once; the least recently used one beyond it sleeps until it is shown again.
        const LIVE = 8;
        const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY) ?? 'null'); } catch { return null; } };
        const write = (state) => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch {} };
        const newId = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
        const embedded = () => { try { return window.self !== window.top; } catch { return true; } };
        const rtl = () => document.documentElement.dir === 'rtl';
        const here = () => window.location.pathname + window.location.search;

        /** A link this program opens in a tab: same site, not a download, not signing out, not a new browser tab. */
        const tabLink = (link, base = window.location.href) => {
            if (! link || link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-no-tab')) { return null; }
            const url = new URL(link.getAttribute('href'), base);
            if (url.origin !== window.location.origin || url.pathname.startsWith('/logout')) { return null; }
            if (url.hash && url.pathname === new URL(base).pathname && url.search === new URL(base).search) { return null; }

            return url;
        };

        /** A page inside a tab hands its middle-clicked links to the shell (when the shell cannot reach in itself). */
        const bridge = () => {
            document.addEventListener('mousedown', (event) => { if (event.button === 1 && event.target.closest?.('a[href]')) { event.preventDefault(); } });
            document.addEventListener('auxclick', (event) => {
                const link = event.target.closest?.('a[href]');
                const url = event.button === 1 ? tabLink(link) : null;
                if (! url || window.parent.hcTabs) { return; }
                event.preventDefault();
                const title = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                window.parent.postMessage({ hcTab: 'open', url: url.pathname + url.search, title }, window.location.origin);
            });
        };

        const register = () => window.Alpine.data('chromeTabs', (config) => {
            // Outside Alpine, so that following the pointer or a page costs nothing: the tabs' frames, the dragged tab, ...
            const frames = new Map();
            const used = new Map();
            let box = null;
            let drag = null;
            let justDragged = false;
            let menuUsedAt = 0;
            let laidOut = 0;

            return {
                tabs: [], activeId: null, menu: null, icons: {}, closed: [],
                split: null, splitWidth: 0, focus: 'main', host: false, loading: false,
                dragging: null, zones: false, over: null, marker: null,

                init() {
                    if (embedded()) { bridge(); return; }

                    window.hcTabs = this;
                    this.icons = Object.fromEntries([...this.$el.querySelectorAll('template[data-tab-icon]')].map((t) => [t.dataset.tabIcon, t.innerHTML]));
                    this.host = window.innerWidth >= 768;

                    // The frames live outside the page's body, so that nothing Livewire does to the body ever reloads them.
                    box = document.createElement('div');
                    box.className = 'ct-frames';
                    box.setAttribute('data-ct-frames', '');
                    window.Alpine.mutateDom(() => document.documentElement.appendChild(box));

                    const saved = read();
                    if (saved && saved.user === config.user && Array.isArray(saved.tabs) && saved.tabs.length > 0) {
                        this.tabs = saved.tabs.map((tab) => ({ ...tab, side: tab.side === 'split' || tab.id === saved.split ? 'split' : 'main', fresh: false, closing: false, loading: false }));
                        this.activeId = this.tabs.some((tab) => tab.id === saved.activeId && tab.side === 'main') ? saved.activeId : (this.mainTabs()[0]?.id ?? null);
                        this.closed = Array.isArray(saved.closed) ? saved.closed.slice(-10) : [];
                        this.splitWidth = Number(saved.splitWidth) || 0;
                        this.focus = saved.focus === 'split' ? 'split' : 'main';
                        const pane = this.tabs.find((tab) => tab.id === saved.split && tab.side === 'split') ?? this.splitTabs()[0];
                        this.split = pane?.id ?? null;
                    }

                    this.adoptPage();
                    this.layoutSplit();
                    if (this.host) { this.showMain(this.activeMain(), false); }
                    if (this.splitTab()) { this.ensureFrame(this.splitTab()); }
                    this.layout();

                    document.addEventListener('livewire:navigate', () => { if (! this.host) { this.loading = true; } });
                    document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(() => this.layoutSplit()));
                    document.addEventListener('livewire:navigated', () => { if (! this.host) { this.loading = false; this.adoptPage(); this.layoutSplit(); } });
                    document.addEventListener('alpine:navigate', (event) => this.routeNavigate(event));
                    ['mousedown', 'mouseup', 'click'].forEach((type) => window.addEventListener(type, (event) => this.routeClick(event), true));
                    document.addEventListener('auxclick', (event) => this.middleClick(event));
                    document.addEventListener('mousedown', (event) => { if (event.button === 1 && event.target.closest?.('a[href]') && ! event.target.closest('[data-page-tabs]')) { event.preventDefault(); } });
                    ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, (event) => { if (event.target.closest?.('[data-navigation-sidebar]')) { menuUsedAt = Date.now(); } }, true));
                    document.addEventListener('pointerdown', (event) => this.focusFrom(event.target), true);
                    document.addEventListener('pointerover', (event) => this.menuHover(event), true);
                    document.addEventListener('keydown', (event) => this.keys(event));
                    window.addEventListener('message', (event) => this.fromFrame(event));
                    window.addEventListener('resize', () => { this.layoutSplit(); this.layout(); });
                    window.addEventListener('scroll', () => this.closeMenu(), { passive: true });
                    window.addEventListener('blur', () => {
                        this.closeMenu();
                        // A click into a tab's page puts its side in focus.
                        setTimeout(() => { const tab = this.tabOfFrame(document.activeElement); if (tab) { this.setFocus(this.sideOf(tab)); } }, 0);
                    });
                    // The page area changes size with the side menu and the split screen: the frames follow it.
                    const main = document.querySelector('[data-shell-main]');
                    if (main && window.ResizeObserver) { new ResizeObserver(() => this.layout()).observe(main); }
                    // The light or dark theme reaches every tab's page.
                    new MutationObserver(() => this.eachPage((page) => page.documentElement.classList.toggle('dark', document.documentElement.classList.contains('dark'))))
                        .observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
                },

                /* The two sides. */
                mainTabs() { return this.tabs.filter((tab) => tab.side !== 'split'); },
                splitTabs() { return this.tabs.filter((tab) => tab.side === 'split'); },
                splitTab() { return this.tabs.find((tab) => tab.id === this.split && tab.side === 'split') ?? null; },
                activeMain() { return this.tabs.find((tab) => tab.id === this.activeId && tab.side !== 'split') ?? null; },
                mainOpen() { return this.mainTabs().filter((tab) => ! tab.closing).length; },
                sideOf(tab) { return tab.side === 'split' ? 'split' : 'main'; },
                otherSide(tab) { return tab.side === 'split' ? 'main' : 'split'; },
                focusSide() { return this.focus === 'split' && this.splitTab() ? 'split' : 'main'; },
                activeOf(side) { return side === 'split' ? this.splitTab() : this.activeMain(); },
                tabOfFrame(element) { return element?.tagName === 'IFRAME' && element.dataset.tab ? this.tabs.find((tab) => tab.id === element.dataset.tab) ?? null : null; },

                page() {
                    const marker = document.querySelector('[data-page-tab]');
                    const suffix = ' - ' + config.appName;
                    const title = document.title.endsWith(suffix) ? document.title.slice(0, -suffix.length).trim() : document.title.trim();

                    return { url: here(), title: title || config.appName, group: marker?.dataset.group || 'other' };
                },

                /**
                 * The page this window opened on. Without frames it is the main side's tab. With frames, a page already in a
                 * tab of the main side is shown there; any other (a link opened, an address typed) opens in a new tab.
                 */
                adoptPage() {
                    const page = this.page();
                    let active = this.activeMain();
                    if (this.host && active && active.url !== page.url) {
                        active = this.mainTabs().find((tab) => tab.url === page.url) ?? this.insert(this.make(page, 'main'), active.id);
                    } else if (! active) {
                        active = this.make(page, 'main');
                        this.tabs.push(active);
                    } else if (! this.host) {
                        Object.assign(active, page);
                    }
                    this.activeId = active.id;
                    this.save();
                    window.Alpine.nextTick(() => document.querySelector('[data-page-tabs] .ct-bar [data-active]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }));
                },

                make(page, side) {
                    const tab = { id: newId(), pinned: false, fresh: true, closing: false, loading: false, side, url: page.url, title: page.title, group: page.group || this.groupOf(page.url) };
                    setTimeout(() => { tab.fresh = false; }, 250);

                    return tab;
                },

                /** Puts a tab after another one (pinned tabs stay first), or at the end. */
                insert(tab, after) {
                    const index = this.tabs.findIndex((item) => item.id === after);
                    const pinnedEnd = this.tabs.filter((item) => item.pinned).length;
                    this.tabs.splice(index < 0 ? this.tabs.length : Math.max(index + 1, pinnedEnd), 0, tab);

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
                    write({ user: config.user, activeId: this.activeId, closed: this.closed, split: this.split, splitWidth: this.splitWidth, focus: this.focus,
                        tabs: this.tabs.filter((tab) => ! tab.closing).map(({ id, pinned, side, url, title, group }) => ({ id, pinned, side, url, title, group })) });
                },

                /* Each tab's page. */

                /** The tab's page, loaded once and then kept; the least recently used beyond LIVE sleep. */
                ensureFrame(tab) {
                    used.set(tab.id, Date.now());
                    if (frames.has(tab.id)) { return frames.get(tab.id); }
                    const frame = document.createElement('iframe');
                    frame.className = 'ct-frame';
                    frame.dataset.tab = tab.id;
                    frame.title = tab.title;
                    frame.addEventListener('load', () => this.frameLoaded(tab.id, frame));
                    frame.src = tab.url;
                    tab.loading = true;
                    frames.set(tab.id, frame);
                    box.appendChild(frame);
                    this.sleepOld();

                    return frame;
                },

                sleepOld() {
                    const awake = [...frames.keys()].filter((id) => id !== this.activeId && id !== this.split && ! this.dirty(frames.get(id)));
                    awake.sort((a, b) => (used.get(a) ?? 0) - (used.get(b) ?? 0));
                    while (frames.size > LIVE && awake.length > 0) { this.dropFrame(awake.shift()); }
                },

                dropFrame(id) {
                    frames.get(id)?.remove();
                    frames.delete(id);
                    used.delete(id);
                    const tab = this.tabs.find((item) => item.id === id);
                    if (tab) { tab.loading = false; }
                },

                eachPage(callback) {
                    frames.forEach((frame) => { try { if (frame.contentDocument) { callback(frame.contentDocument, frame); } } catch {} });
                },

                /** A form in the tab's page with changes not saved yet (resources/js/unsaved-guard). */
                dirty(frame) {
                    try {
                        const form = frame?.contentDocument?.querySelector('[x-data^="unsavedGuard"]');
                        const state = form && frame.contentWindow.Alpine?.$data(form);

                        return state ? state.dirty && ! state.saving : false;
                    } catch { return false; }
                },

                /** Asks before a page with changes not saved yet is closed. */
                mayLeave(tab) {
                    const frame = frames.get(tab.id);
                    if (! this.dirty(frame)) { return true; }
                    let message = '';
                    try { message = frame.contentDocument.querySelector('[x-data^="unsavedGuard"]').dataset.unsavedMessage || ''; } catch {}

                    return window.confirm(message || config.unsaved);
                },

                /** A tab's page has loaded: it is followed from now on, and a click or a key in it reaches the tabs. */
                frameLoaded(id, frame) {
                    const tab = this.tabs.find((item) => item.id === id);
                    if (! tab) { return; }
                    tab.loading = false;
                    let page;
                    try { page = frame.contentDocument; if (frame.contentWindow.location.href === 'about:blank') { return; } } catch { return; }

                    this.follow(tab, frame);
                    page.documentElement.classList.toggle('dark', document.documentElement.classList.contains('dark'));
                    page.addEventListener('livewire:navigate', () => { tab.loading = true; });
                    page.addEventListener('livewire:navigated', () => { tab.loading = false; this.follow(tab, frame); });
                    page.addEventListener('pointerdown', () => { const live = this.tabs.find((item) => item.id === id); if (live) { this.setFocus(this.sideOf(live)); } }, true);
                    page.addEventListener('keydown', (event) => this.frameKeys(event), true);
                    page.addEventListener('mousedown', (event) => { if (event.button === 1 && event.target.closest?.('a[href]')) { event.preventDefault(); } });
                    page.addEventListener('auxclick', (event) => this.frameLink(event, id), true);
                    page.addEventListener('click', (event) => { if (event.ctrlKey || event.metaKey) { this.frameLink(event, id); } }, true);

                    if (id === this.activeId && this.host && ! document.documentElement.hasAttribute('data-ct-host')) {
                        // The first page is up: from now on the tabs' pages are what is on screen.
                        document.documentElement.dataset.ctHost = '';
                    }
                    this.layout();
                },

                /** The tab follows its page: its address, title and group; the window's address and title follow the main tab's. */
                follow(tab, frame) {
                    try {
                        const page = frame.contentDocument;
                        const location = frame.contentWindow.location;
                        const suffix = ' - ' + config.appName;
                        const title = page.title.endsWith(suffix) ? page.title.slice(0, -suffix.length) : page.title;
                        tab.url = location.pathname + location.search;
                        tab.title = title.trim() || tab.title;
                        tab.group = page.querySelector('[data-page-tab]')?.dataset.group || this.groupOf(tab.url);
                        frame.title = tab.title;
                        // The approvals waiting, as the page now counts them.
                        const count = page.querySelector('[data-test="top-approvals"]');
                        const shown = document.querySelector('[data-test="top-approvals"]');
                        if (count && shown && count.innerHTML !== shown.innerHTML) { shown.innerHTML = count.innerHTML; }
                    } catch {}
                    if (tab.id === this.activeId) { this.showAddress(tab); }
                    this.save();
                },

                showAddress(tab) {
                    if (! this.host || ! tab) { return; }
                    try { if (here() !== tab.url) { window.history.replaceState(window.history.state, '', tab.url); } } catch {}
                    document.title = tab.title + ' - ' + config.appName;
                },

                /** A middle click, or a Ctrl click, on a link in a tab's page opens it in a new tab beside. */
                frameLink(event, id) {
                    if (event.type === 'auxclick' && event.button !== 1) { return; }
                    const tab = this.tabs.find((item) => item.id === id);
                    const link = event.target.closest?.('a[href]');
                    let url = null;
                    try { url = tabLink(link, frames.get(id)?.contentWindow.location.href); } catch {}
                    if (! tab || ! url) { return; }
                    event.preventDefault();
                    event.stopPropagation();
                    const text = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                    this.open({ url: url.pathname + url.search, title: this.titleOf(url.pathname, text) }, this.sideOf(tab));
                },

                /** Keys pressed in a tab's page: the tabs' own, and the search (Ctrl+K) of the shell. */
                frameKeys(event) {
                    if ((event.ctrlKey || event.metaKey) && ! event.altKey && event.code === 'KeyK') {
                        event.preventDefault();
                        window.dispatchEvent(new CustomEvent('hc-search-open'));

                        return;
                    }
                    this.keys(event);
                },

                fromFrame(event) {
                    if (event.origin !== window.location.origin || event.data?.hcTab !== 'open') { return; }
                    this.open({ url: event.data.url, title: this.titleOf(event.data.url, event.data.title) }, 'split');
                },

                /* Where the tabs' pages are. */

                layout() {
                    if (! box) { return; }
                    const stamp = ++laidOut;
                    window.requestAnimationFrame(() => {
                        if (stamp !== laidOut) { return; }
                        const main = this.host ? this.mainArea() : null;
                        const pane = this.splitArea();
                        frames.forEach((frame, id) => {
                            const area = id === this.activeId && main ? main : (id === this.split && pane ? pane : null);
                            if (area) {
                                Object.assign(frame.style, { left: area.left + 'px', top: area.top + 'px', width: area.width + 'px', height: area.height + 'px' });
                                // The first page stays hidden while it loads: the page already on screen is the same one.
                                const waiting = id === this.activeId && ! document.documentElement.hasAttribute('data-ct-host');
                                frame.toggleAttribute('data-shown', ! waiting);
                            } else {
                                frame.removeAttribute('data-shown');
                            }
                        });
                    });
                },

                /** Under the main tabs: the width of the page area, less the split screen. */
                mainArea() {
                    const main = document.querySelector('[data-shell-main]')?.getBoundingClientRect();
                    const bar = document.querySelector('[data-page-tabs] .ct-bar')?.getBoundingClientRect();
                    if (! main || ! bar) { return null; }
                    let left = main.left;
                    let right = main.right;
                    const pane = this.splitTab() ? document.querySelector('.ct-split')?.getBoundingClientRect() : null;
                    if (pane && pane.width > 0) {
                        // The pane sits at one end of the window (the right, or the left in Arabic): the page stops at its edge.
                        if (pane.left + pane.width / 2 > window.innerWidth / 2) { right = Math.min(right, pane.left); } else { left = Math.max(left, pane.right); }
                    }
                    const top = Math.max(0, bar.bottom);

                    return { left, top, width: Math.max(0, right - left), height: Math.max(0, window.innerHeight - top) };
                },

                splitArea() {
                    const body = this.splitTab() ? document.querySelector('.ct-split-body')?.getBoundingClientRect() : null;

                    return body && body.width > 0 ? { left: body.left, top: body.top, width: body.width, height: body.height } : null;
                },

                /* Opening pages. */

                /** A page opened from the shell (the side menu, the top bar, the search) goes to the tab in focus. */
                routeClick(event) {
                    if (event.button !== 0) { return; }
                    const link = event.target.closest?.('a[href]');
                    if (! link || link.closest('[data-page-tabs], [data-ct-pane]')) { return; }
                    const url = tabLink(link);
                    if (! url) { return; }

                    // Ctrl (or Cmd) click: a new tab beside, as in a browser.
                    if (event.ctrlKey || event.metaKey) {
                        if (event.type === 'click') {
                            event.preventDefault();
                            event.stopImmediatePropagation();
                            this.middleClick(event, true);
                        }

                        return;
                    }

                    const routed = this.host || (this.focusSide() === 'split' && link.closest('[data-navigation-sidebar]'));
                    if (! routed) { return; }
                    // A link Livewire opens itself (wire:navigate) is taken when it asks to (alpine:navigate); any other here.
                    const livewire = [...link.attributes].some((attribute) => attribute.name.startsWith('wire:navigate'));
                    if (livewire && this.host) { return; }
                    event.stopImmediatePropagation();
                    if (event.type !== 'click') { return; }
                    event.preventDefault();
                    link.closest('dialog')?.close();
                    this.openHere(this.host ? this.focusSide() : 'split', url.pathname + url.search);
                },

                /** Whatever this window is asked to move to (a link, the search, a button) opens in the tab in focus instead. */
                routeNavigate(event) {
                    if (! event.detail?.url) { return; }
                    const url = new URL(String(event.detail.url), window.location.href);
                    if (url.origin !== window.location.origin) { return; }
                    const fromMenu = Date.now() - menuUsedAt < 2000;
                    if (! this.host && ! (fromMenu && this.focusSide() === 'split')) { return; }
                    menuUsedAt = 0;
                    event.preventDefault();
                    setTimeout(() => { this.loading = false; }, 0);
                    document.querySelectorAll('dialog[open]').forEach((dialog) => { if (! dialog.closest('[data-page-tabs]')) { dialog.close(); } });
                    const side = this.host ? this.focusSide() : 'split';
                    const target = url.pathname + url.search;
                    // The top bar's reload asks for this window's own address: it reloads the page in focus.
                    const current = this.activeOf(side);
                    if (this.host && target === here() && current) { this.reload(current); return; }
                    this.openHere(side, target);
                },

                /** Opens a page in the side's tab on screen, in place. */
                openHere(side, url) {
                    const tab = this.activeOf(side) ?? this.activeOf('main');
                    if (! tab) { return; }
                    tab.url = url;
                    tab.title = this.titleOf(url, tab.title);
                    tab.group = this.groupOf(url);
                    const frame = frames.get(tab.id);
                    if (! frame && ! this.host && tab.side !== 'split') { window.Livewire.navigate(url); return; }
                    tab.loading = true;
                    try {
                        frame.contentWindow.Livewire.navigate(url);
                    } catch {
                        if (frame) { frame.src = url; } else { this.ensureFrame(tab); }
                    }
                    this.activate(tab);
                    this.save();
                },

                middleClick(event, ctrl = false) {
                    if (! ctrl && event.button !== 1) { return; }
                    const link = event.target.closest?.('a[href]');
                    if (! link || link.closest('[data-page-tabs]')) { return; }
                    const url = tabLink(link);
                    if (! url) { return; }
                    event.preventDefault();
                    const text = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                    const side = link.closest('[data-navigation-sidebar]') ? this.focusSide() : 'main';
                    this.open({ url: url.pathname + url.search, title: this.titleOf(url.pathname, text) }, side);
                },

                /** The side clicked last is in focus; the side menu and the top bar leave it as it is. */
                focusFrom(target) {
                    if (! target?.closest || target.closest('[data-navigation-sidebar], [data-top-bar-actions], .ct-menu')) { return; }
                    this.setFocus(target.closest('.ct-split') ? 'split' : 'main');
                },

                setFocus(side) {
                    if (this.focus !== side) { this.focus = side; this.save(); }
                },

                /** Pointing at a side menu link loads its page ahead, in the tab that will show it. */
                menuHover(event) {
                    const link = event.target.closest?.('[data-navigation-sidebar] a[href]');
                    const url = link ? tabLink(link) : null;
                    if (! url) { return; }
                    try { this.prefetch(url.pathname + url.search, frames.get(this.activeOf(this.host ? this.focusSide() : 'split')?.id)?.contentDocument); } catch {}
                },

                /** Loads a page ahead through Livewire's own prefetching, in this page or in a tab's page. */
                prefetch(url, page = document) {
                    const link = page?.querySelector('[data-ct-prefetch]');
                    if (! link || ! url) { return; }
                    link.setAttribute('href', url);
                    link.dispatchEvent(new Event('mouseenter'));
                },

                /** Pointing at a sleeping tab wakes its page, so it is there when clicked. */
                hovered(tab) {
                    if (drag || tab.closing) { return; }
                    if (this.host || tab.side === 'split') {
                        if (! frames.has(tab.id)) { setTimeout(() => { if (! frames.has(tab.id) && this.tabs.includes(tab) && ! drag) { this.ensureFrame(tab); this.layout(); } }, 150); }
                    } else if (tab.id !== this.activeId) {
                        this.prefetch(tab.url);
                    }
                },

                /** Adds a tab after the side's current one, without moving to it (unless asked). */
                open(page, side = 'main', go = false) {
                    if (this.tabs.length >= MAX) { return null; }
                    const tab = this.insert(this.make(page, side), side === 'split' ? this.split : this.activeId);
                    this.save();
                    if (go) { this.activate(tab); }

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

                /** Shows a tab: at once when its page is loaded. */
                activate(tab) {
                    this.closeMenu();
                    if (tab.side === 'split') { this.showSplit(tab); return; }
                    this.showMain(tab);
                },

                showMain(tab, focus = true) {
                    if (! tab) { return; }
                    if (focus) { this.setFocus('main'); }
                    const moved = tab.id !== this.activeId;
                    this.activeId = tab.id;
                    this.save();
                    if (this.host) {
                        this.ensureFrame(tab);
                        this.showAddress(tab);
                        this.layout();
                    } else if (moved) {
                        window.Livewire.navigate(tab.url);
                    }
                },

                showSplit(tab, focus = true) {
                    this.split = tab.id;
                    if (focus) { this.setFocus('split'); }
                    this.ensureFrame(tab);
                    this.save();
                    this.layoutSplit();
                    this.layout();
                },

                /** The tab that takes over when one leaves its side: the next one, else the one before. */
                neighbour(tab) {
                    const side = this.tabs.filter((item) => item.side === tab.side && ! item.closing);
                    const index = side.findIndex((item) => item.id === tab.id);

                    return side[index + 1] ?? side[index - 1] ?? null;
                },

                /** The split side shows the next tab, or closes when none is left. */
                paneAfter(tab) {
                    if (tab.id !== this.split) { return; }
                    const next = this.neighbour(tab);
                    if (next) { this.showSplit(next, this.focus === 'split'); } else { this.split = null; this.setFocus('main'); }
                },

                close(tab) {
                    this.closeMenu();
                    if (tab.pinned || tab.closing || (tab.side !== 'split' && this.mainOpen() <= 1) || ! this.mayLeave(tab)) { return; }
                    this.closed.push({ url: tab.url, title: tab.title, group: tab.group });
                    this.closed = this.closed.slice(-10);

                    if (tab.side === 'split') {
                        this.paneAfter(tab);
                    } else if (tab.id === this.activeId) {
                        this.showMain(this.neighbour(tab), false);
                    }

                    // The tab folds away, then leaves with its page.
                    tab.closing = true;
                    this.save();
                    this.layoutSplit();
                    this.layout();
                    setTimeout(() => { this.dropFrame(tab.id); this.tabs = this.tabs.filter((item) => item.id !== tab.id); this.save(); }, 180);
                },

                reopen() {
                    this.closeMenu();
                    const page = this.closed.pop();
                    if (page) { this.open(page, this.focusSide(), true); }
                },

                closeOthers(tab) {
                    this.closeMenu();
                    const gone = this.tabs.filter((item) => item.side === tab.side && ! item.pinned && item.id !== tab.id && this.mayLeave(item));
                    gone.forEach((item) => { this.closed.push({ url: item.url, title: item.title, group: item.group }); this.dropFrame(item.id); });
                    this.closed = this.closed.slice(-10);
                    this.tabs = this.tabs.filter((item) => ! gone.includes(item));
                    this.activate(tab);
                    this.save();
                },

                closeRight(tab) {
                    this.closeMenu();
                    const side = this.tabs.filter((item) => item.side === tab.side);
                    const index = side.findIndex((item) => item.id === tab.id);
                    const gone = side.slice(index + 1).filter((item) => ! item.pinned && this.mayLeave(item));
                    gone.forEach((item) => this.dropFrame(item.id));
                    this.tabs = this.tabs.filter((item) => ! gone.includes(item));
                    if (gone.some((item) => item.id === this.activeId || item.id === this.split)) { this.activate(tab); }
                    this.save();
                },

                /** Loads the tab's page again, fresh from the server. */
                reload(tab) {
                    this.closeMenu();
                    const frame = frames.get(tab.id);
                    if (! frame) {
                        if (! this.host && tab.side !== 'split') { tab.id === this.activeId ? window.Livewire.navigate(here()) : this.activate(tab); return; }
                        this.activate(tab);

                        return;
                    }
                    tab.loading = true;
                    try { frame.contentWindow.location.reload(); } catch { frame.src = tab.url; }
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
                 * Moves a tab to a side, before the given tab of that side (or at its end). Its page goes with it as it is,
                 * without loading again. The main side always keeps a tab: moving its last one away opens the home page there.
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
                        if (next) { this.showMain(next, false); }
                        this.showSplit(tab);
                    } else {
                        this.paneAfter(tab);
                        tab.side = 'main';
                        this.place(tab, before);
                        if (! this.host) { this.dropFrame(tab.id); }
                        this.showMain(tab);
                    }

                    this.save();
                    this.layoutSplit();
                    this.layout();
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
                        this.showSplit(this.splitTab() ?? this.splitTabs()[0]);

                        return;
                    }
                    const others = this.mainTabs().filter((tab) => tab.id !== this.activeId && ! tab.closing);
                    const chosen = others[others.length - 1];
                    if (chosen) { this.moveTo(chosen, 'split'); return; }
                    // One page only: a copy of it opens beside it.
                    const page = this.activeMain() ?? this.page();
                    this.open({ url: page.url, title: page.title, group: page.group }, 'split', true);
                },

                toggleSplit() { this.split ? this.closeSplit() : this.openSplit(); },

                /** Closing the split screen brings its tabs, with their pages, back to the main side. */
                closeSplit() {
                    this.closeMenu();
                    this.tabs.forEach((tab) => {
                        if (tab.side !== 'split') { return; }
                        tab.side = 'main';
                        if (! this.host) { this.dropFrame(tab.id); }
                    });
                    this.tabs = [...this.tabs.filter((tab) => tab.pinned), ...this.tabs.filter((tab) => ! tab.pinned)];
                    this.split = null;
                    this.setFocus('main');
                    this.save();
                    this.layoutSplit();
                    this.layout();
                },

                /** The two sides trade their pages, as they are. */
                swapSplit() {
                    const main = this.activeMain();
                    const pane = this.splitTab();
                    if (! main || ! pane) { return; }
                    main.side = 'split';
                    pane.side = 'main';
                    if (this.host) {
                        this.activeId = pane.id;
                        this.split = main.id;
                        this.ensureFrame(main);
                        this.ensureFrame(pane);
                        this.showAddress(pane);
                        this.setFocus('main');
                        this.save();
                        this.layout();

                        return;
                    }
                    this.dropFrame(pane.id);
                    this.showSplit(main, false);
                    this.setFocus('main');
                    this.showMain(pane, false);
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
                    window.Alpine.nextTick(() => this.layout());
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
                        delete document.documentElement.dataset.ctPress;
                        window.removeEventListener('pointermove', move);
                        window.removeEventListener('pointerup', up);
                        window.removeEventListener('pointercancel', cancel);
                    };
                    drag.cancel = () => { finish(); this.cancelDrag(); };
                    // While the tab is held the pages let the pointer through, so a quick move over them still drags.
                    document.documentElement.dataset.ctPress = '';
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
                    else if (event.code === 'KeyR') { event.preventDefault(); if (open[index]) { this.reload(open[index]); } }
                },

                openMenu(event, tab) {
                    const width = 248;
                    const x = rtl() ? Math.max(8, event.clientX - width) : Math.min(event.clientX, window.innerWidth - width - 8);
                    this.menu = { id: tab.id, x, y: Math.max(8, Math.min(event.clientY, window.innerHeight - 380)) };
                },

                closeMenu() { this.menu = null; },
                menuTab() { return this.tabs.find((tab) => tab.id === this.menu?.id) ?? null; },
                isActive(tab) { return tab.side === 'split' ? tab.id === this.split : tab.id === this.activeId; },
                isLoading(tab) { return tab.loading || (! this.host && tab.side !== 'split' && tab.id === this.activeId && this.loading); },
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
        'unsaved' => __('drafts.leave_warning'),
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
            {{-- The split tab's page is laid over this body (the tabs' frames, kept loaded). --}}
            <div class="ct-split-body"></div>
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
