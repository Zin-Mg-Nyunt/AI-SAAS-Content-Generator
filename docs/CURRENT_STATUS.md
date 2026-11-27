# Current Status

_Last updated: 2026-11-26_

**Branch:** `master` · **Last commit:** `b6e6f5b` (A1.7) · **Uncommitted:** A5.2.

**Execution order:** UI-first (D-010). **Current stage:** A — UI with mock data. **Current UI phase:** A5 Generate workspace (approved 2026-11-26: A5.1 page + template browser, A5.2 workspace form, A5.3 generation engine (Opus 5.5), A5.4 output panel + TipTap, A5.5 dashboard Quick Generate on the engine, A5.6 checks + review). A4 approved. **A5.1–A5.2 done**; A5.3 (Opus 5.5) next after the user confirms.

## Stage overview (approved 2026-11-25, D-010)

| Stage | Scope                                                                             | Status          |
| ----- | --------------------------------------------------------------------------------- | --------------- |
| A     | All UI from the HLD, built with mock data, previewed under local-only `/dev/ui/*` | **In progress** |
| B     | Full browser review (desktop/tablet/mobile, light/dark) + UI completion report    | Not started     |
| C     | Backend and database, following the original phases (backend parts only)          | Not started     |
| D     | Replace mock props with real controllers/APIs; same pages, same prop contracts    | Not started     |
| E     | Testing and hardening (original Phase 12 + HLD C9)                                | Not started     |

No backend work starts before the user approves the completed UI (end of Stage B). Nothing is ever deployed by Claude; server, domain, DNS and deployment are the user's decisions (D-017).

## Stage A — UI phases

Mock data: dev-only mock classes pass typed Inertia props through local-only `/dev/ui/*` routes; mutations and generation use frontend mock composables, never fake endpoints (D-010).

| #   | UI phase                               | Original phase · HLD   | Build        | Browser review                                                                                            | Approval            |
| --- | -------------------------------------- | ---------------------- | ------------ | --------------------------------------------------------------------------------------------------------- | ------------------- |
| —   | Shells + shared components             | 0 (steps 0.1–0.4)      | **Done**     | User-reviewable at `/dev/ui`                                                                              | Committed           |
| A0  | Mock foundation                        | 0 · C2                 | **Done**     | Reviewed by user                                                                                          | Approved 2026-11-26 |
| A1  | Landing page                           | 4 · A4                 | **Built**    | Reviewed by user                                                                                          | Approved 2026-11-26 |
| A2  | Auth page `/auth`                      | 2 · A5                 | **Built**    | Claude checked in Chrome 2026-11-26 (desktop, tablet frame, phone frames; light, dark); awaiting the user | Pending             |
| A3  | User dashboard + banners               | 5 · A6 U1              | **Approved** | User approved 2026-11-26                                                                                  | Approved            |
| A4  | Settings + My Tones                    | 5 · A6 U4, U6          | **Approved** | User approved 2026-11-26                                                                                  | Approved            |
| A5  | Generate workspace                     | 8 · A6 U2, C6 (client) | In progress  | —                                                                                                         | —                   |
| A6  | Content History + editor               | 8 · A6 U3, B4          | Not started  | —                                                                                                         | —                   |
| A7  | Billing                                | 9 · A6 U5              | Not started  | —                                                                                                         | —                   |
| A8  | Admin dashboard + messages             | 10 · A7                | Not started  | —                                                                                                         | —                   |
| A9  | Admin users + user detail              | 10 · A7, B5.3–B5.4     | Not started  | —                                                                                                         | —                   |
| A10 | Admin templates, tones, packages       | 10 · B5.1–B5.2, A7     | Not started  | —                                                                                                         | —                   |
| A11 | Admin transactions, AI providers, logs | 11 · A7, B5.5, C7.5    | Not started  | —                                                                                                         | —                   |
| A12 | Admin settings + maintenance           | 11 · A7, B5.7          | Not started  | —                                                                                                         | —                   |

