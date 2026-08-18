/**
 * Awesemo — the Redactor plugin.
 *
 * Inserts exactly what the CKEditor plugin inserts:
 *
 *     <span class="fa-solid fa-user" data-awesemo="solid:user"></span>
 *
 * A span rather than the `<i>` CKEditor inserts, for one reason: Redactor's `replaceTags` turns
 * every `<i>` into an `<em>` on the way out, and the rename takes the data attribute with it.
 * Font Awesome renders from the classes and does not care which element carries them, so content
 * still moves between a Redactor field and a CKEditor field with nothing to migrate.
 */
(function ($R) {
    'use strict';

    $R.add('plugin', 'awesemo', {
        translations: {
            en: {
                awesemo: {
                    title: 'Insert an icon',
                },
            },
        },

        init: function (app) {
            this.app = app;
            this.toolbar = app.toolbar;
            this.insertion = app.insertion;
            this.selection = app.selection;
            this.lang = app.lang;
        },

        start: function () {
            var button = this.toolbar.addButton('awesemo', {
                title: this.lang.get('awesemo.title'),
                api: 'plugin.awesemo.open',
            });

            button.setIcon('<i class="re-icon-star"></i>');
        },

        open: function () {
            var insertion = this.insertion;
            var selection = this.selection;

            // Save the caret before the modal takes focus, and put it back before inserting.
            // Without this the icon has nowhere to go: opening a Garnish modal blurs the editor,
            // Redactor's selection is gone by the time the author picks something, and the
            // insert silently does nothing at all.
            selection.save();

            window.AwesemoPicker.open(function (icon) {
                selection.restore();

                // `insertHtml` with a raw string, because an icon is an empty inline element and
                // Redactor's node insertion has nothing to hang a caret on afterwards. The
                // trailing space is what gives the caret somewhere to land.
                insertion.insertHtml(window.AwesemoPicker.iconHtml(icon, 'span') + '&nbsp;');
            });
        },
    });
})(Redactor);
