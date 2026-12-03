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
    - Alt+Shift+→ / ← moves to the next / previous tab, Alt+Shift+W closes it, Alt+Shift+N opens a new one,
      Alt+Shift+S opens or closes the split screen.
--}}
<style>
    .ct-bar { position: relative; display: flex; align-items: flex-end; gap: 0; min-height: 2.6rem; padding: 0.4rem 0.5rem 0; background: var(--color-secondary-soft); user-select: none; }
    .dark .ct-bar { background: var(--color-surface-1); }
    .ct-strip { display: flex; min-width: 0; flex: 1; align-items: flex-end; overflow: hidden; }
    .ct-tab { position: relative; display: flex; min-width: 2.75rem; height: 2.15rem; flex: 0 1 14.5rem; align-items: center; gap: 0.5rem; border-radius: 0.7rem 0.7rem 0 0; padding-inline: 0.75rem 0.4rem; font-size: 0.8rem; color: var(--color-secondary-medium); cursor: default; transition: background-color 0.15s, color 0.15s, flex-basis 0.18s ease, min-width 0.18s ease, opacity 0.18s ease, padding 0.18s ease; }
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
    .ct-tab[data-dragging] { opacity: 0.45; }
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
    .ct-progress { position: absolute; inset-inline: 0; bottom: -2px; z-index: 3; height: 2px; overflow: hidden; pointer-events: none; }
    .ct-progress::before { content: ''; position: absolute; inset-block: 0; width: 35%; background: var(--color-primary); animation: ct-load 0.9s ease-in-out infinite; }
    @keyframes ct-load { from { inset-inline-start: -35%; } to { inset-inline-start: 100%; } }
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
    .ct-drop { position: fixed; top: var(--ct-split-top, 4rem); bottom: 0; z-index: 45; display: grid; place-items: center; margin: 0.5rem; border: 2px dashed var(--color-secondary-light); border-radius: 1rem; background: rgb(255 255 255 / 0.55); font-size: 0.95rem; font-weight: 700; color: var(--color-secondary-medium); backdrop-filter: blur(2px); transition: background-color 0.12s, border-color 0.12s, color 0.12s; }
    .dark .ct-drop { background: rgb(0 0 0 / 0.35); color: var(--color-ink-muted); }
    .ct-drop[data-over] { border-color: var(--color-primary); background: rgb(190 31 36 / 0.08); color: var(--color-primary); }
    .ct-drop-main { top: var(--ct-drop-main-top, 7rem); inset-inline-start: 0; inset-inline-end: var(--ct-drop-end, 50vw); }
    .ct-drop-split { top: var(--ct-drop-split-top, 7rem); inset-inline-end: 0; width: var(--ct-drop-w, 50vw); }
    html[data-ct-dragging] .ct-split iframe { pointer-events: none; }
</style>

