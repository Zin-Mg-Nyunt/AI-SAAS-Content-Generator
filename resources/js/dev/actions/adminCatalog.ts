import type {
    AdminCatalogActions,
    CatalogKind,
} from '@/composables/actions/adminCatalog';

const names: Record<CatalogKind, string> = {
    template: 'Template',
    category: 'Category',
    tone: 'Tone',
    package: 'Package',
};

const done = (message: string) => ({ ok: true as const, message });

/** Preview-only mock (D-014): accepts the change; a reload brings the mock back. */
export const mockAdminCatalogActions: AdminCatalogActions = {
    saveTemplate: async () => done('Template saved.'),
    saveCategory: async () => done('Category saved.'),
    saveTone: async () => done('Tone saved.'),
    savePackage: async () => done('Package saved.'),
    setActive: async (kind, _id, active) =>
        done(`${names[kind]} ${active ? 'activated' : 'deactivated'}.`),
    reorder: async () => done('Order saved.'),
    remove: async (kind) => done(`${names[kind]} deleted.`),
};
