/**
 * Awesemo — the icon picker dialog.
 *
 * `openPicker(config)` puts a dialog on screen and resolves with the chosen icon, or null when
 * the author cancels. The Icon field control and the CKEditor button both call this, so choosing
 * an icon is the same experience everywhere by construction.
 *
 * Everything it knows comes from `awesemo/icons/list` — the same endpoint the Icons screen uses —
 * so there is one idea of what icons exist and this is not a second one.
 *
 * Plain DOM on a native <dialog>: no build step, no framework, and it works the same whether a
 * Vue control or a CKEditor plugin opened it.
 */

import { getCpUrl, http } from '@craftcms/cp';

const PAGE = 120;

const DEFAULT_LABELS = {
    title: 'Choose an icon',
    search: 'Search icons',
    allStyles: 'All styles',
    loadMore: 'Load more',
    loading: 'Loading…',
    cancel: 'Cancel',
    nothing: 'Nothing matched “{search}”.',
    count: '{shown} of {total}',
    failed: 'Could not load the icon list.',
    notBuilt: 'The icon catalogue could not be built. The Health screen says why.',
};

/** Labels translated server-side, shared by every picker on the page once one control has them. */
let sharedLabels = {};

export function setLabels(labels) {
    sharedLabels = { ...sharedLabels, ...(labels || {}) };
}

function label(labels, key, params = {}) {
    let message = labels[key] ?? sharedLabels[key] ?? DEFAULT_LABELS[key] ?? key;

    Object.entries(params).forEach(([name, value]) => {
        message = message.split(`{${name}}`).join(String(value));
    });

    return message;
}

function el(tag, attrs = {}, children = []) {
    const node = document.createElement(tag);

    Object.entries(attrs).forEach(([key, value]) => {
        if (value === null || value === undefined || value === false) return;
        if (key === 'text') node.textContent = value;
        else if (key === 'class') node.className = value;
        else node.setAttribute(key, value === true ? '' : value);
    });

    children.forEach((child) => child && node.appendChild(child));

    return node;
}

const loaded = new Set();

/**
 * The site's Font Awesome, on this CP page, once. The picker draws web-font icons when there is no
 * path data (a kit, a stylesheet-only source), and those need the stylesheet or kit script.
 */
export function ensureAssets(cssUrls = [], jsUrls = []) {
    cssUrls.forEach((url) => {
        if (!url || loaded.has(url)) return;
        loaded.add(url);
        document.head.appendChild(el('link', { rel: 'stylesheet', href: url, crossorigin: 'anonymous' }));
    });

    jsUrls.forEach((url) => {
        if (!url || loaded.has(url)) return;
        loaded.add(url);
        document.head.appendChild(el('script', { src: url, crossorigin: 'anonymous', defer: true }));
    });
}

/**
 * One icon's glyph, as a node. Path data from the server when it has some (SVG the plugin built
 * itself, or an upload it sanitised), the web-font classes otherwise.
 *
 * `svg` and `html` are only ever markup Awesemo's own endpoints and control props produced: SVG
 * built from Font Awesome's path data or from an upload `CustomIcons` sanitised on save, and
 * `Renderer` output whose attributes are encoded. Nothing an author typed reaches innerHTML.
 */
export function glyph(icon, extraClass = '') {
    if (icon.svg) {
        const span = el('span', { class: `awesemo-glyph awesemo-glyph--svg ${extraClass}`.trim() });
        span.innerHTML = icon.svg;

        return span;
    }

    if (icon.html) {
        const span = el('span', { class: `awesemo-glyph ${extraClass}`.trim() });
        span.innerHTML = icon.html;

        return span;
    }

    return el('i', { class: `${icon.classes || ''} awesemo-glyph ${extraClass}`.trim(), 'aria-hidden': 'true' });
}

/**
 * `solid:user` → {style: solid, family: classic}; `sharp-solid:bell` → {style: solid, family: sharp}.
 */
export function parseKey(key) {
    const [prefix = 'solid', name = ''] = String(key || '').split(':');

    if (prefix === 'brands' || prefix === 'custom') {
        return { name, style: prefix, family: prefix };
    }

    const dash = prefix.lastIndexOf('-');

    return dash === -1
        ? { name, style: prefix, family: 'classic' }
        : { name, style: prefix.slice(dash + 1), family: prefix.slice(0, dash) };
}

/**
 * @param {{styles?: string[], labels?: object}} config
 * @returns {Promise<object|null>} The chosen icon, as the list endpoint describes it.
 */