## Deferred backend work (Stage C, original phase order)

| Original phase | Backend scope deferred                                                                                        |
| -------------- | ------------------------------------------------------------------------------------------------------------- |
| 0 (0.5–0.6)    | `config/ai.php`, `config/generation.php`, queue `retry_after`, config smoke test                              |
| 1              | Users role/status, settings repo, catalog tables, seeders, admin Artisan commands                             |
| 2              | Fortify `/auth` wiring, Socialite Google, login events, admin 2FA enforcement, registration toggle            |
| 3 ⚠️           | Wallets, ledger, reservations, lock order, signup bonus + email hash                                          |
| 4              | Landing data (cache), contact form storage + spam protection, SEO files                                       |
| 5              | Email change, password/set-password, theme on `users.theme`, custom tone CRUD + 20 limit                      |
| 6 ⚠️           | AI provider driver, Gemini, health, cooldowns, rate windows, leases                                           |
| 7 ⚠️           | Generation engine, claim/call marker, watchdog, status + SSE endpoints                                        |
| 8              | Content save/search/edit, HTML sanitiser, TXT export endpoint                                                 |
| 9 ⚠️           | Stripe checkout, webhook, reconciliation, receipts                                                            |
| 10–11          | Admin queries, audit log, suspension, adjustments, provider config, error log + alerts, maintenance, deletion |

⚠️ = Opus 5.5 designs the logic. The original 13-phase plan (approved 2026-11-25) is unchanged; Stage A/C split its UI and backend halves.

## Phase 0 steps

| Step | Scope                                                                    | Status               |
| ---- | ------------------------------------------------------------------------ | -------------------- |
| 0.1  | MySQL in `.env.example` + `phpunit.xml`                                  | **Done** (`0c38ff6`) |
| 0.2  | Design tokens in `app.css` (light/dark), fonts, theme before first paint | **Done** (`613d792`) |
| 0.3  | Public/User/Admin layouts (sidebar 248 / 68 / sheet, top bar 60)         | **Done** (`096333f`) |
| 0.4  | Shared components, toasts, `/dev/ui` preview, separate test DB           | **Done** (`1d544c0`) |
| 0.5  | `config/ai.php`, `config/generation.php` with HLD Part E starting values | Deferred to Stage C  |
| 0.6  | Config smoke test, Pint, `npm run build`                                 | Deferred to Stage C  |

## Latest verification

- A5.2: `composer ci:check` passes (135 Pest, 88 Vitest, PHPStan 0); build scan clean. Chrome: workspace form matches design p6 (template header + prompt/counter, tone, language, Generate · 1 credit, empty output "Your content will appear here"); empty submit shows "Choose a template." and "Enter a prompt or topic."; choosing a template clears its error; valid Generate → "not connected" toast; block reasons: user in maintenance (p15), admin in maintenance none (G-35), queued, unverified. Dashboard Quick Generate reasons unchanged after moving to the shared composable. Phone 320 px: no overflow; "Change" short label keeps the template name readable.

- A5.1: `composer ci:check` passes (135 Pest, 88 Vitest, PHPStan 0); build scan clean. Chrome: desktop two panes (pane scrolls on its own; `?template=` preselects; search and empty result); phone: "Choose template" field, `?browse=templates` opens the sheet, choosing closes it and selects; tablet 740 px shows the selected-template header. Console clean.

- A4.5: `composer ci:check` passes (128 Pest, 84 Vitest, PHPStan 0); build scan clean. Measured 10 phone frames (My Tones default/limit/empty at 320–390 px; every Settings tab and state at 320 px): no element wider than the screen outside scroll containers. Visual check dark (phone) and light (phone + 740 px tablet); Create tone and Delete account dialogs fit a 390 px phone (358 px wide, buttons stacked). No bugs found. Theme setting restored.

