import AppRichTextEditor from '@/components/AppRichTextEditor.vue';

/**
 * Entry for dist/admin-editor.js, which vite.editor.config.ts builds apart from admin.js.
 *
 * It uses the admin's copy of Vue from window.Admin.Vue, like a plugin, so
 * loading it never starts a second copy of the app. It registers TipTap as the `tiptap` editor.
 */
window.Admin.editor('tiptap', AppRichTextEditor);
