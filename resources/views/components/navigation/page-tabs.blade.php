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
    - Split screen: a second page beside the first, in its own pane, resized by its edge; its tab is marked in the bar.
    - Alt+Shift+→ / ← moves to the next / previous tab, Alt+Shift+W closes the tab, Alt+Shift+N opens a new one.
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
    .ct-tab[data-split]::after, .ct-tab[data-split]:not([data-active])::after { content: ''; position: absolute; inset-inline: 0.6rem; bottom: 0.2rem; height: 2px; border-radius: 2px; background: var(--color-primary); opacity: 0.6; }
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
    .ct-split-head { display: flex; height: 2.6rem; flex-shrink: 0; align-items: center; gap: 0.4rem; padding-inline: 0.75rem 0.4rem; background: var(--color-secondary-soft); font-size: 0.8rem; font-weight: 600; color: var(--color-secondary-dark); }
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
</style>

<script>
    // The tabs' behaviour; the tabs last as long as the browser tab (sessionStorage), per person.
    (() => {
        const KEY = 'hc.page-tabs';
        const MAX = 30;
        const read = () => { try { return JSON.parse(sessionStorage.getItem(KEY) ?? 'null'); } catch { return null; } };
        const write = (state) => { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch {} };
        const newId = () => Date.now().toString(36) + Math.random().toString(36).slice(2, 7);
        const embedded = () => { try { return window.self !== window.top; } catch { return true; } };

        const register = () => window.Alpine.data('chromeTabs', (config) => ({
            tabs: [], activeId: null, menu: null, dragging: null, icons: {}, loading: false, closed: [],
            split: null, splitWidth: 0, splitSrc: '',

            init() {
                // Inside the split pane the page is shown bare: no second tab bar there.
                if (embedded()) { return; }

                this.icons = Object.fromEntries([...this.$el.querySelectorAll('template[data-tab-icon]')].map((t) => [t.dataset.tabIcon, t.innerHTML]));
                const saved = read();
                if (saved && saved.user === config.user && Array.isArray(saved.tabs) && saved.tabs.length > 0) {
                    this.tabs = saved.tabs.map((tab) => ({ ...tab, fresh: false, closing: false }));
                    this.activeId = this.tabs.some((tab) => tab.id === saved.activeId) ? saved.activeId : this.tabs[0].id;
                    this.closed = Array.isArray(saved.closed) ? saved.closed.slice(-10) : [];
                    this.split = saved.split && this.tabs.some((tab) => tab.id === saved.split) ? saved.split : null;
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
                window.addEventListener('resize', () => this.layoutSplit());
                window.addEventListener('scroll', () => this.closeMenu(), { passive: true });
                window.addEventListener('blur', () => this.closeMenu());
            },

            page() {
                const marker = document.querySelector('[data-page-tab]');
                const suffix = ' - ' + config.appName;
                const title = document.title.endsWith(suffix) ? document.title.slice(0, -suffix.length).trim() : document.title.trim();

                return { url: window.location.pathname + window.location.search, title: title || config.appName, group: marker?.dataset.group || 'other' };
            },

            sync() {
                const page = this.page();
                let active = this.tabs.find((tab) => tab.id === this.activeId);
                if (! active) {
                    active = { id: newId(), pinned: false, fresh: true, closing: false, ...page };
                    this.tabs.push(active);
                    this.activeId = active.id;
                    this.settle(active);
                } else {
                    Object.assign(active, page);
                }
                // The page on screen is never also in the split pane.
                if (this.split === this.activeId) { this.split = null; }
                this.save();
                this.$nextTick(() => this.$el.querySelector('[data-active]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' }));
            },

            save() {
                write({ user: config.user, activeId: this.activeId, closed: this.closed, split: this.split, splitWidth: this.splitWidth,
                    tabs: this.tabs.filter((tab) => ! tab.closing).map(({ id, pinned, url, title, group }) => ({ id, pinned, url, title, group })) });
            },

            settle(tab) { setTimeout(() => { tab.fresh = false; }, 250); },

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
                const known = config.screens[path];
                const text = (link.getAttribute('aria-label') || link.textContent || '').replace(/\s+/g, ' ').trim();
                this.open({ url: url.pathname + url.search, title: known?.label || text || path, group: known?.group || 'other' });
            },

            open(page, after = this.activeId, go = false) {
                if (this.tabs.length >= MAX) { return null; }
                const tab = { id: newId(), pinned: false, fresh: true, closing: false, ...page };
                const index = this.tabs.findIndex((item) => item.id === after);
                const pinnedEnd = this.tabs.filter((item) => item.pinned).length;
                this.tabs.splice(Math.max(index + 1, pinnedEnd), 0, tab);
                this.settle(tab);
                this.save();
                if (go) { this.activate(tab); }

                return tab;
            },

            newTab() {
                this.open({ url: config.home, title: config.homeTitle, group: 'home' }, this.tabs[this.tabs.length - 1]?.id, true);
            },

            activate(tab) {
                this.closeMenu();
                if (tab.id === this.activeId) { return; }
                // Opening the page of the split pane swaps the two sides.
                if (this.split === tab.id) {
                    this.split = this.activeId;
                    this.splitSrc = this.tabs.find((item) => item.id === this.activeId)?.url ?? '';
                }
                this.activeId = tab.id;
                this.save();
                this.layoutSplit();
                window.Livewire.navigate(tab.url);
            },

            close(tab) {
                this.closeMenu();
                if (tab.pinned || this.tabs.filter((item) => ! item.closing).length <= 1) { return; }
                const index = this.tabs.findIndex((item) => item.id === tab.id);
                this.closed.push({ url: tab.url, title: tab.title, group: tab.group });
                this.closed = this.closed.slice(-10);
                if (this.split === tab.id) { this.split = null; this.layoutSplit(); }

                const wasActive = tab.id === this.activeId;
                let next = null;
                if (wasActive) {
                    next = this.tabs.slice(index + 1).find((item) => ! item.closing) ?? this.tabs.slice(0, index).reverse().find((item) => ! item.closing);
                    this.activeId = next.id;
                }

                // The tab folds away, then leaves.
                tab.closing = true;
                this.save();
                setTimeout(() => { this.tabs = this.tabs.filter((item) => item.id !== tab.id); this.save(); }, 180);
                if (next) { window.Livewire.navigate(next.url); }
            },

            reopen() {
                this.closeMenu();
                const page = this.closed.pop();
                if (page) { this.open(page, this.activeId, true); }
            },

            closeOthers(tab) { this.keep((item) => item.pinned || item.id === tab.id, tab); },

            closeRight(tab) {
                const index = this.index(tab);
                this.keep((item, position) => item.pinned || position <= index, tab);
            },

            keep(test, fallback) {
                this.closeMenu();
                const activeKept = this.tabs.some((item, position) => item.id === this.activeId && test(item, position));
                this.tabs = this.tabs.filter((item, position) => test(item, position));
                if (this.split && ! this.tabs.some((item) => item.id === this.split)) { this.split = null; this.layoutSplit(); }
                if (! activeKept) {
                    this.activeId = fallback.id;
                    this.save();
                    window.Livewire.navigate(fallback.url);

                    return;
                }
                this.save();
            },

            reload(tab) {
                this.closeMenu();
                if (tab.id === this.activeId) { window.Livewire.navigate(window.location.pathname + window.location.search); return; }
                if (tab.id === this.split) { this.$refs.splitFrame?.contentWindow?.location.reload(); return; }
                this.activate(tab);
            },

            duplicate(tab) {
                this.closeMenu();
                this.open({ url: tab.url, title: tab.title, group: tab.group }, tab.id);
            },

            togglePin(tab) {
                this.closeMenu();
                tab.pinned = ! tab.pinned;
                this.tabs = [...this.tabs.filter((item) => item.pinned), ...this.tabs.filter((item) => ! item.pinned)];
                this.save();
            },

            /* The split screen. */
            splitTab() { return this.tabs.find((tab) => tab.id === this.split) ?? null; },

            /** Shows a tab beside the one on screen; without a choice, the last other tab, or a copy of this page. */
            openSplit(tab = null) {
                this.closeMenu();
                let chosen = tab && tab.id !== this.activeId ? tab : null;
                if (! chosen) {
                    const others = this.tabs.filter((item) => item.id !== this.activeId && ! item.closing);
                    chosen = others[others.length - 1] ?? this.open({ ...this.page() }, this.activeId);
                }
                if (! chosen) { return; }
                this.split = chosen.id;
                this.splitSrc = chosen.url;
                this.save();
                this.layoutSplit();
            },

            toggleSplit() { this.split ? this.closeSplit() : this.openSplit(); },

            closeSplit() {
                this.split = null;
                this.save();
                this.layoutSplit();
            },

            /** The pane's page becomes the main one, and the main one goes to the pane. */
            swapSplit() {
                const tab = this.splitTab();
                if (tab) { this.activate(tab); }
            },

            /** Places the pane under the top bar, at its width, and gives the page room for it. */
            layoutSplit() {
                const root = document.documentElement;
                const header = document.querySelector('[data-top-bar-actions]');
                root.style.setProperty('--ct-split-top', (header ? Math.round(header.getBoundingClientRect().bottom) : 64) + 'px');
                const width = Math.min(Math.max(this.splitWidth || window.innerWidth * 0.45, 340), window.innerWidth * 0.7);
                root.style.setProperty('--ct-split-w', Math.round(width) + 'px');
                if (this.split) { root.dataset.split = ''; } else { delete root.dataset.split; }
            },

            resizeSplit(event) {
                event.preventDefault();
                const root = document.documentElement;
                const rtl = root.dir === 'rtl';
                root.dataset.ctResizing = '';
                const move = (moving) => {
                    this.splitWidth = rtl ? moving.clientX : window.innerWidth - moving.clientX;
                    this.layoutSplit();
                };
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
                    const title = frame.contentDocument.title;
                    const suffix = ' - ' + config.appName;
                    tab.url = location.pathname + location.search;
                    tab.title = (title.endsWith(suffix) ? title.slice(0, -suffix.length) : title).trim() || tab.title;
                    const path = location.pathname.replace(/^\/+/, '');
                    tab.group = config.screens[path]?.group || tab.group;
                    this.save();
                    frame.contentWindow.addEventListener('livewire:navigated', () => this.splitLoaded(frame), { once: true });
                } catch {}
            },

            keys(event) {
                if (! event.altKey || ! event.shiftKey) { return; }
                const open = this.tabs.filter((tab) => ! tab.closing);
                const index = open.findIndex((tab) => tab.id === this.activeId);
                const forward = document.documentElement.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
                const backward = forward === 'ArrowLeft' ? 'ArrowRight' : 'ArrowLeft';
                if (event.key === forward && open.length > 1) { event.preventDefault(); this.activate(open[(index + 1) % open.length]); }
                else if (event.key === backward && open.length > 1) { event.preventDefault(); this.activate(open[(index - 1 + open.length) % open.length]); }
                else if (event.code === 'KeyW') { event.preventDefault(); const tab = open[index]; if (tab) { this.close(tab); } }
                else if (event.code === 'KeyN') { event.preventDefault(); this.newTab(); }
            },

            openMenu(event, tab) {
                const width = 240;
                const rtl = document.documentElement.dir === 'rtl';
                const x = rtl ? Math.max(8, event.clientX - width) : Math.min(event.clientX, window.innerWidth - width - 8);
                this.menu = { id: tab.id, x, y: Math.min(event.clientY, window.innerHeight - 340) };
            },

            closeMenu() { this.menu = null; },
            menuTab() { return this.tabs.find((tab) => tab.id === this.menu?.id) ?? null; },
            index(tab) { return this.tabs.findIndex((item) => item.id === tab.id); },
            openCount() { return this.tabs.filter((tab) => ! tab.closing).length; },

            dragStart(event, tab) {
                this.dragging = tab.id;
                event.dataTransfer.effectAllowed = 'move';
                event.dataTransfer.setData('text/plain', tab.id);
            },

            dragOver(event, target) {
                const dragged = this.tabs.find((tab) => tab.id === this.dragging);
                if (! dragged || dragged.id === target.id || dragged.pinned !== target.pinned) { return; }
                event.preventDefault();
                const from = this.index(dragged);
                const to = this.index(target);
                this.tabs.splice(from, 1);
                this.tabs.splice(to, 0, dragged);
            },

            dragEnd() { this.dragging = null; this.save(); },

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
    x-on:keydown.escape.window="closeMenu()"
    x-on:click.outside="closeMenu()"
>
    @foreach ($tabIcons as $group => $icon)
        <template data-tab-icon="{{ $group }}"><flux:icon :name="$icon" variant="micro" class="size-4" /></template>
    @endforeach

    <div class="ct-bar">
        <div role="tablist" aria-label="{{ __('common.tabs.label') }}" class="ct-strip">
            <template x-for="tab in tabs" :key="tab.id">
                <div
                    role="tab"
                    tabindex="0"
                    draggable="true"
                    :aria-selected="(tab.id === activeId).toString()"
                    :data-active="tab.id === activeId ? '' : null"
                    :data-pinned="tab.pinned ? '' : null"
                    :data-split="tab.id === split ? '' : null"
                    :data-dragging="dragging === tab.id ? '' : null"
                    :title="tab.title"
                    class="ct-tab"
                    :class="{ 'ct-fresh': tab.fresh, 'ct-closing': tab.closing }"
                    x-on:click="activate(tab)"
                    x-on:keydown.enter.prevent="activate(tab)"
                    x-on:auxclick.prevent="$event.button === 1 && close(tab)"
                    x-on:mousedown="$event.button === 1 && $event.preventDefault()"
                    x-on:contextmenu.prevent="openMenu($event, tab)"
                    x-on:dragstart="dragStart($event, tab)"
                    x-on:dragover="dragOver($event, tab)"
                    x-on:drop.prevent="dragEnd()"
                    x-on:dragend="dragEnd()"
                    data-test="page-tab"
                >
                    <span class="ct-icon" aria-hidden="true">
                        <span x-show="tab.id === activeId && loading" class="ct-spin"></span>
                        <span x-show="! (tab.id === activeId && loading)" x-html="icon(tab.group)"></span>
                    </span>
                    <span x-show="! tab.pinned" class="ct-title" x-text="tab.title"></span>
                    <button type="button" x-show="! tab.pinned && openCount() > 1" class="ct-close" x-on:click.stop="close(tab)" aria-label="{{ __('common.tabs.close') }}" title="{{ __('common.tabs.close') }} (Alt+Shift+W)" data-test="page-tab-close">
                        <flux:icon.x-mark variant="micro" class="size-3.5" />
                    </button>
                    <span class="ct-sep" aria-hidden="true"></span>
                </div>
            </template>
            <button type="button" class="ct-tool" x-on:click="newTab()" title="{{ __('common.tabs.new_tab') }} (Alt+Shift+N)" aria-label="{{ __('common.tabs.new_tab') }}" data-test="page-tab-new">
                <flux:icon.plus variant="micro" class="size-4" />
            </button>
        </div>
        <button type="button" class="ct-tool ct-split-tool" x-on:click="toggleSplit()" :data-on="split ? '' : null" :title="split ? @js(__('common.tabs.split_close')) : @js(__('common.tabs.split'))" aria-label="{{ __('common.tabs.split') }}" data-test="page-tab-split">
            <flux:icon name="view-columns" variant="micro" class="size-4" />
        </button>
        <div class="ct-progress" x-show="loading" x-cloak></div>
    </div>

    {{-- The right-click menu of a tab. --}}
    <div x-show="menu !== null" x-cloak x-transition.opacity.duration.100ms class="ct-menu" :style="menu ? `left: ${menu.x}px; top: ${menu.y}px` : ''" role="menu" data-test="page-tab-menu">
        <template x-if="menuTab()">
            <div>
                <button type="button" role="menuitem" x-on:click="newTab(); closeMenu()"><span>{{ __('common.tabs.new_tab') }}</span><span class="ct-kbd">Alt+Shift+N</span></button>
                <button type="button" role="menuitem" x-on:click="reload(menuTab())">{{ __('common.tabs.reload') }}</button>
                <button type="button" role="menuitem" x-on:click="duplicate(menuTab())">{{ __('common.tabs.duplicate') }}</button>
                <button type="button" role="menuitem" x-on:click="togglePin(menuTab())" x-text="menuTab().pinned ? @js(__('common.tabs.unpin')) : @js(__('common.tabs.pin'))"></button>
                <button type="button" role="menuitem" class="ct-split-tool" :disabled="menuTab().id === activeId" x-on:click="openSplit(menuTab())">{{ __('common.tabs.split_open') }}</button>
                <hr>
                <button type="button" role="menuitem" :disabled="menuTab().pinned || openCount() <= 1" x-on:click="close(menuTab())"><span>{{ __('common.tabs.close') }}</span><span class="ct-kbd">Alt+Shift+W</span></button>
                <button type="button" role="menuitem" :disabled="openCount() <= 1" x-on:click="closeOthers(menuTab())">{{ __('common.tabs.close_others') }}</button>
                <button type="button" role="menuitem" :disabled="index(menuTab()) >= tabs.length - 1" x-on:click="closeRight(menuTab())">{{ __('common.tabs.close_right') }}</button>
                <hr>
                <button type="button" role="menuitem" :disabled="closed.length === 0" x-on:click="reopen()">{{ __('common.tabs.reopen') }}</button>
            </div>
        </template>
    </div>

    {{-- The split screen's pane. --}}
    <template x-if="split && splitTab()">
        <aside class="ct-split" aria-label="{{ __('common.tabs.split') }}" data-test="page-split">
            <div class="ct-split-grip" x-on:pointerdown="resizeSplit($event)" x-on:dblclick="splitWidth = 0; layoutSplit(); save()" title="{{ __('common.tabs.split_resize') }}"></div>
            <div class="ct-split-head">
                <span class="ct-icon" x-html="icon(splitTab().group)"></span>
                <span class="ct-title" x-text="splitTab().title"></span>
                <button type="button" class="ct-tool" x-on:click="swapSplit()" title="{{ __('common.tabs.split_swap') }}" aria-label="{{ __('common.tabs.split_swap') }}"><flux:icon name="arrows-right-left" variant="micro" class="size-4" /></button>
                <button type="button" class="ct-tool" x-on:click="$refs.splitFrame.contentWindow.location.reload()" title="{{ __('common.tabs.reload') }}" aria-label="{{ __('common.tabs.reload') }}"><flux:icon name="arrow-path" variant="micro" class="size-4" /></button>
                <button type="button" class="ct-tool" x-on:click="closeSplit()" title="{{ __('common.tabs.split_close') }}" aria-label="{{ __('common.tabs.split_close') }}"><flux:icon name="x-mark" variant="micro" class="size-4" /></button>
            </div>
            <iframe x-ref="splitFrame" :src="splitSrc" x-on:load="splitLoaded($event.target)" title="{{ __('common.tabs.split') }}"></iframe>
        </aside>
    </template>
</div>
