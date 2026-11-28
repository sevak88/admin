import { type Component, defineComponent, h, onBeforeUnmount, onMounted, type PropType, ref, watch } from 'vue';
import type { RichTextEditorAdapter, RichTextEditorInstance } from '@/types';

/**
 * Rich text editors by name. TipTap, Quill and SunEditor are separate files in dist/,
 * which register themselves here when they load. Plugins register theirs with window.Admin.editor().
 */
const editors = new Map<string, Component>();

/** Script loads in progress or done, by editor name. A failed load is forgotten, so another form tries again. */
const pendingLoads = new Map<string, Promise<void>>();

const DEFAULT_EDITOR = 'tiptap';

/**
 * Register a rich text editor under a name that RichText::editor() can choose.
 *
 * Pass a Vue component taking the rich text editor props, or an adapter whose mount() starts
 * any editor on an element. Registering a core name replaces it.
 */
export function registerRichTextEditor(name: string, editor: Component | RichTextEditorAdapter): void {
    editors.set(name, isAdapter(editor) ? adapterComponent(name, editor) : editor);
}

/**
 * Resolve the editor component for a name, loading its file from dist/ the first time.
 *
 * A name nothing registers falls back to TipTap, with a warning in the console.
 */
export async function loadRichTextEditor(name: string = DEFAULT_EDITOR): Promise<Component> {
    const registered = editors.get(name);

    if (registered) {
        return registered;
    }

    const url = window.AdminConfig.editorUrls?.[name];

    if (url === undefined) {
        if (name === DEFAULT_EDITOR) {
            throw new Error('The rich text editor asset is missing.');
        }

        console.warn(`[admin] No rich text editor is registered as "${name}", so TipTap is used.`);

        return loadRichTextEditor(DEFAULT_EDITOR);
    }

    if (url === null) {
        throw new Error(`The ${name} rich text editor asset is missing.`);
    }

    await loadScript(name, url);

    const loaded = editors.get(name);

    if (!loaded) {
        throw new Error(`The ${name} rich text editor did not load.`);
    }

    return loaded;
}

function loadScript(name: string, url: string): Promise<void> {
    let pending = pendingLoads.get(name);

    if (!pending) {
        pending = new Promise<void>((resolve, reject) => {
            const script = document.createElement('script');

            script.src = url;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error(`The ${name} rich text editor did not load.`));
            document.head.append(script);
        }).catch((error: unknown) => {
            pendingLoads.delete(name);

            throw error;
        });

        pendingLoads.set(name, pending);
    }

    return pending;
}

function isAdapter(editor: Component | RichTextEditorAdapter): editor is RichTextEditorAdapter {
    return typeof editor === 'object' && editor !== null && typeof (editor as RichTextEditorAdapter).mount === 'function' && !('setup' in editor) && !('render' in editor);
}

/**
 * Wrap an adapter in a component with the rich text editor props, so the field renders every editor the same way.
 *
 * The adapter's own value is never written back to it: only values from outside, such as another record, call setValue().
 */
function adapterComponent(name: string, adapter: RichTextEditorAdapter): Component {
    return defineComponent({
        name: `RichTextEditor-${name}`,
        props: {
            modelValue: { type: String as PropType<string | null>, default: null },
            inputId: { type: String, default: undefined },
            label: { type: String, required: true },
            describedBy: { type: String, default: undefined },
            invalid: { type: Boolean, default: false },
            disabled: { type: Boolean, default: false },
            allowImages: { type: Boolean, default: false },
            fullHtml: { type: Boolean, default: false },
            attributes: { type: Object as PropType<Record<string, string[]>>, default: () => ({}) },
        },
        emits: { 'update:modelValue': (value: string | null) => value === null || typeof value === 'string' },
        setup(props, { emit }) {
            const element = ref<HTMLElement>();
            let instance: RichTextEditorInstance | null = null;
            let lastValue: string | null = props.modelValue;
            let destroyed = false;

            onMounted(async () => {
                const mounted = await adapter.mount(element.value!, {
                    value: props.modelValue,
                    inputId: props.inputId,
                    label: props.label,
                    describedBy: props.describedBy,
                    invalid: props.invalid,
                    disabled: props.disabled,
                    allowImages: props.allowImages,
                    fullHtml: props.fullHtml,
                    attributes: props.attributes,
                    onChange: (html) => {
                        lastValue = html === '' ? null : html;
                        emit('update:modelValue', lastValue);
                    },
                });

                if (destroyed) {
                    mounted.destroy();

                    return;
                }

                instance = mounted;
            });

            watch(
                () => props.modelValue,
                (value) => {
                    if (instance && value !== lastValue) {
                        lastValue = value;
                        instance.setValue(value);
                    }
                },
            );

            watch(
                () => props.disabled,
                (isDisabled) => instance?.setDisabled?.(isDisabled),
            );

            watch(
                () => props.invalid,
                (isInvalid) => instance?.setInvalid?.(isInvalid),
            );

            onBeforeUnmount(() => {
                destroyed = true;
                instance?.destroy();
                instance = null;
            });

            return () =>
                h(
                    'div',
                    {
                        class: ['admin-editor-frame overflow-hidden rounded-md border bg-surface text-sm text-ink focus-within:outline-2 focus-within:outline-accent', props.invalid ? 'border-danger' : 'border-line'],
                        'data-rich-text-editor': name,
                    },
                    [h('div', { ref: element })],
                );
        },
    });
}