export function openPicker(config = {}) {
    const labels = config.labels || {};
    const allowed = Array.isArray(config.styles) && config.styles.length ? config.styles : null;
    const state = { search: '', style: '', offset: 0, total: 0, loading: false, shown: 0, styled: false };

    return new Promise((resolve) => {
        const grid = el('div', { class: 'awesemo-picker__grid', role: 'listbox', 'aria-label': label(labels, 'title') });
        const status = el('p', { class: 'awesemo-picker__status', role: 'status' });
        const more = el('button', { type: 'button', class: 'btn awesemo-hidden', text: label(labels, 'loadMore') });
        const cancel = el('button', { type: 'button', class: 'btn', text: label(labels, 'cancel') });
        const search = el('input', { type: 'search', class: 'text fullwidth', placeholder: label(labels, 'search'), 'aria-label': label(labels, 'search') });
        const styleSelect = el('select', { class: 'awesemo-picker__style', 'aria-label': label(labels, 'allStyles') }, [
            el('option', { value: '', text: label(labels, 'allStyles') }),
        ]);

        const dialog = el('dialog', { class: 'awesemo-dialog', 'aria-label': label(labels, 'title') }, [
            el('div', { class: 'awesemo-picker' }, [
                el('h2', { class: 'awesemo-picker__title', text: label(labels, 'title') }),
                el('div', { class: 'awesemo-picker__controls' }, [search, el('div', { class: 'select' }, [styleSelect])]),
                grid,
                el('div', { class: 'awesemo-picker__footer' }, [status, el('div', { class: 'awesemo-picker__buttons' }, [more, cancel])]),
            ]),
        ]);

        let settled = false;

        const finish = (icon) => {
            if (settled) return;
            settled = true;
            dialog.close();
            dialog.remove();
            resolve(icon);
        };

        const tile = (icon) => {
            const button = el('button', {
                type: 'button',
                class: 'awesemo-tile',
                role: 'option',
                title: `${icon.label || icon.name} — ${icon.key}`,
            }, [glyph(icon, 'awesemo-tile__glyph'), el('span', { class: 'awesemo-tile__name', text: icon.name })]);

            button.addEventListener('click', () => finish(icon));

            return button;
        };

        const load = async (append) => {
            if (state.loading) return;

            state.loading = true;
            status.textContent = label(labels, 'loading');

            try {
                const { data } = await http.get(getCpUrl('awesemo/icons/list'), {
                    params: {
                        search: state.search,
                        style: state.style,
                        limit: PAGE,
                        offset: state.offset,
                    },
                });

                if (data.built === false) {
                    status.textContent = label(labels, 'notBuilt');

                    return;
                }

                if (!append) {
                    grid.replaceChildren();
                    state.shown = 0;
                }

                (data.icons || []).forEach((icon) => {
                    if (allowed && !icon.custom && icon.styles && !icon.styles.some((style) => allowed.includes(style))) return;
                    grid.appendChild(tile(icon));
                });

                state.shown += (data.icons || []).length;
                state.total = data.total || 0;

                status.textContent = !state.shown && !append
                    ? label(labels, 'nothing', { search: state.search })
                    : label(labels, 'count', { shown: state.shown, total: state.total });

                more.classList.toggle('awesemo-hidden', state.shown >= state.total);

                // The style list comes from the catalogue rather than a hard-coded list, because a
                // Pro package has styles a free one does not.
                if (!state.styled && Array.isArray(data.styles)) {
                    state.styled = true;
                    data.styles.forEach((style) => {
                        if (allowed && !allowed.includes(style)) return;
                        styleSelect.appendChild(el('option', { value: style, text: style }));
                    });
                }
            } catch (error) {
                console.error(error);
                status.textContent = label(labels, 'failed');
            } finally {
                state.loading = false;
            }
        };

        let timer = null;

        search.addEventListener('input', () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => {
                state.search = search.value;
                state.offset = 0;
                load(false);
            }, 200);
        });

        styleSelect.addEventListener('change', () => {
            state.style = styleSelect.value;
            state.offset = 0;
            load(false);
        });

        more.addEventListener('click', () => {
            state.offset += PAGE;
            load(true);
        });

        cancel.addEventListener('click', () => finish(null));
        dialog.addEventListener('cancel', (event) => {
            event.preventDefault();
            finish(null);
        });
        dialog.addEventListener('click', (event) => {
            // A click on the backdrop lands on the dialog itself.
            if (event.target === dialog) finish(null);
        });

        document.body.appendChild(dialog);
        dialog.showModal();
        search.focus();
        load(false);
    });
}
