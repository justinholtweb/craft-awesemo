/**
 * Awesemo — the Icon field input.
 *
 * Initialised per field from the template rather than by scanning the DOM, because Matrix blocks
 * and slide-outs create fields long after page load and a one-time scan misses all of them.
 */
(function ($) {
    'use strict';

    function t(message, params) {
        return Craft.t('awesemo', message, params || {});
    }

    var SIZES = ['', 'xs', 'sm', 'lg', 'xl', '2xl', '2x', '3x', '5x'];

    /**
     * @param {string} id       Namespaced container id
     * @param {object} settings { multiple, max, styles, showOptions }
     */
    function IconInput(id, settings) {
        this.$container = $('#' + id);
        this.settings = $.extend({ multiple: false, max: 0, styles: [], showOptions: false }, settings || {});
        this.$input = this.$container.find('[data-awesemo-value]');
        this.$list = this.$container.find('[data-awesemo-list]');
        this.$add = this.$container.find('[data-awesemo-add]');

        var stored = this.$input.val();

        try {
            var parsed = stored ? JSON.parse(stored) : null;
            this.icons = !parsed ? [] : (this.settings.multiple ? parsed : [parsed]);
        } catch (e) {
            this.icons = [];
        }

        this.bind();
        this.render();
    }

    IconInput.prototype = {
        bind: function () {
            var self = this;

            this.$add.on('click', function (event) {
                event.preventDefault();

                window.AwesemoPicker.open(function (icon) {
                    var value = { name: icon.name, style: icon.style || self.styleOf(icon), family: icon.family || (icon.custom ? 'custom' : 'classic') };

                    if (self.settings.multiple) {
                        self.icons.push(value);
                    } else {
                        self.icons = [value];
                    }

                    self.render();
                }, { styles: self.settings.styles });
            });
        },

        styleOf: function (icon) {
            if (icon.custom) return 'custom';

            var styles = icon.styles || [];

            return styles.length ? styles[0] : 'solid';
        },

        classesFor: function (icon) {
            if (icon.family === 'custom' || icon.style === 'custom') return 'fa-custom fa-' + icon.name;

            var prefix = icon.style === 'brands' ? 'fa-brands' : 'fa-' + (icon.style || 'solid');
            var family = icon.family && icon.family !== 'classic' && icon.family !== 'brands' ? 'fa-' + icon.family + ' ' : '';

            return family + prefix + ' fa-' + icon.name;
        },

        render: function () {
            var self = this;

            this.$list.empty();

            if (!this.icons.length) {
                this.$list.append($('<p class="awesemo-field__empty light"/>').text(t('No icon chosen.')));
            }

            $.each(this.icons, function (index, icon) {
                self.$list.append(self.row(icon, index));
            });

            // Only a full *list* disables the button. In single mode the button is how you
            // replace the icon, so disabling it once one is chosen would strand the author with
            // the first icon they ever picked.
            var full = this.settings.multiple && this.settings.max > 0 && this.icons.length >= this.settings.max;

            this.$add.text(this.settings.multiple ? t('Add an icon') : (this.icons.length ? t('Replace') : t('Choose an icon')));
            this.$add.toggleClass('disabled', !!full).prop('disabled', !!full);

            this.$input.val(this.icons.length
                ? JSON.stringify(this.settings.multiple ? this.icons : this.icons[0])
                : '');

            if (this.settings.multiple && this.icons.length > 1) {
                this.sortable();
            }

            // Something the value depends on changed, so anything watching the form for unsaved
            // changes needs to hear about it.
            this.$input.trigger('change');
        },

        row: function (icon, index) {
            var self = this;
            var $row = $('<div class="awesemo-field__row" data-index="' + index + '"/>');

            $row.append($('<span class="awesemo-field__glyph"/>').append(
                $('<i aria-hidden="true"/>').attr('class', this.classesFor(icon) + ' awesemo-field__icon')
            ));

            $row.append($('<span class="awesemo-field__name"/>').text(icon.style + ':' + icon.name));

            if (this.settings.showOptions) {
                $row.append(this.options(icon));
            }

            var $remove = $('<button type="button" class="delete icon" title="' + t('Remove') + '"/>');

            $remove.on('click', function () {
                self.icons.splice(index, 1);
                self.render();
            });

            $row.append($('<span class="awesemo-field__actions"/>').append($remove));

            return $row;
        },

        options: function (icon) {
            var self = this;
            var $wrap = $('<span class="awesemo-field__options"/>');
            var $size = $('<select/>');

            $.each(SIZES, function (i, size) {
                $size.append($('<option/>').attr('value', size).text(size || t('Default size')));
            });

            $size.val((icon.options && icon.options.size) || '');
            $size.on('change', function () {
                icon.options = icon.options || {};

                if (this.value) {
                    icon.options.size = this.value;
                } else {
                    delete icon.options.size;
                }

                self.sync();
            });

            var $fw = $('<label class="awesemo-field__toggle"/>');
            var $fwInput = $('<input type="checkbox"/>').prop('checked', !!(icon.options && icon.options.fixedWidth));

            $fwInput.on('change', function () {
                icon.options = icon.options || {};

                if (this.checked) {
                    icon.options.fixedWidth = true;
                } else {
                    delete icon.options.fixedWidth;
                }

                self.sync();
            });

            $fw.append($fwInput).append($('<span/>').text(t('Fixed width')));
            $wrap.append($('<span class="select small"/>').append($size)).append($fw);

            return $wrap;
        },

        /** Write the value without redrawing — a redraw would blur the control being used. */
        sync: function () {
            this.$input.val(this.icons.length
                ? JSON.stringify(this.settings.multiple ? this.icons : this.icons[0])
                : '');
            this.$input.trigger('change');
        },

        sortable: function () {
            var self = this;

            if (this.dragSort) {
                this.dragSort.destroy();
            }

            this.dragSort = new Garnish.DragSort(this.$list.children('.awesemo-field__row'), {
                axis: Garnish.Y_AXIS,
                handle: '.awesemo-field__glyph',
                onSortChange: function () {
                    var reordered = [];

                    self.$list.children('.awesemo-field__row').each(function () {
                        reordered.push(self.icons[parseInt($(this).data('index'), 10)]);
                    });

                    self.icons = reordered;
                    self.render();
                },
            });
        },
    };

    window.Awesemo = window.Awesemo || {};
    window.Awesemo.IconInput = IconInput;
})(jQuery);
