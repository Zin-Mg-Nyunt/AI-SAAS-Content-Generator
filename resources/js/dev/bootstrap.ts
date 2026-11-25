import { mountPreviewToolbar } from './toolbar/mountPreviewToolbar';

/**
 * Preview-only entry point (D-012, D-014, D-015). Loaded by app.ts through
 * `import.meta.glob` behind `import.meta.env.DEV`, so production builds never
 * include it and a production artifact without resources/js/dev still builds.
 * Later UI phases register their mock actions here.
 */
export function bootstrapPreview(): void {
    mountPreviewToolbar();
}
