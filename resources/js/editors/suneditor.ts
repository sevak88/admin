// The core alone, because the package entry also bundles every plugin and language.
import Editor from 'suneditor/src/core/editor.js';
import editorStyles from 'suneditor/css/editor?inline';
import contentStyles from 'suneditor/css/contents?inline';
import en from 'suneditor/langs/en';
import { blockquote, blockStyle, codeBlock, hr, image, link, list_bulleted, list_numbered } from 'suneditor/plugins';
import adminStyles from '../../css/editors/suneditor.css?inline';
import type { RichTextEditorAdapter } from '@/types';

/**
 * Entry for dist/admin-editor-suneditor.js, which vite.editors.config.ts builds apart from admin.js.
 *
 * It registers SunEditor as the `suneditor` editor. Only plugins for markup that
 * RichText::sanitize() keeps are loaded: no colours, fonts, tables or media.
 */
const t = (key: string, replacements?: Record<string, string | number | null>) => window.Admin.t(key, replacements);

/** Elements SunEditor allows by default that the server removes, so pasting them is refused in the editor too. */
const REFUSED_ELEMENTS = 'iframe|audio|video|source|svg|path|table|colgroup|col|thead|tbody|tr|th|td|caption|details|summary|sub|sup';

/** What RichText::fullHtml() still removes, so the editor does not show it either. */
const FULL_HTML_REFUSED_ELEMENTS = 'script|noscript|style|link|base|iframe|frame|frameset|object|embed|form|input|select|option|optgroup|datalist|textarea|button';

/** Elements SunEditor does not know, which full HTML fields keep as they are. */
const FULL_HTML_EXTRA_ELEMENTS = 'nav|section|article|aside|header|footer|main|small|mark|abbr|cite|q|time|kbd|samp|var|sub|sup|b|i|font|meta|details|summary|dl|dt|dd|address|ins|del|bdi|bdo|data|dfn|wbr|picture|figure|figcaption|table|caption|colgroup|col|thead|tbody|tfoot|tr|th|td|audio|video|source|track';

function addStyles(): void {
    if (document.querySelector('style[data-admin-editor-styles="suneditor"]')) {
        return;
    }

    const style = document.createElement('style');

    style.dataset.adminEditorStyles = 'suneditor';
    // SunEditor names a global keyframe `spin` that moves what it turns, which would replace Tailwind's animate-spin on the whole page.
    const scopedContentStyles = contentStyles.replace(/(@(?:-webkit-)?keyframes\s+|animation:\s*)spin\b/g, '$1admin-se-spin');

    style.textContent = `${editorStyles}\n${scopedContentStyles}\n${adminStyles}`;
    document.head.append(style);
}

/** SunEditor's English text, with the strings the admin shows replaced by those in ui.php. */
function language(): typeof en {
    return {
        ...en,
        bold: t('rich_text_bold'),
        italic: t('rich_text_italic'),
        underline: t('rich_text_underline'),
        strike: t('rich_text_strike'),
        formats: t('rich_text_text_style'),
        tag_p: t('rich_text_paragraph'),
        tag_blockquote: t('rich_text_blockquote'),
        codeBlock: t('rich_text_code_block'),
        bulletedList: t('rich_text_bullet_list'),
        numberedList: t('rich_text_ordered_list'),
        horizontalLine: t('rich_text_horizontal_rule'),
        link: t('rich_text_link'),
        link_modal_title: t('rich_text_link'),
        link_modal_url: t('rich_text_link_url'),
        unlink: t('rich_text_link_remove'),
        edit: t('rich_text_link_edit'),
        image: t('rich_text_image'),
        image_modal_title: t('rich_text_image'),
        image_modal_url: t('rich_text_image_url'),
        undo: t('rich_text_undo'),
        redo: t('rich_text_redo'),
        removeFormat: t('rich_text_clear_formatting'),
        codeView: t('rich_text_source'),
        submitButton: t('rich_text_link_apply'),
        cancel: t('cancel'),
        close: t('cancel'),
    };
}

function buttonList(allowImages: boolean): (string | string[])[] {
    return [
        ['blockStyle'],
        ['bold', 'italic', 'underline', 'strike'],
        ['list_bulleted', 'list_numbered', 'blockquote', 'codeBlock', 'hr'],
        allowImages ? ['link', 'image'] : ['link'],
        ['removeFormat'],
        ['undo', 'redo'],
        ['codeView'],
    ];
}

