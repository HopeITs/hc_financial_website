/**
 * The side menu (finance request of 2026-12-02, resources/views/components/navigation/sidebar.blade.php): which groups
 * are open, the person's favourite pages and the pages they opened last, kept in this browser; and the search over the
 * pages. Storage can be missing or blocked: the menu then simply starts fresh.
 */
const OPEN_KEY = 'hc.menu.open';
const FAVOURITES_KEY = 'hc.menu.favourites';
const RECENT_KEY = 'hc.menu.recent';
const RECENT_COUNT = 5;

const read = (key, fallback) => {
    try {
        const value = JSON.parse(localStorage.getItem(key) ?? 'null');

        return value ?? fallback;
    } catch {
        return fallback;
    }
};

const write = (key, value) => {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch {
        // Not kept: the menu works the same, it only forgets.
    }
};

/** Arabic and English written the same way for the search: one form of alef, ta marbuta and ya, lower case. */
const plain = (text) => String(text ?? '')
    .toLowerCase()
    .replace(/[أإآ]/g, 'ا')
    .replace(/ة/g, 'ه')
    .replace(/ى/g, 'ي')
    .trim();

document.addEventListener('alpine:init', () => {
    window.Alpine.data('sideMenu', ({ pages, current, currentGroup }) => ({
        pages,
        current,
        q: '',
        open: {},
        favourites: [],
        recent: [],

        init() {
            const saved = read(OPEN_KEY, {});
            this.open = typeof saved === 'object' && saved !== null ? saved : {};
            // The group of the page on screen is always open.
            if (currentGroup) {
                this.open[currentGroup] = true;
            }

            this.favourites = read(FAVOURITES_KEY, []).filter((slug) => this.pages[slug]);
            this.recent = [current, ...read(RECENT_KEY, []).filter((slug) => slug !== current)].filter((slug) => this.pages[slug]).slice(0, RECENT_COUNT + 1);
            write(RECENT_KEY, this.recent);

            this.$nextTick(() => this.$el.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest' }));
        },

        /** The recent pages without the one on screen and the favourites. */
        get recentShown() {
            return this.recent.filter((slug) => slug !== this.current && slug !== 'home' && ! this.favourites.includes(slug)).slice(0, RECENT_COUNT);
        },

        isOpen(group) {
            return this.q !== '' || !! this.open[group];
        },

        toggle(group) {
            this.open[group] = ! this.open[group];
            write(OPEN_KEY, this.open);
        },

        matches(slug) {
            return this.q === '' || plain(this.pages[slug]?.label).includes(plain(this.q));
        },

        groupShown(slugs) {
            return slugs.some((slug) => this.matches(slug));
        },

        anyMatch() {
            return Object.keys(this.pages).some((slug) => slug !== 'home' && this.matches(slug));
        },

        /** Enter in the search opens the first page it finds. */
        openFirst() {
            const slug = Object.keys(this.pages).find((key) => key !== 'home' && this.matches(key));
            if (slug && window.Livewire) {
                window.Livewire.navigate(this.pages[slug].url);
            }
        },

        pin(slug) {
            this.favourites = this.favourites.includes(slug) ? this.favourites.filter((key) => key !== slug) : [...this.favourites, slug];
            write(FAVOURITES_KEY, this.favourites);
        },
    }));
});