- A4.4: `composer ci:check` passes (128 Pest, 84 Vitest, PHPStan 0); build scan clean. Chrome (desktop, dark): Two-Factor tab (badge, Regenerate with invalid `000000` then 8 new codes and "8 of 8 unused", Set up a new device with QR/key and new-device code, focus moves into the code boxes); Delete Account tab and dialogs for password user (button enabled only on exact DELETE; password `wrong` error), Google-only (Continue with Google), admin (password + 2FA code), last active admin (refusal). Console clean. Notes: a text edit to `SettingsCard` silently failed (formatter-wrapped markup) and was first misread as a stale dev server; after changing a page's imported props type, Vue's dev compiler kept the old prop list until the type files and the page were touched.

- A4.3: `composer ci:check` passes (123 Pest, 80 Vitest, PHPStan 0); build scan clean. Chrome (desktop, dark): Profile, Email (pending notice with Resend/Cancel), Password (wrong current password error; Google-only "Set a password"), Appearance (Light applied at once; user's theme restored afterwards); tab switching updates `?tab=` without a reload and Back returns to the previous tab; admins see Two-Factor. Fixed (Sonnet 5.5, user's choice): hydration mismatch from a Badge (`div`) inside a `p`; email addresses breaking mid-word (`wrap-anywhere`); sidebar Settings link now `/settings` (HLD path). User request: active tab centred in the phone tab row (checked at 390/320 px: on load and on change, page never scrolls).

- A4.2: `composer ci:check` passes (113 Pest, 74 Vitest, PHPStan 0); build scan clean. Chrome (desktop, dark): Create with a 25-character sample shows the 50-character error and red counter (design p25); valid create adds the tone (4 / 20) with a toast; Edit dialog prefilled with "Changes apply to future generations only" (p26); Delete confirmation (p27) removes it (3 / 20). Console clean apart from a browser extension.

- A4.1: `composer ci:check` passes (113 Pest, 70 Vitest, PHPStan 0); build scan clean. Chrome: My Tones default (table on desktop, cards below md), empty and 20/20 limit states at desktop, 390 px and 740 px; nothing overflows; console clean. Dev-only issue found: the Vite dev server served a stale `app.css` to the browser (new `md:` classes missing) while the production build was correct; `touch resources/css/app.css` refreshed it without restarting the user's server.

- A3.4: `composer ci:check` passes (108 Pest, 67 Vitest, PHPStan 0); build scan clean. Chrome frames: all dashboard states at 390 px, 320 px and 740 px, dark and light (theme setting restored afterwards). **Fixed (Opus 5.5):** top-bar credits chip wrapped on phones (now one line; number only below 400 px, "credits" kept for screen readers; singular "1 credit"); Quick Generate heading wrapped; Quick Generate card and its fields overflowed at 320 px (grid items now `grid-cols-1` / `min-w-0`; combobox input `w-0 flex-1`); link reads "Full workspace" below 640 px (aria-label "Open full workspace").

- A3.3: `composer ci:check` passes (108 Pest, 67 Vitest, PHPStan 0); build scan clean. Chrome (desktop, dark): template search ("insta" → Instagram Caption), tone groups (System / My tones), Burmese toggle, empty-prompt error, Generate → "This action is not connected yet." Block reasons checked in every state: unverified, out of credits, running, maintenance (user); admin in maintenance can generate (G-35). Console clean.

- A3.2: `composer ci:check` passes (108 Pest, 56 Vitest, PHPStan 0); build scan clean. Chrome (desktop, dark): stat cards, quick actions, recent content (relative times), empty state, bonus-unavailable card and toasts; console clean (no hydration warnings). Fixed in the mock: the top-bar credits chip now matches each state's Available Credits.

- A3.1: `composer ci:check` passes (100 Pest, 52 Vitest, PHPStan 0); build scan clean (15 pages). Chrome: dashboard and landing consoles clean after two hydration fixes (Opus 5.5): dashboard greeting renders "Welcome back" on the server and the time-of-day greeting after mount; `ThemeToggle` renders both icons and picks with `dark:` classes (fixed label "Toggle dark mode"; pre-existing since step 0.3).

