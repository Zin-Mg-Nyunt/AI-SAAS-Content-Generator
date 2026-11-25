# Decisions

Approved decisions not already recorded in the HLD. HLD decisions (G-_, F-_) live in the HLD Part G and are not repeated here.

---

## D-001 · 2026-11-25 · MySQL 8 for development and tests

- **Context:** The starter kit used SQLite; the HLD relies on MySQL behaviour (`SELECT … FOR UPDATE`, `INSERT IGNORE`, unique index on nullable `generations.active_user_id`).
- **Decision:** Use MySQL 8 (utf8mb4) locally for both dev and tests.
- **Reason:** Locking and concurrency tests must reflect real MySQL behaviour.
- **Affects:** `.env`, `.env.example`, `phpunit.xml`.

## D-002 · 2026-11-25 · One database shared by dev and tests — **superseded by D-009**

- **Decision:** No separate test database; `phpunit.xml` uses the `.env` database.
- **Consequence:** Every test run (`RefreshDatabase`) wipes dev data. Re-seed with `php artisan migrate --seed` after running tests. A separate test DB can be added later with a two-line change in `phpunit.xml`.

## D-003 · 2026-11-25 · Laravel default folder structure

- **Context:** HLD C1 suggests `app/Domain/*`; project rules forbid new base folders without approval.
- **Decision:** Use Laravel's default folders, grouped by module subfolder (e.g. `app/Actions/Billing`, `app/Services/Generation`, `app/Jobs`, `app/Policies`).
- **Affects:** All backend code. HLD module names (Identity, Catalog, Generation, AI Providers, Content, Billing, Admin, Support) become the subfolder names.

## D-004 · 2026-11-25 · Approved new dependencies

- **Decision:** Approved, each installed only in the phase that needs it:
    - Backend: `laravel/socialite`, `stripe/stripe-php`, an HTMLPurifier package.
    - Frontend: `@tiptap/*`, `markdown-it`, `dompurify`, `@fontsource` (Inter, Noto Sans Myanmar).
    - Testing: `vitest`, `@vue/test-utils`, Playwright.
- **Note:** The HLD names `lucide-vue-next`; the repo already uses its successor `@lucide/vue`, which is kept.

## D-005 · 2026-11-25 · Replace starter-kit auth and settings pages

- **Decision:** Replace the starter kit's separate auth pages and split settings pages with the HLD's single `/auth` page (modes) and single `/settings` page (tabs).
- **Consequence:** Existing starter-kit Pest tests are adapted, not deleted.

## D-006 · 2026-11-25 · Placeholder site name "Wordcraft"

- **Decision:** Seed `general.site_name` as "Wordcraft" to match the UI templates. Owner supplies the final name/logo before launch (HLD G-34, G.6).

## D-007 · 2026-11-25 · Model split and confirmation rule

- **Decision:** Opus 5.5 for bug fixing and complex logic design; Sonnet 5.5 for implementation. Before every implementation step, ask the user to confirm via the AskUserQuestion modal and name the model.

## D-008 · 2026-11-25 · Fonts via the existing bunny() loader

- **Context:** D-004 approved `@fontsource`, but the starter kit already loads fonts through `laravel-vite-plugin/fonts` (`bunny()`) and the `@fonts` directive.
- **Decision:** Load Inter (400–700) and Noto Sans Myanmar (400–600) with `bunny()`; `@fontsource` is not installed.
- **Consequence:** Headings use weight 600 instead of the design's 650 (Bunny serves fixed weights).

## D-009 · 2026-11-25 · Separate MySQL test database (replaces D-002)

- **Context:** With one shared database, every test run (`RefreshDatabase` → `migrate:fresh`) wiped the dev data the user keeps for browser checks.
- **Decision:** Tests use `AI_Content_Generator_test`; `phpunit.xml` sets only `DB_DATABASE`. Host, port and credentials still come from `.env` (same MySQL user, granted on both databases).
- **Consequence:** Running tests never touches the dev database (`AI_Content_Generator`). Verified 2026-11-25: 43 tests pass and the dev user count is unchanged.

## D-010 · 2026-11-25 · UI-first execution order

- **Context:** The user wants to see and approve the whole website in the browser before any backend work.
- **Decision:** Stages A (all UI with mock data) → B (UI review and approval) → C (backend, original phase order) → D (integration) → E (testing and hardening). The HLD and the original 13 phases are unchanged; each UI phase (A0–A12) traces back to its original phase and HLD section.
- **Mock data:** pages are written as final Inertia pages with typed props (contracts derived from HLD C2). Dev-only PHP mock classes provide those props through local-only routes under `/dev/ui/*`, which mirror the real paths. Mutations and generation use small frontend mock composables, never fake endpoints. In Stage D each route closure is swapped for the real controller with the same prop shape.
- **Consequences:** Steps 0.5–0.6 move to Stage C. No backend business logic, migrations or endpoints are written for the mock UI. Preview routes stay local-only and are removed or reduced in Stage E.