const sunEditor: RichTextEditorAdapter = {
    mount(element, options) {
        addStyles();

        const root = document.createElement('div');
        const target = document.createElement('div');

        root.className = options.fullHtml === true ? 'admin-suneditor admin-suneditor-full' : 'admin-suneditor';
        root.append(target);
        element.append(root);

        const fullHtml = options.fullHtml === true;
        const allowImages = fullHtml || options.allowImages === true;
        let applyingValue = false;

        const editor = new Editor([{ key: null, target, options: {} }], {
            value: options.value ?? '',
            lang: language(),
            plugins: [blockStyle, list_bulleted, list_numbered, blockquote, codeBlock, hr, link, ...(allowImages ? [image] : [])],
            buttonList: buttonList(allowImages),
            width: '100%',
            minHeight: '12rem',
            maxHeight: '32rem',
            statusbar: false,
            charCounter: false,
            shortcutsHint: false,
            ...(fullHtml
                ? {
                      // Keep the markup as written: no tag, class, attribute or style filtering, and no rewriting of b, i or spans.
                      strictMode: { tagFilter: true, formatFilter: false, classFilter: false, textStyleTagFilter: false, attrFilter: false, styleFilter: false },
                      elementWhitelist: FULL_HTML_EXTRA_ELEMENTS,
                      elementBlacklist: FULL_HTML_REFUSED_ELEMENTS,
                      attributeWhitelist: { '*': 'style|class|id|title|lang|dir|role|target|rel|name|content|itemprop|itemscope|itemtype|width|height|loading|srcset|sizes|colspan|rowspan|scope|start|reversed|type|datetime|cite|data-[a-z0-9-]+|aria-[a-z-]+' },
                  }
                : {
                      // The server keeps strike as <s>, and removes every style attribute.
                      convertTextTags: { strike: 's' },
                      elementBlacklist: allowImages ? REFUSED_ELEMENTS : `${REFUSED_ELEMENTS}|img|figure|figcaption`,
                  }),
            blockStyle: {
                items: [
                    { tag: 'p', command: 'line', name: t('rich_text_paragraph') },
                    { tag: 'h2', command: 'line', name: t('rich_text_heading_2') },
                    { tag: 'h3', command: 'line', name: t('rich_text_heading_3') },
                    { tag: 'h4', command: 'line', name: t('rich_text_heading_4') },
                ],
            },
            hr: { items: [{ name: t('rich_text_horizontal_rule'), class: '__se__solid' }] },
            link: { title: false, textToDisplay: true, openNewWindow: false, relList: [] },
            // Images by address only. Without full HTML, also with no size, alignment or caption, which the server would remove.
            image: fullHtml
                ? { createFileInput: false, createUrlInput: true }
                : { createFileInput: false, createUrlInput: true, canResize: false, showHeightInput: false, useFormatType: false, controls: [['edit', 'copy', 'remove']] },
        });

        // Dialogs open in this editor's carrier on the body, so mark it too for the CSS that shows the full HTML controls.
        if (fullHtml) {
            editor.$.contextProvider.carrierWrapper.classList.add('admin-suneditor-full');
        }

        const editable = root.querySelector<HTMLElement>('.sun-editor-editable');
        const toolbarElement = root.querySelector<HTMLElement>('.se-toolbar');

        if (editable) {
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

        toolbarElement?.setAttribute('role', 'toolbar');
        toolbarElement?.setAttribute('aria-label', t('rich_text_toolbar', { field: options.label }));

        const htmlOf = (): string | null => {
            const html = String(editor.$.html.get());

            return editor.isEmpty() && !html.includes('<img') && !html.includes('<hr') ? null : html;
        };

        const emitChange = () => {
            if (!applyingValue) {
                options.onChange(htmlOf());
            }
        };

        editor.events.onChange = emitChange;
        editor.events.onInput = emitChange;

        // Typing in the HTML view only reaches the editor when the view closes, so save what is typed as it changes.
        const codeViewer = root.querySelector<HTMLTextAreaElement>('textarea.se-code-viewer');
        const onCodeInput = () => {
            if (!applyingValue && codeViewer) {
                options.onChange(codeViewer.value.trim() === '' ? null : codeViewer.value);
            }
        };

        codeViewer?.setAttribute('aria-label', t('rich_text_source_label', { field: options.label }));
        codeViewer?.addEventListener('input', onCodeInput);

        const setInvalid = (invalid: boolean) => editable?.setAttribute('aria-invalid', invalid ? 'true' : 'false');
        const setDisabled = (disabled: boolean) => {
            editor.$.ui.readOnly(disabled);
            root.classList.toggle('admin-suneditor-disabled', disabled);
        };

        setInvalid(options.invalid === true);

        if (options.disabled) {
            setDisabled(true);
        }

        return {
            setValue(html) {
                applyingValue = true;
                editor.$.html.set(html ?? '');
                applyingValue = false;
            },
            setInvalid,
            setDisabled,
            destroy() {
                codeViewer?.removeEventListener('input', onCodeInput);
                editor.destroy();
                root.remove();
            },
        };
    },
};

window.Admin.editor('suneditor', sunEditor);
