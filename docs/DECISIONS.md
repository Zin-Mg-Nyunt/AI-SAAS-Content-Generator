# Decisions

Approved decisions not already recorded in the HLD. HLD decisions (G-_, F-_) live in the HLD Part G and are not repeated here.

---

## D-001 · 2026-11-25 · MySQL 8 for development and tests

- **Context:** The starter kit used SQLite; the HLD relies on MySQL behaviour (`SELECT … FOR UPDATE`, `INSERT IGNORE`, unique index on nullable `generations.active_user_id`).
- **Decision:** Use MySQL 8 (utf8mb4) locally for both dev and tests.
- **Reason:** Locking and concurrency tests must reflect real MySQL behaviour.
- **Affects:** `.env`, `.env.example`, `phpunit.xml`.
- **Note (2026-11-27):** HLD v0.8 replaces the `active_user_id` index with a unique `(user_id, active_slot)` index (D-022); it relies on the same MySQL handling of `NULL`s in unique indexes (confirmed by D-027 Q2). **Update 2026-11-28 (D-028):** the limit is 1 again and the HLD returns to the unique nullable `generations.active_user_id` index.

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

## D-021 · 2026-11-27 · Browser connection loss, reconnection and generation UI messages (revised)

- **Context:** A5.3 choices were "pending user confirmation" (HANDOFF). The user approved the messages and a reconnect schedule in chat, then revised them in the generation architecture brief of 2026-11-27. The A5.3 engine turns a lost connection into Failed, clears the text and reconnects at a fixed 2 s; that is now wrong.
- **Decision (user):**
    - A browser connection loss is a browser state, separate from the server status, which stays authoritative. The worker keeps running; the page keeps the text it already received and shows "Reconnecting…". It never marks the generation Failed, never releases or charges credit and never sends a second `POST /generations`. Transport errors are kept separate from generation status.
    - Reconnect attempts wait 2 → 4 → 8 → 16 → 30 s, all inside **one 60-second deadline** from the original loss time. The deadline survives a page refresh. After it: Connection Lost state, received text kept, ~~Generate enabled~~ (**superseded 2026-11-28 by D-028:** Generate and Cancel stay disabled until the server reports a final status); the original generation is still tracked (D-024).
    - Exhausting attempts or status checks never means Failed. Only a final server status does.
    - Messages: Cancelled "Generation cancelled. No credit was used."; Expired (queue wait) "The generation waited too long in the queue and was stopped. No credit was used. Please try again."; Connection Lost "We lost the connection to this generation. If it finishes, you'll find it in your Content History."
    - Queued shows "Waiting…"; "Connecting…" / "Reconnecting…" only for a lost connection.
- **Technical choices (Opus 5.5, HLD v0.8 C6.1):** attempt times anchored to the loss time (+2, 6, 14, 30, 60 s), loss time kept per generation in `sessionStorage`; status checks and stream reconnects share this one schedule (the 1/2/4 s status retries proposed earlier are folded into it); after the deadline a status check every 30 s; a request counts as failed after 10 s; the page reconnects with `?last_event_id=` because a new `EventSource` can't send `Last-Event-ID`. "Generating…" (processing before the first text) and "Reconnecting…" as the single label were proposed wording (HLD G.2 Q3); **confirmed by D-027 Q3**.
- **Replaces** in the A5.3 pending list: connection-lost message, cancelled and expired messages (approved); `MAX_RECONNECTS` 5 with a fixed 2 s delay (replaced by the schedule and deadline); "failed status poll ends as failed" (withdrawn). Then still pending: the completed message, `processing` display, mock streams English only. **Update 2026-11-27 (D-027 Q3):** completed message "Saved to your Content History." and `processing` display "Generating…" confirmed; only "mock streams English only" remains a preview choice.
- **Status:** documented in HLD v0.8 (A6 U2, B2.2, C6, C6.1, E). **Not implemented**: the uncommitted A5.3 engine does not follow it yet.
- **Affects:** `resources/js/composables/useGeneration.ts`, `lib/generationState.ts`, `composables/actions/generation.ts`, the output panel (A5.4), Stage C/D status and stream endpoints.

## D-022 · 2026-11-27 · Up to two active generations per user — **superseded by D-028 (2026-11-28)**

> **Superseded 2026-11-28 by D-028:** the per-user limit is **1**; `active_slot` is replaced by the unique nullable `generations.active_user_id`; there is no `max_active_per_user` setting. Kept for history only.

- **Context:** HLD v0.7 allowed one active generation per user, enforced by a unique `generations.active_user_id` index; C5 fairness relied on it.
- **Decision (user):** a user may have up to **two** active (queued, processing or streaming) generations. The limit is enforced on the server with database locking, also when requests arrive at the same moment; frontend checks are not enough. Each generation has its own id, events, status, output and reservation.
- **Technical choices (Opus 5.5, HLD v0.8 C2, C5):** `generations.active_slot` (1..2 while active, `NULL` when ended) with a unique `(user_id, active_slot)` index; the reserve transaction locks user → wallet → the user's active generations (`FOR UPDATE`) and takes the lowest free slot; every final transition clears the slot; a third request gets HTTP 409 before any reservation. Fairness: the next free model slot goes to the waiting generation whose owner has the fewest running generations, then the oldest `queued_at`. Deletion locks generations, then reservations, in id order.
- **Trade-offs:** a slightly more complex insert and fairness query; under load a user's second generation can wait until the queue expiry (HLD G.2 Q7; accepted by the user, D-027 Q7).
- **Clarified 2026-11-27 (D-027 Q2):** the limit of 2 is per user, not a global limit; the 2 workers (D-023) are global. The backend is authoritative, also against direct or simultaneous API requests; the frontend Generate rule of HLD A6 U2 is confirmed.
- **Status:** documented in HLD v0.8. Not implemented (no backend generation code exists).
- **Affects:** Stage C phases 3 and 7, `config/generation.php` (`max_active_per_user`), `lib/quickGenerate.ts` block reasons, C9 tests.

## D-023 · 2026-11-27 · Two generation queue workers

