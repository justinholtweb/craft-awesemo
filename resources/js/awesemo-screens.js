/**
 * Awesemo — the control panel screens (Icons, Usage, Custom icons, Health).
 *
 * One classic script on every CP page, wired by delegation, because Craft 6's CP swaps screen
 * content client-side: a <script> inside a screen's HTML is not something to rely on, and the
 * Icons browser has to come back to life after every Inertia visit. No jQuery, no Craft.* helpers.
 *
 * The browser is a browser rather than a picker: nothing is being chosen, so clicking an icon
 * shows what to write instead of closing a modal. The snippets are the ways an icon gets used in a
 * Craft site — a Twig call, class markup for a template, the key for a field, and the code point
 * for a CSS `content` rule.
 */
(function () {
    'use strict';

    var PAGE = 180;

    function format(message, params) {
        return String(message).replace(/\{(\w+)\}/g, function (match, key) {
            return params && Object.prototype.hasOwnProperty.call(params, key) ? params[key] : match;
        });
    }

    function el(tag, attributes, children) {
        var node = document.createElement(tag);

        Object.keys(attributes || {}).forEach(function (name) {
            var value = attributes[name];

            if (value === null || value === undefined || value === false) return;
            if (name === 'text') node.textContent = value;
            else if (name === 'class') node.className = value;
            else node.setAttribute(name, value === true ? '' : value);
        });

        (children || []).forEach(function (child) {
            if (child) node.appendChild(child);
        });

        return node;
    }

    function copy(text) {
        // `navigator.clipboard` needs a secure context, and plenty of local Craft installs are
        // plain http — so fall back to the old way rather than silently doing nothing.
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }

        var temp = el('textarea', { style: 'position:fixed;opacity:0' });
        temp.value = text;
        document.body.appendChild(temp);
        temp.select();

        try {
            document.execCommand('copy');
        } finally {
            temp.remove();
        }

        return Promise.resolve();
    }

    // ---------------------------------------------------------------------------------------
    // The Icons screen
    // ---------------------------------------------------------------------------------------

    function Browser(root) {
        this.root = root;
        this.listUrl = root.getAttribute('data-list-url');
        this.i18n = {};

        try {
            this.i18n = JSON.parse(root.getAttribute('data-i18n') || '{}');
        } catch (e) {
            this.i18n = {};
        }

        this.grid = root.querySelector('[data-awesemo-grid]');
        this.search = root.querySelector('[data-awesemo-search]');
        this.style = root.querySelector('[data-awesemo-style]');
        this.category = root.querySelector('[data-awesemo-category]');
        this.status = root.querySelector('[data-awesemo-status]');
        this.more = root.querySelector('[data-awesemo-more]');
        this.detail = root.querySelector('[data-awesemo-detail]');
        this.state = { offset: 0, loading: false, request: 0 };

        this.bind();
        this.load(false);
    }

    Browser.prototype = {
        t: function (key, params) {
            return format(this.i18n[key] || key, params);
        },

        bind: function () {
            var self = this;
            var timer = null;

            if (this.search) {
                this.search.addEventListener('input', function () {
                    window.clearTimeout(timer);
                    timer = window.setTimeout(function () {
                        self.state.offset = 0;
                        self.load(false);
                    }, 200);
                });
            }

            [this.style, this.category].forEach(function (select) {
                if (!select) return;
                select.addEventListener('change', function () {
                    self.state.offset = 0;
                    self.load(false);
                });
            });

            if (this.more) {
                this.more.addEventListener('click', function () {
                    self.state.offset += PAGE;
                    self.load(true);
                });
            }
        },

        load: function (append) {
            var self = this;
            var params = new URLSearchParams({
                search: this.search ? this.search.value : '',
                style: this.style ? this.style.value : '',
                category: this.category ? this.category.value : '',
                limit: String(PAGE),
                offset: String(this.state.offset),
            });

            // The newest request wins: typing fast must not let an old, slow answer overwrite a
            // newer one.
            var request = ++this.state.request;
            this.status.textContent = this.t('loading');

            fetch(this.listUrl + (this.listUrl.indexOf('?') === -1 ? '?' : '&') + params.toString(), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            })
                .then(function (response) {
                    if (!response.ok) throw new Error(String(response.status));
                    return response.json();
                })
                .then(function (data) {
                    if (request === self.state.request) self.render(data, append);
                })
                .catch(function () {
                    if (request === self.state.request) self.status.textContent = self.t('failed');
                });
        },

        render: function (data, append) {
            var self = this;

            if (!append) this.grid.replaceChildren();

            if (!data.built) {
                this.status.textContent = this.t('unbuilt');
                this.more.hidden = true;
                return;
            }

            (data.icons || []).forEach(function (icon) {
                var glyph;

                if (icon.svg) {
                    glyph = el('span', { class: 'awesemo-tile__glyph awesemo-tile__glyph--svg' });
                    // Custom icons arrive as server-rendered, sanitised SVG.
                    glyph.innerHTML = icon.svg;
                } else {
                    glyph = el('i', { class: icon.classes + ' awesemo-tile__glyph', 'aria-hidden': 'true' });
                }

                var tile = el('button', { type: 'button', class: 'awesemo-tile', title: icon.label, role: 'listitem' }, [
                    glyph,
                    el('span', { class: 'awesemo-tile__name', text: icon.name }),
                ]);

                tile.addEventListener('click', function () {
                    self.showDetail(icon);
                });

                self.grid.appendChild(tile);
            });

            var shown = this.grid.children.length;

            this.status.textContent = shown ? this.t('count', { shown: shown, total: data.total }) : this.t('empty');
            this.more.hidden = shown >= data.total;
        },

        showDetail: function (icon) {
            var self = this;
            var detail = this.detail;
            var preview = el('div', { class: 'awesemo-detail__preview' });

            if (icon.svg) {
                preview.innerHTML = icon.svg;
            } else {
                preview.appendChild(el('i', { class: icon.classes, 'aria-hidden': 'true' }));
            }

            var about = icon.custom
                ? this.t('custom')
                : (icon.styles || []).join(', ') + (icon.terms && icon.terms.length ? ' · ' + icon.terms.slice(0, 8).join(', ') : '');

            var snippets = [
                ['Twig', "{{ awesemo('" + icon.key + "') }}"],
                ['HTML', '<i class="' + icon.classes + '"></i>'],
                ['Key', icon.key],
            ];

            if (icon.unicode) {
                snippets.push(['Unicode', '\\' + icon.unicode]);
            }

            var list = el('div', { class: 'awesemo-detail__snippets' });

            snippets.forEach(function (pair) {
                var button = el('button', { type: 'button', class: 'btn small', text: self.t('copy') });

                button.addEventListener('click', function () {
                    copy(pair[1]).then(function () {
                        button.textContent = self.t('copied');
                        window.setTimeout(function () {
                            button.textContent = self.t('copy');
                        }, 1500);
                    });
                });

                list.appendChild(el('div', { class: 'awesemo-detail__snippet' }, [
                    el('span', { class: 'awesemo-detail__label', text: pair[0] }),
                    el('code', { text: pair[1] }),
                    button,
                ]));
            });

            detail.replaceChildren(preview, el('h2', { text: icon.label }), el('p', { class: 'light', text: about }), list);
            detail.hidden = false;
        },
    };

    function mount() {
        document.querySelectorAll('[data-awesemo-browser]').forEach(function (root) {
            if (root.awesemoBrowser) return;
            root.awesemoBrowser = new Browser(root);
        });
    }

    // ---------------------------------------------------------------------------------------
    // Every screen: confirm destructive forms. Capture phase, so a plain form inside the
    // screen's content is stopped before anything else handles the submit.
    // ---------------------------------------------------------------------------------------

    document.addEventListener('submit', function (event) {
        var form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-awesemo-confirm')) return;

        if (!window.confirm(form.getAttribute('data-awesemo-confirm'))) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // Scripts load in <head>, before the CP renders. Mount when the content shows up, and again
    // after every client-side visit.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mount);
    } else {
        mount();
    }

    document.addEventListener('inertia:navigate', function () {
        window.setTimeout(mount, 0);
    });

    new MutationObserver(function () {
        if (document.querySelector('[data-awesemo-browser]:not(.awesemo-mounted)')) {
            document.querySelectorAll('[data-awesemo-browser]').forEach(function (root) {
                root.classList.add('awesemo-mounted');
            });
            mount();
        }
    }).observe(document.documentElement, { childList: true, subtree: true });
})();