- A2.5: `composer ci:check` passes (92 Pest, 50 Vitest, PHPStan 0); build scan clean. Chrome review against the dev server: all auth states at 390 px (phone frames) and 740 px (tablet frame), light and dark, including maintenance + register. **Found and fixed:** the 2FA code row overflowed at 390 px (gap now 6 px on phones, still 44 px boxes); the preview toolbar now starts collapsed below 640 px. The remaining 1 px difference in the phone frame is desktop-scrollbar rounding, not layout. The review changed the site's saved theme in the user's Chrome; it was removed afterwards (back to follow-system).

- A2.4: `composer ci:check` passes with the dev server running (92 Pest, 50 Vitest, PHPStan 0); build scan clean; no mock 2FA codes in the production build. Chrome against the dev server: setup step 1 (badge, step, QR, key, OTP, Verify disabled until 6 digits), the invalid code error (after a fix), step 2 codes / Copy / Download TXT / Finish enabled only after the checkbox, challenge invalid-code message, recovery-code switch; no console errors. Incident: Claude's second Vite on port 5199 deleted the user's `public/hot` on exit; restored immediately (see HANDOFF lesson).

- A2.3: `composer ci:check` passes with the dev server running (92 Pest, 46 Vitest, PHPStan 0); build scan clean; no mock text in the production build. **Chrome against the dev server** (desktop, light): forgot → "Check your inbox" naming the email; reset form; "This link has expired" with Send a new link; verification resend shows a toast and a 60 s cooldown; Google link with the mock wrong password shows the field error and a toast; the server-flashed "Password updated" toast appears on load; no console errors. Not checked: phone width, dark mode.

- A2.2: `composer ci:check` passes **with the Vite dev server running** (92 Pest, 41 Vitest, PHPStan 0); build scan clean; no mock auth text in the production build. **Chrome check against the dev server** (desktop, light): the toolbar appears; login empty submit shows both field errors; the mock "wrong" password shows the credentials banner and clears the password; the suspended banner has the support email link; register server errors sit under the right fields; the Terms link opens the dialog without ticking the checkbox; the registration-closed card works; a successful mock registration shows its toast; Google shows the preview toast; no console errors. Not checked: phone width (browser window could not resize) and dark mode.
- Fixed: the A1.7 landing SEO test depended on whether the Vite dev server ran (dev SSR replaces the Blade head fallback); it now disables SSR in that test (Opus 5.5).

- A2.1: 92 Pest (18 new auth preview tests), 36 Vitest, PHPStan 0, build scan clean (14 pages). Chrome (desktop): split frame matches the design; the Register tab switches without a server call, updates `?mode=register` and keeps `intended`; Back returns to login. The phone check was not possible (the browser window would not resize); deferred to A2.5.

- A1.7: `composer ci:check` passes (74 Pest, 32 Vitest, PHPStan 0); build scan clean. **Checked in Chrome by Claude** (production build, guest persona) at 1280 / 820 / 420 px, dark and light: all 9 sections, active-section highlight, contact validation (all 4 errors, focus moved to Name), the Terms dialog via the footer (hash `#terms` set and cleared on Escape), and SEO tags not duplicated after hydration (one description, one og:title). Four issues were found and fixed, then re-checked: the pricing badge wrapped and misaligned the cards (wider cards, nowrap badge); missing space in the About value points; a visible scrollbar on the phone chip row; the tablet hero was 1 column instead of 2 (HLD A4.4), and the hero buttons then needed to wrap. Not checked by Claude: success toasts of the mock actions (needs the Vite dev server), maintenance and signed-in personas, `#privacy` direct load.

