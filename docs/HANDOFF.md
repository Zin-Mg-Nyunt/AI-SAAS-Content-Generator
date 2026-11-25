# Handoff

_Last updated: 2026-11-25_

## Where work stopped

The execution order changed to UI-first (D-010); see `docs/CURRENT_STATUS.md` for Stages A–E and UI phases A0–A12. Phase 0 steps 0.1–0.4 are committed (`1d544c0`). A0 steps A0.1–A0.6 are approved. **A0.1 is done** (TypeScript data types in `resources/js/types/{admin,billing,catalog,generation,providers,settings}.ts`; `User` gained `role`, `has_password` and `has_google`). Next: **A0.2**, the PHP mock classes in `app/Dev/Mock` (D-011). Confirm with the user via modal before starting.

## Next steps (each needs user confirmation via modal first)

A0 steps, updated after D-012 and D-013:

1. **A0.2 Preview gate and routes:**
    - Add the `PREVIEW_UI_ENABLED` flag (config, default false; add to `.env.example`). The user sets it to true in their local `.env`.
    - Add one gate function that requires local **and** the flag.
    - Move the `/dev/ui` block from `routes/web.php` into `routes/dev.php`.
    - Add the preview persona middleware (`?as=guest|unverified|user|admin`, `?maintenance=1`).
    - Tests: gate unit test, route inventory test, `/dev/ui/*` 404 test, arch tests.
2. **A0.3 PHP mock classes** in `app/Dev/Mock`, returning arrays shaped like `resources/js/types/**`, with Laravel paginator shape for lists.
3. **A0.4 Frontend preview structure:**
    - Move preview components to `resources/js/dev/` and the admin-shell preview page to `pages/dev/admin/...`, adjusting the layout rule in `app.ts`.
    - Build the preview index and floating toolbar.
    - Add the `__PREVIEW_ONLY__` sentinel and the lint import rule.
4. **A0.5 Preview-aware nav:** links point to `/dev/ui/*` in preview mode and turn live as preview pages exist.
5. **A0.6 Fix GitHub CI (D-013):** MySQL service, trigger on `master` and pull requests.
6. **A0.7 Checks:** Pint, build, types, `npm run check`, tests; give the user the review URLs.

Stage E items from D-012 (build exclusion, `verify-build.mjs`, `composer verify:production`, `artisan app:verify-production`, classmap exclusion) are **not** part of A0.

## Useful facts

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
