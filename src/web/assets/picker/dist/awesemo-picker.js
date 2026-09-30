/**
 * Awesemo — the icon picker.
 *
 * `AwesemoPicker.open(function (icon) { … })` puts a modal on screen and hands back the chosen
 * icon. The CP browser, the Icon field, the CKEditor plugin and the Redactor plugin all call
 * this, so choosing an icon is the same experience in all four places by construction.
 *
 * Everything it knows comes from `awesemo/icons/list`, which is the same endpoint the catalogue
 * screen uses — there is one idea of what icons exist and this is not a second one.
 */
(function () {
    'use strict';

    var PAGE = 120;

    function el(tag, attrs, children) {
        var node = document.createElement(tag);

        Object.keys(attrs || {}).forEach(function (key) {
            if (key === 'text') {
                node.textContent = attrs[key];
            } else if (key === 'class') {
                node.className = attrs[key];
            } else if (key === 'html') {
                node.innerHTML = attrs[key];
            } else if (attrs[key] !== null && attrs[key] !== false && attrs[key] !== undefined) {
                node.setAttribute(key, attrs[key]);
            }
        });

        (children || []).forEach(function (child) {
            if (child) node.appendChild(child);
        });

        return node;
    }

    function t(message, params) {
        return Craft.t('awesemo', message, params || {});
    }

    var AwesemoPicker = {
        /**
         * The markup an editor inserts.
         *
         * CKEditor gets `<i>`, which is what Font Awesome's own documentation writes. Redactor
         * gets `<span>`, because Redactor rewrites `<i>` to `<em>` on the way out — taking the
         * data attribute with it — and Font Awesome does not care which element carries the
         * classes.
         */
        iconHtml: function (icon, tag) {
            var node = el(tag || 'i', {
                class: icon.classes,
                'data-awesemo': icon.key,
                'aria-hidden': 'true',
            });

            return node.outerHTML;
        },

        /** A preview tile, used by the picker grid and by the field input. */
        preview: function (icon, extraClass) {
            if (icon.svg) {
                return el('span', { class: 'awesemo-tile__glyph awesemo-tile__glyph--svg ' + (extraClass || ''), html: icon.svg });
            }

            return el('i', { class: (icon.classes || '') + ' awesemo-tile__glyph ' + (extraClass || ''), 'aria-hidden': 'true' });
        },

        open: function (onSelect, config) {
            config = config || {};

            var state = { search: '', style: '', offset: 0, total: 0, loading: false, icons: [] };
            var modal = null;

            var grid = el('div', { class: 'awesemo-picker__grid' });
            var status = el('p', { class: 'awesemo-picker__status' });
            var more = el('button', { type: 'button', class: 'btn', text: t('Load more') });
            var search = el('input', { type: 'text', class: 'text fullwidth', placeholder: t('Search icons') });

            var styleSelect = el('select', { class: 'awesemo-picker__style' }, [
                el('option', { value: '', text: t('All styles') }),
            ]);

            function choose(icon) {
                if (modal) modal.hide();
                onSelect(icon);
            }

            function renderTiles(icons, append) {
                if (!append) grid.innerHTML = '';

                icons.forEach(function (icon) {
                    var tile = el('button', {
                        type: 'button',
                        class: 'awesemo-tile',
                        title: icon.label + ' — ' + icon.key,
                    }, [
                        AwesemoPicker.preview(icon),
                        el('span', { class: 'awesemo-tile__name', text: icon.name }),
                    ]);

                    tile.addEventListener('click', function () {
                        choose(icon);
                    });

                    grid.appendChild(tile);
                });
            }

            function load(append) {
                if (state.loading) return;

                state.loading = true;
                status.textContent = t('Loading…');

                Craft.sendActionRequest('GET', 'awesemo/icons/list', {
                    params: {
                        search: state.search,
                        style: state.style,
                        limit: PAGE,
                        offset: state.offset,
                    },
                }).then(function (response) {
                    var data = response.data;
                    state.loading = false;
                    state.total = data.total;

                    if (!data.built) {
                        status.textContent = t('The icon catalogue could not be built. The Health screen says why.');
                        return;
                    }

                    renderTiles(data.icons || [], append);

                    if (!data.icons.length && !append) {
                        status.textContent = t('Nothing matched “{search}”.', { search: state.search });
                    } else {
                        status.textContent = t('{shown} of {total}', {
                            shown: grid.children.length,
                            total: data.total,
                        });
                    }

                    more.classList.toggle('hidden', grid.children.length >= data.total);

                    // The style list comes from the catalogue rather than from a hard-coded list,
                    // because a Pro package has styles a free one does not.
                    if (styleSelect.options.length === 1 && data.styles) {
                        var allowed = config.styles && config.styles.length ? config.styles : null;

                        data.styles.forEach(function (style) {
                            if (allowed && allowed.indexOf(style) === -1) return;
                            styleSelect.appendChild(el('option', { value: style, text: style }));
                        });
                    }
                }).catch(function () {
                    state.loading = false;
                    status.textContent = t('Could not load the icon list.');
                });
            }

            var searchTimer = null;

            search.addEventListener('input', function () {
                window.clearTimeout(searchTimer);
                searchTimer = window.setTimeout(function () {
                    state.search = search.value;
                    state.offset = 0;
                    load(false);
                }, 200);
            });

            styleSelect.addEventListener('change', function () {
                state.style = styleSelect.value;
                state.offset = 0;
                load(false);
            });

            more.addEventListener('click', function () {
                state.offset += PAGE;
                load(true);
            });

            var body = el('div', { class: 'awesemo-picker' }, [
                el('div', { class: 'awesemo-picker__controls' }, [
                    search,
                    el('div', { class: 'select' }, [styleSelect]),
                ]),
                grid,
                el('div', { class: 'awesemo-picker__footer' }, [status, more]),
            ]);

            modal = new Garnish.Modal(el('div', { class: 'modal elementselectormodal awesemo-picker-modal' }, [
                el('div', { class: 'body' }, [body]),
                el('div', { class: 'footer' }, [
                    el('div', { class: 'buttons right' }, [
                        (function () {
                            var cancel = el('button', { type: 'button', class: 'btn', text: t('Cancel') });
                            cancel.addEventListener('click', function () {
                                modal.hide();
                            });
                            return cancel;
                        })(),
                    ]),
                ]),
            ]), {
                onHide: function () {
                    window.setTimeout(function () {
                        modal.$container.remove();
                    }, 100);
                },
            });

            load(false);
            window.setTimeout(function () {
                search.focus();
            }, 50);
        },
    };

    window.AwesemoPicker = AwesemoPicker;
})();
