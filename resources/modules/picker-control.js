/**
 * Awesemo — the Icon and Icons field input (`awesemo:picker`).
 *
 * A Vue component without a build step: an ES module that imports `vue` from the control panel's
 * own import map (Craft shares it so plugin code runs on the CP's Vue instance) and renders with
 * `h()`. Registered by `resources/js/awesemo-cp.js`.
 *
 * The contract is the one Craft's own controls use. Props: `control` (`props`, `mode`, `path`),
 * `value`, `editable`, `invalid`, `required`. It emits `update:value` with the field's storage
 * shape — `{name, style, family, options?}`, a list of them for an Icons field, or null.
 */

import { computed, defineComponent, h, onMounted, ref, watch } from 'vue';
import { ensureAssets, glyph, openPicker, parseKey, setLabels } from './picker-dialog.js';

const SIZES = ['', 'xs', 'sm', 'lg', 'xl', '2xl', '2x', '3x', '5x'];

function keyOf(icon) {
    if (icon.family === 'classic' || icon.family === 'brands' || icon.family === 'custom' || !icon.family) {
        return `${icon.style || 'solid'}:${icon.name}`;
    }

    return `${icon.family}-${icon.style}:${icon.name}`;
}

/** Web-font classes for an icon with no server preview yet — the same spelling the renderer uses. */
function classesOf(icon) {
    if (icon.family === 'custom' || icon.style === 'custom') return `fa-custom fa-${icon.name}`;

    const family = icon.family && !['classic', 'brands'].includes(icon.family) ? `fa-${icon.family} ` : '';

    return `${family}fa-${icon.style || 'solid'} fa-${icon.name}`;
}

function toList(value) {
    if (!value) return [];
    if (Array.isArray(value)) return value.filter((icon) => icon && icon.name);

    return value.name ? [value] : [];
}

/** A DOM node mounted into a Vue element: how the shared glyph renderer meets the render function. */
const Glyph = defineComponent({
    props: { icon: { type: Object, required: true } },
    setup(props) {
        const host = ref(null);
        const draw = () => host.value && host.value.replaceChildren(glyph(props.icon, 'awesemo-field__icon'));

        onMounted(draw);
        watch(() => props.icon, draw, { deep: true });

        return () => h('span', { ref: host, class: 'awesemo-field__glyph', 'aria-hidden': 'true' });
    },
});