<script>
    // The tabs' behaviour; the tabs last as long as the browser tab (sessionStorage), per person. Each tab is on the main
    // side or on the split side; `activeId` is the main side's page, `split` the split side's.
    (() => {
        const KEY = 'hc.page-tabs';
        const MAX = 30;
        const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY) ?? 'null'); } catch { return null; } };
        const write = (state) => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch {} };
        const newId = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
        const embedded = () => { try { return window.self !== window.top; } catch { return true; } };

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

        const register = () => window.Alpine.data('chromeTabs', (config) => ({
            tabs: [], activeId: null, menu: null, dragging: null, zones: false, over: null, icons: {}, loading: false, closed: [],
            split: null, splitWidth: 0, splitSrc: '',

            init() {
                // Inside the split pane the page is shown bare: no second tab bar there, only the bridge for its links.
                if (embedded()) { bridge(); return; }

                this.icons = Object.fromEntries([...this.$el.querySelectorAll('template[data-tab-icon]')].map((t) => [t.dataset.tabIcon, t.innerHTML]));
                const saved = read();
                if (saved && saved.user === config.user && Array.isArray(saved.tabs) && saved.tabs.length > 0) {
                    this.tabs = saved.tabs.map((tab) => ({ ...tab, side: tab.side === 'split' || tab.id === saved.split ? 'split' : 'main', fresh: false, closing: false }));
                    this.activeId = this.tabs.some((tab) => tab.id === saved.activeId && tab.side === 'main') ? saved.activeId : (this.mainTabs()[0]?.id ?? null);
                    this.closed = Array.isArray(saved.closed) ? saved.closed.slice(-10) : [];
                    this.split = this.tabs.some((tab) => tab.id === saved.split && tab.side === 'split') ? saved.split : (this.splitTabs()[0]?.id ?? null);
                    this.splitWidth = Number(saved.splitWidth) || 0;
                    this.splitSrc = this.splitTab()?.url ?? '';
                }

                this.sync();
                this.layoutSplit();

                document.addEventListener('livewire:navigate', () => { this.loading = true; });
                document.addEventListener('livewire:navigated', () => { this.loading = false; this.sync(); this.layoutSplit(); });
                document.addEventListener('auxclick', (event) => this.middleClick(event));
                document.addEventListener('mousedown', (event) => { if (event.button === 1 && this.linkOf(event)) { event.preventDefault(); } });
                document.addEventListener('keydown', (event) => this.keys(event));
                window.addEventListener('message', (event) => this.fromPane(event));
                window.addEventListener('resize', () => this.layoutSplit());
                window.addEventListener('scroll', () => this.closeMenu(), { passive: true });
                window.addEventListener('blur', () => this.closeMenu());
            },

            /* The two sides. */
            mainTabs() { return this.tabs.filter((tab) => tab.side !== 'split'); },
            splitTabs() { return this.tabs.filter((tab) => tab.side === 'split'); },
            splitTab() { return this.tabs.find((tab) => tab.id === this.split && tab.side === 'split') ?? null; },
            mainOpen() { return this.mainTabs().filter((tab) => ! tab.closing).length; },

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
                this.$nextTick(() => this.$el.querySelector('.ct-bar [data-active]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }));
            },

            make(page, side) {
                const tab = { id: newId(), pinned: false, fresh: true, closing: false, side, url: page.url, title: page.title, group: page.group || this.groupOf(page.url) };
                setTimeout(() => { tab.fresh = false; }, 250);

                return tab;
            },

            groupOf(url) {
                const path = String(url).split('?')[0].replace(/^\/+/, '');

                return config.screens[path]?.group || 'other';
            },

            save() {
                write({ user: config.user, activeId: this.activeId, closed: this.closed, split: this.split, splitWidth: this.splitWidth,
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
                const path = url.pathname.replace(/^\/+/, '');
                const text = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                this.open({ url: url.pathname + url.search, title: config.screens[path]?.label || text || path }, 'main');
            },

            /** A link middle-clicked in the split pane opens a tab on the split side. */
            fromPane(event) {
                if (event.origin !== window.location.origin || event.data?.hcTab !== 'open') { return; }
                const path = String(event.data.url).split('?')[0].replace(/^\/+/, '');
                this.open({ url: event.data.url, title: config.screens[path]?.label || event.data.title || path }, 'split');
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

            newTab(side = 'main') {
                this.closeMenu();
                this.open({ url: config.home, title: config.homeTitle, group: 'home' }, side, true);
            },

            /** Shows a tab: on the main side by opening its page, on the split side in the pane. */
            activate(tab) {
                this.closeMenu();
                if (tab.side === 'split') { this.showInSplit(tab); return; }
                if (tab.id === this.activeId) { return; }
                this.activeId = tab.id;
                this.save();
                window.Livewire.navigate(tab.url);
            },

            showInSplit(tab) {
                if (this.split !== tab.id) {
                    this.split = tab.id;
                    this.splitSrc = tab.url;
                }
                this.save();
                this.layoutSplit();
            },

            /** The tab that takes over when one leaves its side: the next one, else the one before. */
            neighbour(tab) {
                const side = this.tabs.filter((item) => item.side === tab.side && ! item.closing);
                const index = side.findIndex((item) => item.id === tab.id);

                return side[index + 1] ?? side[index - 1] ?? null;
            },

            close(tab) {
                this.closeMenu();
                if (tab.pinned || tab.closing || (tab.side !== 'split' && this.mainOpen() <= 1)) { return; }
                this.closed.push({ url: tab.url, title: tab.title, group: tab.group });
                this.closed = this.closed.slice(-10);
                const next = this.neighbour(tab);

                if (tab.side === 'split') {
                    if (tab.id === this.split) {
                        this.split = next?.id ?? null;
                        this.splitSrc = next?.url ?? '';
                    }
                } else if (tab.id === this.activeId && next) {
                    this.activeId = next.id;
                    window.Livewire.navigate(next.url);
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
                if (page) { this.open(page, 'main', true); }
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
                    this.$root.querySelector('.ct-split iframe')?.contentWindow?.location.reload();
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
             * Moves a tab to a side, before the given tab of that side (or at its end). On the main side it opens; on the split
             * side it shows in the pane, which opens for it. The main side always keeps a page: moving its last tab away
             * leaves the home page there.
             */
            moveTo(tab, side, before = null) {
                this.closeMenu();
                if (! tab || tab.closing) { return; }
                const from = tab.side === 'split' ? 'split' : 'main';

                if (from === side) {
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
                    this.split = tab.id;
                    this.splitSrc = tab.url;
                    if (next) {
                        this.activeId = next.id;
                        window.Livewire.navigate(next.url);
                    }
                } else {
                    if (tab.id === this.split) {
                        const next = this.neighbour(tab);
                        this.split = next?.id ?? null;
                        this.splitSrc = next?.url ?? '';
                    }
                    tab.side = 'main';
                    this.place(tab, before);
                    this.activeId = tab.id;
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
                if (! tab.pinned) { index = Math.max(index, this.tabs.filter((item) => item.pinned).length); }
                this.tabs.splice(index, 0, tab);
            },

            otherSide(tab) { return tab.side === 'split' ? 'main' : 'split'; },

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
                this.splitSrc = '';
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
                this.split = main.id;
                this.splitSrc = main.url;
                this.activeId = pane.id;
                this.save();
                this.layoutSplit();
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
                const rtl = root.dir === 'rtl';
                root.dataset.ctResizing = '';
                const move = (moving) => { this.splitWidth = rtl ? moving.clientX : window.innerWidth - moving.clientX; this.layoutSplit(); };
                const stop = () => {
                    window.removeEventListener('pointermove', move);
                    window.removeEventListener('pointerup', stop);
                    delete root.dataset.ctResizing;
                    this.save();
                };
                window.addEventListener('pointermove', move);
                window.addEventListener('pointerup', stop);
            },

            /** The pane's page moved on: its tab follows it. */
            splitLoaded(frame) {
                const tab = this.splitTab();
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
                    frame.contentWindow.addEventListener('livewire:navigated', () => this.splitLoaded(frame), { once: true });
                } catch {}
            },

            /* Dragging a tab: within its side, onto a tab of the other side, or onto one of the two sides. */
            dragStart(event, tab) {
                this.closeMenu();
                this.dragging = tab.id;
                document.documentElement.dataset.ctDragging = '';
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', tab.id);
                // The drop places come once the drag has begun (changing the page under the pointer earlier stops it), and
                // leave the two tab strips uncovered, so a tab can also be dropped between the other side's tabs.
                const root = document.documentElement;
                const bar = this.$root.querySelector('.ct-bar')?.getBoundingClientRect();
                const head = this.$root.querySelector('.ct-split-head')?.getBoundingClientRect();
                root.style.setProperty('--ct-drop-main-top', Math.round(bar ? Math.max(bar.bottom, 0) : 64) + 'px');
                root.style.setProperty('--ct-drop-split-top', Math.round(head ? head.bottom : (bar ? Math.max(bar.bottom, 0) : 64)) + 'px');
                requestAnimationFrame(() => { this.zones = this.dragging !== null; });
            },

            draggedTab() { return this.tabs.find((tab) => tab.id === this.dragging) ?? null; },

            dragOverTab(event, target) {
                const dragged = this.draggedTab();
                if (! dragged || dragged.id === target.id) { return; }
                event.preventDefault();
                // Within one side the tabs make room as the tab passes over them.
                if (dragged.side === target.side && dragged.pinned === target.pinned) {
                    const from = this.tabs.indexOf(dragged);
                    const to = this.tabs.indexOf(target);
                    this.tabs.splice(from, 1);
                    this.tabs.splice(to, 0, dragged);
                }
            },

            dropOnTab(target) {
                const dragged = this.draggedTab();
                if (dragged && dragged.side !== target.side) { this.moveTo(dragged, target.side, target); }
                this.dragEnd();
            },

            dropOnSide(side) {
                const dragged = this.draggedTab();
                if (dragged && (dragged.side === 'split' ? 'split' : 'main') !== side) { this.moveTo(dragged, side); }
                this.dragEnd();
            },

            dragEnd() {
                this.dragging = null;
                this.zones = false;
                this.over = null;
                delete document.documentElement.dataset.ctDragging;
                this.save();
            },

            keys(event) {
                if (! event.altKey || ! event.shiftKey) { return; }
                const open = this.mainTabs().filter((tab) => ! tab.closing);
                const index = open.findIndex((tab) => tab.id === this.activeId);
                const forward = document.documentElement.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
                const backward = forward === 'ArrowLeft' ? 'ArrowRight' : 'ArrowLeft';
                if (event.key === forward && open.length > 1) { event.preventDefault(); this.activate(open[(index + 1) % open.length]); }
                else if (event.key === backward && open.length > 1) { event.preventDefault(); this.activate(open[(index - 1 + open.length) % open.length]); }
                else if (event.code === 'KeyW') { event.preventDefault(); if (open[index]) { this.close(open[index]); } }
                else if (event.code === 'KeyN') { event.preventDefault(); this.newTab(); }
                else if (event.code === 'KeyS') { event.preventDefault(); this.toggleSplit(); }
            },

            openMenu(event, tab) {
                const width = 248;
                const rtl = document.documentElement.dir === 'rtl';
                const x = rtl ? Math.max(8, event.clientX - width) : Math.min(event.clientX, window.innerWidth - width - 8);
                this.menu = { id: tab.id, x, y: Math.max(8, Math.min(event.clientY, window.innerHeight - 380)) };
            },

            closeMenu() { this.menu = null; },
            menuTab() { return this.tabs.find((tab) => tab.id === this.menu?.id) ?? null; },
            isActive(tab) { return tab.side === 'split' ? tab.id === this.split : tab.id === this.activeId; },
            canClose(tab) { return ! tab.pinned && (tab.side === 'split' || this.mainOpen() > 1); },
            icon(group) { return this.icons[group] ?? this.icons.other ?? ''; },
        }));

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
    x-on:keydown.escape.window="closeMenu(); dragging && dragEnd()"
    x-on:click.outside="closeMenu()"
>
    @foreach ($tabIcons as $group => $icon)
        <template data-tab-icon="{{ $group }}"><flux:icon :name="$icon" variant="micro" class="size-4" /></template>
    @endforeach

    {{-- The main side's tabs. --}}
    <div class="ct-bar">
        <div role="tablist" aria-label="{{ __('common.tabs.label') }}" class="ct-strip" x-on:dragover.prevent x-on:drop.prevent="dropOnSide('main')">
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
        <div class="ct-progress" x-show="loading" x-cloak></div>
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
    <template x-if="split && splitTab()">
        <aside class="ct-split" aria-label="{{ __('common.tabs.split') }}" data-test="page-split">
            <div class="ct-split-grip" x-on:pointerdown="resizeSplit($event)" x-on:dblclick="splitWidth = 0; layoutSplit(); save()" title="{{ __('common.tabs.split_resize') }}"></div>
            <div class="ct-split-head">
                <div role="tablist" aria-label="{{ __('common.tabs.split') }}" class="ct-strip" x-on:dragover.prevent x-on:drop.prevent="dropOnSide('split')" data-test="split-tabs">
                    <template x-for="tab in splitTabs()" :key="tab.id">
                        @include('components.navigation.page-tab', ['side' => 'split'])
                    </template>
                    <button type="button" class="ct-tool" x-on:click="newTab('split')" title="{{ __('common.tabs.new_tab') }}" aria-label="{{ __('common.tabs.new_tab') }}"><flux:icon.plus variant="micro" class="size-4" /></button>
                </div>
                <button type="button" class="ct-tool" x-on:click="swapSplit()" title="{{ __('common.tabs.split_swap') }}" aria-label="{{ __('common.tabs.split_swap') }}" data-test="split-swap"><flux:icon name="arrows-right-left" variant="micro" class="size-4" /></button>
                <button type="button" class="ct-tool" x-on:click="closeSplit()" title="{{ __('common.tabs.split_close') }}" aria-label="{{ __('common.tabs.split_close') }}" data-test="split-close"><flux:icon name="x-mark" variant="micro" class="size-4" /></button>
            </div>
            <iframe :src="splitSrc" x-on:load="splitLoaded($event.target)" title="{{ __('common.tabs.split') }}"></iframe>
        </aside>
    </template>

    {{-- While a tab is dragged: the two sides to drop it on. --}}
    <template x-if="zones && dragging">
        <div>
            <div class="ct-drop ct-drop-main" :data-over="over === 'main' ? '' : null" x-show="draggedTab()?.side === 'split'"
                x-on:dragover.prevent="over = 'main'" x-on:dragleave="over = null" x-on:drop.prevent="dropOnSide('main')" data-test="drop-main">
                {{ __('common.tabs.drop_main') }}
            </div>
            <div class="ct-drop ct-drop-split ct-split-tool" :data-over="over === 'split' ? '' : null" x-show="draggedTab()?.side !== 'split'"
                x-on:dragover.prevent="over = 'split'" x-on:dragleave="over = null" x-on:drop.prevent="dropOnSide('split')" data-test="drop-split">
                {{ __('common.tabs.drop_split') }}
            </div>
        </div>
    </template>
</div>
