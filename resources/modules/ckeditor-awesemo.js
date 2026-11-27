/**
 * Awesemo — the CKEditor plugin (CKEditor 6 for Craft 6).
 *
 * Registered with CKEditor as an import-map package by `RichText\CkeditorIntegration`, so a field
 * can add the `awesemoIcon` toolbar item. The button opens the same picker dialog the Icon field
 * uses.
 *
 * What it stores is the markup a developer would have typed:
 *
 *     <i class="fa-solid fa-user" data-awesemo="solid:user"></i>
 *
 * No reference tag, no shortcode, no server round trip at render time. An icon is small enough
 * that the markup *is* the storage, which means content written here keeps working if this
 * plugin is removed, and moves to another editor — or out of Craft entirely — untouched.
 *
 * `data-awesemo` is not load-bearing for rendering; it is how the editor recognises its own
 * elements on the way back in, and how the usage scan tells an authored icon from a coincidence.
 */

import { ButtonView, Command, Plugin } from 'ckeditor5';
import { openPicker } from './picker-dialog.js';

const ICON = `<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg">
    <path d="M10 2.6l2.2 4.6 5 .7-3.6 3.5.9 5-4.5-2.4-4.5 2.4.9-5L2.8 7.9l5-.7L10 2.6z"/>
</svg>`;

class InsertAwesemoIconCommand extends Command {
    refresh() {
        const model = this.editor.model;

        this.isEnabled = model.schema.checkChild(
            model.document.selection.getFirstPosition(),
            'awesemoIcon',
        );
    }

    execute(options) {
        const editor = this.editor;

        editor.model.change((writer) => {
            const icon = writer.createElement('awesemoIcon', {
                key: options.key,
                classes: options.classes,
            });

            editor.model.insertObject(icon, null, null, { setSelection: 'after' });
        });
    }
}

class AwesemoIconEditing extends Plugin {
    static get pluginName() {
        return 'AwesemoIconEditing';
    }

    init() {
        const editor = this.editor;

        // Inline, not a block: an icon belongs *in* a sentence, and a block widget would break
        // the line every time somebody added one to a heading.
        editor.model.schema.register('awesemoIcon', {
            inheritAllFrom: '$inlineObject',
            allowAttributes: ['key', 'classes'],
        });

        editor.conversion.for('upcast').elementToElement({
            view: {
                name: /^(i|span)$/,
                attributes: { 'data-awesemo': true },
            },
            model: (viewElement, { writer }) => writer.createElement('awesemoIcon', {
                key: viewElement.getAttribute('data-awesemo') || '',
                classes: viewElement.getAttribute('class') || '',
            }),
        });

        // Icons written by hand — by a developer, or by an older version of this plugin — have no
        // `data-awesemo`, and upcasting them too is what stops them being eaten as empty inline
        // elements the first time somebody opens the field.
        editor.conversion.for('upcast').elementToElement({
            view: (viewElement) => {
                if (viewElement.name !== 'i' && viewElement.name !== 'span') return null;
                if (viewElement.childCount > 0) return null;

                const classes = viewElement.getAttribute('class') || '';

                return /(^|\s)fa-[a-z0-9-]+/.test(classes) ? { name: true, classes: true } : null;
            },
            model: (viewElement, { writer }) => writer.createElement('awesemoIcon', {
                key: '',
                classes: viewElement.getAttribute('class') || '',
            }),
            converterPriority: 'low',
        });

        const toView = (modelElement, { writer }) => {
            const attributes = { class: modelElement.getAttribute('classes') || '' };
            const key = modelElement.getAttribute('key');

            if (key) attributes['data-awesemo'] = key;

            attributes['aria-hidden'] = 'true';

            // An empty element with no content: `createEmptyElement` is the only thing CKEditor
            // will not try to fill with a filler character.
            return writer.createEmptyElement('i', attributes);
        };

        editor.conversion.for('dataDowncast').elementToElement({ model: 'awesemoIcon', view: toView });

        editor.conversion.for('editingDowncast').elementToElement({
            model: 'awesemoIcon',
            view: (modelElement, { writer }) => {
                const view = toView(modelElement, { writer });
                writer.setCustomProperty('awesemoIcon', true, view);

                return view;
            },
        });

        editor.commands.add('insertAwesemoIcon', new InsertAwesemoIconCommand(editor));
    }
}

export class AwesemoIcon extends Plugin {
    static get requires() {
        return [AwesemoIconEditing];
    }

    static get pluginName() {
        return 'AwesemoIcon';
    }

    init() {
        const editor = this.editor;

        editor.ui.componentFactory.add('awesemoIcon', (locale) => {
            const button = new ButtonView(locale);
            const command = editor.commands.get('insertAwesemoIcon');

            button.set({
                label: editor.config.get('awesemo.label') || 'Icon',
                icon: ICON,
                tooltip: true,
            });

            button.bind('isEnabled').to(command, 'isEnabled');

            button.on('execute', async () => {
                const icon = await openPicker();

                if (icon) {
                    editor.execute('insertAwesemoIcon', { key: icon.key, classes: icon.classes });
                }

                editor.editing.view.focus();
            });

            return button;
        });
    }
}

export default AwesemoIcon;