export default defineComponent({
    name: 'AwesemoPickerControl',
    props: {
        control: { type: Object, required: true },
        value: { default: null },
        label: { type: String, default: null },
        editable: { type: Boolean, default: true },
        invalid: { type: Boolean, default: false },
        required: { type: Boolean, default: false },
    },
    emits: ['update:value'],
    setup(props, { emit }) {
        const config = computed(() => props.control?.props ?? {});
        const labels = computed(() => config.value.labels ?? {});
        const multiple = computed(() => !!config.value.multiple);
        const canEdit = computed(() => props.editable && (props.control?.mode ?? 'editable') === 'editable');
        const icons = ref(toList(props.value).map((icon) => ({ ...icon })));

        // Previews by key: the server's for icons already chosen, the picker's for new ones.
        const previews = ref({});
        const remember = (list) => (list || []).forEach((preview) => {
            if (preview && preview.key) previews.value[preview.key] = preview;
        });

        remember(config.value.previews);
        watch(() => config.value.previews, remember);
        watch(() => props.value, (value) => {
            icons.value = toList(value).map((icon) => ({ ...icon }));
        });

        onMounted(() => {
            setLabels(labels.value);
            ensureAssets(config.value.cssUrls, config.value.jsUrls);
        });

        const t = (key, params = {}) => {
            let message = labels.value[key] ?? key;
            Object.entries(params).forEach(([name, value]) => {
                message = message.split(`{${name}}`).join(String(value));
            });

            return message;
        };

        const commit = () => {
            const clean = icons.value.map((icon) => {
                const stored = { name: icon.name, style: icon.style, family: icon.family };
                const options = Object.fromEntries(Object.entries(icon.options || {}).filter(([, v]) => v !== '' && v !== false && v != null));

                if (Object.keys(options).length) stored.options = options;

                return stored;
            });

            emit('update:value', multiple.value ? clean : (clean[0] ?? null));
        };

        const full = computed(() => multiple.value && config.value.max > 0 && icons.value.length >= config.value.max);

        const choose = async () => {
            const picked = await openPicker({ styles: config.value.styles, labels: labels.value });

            if (!picked) return;

            const parsed = parseKey(picked.key);
            const icon = {
                name: picked.name || parsed.name,
                style: picked.custom ? 'custom' : (picked.style || parsed.style),
                family: picked.custom ? 'custom' : (picked.family || parsed.family),
            };

            previews.value[keyOf(icon)] = { key: keyOf(icon), label: picked.label || icon.name, svg: picked.svg || null, classes: picked.classes || classesOf(icon) };

            if (multiple.value) {
                icons.value.push(icon);
            } else {
                icons.value = [icon];
            }

            commit();
        };

        const remove = (index) => {
            icons.value.splice(index, 1);
            commit();
        };

        const move = (index, by) => {
            const target = index + by;

            if (target < 0 || target >= icons.value.length) return;

            const [icon] = icons.value.splice(index, 1);
            icons.value.splice(target, 0, icon);
            commit();
        };

        const setOption = (icon, name, value) => {
            icon.options = { ...(icon.options || {}) };

            if (value === '' || value === false) {
                delete icon.options[name];
            } else {
                icon.options[name] = value;
            }

            commit();
        };

        const options = (icon) => h('span', { class: 'awesemo-field__options' }, [
            h('span', { class: 'select small' }, [
                h('select', {
                    value: icon.options?.size ?? '',
                    disabled: !canEdit.value,
                    'aria-label': t('defaultSize'),
                    onChange: (event) => setOption(icon, 'size', event.target.value),
                }, SIZES.map((size) => h('option', { value: size }, size || t('defaultSize')))),
            ]),
            h('label', { class: 'awesemo-field__toggle' }, [
                h('input', {
                    type: 'checkbox',
                    checked: !!icon.options?.fixedWidth,
                    disabled: !canEdit.value,
                    onChange: (event) => setOption(icon, 'fixedWidth', event.target.checked),
                }),
                h('span', t('fixedWidth')),
            ]),
        ]);

        const row = (icon, index) => {
            const key = keyOf(icon);
            const preview = previews.value[key] ?? { classes: classesOf(icon) };
            const actions = [];

            if (canEdit.value && multiple.value && icons.value.length > 1) {
                actions.push(
                    h('button', { type: 'button', class: 'btn small', title: t('moveUp'), 'aria-label': t('moveUp'), disabled: index === 0, onClick: () => move(index, -1) }, '↑'),
                    h('button', { type: 'button', class: 'btn small', title: t('moveDown'), 'aria-label': t('moveDown'), disabled: index === icons.value.length - 1, onClick: () => move(index, 1) }, '↓'),
                );
            }

            if (canEdit.value) {
                actions.push(h('button', { type: 'button', class: 'btn small', title: t('remove'), 'aria-label': t('remove'), onClick: () => remove(index) }, '×'));
            }

            return h('div', { class: 'awesemo-field__row', key: `${key}-${index}` }, [
                h(Glyph, { icon: preview }),
                h('span', { class: 'awesemo-field__name' }, key),
                config.value.showOptions ? options(icon) : null,
                h('span', { class: 'awesemo-field__actions' }, actions),
            ]);
        };

        return () => h('div', { class: ['awesemo-field', { 'awesemo-field--invalid': props.invalid }] }, [
            icons.value.length
                ? h('div', { class: 'awesemo-field__list' }, icons.value.map(row))
                : h('p', { class: 'awesemo-field__empty' }, t('empty')),
            canEdit.value
                ? h('button', {
                    type: 'button',
                    class: 'btn add icon dashed',
                    disabled: full.value,
                    onClick: choose,
                }, multiple.value ? t('add') : (icons.value.length ? t('replace') : t('choose')))
                : null,
        ]);
    },
});
