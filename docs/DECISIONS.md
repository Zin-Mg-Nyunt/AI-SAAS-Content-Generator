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

## D-015 · 2026-11-26 · Production artifact excludes all preview-only code (A1.S)

- **Context:** A review found `bootstrap/app.php` imported `App\Dev\PreviewGate` (production code depending on preview code; the arch test only scans classes), the 3 preview pages were bundled into production builds, and the preview bootstrap used a plain `import()`. The user wants the deployment artifact itself free of mock-only code, not just runtime-gated.
- **Decision (implemented in A1.S):**
    - `bootstrap/app.php` loads `routes/dev.php` only when `APP_ENV=local` **and** `config('app.preview_ui_enabled')` **and** the file exists. It references no `App\Dev` class; `PreviewGate` was removed.
    - `resources/js/app.ts`: its own Inertia page resolver; production builds glob `./pages/**/*.vue` except `./pages/dev/**`. The dev entry `resources/js/dev/bootstrap.ts` (toolbar now, mock actions later) is loaded through `import.meta.glob` behind `import.meta.env.DEV`, so a missing `resources/js/dev` still builds.
    - `.preview-only-paths` (repo root) is the single list of paths that never ship: `app/Dev`, `routes/dev.php`, `resources/js/dev`, `resources/js/pages/dev`, `tests`.
    - `scripts/verify-build.mjs` fails if the manifest references a listed frontend path, if any built asset contains `__PREVIEW_ONLY__`/`data-preview-only`, or if no application pages are built.
    - `php artisan app:verify-production` (`app/Console/Commands/VerifyProduction.php`) checks APP_ENV=production, APP_DEBUG=false, PREVIEW_UI_ENABLED=false, APP_KEY set, no listed path present, no `dev/*` routes, `/dev/ui` unmatched, `App\Dev` classes not loadable, Inertia DevTools off. It prints names and PASS/FAIL only, never values.
    - GitHub Actions job `production-artifact` (CI only, no deploy): delete the listed paths → `composer install --no-dev -o` → production `.env` → `npm ci && npm run build` → `verify-build.mjs` → `app:verify-production` → route check with `PREVIEW_UI_ENABLED=true`.
- **Verified 2026-11-26 (local simulation of the CI job on a copy):** the build succeeds without preview paths; the scan is clean; all 9 production checks pass; 0 preview routes with the flag on. An accidental `@/dev/*` import in a real page made the artifact build fail. Removing the exclusion made the scan fail (17 problems).
- **Changes to D-012's Stage E plan:** `exclude-from-classmap` is no longer needed (the classes are absent from the artifact). Deploy packaging is a one-time **git sparse-checkout** on the server built from `.preview-only-paths` (HLD C7.6 keeps `git pull`), set up only when the user decides to deploy (D-017). The inert preview reads in `lib/navigation.ts` and `types/global.d.ts` are removed in Stage E.
- **Consequences:** preview pages are no longer in `npm run build` output, so the preview needs the Vite dev server (`composer run dev`), and preview feature tests use `withoutVite()`. Tests: `tests/Feature/Dev/PreviewGateTest.php` (4 env/flag combinations booting the real app in a subprocess), `tests/Feature/Console/VerifyProductionTest.php`.

## D-016 · 2026-11-26 · "Test Before Pre-Production" verification gate

- **Decision:** The last step of Stage E, immediately before the application may be called ready for production, is a **Test Before Pre-Production** run. Passing CI earlier never counts; every check is run or verified again at that time.
- **A. Mock/preview exclusion:** the production build succeeds with all `.preview-only-paths` absent; no preview pages/modules in the build; no `__PREVIEW_ONLY__` markers; no `/dev/ui/*` routes; no `App\Dev\*` class required or loadable; real pages do not depend on mock data, providers or actions (Stage D prop-shape tests + review); an accidental preview import fails CI (lint, artifact build, arch test); real UI pages and layouts intact (page count in build, visual review).
- **B. Environment gate**, each independently: local + flag true → preview routes available; production + flag false → unavailable; **production + flag true → unavailable**; local + flag false → unavailable.
- **C. Production `.env`:** verify APP_ENV=production, APP_DEBUG=false, PREVIEW_UI_ENABLED=false, and that no local/preview setting enables preview functionality. Never ask for, print or paste secret values; check presence and correctness only. If the real production `.env` or server does not exist yet, report server-side verification as **pending**, never as verified. Local development `.env` stays separate and is not changed to simulate production.
- **Workflow:** (1) review the latest HLD and decisions relevant to production readiness; (2) run the full planned pre-production suite; (3) all A checks; (4) all B checks; (5) C on the real production environment when available; (6) review build output and Laravel route/class availability; (7) confirm real UI intact and no mock runtime dependencies; (8) list failed, skipped, pending and manual checks.
- **Required report:** overall readiness; tests executed with results; exclusion results; gate results; `.env` results; production build results; remaining risks and limitations; failed or skipped tests; checks needing the user's manual action; a clear deploy/no-deploy recommendation. Never claim readiness while any critical check failed or is unverified; for each failure give the cause and a proposed fix.

## D-017 · 2026-11-26 · Server, domain and deployment are the user's decisions

- **Decision:** The user personally purchases the production server and domain, connects the domain, manages DNS and decides when to deploy. Claude never purchases, configures, connects or deploys anything on its own.
- **If asked to help** with server setup, domain, DNS, SSL or deployment: explain the proposed actions, risks and costs first, and wait for explicit approval before any action that changes a real server, domain, DNS, production environment or deployed application. Approval to write application code is never approval to deploy. Never deploy automatically, including after pre-production tests pass.
- **Allowed without approval:** preparing deployment instructions, commands, configuration examples and checklists, without executing production actions.
- **CI stays verification-only** (D-013): no deployment job.

## D-018 · 2026-11-26 · Pricing buttons are disabled for everyone during maintenance

- **Context:** HLD A4.2 §6 says the pricing button is disabled with "Purchases are paused during maintenance"; the landing design's maintenance variant still shows guests "Get Started".
- **Decision (user, 2026-11-26):** follow the HLD. During maintenance every visitor (guest, user, admin; G-35) sees the disabled "Purchases are paused during maintenance" button.
- **Affects:** `pricingCta()` in `resources/js/lib/landing.ts`, `PricingCard.vue`.

## D-019 · 2026-11-26 · Verification-expired mode on /auth (HLD updated)

- **Context:** The auth design (p9) shows a "Link expired — Resend verification email" card on the auth page; the HLD's /auth mode list (P2–P2d) did not include it, and B1.1 only said expired links show "Link expired" with Resend.
- **Decision (user):** add `/auth?mode=verification-expired` as mode **P2e**. The signed verification route redirects there for expired or invalid links. The user asked for the HLD itself to be updated.
- **HLD changes:** A3 gets a new "Verification mode of `/auth`" table with row P2e; B1.1's Resend bullet now names the mode. No other HLD text changed.

## D-020 · 2026-11-26 · Settings tab URLs: `?tab=` in the preview only

- **Context:** HLD U6 lists one page, `/settings`, with tabs (Profile, Email, Password, Appearance, Two-Factor for admins, Delete Account). Back and shared links should reopen the same tab.
- **Decision (user, 2026-11-26):** the UI preview uses `/settings?tab=<name>` (like `/auth?mode=`, D-019), switching tabs without a reload. The user does **not** want `?tab=` in production: the production URL scheme for Settings tabs is decided with the user in Stage D before wiring real routes.
- **Affects:** A4.3–A4.4 preview route and the Settings page tab switching; Stage D routing.
