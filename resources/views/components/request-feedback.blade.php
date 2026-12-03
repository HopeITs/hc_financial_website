{{--
    General polish of every signed-in page (finance request of 2026-12-03), written here so it never depends on a rebuilt
    front end:

    - A request that does not go through (a server error, no permission, an item gone, the program being updated) says
      so in a short message in the person's language, instead of Livewire's raw window; with APP_DEBUG on, IT still sees
      the raw error. An expired session keeps its own window (components/session-expired).
    - Losing and getting back the internet connection is said in a short message.
    - Pointing at a link to another page loads that page ahead (Livewire's own prefetching, through the tabs' hidden link
      in components/navigation/page-tabs), so opening it is quick.

    The listeners are set once per browser tab; the texts are refreshed on each page, so they follow the language.
--}}
<script>
    (() => {
        window.hcRequestFeedback = {
            debug: @js((bool) config('app.debug')),
            texts: @js(__('errors.request')),
        };
        if (window.hcRequestFeedbackReady) { return; }
        window.hcRequestFeedbackReady = true;

        const text = (key) => window.hcRequestFeedback.texts[key] ?? key;

        /** A short message: Flux's toast when it is there, else a small one of our own. */
        const say = (message, variant = 'danger') => {
            if (window.Flux?.toast) {
                window.Flux.toast({ text: message, variant });

                return;
            }
            const note = document.createElement('div');
            note.setAttribute('role', variant === 'danger' ? 'alert' : 'status');
            note.className = 'hc-note';
            note.dataset.variant = variant;
            note.textContent = message;
            document.documentElement.appendChild(note);
            setTimeout(() => note.remove(), 6000);
        };

        const hook = () => window.Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                // 419 is the expired session's own window; with debugging on IT sees the raw error.
                if (status === 419 || (window.hcRequestFeedback.debug && status >= 500)) { return; }
                const key = { 403: 'forbidden', 404: 'missing', 429: 'too_many', 503: 'busy' }[status] ?? (status >= 500 ? 'server' : null);
                if (! key) { return; }
                preventDefault();
                say(text(key));
            });
        });
        if (window.Livewire?.hook) { hook(); } else { document.addEventListener('livewire:init', hook, { once: true }); }

        window.addEventListener('offline', () => say(text('offline'), 'warning'));
        window.addEventListener('online', () => say(text('online'), 'success'));

        // Pointing at a page link for a moment loads its page ahead. Links that already do (wire:navigate.hover) are left alone.
        let waiting = null;
        document.addEventListener('pointerover', (event) => {
            const link = event.target.closest?.('a[wire\\:navigate]');
            if (! link || link === waiting?.link) { return; }
            clearTimeout(waiting?.timer);
            waiting = { link, timer: setTimeout(() => {
                const ahead = document.querySelector('[data-ct-prefetch]');
                const url = new URL(link.href, window.location.href);
                if (! ahead || url.origin !== window.location.origin || url.pathname === window.location.pathname) { return; }
                ahead.setAttribute('href', url.pathname + url.search);
                ahead.dispatchEvent(new Event('mouseenter'));
            }, 90) };
            link.addEventListener('pointerout', () => { clearTimeout(waiting?.timer); waiting = null; }, { once: true });
        }, true);
    })();
</script>
<style>
    .hc-note { position: fixed; inset-inline: 0; bottom: 1.25rem; z-index: 90; width: fit-content; max-width: min(32rem, calc(100vw - 2rem)); margin-inline: auto; border-radius: 0.75rem; padding: 0.75rem 1rem; font-size: 0.875rem; color: var(--color-white); background: var(--color-status-critical); box-shadow: 0 10px 30px rgb(16 24 40 / 0.2); }
    .hc-note[data-variant='warning'] { background: var(--color-status-warn); }
    .hc-note[data-variant='success'] { background: var(--color-status-good); }
</style>
