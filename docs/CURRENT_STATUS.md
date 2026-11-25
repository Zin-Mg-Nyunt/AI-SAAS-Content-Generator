# Current Status

_Last updated: 2026-11-25_

**Branch:** `master` · **Last commit:** `096333f feat(ui): build user, admin and public app shells` · **Uncommitted:** step 0.4 + separate test database (D-009).

**Active phase:** Phase 0 — Foundation & design system · **Active step:** 0.5 (config files) — awaiting proposal and approval.

## Phase plan (approved 2026-11-25)

Every phase ends with passing tests, Pint, and user review. Every step inside a phase is confirmed by the user before implementation. ⚠️ = Opus 5.5 designs the logic.

| #   | Phase                                                                                                                                                 | HLD sections             | Status                |
| --- | ----------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------ | --------------------- |
| 0   | Foundation & design system: MySQL, Wordcraft tokens, fonts, Public/User/Admin layouts, shared UI components, `config/ai.php`, `config/generation.php` | C1, Design System PDF    | **In progress (0.5)** |
| 1   | Core data & settings: users role/status, settings repo, catalog tables, seeders, admin Artisan commands                                               | C2, A8, B5.4             | Not started           |
| 2   | Authentication: `/auth` modes, Fortify, Google (Socialite), login events, admin 2FA, registration toggle                                              | A5, B1.1–B1.2, C7.1      | Not started           |
| 3   | ⚠️ Credits core: wallets, ledger, reservations, lock order, signup bonus + email hash                                                                 | B3.1, C3, B1.1           | Not started           |
| 4   | Public landing page: 9 sections, contact form, legal modals, SEO                                                                                      | A4, B5.6                 | Not started           |
| 5   | User area: dashboard shell, verification banner, My Tones, `/settings` tabs                                                                           | A6 (U1, U4, U6), B1.3    | Not started           |
| 6   | ⚠️ AI provider layer: driver interface, GeminiDriver, health, cooldowns, rate windows, leases                                                         | C4, B5.5                 | Not started           |
| 7   | ⚠️ Generation engine: StartGeneration, ProcessGeneration, claim/call marker, watchdog, status + SSE endpoints                                         | B2, C5, C5.1, C6         | Not started           |
| 8   | Generate UI & Content History: `useGeneration()`, TipTap, sanitiser, history, TXT export                                                              | A6 (U2, U3), B4, C8      | Not started           |
| 9   | ⚠️ Billing & Stripe: billing page, checkout idempotency, webhook, reconciliation                                                                      | A6 (U5), B3.2–B3.5, C7.7 | Not started           |
| 10  | Admin part 1: dashboard, contact messages, users, templates, tones, packages                                                                          | A7, B5.1–B5.4            | Not started           |
| 11  | Admin part 2 & ops: transactions, AI providers, activity/error logs, settings, maintenance, account deletion                                          | A7, B1.4, B5.7, C7.5     | Not started           |
| 12  | Hardening: admin privacy scan, CSP, full test sweep, responsive/a11y check                                                                            | C9, C7.4, D              | Not started           |

## Phase 0 steps

| Step | Scope                                                                    | Status                                       |
| ---- | ------------------------------------------------------------------------ | -------------------------------------------- |
| 0.1  | MySQL in `.env.example` + `phpunit.xml`                                  | **Done** (verified 2026-11-25)               |
| 0.2  | Design tokens in `app.css` (light/dark), fonts, theme before first paint | **Done** (build + 42 tests pass, 2026-11-25) |
| 0.3  | Public/User/Admin layouts (sidebar 248 / 68 / sheet, top bar 60)         | Not started                                  |
| 0.4  | Shared components: StatusBadge, StatCard, EmptyState, PageHeader, toasts | Not started                                  |
| 0.5  | `config/ai.php`, `config/generation.php` with HLD Part E starting values | Not started                                  |
| 0.6  | Config smoke test, Pint, `npm run build`                                 | Not started                                  |

## Latest verification

- `php artisan test --compact` on MySQL: **42 passed** (starter-kit tests), 2026-11-25.
- `php artisan migrate:status`: all 4 starter migrations ran; `database.default` = `mysql`.
- `npm run build`, `npm run types:check`, `npm run check`: all pass after step 0.4 (HLD is excluded from the formatter).

## Known issues / blockers

- `APP_NAME` in `.env` is `AI-Content-Generator`; the shell shows this name until it is changed to `Wordcraft` (user edits `.env`) or until the settings-driven site name arrives in Phase 1.
