/**
 * The installable app (finance request of 2026-12-02, like HC Tracking): registers the service worker that makes the
 * site installable, and keeps the browser's install offer for the "Install the app" item of the user menu.
 *
 * window.hcFinanceApp.state() is 'installed', 'available' or 'unavailable'; every change is announced as the
 * 'hc-app-install-change' window event.
 */

if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).catch(() => null);
}

let installPrompt = null;

const standalone = () => window.matchMedia('(display-mode: standalone)').matches;

function announceInstallState() {
    window.dispatchEvent(new CustomEvent('hc-app-install-change', { detail: window.hcFinanceApp.state() }));
}

window.hcFinanceApp = {
    state() {
        if (standalone()) {
            return 'installed';
        }

        return installPrompt ? 'available' : 'unavailable';
    },

    async install() {
        if (!installPrompt) {
            return 'unavailable';
        }

        installPrompt.prompt();
        const { outcome } = await installPrompt.userChoice;
        installPrompt = null;
        announceInstallState();

        return outcome;
    },
};

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    announceInstallState();
});

window.addEventListener('appinstalled', () => {
    installPrompt = null;
    announceInstallState();
});
