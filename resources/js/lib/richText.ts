import StarterKit from '@tiptap/starter-kit';
import { type AnyExtension, Extension, Node } from '@tiptap/vue-3';

/**
 * The TipTap extensions of the rich text editor, built from the field's allow-list.
 *
 * Built into dist/admin-editor.js only, through AppRichTextEditor.
 */
export interface RichTextOptions {
    /** Keep images and offer an image button, from RichText::allowImages(). */
    allowImages?: boolean;
    /** Extra attributes to keep, by element, from RichText::allowAttributes(). */
    attributes?: Record<string, string[]>;
}

/** The TipTap node or mark types that render each element the server may keep attributes on. */
const ELEMENT_TYPES: Record<string, string> = {
    p: 'paragraph',
    h2: 'heading',
    h3: 'heading',
    h4: 'heading',
    blockquote: 'blockquote',
    ul: 'bulletList',
    ol: 'orderedList',
    li: 'listItem',
    pre: 'codeBlock',
    a: 'link',
};

const keptAttribute = (name: string) => ({
    default: null,
    parseHTML: (element: HTMLElement) => element.getAttribute(name),
    renderHTML: (attributes: Record<string, unknown>) => (attributes[name] ? { [name]: attributes[name] } : {}),
});

/**
 * Keep allowed attributes, such as classes, on the elements the editor already knows.
 * TipTap copies them to the next block when Enter splits one.
 */
function keptAttributes(attributes: Record<string, string[]>): Extension {
    const byType = new Map<string, Set<string>>();

    for (const [element, names] of Object.entries(attributes)) {
        const type = ELEMENT_TYPES[element];

        if (type) {
            names.forEach((name) => byType.set(type, (byType.get(type) ?? new Set()).add(name)));
        }
    }

    return Extension.create({
        name: 'adminKeptAttributes',
        addGlobalAttributes: () =>
            [...byType].map(([type, names]) => ({
                types: [type],
                attributes: Object.fromEntries([...names].map((name) => [name, keptAttribute(name)])),
            })),
    });
}

/**
 * An image block that keeps its allowed attributes as they are, such as a lazy-loading data-src.
 * The editor shows data-src when there is one, because src may only be a placeholder.
 */
function imageNode(extraNames: string[]): Node {
    const names = [...new Set(['src', 'alt', ...extraNames])];

    return Node.create({
        name: 'image',
        group: 'block',
        atom: true,
        draggable: true,
        selectable: true,
        addAttributes: () => Object.fromEntries(names.map((name) => [name, keptAttribute(name)])),
        parseHTML: () => [{ tag: 'img[src]' }],
        renderHTML: ({ HTMLAttributes }) => ['img', HTMLAttributes],
        addNodeView: () => ({ node }) => {
            const image = document.createElement('img');

            image.src = String(node.attrs['data-src'] || node.attrs.src || '');
            image.alt = String(node.attrs.alt ?? '');
            image.draggable = false;
            image.className = 'my-2 block h-auto max-h-80 max-w-full rounded';

            return { dom: image };
        },
    });
}

export function richTextExtensions(options: RichTextOptions = {}): AnyExtension[] {
    const attributes = options.attributes ?? {};

    return [
        StarterKit.configure({
            heading: { levels: [2, 3, 4] },
            link: { openOnClick: false, autolink: true, HTMLAttributes: { target: null, rel: null } },
        }),
        ...(Object.keys(attributes).length > 0 ? [keptAttributes(attributes)] : []),
        ...(options.allowImages ? [imageNode(attributes.img ?? [])] : []),
    ];
}
