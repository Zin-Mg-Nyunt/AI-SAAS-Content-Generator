import { createApp } from 'vue';
import PreviewToolbar from './PreviewToolbar.vue';

/**
 * Preview-only (D-012): mounts the floating preview toolbar as a separate Vue app.
 * Imported from app.ts only behind `import.meta.env.DEV`, so production builds drop it.
 * The toolbar renders nothing unless the page carries the `preview` prop from routes/dev.php.
 */
export function mountPreviewToolbar(): void {
    // Defence in depth: never touch the DOM outside a browser (e.g. SSR in Node).
    if (typeof document === 'undefined') {
        return;
    }

    const container = document.createElement('div');
    container.id = 'preview-toolbar';
    document.body.appendChild(container);

    createApp(PreviewToolbar).mount(container);
}
