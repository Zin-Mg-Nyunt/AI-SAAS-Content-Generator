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
