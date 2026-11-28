import Quill from 'quill';
import quillStyles from 'quill/dist/quill.snow.css?inline';
import adminStyles from '../../css/editors/quill.css?inline';
import type { RichTextEditorAdapter, RichTextEditorMountOptions } from '@/types';

/**
 * Entry for dist/admin-editor-quill.js, which vite.editors.config.ts builds apart from admin.js.
 *
 * It registers Quill as the `quill` editor. The toolbar only offers what RichText::sanitize()
 * keeps, and `formats` drops anything else Quill would paste, such as colours or fonts.
 */
const t = (key: string, replacements?: Record<string, string | number | null>) => window.Admin.t(key, replacements);

/** Quill format names, with the ui.php key of their button. */
const BUTTON_LABELS: Record<string, string> = {
    bold: 'rich_text_bold',
    italic: 'rich_text_italic',
    underline: 'rich_text_underline',
    strike: 'rich_text_strike',
    code: 'rich_text_code',
    blockquote: 'rich_text_blockquote',
    'code-block': 'rich_text_code_block',
    link: 'rich_text_link',
    image: 'rich_text_image',
    clean: 'rich_text_clear_formatting',
};

/** Quill writes its interface text in CSS content, so these properties hold the admin's text instead. */
const CSS_TEXT: Record<string, string> = {
    '--admin-ql-paragraph': 'rich_text_paragraph',
    '--admin-ql-heading-2': 'rich_text_heading_2',
    '--admin-ql-heading-3': 'rich_text_heading_3',
    '--admin-ql-heading-4': 'rich_text_heading_4',
    '--admin-ql-link': 'rich_text_link_url',
    '--admin-ql-visit': 'rich_text_link',
    '--admin-ql-edit': 'rich_text_link_edit',
    '--admin-ql-save': 'rich_text_link_apply',
    '--admin-ql-remove': 'rich_text_link_remove',
};

function addStyles(): void {
    if (document.querySelector('style[data-admin-editor-styles="quill"]')) {
        return;
    }

    const style = document.createElement('style');

    style.dataset.adminEditorStyles = 'quill';
    style.textContent = `${quillStyles}\n${adminStyles}`;
    document.head.append(style);
}

function toolbar(allowImages: boolean): unknown[] {
    return [
        [{ header: [2, 3, 4, false] }],
        ['bold', 'italic', 'underline', 'strike', 'code'],
        [{ list: 'bullet' }, { list: 'ordered' }, 'blockquote', 'code-block'],
        allowImages ? ['link', 'image'] : ['link'],
        ['clean'],
    ];
}

function labelControls(quill: Quill, root: HTMLElement, options: RichTextEditorMountOptions): void {
    const toolbarElement = (quill.getModule('toolbar') as { container?: HTMLElement | null }).container;

    if (toolbarElement) {
        toolbarElement.setAttribute('role', 'toolbar');
        toolbarElement.setAttribute('aria-label', t('rich_text_toolbar', { field: options.label }));

        toolbarElement.querySelectorAll<HTMLButtonElement>('button').forEach((button) => {
            const format = [...button.classList].find((name) => name.startsWith('ql-'))?.slice(3) ?? '';
            const key = format === 'list' ? (button.value === 'ordered' ? 'rich_text_ordered_list' : 'rich_text_bullet_list') : BUTTON_LABELS[format];

            if (key) {
                button.setAttribute('aria-label', t(key));
                button.title = t(key);
            }
        });

        toolbarElement.querySelector('.ql-header .ql-picker-label')?.setAttribute('aria-label', t('rich_text_text_style'));
    }

    for (const [property, key] of Object.entries(CSS_TEXT)) {
        root.style.setProperty(property, JSON.stringify(t(key)));
    }

    const editable = quill.root;

    editable.setAttribute('role', 'textbox');
    editable.setAttribute('aria-multiline', 'true');
    editable.setAttribute('aria-label', options.label);

    if (options.inputId) {
        editable.id = options.inputId;
    }

    if (options.describedBy) {
        editable.setAttribute('aria-describedby', options.describedBy);
    }
}

/**
 * Quill's semantic HTML for the content, or null when it holds only the empty line Quill always keeps.
 *
 * Quill 2 writes every space as &nbsp; there, so turn each back into a space, keeping &nbsp; only
 * where spaces repeat, so that several typed spaces still show.
 */
function htmlOf(quill: Quill): string | null {
    if (quill.getLength() <= 1 && quill.root.querySelector('img') === null) {
        return null;
    }

    return quill.getSemanticHTML().replace(/((?:&nbsp;)*)&nbsp;/g, '$1 ');
}

const quillEditor: RichTextEditorAdapter = {
    mount(element, options) {
        addStyles();

        const root = document.createElement('div');
        const container = document.createElement('div');

        root.className = 'admin-quill';
        root.append(container);
        element.append(root);

        const quill = new Quill(container, {
            theme: 'snow',
            readOnly: options.disabled,
            formats: ['header', 'bold', 'italic', 'underline', 'strike', 'code', 'list', 'blockquote', 'code-block', 'link', ...(options.allowImages ? ['image'] : [])],
            modules: {
                toolbar: {
                    container: toolbar(options.allowImages === true),
                    handlers: {
                        // Quill's own button embeds the file as a data: URI, which the server removes, so ask for an address.
                        image(this: { quill: Quill }) {
                            const url = window.prompt(t('rich_text_image_url'), 'https://')?.trim();

                            if (url && url !== 'https://') {
                                const range = this.quill.getSelection(true);

                                this.quill.insertEmbed(range.index, 'image', url, 'user');
                                this.quill.setSelection(range.index + 1, 0, 'silent');
                            }
                        },
                    },
                },
            },
        });

        labelControls(quill, root, options);

        const setValue = (html: string | null) => {
            quill.setContents(quill.clipboard.convert({ html: html ?? '' }), 'silent');
        };

        const setInvalid = (invalid: boolean) => quill.root.setAttribute('aria-invalid', invalid ? 'true' : 'false');

        setValue(options.value);
        setInvalid(options.invalid === true);
        root.classList.toggle('admin-quill-disabled', options.disabled === true);
        quill.history.clear();

        quill.on('text-change', (_delta, _old, source) => {
            if (source !== 'silent') {
                options.onChange(htmlOf(quill));
            }
        });

        return {
            setValue,
            setInvalid,
            setDisabled(disabled) {
                quill.enable(!disabled);
                root.classList.toggle('admin-quill-disabled', disabled);
            },
            destroy() {
                quill.off('text-change');
                root.remove();
            },
        };
    },
};

window.Admin.editor('quill', quillEditor);