## D-011 · 2026-11-25 · Dev-only mock code in app/Dev/Mock

- **Decision:** The dev-only PHP mock data classes for Stage A live in `app/Dev/Mock/` (an approved exception to D-003).
- **Consequence:** Only local-only `/dev/ui/*` routes use them. The whole `app/Dev/` folder is removed or reduced in Stage E.

## D-012 · 2026-11-25 · Mock architecture and production isolation checks

- **Architecture:** pages are final Inertia pages that take typed props (`resources/js/types/**`). Reads: local-only routes pass mock props built by `app/Dev/Mock`; Stage D swaps each route closure for a real controller with the same prop shape. Writes and generation: thin action composables (`composables/actions/*`) and `useGeneration()` with a `GenerationClient` interface. Stage A gives them mock bodies; Stage D replaces the bodies with code, not a runtime switch. Pages never import mock code.
- **Four-place convention:** preview-only code lives only in `app/Dev/**`, `routes/dev.php`, `resources/js/dev/**` and `resources/js/pages/dev/**`. Test-only fakes live only in `tests/**` (PHP `Tests\Fakes` via autoload-dev; JS in `tests/js/**`). Everything else is production code and must not reference either.
- **Checks from A0 onwards:**
    - The preview gate has two locks: `APP_ENV=local` **and** `PREVIEW_UI_ENABLED=true` (default false). It has a unit test.
    - A route inventory test (no `dev/` routes, no persona middleware outside local), a 404 test for `/dev/ui/*`, and Pest arch tests (`App\` must not use `App\Dev` or `Tests\`).
    - A lint `no-restricted-imports` rule for `@/dev/*`, `@/pages/dev/*` and `tests/*` outside the dev folders.
    - The sentinel string `__PREVIEW_ONLY__` in every preview-only JS module.
- **Stage D:** remove the mock bodies; move `MockGenerationClient` to `tests/js/fakes/`; the lint rule allows no exceptions.
- **Stage E / before deploy:**
    - Production builds skip `pages/dev/**`.
    - `scripts/verify-build.mjs` scans `public/build` for dev paths and the sentinel.
    - `composer verify:production` runs the tests, check, production build and build scan locally before every deploy.
    - `php artisan app:verify-production` runs on the server before `artisan up` (env, debug, flag, route list, `/dev/ui` match).
    - Optional: `exclude-from-classmap` for `app/Dev/` with `--classmap-authoritative`.
- **Implementation notes (A0.4):**
    - The sentinel is the template attribute `data-preview-only="__PREVIEW_ONLY__"` on every dev Vue component root; a minifier would drop an unused string constant. `tests/Unit/Dev/PreviewSentinelTest.php` enforces it.
    - The preview toolbar is mounted from `app.ts` through an `import.meta.env.DEV` dynamic import, so production builds exclude it (verified: 0 toolbar files in the build).
    - The lint rule checks static imports only, not `import()` calls.
- **Known limits:** mock data written outside the convention isn't detected; source files remain on the server until deleted; checks rely on the server `.env` being correct.

## D-013 · 2026-11-25 · Keep GitHub Actions as CI only

- **Context:** HLD A8 puts CI/CD out of scope. The starter kit's `.github/workflows/tests.yml` exists but fails: it has no MySQL service, and it only triggers on `main` while work happens on `master`.
- **Decision:** Keep and fix the workflow as **CI only** (tests, checks, build scan) on `master` and pull requests. There is still no automated deployment, so the HLD's no-CD constraint holds.

## D-014 · 2026-11-26 · Action registry for writes in Stage A

- **Context:** D-012 said action composables have mock bodies in Stage A, but the A0.4 lint rule forbids production files from importing `@/dev/*`.
- **Decision:** Each write feature has a production module `resources/js/composables/actions/<feature>.ts`. It defines the typed interface, and its default implementation reports "not connected yet", plus a `register…` setter. Mock implementations live in `resources/js/dev/actions/*` and are registered by `resources/js/dev/bootstrap.ts`, which `app.ts` loads only behind `import.meta.env.DEV` (together with the toolbar).
- **Stage D:** the default body becomes the real Inertia/HTTP call and the setter is removed. Pages and components keep calling the same functions.
- **First use:** the landing contact form (A1.6).