- A1.6: `composer ci:check` passes (72 Pest, 32 Vitest, PHPStan 0); build scan clean; the production build contains the legal text but none of the mock action text. `markdown-it` installed (approved in D-004) for the Terms/Privacy Markdown files (HLD A4.3). Not yet checked in a browser.

- A1.5: `composer ci:check` passes (72 Pest, 27 Vitest, PHPStan 0); build scan clean; the mock verification text is absent from the production build. Not yet checked in a browser.

- A1.4: `composer ci:check` passes (72 Pest, 17 Vitest, PHPStan 0); build scan clean; all 20 mock template icon names exist in `lib/templateIcons.ts`. Not yet checked in a browser.

- A1.3: `composer ci:check` passes (72 Pest, 12 Vitest, PHPStan 0, format, lint, types); production build scan clean. Not yet checked in a browser.

- A1.S (2026-11-26): `composer ci:check` passes (format, lint, types, 12 Vitest, Pint, PHPStan 0 errors, 72 Pest incl. the 4 env-gate combinations and 5 `app:verify-production` tests). The production build has 13 real pages, 0 preview modules and 0 sentinels. A **local simulation** of the new `production-artifact` CI job on a copy passed (build without preview paths, scan clean, 9/9 production checks, 0 preview routes with the flag on); an accidental `@/dev` import broke the artifact build as intended. The GitHub run is **not yet confirmed** (needs a push).

- A1.2: 69 Pest, 12 Vitest (new: landing link rules, nav resolver keeps query strings), types, check, PHPStan, build pass. **Not yet checked in a browser.**

- A1.1: 69 Pest tests (7 new landing preview tests, including one that no `system_prompt` reaches the landing page), 5 Vitest, types, check, PHPStan 0 errors.

- A0.6/A0.7: `composer ci:check` passes locally (format, lint, types, 5 Vitest, Pint, PHPStan 0 errors, 62 Pest). GitHub Actions now has a MySQL 8.4 service and triggers on `master`/`main` and pull requests; **not yet confirmed on GitHub** (needs a push).

- A0.5: 62 PHP tests and 5 Vitest tests (`npm run test:js`, Vitest 5 bundled with Vite+, no new dependency) pass; build, types, check and PHPStan pass. Not yet checked in a browser.

- A0.4: 60 tests pass. The lint rule is **proven** to reject `@/dev/*` and `tests/` imports from production files. The production build contains no toolbar code; the 3 `pages/dev` pages are still bundled (expected until Stage E) and carry the sentinel. Types, check and PHPStan pass. **Not yet checked in a browser.**

- A0.3: all mock methods run; history balance ends at 38 = wallet balance; exactly 1 active model; admin mock data contains no `prompt`, `title`, `content_html` or `content_text` (G-9). PHPStan on `app/Dev`: 0 errors. 58 tests pass.

- A0.2: 58 tests pass (gate, route inventory, `/dev/ui/*` 404, persona, arch). Both arch rules were **proven to fail** on a temporary leak class; the first version (`->ignoring('App\Dev')`) silently passed and was replaced with `toOnlyBeUsedIn`. Build, types and `npm run check` pass.

- `php artisan test --compact` on `AI_Content_Generator_test`: **43 passed**; dev database untouched (D-009), 2026-11-25.
- `npm run build`, `npm run types:check`, `npm run check`: all pass after step 0.4.

## Pre-production gate and deployment (record, not active yet)

- **Test Before Pre-Production** (D-016) is the final step of Stage E: re-run every mock/preview exclusion check, the four environment-gate cases and production `.env` checks, then write the required structured report. Server-side `.env` verification stays **pending** until the user provides a production server.
- **Deployment** is the user's decision and action only (D-017).

## Known issues / blockers

- Fixed 2026-11-26: the Vite dev server crash loop (SSR warm-up called `document`); see HANDOFF "Useful facts".

- `APP_NAME` in `.env` is `AI-Content-Generator`; the shell shows it until changed to `Wordcraft` or until settings-driven naming (Stage D).