- **Context:** with one generation worker, a user's second generation would wait for the first.
- **Decision (user):** run **two** `generations` queue workers so two generations can process at the same time; review RAM, CPU, DB connections, Gemini concurrency and quotas, queue/Supervisor settings and timeouts; do not change deployment files in this task.
- **Documented (HLD v0.8 C4.5, C5, C7.6):** Supervisor `numprocs=2` for the generations program (same timeouts 170/180/240 s, `--max-jobs=200 --max-time=3600`, `stopwaitsecs=200`); per-model `max_concurrency` 2; about +50–70 MB RAM (peak about 900–1,070 MB on 1 GB, so measure; lower the `web` pool first; a larger droplet is the user's decision, D-017); about 12 MySQL connections at peak (limit 30); RPM/TPM/RPD checked per call. The `sse` pool stays at 3.
- **Status:** intended configuration only. No Supervisor or deployment file exists in the repository; nothing was changed on any server.
- **Confirmed 2026-11-27 (D-027 Q5):** 2 workers on the current 1 GB droplet, but they count as verified only after RAM, CPU and swap are measured under load (HLD C7.6, C9); no automatic server upgrade.
- **Affects:** Stage C phase 0 config, Stage E deployment checklist and load test, HLD C7.6.

## D-024 · 2026-11-27 · Background tracking, notifications and Output Box ownership

- **Context:** A5.3 follows exactly one generation per page (`activeGeneration`) and stops it on unmount, so a second generation or a background outcome can't be handled.
- **Superseded in part 2026-11-28 by D-028:** with one active generation per user the user can no longer start another generation after the 60 s deadline, and the A/B ownership cases below no longer occur. Still valid: the app-level tracker, background status checks on pages without an Output Box, acknowledge-then-toast, outcome-specific toasts, notices after the browser was closed, and "newest generation owns the Output Box".
- **Decision (user):**
    - After the 60 s deadline the original generation keeps running and is tracked in the background; ~~the user may start another one with fully separate data and events~~ (withdrawn by D-028).
    - A background Completed generation is saved to Content History with its prompt and announced with a toast; it is never injected into the current Output Box. A background failure is handled on its own with a suitable notification and never overwrites the box.
    - Notifications work on every page and also after the browser was closed or the user navigated away, without duplicates.
    - Output Box ownership: ~~A owns it while no B exists (also after the deadline); once B starts, B owns it; A never overwrites B; after a refresh B owns it if it exists; if only A exists in Connection Lost, A owns it and its output is replayed;~~ (A/B cases withdrawn by D-028 / D-028 final I: the owner is the user's single active generation, or the newest ended one) after a refresh a Failed, Incomplete or Cancelled owner leaves the box empty. The frontend handles several generation records, not one `activeGeneration`.
- **Technical choices (Opus 5.5, HLD v0.8 C1, C6.3, C6.4):** an app-level tracker at the app root keyed by generation id; the owner is the user's newest generation, ownership only moves forward; props `generationTracking` (shared: `active`, `notices`), `outputOwner`, `ownerContent`; background generations followed by status checks only (10 s visible / 30 s hidden), no stream; acknowledge-then-toast through `POST /generations/{id}/acknowledge` and `generations.outcome_acknowledged_at` (toast only when the server says this request was first), unacknowledged outcomes of the last 24 h listed on the next page load.
- **Open (at the time):** toast wording, Cancel for a background queued generation, starting a second generation while the first is connected (HLD G.2 Q2–Q4). **Resolved 2026-11-27 by D-027** (Q2 Generate rule confirmed; Q3 outcome-specific toasts; Q4 cancel only while queued, Output Box only).
- **Status:** documented in HLD v0.8. Not implemented; A5.3 still uses `activeGeneration`, `lastCompleted`, `lastDidNotComplete`.
- **Affects:** A5.3 rework, A5.4, A5.5, `types/pages/generate.ts`, `types/pages/dashboard.ts`, `app/Dev/Mock/MockGenerate.php`, `MockDashboard.php`, Stage C/D shared props.

## D-025 · 2026-11-27 · Partial output, stream-event replay and retention

- **Context:** HLD v0.4 G-33.3 cleared Failed text; v0.7 replayed ended generations only to a reconnect with `Last-Event-ID` (F-09) and had no end timestamp for non-Completed outcomes.
- **Decision (user):**
    - **Failed** (a server-side failure): keep the partial text in the current Output Box with a failure message, allow a new generation, never save it to Content History or as a content record, never restore it after a refresh. Replaces G-33.3.
    - **Incomplete** (token limit or another normal but incomplete response): mark Incomplete, keep the partial text in the box with the Incomplete message, release the credit once, never save it, never restore it after a refresh.
    - Stream events are stored temporarily in `generation_stream_chunks` for reconnects, refresh and replay without a new generation. This is not saving content. They stay replayable for **10 minutes from `ended_at`**; Completed output stays in Content History.
    - Refresh while processing: replay the original events in sequence order, then continue with new events; no new request. Failed or Incomplete: nothing restored. Completed: shown from Content History.
    - **No snapshot event**: earlier text reappears as streaming output from its original events; sequence numbers and duplicate handling stay.
    - **Expired is not a generation status** for replay: only replay availability expires; the generation keeps its final status.
- **Technical choices (Opus 5.5, HLD v0.8 C2, C6.2):** `generations.ended_at` set with every final status; the stream endpoint enforces the window from `ended_at`; with last event id 0 a Failed or Incomplete generation returns only its final event; replay was proposed to be paced in the browser to about 2 s (**withdrawn by D-027 Q6**: the server sends stored events immediately and the browser shows them with a typing effect); `done` carries `content_html`; deleting content deletes its stream events.
- **Open at the time (HLD G.2 Q1):** v0.7 keeps `cancelled` and `expired` (queue wait expiry) as statuses, and D-021 approved their messages. This decision's list names only Completed, Failed and Incomplete. v0.8 kept both statuses unchanged until the user confirmed. Also Q6 (replay pacing). **Resolved 2026-11-27 by D-027** (Q1: both statuses kept; Q6: no pacing delay, typing effect). Only `MAX_TOKENS` with text maps to Incomplete in the HLD; any other "normal but incomplete" finish reason found in the Phase 6 Gemini check is mapped with the user then.
- **Status:** documented in HLD v0.8. Not implemented.
- **Affects:** HLD A6 U2, B2.1, B2.2, B4.3, C2, C6, C9, E, G; A5.3 rework; A5.4 output panel; Stage C phase 7.

## D-026 · 2026-11-27 · Credit outcome per generation and status-check load

- **Decision (user):**
    - Credits: reserve on acceptance (existing flow). Completed → charge; Failed → release once; Incomplete → release once; a browser connection loss alone → nothing. (**Extended 2026-11-28 by D-028:** Cancelled → released if Laravel had accepted no output, charged if output had been accepted and the user confirmed.) A generation completed in the background is charged correctly. Each generation has its own reservation and outcome; credit operations are idempotent.
    - Rate limits: the generation rate limit stays **6 requests per user per minute** on `POST /generations`. Status checks are not generation requests and must not consume it; their load is managed separately.
- **Technical choices (Opus 5.5, HLD v0.8 C5, C6.5):** a separate tracking limiter of 120/min per user for status, stream opens and acknowledge (replaces the v0.7 60/min status limit); status responses carry no text; only a queued Output Box generation polls every 2 s, background ones every 10 s / 30 s; a 429 is a connection problem, never Failed; batch status endpoint as the upgrade path.
- **Status:** documented in HLD v0.8 (B3.1, C5, C6.5, C7.4, E). Not implemented.
- **Affects:** Stage C phases 3 and 7 (`ReservationService`, `RateLimiter` definitions), A5.3 rework polling constants.

## D-027 · 2026-11-27 · Answers to HLD v0.8 G.2 Q1–Q7 (v0.8 finalized) — **Q2 (per-user limit) and Q4 (cancellation) superseded by D-028 (2026-11-28)**

> **Superseded in part 2026-11-28 by D-028:** the per-user limit of 2 (Q2), "cancel only while queued" with 409 after the claim (Q4), the cancel technical choices (queued-only conditional update, 409 "already started" toast, Cancel hidden while processing), and the Generate-button rule that enabled Generate after Connection Lost and had a "two generations running" reason. Still valid: Q1, Q3 (wording rules, extended by D-028), Q5, Q6, Q7, the 2 global workers of Q2, the typing effect, and "no Cancel for background generations".

- **Context:** HLD v0.8 left seven generation points for the user (G.2 Q1–Q7) plus a note on Incomplete. The user answered all of them on 2026-11-27. HLD v0.8 was updated in place and marked finalized; G.2 now lists each question as resolved.
- **Decision (user):**
    - **Q1 Queue Wait Expiry:** keep the 5-minute rule. A queued generation not picked up (claimed) by any worker within 5 minutes becomes `Expired`, the UI shows an alert, and the reserved credit is released exactly once. It is a queue-waiting timeout only and must never be confused with the 10-minute Stream Replay Retention, which is not a status. `cancelled` and `expired` stay as statuses.
    - **Q2 Concurrency and workers:** (per-user part superseded by D-028: 1 per user) at most 2 active generations **per user**, enforced by the existing locking and `active_slot` mechanism, also against direct or simultaneous API requests; the frontend Generate button follows the agreed UI behaviour but the backend is authoritative. 2 queue workers are **global**: up to 2 generation jobs run at the same time across all users, and other users' jobs wait in the queue.
    - **Q3 Wording:** Claude chooses clear, consistent wording that separates browser connection problems from generation failures and Queue Wait Expiry from Stream Replay Retention.
    - **Q4 Cancellation:** (superseded by D-028: cancel while queued, processing or streaming) only while the generation is still waiting in the queue (no worker has started processing). Cancelling releases the reserved credit exactly once. Once a worker starts processing, no cancel in the MVP. Frontend and backend must agree.
    - **Q5 Server resources:** 2 workers on the current 1 GB DigitalOcean droplet; RAM, CPU and swap must be measured during testing; the configuration is not proof; no automatic server upgrade (the user decides, D-017). This authorises documenting and later implementing 2 workers, not server changes or deployment.
    - **Q6 Replay after refresh:** the server retrieves and sends **all** stored events **immediately**, in their original order, with **no artificial delay** between them (the proposed ~2 s pacing is withdrawn), then continues with new events. The Vue Output Box shows the retrieved text progressively with a **typing effect**, never as one static block; new events that arrive during the animation are buffered behind it; order is preserved and nothing is lost, duplicated or mixed; replay → live is seamless. Server event delivery and the frontend animation are separate concerns.
    - **Q7 Fairness:** keep the documented policy unchanged (fewest running first, then oldest `queued_at`); an unclaimed job is never silently discarded but becomes `Expired` with an alert and a single credit release.
    - **Note:** only `MAX_TOKENS` with text counts as Incomplete; verified against the Gemini docs in Phase 6.
- **Technical choices (Opus 5.5, HLD v0.8; the user may adjust them):**
    - Lifecycle names map to stored statuses without renaming the schema: Queued = `queued`; Streaming = `processing` + `streaming`; Completed, Incomplete, Failed, Cancelled, Expired = the same-named statuses (HLD B2.1 table).
    - Cancel (superseded by D-028): one transaction with lock order user → wallet → generation → reservation and `UPDATE … WHERE status = 'queued'`; the worker claim and the Queue Wait Expiry use the same condition, so exactly one of them wins; a cancel that loses gets HTTP 409 ("This generation has already started and can't be cancelled.") and the generation runs on. A cancel sets `outcome_acknowledged_at` (no toast). Cancel counts against the 120/min tracking limiter, not the 6/min generation limit.
    - Cancel placement (superseded by D-028, except "no Cancel control for background generations", which stays): in the Output Box next to "Waiting…" while queued and connected; hidden while processing, "Reconnecting…" or Connection Lost. **No Cancel control for background generations** in the MVP (the endpoint accepts any queued generation of the owner, so a later UI needs no backend change).
    - Generate-button rule (superseded by D-028: disabled from the click until a final status, also in Connection Lost; one reason "A generation is already running.") (HLD A6 U2) confirmed as documented: enabled after the Output Box generation ends or after Connection Lost; disabled with "A generation is already running." while it is queued, processing, streaming or reconnecting; disabled with "You already have two generations running. Please wait for one to finish." at 2 active.
    - Messages: one table in HLD A6 U2 with six wording rules; background and unseen outcomes get outcome-specific toasts (Completed, Failed, Incomplete, Expired) instead of the shared "didn't complete" text; Cancelled has no toast; the end of Stream Replay Retention has no message.
    - Typing effect (HLD C6.2): one ordered reveal buffer per Output Box record (received text + forward-only reveal cursor), used for replayed and live text; base speed about 250 characters/s; catch-up limit 3 s for a restored backlog and 0.5 s for live text; the final view appears after the cursor reaches the end; status, credits and button rules never wait for the animation; off with `prefers-reduced-motion`; not used for a Completed owner after refresh (saved content shown at once) nor for background generations. Server replay: one ordered read (batched for long outputs), no sleep between events, then the normal live loop.
    - Two workers: "configured, not verified" until measured (available RAM above ~150 MB, no sustained swapping, no OOM kill, CPU below ~90 % except peaks); measurements on a real server only by or with the user (D-017).
- **Status:** documented in HLD v0.8 (A3, A6 U2, B2.1, B2.2, B3.1, B5.4, C1, C5, C5.1, C6.2, C6.4, C6.5, C7.4, C7.6, C9, E, F R34/R40/R41, G). **Not implemented**: no backend generation code exists, and the uncommitted A5.3 engine predates v0.8.
- **Affects:** A5.3 rework (typing-effect buffer, Cancel rules, messages, toasts), A5.4 output panel, A5.5, Stage C phases 3 and 7 (cancel transaction, expiry, replay loop), Stage E load test and D-016 gate.

## D-028 · 2026-11-28 · Cancellation policy and one active generation per user — **revised the same day by "D-028 final" (below)**

### D-028 final (28 Nov 2026) — user-approved final revision

Applies over the original D-028 text that follows; where they differ, this block wins. Superseded parts of the original are struck through and marked in place, never deleted.

- **A. Single active generation:** limit 1 per user; unique nullable `generations.active_user_id` backstop; `active_slot` removed; `active_user_id = NULL` on every terminal status (Completed, Failed, Incomplete, Cancelled, Expired). Generate is disabled immediately on start, stays disabled during Connection Lost and is re-enabled only at a terminal status reported by the server; the old 60 s re-enable rule is removed. (Unchanged from D-028.)
- **B. Cancel availability:** Queued, Processing and Streaming. Cancel is disabled while the browser connection is lost (the user must reconnect first). Connection Lost alone never cancels or stops server-side generation. (Unchanged.)
- **C. Cancel API:** `POST /generations/{id}/cancel {accept_charge: bool}`, server-authoritative, idempotent. Queued/Processing before any accepted output chunk → cancel immediately, release the credit (flag ignored), 200 `{status: cancelled, credit: released}`. Streaming without `accept_charge` → 409 `{code: output_started}`, nothing changes, the frontend shows the dialog. Streaming with `accept_charge = true` → cancel, no refund, 200 `{credit: charged}`. Already terminal → 409 `{code: already_ended, status}` (a repeat on a cancelled generation returns its recorded 200 result). Release or charge happens at most once. Bodies follow the `generation_active` pattern (`code` + `message`), HLD A3.
- **D. RACE RULE CHANGED — first-chunk acceptance wins.** (1) Cancel processed before the first chunk was accepted → cancel, refund, best-effort provider abort, later chunks discarded. (2) First-chunk acceptance and cancel simultaneous → the acceptance wins; the generation is output-started; confirmation required; if confirmed, cancelled without refund. (3) First chunk accepted before the cancel → confirmation; if confirmed, no refund. **The original D-028 rule "if a cancel and the first chunk truly race, the cancel wins and the credit is refunded" is superseded.**
    - _Linearization point (Technical decision, Opus 5.5):_ the grant order of the generation row lock. The worker's accept is one transaction: `SELECT … FOR UPDATE` on the generation row; only if `processing` with its claim token → `status = streaming`, `first_token_at` (the "first chunk" marker; column name kept) and chunk seq 1; commit. The cancel transaction locks user → wallet → generation → reservation and decides only from the status it reads under the generation lock. Accept granted first (holding the lock, or asking for it while the cancel is still taking user and wallet locks) → the cancel waits and reads `streaming` → 409 `output_started`. Cancel granted first (already holding the generation lock) → the accept reads `cancelled`, writes nothing, discards the delta, aborts the stream: that is case (1), not a tie.
    - _What is guaranteed, honestly:_ "simultaneous ⇒ accept wins" holds for every interleaving in which the accept's lock request on the generation row is granted before the cancel's, which includes every cancel that arrives while the accept is in progress and every cancel still taking its user/wallet locks. It cannot hold for a cancel already granted the generation lock before the accept asks, even if the delta reached the worker a moment earlier, because uncommitted output is not accepted output. No clock-based tie window is added. Every interleaving ends in exactly one of the three cases, with one credit movement at most; frontend timing never decides.
    - _Deadlock freedom:_ the accept and every flush lock only the generation row, never ask for another lock while holding it and never touch credit; the cancel and the worker's finalise follow user → wallet → generation → reservation (HLD C3).
- **E. Credit/billing:** before acceptance → released once. After output started + confirmed → status `cancelled`, no refund, ledger type `generation_cancelled`, Billing History label "Cancelled generation (output had started)", no Content History row, not counted in Total Generations, no normal completed toast. Only Completed output is saved to Content History; Failed, Incomplete and Cancelled partial text is never saved. (Unchanged.)
- **F. Partial output after cancel:** stays visible in the current Output Box; not restored after a refresh; not saved. (Unchanged.)
- **G. Worker cancel detection — database only, no Redis:** before the first chunk, while waiting for Gemini's first chunk, the worker checks the status once per second; if cancelled it stops waiting and aborts/closes only that generation's HTTP stream (never the shared worker). After chunks begin there is **no separate status SELECT per chunk**: the check is combined with the existing chunk-flush transaction (the HLD batches flushes about every 250 ms / 200 characters; the check rides on each flush) as a conditional write under the row lock (`… WHERE status = 'streaming' AND claim_token = ?` with an affected-rows check); if cancelled, discard and stop. No DB lock is held while waiting on Gemini network I/O. Provider abort is best-effort; costs after a cancel are borne by the website; the database is the source of truth. **Supersedes the original "status read … at every chunk flush" wording.**
- **H. Unchanged:** Queue Wait Expiry 5 min; Stream Replay Retention 10 min after `ended_at`; fairness oldest `queued_at` first; 2 shared workers; `POST /generations` 6/min/user; status checks limited separately; no automatic server upgrade; the server is 1 GB RAM / 1 CPU, so measure before any upgrade (D-017, D-027 Q5).
- **I.** No A/B ownership logic; the Generation Tracker and background completion toasts stay; no Cancel button for background generations.
- **J. Connection Lost** is a browser transport state, not a server status. After the loss: status check every 30 s, plus an immediate check on the `online` event and when the tab becomes visible; reconnect/resume the existing generation; never a duplicate POST. Generate disabled until a terminal status.
- **K. Dialog copy (exact, owner-approved):** title "Cancel this generation?"; body "Output has started. Your credit won't be refunded, and partial text won't be saved."; buttons **Keep generating** / **Cancel Generation**. Replaces the original D-028 copy ("Output has already started, so the credit … won't be returned …" / **Cancel and use credit**). "Saved" means Content History; the partial text stays visible in the current view (F).
- **Frontend dialog trigger (Technical decision, Opus 5.5):** the page always sends the first cancel without `accept_charge` and shows the dialog only on 409 `output_started`; confirm resends with `accept_charge: true`; 409 `already_ended` shows the server's final status. This replaces the original choice "show the dialog first when text was received", so the browser never decides refundability.
- **L.** B5.4 Suspension unchanged.
- **Status:** documented in HLD v0.8 (amendment table row "D-028 final", A3, A6 U2 and message table, B2.1 step 10, C3, C5, C5.1, C6, C9, E, F R41, G.1, G.3, G.4). Frontend + mock implemented in the A5.3 rework (uncommitted, see CURRENT_STATUS); **backend not implemented**.

### D-028 original text (28 Nov 2026, superseded where marked)

- **Context:** HLD v0.8 (D-022, D-027 Q2, Q4) allowed two active generations per user, enabled Generate again after the 60 s Connection Lost deadline and allowed Cancel only while queued (409 after the claim). The user replaced these rules on 2026-11-28 (documentation-only reconciliation; HLD v0.8 amended in place).
- **Decision (user):**
    - **Concurrent limit 1 per user.** A user can't start another generation while one is queued, processing or streaming; a new one can start only after the previous one completed, failed, became incomplete, expired or was cancelled. The server enforces it, safely under simultaneous requests; disabling the button is not enough. The 2 shared workers (D-023) are unchanged and separate from this limit.
    - **Generate button.** Disabled immediately on click, kept disabled while the user's generation is active, enabled again after a final state. The v0.8 rule that let a new generation start after 60 s of lost connection is removed: a lost connection never frees the limit.
    - **Cancel while queued, after a worker picked it up, and while Gemini is generating and streaming.**
    - **Credit rule, decided by whether Laravel has received at least one output chunk from the provider:**
        - _None received:_ no dialog; cancel at once; release the reserved credit; abort the provider stream if a request has started; stop that generation's processing; nothing saved to Content History. Applies whether queued or processing.
        - _At least one received:_ a confirmation dialog that clearly says the credit will not be returned; decline → the generation keeps running; confirm → cancel, the credit is not refunded (charged), generation and streaming stop as far as technically possible, the partial output is not saved to Content History.
    - ~~**Race:** if a cancel and the first output chunk truly race at the server's decision point, the cancel wins: cancelled, credit refunded, provider aborted as far as possible, later chunks rejected or discarded, nothing more persisted, no partial output saved.~~ **Superseded by D-028 final D: first-chunk acceptance wins a simultaneous race.** Still valid: provider token cost already incurred or continuing despite the abort is borne by the website; if the first chunk was accepted before the cancel is processed, the confirmation rule applies; the browser never decides the credit outcome.
    - **Browser connection lost:** Cancel is disabled until the browser reconnects; the loss never cancels or stops the generation; worker and Gemini continue unless a separate server or provider failure happens; a lost connection is not a provider or generation failure.
    - **Provider abort vs worker:** a cancel stops only that generation's work, never the shared worker process. Queued → never processed. Started → abort that HTTP streaming request with the client's mechanism; forward or persist no chunk after the authoritative cancel. Provider abort is best-effort; it does not guarantee that Gemini stops at once or uses no more tokens; that cost is the website's.
    - **Kept unchanged:** browser connection loss ≠ provider failure; connection loss alone never moves credit; the server is authoritative; idempotent credit operations; only Completed output is saved to Content History (cancelled partial output never); SSE sequencing and replay; 10-minute Stream Replay Retention from `ended_at`; 5-minute Queue Wait Expiry; the fairness policy; 2 workers; 6/min on `POST /generations`; the separate status-check limiter; the 60 s deadline and the 2/4/8/16/30 s schedule.
- **Technical choices (Opus 5.5, HLD v0.8 amended; the user may adjust them):**
    - _Single-active backstop:_ back to the v0.7 design: nullable `generations.active_user_id` (= `user_id` while active, `NULL` once ended) with a unique index, set in the reserve transaction under the user → wallet lock and cleared by every final transition. `active_slot` and `max_active_per_user` are dropped. A second request gets HTTP 409 `generation_active` with the active generation's id.
    - _"Output received by Laravel" = accepted:_ the worker's first non-empty delta is accepted only by the conditional transition `processing → streaming` (`WHERE status = 'processing' AND claim_token = ?`, setting `first_token_at`, with chunk seq 1, one commit). Received-but-uncommitted or in-flight deltas don't count. So `queued`/`processing` = Case 1, `streaming` = Case 2.
    - _Cancel API:_ `POST /generations/{id}/cancel {accept_charge}`. One transaction, lock order user → wallet → generation → reservation; decides from the status under the row lock: queued/processing → `cancelled`, released, 200 `{credit: released}` (flag ignored); streaming + `accept_charge` → `cancelled`, charged, 200 `{credit: charged}`; streaming without the flag → 409 `output_started`, nothing changes, the UI then shows the dialog; final → 409 `already_ended` (a repeat on a cancelled generation returns 200 with the recorded result). A user who did not confirm is never charged. The cancel sets `ended_at`, clears `active_user_id`, sets `outcome_acknowledged_at` (no toast) and appends a final `cancelled` stream event. Whichever of cancel and the accept commits first on the generation row wins (cancel first → refund, the worker discards the delta) — _refined by D-028 final D: the generation-lock grant order is the linearization point and a simultaneous race resolves to the accept._ The claim no longer beats a cancel (a cancel that finds `processing` is Case 1).
    - _Recording a Case-2 cancel:_ status `cancelled`, reservation `finalized`, one `generation_cancelled` ledger row (−cost, reference = generation; never together with a `generation` row). Billing shows "Cancelled generation (output had started)". No `contents` row; not counted in Total Generations (Completed only); counted as credit used; Monitoring records the attempt as `cancelled`. Case 1: status `cancelled`, reservation `released`, no ledger row. No toast for either (the user made the choice).
    - _Cancelled partial text in view:_ kept in the current view, read-only, with Copy and New generation (like Failed/Incomplete, D-025); never saved, never restored after a refresh; replay of a cancelled generation sends only the final `cancelled` event.
    - _Worker cancel detection (no Redis):_ status read from MySQL before opening the request, about every 1 s while waiting for the first token (short read timeout or progress callback) ~~and at every chunk flush~~ (superseded by D-028 final G: no separate status read per chunk; the check is the flush transaction itself); every flush is a short transaction that locks the generation row and writes only while `streaming` with the claim token. On cancel the job aborts that HTTP stream, writes nothing more, deletes its lease and returns normally; the worker process is never killed or restarted. At most one Gemini call per generation still holds.
    - _UI:_ Cancel in the Output Box (Generate page, Dashboard Quick Generate) while queued, processing and streaming; disabled while "Reconnecting…", in Connection Lost and while a cancel is in flight; none for background generations. ~~The page shows the dialog when it has received text or the last status is `streaming`, otherwise it cancels directly and shows the dialog on 409 `output_started`.~~ (superseded by D-028 final: always cancel first, dialog only on 409 `output_started`.) Wording (HLD A6 U2): dialog ~~"Cancel this generation?" / "Output has already started, so the credit for this generation won't be returned if you cancel. The partial text won't be saved." / **Keep generating** / **Cancel and use credit**~~ (superseded by D-028 final K: "Cancel this generation?" / "Output has started. Your credit won't be refunded, and partial text won't be saved." / **Keep generating** / **Cancel Generation**); outcome "Generation cancelled. The credit was used because output had already started. The partial text was not saved."; Case 1 keeps "Generation cancelled. No credit was used."
    - _Generate after Connection Lost:_ stays disabled; status checks every 30 s after the deadline plus an immediate check on the browser `online` event and when the tab becomes visible; on a final status the panel shows the outcome and Generate is enabled. Another tab's active generation becomes this tab's Output Box owner when the page learns of it (next visit or a 409 `generation_active`).
    - _D-024 simplification:_ no A/B ownership cases; the owner is always the user's active generation if one exists; the tracker, background status checks, acknowledge-then-toast and outcome toasts stay. Prop `generationTracking.active` holds at most one generation.
    - _Fairness wording:_ the D-027 Q7 policy is kept; with limit 1 the running-count rule never changes the order, so it reduces to oldest `queued_at` first.
- **Trade-offs:** a user with a lost connection must wait for the generation to end before starting another (accepted by the user); Case-2 cancels are charged although the user gets no saved content (the user's rule); provider tokens after a cancel are the website's cost.
- **Open (technical, HLD G.3):** the PHP abort mechanism for Gemini's stream; cancel detection latency while blocked on the first token; token usage reporting after an abort; the millisecond window while the cancel takes the user and wallet locks before the generation lock (the accept may still win there, and then the user is asked; ~~an earlier generation lock is possible if tests show it matters~~ — resolved by D-028 final: this window is intended, since the accept wins a simultaneous race); wording review (dialog copy now fixed by the owner).
- **Supersedes:** D-022 (whole); D-027 Q2 per-user part, Q4 and its cancel / Generate-button technical choices; D-021 "Generate enabled" after the deadline; D-024 "start another one after the deadline" and the A/B ownership cases. Extends D-026 (Cancelled credit outcomes).
- **Status:** documented in HLD v0.8 (amended 2026-11-28: header and change log, A3, A6 U1, U2 and the message table, B1.4, B2.1 steps 3 and 8–10 and the lifecycle table, B2.2, B3.1, B5.4, C1, C2, C3, C4.5, C5, C5.1, C6, C6.1–C6.5, D, C9, E, F R11/R13/R41–R44, G.1–G.4). **Not implemented:** no backend generation code exists, and the uncommitted A5.3 engine follows neither v0.8 nor D-028.
- **Affects:** A5.3 rework (`composables/useGeneration.ts`, `lib/generationState.ts`, `composables/actions/generation.ts` cancel contract, `components/generate/GenerationOutput.vue` / the A5.4 panel and dialog, `useGenerationForm.ts`, `lib/quickGenerate.ts` block reasons, `dev/actions/generation.ts` mock, tests); Stage C (migration: `active_user_id`, ledger type `generation_cancelled`, stream event type `cancelled`, attempt outcome `cancelled`; `GenerationController` cancel endpoint; `ProcessGeneration` accept transition, conditional flushes, cancel detection and stream abort; `ReservationService` / `CreditLedger`; C9 race tests).

## D-029 · 2026-11-29 · Output Box UI details (A5.4 review, A5.5)

- **Context:** the user's review of the A5.4 output panel and the A5.5 Dashboard choice.
- **Decision (user):** streaming shows the pulsing dot only (no "Writing…" badge, HLD U2 message table kept); a blinking typing caret at the end of the streamed text while it is revealed or arriving (design p9); **no "New generation" button inside the Output Box**: the Generate form is the only place to start one; starting a generation while the Completed editor has unsaved edits asks first ("Discard unsaved changes?": Keep editing / Discard changes); Dashboard Quick Generate shows a Completed result read-only with Copy and "Open in editor" (no TipTap on the Dashboard, HLD U1); the Dashboard Quick Actions card keeps its own height.
- **Status:** built in A5.4.7 (`84adf1f`) and A5.5 (`2fa131f`).
- **Affects:** `GenerationPanel.vue`, `useUnsavedChanges.ts`, `useGenerationForm.ts`, `QuickGenerate.vue`, `Dashboard.vue`.

## D-030 · 2026-12-01 · Content History date filter and list rows

- **Context:** HLD U3 names a "Date range" filter and a row Copy action but gives no date filter details, and a list row has only a snippet while the HLD has no JSON endpoint for one item.
- **Decision (user):** the date filter offers **Any date, Today, Last 7 days, Last 30 days, This month and a Custom range** (From/To, both inclusive, local calendar days, URL `?from=YYYY-MM-DD&to=YYYY-MM-DD`); **each History row carries the item's sanitised HTML and plain text** (`content_html`, `content_text`) so row Copy is instant without a new endpoint (owner-only page, 20 rows per page).
- **Status:** built in A6 (preview); Stage D: `ContentController@index` returns these fields and validates `from`/`to` as dates.
- **Affects:** `lib/contentHistory.ts`, `components/content/*`, `types/pages/content.ts`, HLD U3 (no text change needed; implementation detail).

## D-031 · 2026-12-01 · Credit & Billing history and payment return

- **Context:** HLD U5 / U5a give no page size or date filter details for the transaction history and no timings for the payment return.
- **Decision (user):** transaction history **20 per page**; its date filter is the **same as Content History (D-030)**, with "All time" as the no-filter label.
- **Technical choices (Claude, adjustable):** the success return re-reads the payment by Inertia partial reloads (`checkout`, `balance`, `totalPurchased`, `transactions`, `credits`) every **3 s** [Starting value] while Pending, every 15 s after **3 minutes**, when the banner switches to "Still waiting for Stripe" [Starting value]; the "Generation" type filter includes `generation_cancelled` charges (D-028); buying is blocked for every account during maintenance (G-35) and for unverified emails; one `purchase_request_id` per purchase attempt, reused for a retry of the same package (B3.3).
- **Status:** built in A7 (preview, no Stripe). Stage D: `BillingController`, `POST /billing/checkout`, webhook (B3.2–B3.3).
- **Affects:** `pages/user/Billing.vue`, `components/billing/*`, `lib/billing.ts`, `types/pages/billing.ts`.

## D-032 · 2026-12-03 · Admin Dashboard chart and health tiles

- **Context:** HLD A7 names a Generation usage chart without a library, and says provider health has "one tile per configured Gemini model (MVP/v1: one active generation model)" while the design shows one tile.
- **Decision (user):** the chart is a **hand-made SVG component** (no chart dependency); health shows a tile for **every configured model**, the active one first and labelled "Active model". Contact Messages: 20 per page (design).
- **Status:** built in A8 (preview). The A11 monitoring charts can build on `components/admin/UsageChart.vue`.
- **Affects:** `components/admin/UsageChart.vue`, `components/admin/ProviderHealth.vue`, `pages/admin/*`.

## D-033 · 2026-12-03 · Admin list ordering and the templates list

- **Context:** HLD B5.1 asks for drag-and-drop ordering saved in one request; the admin design also paginates Templates, which does not combine with dragging one whole order.
- **Decision (user):** build ordering ourselves with browser drag-and-drop plus up/down buttons (keyboard and touch); no new package.
- **Implementation choice (open to review):** the admin Templates list is shown whole (no pagination), and reordering is off while a search or filter is set.
- **Affects:** A10 Templates, Categories, Tones and Credit Packages; Stage D reorder endpoints.

## D-034 · 2026-12-03 · Admin catalog pages: list or card view

- **Context:** HLD A7 and the admin design show these pages as lists only.
- **Decision (user):** Templates, Categories, Tones and Credit Packages offer **list or card view**; the admin's choice is remembered **in the browser** (`localStorage`, one per page, default list). Nothing is stored on the account.
- **Affects:** `composables/useViewMode.ts`, `components/admin/ViewToggle.vue`, `components/admin/CatalogCard.vue`, the three admin catalog pages.

## D-035 · 2026-12-03 · Admin catalog editing uses one side panel

- **Context:** HLD A3a lists the template form as a separate page (`/admin/templates/create`, `/{id}/edit`); the design edits categories and tones in dialogs and packages in a side panel.
- **Decision (user):** Templates, Categories, Tones and Credit Packages are all created and edited in a **side panel like Credit Packages**, templates in a wider one. The two template form pages are **dropped**. This changes the HLD page list (HLD text itself not edited).
- **Behaviour:** below the xl breakpoint the panel sits under the list; unsaved edits are asked about before closing, switching records or leaving.
- **Affects:** `components/admin/EditPanel.vue` and the four panels, `composables/useEditPanel.ts`, preview routes; Stage D routing (no template form routes).

## D-036 · 2026-12-03 · AI provider and model editing in a side panel

- **Context:** HLD A7a defines a Provider detail page (`/admin/providers/{id}`) with credentials, models, limits, recent attempts and Test Connection.
- **Decision (user):** providers and models are added and edited in the same **side panel** as the catalog pages (D-035). There is **no provider detail page**; Test Connection is on the provider row and Recent attempts is on the Configuration tab. HLD text not edited.
- **Affects:** `pages/admin/Providers.vue`, `components/admin/Provider*`, `ModelPanel.vue`; Stage D routes.

## D-037 · 2026-12-04 · Email settings are the sender only

- **Context:** HLD A7 gave admins the SMTP settings in Settings → Email.
- **Decision (user):** the SMTP server (host, port, username, password, encryption) is configured **only in the server `.env`** (`MAIL_*`). The Email tab has the **sender name**, **sender email address** and **Send test email**. The HLD was amended in place.
- **Behaviour:** the saved sender overrides `MAIL_FROM_*`; no SMTP secret is stored in the database or sent to the browser.
- **Affects:** `components/admin/SettingsEmail.vue`, `lib/adminSettings.ts`, `EmailSettings` type, mocks; Stage C settings and mail configuration.

## D-038 · 2026-12-05 · Performance requirements for the Stage C backend

- **Context:** the 2026-12-05 performance audit found that the generation backend (watchdog, status, SSE, cancel check, purge, `ProcessGeneration`) is not built yet; its findings are design-level, and its load figures are estimates, not measurements.
- **Decision (user):** performance is built in from the start, mainly in phases 6–7, within the existing architecture. The target is 1 GB RAM / 1 CPU. No Redis, new infrastructure or server upgrade without evidence from testing.
- **Queries (every phase):** batch where appropriate; no N+1 or lazy loading in loops; only needed columns and relationships; indexes from real filters, sorts and joins; no large datasets in memory; short transactions, locks only where needed.
- **Watchdog:** one batch query finds stale generations; `heartbeat_at` is set at claim; stays efficient as history grows; keeps credit locking and idempotent terminal states.
- **Browser polling:** every 2 s only while `queued`, stop at processing/streaming, no overlap, no duplicate streams, honour `Retry-After` on 429; the Status API returns only what is needed.
- **Cancel (D-028):** every 1 s before the first accepted chunk, then part of the chunk transaction; no lock held while waiting on Gemini. Cancel must also be detected about every 1 s when output stalls, without many extra queries.
- **SSE:** read by generation and `seq` / `Last-Event-ID` on an index; detect disconnects promptly; bound streams per user where appropriate; mind PHP processes and memory; every terminal outcome, watchdog included, sends its final event; keep the 60 s connection and replay behaviour.
- **Purge:** batched deletes without scanning all history; indexed; consider a grace period for active replays; no large delete transactions.
- **Queue:** watch release/re-poll cycles, `--max-jobs` restarts and release delay or backoff; keep the queue architecture unless measurements say otherwise.
- **Verification (backend phases):** query counts, N+1 detection, indexes, watchdog batch, stalled-stream cancel, cancel vs first chunk, many SSE connections, disconnect/reconnect, replay during purge, release behaviour and worker restarts. A low query count alone does not prove performance: also memory, CPU, PHP processes and concurrency.
- **Rules:** apply at the relevant phase without premature abstraction; never silently change timeouts, polling intervals, worker counts, queue behaviour or business rules; ask before any change that conflicts with the HLD or a decision; state limitations and propose alternatives.
- **Open, NOT decided (ask before the phase that needs it):**
    1. A 1 s cancel check while output stalls goes beyond D-028 / HLD C5.1 (check inside chunk flushes); needs an HLD amendment.
    2. Final event for `expired`: the HLD stores none (the stream closes, the page asks the status endpoint). Recommendation: keep the HLD.
    3. SSE limit per user: no number or behaviour is defined.
    4. Faster disconnect detection may mean a shorter ping than 15 s.
    5. Purge grace period: its length (the 10-minute replay window is unchanged).
    6. The 2 s release delay and `--max-jobs=200`: measure before proposing a change.
    - Also open from the audit: with many waiting generations, many would expire (estimate); limiting the queue would be a business rule.
- **Affects:** Stage C (mainly phases 6–7), Stage D browser engine, Stage E load test. HLD not edited.

## D-039 · 2026-12-07 · One privileged role: superadmin, created only by command

- **Context:** the HLD named `app:create-admin`, `app:demote-admin`, `app:suspend-admin`, `app:delete-admin` and a last-active-admin safeguard (G-21, G-23).
- **Decision (user):** the app has two roles, `superadmin` and `user`. A superadmin is created only with `app:create-superadmin`. No demote, suspend or delete command and no promote path. A superadmin cannot delete their own account from any UI. The last-active-admin guard is deleted. The HLD was updated (amendment row D-039 and the affected lines).
- **Claude's reading, to confirm:** "no UI and no command suspends, deletes or demotes a superadmin"; `app:create-superadmin` only creates (never promotes; an existing email is refused); the new superadmin is created email-verified and must enrol 2FA at first login; several superadmins are allowed; `app:reset-admin-2fa` stays as in the HLD.
- **Not changed (UI and mocks, approved earlier):** Settings Delete Account for admins (2FA code, last-admin refusal), the preview personas and shared `role` strings still say `admin`; Stage D must map them to `superadmin` and hide Delete Account for a superadmin.
- **Affects:** phase 1.5, phases 2, 5, 10-11, Stage D.

## D-040 · 2026-12-07 · 2FA is optional for the superadmin

- **Context:** HLD G-22 / A5 / C7.1 made 2FA mandatory for admins; phase 2.4 built the forced setup gate. The owner does not want it forced.
- **Decision (user):** 2FA is optional for the superadmin, who may turn it on and off in Settings (off needs the account password). While on, the challenge is required at every login (password and Google). Ordinary users still have no 2FA. `app:reset-admin-2fa` stays for lost devices.
- **Built (Sonnet 5.5):** `EnsureTwoFactorComplete` now only logs out an enrolled superadmin who did not pass the challenge; the forced-setup redirect is gone; `RestrictTwoFactorRoutes` allows `two-factor.disable` for a superadmin (403 for others, as for every 2FA route). HLD amended (row D-040 plus G-22, A2, A3, A5, A6, B1, C2, C7.1, C9, E, F, G lines), CLAUDE.md constraint changed.
- **Affects:** phase 2.5 (Google: still challenge an enrolled superadmin, nothing forced for others), phase 5 (Settings → Two-Factor gets a Turn on / Turn off), Stage D (the mock UI Two-Factor tab says "required for admins" and has no switch-off; the `/auth?mode=two-factor-setup` mode is now opened from Settings, not forced after login).

## D-041 · 2026-12-07 · Google link and unlink

- **Context:** HLD B1.2 covered linking at login only; step 2.5 left one Google account per user and a 10-minute waiting link as open choices.
- **Decision (user):** one Google account linked at a time; unlink and later connect a different one. Unlink needs the current password; a Google-only user must create a password first, saved (hashed) before the unlink in the same transaction; any failure keeps the link. After unlinking the user signs in with email and password. The user also chose: a fresh Google sign-in (`prompt=login`, same linked account, 5 minutes, as HLD B1.4) before a Google-only user unlinks; the waiting link from the login page has no time limit (ends with the session).
- **Built (Opus 5.5, step 2.5b):** `GET /settings/google/connect` (password confirmation), `GET /settings/google/reauthenticate`, `DELETE /settings/google` (6/min); the shared `/auth/google/callback` ends the signed-in round trips (`GoogleIntent`); `UnlinkGoogleAccount` locks the user row. Connect lets the Google email differ from the account email (otherwise a different Google account could never be connected).
- **Affects:** HLD (row D-041, B1.2, C1 routes, U6 Profile tab, C9); Stage D Settings Profile tab (Connect / Unlink, re-auth step for Google-only users); phase 5 reuses the re-authentication for deletion.

## D-042 · 2026-12-08 · Phase 3 scope: credits without reservations

- **Decision (user):** phase 3 builds wallets, the insert-only ledger, the signup bonus and the consistency check. `credit_reservations` and `ReservationService` move to phase 7, with the `generations` table. The signup bonus is granted in the same transaction as email verification (HLD B1.1), by one action used by the verify link (our own route replaces Fortify's), password reset and a new Google user. A superadmin made by `app:create-superadmin` gets no signup bonus.
- **Technical (Claude, 3.1):** the wallet is created by a `User` `created` model hook, so every path gets one (registration, Google, command, factories); `DatabaseSeeder` no longer disables model events. The migration gives existing users a wallet. `wallets` has a CHECK `balance >= 0 AND reserved >= 0`. Ledger references: `reference_type` (e.g. `user`, `generation`, `payment`) + `reference_id` (string, 26 chars for ULIDs); the signup bonus and the deletion forfeit use `user` + the user id, so the unique key allows one of each per user.
- **Affects:** phases 3, 7 (reservations), 9 (`creditForPurchase`), 10-11 (admin adjustment).

## D-043 · 2026-12-09 · Phase 4: landing data, contact form, SEO files

- **Decision (user):** phase 4 builds the `contact_messages` table, the landing cache, the contact form backend and the SEO files; the real `LandingController` on `/` stays in Stage D. IP hash: HMAC-SHA256 of the IP with `APP_KEY` (user choice).
- **Technical (Claude, Sonnet 5.5):** a guest and a signed-in user are stored the same way (no user id column, HLD C2). A filled honeypot, a missing or invalid `started_at`, or a form sent in under 3 seconds gets the normal success toast and stores nothing, so a bot learns nothing. The contact limiter (3 per 10 minutes per IP) answers 429 once exceeded; Stage D shows the error toast. `LandingCatalog` caches `landing:catalog` and `landing:packages` forever; model observers on `Template`, `TemplateCategory` and `CreditPackage` clear both through `DB::afterCommit` (a rolled-back change keeps the cache). Bulk query updates bypass observers. `sitemap.xml` lists `/` only until `/auth` is served for real; `robots.txt` hides the app areas.
- **Affects:** Stage D (`LandingController` reads `LandingCatalog`; the contact action posts `name`, `email`, `subject`, `message`, `website`, `started_at` to `POST /contact`); phase 7 also clears `generate:catalog` from the same observers.

## D-044 · 2026-12-09 · Phase 5: email change, password, theme, custom tones

- **Review (Opus 5.5) of the existing code:** (R1) `RevokeUserSessions` deletes session rows but keeps `remember_token`, so a remember-me browser logs back in after a reset; revoking must also rotate the remember token. (R2) the starter-kit `ProfileController::update` writes a new email directly, against B1.3; it becomes name-only. (R3) the password routes require `verified` and `settings/security` requires password confirmation, but HLD A2 lets unverified users change email and password, and a Google-only user has no password to confirm; both are opened up. (R4) a password change must revoke the other sessions (B1.3).
- **Decision (user):** (1) confirming an email change by an unverified user verifies the new email and runs the normal signup-bonus check in the same transaction (`VerifyEmailAddress`, one bonus per email, F-Q1). (2) requesting an email change needs password confirmation (3 hours); Google-only users use the Google re-authentication (D-041). (3) a confirmed email change revokes the other sessions and rotates the remember token, keeping the current session. (4) custom tone names are unique per user, case-insensitive.
- **Technical (Opus 5.5):** `email_change_requests`: one open request per user (`user_id` unique), `new_email` unique, token of 64 random characters stored as SHA-256 and compared with `hash_equals`, single use, 60-minute expiry; expired rows for the same address are deleted in the request transaction, a duplicate key is answered as "already taken". Confirming works without signing in, locks the user row, refuses a deleted or suspended account and an expired request, and re-checks that no user took the address (removes the request with "this email is now in use"). After the swap a queued notice goes to the old address; the old address's bonus hash stays. Resend 1/min and 6/hour; a new address equal to the current one is refused. Custom tones: lock the user row, count, insert (HLD B5.2, 20 max); routes find only the user's own tones (404 otherwise); `user:{id}:tones` cleared after commit; unverified users allowed (A2). A generation copies its tone when accepted (phase 7), so editing or deleting a tone never changes an accepted one. Theme `light` / `dark` / `system` on `users.theme`, also written to the `appearance` cookie. Maintenance (later phase) must keep confirming an email change open and block the other phase 5 changes.
- **Affects:** phase 5 (Sonnet 5.5 builds 5.1–5.5), phase 2 `RevokeUserSessions` and password reset, Stage D Settings tabs, the maintenance phase, phase 7 tone snapshot.
- **Built (Sonnet 5.5, 2026-12-09):** `RequestEmailChange` (also used for resend), `ConfirmEmailChange` (see the amendment below), `EmailChangeController`, `PasswordSetupController`, `AppearanceController`, `ManageCustomTones` + `UserToneCache` + `CustomToneController`; middleware `recent-identity` (password confirmation, or a fresh Google sign-in for a Google-only user) and `password-if-set`; `RevokeUserSessions` now replaces the remember token; password routes, appearance and tones are open to unverified users (only account deletion keeps `verified`); `HandleAppearance` prefers the saved theme of a signed-in user. Starting values (the HLD gives none): email-change request 5/hour, resend 1/min and 6/hour (HLD verification resend), confirm link 10/min per IP, set-a-password 3/hour. The confirm link is a plain GET: an email scanner that opens it would confirm the change, as with the Fortify verify link. Also changed: the existing test of `verified` redirects now uses `DELETE /settings/profile`, and the starter-kit tests of changing email through the profile form became tests that the form ignores the email.
- **Amendment (user, 2026-12-10): the confirm link opens a page; Confirm is a POST.** An email scanner that follows the link must not confirm the change. `GET /settings/email/confirm/{token}` only checks the link (`ConfirmEmailChange::preview`, read only: it neither changes anything nor consumes the token, and does not remove a request whose address was taken) and renders `auth/ConfirmEmailChange` with `valid`, `newEmail`, `expiresAt` or a `message`; the token is never a prop (the page posts back to its own URL), and the page is sent with `Cache-Control: no-store, private` and `Referrer-Policy: no-referrer`. `POST /settings/email/confirm/{token}` (route `email-change.apply`, CSRF protected) runs the same transaction, locking, session revocation, notice and signup-bonus logic as before and revalidates the token, the 60-minute expiry, the account status and that the address is still free; the token is single use. Both routes keep the 10/min per IP limit (one shared counter), stay open to guests and are exempt from maintenance, while new requests and the other phase 5 changes stay blocked there. HLD updated: B1.3, the C1 route table (the row listed `/settings/email/verify/{token}`; the built path is `/settings/email/confirm/{token}`), the maintenance rule and the C9 test row. A scanner that submits forms would still confirm; that is out of scope.

## D-045 · 2026-12-10 · Phase 6: free-tier Gemini only, configurable model id, no invented limits

- **Decision (user):** phase 6 uses `gemini-3.5-flash-lite` as the initial and only active model, on the Gemini API **free tier only**: no paid API usage and no automatic move to a paid model. The model id is configuration (`config('ai.gemini.default_model')`, env `GEMINI_MODEL_ID`), never repeated in the code. The database stays general (many providers and models), but no paid model is seeded or activated. RPM, TPM and RPD values are never invented: they come from the limits Google AI Studio shows for the owner's own project. Unrelated HLD decisions stay as they are. Plan approved: 6.1 tables (Sonnet 5.5), 6.2 driver and GeminiDriver, 6.3 health and cooldowns, 6.4 leases and rate windows (Opus 5.5), 6.5 checks.
- **Checked (Claude, 2026-12-10, from Google's public docs; not from the owner's project):** the model's pricing page shows no-cost input and output on the free tier, "Used to improve our products: Yes" on the free tier and "No" on paid; context caching and grounding are not offered on the free tier (neither is used). The public docs do not list free-tier RPM, TPM or RPD for this model; Google says limits vary by model, are counted per project (not per key), can change, and daily quotas reset at midnight Pacific time. Whether the owner's project may use the model is shown only in the owner's AI Studio.
- **Technical (Claude, 6.1):** `ai_provider_models` limits are nullable and have no default; null means "not set", never "unlimited". Phase 6.4 must refuse to activate or call a model whose three limits are not all set. A database-generated unique column allows at most one model active for generation (the admin action enforces exactly one). Provider credentials use the `encrypted:array` cast and are hidden from serialisation. The seeder creates one provider and one model, both off, with no key, no limits and not active. `provider_usage_windows` has no Eloquent model (composite key); it is written with the query builder in 6.4. `window` is a reserved word in MySQL 8; the query builder quotes it.
- **Privacy (owner action before production, HLD G-8, C4.1):** on the free tier, Google may use prompts and outputs to improve its products and human reviewers may read them (disconnected from the account, key and project). Everything sent to Gemini is covered: the user's topic, the template's prompt, a custom tone's sample text and the generated output. The Privacy Policy and Terms must say so and warn users not to enter confidential or personal data. HLD C4.1 also says apps offered to users in the EEA, Switzerland or the UK must use paid services; offering the app there on the free tier conflicts with that. The owner must create the API key in a project that never had billing enabled, so that no usage is ever charged; the app cannot check that.
- **Affects:** phases 6.2 to 6.4 and 7 (the scheduler refuses a model without limits), the Admin AI Providers page (Stage D: limits are typed in from AI Studio; a model without limits cannot be activated), the Privacy Policy and Terms copy (owner).

## D-046 — Phase 6.2–6.4 provider layer (2026-12-10, owner-approved values)

- `gemini-3.5-flash-lite`: `max_output_tokens` 16,384 (model limit 65,536), `thinkingLevel` MINIMAL (model default). Set in `config/ai.php` `gemini.models`; a model missing there can't be called.
- TPM pre-check keeps the HLD C4.5 formula (prompt chars ÷ 3 + maxOutputTokens), corrected from reported usage (input + output + thinking).
- API key is sent in the `x-goog-api-key` header, never in the URL. Thought parts are never streamed to users.
- `StreamSink::onWaiting()` was added; the driver polls about every 1 s so the worker can check for a cancel.
- Health: failures that arrive while a model is already cooling down are counted but don't restart or step the cooldown. A new failure cooldown within 60 min takes the next step (60/120/300/900 s). An unhealthy model gets one recovery call at a time.
- Slots: a user call needs all of RPM, TPM and RPD set; a call whose estimate exceeds TPM is refused for good. RPD resets at midnight America/Los_Angeles. Leases last 180 s.

## D-047 · 2026-12-10 · Phase 7 plan: generation engine (server only)

- **Plan (owner-approved):** 7.1 tables `generations`, `credit_reservations`, `generation_attempts`, `generation_stream_chunks`, `contents` plus config values (Sonnet 5.5). 7.2 `POST /generations` (validation, `client_request_id` idempotency, 6/min limit, one active per user → 409 `generation_active`), `ReservationService` (reserve / finalise / release; lock order user → wallet → generation → reservation), `PromptBuilder` (Opus 5.5). 7.3 `ProcessGeneration` job: oldest-first fairness, atomic claim + claim token, call marker, provider slot (`ProviderSlots`), the one call, accept transaction, chunk flushes (~250 ms / 200 chars), heartbeat, cancel detection, finalise Completed / Incomplete / Failed, attempt record (Opus 5.5). 7.4 cancel (D-028, `accept_charge`, 409 `output_started` / `already_ended`), acknowledge, status endpoint, tracking limiter 120/min, watchdog, Queue Wait Expiry, chunk purge (Opus 5.5). 7.5 SSE stream endpoint with the C6.2 replay table, 60 s rollover, pings (Opus 5.5). 7.6 checks and docs. Each step stops for approval.
- **Out of scope:** frontend wiring of the Generate page, Dashboard and tracker to the real endpoints, and the `generationTracking` / `outputOwner` props (Stage D). Content search, editing and the editor HTML sanitiser (phase 8).
- **content_html (owner):** phase 7 creates `contents` and renders Gemini's Markdown with Laravel's built-in CommonMark (`Str::markdown`, raw HTML stripped, unsafe links removed). No new dependency. Phase 8 adds the editor sanitiser on top.
- **Prompt wording (owner):** Claude drafts the platform instruction and the English / Burmese language instructions in `config/generation.php` to the HLD C4.3 rules. The owner approves them before 7.2 is finished.
- **Technical (Claude, 7.1):** `generations.active_user_id` is a plain nullable unique column as in the HLD, plus a database CHECK that ties it to the status: `(status IN ('queued','processing','streaming')) = (active_user_id IS NOT NULL)`. Code that ends a generation without clearing it, or marks one active without it, is refused by MySQL. `active_user_id = user_id` is not checked by the database (MySQL refuses a CHECK on a column that has a cascading foreign key); the reserve transaction sets it. `tone_id` has no foreign key (it points at `system_tones` or `custom_tones` by `tone_type`); the snapshot keeps the tone name. `template_id` is `nullOnDelete`. `model_id` and `max_output_tokens` are null until the worker claims the generation. Generations, reservations, stream events and contents are removed with the user row (accounts are normally tombstoned, B1.4). `contents.generation_id` and `generation_attempts.generation_id` are `nullOnDelete`; attempts are removed with their provider model. New config: `wait_release_seconds` 2, `retry_until_margin_seconds` 30, `heartbeat_seconds` 10, `stream.ping_seconds` 15, `stream.retry_ms` 2000, `stream.replay_batch` 300.
- **7.2 (Opus 5.5, 2026-12-10):** prompt wording in `config/generation.php` → `prompt` approved by the owner as written. `POST /generations` answers 202 `{generation: {id, status, created_at}}`, also for a repeated `client_request_id` (same generation, no second reservation). Rejections follow the HLD A3 `{code, message}` pattern: 409 `generation_active` (with the active generation), 402 `insufficient_credits` ("You're out of credits. Buy a pack to continue."), 423 `maintenance` (settings message; the superadmin is not blocked, G-35), 403 `account_unavailable` (suspension found under the user lock), 429 `rate_limited` (6/min per user, POST only), 422 validation. The template must be active and in an active category; a system tone active; a custom tone the user's own. The snapshot holds `template` {id, name, slug, icon, system_prompt}, `tone` {type, id, name, style_instructions or description, sample_content} and `cost`; `snapshot`, `prompt` and `claim_token` are hidden from serialisation. `ReservationService` (reserve / finalise / release) runs only inside the caller's transaction after the user → wallet lock; finalise and release change the reservation with a conditional update and return false if it was already settled. `ProcessGeneration` exists (queue `generations`, timeout 170 s, failOnTimeout, maxExceptions 1) with an empty body until 7.3. The daily consistency check now also compares `wallets.reserved` with open reservations.
- **7.3–7.6 (Opus 5.5, 2026-12-10; owner asked for the rest of phase 7 in one go):**
    - **Worker (`RunGeneration`, `ProcessGeneration`, `WorkerStreamSink`):**
        - Order of work: queued check, then Queue Wait Expiry, then fair order (oldest `queued_at`, then id), then the single active model.
        - One transaction takes the provider slot and claims the generation (`queued → processing WHERE status = queued`, a 40-character claim token). If the claim loses, the slot is rolled back.
        - The call marker is a conditional update committed before the HTTP request. One attempt row is written per call.
        - The first text is written by the accept transaction. Later flushes happen every ~250 ms or 200 characters and double as the cancel check. Before output, the status is read every 1 s; a heartbeat is written at least every 10 s.
        - Finalise locks user → wallet → generation → reservation. Completed saves the content (Markdown rendered with raw HTML stripped) and charges the credit. Incomplete and Failed release it.
        - Then health is recorded, token usage is corrected and the lease is freed.
        - The job waits by `release(2)`. `retryUntil` is the expiry plus 30 s. `failed()` expires only a generation that is still queued; anything later is left to the watchdog.
        - A model with no API key, unset limits or no capacity makes the job wait until expiry. A call too large for the TPM limit fails at once with no call.
    - **Failure codes (frontend `GenerationFailureCode`):**
        - `timeout`: no first token, or connect timeout.
        - `interrupted`: idle, total timeout or dropped connection after output started; also the watchdog on a streaming generation.
        - `malformed`: unknown finish reason, malformed event, or the stream ended with no text.
        - `empty_output`: STOP or MAX_TOKENS with no text.
        - `blocked`: refused for safety.
        - `provider_error`: HTTP errors, 429, auth; also the watchdog before output, and a call too large.
        - `expired`: Queue Wait Expiry.
    - **Endpoints:**
        - `GET /generations/{id}/status`, `GET …/stream`, `POST …/cancel {accept_charge}` and `POST …/acknowledge` are owner only (404 for others) and share the `generation-tracking` limit of 120/min.
        - Cancel follows D-028. A repeated cancel returns its recorded credit. The 409 `output_started` message is "Output has already started, so cancelling now will use the credit."; 409 `already_ended` says "This generation has already ended."
        - Acknowledge answers `{first: true}` only once, and only for an ended generation.
    - **SSE wire format:**
        - Each stored event is sent as `id: seq`, `event: type`, `data: JSON`: chunk `{text}`, done `{content_id, content_html}`, incomplete `{reason}`, error `{code, message}`, cancelled `{credit}`.
        - Sent but not stored: `queued` and `reconnect` (no id), the `: ping` comment, and `retry: 2000` at the start.
        - Replay follows the C6.2 table. After the window the final event is built from the database with id = last event id + 1.
    - **Scheduler:** `app:generation-watchdog` runs every 30 s: it fails generations with no heartbeat for 60 s, frees their lease and expires queued generations past the expiry. `app:purge-stream-events` runs every 10 minutes and deletes events of generations that ended more than 10 minutes ago, in batches.
    - **Still to do:**
        - **Stage D:** the browser EventSource client, the `generationTracking` / `outputOwner` props, admin Test Connection, and recording test attempts.
        - **Deployment:** Supervisor workers and the Nginx SSE settings (C7.6).

## D-048 · 2026-12-10 · Phase 7 review fixes (security and performance)

Owner-approved after the Phase 7 review (Opus 5.5 review; P1/P2 built by Opus 5.5, S1/S3/P3 by Sonnet 5.5).

- **P1, one live stream per generation; newest takes over:** each live SSE stream records a random owner token in the cache (`generation-stream-owner:{id}`, TTL = connection cap + 10 s). An older stream that finds a different token closes within `generation.stream.owner_check_ms` (2 s) without a frame; a missing key never closes a stream. Chosen over "refuse a second stream with 429" so a reconnect after a network drop (C6.1 attempts at 2 s / 6 s) always works. Stream opens also have their own per-user limit, `generation.rate_limits.stream` = **10/min** (JSON 429 `rate_limited`), on top of the 120/min tracking limit.
- **P2, job dispatched inside the start transaction:** when the queue is the database driver on the same DB connection, `ProcessGeneration` is inserted in the same transaction as the generation and its reservation (`beforeCommit`), so a queued generation never exists without its job (a lost job would hold up the fair queue for up to the 5-minute Queue Wait Expiry). Any other queue (sync, remote) keeps `afterCommit`. Replaces the "dispatched after commit" detail of D-047.
- **S1, no images in saved content:** `ContentRenderer` (GitHub-flavoured CommonMark, raw HTML stripped, unsafe links removed) now reduces every Markdown image to its alt text, so generated content never makes the reader's browser call an outside server.
- **S3, maintenance flag read as a boolean:** `StartGeneration` reads `maintenance.enabled` with `FILTER_VALIDATE_BOOL`, so a stored `1` / `"1"` still blocks ordinary users.
- **P3, bounded purge:** `app:purge-stream-events` only scans generations that ended between 24 h and 10 minutes ago (`LOOKBACK_HOURS = 24`); older events were removed by earlier runs.
- **Phase 8 requirement (S2):** streamed `chunk` text is raw model output; the Output Box must render it as text (or through the same sanitiser), never with `v-html`.

## D-049 · 2026-12-10 · Phase 8 plan: saved content

- **Plan (owner-approved):** 8.1 HTML cleaner, 8.2 history list and detail (`/content`, `/content/{id}`), 8.3 save edits, 8.4 TXT export, 8.5 delete, 8.6 checks. Sonnet 5.5; Opus 5.5 reviews the cleaner. Save, Export and Delete buttons stay unconnected until Stage D.
- **Dependency (owner):** `symfony/html-sanitizer` ^8.2.
- **Allow-list (owner, HLD B4.2 amended):** adds `s`, `blockquote`, `pre`, `code`, `hr` to the HLD list. Tables and H4–H6 become plain text.
- **Maintenance:** ordinary users can read but not save or delete; the superadmin can.
- **Technical (Claude, 8.1):** unknown tags are removed and their text kept; script, embed and form-control tags go with their content; `<style>` and `<title>` leave inert escaped text (Symfony ignores the drop rule for head elements). The library's 20,000-character limit is off, so the save request must limit the size and reject invalid UTF-8.
- **8.1 review (Opus, 2026-12-10):** no XSS, mutation-XSS, URL-scheme or attribute bypass found. For 8.3, before calling `clean()` the save request must: limit the size in bytes **and** the number of `<` (deeply nested input costs seconds of CPU in the HTML parser; Burmese is 3 bytes a character, so the byte limit alone can't be tight), reject invalid UTF-8, and be rate-limited. Saved HTML goes only into normal page content (`v-html` in a block element, TipTap).
- **8.2–8.6 (Sonnet 5.5, 2026-12-10; owner asked for the rest of phase 8 in one go):**
    - **Routes** (`auth` only, owner scoped, 404 for others): `GET /content`, `GET /content/{id}`, `PATCH /content/{id}` (200 `{content_html, updated_at}`, 423 maintenance, 422, 429), `DELETE /content/{id}` (204, 423), `GET /content/{id}/export/txt`.
    - **History:** 20 per page, newest first; search is `LIKE` on prompt and plain text with wildcards literal; template filter is the snapshot template id, tone filter `system:ID` / `custom:ID`; invalid filter values are ignored.
    - **Save limits (Claude, starting values in `config/content.php`; the HLD names none):** 512 KB, 20,000 `<`, 30 saves a minute. Content with no text left after cleaning is refused.
    - **Delete:** removes the content and stream events and sets the generation's `prompt` to an empty string (the column is not nullable).
    - **Fixed from phase 7:** the template snapshot now includes the category name (HLD B4.1); `content_text` is now plain text, not the model's Markdown. Rows created before this keep the old values.
    - **Open for Stage D:** the date filter counts UTC days, but D-030 says local calendar days; the browser must send its time zone.

## D-050 · 2026-12-11 · Phase 8 review fixes (performance and generated-HTML policy)

Owner-approved after the Opus review of phase 8 (built by Opus 5.5).

- **P1, Content History rows carry no full text:** list rows have the summary and a 200-character plain-text `snippet` only (built from the first 600 characters of `content_text`; the full columns are not read). Copy fetches the full text on demand from the existing owner-only `GET /content/{id}` as JSON (`{id, content_html, content_text}`, `Cache-Control: no-store, private`, `Vary: Accept`); Inertia visits to the same URL still get the detail page. Frontend: `useContentCopyLoader()` (`useHttp`, connected now because it is read-only; the preview registers a mock loader, D-014) and `copyRichTextFrom()`, which calls `navigator.clipboard.write` at once with promise-valued `ClipboardItem` entries (Safari keeps the click's permission) and falls back to copying after load. One copy at a time; loaded texts are reused per id and `updated_at` within the page view, failures retried. Replaces the 2026-12-01 decision to send the full text with every row.
- **P2, filter options from grouped JSON queries:** two `GROUP BY` queries over the snapshot id/name (and tone type) paths, most recently used name first; no content row is loaded or decoded in PHP. Deleted or unavailable templates and tones are still listed with `available: false`.
- **S1, generated HTML has its own allow-list (`GeneratedContentSanitizer`):** applied to the Markdown-rendered HTML in `RunGeneration` before the content is saved. Kept: `p, br, strong, em, del, s, code, pre, blockquote, hr, h1–h6, ul, ol[start = digits], li, table, thead, tbody, tr, th[align], td[align]` (`align` only left / center / right) and `a[href]` with http, https or mailto, forced `rel="noopener noreferrer" target="_blank"`. Removed: every other tag (text kept), every other attribute (`on*`, `style`, `class`, `id`, `title`), images, form controls; script, style, embedded and math/svg content goes with its tag. The editor's `ContentSanitizer` (D-049) is unchanged, so an edited and saved item still reduces tables and H4–H6 to text.
- **P3, search stays `LIKE '%q%'`:** acceptable at the expected scale. Possible later optimisation: a MySQL FULLTEXT index with the `ngram` parser (also works for Burmese). Not planned for any phase yet.
- **Limitation (not changed, needs a separate decision):** the TipTap editor (StarterKit, no table extension) on the detail page and the Generate page does not show tables as tables, and its Save reduces them to text (D-049). Generated tables are kept in the stored HTML, in Copy and wherever `content_html` is shown without the editor.

## D-051 · 2026-12-11 · Generate page connected early (part of Stage D, before phase 9)

- **Owner's choice:** try real generation in the browser before phase 9: connect the Generate page plus Save, TXT export and Delete, and add a setup command. Built by Opus 5.5.
- **Server:** `GET /generate` (`GenerateController`, `auth`; starting still needs `verified`). Shared props on every page: `maintenance`; for signed-in users also `credits` and `generationTracking` (HLD C6.3: active generation, unacknowledged outcomes of the last 24 h, never a prompt).
- **Browser:** `GenerationTransport` and `ContentActions` now talk to the server by default (`lib/http.ts`: JSON fetch with the CSRF cookie, 10 s timeout). EventSource can't see an HTTP status, so any drop counts as a lost connection and the status check that follows finds a 404 or sign-out. The sidebar links Generate and Content History are on.
- **Preview mocks only under `/dev/ui`:** before this they also ran on real pages in development.
- **`app:setup-provider`:** temporary way to enter the Gemini key (hidden input, stored encrypted) and the three limits (no defaults, D-045), until the admin screen exists.
- **`composer run dev`:** 4 PHP server workers (a live stream holds one), the `generations` queue and the scheduler. Local only.
- **Still to do in Stage D:** Dashboard and Quick Generate, Billing, Settings and the other pages; the UI compares the role with `admin` while the server says `superadmin` (fixed only in the Generate form).

## D-052 · 2026-12-11 · Phase 9 steps and Stripe package

- **Owner:** approved the phase 9 plan (9.1 package and tables, 9.2 checkout, 9.3 webhook, 9.4 reconciliation, 9.5 receipt email, 9.6 Billing page, 9.7 checks) and started 9.1. Opus 5.5 for 9.2–9.4, Sonnet 5.5 for the rest.
- **Package:** `stripe/stripe-php` 23.1 (listed in D-001's dependencies).
- **Reading of the HLD:** F-06 mentions an "idempotent grant path" for reconciliation; B3.3 D is followed, so only the verified webhook grants credits.
- **Deleted accounts:** a late payment grants nothing (B3.5); expiring their open sessions comes with account deletion (phases 10–11).
- **Config:** the app refuses to boot when `STRIPE_MODE` is unknown or a key is of the other mode. Empty keys are allowed; purchases are then unavailable.

## D-053 · 2026-12-11 · Checkout details (phase 9.2)

- **Answer:** `POST /billing/checkout` returns JSON `{checkout_url}`; refusals are `{code, message}`. On `purchase_ended` or `purchase_complete` the page must start the next purchase with a new id (9.6).
- **Reuse:** a repeated attempt reads its session from Stripe, so the URL isn't stored. A short cache lock per payment makes simultaneous repeats share one session. The same id with another package or Stripe mode is refused.
- **Session length:** 30 minutes plus a 2-minute margin, because Stripe refuses a session under 30 minutes when the request arrives a little late.
- **Stripe errors:** a 400/404 refusal of a new session marks the payment Failed (it has no session, so it can't be paid). Any other error leaves it Pending. Logs carry Stripe's codes, never its message.
- **USD only:** Adaptive Pricing is switched off per session. The user's email address is not sent to Stripe; they enter it on Stripe's page.
- **For 9.4:** a Pending payment can have no session id (Stripe never answered); reconciliation must handle it.
- **Tests:** `phpunit.xml` blanks the Stripe keys so tests never use those in `.env`.

## D-054 · 2026-12-11 · Webhook details (phase 9.3)

- **Route:** `POST /stripe/webhook`, outside the `web` group (no session or CSRF token); registered in `bootstrap/app.php`. 400 for a bad signature, 503 while the secret is empty, 200 for handled or ignored events.
- **Only one path adds purchased credits:** `HandleStripeEvent` → `CreditLedger::creditForPurchase()`.
- **Critical log, no credits:** session, amount or currency mismatch; unknown payment; money received for a Failed payment; deleted account. The error_logs table and alerts come in phases 10–11.
- **Suspended users** still get credits they paid for (the HLD is silent on this).
- **Local:** `stripe listen` needs `--events` with the four `checkout.session.*` events.

## D-055 · 2026-12-11 · Reconciliation details (phase 9.4)

- `payments:reconcile` runs every 10 minutes in the background. It never grants credits.
- A payment paid at Stripe without a webhook is reported (critical log) once and then left for the webhook.
- A Pending payment without a session id (Stripe never answered, so the user never got a payment page) is marked Failed without asking Stripe.
- When Stripe is unavailable the run stops and the rest waits for the next one.

## D-056 · 2026-12-11 · Billing page details (phase 9.6)

- **Date filters:** days are the visitor's own days (D-030). The browser sends its UTC offset in minutes (`?tz=390`), not a zone name as D-050 says: Chrome calls Yangon "Asia/Rangoon", which PHP may not know. Content History still uses UTC days.
- **Return from Stripe:** the page shows the payment named in the address only when it is the user's own. A cancel address whose payment is already Paid shows it as paid.
- **Shared prop:** `stripeTestMode` is now on every page (HLD B3.2 notice).

## D-057 · 2026-12-14 · Landing on `/` and the real `/auth` page (Stage D)

- **Decision (user, 2026-12-14):** connect the landing page first, then make the designed `public/Auth` the real `/auth`, in one go; the five starter pages it replaces are deleted.
- **Fortify stays the back end.** Its form posts (`/login`, `/register`, `/forgot-password`, `/reset-password`, `/two-factor-challenge`) are unchanged; its GET pages redirect to the matching `/auth` mode and keep flashed errors for one more request. The reset email links straight to `/auth?mode=reset&token=…&email=…`; an invalid or used token shows "This link has expired".
- **Intended page:** taken from `?intended=` when `/auth` opens, only a path on this site (no other host, no `//`, no backslash), and stored as Laravel's intended URL. After the admin 2FA step the same rule applies (intended, else `/admin`).
- **Modes:** signed-in visitors are sent home, except for the expired-verification mode. The 2FA mode needs a half-finished login and the Google-link mode a waiting link; otherwise login mode opens. Opening any other mode drops a half-finished 2FA login. 2FA setup comes with the admin phases.
- **Suspension** shows as the login notice with the support email (also after a Google sign-in or a suspension during a session), besides the email field error.
- **Resend verification** needs a signed-in user: Fortify's verification link already requires login, so the expired-link page is only reached signed in.
- **Contact form:** `POST /contact` answers JSON to the landing page's request; a 429 shows a friendly toast.

## D-058 · 2026-12-15 · Branded email templates

- **Decision (user, 2026-12-15):** build branded templates for the account and billing emails now; admin emails (critical alert, Settings test email) come with the admin phases.
- **Look:** Laravel's mail views are published to `resources/views/vendor/mail` and themed with the Design System tokens (primary `#4F46E5`, background `#F7F7FA`, card white with border `#E3E5EC`). No email design exists in the HLD or UI PDFs, so this is a technical choice. Emails stay light; mail apps may adjust them in dark mode.
- **Branding:** header (logo once uploaded, else site name), sign-off ("The {site} team") and footer (support email, "© {year} {site}") come from Settings → General through `App\Notifications\MailBranding`, never `config('app.name')`.
- **Emails:** verify email (`QueuedVerifyEmail`), password reset (`ResetPasswordNotification`, replaces Laravel's default; link to `/auth?mode=reset…`), confirm new email, email changed, payment receipt (table view `resources/views/mail/payment-receipt.blade.php`). The verification email does not promise the signup bonus, because an email that already received one gets none (phase 3 rule).
- **Preview:** `/dev/ui/emails` (preview-only, mock branding, nothing sent or saved).

## D-059 · 2026-12-15 · Admin foundation, account deletion and Users (10.1–10.3)

- **Decision (user, 2026-12-15):** build 10.1–10.3 in one go. Technical choices, none of which changes an HLD rule:
- **Tombstone:** `users.email` becomes nullable so a deleted account keeps no email (B1.4). Name is set to an empty string, password, 2FA and suspension fields are cleared; open suspension rows are closed with "Account deleted."
- **`user_suspensions.ended_by`** holds the admin id when an admin ended it early, and null when the end date passed (closed by `app:close-expired-suspensions`, `ended_at` = `ends_at`). A new suspension closes any open one ("Replaced by a new suspension.").
- **Audit:** `AdminAudit` stores before/after JSON with keys containing password, secret, token, api key, authorization or recovery codes replaced by `[redacted]`; `admin_id` null means a server command (`app:reset-admin-2fa`). Action names: `user.suspended`, `user.unsuspended`, `user.credits_adjusted`, `user.deleted`, `admin.two_factor_reset`.
- **Suspension and generations:** only a queued, unclaimed generation is cancelled (credit released, acknowledged); processing and streaming ones finish (B5.4).
- **Admin user actions** answer JSON: 409 with a message for a refused action (superadmin target, not suspended), 422 for field errors (amount, reason, end date). A deleted account returns 404.
- **Self-deletion:** a superadmin gets 403; during maintenance the request is refused with the maintenance message.

## D-060 · 2026-12-15 · Admin catalog (10.4)

- **Decision (user, 2026-12-15):** build 10.4 only (the `app:create-superadmin` fixes were declined for now). Technical choices:
- **Routes:** create/update per kind (`/admin/templates`, `/categories`, `/tones`, `/packages`); shared `PATCH /admin/{kind}/{id}/active`, `POST /admin/{kind}/reorder`, `DELETE /admin/{kind}/{id}`. Answers are JSON; the page reloads its props after a change.
- **Slugs** are made from the name on create (`-2`, `-3` when taken) and never change on rename, so existing links keep working.
- **"Updated by"** has no column (HLD C2); it is the admin of the latest audit entry for the item. **"Used (30 days)"** counts generations by `template_id`.
- **Audit actions:** `{template|category|tone|package}.created|updated|activated|deactivated|deleted|reordered`; a template's system prompt is in before/after (B5.1).
- **Limits:** template description 200 and prompt 20,000 characters, icon from the picker list; tone description 300, style instructions and sample 5,000; package credits 1–1,000,000, price 1 cent–$999,999.99, one highlighted package (highlighting one clears the rest).
- **Delete:** templates and system tones are removed (history keeps snapshots; generations keep their snapshot with `template_id` cleared); a category only without templates (409); packages are soft-deleted. A reorder must list exactly the current items (409 otherwise).

## D-061 · 2026-12-15 · Admin Dashboard, Messages and Transactions (10.5)

- **Decision (user, 2026-12-15):** build 10.5. Technical choices:
- **Dashboard:** user counts leave deleted accounts out; revenue counts Paid payments by `paid_at`; credits sold sums purchase ledger rows; a custom range covers at most 366 days. Days are UTC days.
- **Provider tiles:** success rate is completed / (completed + incomplete + failed) user calls in the last hour, leaving cancelled and test calls out; empty when there were none.
- **Polling:** props are closures, so the 15 s reload computes only `ops`.
- **Messages:** a New/Read change is audited as `message.status_changed`, without the message text.
- **Transactions:** user search (name or email) and dates apply to both tabs; a deleted account shows as "Deleted user (#id)" and isn't linked.

## D-062 · 2026-12-15 · Stripe idempotency key includes the purchase request id

- **Decision (user, 2026-12-15):** the Checkout Session key is `checkout:{payment_id}:{purchase_request_id}` instead of the HLD's `checkout:{payment_id}` (B3.3 A; the HLD was updated on 15 Dec 2026 with the owner's approval).
- **Why:** after the dev database was rebuilt, payment ids restarted at 1 and Stripe refused the reused keys (`IdempotencyException`, 400). The request id is already stored on the payment and never changes, so a retry still sends the same key. No migration.

## D-063 · 2026-12-15 · Reconciliation credits paid payments whose webhook never arrived

- **Decision (user, 2026-12-15):** when `payments:reconcile` reads from the Stripe API that a Pending payment's session is paid, it marks it Paid and adds the credits. This replaces the webhook-only rule (HLD G-31, B3.3 C-D), D-054's "only one path" wording and D-055's "never grants credits". With the owner's approval, every HLD place stating the old rule and `CLAUDE.md` were updated on 15 Dec 2026.
- **One shared path:** `SettlePaidPayment`, used by the webhook and the reconciliation: same session, mode, amount, currency and paid checks, same locks, Pending only, unique ledger key. A late webhook adds nothing more. The receipt email is sent once.
- **Still never credited from the browser:** the success return only reads the status.
- **Critical log:** still written when reconciliation had to add credits, because the webhook needs fixing. A paid session that doesn't match the purchase is not credited; it stays Pending with `stripe_paid_detected_at` and is reported once.
- **Waiting time:** session 30 min + 2 min margin + 5 min grace + up to 10 min until the next run, so at most about 47 minutes after the checkout started.

## D-064 · 2026-12-15 · Admin Settings and maintenance middleware (11.1)

- **Decision (user, 2026-12-15):** plan and defaults approved: logos PNG, JPG or WebP; generation cost at least 1; signup bonus at least 0 (key storage for 11.2).
- **Images:** logo PNG/JPG/WebP at least 256 px; favicon PNG/ICO at least 32 px; both up to 2 MB. **SVG is refused** (it can carry script). Files are stored on the `public` disk under `branding/` with a random name; replacing or removing an image deletes the old file after the new settings are committed. `php artisan storage:link` is needed once per machine for the images to show.
- **Limits** (mine, not in the HLD): name 100, description 300, maintenance message 300 characters; bonus and cost at most 1,000,000 (as the largest package, D-060); social links must be `https://`.
- **Audit:** `settings.{general|registration|credits|email|maintenance}_updated`, target type `settings`, shown as "Site settings"; a save that changes nothing writes no entry. A test email is not audited and its address is not stored.
- **Email:** the saved sender replaces `MAIL_FROM_*` on every outgoing message when it is sent (so queued emails follow a change); Send test email queues one email. SMTP stays in `.env` (D-037).
- **Maintenance middleware** `maintenance-readonly` (`:purchases` for checkout): refuses ordinary users, and the superadmin only for purchases. JSON requests get 423 `{code, message}`; page requests go back with the message as a toast. Applied to: start generation, checkout, save/delete content, profile update, email change request, custom tone create/update/delete. Left open: webhook, login/logout, verification, password reset and change, set password, email-change confirmation, appearance, reading and export. Account deletion keeps its own refusal inside the password dialog. The checks inside the controllers and actions stay as a second line.
- **Shared props:** `name` is the website name from Settings and `logoUrl` the logo; the favicon, `<title>` fallback and a `site-name` meta tag (used for page titles) come from Settings in the page head. A changed name shows in the browser tab title after the next full page load.

## D-065 — AI Providers admin page (phase 11.2, 2026-12-16)

- **Key:** write-only, encrypted by the `credentials` cast; the page gets only a hint (first 4 and last 4 characters). A blank key on edit keeps the stored one. Audit entries hold `has_key` / `key_replaced`, never the key.
- **Models:** a new model attaches to the first provider (priority, then id). A model id must exist in `config/ai.php` (`ai.gemini.models`), because max output tokens is developer config (G-32, D-046); otherwise the save is refused with a readable message. Model switch on/off drives health (Disabled / fresh Healthy). Only an enabled model can become the active one; exactly one is active.
- **Test Connection:** uses the active model (else the first enabled), takes a slot like any call, stores a `test` attempt (outcome completed/failed) and never changes health or user metrics. A failed test answers 200 with `ok: false`.
- **Monitoring** is computed from `generation_attempts` (user purpose, cancelled left out) and health events on request. **Deviation from HLD B5.5/C2:** the 5-minute rollup job and `provider_usage_rollups` table are not built; ranges are small (30 days) and indexed. Revisit if the page gets slow.
- **Limits (mine):** concurrency 1–20, first-token timeout 5–30 s (the numbers the UI already used), priority 1–1000, label 100 characters.
- **Audit actions:** `provider.created|updated|enabled|disabled|tested`, `model.created|updated|enabled|disabled|activated`; target types `ai_provider`, `ai_provider_model`.

## D-066 — Error reporting and critical alerts (phase 11.3, 2026-12-16)

- **Recording:** `ErrorReporter` listens to Laravel's logger, so every `Log::warning|error|critical` and `report()` is grouped in `error_logs`; Info is file-only. A row logged inside a transaction is written when the transaction ends, also after a rollback. Its own failures go to the log file only.
- **Fingerprint:** level + exception class + masked message + file:line in our code. Category comes from that file's path.
- **Redaction:** quoted text, emails, URLs, long ids/keys and numbers in messages are masked. Database, HTTP client and Stripe exceptions get a fixed message (their own can quote prompts or keys). Context keeps only an allowlist of keys with short plain values; the route is its pattern, never the address.
- **Alerts:** `AlertNotifier` emails active superadmins for Critical only, one per fingerprint per 60 minutes (`config/alerts.php`). After that a new occurrence sends one follow-up with the count; an error that stopped sends nothing. `alerts_sent` rises only when an email really went out. A failed alert email is retried 3 times and logged as Error, so it can't alert again.
- **Critical events added:** all switched-on models unhealthy; the provider answers 404 for the model (R5); mail server failure; **5** refused webhook signatures in a row without a valid one between (my number, the HLD gives none).
- **Known limit:** when the mail server itself is down, the alert about it can only arrive if it recovers within the retries (about 21 minutes); the System Errors record is always there.

## D-067 — Config models appear in the admin Models table (2026-12-16)

- Every model in `config/ai.php` (`ai.gemini.models`) without a database row shows as "Not set up" with a Set up button. The admin fills in RPM/TPM/RPD there (no defaults, D-045); saving creates the row, and only then can it be made active.
- Replaces the free-text "Add model" button, because an id outside the config was always refused (D-065).
- `max_output_tokens` is 16,384 for all four models (owner's choice). A test refuses a value like `65,536`, which PHP reads as 65.

## D-068 — Gemini calls stream through cURL (bug fix, 2026-12-16; corrects D-046)

- **Bug:** the driver used Guzzle's `read_timeout` (1 s) to wake up and check for a cancel. In the installed Guzzle that timeout **ends** the request, so any call where Gemini was silent for more than 1 s failed as `connection_failed` or `stream_read_failed` (seen by the user as "a technical problem"). `Http::fake()` tests could not show it.
- **Fix:** `CurlEventStream`, a Guzzle handler on curl_multi: a read with no data returns '' after `ai.timeouts.poll` and the connection stays open, also while waiting for the headers. First-token (per model), idle (30 s) and total (150 s) timeouts now really decide; a cancel is noticed about every second.
- **Also:** redirects are no longer followed, so the API key header can't be sent to another address.
- Tests use a real slow local server (`tests/Support/slow-gemini.php`).

## D-069 — Users choose the AI model (owner, 2026-12-16; changes HLD G-30 and "the user never sees which model was used")

- **Owner's choices:** the admin marks which models users can choose; users see the real model id and a short description; the credit cost is the same for every model; a model that can't run now is shown as unavailable.
- **Who sees what:** the active model is always offered, as the default. Others need "Users can choose this model" and a description (AI Providers, model panel). Only models that are on, have a key, all three limits and an entry in `config/ai.php` are listed. Users never see limits, usage or health details.
- **Rules:** `ModelChoices` checks the choice before any credit is reserved (cooldown, daily quota, language). If the model becomes unavailable after Generate, the request waits up to 5 minutes, then expires with no credit used; it is never moved to another model. Still one Gemini call per generation.
- **Queue:** the fair order is now per model, so a request waiting for a cooling-down model doesn't hold up the others.
- **Schema (migration `2026_12_16_000001`):** `ai_provider_models.is_user_selectable`, `user_description`; `generations.provider_model_id` (the choice; null = active model). `generations.model_id` still records the model used.
- **HLD not edited yet:** C2, C4.2, C5.1, A7 and Part E still say one active model and that users don't see it. Needs the owner's approval.

## D-070 — Every model that is on is active; a model must be chosen (owner, 2026-12-16; replaces parts of D-069 and HLD G-30)

- **No single active model.** The Active switch (`is_enabled`) is the only one: several models can be on, users can choose every one of them, and turning one off removes it from the picker until it is turned on again. The "Active" radio and the "Users can choose" switch are gone.
- **Limits are needed to turn a model on** (RPM, TPM, RPD), because a model without them can't run. The description for users is optional.
- **A choice is required.** `model_id` is required in `POST /generations` and nothing is preselected in the form.
- Unchanged: cooling down or out of daily quota stays listed but can't be chosen; models are added from `config/ai.php` (D-067).
- **Schema:** migration `2026_12_16_000002` drops `is_active_for_generation`, `active_marker` and `is_user_selectable`. A generation without a chosen model (older rows only) doesn't run and expires.
- **HLD not edited yet** (C2, C4.2, C5.1, A7, Part E).

## D-071 — Output length chosen by the user; every model has a description (owner, 2026-12-16; replaces "no length setting" in HLD G-32)

- **Owner's rules:** users choose Short, Medium or Long. What each means is fixed in code. Which templates offer Short is decided by the system: blog and e-commerce offer only Medium and Long.
- **Where:** `config/output_lengths.php`, by template slug, else category slug, else `default`. A template an admin adds later uses its category's row. No admin setting.
- **Chosen by Claude (owner can change them in the config):** all amounts; press release and job description also have no Short; templates not measured in words use items, characters or seconds; the form starts at Medium.
- **Prompt:** the length section comes after the template's instructions and replaces any total length they name; limits on a single item (e.g. 30 characters per headline) still apply. It is a target, so the result can be somewhat shorter or longer. Frozen in the generation's snapshot.
- **Model description:** users always see the real model id with a description: the admin's text, else `description` in `config/ai.php`.
- **HLD updated** for D-068 to D-071 with the owner's approval (version stays 0.8).

## D-072 — Failure messages say the real reason; every failed call is logged (owner, 2026-12-16; replaces the Failed text in HLD A6 U2)

- **Owner's rule:** say exactly why (model busy, waited too long, …) and don't use "technical problem", because users read it as a fault in our software. No message uses it now.
- **Codes:** `provider_busy` (503), `rate_limited` (429), `daily_quota`, `timeout`, `unreachable`, `provider_error` (other 5xx), `model_unavailable` (401/402/403/404), `request_rejected` (other 4xx), `too_large`, `interrupted`, `malformed`, `empty_output`, `blocked`, `stopped` (our worker died before any text). The texts are in `GenerationEvents::FAILURES` only; each says the reason, "No credit was used." and what to do.
- **Background toast:** the same reason. The status response and the shared notices have a new `failure_message`.
- **The provider's own words:** users see them only for 503. Other errors' texts are about our account (quota, billing, key), so users get our wording.
- **Logging:** every failed call writes one Warning (Error for a refused request), so it is in `laravel.log` and System Errors, with the provider's words masked. The text of a refused request (4xx) is never kept, because it could quote the prompt (G-9). Safety blocks are not logged.
- **HLD updated** (A6 U2, B2.2, C5.1, C6, C6.5) with the owner's approval.

## D-073 — Seeded template prompts no longer fix a length (owner, 2026-12-16; follows D-071)

- **Owner's rule:** the length comes only from the user's choice. Word, character, second and item counts are removed from the system prompts and descriptions in `TemplateSeeder`; a test checks this.
- **Kept:** limits for one item, not the output: Google headline 30, Meta headline 40 and description 30, product title 70 characters. The three hashtag groups also stay (`output_lengths.php` counts per group).
- **Existing databases are not changed** (owner's choice): the seeder skips a database that has categories, so the dev templates keep the old prompts until an admin edits them or the database is seeded fresh. The length section still tells the AI model to ignore a total length in a template.

## D-074 — Phase 11.5: one Settings page and optional superadmin 2FA (2026-12-16)

- **Owner's choices:** connect the whole Settings page (all tabs at `/settings?tab=<name>`, replacing D-020's preview-only scheme) and the user Dashboard. The starter settings pages are removed.
- **2FA (technical):** managed only through `/settings/two-factor/*`; Fortify's own management routes answer 403 and only the challenge stays open. A new secret waits encrypted in the session for 15 minutes and replaces nothing until a code from it is confirmed. A new device keeps the recovery codes; a used recovery code is removed, not replaced. Each change is in the Admin Activity Log.
- **Deletion and password (technical):** the typed DELETE is checked on the server; a Google-only user is deleted in the Google callback after `prompt=login`. Password change is read-only during maintenance (HLD A2).
- **Dashboard (technical):** "this month" is the UTC calendar month; "Total Generations" counts Completed only.
- **Open:** HLD A2 lets unverified users delete their account; the route still requires `verified` (D-044).

## D-075 — The seeder sets up all models in config, switched on (owner, 2026-12-16; replaces the seeder part of D-045)

- **Owner's rule:** after a seeder run, every model in `config('ai.gemini.models')` is ready in the UI and usable, with its limits (`RPM`, `TPM`, `RPD`, `max_concurrency`, `languages`) taken from config.
- **Key:** `GEMINI_API_KEY` from `.env` is stored encrypted by the seeder. Without it the models are on but not offered until the admin adds a key.
- **Re-runs (technical):** adds missing models and finishes ones with no limits; never overwrites limits, switches or a saved key.

## D-076 — The mock-data UI preview is removed; the guards stay (owner, 2026-12-17; ends the preview part of D-010/D-012)

- **Removed:** `app/Dev`, `routes/dev.php`, `resources/js/dev`, `resources/js/pages/dev`, their tests, the email preview, and the hooks that loaded mocks. Test-only `register…` hooks for generation and verification remain.
- **Kept:** `.preview-only-paths`, `verify-build.mjs`, `app:verify-production` (incl. `PREVIEW_UI_ENABLED` false), the arch test, the lint rule and the `production-artifact` CI job.

## D-077 — No test-mode wording in the app or emails (owner, 2026-12-17; replaces the test-mode notice in HLD B3.2)

- Removed: the "Demo payments" note on Billing and landing Pricing, the admin "Stripe Test Mode" chip, and the test line in the receipt email, with the props that fed them.
- Unchanged: Stripe still runs in the mode set by `STRIPE_MODE`; no money moves in Test Mode. The HLD text is not edited.

## D-078 — Stage E C9 gap tests; two race bugs fixed (owner, 2026-12-17)

- **Tests added (gaps 1–7 of the C9 check):** real multi-process race tests in `tests/Concurrency` (truncating, needs `pcntl`; helper `tests/Support/Concurrently.php`), killed-worker tests, deletion during a run, 100 releases and worker survival, an admin privacy scan over every admin GET route and the logs, an access matrix over every route, the full one-bonus-per-email story, and small items (superadmin purchase, refused Stripe expiry, verification link in maintenance, hidden-tab typing).
- **Bug 1 fixed:** `GenerationEvents::append` read the last `seq` with a plain read, which in a REPEATABLE READ transaction could predate a chunk committed while waiting for the generation lock; a confirmed cancel could then fail on a duplicate key. Now a locking read. The repeated-cancel reservation read uses a locking read too.
- **Bug 2 fixed:** two deliveries of one job at once could deadlock (model row held while the winner inserted its attempt). The claim transaction now locks the generation row before taking the model slot.
- Still open from C9 (needs approval or the owner): Playwright E2E and browser matrix, Vue component tests, load test, real Safari check.

## D-079 — Unverified users may delete their account; unused files removed (owner, 2026-12-17; closes the open item under D-044)

- `DELETE /settings/profile` no longer needs `verified` (HLD A2); the Delete Account tab is enabled for unverified users. The same password / Google re-auth and DELETE confirmation apply. Only generating and buying still need a verified email.
- Removed: the unused starter page `resources/js/pages/Dashboard.vue` and the unused `password-if-set` middleware (`RequirePasswordIfSet`).
