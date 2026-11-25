# Handoff

_Last updated: 2026-11-25_

## Where work stopped

UI-first Stage A (D-010), phase A0. **A0.1** (TS contracts) is committed. **A0.2 is done and uncommitted:**

- The gate `app/Dev/PreviewGate.php` opens only when `APP_ENV=local` **and** `config('app.preview_ui_enabled')` (`PREVIEW_UI_ENABLED`, default false; documented in `.env.example`) is true.
- `bootstrap/app.php` loads `routes/dev.php` (prefix `/dev/ui`, names `dev.ui.*`) only when the gate is open. The old `/dev/ui` block was removed from `routes/web.php`.
- `app/Dev/Http/PreviewPersona.php` (route-group middleware only) shares the mock `auth.user`, `credits`, `stripeTestMode` and `preview{enabled, persona, maintenance}`. `?as=guest|unverified|user|admin` and `?maintenance=1|0` are remembered in the session. The personas are in `app/Dev/Mock/MockPersonas.php`.
- `types/global.d.ts` has the `preview` prop; `NavUser.vue` hides itself when there is no user (guest persona).
- Tests:
    - `tests/Unit/Dev/PreviewGateTest.php`
    - `tests/Unit/ArchTest.php` (`App\Dev` toOnlyBeUsedIn `App\Dev`; `App` must not use `Tests`; both proven to fail on a leak)
    - `tests/Feature/DevUiPreviewTest.php` (route inventory + 404)
    - `tests/Feature/Dev/PreviewPersonaTest.php` (loads `routes/dev.php` explicitly)
- **A0.3 done (uncommitted):** `app/Dev/Mock/` has `MockPaginator` (real `LengthAwarePaginator`, so the TS `Paginated<T>` in `types/pagination.ts` matches), `MockCatalog` (7 categories incl. inactive Seasonal; 17 templates, 15 active; 6 system tones, 1 inactive; 3 custom tones incl. Burmese), `MockContent` (26 items, EN + Burmese, 2 with an unavailable template/tone; `find($id)` returns detail HTML), `MockBilling` (38/1/37 balance, 3 packages + 2 admin-only, 40-row unified history ending at 38, admin ledger 36, payments 12 incl. a deleted-account payment), `MockAdmin` (30 users, suspensions, login events, generation metadata, 12 activity logs, 8 error groups, 8 contact messages), `MockProviders` (1 Gemini provider, 3 models, exactly one active, health, errors, cooldowns), `MockSettings` (general, public, admin; maintenance switchable). Nothing is wired to routes yet; each UI phase picks what it needs.
- **A0.4 done (uncommitted):**
    - `resources/js/dev/screens.ts` lists every HLD screen with real path, preview path, HLD ref, UI phase, ready/pending status, states and persona, plus `findPreviewScreen()` and `previewPathFor()`.
    - Pages: `pages/dev/Index.vue` (`/dev/ui`, no shell), `pages/dev/Components.vue` (`/dev/ui/components`), `pages/dev/admin/Components.vue` (`/dev/ui/admin/components`, AdminLayout via the `dev/admin/` rule in `app.ts`). The showcase moved to `dev/components/ComponentShowcase.vue`.
    - The toolbar `dev/toolbar/PreviewToolbar.vue` (persona, page state, maintenance, theme, all screens) is mounted by `mountPreviewToolbar.ts` from `app.ts` behind `import.meta.env.DEV`.
    - Lint override in `vite.config.ts`; sentinel test.
    - New preview pages need `npm run build` (or the Vite dev server) before feature tests: the root view loads each page through the Vite manifest.
- **A0.5 done (uncommitted):**
    - `app/Dev/PreviewRoutes::map()` turns `routes/dev.php` routes named `dev.ui.screen.*` into a real path => preview path map (override: `landing` => `/`). Tool routes are now `dev.ui.tools.*`.
    - `PreviewPersona` shares it as `preview.routes`.
    - Production helper `resources/js/lib/navigation.ts` (`resolveNavTarget()`, `useNavTarget()`) reads only that plain prop. It's used by `NavMain`, both sidebar logos, "Back to my workspace" and the user-menu Settings link. In preview, links go to the preview page or are disabled; outside preview, nothing changes.
    - `screens.ts` no longer has a manual `status`; `isScreenReady()` uses `preview.routes`.
    - **Every new screen preview route must be named `screen.*`** in `routes/dev.php`.
    - Vitest: `tests/js/**/*.test.ts`, run with `npm run test:js`.
- **A0.6 done (uncommitted):** `.github/workflows/tests.yml` triggers on push to `master`/`main` and on pull requests. It adds a `mysql:8.4` service (creating `AI_Content_Generator_test`), a step that creates `AI_Content_Generator` for `composer setup`'s migrate, and a job env with only connection details (DB_DATABASE deliberately unset so `phpunit.xml` selects the test DB). `composer ci:check` now also runs `npm run test:js`. Passes locally; GitHub result unconfirmed.
- **A0.7:** all checks run; review URLs given to the user. A0 is waiting for the user's approval.
- **The user must add `PREVIEW_UI_ENABLED=true` to their local `.env`** to see `/dev/ui`.
- Finding for Stage E: Inertia's own DevTools routes (`_inertia/devtools/*`) are enabled only in `local` by default (`config('inertia.devtools.enabled')` null). Add them to `app:verify-production`.

## Next steps (each needs user confirmation via modal first)

**Next: A1 Landing page** (HLD A4) after the user approves A0. Propose A1's steps first: read HLD A4 and the `Public_Landing_Page` PDF. The preview route must be named `screen.landing` (`/dev/ui/landing`), with props from `MockCatalog::activeCategories()/templates()`, `MockBilling::packages()` and `MockSettings::public()`.

A0 steps, updated after D-012 and D-013:

1. ~~**A0.2 Preview gate and routes:**~~ done (see above).
    - Add the `PREVIEW_UI_ENABLED` flag (config, default false; add to `.env.example`). The user sets it to true in their local `.env`.
    - Add one gate function that requires local **and** the flag.
    - Move the `/dev/ui` block from `routes/web.php` into `routes/dev.php`.
    - Add the preview persona middleware (`?as=guest|unverified|user|admin`, `?maintenance=1`).
    - Tests: gate unit test, route inventory test, `/dev/ui/*` 404 test, arch tests.
2. ~~**A0.3 PHP mock classes**~~ done. Was: **A0.3 PHP mock classes** in `app/Dev/Mock`, returning arrays shaped like `resources/js/types/**`, with Laravel paginator shape for lists.
3. ~~**A0.4 Frontend preview structure:**~~ done. Was:
    - Move preview components to `resources/js/dev/` and the admin-shell preview page to `pages/dev/admin/...`, adjusting the layout rule in `app.ts`.
    - Build the preview index and floating toolbar.
    - Add the `__PREVIEW_ONLY__` sentinel and the lint import rule.
4. ~~**A0.5 Preview-aware nav:**~~ done. Was: links point to `/dev/ui/*` in preview mode and turn live as preview pages exist.
5. ~~**A0.6 Fix GitHub CI (D-013):**~~ done. Was: MySQL service, trigger on `master` and pull requests.
6. ~~**A0.7 Checks:**~~ done. Was: Pint, build, types, `npm run check`, tests; give the user the review URLs.

Stage E items from D-012 (build exclusion, `verify-build.mjs`, `composer verify:production`, `artisan app:verify-production`, classmap exclusion) are **not** part of A0.

## Useful facts

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
