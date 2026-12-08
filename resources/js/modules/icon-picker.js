/**
 * Icon picker (Alpine component `wbIconPicker`), used by <x-ui.icon-picker>.
 *
 * Three tabs:
 * - Emojis: emoji-picker-element (https://github.com/nolanlawson/emoji-picker-element,
 *   Apache-2.0). The library and its Spanish CLDR data are self-hosted and
 *   loaded with a dynamic import the first time the tab opens.
 * - Tecnologías (Simple Icons logos) and Técnicos (Tabler icons): searched on
 *   the server (route item-icons.search), which returns each icon's value
 *   (`si:laravel`, `tabler:database`) and its SVG.
 *
 * The value is an emoji or `set:name` (App\Support\ItemIcon).
 */
let pickerPromise = null;

const ICON_VALUE = /^(si|tabler):[a-z0-9][a-z0-9-]*$/;

function loadPicker() {
    pickerPromise ??= Promise.all([
        import('emoji-picker-element/picker'),
        import('emoji-picker-element/i18n/es'),
        import('emoji-picker-element-data/es/cldr/data.json?url'),
    ]).then(([pickerModule, i18nModule, dataModule]) => ({
        Picker: pickerModule.default,
        i18n: i18nModule.default,
        dataSource: dataModule.default,
    }));

    return pickerPromise;
}

/** SVG of every icon value already seen, shared by all pickers on the page. */
const svgs = {};

export function registerIconPicker(Alpine) {
    Alpine.data('wbIconPicker', (value, searchUrl) => ({
        value,
        searchUrl,
        open: false,
        tab: 'emoji',
        loading: false,
        query: '',
        results: [],
        searching: false,
        svgs: Alpine.reactive(svgs),
        requestId: 0,

        init() {
            this.loadCurrent();
            this.$watch('value', () => this.loadCurrent());
            this.$watch('query', () => this.search());
        },

        get isIcon() {
            return typeof this.value === 'string' && ICON_VALUE.test(this.value);
        },

        get currentSvg() {
            return this.isIcon ? (this.svgs[this.value] ?? null) : null;
        },

        async loadCurrent() {
            if (!this.isIcon || this.svgs[this.value] !== undefined) {
                return;
            }

            const icons = await this.fetchIcons({ value: this.value });
            this.remember(icons);
        },

        async toggle() {
            this.open = !this.open;

            if (this.open) {
                await this.show(this.isIcon ? this.value.split(':')[0] : this.tab);
            }
        },

        close() {
            this.open = false;
        },

        async show(tab) {
            const changed = this.tab !== tab;
            this.tab = tab;

            if (tab === 'emoji') {
                await this.mountPicker();

                return;
            }

            if (changed || this.results.length === 0) {
                this.query = '';
                this.results = [];
                await this.search();
            }

            requestAnimationFrame(() => this.$refs.search?.focus());
        },

        async search() {
            if (this.tab === 'emoji') {
                return;
            }

            const requestId = ++this.requestId;
            this.searching = true;
            const icons = await this.fetchIcons({ set: this.tab, q: this.query });

            if (requestId !== this.requestId) {
                return;
            }

            this.remember(icons);
            this.results = icons;
            this.searching = false;
        },

        async fetchIcons(params) {
            try {
                const response = await fetch(`${this.searchUrl}?${new URLSearchParams(params)}`, {
                    headers: { Accept: 'application/json' },
                });

                return response.ok ? (await response.json()).icons : [];
            } catch {
                return [];
            }
        },

        remember(icons) {
            icons.forEach((icon) => {
                this.svgs[icon.value] = icon.svg;
            });
        },

        choose(icon) {
            this.value = icon;
            this.close();
            this.$refs.trigger.focus();
        },

        clear() {
            this.value = null;
            this.close();
            this.$refs.trigger.focus();
        },

        async mountPicker() {
            if (this.$refs.host.firstElementChild) {
                this.focusEmojiSearch();

                return;
            }

            this.loading = true;
            const { Picker, i18n, dataSource } = await loadPicker();
            this.loading = false;

            const picker = new Picker({ locale: 'es', dataSource, i18n });
            picker.classList.add('wb-emoji-picker');
            picker.addEventListener('emoji-click', (event) => this.choose(event.detail.unicode));
            this.$refs.host.appendChild(picker);
            this.focusEmojiSearch();
        },

        focusEmojiSearch() {
            requestAnimationFrame(() => {
                this.$refs.host.firstElementChild?.shadowRoot?.querySelector('input')?.focus();
            });
        },
    }));
}
