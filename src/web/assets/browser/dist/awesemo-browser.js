/**
 * Awesemo — the Icons screen.
 *
 * A browser rather than a picker: nothing is being chosen, so clicking an icon shows what to
 * write instead of closing a modal. The four snippets are the four ways an icon gets used in a
 * Craft site — a Twig call, class markup for a template, the bare name for a field, and the code
 * point for a CSS `content` rule.
 */
(function ($) {
    'use strict';

    var PAGE = 180;

    function t(message, params) {
        return Craft.t('awesemo', message, params || {});
    }

    function AwesemoBrowser(id) {
        this.$container = $('#' + id);
        this.$grid = this.$container.find('[data-awesemo-grid]');
        this.$search = this.$container.find('[data-awesemo-search]');
        this.$style = this.$container.find('[data-awesemo-style]');
        this.$category = this.$container.find('[data-awesemo-category]');
        this.$status = this.$container.find('[data-awesemo-status]');
        this.$more = this.$container.find('[data-awesemo-more]');
        this.$detail = this.$container.find('[data-awesemo-detail]');

        this.state = { search: '', style: '', category: '', offset: 0, loading: false };

        this.bind();
        this.load(false);
    }

    AwesemoBrowser.prototype = {
        bind: function () {
            var self = this;
            var timer = null;

            this.$search.on('input', function () {
                window.clearTimeout(timer);
                timer = window.setTimeout(function () {
                    self.state.search = self.$search.val();
                    self.state.offset = 0;
                    self.load(false);
                }, 200);
            });

            this.$style.add(this.$category).on('change', function () {
                self.state.style = self.$style.val();
                self.state.category = self.$category.val();
                self.state.offset = 0;
                self.load(false);
            });

            this.$more.on('click', function () {
                self.state.offset += PAGE;
                self.load(true);
            });

            this.$container.on('click', '[data-copy]', function () {
                var text = $(this).attr('data-copy');

                // `navigator.clipboard` needs a secure context, and plenty of local Craft installs
                // are plain http — so fall back to the old way rather than silently doing nothing.
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text);
                } else {
                    var $temp = $('<textarea/>').val(text).css({ position: 'fixed', opacity: 0 }).appendTo('body');
                    $temp[0].select();
                    document.execCommand('copy');
                    $temp.remove();
                }

                Craft.cp.displayNotice(t('Copied.'));
            });
        },

        load: function (append) {
            var self = this;

            if (this.state.loading) return;

            this.state.loading = true;
            this.$status.text(t('Loading…'));

            Craft.sendActionRequest('GET', 'awesemo/icons/list', {
                params: {
                    search: this.state.search,
                    style: this.state.style,
                    category: this.state.category,
                    limit: PAGE,
                    offset: this.state.offset,
                },
            }).then(function (response) {
                self.state.loading = false;
                self.render(response.data, append);
            }).catch(function () {
                self.state.loading = false;
                self.$status.text(t('Could not load the icon list.'));
            });
        },

        render: function (data, append) {
            var self = this;

            if (!append) this.$grid.empty();

            if (!data.built) {
                this.$status.text(t('No catalogue yet. Build one to search every icon in this version.'));
                return;
            }

            $.each(data.icons || [], function (index, icon) {
                var $tile = $('<button type="button" class="awesemo-tile"/>').attr('title', icon.label);

                $tile.append(icon.svg
                    ? $('<span class="awesemo-tile__glyph awesemo-tile__glyph--svg"/>').html(icon.svg)
                    : $('<i aria-hidden="true"/>').attr('class', icon.classes + ' awesemo-tile__glyph'));

                $tile.append($('<span class="awesemo-tile__name"/>').text(icon.name));

                $tile.on('click', function () {
                    self.showDetail(icon);
                });

                self.$grid.append($tile);
            });

            var shown = this.$grid.children().length;

            this.$status.text(shown ? t('{shown} of {total}', { shown: shown, total: data.total }) : t('Nothing matched.'));
            this.$more.toggleClass('hidden', shown >= data.total);
        },

        showDetail: function (icon) {
            var $detail = this.$detail;

            $detail.empty().removeClass('hidden');

            $detail.append($('<div class="awesemo-detail__preview"/>').append(
                icon.svg
                    ? $('<span/>').html(icon.svg)
                    : $('<i aria-hidden="true"/>').attr('class', icon.classes)
            ));

            $detail.append($('<h2/>').text(icon.label));
            $detail.append($('<p class="light"/>').text(
                icon.custom
                    ? t('A custom icon uploaded to this site.')
                    : icon.styles.join(', ') + (icon.terms && icon.terms.length ? ' · ' + icon.terms.slice(0, 8).join(', ') : '')
            ));

            var snippets = [
                ['Twig', "{{ awesemo('" + icon.key + "') }}"],
                ['HTML', '<i class="' + icon.classes + '"></i>'],
                ['Name', icon.key],
            ];

            if (icon.unicode) {
                snippets.push(['Unicode', '\\' + icon.unicode]);
            }

            var $list = $('<div class="awesemo-detail__snippets"/>');

            $.each(snippets, function (index, pair) {
                var $row = $('<div class="awesemo-detail__snippet"/>');

                $row.append($('<span class="awesemo-detail__label"/>').text(pair[0]));
                $row.append($('<code/>').text(pair[1]));
                $row.append($('<button type="button" class="btn small"/>').attr('data-copy', pair[1]).text(t('Copy')));

                $list.append($row);
            });

            $detail.append($list);
        },
    };

    window.Awesemo = window.Awesemo || {};
    window.Awesemo.Browser = AwesemoBrowser;
})(jQuery);
