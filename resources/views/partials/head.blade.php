<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="csrf-token" content="{{ csrf_token() }}" />

<title>
    {{ filled($title ?? null) ? $title.' - '.__('common.app_name') : __('common.app_name') }}
</title>

<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
{{-- Installable as the "HC Finance" app, like HC Tracking (finance request of 2026-12-02). --}}
<link rel="apple-touch-icon" href="{{ asset('app-icons/apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<meta name="application-name" content="HC Finance">
<meta name="apple-mobile-web-app-title" content="HC Finance">
<meta name="mobile-web-app-capable" content="yes">
<meta name="theme-color" content="#dcddde" media="(prefers-color-scheme: light)" data-theme-color="light">
<meta name="theme-color" content="#1c1d20" media="(prefers-color-scheme: dark)" data-theme-color="dark">

{{-- Before the first paint: the chart sidebar's remembered width, or its folded rail (resources/js/sidebar-resize.js keeps them across pages). --}}
<script>
    try {
        const root = document.documentElement;
        const width = Number(localStorage.getItem('menu-width'));
        if (localStorage.getItem('menu-collapsed') === '1') {
            root.dataset.treeCollapsed = '1';
            root.style.setProperty('--sidebar-w', '56px');
        } else if (width) {
            root.style.setProperty('--sidebar-w', Math.min(640, Math.max(240, Math.round(width))) + 'px');
        }
    } catch (e) {}
</script>

{{-- A page shown in the split screen's pane (components/navigation/page-tabs) is bare: no top bar, menu, tabs or footer. --}}
<script>
    (() => {
        let inPane = true;
        try { inPane = window.self !== window.top; } catch (e) {}
        if (! inPane) { return; }
        // Moving to another page inside the pane replaces <html>'s attributes; the mark comes back before it is shown.
        const mark = () => { document.documentElement.dataset.embedded = ''; };
        mark();
        document.addEventListener('livewire:navigating', (event) => event.detail?.onSwap?.(mark));
        document.addEventListener('livewire:navigated', mark);
    })();
</script>
{{-- Signed out inside a tab's page (the session ended): the whole window goes to sign in, not the tab. --}}
@guest
    <script>
        try { if (window.self !== window.top && window.top.location.origin === window.location.origin) { window.top.location.href = window.location.href; } } catch (e) {}
    </script>
@endguest
<style>
    html[data-embedded] [data-top-bar-actions], html[data-embedded] [data-navigation-sidebar], html[data-embedded] [data-page-tabs],
    html[data-embedded] [data-shell-footer], html[data-embedded] [x-persist="assistant"] { display: none !important; }
    html[data-embedded] [data-shell-main] { padding-top: 0.5rem !important; }
</style>

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
