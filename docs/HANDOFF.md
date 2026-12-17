# Handoff

_Last updated: 2026-12-11_

## Where work stopped

**The owner approved the UI on 2026-12-04 (Stages A and B closed, last commit `60c5c53`).** **Stage C phase 0 (0.5–0.6) done 2026-12-04 (uncommitted).** Next: phase 1 (1.1–1.6; 1.5 with Opus 5.5) after approval. Left for later phases: model ids, thinking settings and driver class (phase 6), platform instruction and token budgets (phase 7), other rate limits and retention periods (their phases). Open UI choices are listed in `docs/UI_COMPLETION_REPORT.md`.

**2026-12-05 Stage C phase 1, steps 1.1 to 1.4 (Sonnet 5.5, uncommitted).** Users account columns and enums, `settings` + `SettingsRepository`, catalog tables, models, factories and seeders; lazy loading throws outside production (D-038). Tests 223 passed. Dev database NOT migrated: run `php artisan migrate`, then `php artisan db:seed`. Rollback (`down()`) not run.

- 1.1–1.4 committed (`2f9def8`). Owner still to review the seeded template and tone wording; dev database migrate/seed status not confirmed.
- **2026-12-07 Step 1.5 final (D-039, uncommitted):** one privileged role, `superadmin` (`UserRole::SuperAdmin`, `User::isSuperAdmin()`, factory `superAdmin()`), created only by `app:create-superadmin` (create only; refuses an existing email; email verified; 2FA at first login). No demote/suspend/delete command; `LastActiveAdminGuard` deleted; superadmin cannot delete their own account from any UI. HLD updated (amendment row D-039 plus G-21, G-23, A2, A5 note, B1.4, B5.4, C9, E, F, G, Part H lines).
- **Still to do for D-039 (needs the owner's approval):** the approved preview UI still shows the old rules: Settings Delete Account for admins (2FA code, last-admin refusal, `isLastActiveAdmin` prop in `MockSettingsPage`), persona and role strings `admin` in mocks and shared props, `app:reset-admin-2fa` wording. Stage D maps `superadmin` to the admin UI and hides Delete Account for a superadmin. The HLD amendment row, G-21 and G-23 should be re-read by the owner; Claude's reading of "no command suspends or deletes a superadmin" is in D-039.
- 1.6 (checks) done 2026-12-07; phase 1 complete. Open: the 9 PHPStan errors (`SettingsRepository`, `TemplateCategoryFactory`, `TemplateFactory`, `MockBillingPage`, `MockContentHistory`); the owner's review of the seeded template and tone wording. Next: phase 2.
- **2026-12-07 Phase 2 plan (approved):** 2.1 tables/models/Socialite (**built, uncommitted**); 2.2 registration and login rules (registration closed in maintenance or when disabled, password rules incl. `uncompromised()`, suspended refused after the password check, throttles login 5/min email+IP, register 3/h IP, forgot 3/h email, remember-me ignored for superadmin, redirect `/dashboard` or `/admin`, `login_events` for login, failed, logout); 2.3 middleware not-suspended, verified, superadmin role; 2.6 verification link 60 min, expired mode, resend 1/min and 6/h, password reset verifies email and revokes sessions; **2.4 superadmin 2FA + `app:reset-admin-2fa` (log line now, Admin Activity Log in phases 10-11) and 2.5 Google (Opus 5.5) not approved to build yet**; 2.7 checks. `maintenance-readonly` middleware belongs to phases 10-11. Signup bonus and wallet at verification belong to phase 3 (phase 2 only marks the email verified). Fortify views stay the starter-kit pages until Stage D.
- **2026-12-07 2.2 + 2.3 + 2.6 built (uncommitted).** Choices to confirm: registration refused with **403** (not a field error) and the register limit counts every POST (429); the **terms** checkbox is enforced on the server; production password rule changed from the starter's min 12 + symbols to HLD min 8 + `uncompromised()` (not in local/test, to avoid network calls); the **dashboard route no longer requires `verified`** (HLD B1.1: unverified users see the banner; generate and checkout will add `verified`); a suspended login is refused without a `failed` event; the superadmin redirect `/admin` and the expired-link redirect `/auth?mode=verification-expired` point to pages that exist only in Stage D; no check rejects an incoming remember cookie for a superadmin (none is ever issued; no promote path); the link-click route keeps Fortify's default 6/min limit, only resend uses 1/min + 6/h; Fortify's two-factor routes are still enabled for ordinary users (2.4 restricts them to the superadmin); phase 3 must add a `Verified` listener for the signup bonus and create the wallet.
- **2026-12-07 2.4 built (uncommitted), design approved by the owner.** Notes: for an authenticated enrolled superadmin without the session flag the middleware logs out (Google in 2.5 must NOT call `Auth::login` for a superadmin: store `login.id` / `login.remember` in the session and redirect to `two-factor.login`, as Fortify's `RedirectIfTwoFactorAuthenticatable` does, and set request attribute `login_method` = `google` for the login event); Fortify's `recovery-codes` GET still shows the codes after setup (the HLD says shown once; kept); the "I saved these codes" checkbox is UI only (the gate opens when the setup code is confirmed); the reset command logs `user_id` only (Admin Activity Log in phases 10-11); `/auth?mode=…` pages exist in Stage D; phase 5 builds Settings → Two-Factor (regenerate codes after a current code, new device).
- **2026-12-07 2.4 revised by D-040 (uncommitted):** 2FA is optional for the superadmin; no forced setup. Google (2.5) must still send an enrolled superadmin to the challenge and never call `Auth::login` for them; an unenrolled superadmin or user signs in directly. Phase 5 Settings → Two-Factor needs Turn on / Turn off / Regenerate / New device; Stage D must change the mock Two-Factor tab ("required for admins", no switch-off) and `/auth?mode=two-factor-setup` is now opened from Settings. The 2.4 notes above about the setup gate are superseded.
- **2026-12-07 2.5 built (uncommitted, Opus 5.5).** Owner confirmed (D-041): the waiting link has no time limit, one Google account at a time with unlink/connect (2.5b). Still technical: the callback limit **10/min per IP** (not in HLD C7.4); Google failures, a deleted account and a race on unique email/Google id all show "Google sign-in failed, try again." on the login page (HLD wants a toast; Stage D shows it); `/auth?mode=google-link` exists only in Stage D (it should say "Log in with your password to connect Google"); the Google routes are guest-only, phase 5 adds the signed-in re-authentication with `prompt=login` for deletion. To try it for real the owner must create Google OAuth credentials and set `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` in `.env` (never committed). Next: 2.7 phase 2 checks.
- **2026-12-07 2.5b built (uncommitted, Opus 5.5, D-041).** Settings redirects go to `/settings?tab=profile` with `status` (`google-linked`, `google-unlinked`, `google-reauthenticated`) or an error under `google`; that page is Stage D (today `/settings` redirects to the starter profile page). Connect and re-authenticate are GET so the password confirmation can return to them. The callback is no longer guest-only: a signed-in user without a fresh `GoogleIntent` is sent home. Phase 5 deletion re-auth should reuse `GoogleIntent::REAUTH` / `hasFreshReauth`.
- 2.2 choices to confirm (from 2.1): `login_events.user_id` is required, so failed logins are logged only for emails that match an account (no unbounded rows for unknown emails); no retention period for `login_events` is stated in the HLD; `social_accounts.provider_user_id` is unique as in the HLD.
- Later phases: catalog cache clearing (phase 4), `settings.general` stores `logo_path` / `favicon_path` (Stage D turns them into URLs); the admin templates page's `updated_by` has no column in the HLD schema (decide in the admin phase).

**2026-12-05 Performance audit (read-only, no code changed):** the generation backend is not built yet. The requirements for Stage C are in **D-038**; read it before any backend phase. Its open points need the owner's decision before the phase that needs them.

**2026-12-04 A12 Admin Settings + maintenance (committed `dc10bfa`).**

- Preview: `/dev/ui/admin/settings` (`?tab=`, state `unconfigured`).
- Stage D: endpoints in `composables/actions/adminSettings.ts` (audited without secrets, sender name and address only, SMTP from `.env` (D-037), queued test email, settings cache cleared); `social_links` must serialize as an object.
- Stage C: validate logo/favicon uploads on the server; an SVG logo can carry script, so sanitize it or serve it safely.
- Open: generation cost minimum 1 and signup bonus minimum 0 are not stated in the HLD; no upload file size limit; the design's dark-mode logo variant is not built (not in the HLD); support email may be left empty; preview saves are lost on reload and do not change the shared maintenance banner.

**2026-12-03 A11 Admin Transactions, Activity Logs, AI Providers (committed `716912f`).**

- Preview: `/dev/ui/admin/transactions`, `/activity-logs` (state `empty`), `/providers` (state `idle`), tabs via `?tab=`.
- Stage D: read-only record controllers; provider/model endpoints in `composables/actions/adminProviders.ts` (key write-only, audited without secrets, real Test Connection); monitoring from attempts and rollups; Overview polls `health` and `queue` every 15 s.
- Open: first-token timeout range 5–30 s comes from the design; 1 h chart uses 5-minute bars (HLD names none); date filters default to Any date; disabling the active model only warns.

**2026-12-03 Side panel editing (D-035, uncommitted with A10, NOT approved):** all four admin catalog lists edit in a side panel; `/admin/templates/create` and `/{id}/edit` no longer exist (Stage D: no routes for them).

**2026-12-03 Card view (D-034, uncommitted with A10, NOT approved):** List / Card toggle on the admin Templates, Categories, Tones and Credit Packages pages; choice kept in the browser.

**2026-12-03 A10 Admin templates, tones, packages (committed `7cdd6c6`).**

- Preview: `/dev/ui/admin/templates`, `/tones`, `/packages` (state `empty` on lists). Ordering per D-033.
- Stage D: resource controllers and reorder endpoints (see `composables/actions/adminCatalog.ts`); audit logs, cache clearing, server validation, soft delete for packages, one highlighted package.
- Open: limits taken from the design, not the HLD (description 200, style instructions 5,000; names and sample content unlimited here); packages have a Delete button the design does not show.

**2026-12-03 A9 Admin Users + User Detail (Sonnet 5.5, uncommitted, NOT approved).**

- Preview: `/dev/ui/admin/users` (state `empty`), `/dev/ui/admin/users/102` (suspended), `/101`, `/1` (admin). Details in CURRENT_STATUS.
- Stage D: admin + 2FA controllers; the endpoints listed in `composables/actions/adminUsers.ts`; server enforces required reason, no overdraw (B5.3), G-23, G-21 and the deletion pipeline (B1.4); real pages replace the local row patch.
- Open: User Detail uses `?tab=` in the preview (production URL scheme not decided, as D-020); Content History date filter defaults to Any date (design shows Last 30 days); custom suspension takes a date and time.

**2026-12-03 A8 Admin Dashboard + Contact Messages (Sonnet 5.5, uncommitted, NOT approved).**

- Preview: `app/Dev/Mock/MockAdminDashboard.php`, `MockAdminMessages.php`, `MockClock.php` (shifts mock times to now); routes `screen.admin`, `screen.admin.messages` (shared `auth` = admin persona, stored persona unchanged).
- Frontend: `pages/admin/{Dashboard,Messages}.vue`, `components/admin/*`, `lib/adminDashboard.ts`, `composables/useAdminPolling.ts`, `composables/actions/messages.ts` + `dev/actions/messages.ts`, types `types/pages/admin.ts`.
- Stage D for A8: admin controllers behind admin + 2FA middleware; `filters`, `stats`, `usage` (UTC buckets; decide the display time zone), `payments`, `ops` (partial reload every 15 s, database only, no provider call), messages list/search/status `PATCH`; `openMessage` from `?message=`.
- Open points: links to Users, Transactions, AI Providers and Activity Logs show "Coming soon" until A9–A11; chart and bucket labels use UTC. Fixed 2026-12-03 (Sonnet 5.5): closing the message drawer now removes `?message=` (`withoutMessageParam`, client-side replace), so a reload no longer reopens it.

**2026-12-01 A7 Credit & Billing (Sonnet 5.5, uncommitted, NOT approved).** What exists now:

- Preview: `app/Dev/Mock/MockBillingPage.php` (route `screen.billing`; session-based mock payment return, Pending 6 s then Paid; `?state=checkout-success|checkout-slow|checkout-cancel`), `MockBilling` balance 37 / history with a `generation_cancelled` row; `PreviewPersona::ATTRIBUTE_PERSONA`.
- Page `pages/user/Billing.vue`; components `components/billing/` (`BillingSummary`, `PackageCards`, `CheckoutBanner`, `TransactionHistory`); `lib/billing.ts` (block reason, banners, starting values: poll 3 s, "still waiting" after 3 min); types `types/pages/billing.ts`; action contract `composables/actions/billing.ts` + mock `dev/actions/billing.ts`; shared `components/ListPagination.vue` (moved from `components/content/ContentPagination.vue`).
- 2026-12-03 A7.6: the two credit cards count up after a confirmed payment (`lib/countUp.ts`, `composables/useCountUp.ts`, `BillingSummary.vue`); UI only.
- Decisions: D-031 (20 per page, D-030 date filter with "All time", polling by partial reloads, starting values).
- Stage D for A7: `BillingController@index` (balance, `totalPurchased` from Paid purchases, active packages, `?package=`, unified history from ledger + payments without a ledger row, `type`/`from`/`to` filters, 20 per page, `checkout` read from the user's returned payment: put `{CHECKOUT_SESSION_ID}` in the Stripe success URL), partial reloads of `checkout`, `balance`, `totalPurchased`, `transactions`, `credits`; `POST /billing/checkout` (`Inertia::location`), webhook, receipt email (B3.2–B3.3).
- Open points: the preview's paid return comes 6 s after the return (no real webhook); a reload during a paid return shows the banner without the toast.

**2026-12-01 A6 Content History + Content Detail (Sonnet 5.5, uncommitted, NOT approved).** What exists now:

- Preview: `app/Dev/Mock/MockContentHistory.php` (filters on the mock list like the Stage D query; `?state=empty|no-results`), `MockContent::listItem()` / `plainText()`, routes `screen.content` and `screen.content.show` in `routes/dev.php`; `PreviewRoutes` maps `/content/{id}`; `lib/navigation.ts` fills `{param}` segments (tests in `tests/js/lib/navigation.test.ts`); `dev/screens.ts` `examplePath` for the detail screen.
- Pages: `pages/user/ContentHistory.vue`, `pages/user/ContentDetail.vue`; components `components/content/` (`ContentFilters`, `DateFilter`, `ContentRow`, `ContentPagination`, `DeleteContentDialog`), `components/UnsavedChangesDialog.vue`; `lib/contentHistory.ts` (presets, query, labels, dates); types `types/pages/content.ts`.
- Decisions: D-030 (date presets + custom range; rows carry `content_html` + `content_text`).
- Stage D for A6: `ContentController@index` (owner-scoped `LIKE` search on prompt + `content_text`, template id / tone filters with snapshot names, `from`/`to` validated dates, 20 per page, `filters`, `options`, `hasContent`; partial reloads of `contents`, `filters`, `hasContent`), `@show` (ContentPolicy, 404 for non-owners), `PATCH /content/{id}`, `DELETE /content/{id}` (clears the generation prompt and stream events, B4.3), `GET /content/{id}/export/txt`; filter option values become ids.
- Open points: the mock's Export TXT for History items downloads a placeholder text (the real file is built by the server); deleting in the preview is not persisted (a reload brings the item back); a reversed custom range is blocked by the browser's own date check before the form's message shows.

**2026-11-28 A5.4 output panel (Sonnet 5.5, committed `84adf1f`; part of the A5 phase review).** What exists now:

- `components/generate/GenerationPanel.vue` (Generate page Output Box): empty state; `GenerationLogo` (breathing logo, still when disconnected or reduced motion) with Waiting…/Generating… and Cancel; status bar (Reconnecting… badge, Connection Lost message, a live dot while streaming: no label per the U2 table) with Cancel; Markdown from `lib/markdown.ts` (markdown-it `html: false` + DOMPurify) rendered from the revealed text; auto-scroll (`useFollowScroll`, `lib/followScroll.ts`); Completed → lazy `components/RichEditor.vue` (TipTap StarterKit + TextAlign, toolbar B/I/U, H1–H3, lists, align, link dialog (`lib/richEditor.ts` refuses unsafe URLs), undo/redo) with Copy (`lib/clipboard.ts`, rich + plain), Export TXT, Open in History (disabled "Coming soon" until A6 has a preview route), Save (`composables/actions/content.ts`, mock `dev/actions/content.ts`) and `useUnsavedChanges` ("Leave without saving?" on Inertia page visits, reload/close, and New generation); outcome bars `GenerationNotice` (`outcomeNotice` in `lib/generationPanel.ts`).
- `GenerationCancelDialog.vue` + `useGenerationCancel.ts` are shared. `GenerationOutput.vue` was deleted in A5.5.
- 2026-11-29 A5.4.7 (the user's review decisions): no "+ New generation" button in the Output Box (the form is the only start); Generate with unsaved edits asks "Discard unsaved changes?" (Keep editing / Discard changes) through `useUnsavedChanges.confirm()` → `GenerationPanel.confirmDiscard()` (exposed) → `WorkspaceForm` `beforeStart` → `useGenerationForm` (asked after validation); typing caret (`withTypingCaret`, `panelShowsCaret`). Decided and kept: dot-only streaming indicator (no "Writing…" badge), Open in History "Coming soon" until A6.
- **2026-11-29 A5.5 (Sonnet 5.5, committed `2fa131f`; part of the A5 phase review):** `components/dashboard/QuickGenerate.vue` renders `GenerationPanel variant="quick"` below the form (only when not idle or a Completed owner exists). Quick variant: inside the card (top border only), Completed = read-only saved HTML (`sanitizeHtml` in `lib/markdown.ts`) with Copy and "Open in editor" (`/content/{id}`, Coming soon until A6); no TipTap, Save or Export on the Dashboard (user decision, HLD U1). `pages/user/Dashboard.vue` reloads `only: ['stats', 'recentContent']` on Quick Generate `finished` (engine `onFinished`) and on `generationTracker().onBackgroundEnd` (new tracker listener, fired only by the background loop). Stage D: the real `/dashboard` must support those partial props.
- Stage D for A5.4: `PATCH /content/{id}` (sanitise, in place, no credits) and `GET /content/{id}/export` replace the content mock; `/content/{id}` (A6) enables Open in History.

**2026-11-27 (docs only, Opus 5.5):** the user's generation architecture decisions were reconciled into **HLD v0.8** (same file, updated in place) and **D-021 (revised) to D-026**. Later the same day the user answered **G.2 Q1–Q7**; they are applied in place (HLD v0.8 is now **finalized**, no open question) and recorded as **D-027**. Read HLD Changes in v0.8 (incl. the D-027 rows), A6 U2 (incl. the message table), B2.1 (status mapping, steps 10–11), C2, C5, C5.1, C6–C6.5 (esp. C6.2 replay vs typing effect), C7.6, C9, E and G.2 before touching generation code. **None of it is implemented.**

**2026-11-28 (docs only, Opus 5.5): D-028 amends HLD v0.8 in place**, and the same day the user approved **"D-028 final"** (DECISIONS D-028, top block; HLD amendment row "D-028 final"): one active generation per user (`active_user_id`); Generate disabled from the click until a terminal status, also in Connection Lost; Cancel in queued / processing / streaming, disabled while the connection is lost; cancel API `{accept_charge}` with 200 released / 409 `output_started` / 200 charged / 409 `already_ended`; **race rule changed: first-chunk acceptance wins** (linearization point = grant order of the generation row lock; the accept and flushes lock only that row; the cancel locks user → wallet → generation → reservation); **worker detection DB-only**: ~1 s status read before the first chunk, afterwards combined with each chunk-flush transaction (no separate query per chunk); exact dialog copy "Cancel this generation?" / "Output has started. Your credit won't be refunded, and partial text won't be saved." / **Keep generating** / **Cancel Generation**; the page always sends the first cancel without `accept_charge` and opens the dialog only on 409.

**2026-11-28 A5.3 rework (Opus 5.5, frontend + preview mock only, committed `9d81f10`; part of the A5 phase review).** What exists now:

- `composables/actions/generation.ts`: `GenerationTransport` = `start` (ok / `generation_active` with the active generation / `rejected` with `errors` / transport error), `status` → `GenerationStatusInfo`, `cancel(id, {acceptCharge})` → `{credit}` / `output_started` / `already_ended {status}`, `acknowledge` → `{first}`, `stream(id, lastEventId, {event, queued, rollover, lost, gone})`. Error kinds `network` (incl. timeout, 5xx, 429) / `not_found` / `unauthenticated`.
- `lib/generationState.ts`: `phase` (idle / starting / active / ended), `serverStatus` and `connection` (connected / reconnecting / lost) kept separate; `applyStreamEvent` (incl. `cancelled {credit}`; text kept for every outcome); `blocksGenerate`, `canCancel`, `outputMessage`, `GENERATION_MESSAGES`, `CANCEL_DIALOG`, `GENERATION_NOTICE_TOASTS`, `nextAttemptDelay` (loss + 2/6/14/30/60 s, one attempt at once after a refresh), `LOST_CHECK_INTERVAL_MS` 30 s.
- `composables/useGeneration.ts`: `createGenerationEngine` (queued poll 2 s; stream after `lastSeq`; loss time in sessionStorage `generation-loss:{id}`; deadline timer → Connection Lost; 30 s checks plus `online` / `visibilitychange`; cancel → dialog on 409 → `confirmCancel` with `acceptCharge: true`; `already_ended` → final stream; 404 → box cleared; final outcomes acknowledged silently except cancelled); `useGeneration({owner})` resumes the active owner (the tracker's active generation wins over props); restored text types with the 3 s catch-up.
- `composables/useGenerationTracker.ts` + `components/generate/GenerationTracker.vue` (mounted in `layouts/app/AppSidebarLayout.vue`): tab-wide records, claim / release by the Output Box, background checks 10 s / 30 s hidden, acknowledge-then-toast for background outcomes and `generationTracking.notices`, no toast for cancelled, no Cancel for background records. The Completed toast's "Open" uses `resolveNavTarget` (absent in the preview because `/content/{id}` has no preview yet).
- `lib/typingReveal.ts` + `composables/useTypingReveal.ts`: one reveal buffer per record (rAF; base 250 chars/s; per-arrival deadlines 3 s restore / 0.5 s live; code-point safe; reduced motion → instant).
- ~~`components/generate/GenerationOutput.vue` (temporary output)~~ deleted in A5.5; both Output Boxes use `GenerationPanel`.
- Props: `GeneratePageProps` / `DashboardPageProps` now have `outputOwner` + `ownerContent` (replacing `activeGeneration`, `lastCompleted`, `lastDidNotComplete`); shared `generationTracking` typed in `global.d.ts`; `LedgerType` `generation_cancelled` + catalog label "Cancelled generation". `MockGenerate` states: default, queued, processing, streaming, connection-lost, completed, owner-failed (notice → one toast); `MockDashboard` generation-running uses the same owner; `routes/dev.php` shares `generationTracking`; `dev/screens.ts` lists the new states.
- Preview mock server `dev/actions/generation.ts` (a simulated worker independent of the stream; one active per user): prompt words `slow` (cancel while queued), `think` (cancel while processing → released), `race` (first chunk accepted at the cancel → 409 → dialog → charged on confirm), `ended` (409 `already_ended` → Completed), `offline` (75 s outage → Reconnecting… → Connection Lost → final outcome after recovery), `busy` (409 `generation_active` → adopted), `cutoff`, `fail`; the default has one short drop with a duplicate chunk.

**Remaining A5.3 work / not done:** the user's review (Chrome: the scenarios above on `/dev/ui/generate?state=…` and `/dev/ui/dashboard?state=generation-running`; background toast: start on Generate, then open `/dev/ui/tones`); the tracker is not mounted in the admin layout (decide with the user in A5.5 / A6); ~~Dashboard partial reload~~ done in A5.5 (server side in Stage D); ~~the A5.4 panel replaces `GenerationOutput.vue`~~ done in A5.5. No backend exists for any of it (see "D-028 implementation areas").

- A5.1: `types/pages/generate.ts` (`CategoryChip`, `GeneratePageProps`: categories, options, selectedTemplateId, activeGeneration, lastCompleted, lastDidNotComplete); `app/Dev/Mock/MockGenerate.php` (states default, queued, streaming, completed, did-not-complete; `?template=` slug preselects); route `screen.generate` → `user/Generate`. `components/generate/TemplateBrowser.vue` (search, category chips, grouped list; `focusSearch()` exposed), `lib/templates.ts` (`filterTemplates`, `groupByCategory`). Page: desktop sticky pane + workspace; below lg a "Choose template" field opens a left `Sheet`; `?browse=templates` opens the sheet (phones) or focuses search (desktop). Workspace placeholder until A5.2. Design deviation: the browser is a bordered pane inside the page padding, not edge-to-edge.
- A5.2: `composables/useGenerationForm.ts` (shared by Quick Generate and the Generate page: fields, counter, block reason, validation, `submit()` → `useGenerationActions().start`); `components/generate/WorkspaceForm.vue` (template comes from the browser via `templateId` prop; prompt, tone, language, Generate, block reason). Generate page: workspace card (template header + form) and the empty output panel; available credits from the shared `credits` prop. "Change template" reads "Change" below sm.
- A5.3 first build (v0.7 rules, superseded by the 2026-11-28 rework above; kept as history): transport `start/status/cancel/stream`, engine with fixed 2 s × 5 reconnects, singular `activeGeneration` props, mock ids …098/…099.
- `app.ts` (dev only): the preview bootstrap import starts before `createInertiaApp`; the page resolver awaits mock registration (`previewReady`); the toolbar mounts via `mountPreview()` after the first page (createInertiaApp's promise). `PreviewToolbar` tolerates missing props.
- **A5.3 pending choices, resolved 2026-11-27 (D-021):** connection-lost, cancelled and expired messages approved; `MAX_RECONNECTS` 5 replaced by the 60 s deadline schedule; "failed status poll ends as failed" withdrawn. Then still pending: completed message, `processing` display, mock streams English only. **Resolved 2026-11-27 (D-027 Q3):** completed "Saved to your Content History.", processing "Generating…"; mock streams English only stays a preview choice. Kept as a technical choice: resume ignores an id the engine already followed.
- ~~Plan: A5.4 installs TipTap + DOMPurify~~ done in A5.4 (`@tiptap/vue-3`, `@tiptap/starter-kit`, `@tiptap/pm`, `@tiptap/extension-text-align`, `dompurify`; D-004).

- **D-020:** Settings tabs use `/settings?tab=<name>` in the preview only; the production URL scheme is decided with the user in Stage D.
- A4.1: `types/pages/tones.ts` (`ToneLimits`, `TonesPageProps`); `app/Dev/Mock/MockTones.php` (states default = 3 tones, empty, limit = 20); route `screen.tones` → `/dev/ui/tones` renders `user/Tones`. Components `components/tones/SystemToneCards.vue` (site name from `page.props.name`) and `MyTonesList.vue` (counter, Create disabled at the limit with the reason, table from `md`, cards below, empty state; emits create/edit/delete). `lib/tones.ts`: `firstLine`, `toneCounter`, `canCreateTone`, `toneUpdatedDate` (UTC, no hydration mismatch). The page shows a placeholder toast for Create/Edit/Delete until A4.2.
- A4.2: `components/tones/ToneFormDialog.vue` (create/edit, counters, rules from `lib/tones.ts` `validateTone`, `fieldCounter`, `characterLength` = code points like `mb_strlen`), `DeleteToneDialog.vue`; D-014 `composables/actions/tones.ts` (create, update, remove; default notConnected) with dev mock `dev/actions/tones.ts` (name containing "fail" → save error). `user/Tones.vue` keeps a local copy of `customTones` and updates it after a successful action (Stage D: server reloads `customTones`). No duplicate-name rule (not in the HLD).
- A4.3: `types/pages/settings.ts` (`SettingsTab`, `PendingEmailChange`, `SettingsPageProps`); `app/Dev/Mock/MockSettingsPage.php` (states default, email-pending, password-error, google-only; `?tab=` with admin-only two-factor falling back to profile); route `screen.settings` → `user/Settings`. `lib/settings.ts` (tabs, `settingsTabUrl`, `validateName`, `validateEmailChange`, `validatePasswordChange`, `memberSince`). Components in `components/settings/` (SettingsCard, SettingsNav, ProfileTab, EmailTab, PasswordTab, AppearanceTab). D-014 `composables/actions/settings.ts` + dev mock (current password "wrong", new email "taken@example.com" preview server errors). Appearance uses `useAppearance().updateAppearance` and `saveTheme` (Stage D: `users.theme`). Sidebar Settings link is now `/settings`. User request: on phones `SettingsNav` scrolls the active tab to the centre of the tab row (on load instantly, on change smoothly unless reduced motion; row only, never the page; no effect on the wide-screen list); the row scrollbar is hidden (`[scrollbar-width:none]`, `[&::-webkit-scrollbar]:hidden`). Two-Factor and Delete Account show a placeholder card until A4.4.
- A4.4: `SettingsPageProps` gained `twoFactor` (`TwoFactorStatus`, admins only) and `account` (`AccountDeletionInfo`: credits, isLastActiveAdmin); mock state `last-admin`. `components/settings/TwoFactorTab.vue` (current-code confirm → `RecoveryCodesPanel.vue` or QR/key + new-device code), `DeleteAccountTab.vue`, `DeleteAccountDialog.vue` (password user / Google-only "Continue with Google" / admin + 2FA code / last-admin refusal). `SettingsCard` has a `badge` slot. `lib/settings.ts`: `DELETE_CONFIRMATION_WORD`, `canConfirmDeletion`, `creditsLabel`. Settings actions gained regenerateRecoveryCodes, startNewDevice, confirmNewDevice, deleteAccount, deleteWithGoogle (mocks: password `wrong`, code `000000`).
- **Gotcha (dev):** after adding fields to a page's props type in another file, Vue's dev compiler may keep the old prop list (props arrive as `undefined`); `touch` the type files and the page. Production builds are unaffected.
- **Gotcha (editing):** python `str.replace` on formatter-wrapped markup fails silently; always assert the old text exists (it caused a missing badge slot in A4.4).
- **Gotcha:** shadcn `Badge` renders a `div` (reka `Primitive`); never put it inside a `<p>` (hydration mismatch).
- **Dev server tip:** if new Tailwind classes have no effect in the preview but the production build has them, Vite is serving a stale `app.css`; `touch resources/css/app.css` (no content change) makes it rebuild. Never restart the user's dev server.
- Tests: `tests/Feature/Dev/TonesPreviewTest.php`, `tests/js/lib/tones.test.ts`.

- A3.1: `types/pages/dashboard.ts` (`DashboardStats`, `QuickGenerateOptions`, `DashboardPageProps`, `VerificationFlash`); shared `maintenance` type in `global.d.ts`, shared by `PreviewPersona` from `MockSettings`.
- `app/Dev/Mock/MockDashboard.php`: states default, unverified (switches persona to unverified), bonus-unavailable, generation-running (36 available, 1 reserved), empty. Verification result is flash data (`verification` + `toast`), read on the page via `page.flash` (A3.2 card).
- `routes/dev.php` `screen.dashboard` → `/dev/ui/dashboard` renders `user/Dashboard`.
- Shell banners in `layouts/app/AppSidebarLayout.vue`: `MaintenanceBanner` then `components/VerifyEmailBanner.vue`. Resend cooldown moved to `composables/useResendVerification.ts` (also used by `auth/VerificationExpired.vue`).
- `pages/user/Dashboard.vue`: greeting (neutral on SSR, time-of-day after mount via `lib/dashboard.ts`) + Generate content button; placeholder line for A3.2–A3.3.
- `components/ThemeToggle.vue`: both icons rendered, CSS picks (hydration fix). Opus noted non-blocking items: `Landing.vue` `og:url` empty in SSR HTML (pass URL as a server prop in Stage C/D); `LandingContact.vue` `startedAt` taken at SSR time; `TwoFactorSetupModal.vue` QR filter from `resolvedAppearance` (client-only).
- Tests: `tests/Feature/Dev/DashboardPreviewTest.php`, `tests/js/lib/dashboard.test.ts`.
- A3.2: `components/dashboard/` `DashboardStats` (Available Credits links to `/billing` via nav target; reserved note), `QuickActions` (HLD U1 targets; "Browse Templates" uses `/generate?browse=templates`, to be honoured by the Generate page in A5), `RecentContent` (template icon, language badge, relative time computed after mount; SSR shows a UTC short date), `BonusUnavailableCard` (from `page.flash.verification`). `lib/dashboard.ts` gained `relativeTime`, `shortDate`, `LANGUAGE_LABELS`. Quick Generate is a placeholder card in the 2/3 column for A3.3. The preview route shares `credits.available` from the state's stats.
- A3.3: `components/dashboard/QuickGenerate.vue` with shared pickers in `components/generate/` (`TemplatePicker` = reka-ui Combobox with search and category groups; `TonePicker` = Select with System / My tones, values `system:3` / `custom:12`; `LanguageToggle` = reka-ui ToggleGroup). Rules in `lib/quickGenerate.ts` (`generateBlockReason` order: maintenance for non-admins → unverified → running → credits < cost; `validateQuickGenerate`; `toneValue`/`parseToneValue`; `characterCount`). D-014 `composables/actions/generation.ts` (`start(GenerationRequest)`, default notConnected, no dev mock). Defaults: first template, first system tone, English. Fields stay editable when blocked; only Generate is disabled with the reason beside it. A5 adds the streamed result card below the form.
- A3.4 fixes: `CreditsChip.vue` (nowrap, number-only below 400 px, singular), `AppSidebarHeader.vue` (title `min-w-0`, right group `shrink-0`), `QuickGenerate.vue` / `QuickActions.vue` `min-w-0`, `grid-cols-1` on the dashboard row and field grids, `TemplatePicker` input `w-0 flex-1`. **Lesson:** grid/flex children need `min-w-0` (or `grid-cols-1`) or they overflow and `overflow-x-clip` on the shell hides it — measure element widths, not only `scrollWidth`.
- ~~Open gap (HLD A6): the top-bar credits chip should link to Billing~~ closed in A7: `CreditsChip.vue` and the sidebar Buy credits link to `/billing`.
- In the preview, links to pages without a preview yet (Generate, Billing, Tones, Content) render disabled with "Soon" / "Coming soon"; they light up as those screens are added.
- Review technique when Chrome cannot resize: on a same-origin page (`/up`), `document.write` several `<iframe>`s of the wanted width (390 / 740 px) pointing at `/dev/ui/...?...&state=...`; collapse each frame's toolbar. **Restore the user's `appearance` localStorage/cookie afterwards** if you change the theme.

- **HLD updated by user request (D-019):** new mode P2e `/auth?mode=verification-expired` (A3 table and B1.1). No other HLD text changed.
- `types/pages/auth.ts`: `AuthMode` (login, register, forgot, reset, verification-expired, google-link, two-factor-setup, two-factor), `AuthNotice` (suspended), `AuthPageProps`.
- `app/Dev/Mock/MockAuth.php`: 15 states mapped to modes; field errors go in the `errors` prop (as Laravel validation does); "password-updated" flashes `toast`; fake QR SVG for 2FA setup.
- `routes/dev.php` `screen.auth` → `/dev/ui/auth` renders `public/Auth` (`->flash('toast', ...)` when needed). The landing Login and Get Started buttons are now live in the preview.
- `pages/public/Auth.vue` is the frame: maintenance banner, `components/auth/AuthBrandPanel.vue` (desktop only), card with a mode heading from `lib/auth.ts` (`authHeading`) and Log in/Register tabs. `switchMode()` uses `router.push` (client-side visit, no server request) with `authModeUrl()`, which keeps `intended` and drops `state`.
- Tests: `tests/Feature/Dev/AuthPreviewTest.php` and `tests/js/lib/auth.test.ts`. The A0.5 route-map test now checks inclusion, not exact equality (it broke whenever a screen was added).
- **A2.2 done (uncommitted):**
    - `components/auth/LoginForm.vue`: Google button, divider, server `errors.email` banner, suspension `notice` banner with the support email, Remember me, Forgot password → `switchMode('forgot')`.
    - `RegisterForm.vue`: field errors, password hint, Terms/Privacy checkbox opening `landing/LegalDialog.vue`.
    - `RegistrationClosed.vue`: shown when `!registration_enabled || maintenance.enabled`.
    - `GoogleButton.vue`, `AuthDivider.vue`, `AuthAlert.vue`, shared `components/FieldError.vue`.
    - Rules: `lib/auth.ts` `validateLogin` and `validateRegister` (`PASSWORD_MIN_LENGTH` 8); `lib/validation.ts` `isValidEmail`, now also used by the contact form.
    - D-014 actions in `composables/actions/auth.ts` (login, register, continueWithGoogle); dev mock in `dev/actions/auth.ts` (password "wrong" → credentials error; email "taken@example.com" → already registered).
- **A2.3 done (uncommitted):**
    - `components/auth/ForgotPasswordForm.vue` (sent panel; emits `heading` "Check your inbox"), `ResetPasswordForm.vue` (expired → "Send a new link" switches to forgot), `VerificationExpired.vue` (resend with `email`, 60 s cooldown), `GoogleLinkForm.vue`, `BackToLogin.vue`.
    - `Auth.vue` has a `headingOverride` (reset on mode change).
    - `authHeading()` handles `resetLinkExpired` and the email subtitles; new rules `validateEmailField` and `validateNewPassword`.
    - `AuthActions` gained `forgotPassword`, `resetPassword` and `linkGoogle`; `VerificationActions.resend(email?)`. Mocks: Google-link password "wrong" → error.
- **A2.4 done (uncommitted):**
    - `components/auth/TwoFactorSetup.vue`: step 1 shows the QR (`v-html` of the server SVG), a key with Copy, `InputOTP` and Verify; step 2 (heading override with eyebrow) shows 8 recovery codes in memory only, Copy, Download TXT via `lib/download.ts`, and the saved checkbox that enables Finish.
    - `AuthCodeInput.vue` (user request): wraps the shared InputOTP; six separate 44 px rounded boxes with a 10 px gap, centred, red borders when invalid. The shared `ui/input-otp` component and the starter pages are unchanged.
    - `TwoFactorChallenge.vue`: code or recovery code (heading override), attempts message from the server, Log out.
        - `lib/twoFactor.ts`: `isCompleteCode`, `normaliseRecoveryCode`, `recoveryCodesText`.
        - D-014 `composables/actions/twoFactor.ts` (confirmSetup with recoveryCodes, challenge, finishSetup, logout); dev mock: code `000000` or recovery code `invalid` gives the invalid state.
        - `AuthHeading` type with optional `eyebrow`. In `Auth.vue` the actions variable is `twoFactorActions`, because `twoFactor` is the prop.
        - Bug found in Chrome and fixed: emptying the OTP after a failed attempt emitted an update that cleared the error; the error now clears only on non-empty input.
- The starter-kit `/login` and `/register` pages are untouched (real Fortify, used for dev login) until Stage C/D.
- Earlier work: A0 (preview gate, mocks, toolbar, isolation guards), A1.S (production artifact safety, D-015), A1 landing page (D-018 maintenance pricing), standing rules D-016/D-017.
- **The user must have `PREVIEW_UI_ENABLED=true` in `.env`**; mock actions and the toolbar need the Vite dev server (`composer run dev`).

## Next steps (each needs user confirmation via modal first)

Generation documentation (2026-11-28, D-028): **done** (docs only; the user reviews the diff and commits). Claude's D-028 technical choices for the user to confirm or adjust: the `active_user_id` backstop; the cancel API (`accept_charge`, 409 `output_started` / `already_ended`, idempotent repeat); Case-2 recording (status `cancelled`, reservation finalised, ledger type `generation_cancelled`, no content, no toast); cancelled partial text kept in view; worker detection (~1 s before the first token, per flush) and conditional flushes; Generate re-enabled only by a final status (30 s checks plus `online` / visibility); adopting another tab's active generation after a 409; the D-024 simplification; the dialog and cancelled-after-output wording.

Generation documentation (2026-11-27): **done.** G.2 Q1–Q7 answered by the user and applied (D-027; HLD v0.8 finalized). The user reviews the docs diff and commits it. Claude's technical choices the user may still adjust before the rework: Cancel only in the Output Box (none for background generations); typing-effect timing (250 chars/s, 3 s / 0.5 s catch-up); reduced-motion shows text at once; a Completed owner after refresh is shown at once in the editor (no typing); cancel counted on the 120/min tracking limiter; the exact message texts in the A6 U2 table.

A5 steps (approved 2026-11-26; A5.3 rework inserted 2026-11-27):

1. ~~A5.1 page + template browser~~ done.
2. ~~A5.2~~ done. Was: Workspace form: prompt + counter, tone, language, Generate with cost; shared block reasons (`lib/quickGenerate.ts`). Design p6, p15.
3. ~~A5.3~~ committed (`9d81f10`, reworked to v0.8 / D-028). Was: Shared generation engine: queued polling every 2 s + Cancel, EventSource with Last-Event-ID and seq dedupe, completed / incomplete / failed / cancelled, resume from `activeGeneration`; D-014 transport + preview mock (prompt words "cutoff" / "fail").
4. ~~A5.3 rework~~ **built and committed 2026-11-28 (`9d81f10`).**
5. ~~A5.4 Output panel~~ **committed `84adf1f` (incl. the 2026-11-29 review changes)** — see "2026-11-28 A5.4 output panel" above. Was: animated logo with "Waiting…" / "Generating…", "Reconnecting…" and Connection Lost, live Markdown rendered from the revealed text (typing effect), auto-scroll following the reveal unless the user scrolls up, Completed TipTap editor with explicit Save, unsaved prompt, Copy, Export TXT, Open in History, New generation; Incomplete amber notice; **Failed keeps its text** under the message (D-025); Cancel control and the D-028 final confirmation dialog (exact copy: Keep generating / Cancel Generation; already in `GenerationOutput.vue`, move it into the panel), Cancelled texts with the partial text kept; didn't-complete toast. Install TipTap + DOMPurify.
6. ~~A5.5 Dashboard Quick Generate~~ **committed `2fa131f`**. Was: on the same engine (same ownership, Generate and Cancel rules, one per-user limit shared with the Generate page; partial reload of stats and Recent Content after a background completion). Modal approval first.
7. ~~A5.6~~ **checks done 2026-12-01; awaiting the user's A5 review** (reduced motion to be checked by the user: Chrome tools can't emulate it). Was: Tests, Chrome review (phone/tablet, both themes; offline drops under and over 60 s (Generate and Cancel stay disabled), refresh mid-stream with the typing effect and live text after it, reduced motion, Cancel in all three active states, the dialog and the 409 `output_started` race in the mock, toast on another page), user review. Modal approval first.

**D-028 implementation areas:**

- _A5.3 rework (frontend, mock):_ **built 2026-11-28** (see above), awaiting review.
- _Stage C (backend):_ migration (`generations.active_user_id` unique instead of `active_slot`; `first_token_at` as the accept marker; ledger type `generation_cancelled`; stream event type `cancelled`; attempt outcome `cancelled`); `StartGeneration` limit check (409 `generation_active`); `GenerationController` cancel endpoint and Form Request (`accept_charge`), `GenerationPolicy`; the cancel transaction (lock order user → wallet → generation → reservation) in an Action; `ReservationService` / `CreditLedger::debitForGeneration()` for `generation_cancelled`; `ProcessGeneration` (status re-check before the call; ~1 s status read while waiting for the first chunk; accept transaction under `SELECT … FOR UPDATE` on the generation row only; every flush a conditional write that is itself the cancel check, no separate per-chunk query; no lock held during Gemini I/O; stream abort, lease cleanup, normal return); SSE endpoint `cancelled` event and replay row; status response `credit` field; C9 race and abort tests (Opus 5.5 designs this logic).
- _Open technical questions (HLD G.3, to investigate before or in Stage C phase 6–7):_ how `GeminiDriver`'s HTTP client aborts a running streamed response in PHP (Guzzle/Laravel HTTP stream close, `progress` callback, curl abort; SDK if any) without harming the worker; cancel detection latency while blocked waiting for the first token (short read timeout vs progress callback; extra MySQL reads); whether Gemini reports token usage after an abort; (the race window while the cancel takes user and wallet locks is now intended: first-chunk acceptance wins, D-028 final; the dialog copy is fixed by the owner).

After each step: run the affected tests, report real results, give a `git commit -F - <<'EOF'` command; **the user commits**. No server, Supervisor or deployment change (D-017); the two-worker RAM/CPU/swap measurement belongs to Stage E (HLD C7.6, C9).

## Useful facts

- **Dev-server crash fixed (2026-11-26, Opus 5.5):** the Inertia v3 Vite plugin evaluates `app.ts` in Node for the SSR warm-up, and the preview bootstrap called `document` there, which crashed Vite. `composer run dev` kept restarting it, so the browser reload-looped every ~8 s. Fix: `import.meta.env.DEV && !import.meta.env.SSR` in `app.ts`, plus a `document` guard in `mountPreviewToolbar.ts`. **Lesson:** builds and tests never start the dev server, so after changing `app.ts` or preview bootstrap code, confirm the dev server stays up. **If the user's `composer run dev` is running (`public/hot` exists), never start a second Vite:** on exit it deletes `public/hot`, which breaks the user's preview (this happened in A2.4; restored to `http://127.0.0.1:5173`). Check through the user's server instead (pages load, Boost `browser-logs` show no `[vite] server connection lost`). Only when no dev server runs, use `timeout 30 npx vp dev --port 5199` (exit 124 = stayed up). Do browser reviews against the dev server, not only the production build.

- **Inertia SSR in dev (2026-11-26):** Inertia v3 renders pages through Vite's dev SSR automatically while the Vite dev server runs (`public/hot` exists), so the Blade `<x-inertia::head>` fallback only appears without it. Tests that inspect raw HTML head output must disable SSR (`config(['inertia.ssr.enabled' => false])`, see `LandingPreviewTest`). **Stage C task:** production must disable Inertia SSR explicitly. `config/inertia.php` has `ssr.enabled => true` by default and HLD C1 says no SSR on the droplet; decide the switch via env (e.g. `INERTIA_SSR_ENABLED=false`) when building the backend.

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
- **2026-12-07 2.7 done:** phase 2 checks recorded in CURRENT_STATUS; phase 2 is complete and uncommitted. Open: `npm run check` formatting failure on `CLAUDE.md` (owner decides); a real Google round trip is untested (needs the callback URL registered in the Google console); the real `/login` page has no Google button until Stage D. Next: phase 3 (wallets and ledger, Opus 5.5), plan with the owner first.
- **2026-12-08 Phase 3 (D-042).** 3.1 built (uncommitted): credit tables and models, a wallet for every user. Dev database: run `php artisan migrate` (gives existing users a wallet). Next: 3.2 `CreditLedger` (Opus 5.5): `grant`, `adjust`, `debitForGeneration`, `forfeitOnDeletion`; lock user row then wallet; refuse credit gains for deleted users; `creditForPurchase` in phase 9.
- **2026-12-08 3.2 built (uncommitted, Opus 5.5).** `CreditLedger`: `grant()` = signup bonus only (reference `user` + id, so one per user); `adjust()` needs a reason and amount ≠ 0, a deduction may not go below `reserved` (B5.3 "≤ available"), admin activity log comes in phases 10-11; `debitForGeneration()` checks only balance ≥ 0, not available, because the credit is already reserved (phase 7's `finalise` lowers `reserved` in the same transaction); `forfeitOnDeletion()` refuses while `reserved` > 0 and writes no row for a 0 balance. Choices to confirm: a deduction from a deleted account is allowed (the HLD only forbids gains); no row for a zero forfeit. A duplicate bonus or debit surfaces as `UniqueConstraintViolationException` (callers in 3.3 / phase 7 check first under the lock). Next: 3.3 signup bonus with verification (Opus 5.5).
- **2026-12-08 3.3–3.5 built (uncommitted, Opus 5.5); phase 3 complete.** **The owner must add `EMAIL_HASH_KEY` to `.env`** (generate once: `php -r "echo bin2hex(random_bytes(32));"`; never commit it, never rotate it without a re-hash plan); without it email verification fails with "EMAIL_HASH_KEY is not set." and rolls back. Then `php artisan migrate` on the dev database. Choices to confirm: a password reset that verifies the email flashes no toast (the bonus shows in the balance); a bonus setting of 0 stores no hash, so the email can still get a bonus later if the setting is raised; Google sign-up flashes the same toasts as the link. Open: `npm run check` fails on `CLAUDE.md` formatting (owner decides); PHPStan 9 older errors. Next: phase 4 (landing data, contact form, SEO), plan with the owner first.
- **2026-12-09 Phase 4 built (uncommitted, Sonnet 5.5, D-043); phase 4 complete.** Run `php artisan migrate` (new `contact_messages` table). **Decision for the owner:** `public/robots.txt` (the Laravel default, allows everything) is served by the web server before the new `/robots.txt` route, so the route never answers. Delete the file (needs approval, it is tracked) or keep it. Stage D: `LandingController` returns `LandingCatalog::catalog()` and `packages()`; a throttled contact post answers 429 and needs an error toast; the sitemap lists `/auth` once that page is real. A client with a wrong clock could be treated as too fast and have a message silently dropped. Next: phase 5 (email change, password, theme, custom tones), plan with the owner first.
- **2026-12-09 Phase 5 reviewed (Opus 5.5) and decided (D-044); not built.** Phases 3 and 4 committed (`7e78062`, `c4e8f31`). Next: Sonnet 5.5 builds 5.1 email change, 5.2 password (with the R1 remember-token fix and R3/R4 route fixes), 5.3 theme, 5.4 custom tones, 5.5 checks, following D-044.
- **2026-12-09 Phase 5 built (uncommitted, Sonnet 5.5, D-044); phase 5 complete.** Run `php artisan migrate` (`email_change_requests` and a unique (user, name) index on `custom_tones`). Stage D: the Settings tabs post to `POST /settings/email`, `POST /settings/email/resend`, `DELETE /settings/email`, `PUT /settings/password`, `POST /settings/password/setup`, `PATCH /settings/appearance`; `GET /tones`, `POST /tones`, `PUT` and `DELETE /tones/{id}` return the `TonesPageProps` shape; the profile page gets `pendingEmailChange`. A request redirected to `/password/confirm` (password users) or with a `reauthenticate` error (Google-only users, send them to `/settings/google/reauthenticate`) needs the Stage D UI to retry. The maintenance phase must keep `GET /settings/email/confirm/{token}` open and block the other phase 5 changes. Not built yet: the real `/tones` and Settings pages (the `user/Tones` and `user/Settings` components are Stage D). Next: phase 6 (AI provider driver), Opus for the generation design, plan with the owner first.
- **2026-12-10 Email-change confirmation reworked (uncommitted, Sonnet 5.5, D-044 amendment).** `GET /settings/email/confirm/{token}` is now a read-only page (`auth/ConfirmEmailChange`, built, with its prop type `ConfirmEmailChangePageProps`); the change happens on `POST` to the same URL (route `email-change.apply`). A minimal Vue page exists; Stage D should restyle it with the rest of the auth pages. The maintenance phase must exempt both GET and POST of this URL. No new migration.
- **2026-12-10 Phase 6.1 built (uncommitted, Sonnet 5.5, D-045).** Run `php artisan migrate`, then optionally `php artisan db:seed --class=AiProviderSeeder` (creates the off provider and model). **Owner actions:** (1) create the Gemini API key in a Google AI Studio project that never had billing enabled, and put it in through the admin screen later, never in a file; (2) read the real free-tier RPM, TPM and RPD of `gemini-3.5-flash-lite` for that project in AI Studio and type them into the model's limits (use values a little below the shown ones for headroom); (3) supply the Privacy Policy and Terms copy covering Google's free-tier data use (D-045). Next: 6.2 to 6.4 with Opus 5.5: `AiProviderDriver`, `GeminiDriver` (its `max_output_tokens` and thinking values must be read from Google's docs for the model, not guessed), `ProviderHealthService`, slot and rate-window checks. A model with any limit unset must be refused.

## Update 2026-12-10 — phase 6.2–6.4 built (Opus 5.5), uncommitted

- Built: driver interface and DTOs, `GeminiDriver` (SSE), `ProviderRegistry`, `ProviderHealthService`, `ProviderSlots`. See D-046.
- Tests: 533 passed (78 in `tests/Feature/Providers`). PHPStan shows only the 9 older errors. `npm run check` fails only on the protected `CLAUDE.md`.
- Next: owner commits 6.1 and 6.2–6.4; update CURRENT_STATUS for phase 6; then the phase 6 wrap-up or phase 7, after approval.

## Update 2026-12-10 — phase 6 committed (`2e7441c`); phase 7 plan approved (D-047)

- Next: 7.1 with Sonnet 5.5. Add the tables `generations`, `credit_reservations`, `generation_attempts`, `generation_stream_chunks` and `contents`, using the HLD C2 columns and the key indexes. Add the models, enums and factories. Add the config values from Part E and C5 to `config/generation.php` (some exist already). Write tests for the constraints: unique `active_user_id`, unique (user_id, client_request_id), unique reservation per generation, chunk PK (generation_id, seq).
- Then 7.2–7.5 with Opus 5.5. Each step stops for approval.

## Update 2026-12-10 — 7.1 built (Sonnet 5.5, uncommitted)

- Tables, models, enums, factories and config for phase 7 are in place (D-047 technical note). Run `php artisan migrate` on the dev database after committing.
- Next: 7.2 with Opus 5.5 (`POST /generations`, `ReservationService`, `PromptBuilder`; the owner approves the platform and language instruction wording before 7.2 is finished). `docs/CURRENT_STATUS.md` has the full 7.2–7.6 scope.

## Update 2026-12-10 — 7.2 built (Opus 5.5, uncommitted)

- `POST /generations` works end to end up to the queue. `ProcessGeneration` is still an empty shell, so a dispatched job does nothing yet. The prompt wording is approved (D-047).
- Next: 7.3 with Opus 5.5, the `ProcessGeneration` body. It covers the fair wait (oldest `queued_at`), the claim and claim token, the call marker, `ProviderSlots`, the one call through `GeminiDriver` with a worker `StreamSink` (accept transaction, flushes, heartbeat, cancel check), and finalise Completed / Incomplete / Failed with `ReservationService` and `contents` (`Str::markdown`, raw HTML stripped). It also records attempts, reports to `ProviderHealthService`, and handles `retryUntil` / `failed()` → Expired.

## Update 2026-12-10 — phase 7 built (Opus 5.5, uncommitted)

- 7.1–7.6 are done (D-047). The server side of generation works end to end against faked Gemini responses. No real call has been made yet: there is no API key, and the limits from AI Studio are not set.
- To try it locally after committing: run `php artisan migrate`, then run a worker with `php artisan queue:work --queue=generations` and the scheduler with `php artisan schedule:work`.
- Next:
    - The owner commits.
    - Phase 8: content save, search and edit, the editor HTML sanitiser, and TXT export.
    - Stage D: wire the Generate page, Dashboard and tracker to the real endpoints.

## Update 2026-12-10 — phase 7 review fixes (D-048, uncommitted)

- The Opus review of phase 7 found no critical or high security issue. Fixes built: P1 one live stream per generation (newest takes over) plus a 10/min stream-open limit; P2 job dispatched inside the start transaction on the database queue; S1 images reduced to alt text; S3 maintenance flag read as a boolean; P3 purge bounded to 24 h. Pest 661 passed.
- Phase 8 must render streamed `chunk` text as text, never `v-html` (D-048 S2).
- Stage E deployment checklist: give `/generations/*/stream` its own PHP-FPM pool (HLD R15, C7.6).
- Next: the owner commits phase 7 together with these fixes.

## Update 2026-12-10 — phase 8.1 HTML cleaner (uncommitted)

- Phase 7 and its review fixes are committed (`1f831d4`).
- 8.1 done (D-049): `ContentSanitizer` + `TextAlignSanitizer`, `symfony/html-sanitizer` added, HLD B4.2 allow-list amended. Opus security review passed.
- Next: 8.2 history and detail. 8.3 must add the size, tag-count, UTF-8 and rate limits listed in D-049.
- Open: `composer audit` reports advisories in installed packages (including `laravel/framework`); no update done without approval.

## Update 2026-12-10 — phase 8 built (uncommitted)

- 8.1–8.6 done (D-049): HTML cleaner, `/content` history and detail with real data, save, TXT export, delete. Pest 721 passed; PHPStan 9 older errors only. Not checked in a browser.
- Stage D: connect Save / Export / Delete on the content pages, and send the browser's time zone with the date filter (D-030).
- Next: phase 9 (Stripe checkout and webhook, Opus 5.5 for the logic), after the owner commits.
- Open: `composer audit` advisories; one timing-sensitive test in the provider health tests (cooldown retry hint, can be off by one second) failed once and passed on rerun.

## Update 2026-12-11 — phase 8 review fixes (D-050, uncommitted)

- Done: history rows without full text (Copy fetches it on demand), grouped option queries, a separate generated-HTML sanitizer that keeps tables and H4–H6. Search unchanged (FULLTEXT + ngram recorded in D-050 as a possible later optimisation).
- **Stage D requirements:**
    - Content History titles and snippets render as plain text with `{{ }}`, never `v-html`.
    - Streamed `chunk` text always renders as text, never as HTML.
    - `v-html` only for sanitised `content_html` (generated: `GeneratedContentSanitizer`; edited: `ContentSanitizer`).
    - Full content is fetched only when the user asks for Copy (`useContentCopyLoader`); list props never carry it.
    - Date filters follow D-030: local calendar days. The browser sends its IANA time zone (e.g. `Asia/Yangon`), and the server turns the local day boundaries into the matching UTC range. Pagination, search, template, tone and date filters otherwise keep their current behaviour.
- Open: tables show as tables only outside the TipTap editor (D-050 limitation); showing them in the editor needs the TipTap table extension, which is a new dependency and an owner decision.
- Next: the owner commits phase 8 with these fixes; then phase 9.

## Update 2026-12-11 — Generate page connected (D-051, uncommitted)

- Done by Opus 5.5: `/generate` works against the server; Save, TXT export and Delete connected; `app:setup-provider`. Checked end to end on the test database with a stand-in for Gemini (start, live stream, 409, save, export, cancel with charge, delete). Not yet checked in a browser or with the real Gemini.
- Owner: run `app:setup-provider`, add credits, restart `composer run dev`, try `/generate`.
- Next: the owner's browser test and commit; then phase 9 (Stripe).

## Update 2026-12-11 — Phase 9.1 done (uncommitted)

- Done by Sonnet 5.5: `stripe/stripe-php`, `services.stripe`, `StripeConfig`, `payments` and `stripe_webhook_events` tables, models, factory, tests.
- Next: 9.2 checkout (Opus 5.5), after the owner's approval. The dev database needs `php artisan migrate`.

## Update 2026-12-11 — Phase 9.2 done (uncommitted)

- Done by Opus 5.5: checkout (D-053). Not tried against the real Stripe.
- Next: 9.3 webhook at `/stripe/webhook` (Opus 5.5), after the owner's approval.

## Update 2026-12-11 — Phase 9.3 done (uncommitted)

- Done by Opus 5.5: webhook (D-054). Parallel signed deliveries checked on the test database; not tried against the real Stripe.
- Next: 9.4 reconciliation (Opus 5.5), after the owner's approval.

## Update 2026-12-11 — Phase 9.4 done (uncommitted)

- Done by Opus 5.5: `payments:reconcile` (D-055). Not tried against the real Stripe.
- Next: 9.5 receipt email (Sonnet 5.5), after the owner's approval.

## Update 2026-12-11 — Phase 9.5 done (uncommitted)

- Done by Opus 5.5: payment receipt email.
- Next: 9.6 Billing page (Sonnet 5.5), after the owner's approval. On `purchase_ended` / `purchase_complete` the page must use a new purchase id (D-053).

## Update 2026-12-11 — Phase 9 code complete (9.6–9.7, uncommitted)

- Done by Opus 5.5: Billing page connected (D-056) and full checks.
- Next: the owner's test purchase in the browser (Stripe Test Mode, `stripe listen` running) and commit; then phases 10–11 (admin).

## Update 2026-12-14 — Landing page connected on `/` (step 1, uncommitted)

- Phase 9 tried by the owner (Stripe Test Mode): two purchases credited. `.env` changes need a restart of `composer run dev`; `stripe listen` must run for credits to arrive.
- Done by Opus 5.5 (the session model; the plan named Sonnet 5.5): `LandingController` on `/`, `App\Domain\Admin\PublicSiteSettings` (reuse it for `/auth`), contact form connected (JSON answer, 429 toast), tests `tests/Feature/Catalog/LandingPageTest.php` and contact JSON cases.
- `resources/js/pages/Welcome.vue` deleted (owner approved).
- Known: every landing account link goes to `/auth?mode=…`, which does not exist yet, so they 404 until step 2. `og:url` is still empty in the SSR HTML (old note).
- Next: step 2 (Opus 5.5, owner chose it 2026-12-14): make `public/Auth` the real `/auth` page for login and register (Fortify), with `/login` and `/register` leading to it, `intended` kept; then list `/auth` in the sitemap. Plan with the owner first.

## Update 2026-12-14 — Real `/auth` page (step 2, uncommitted)

- Done by Opus 5.5 (D-057): `AuthPageController` on `/auth`, Fortify GET pages redirect there, auth actions connected through `resources/js/lib/inertiaAction.ts` (`postAction`), verification resend connected (also fixes the dashboard banner and the landing pricing "verify first" button), 2FA challenge and logout connected. 2FA setup actions (`confirmSetup`, `finishSetup`) stay "not connected" until the admin phases.
- The five starter auth pages are deleted. Still starter pages: `auth/VerifyEmail`, `auth/ConfirmPassword`, `auth/ConfirmEmailChange` (signed-in flows, not `/auth` modes).
- Owner to try in the browser: register, log in (and a landing template card → lands on Generate), forgot/reset password (email in the mail log), Google sign-in.
- Next: phases 10–11 (admin), plan with the owner first.

## Update 2026-12-15 — Branded email templates (uncommitted)

- Done by Opus 5.5 (D-058). See every email at `/dev/ui/emails` while `composer run dev` runs.
- Open: `.env` uses `MAIL_MAILER=resend` but `resend/resend-php` is not installed, so sending fails until the owner approves installing it (or switches back to `log`). Resend only delivers to the account owner's address until the sending domain is verified.
- Admin emails (critical alert G-27, Settings test email, sender from Settings D-037) come with phases 10–11.

## Update 2026-12-15 — Admin 10.1–10.3 built (Opus 5.5, D-059, uncommitted)

- Resend is installed now; the line above about the missing package is out of date. The domain still needs verifying in Resend.
- `/admin/users` and `/admin/users/{id}` serve real data; suspend, unsuspend, credit adjustment and delete answer JSON (`routes/admin.php`). `/admin` (Dashboard) still 404 until 10.5.
- Settings → Delete account now runs `DeleteAccount` (tombstone, forfeit, checkout expiry job). Google-only users' deletion with Google re-authentication is still the earlier phase 5 path; check it in Stage D.
- The migration already ran on the dev database (batch 7). `php artisan schedule:work` (or cron) must run for `app:close-expired-suspensions`; access never depends on it.
- Open: User Detail date filters use UTC days (Content History uses the user's local day); the Admin Actions and Account Activity tabs show the latest 100 entries without paging.
- Next: 10.4 Catalog (templates, categories, tones, packages), after approval.

## Update 2026-12-15 — Admin 10.4 Catalog built (Opus 5.5, D-060, uncommitted)

- Templates, Categories, Tones and Credit Packages pages use real data; all changes go through `AdminCatalog` and are in the Admin Activity Log.
- Open: a package price below Stripe's minimum ($0.50) is accepted by the form but Stripe Checkout will refuse it (HLD sets no minimum); a template's or category's slug stays as created when it is renamed; "Updated by" comes from the latest audit entry ("—" for seeded rows).
- `app:create-superadmin` still prints "Set up 2FA at the first login" and uses only min 8 for the password; the owner chose not to change it now.
- Next: 10.5 Dashboard, Messages and Transactions, after approval.

## Update 2026-12-15 — Admin 10.5 Dashboard, Messages, Transactions built (Opus 5.5, D-061, uncommitted)

- `/admin` works now, so the superadmin's login redirect no longer ends in a 404. 10.4 is uncommitted too.
- Open: dashboard ranges and transaction date filters use UTC days; the pages were tested with Pest only, not in a browser.
- Next: 10.6 checks (including a browser pass of the admin pages), then phase 11, after approval.

## Update 2026-12-15 — Admin 10.6 checks done (Sonnet 5.5, uncommitted)

- Phase 10 is complete. Admin pages checked read-only in Chrome; writes are covered by Pest only.
- AI Providers, Activity Logs and Settings are in the admin sidebar but have no routes yet (404); they are built in phase 11.
- Full "Test Before Pre-Production" gate (D-016) is not run: it belongs before production, not now.
- Next: phase 11 (Settings and maintenance, AI providers, error reporting and alerts, Activity Logs, admin 2FA), after approval.

## Update 2026-12-15 — Sidebar links enabled (Sonnet 5.5, uncommitted)

- My Tones and six admin items were still marked `comingSoon`, so they showed disabled in normal mode. Fixed and checked by clicking in Chrome.
- Phase 11 plan (11.1 Settings, 11.2 AI Providers, 11.3 error reporting and alerts, 11.4 Activity Logs, 11.5 admin 2FA, 11.6 checks) is proposed but NOT approved; the defaults asked about (PNG/JPG/WebP logos up to 2 MB, SVG refused; generation cost at least 1, signup bonus at least 0; API keys encrypted with Crypt) are not confirmed yet.
- The user dashboard at `/dashboard` is still an empty placeholder (no stat cards or Quick Generate); it is not in the phase 11 plan and needs a decision.

## Update 2026-12-15 — Admin area link (Sonnet 5.5, uncommitted)

- `AppSidebar.vue` and `UserMenuContent.vue` show "Admin area" for the superadmin. The HLD only names an "Admin Panel" button on the landing page (A4); check that button too in phase 11.6.
- Phase 11 is still waiting for approval (plan and defaults in the 2026-12-15 sidebar update above).

## Update 2026-12-15 — Checkout idempotency fix (Opus 5.5, uncommitted)

- The dev database was rebuilt around 08:54 UTC; reused payment ids made Stripe refuse every checkout. Fixed with D-062. The owner still has to try a test purchase.
- Local webhook: `stripe listen --forward-to localhost:8000/stripe/webhook --events checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,checkout.session.expired`. Without it, `payments:reconcile` adds the credits at most about 47 minutes after the checkout started (D-063).
- Phase 11 plan approved by the owner (2026-12-15): 11.1 Settings and maintenance (Sonnet 5.5), 11.2 AI Providers (Sonnet), 11.3 error reporting and alerts (Opus 5.5), 11.4 Activity Logs (Sonnet), 11.5 admin 2FA (Opus), 11.6 checks (Sonnet). Ask before each step.
- Approved defaults: PNG/JPG/WebP logos up to 2 MB, SVG refused; generation cost at least 1; signup bonus at least 0; API keys encrypted with Laravel Crypt.
- Next: 11.1. The user `/dashboard` is still a placeholder and needs its own step.

## Update 2026-12-15 — Phase 11.1 Settings done (Sonnet 5.5, uncommitted)

- Connected: `Admin\SettingsController`, `UpdateSiteSettings`, `MaintenanceReadOnly`, `ApplyConfiguredMailSender`, `SettingsTestMail`; `resources/js/composables/actions/adminSettings.ts` (`sendForm` added to `lib/http.ts`). Admin Settings sidebar link enabled. Details in D-064.
- Owner to do: `php artisan storage:link` (logo and favicon files are served from `/storage`), then try upload, Send test email (the queue worker must run) and Maintenance in the browser.
- Next: 11.2 AI Providers (Sonnet 5.5), 11.3 error reporting and alerts (Opus 5.5), 11.4 Activity Logs, 11.5 admin 2FA (Opus 5.5), 11.6 checks.

## Update 2026-12-16 — Phase 11.2 AI Providers done (Sonnet 5.5, uncommitted)
- Backend: `app/Domain/Providers/{AdminProviderPage,ManageProviders}.php`, `Exceptions/ProviderChangeRefused.php`, `ProviderController`, `ProviderRequest`, `ProviderModelRequest`, routes under `admin/providers`; front end `composables/actions/adminProviders.ts` is real (dev mock still registers under `/dev/ui`); sidebar link enabled. See D-065 (rollup job deliberately not built).
- Tests: `tests/Feature/Admin/AdminProvidersTest.php` (15).
- Next: 11.3 error reporting and alerts (Opus 5.5), 11.4 Activity Logs, 11.5 admin 2FA (Opus 5.5), 11.6 checks.

## Update 2026-12-16 — Phase 11.3 error reporting and alerts done (Opus 5.5, uncommitted)
- See D-066. Tests: `tests/Feature/Support/ErrorReportingTest.php` (20). 11.2 is committed (`787dfb4`).
- Next: 11.4 Activity Logs (Sonnet 5.5): connect `admin/ActivityLogs.vue` to `admin_activity_logs` and `error_logs` (`alert_sent` = `alerts_sent > 0`), enable the sidebar link; the alert email already points to its System Errors tab. Then 11.5 admin 2FA (Opus 5.5), 11.6 checks.
- 2026-12-16 also uncommitted: D-067 (config models in the UI) and D-068 (cURL streaming fix). Ask the user whether a real generation works now.
- 2026-12-16 also uncommitted: D-069 (users choose the AI model; tests in `tests/Feature/Generation/ModelChoiceTest.php`). Open: update the HLD lines listed in D-069 (owner's approval). Run `php artisan migrate` on any other database.
- 2026-12-16 also uncommitted: D-070 (every model that is on is active; choosing one is required). HLD lines for D-069/D-070 still need the owner's approval.
- 2026-12-16 also uncommitted: D-071 (output length, `config/output_lengths.php`, tests in `tests/Feature/Generation/OutputLengthTest.php`). The HLD now matches D-068 to D-071; the open HLD items above are done.
- 2026-12-16 also uncommitted: D-072 (failure messages in `GenerationEvents::FAILURES`, failed calls logged by `RunGeneration::logFailure`). The HLD (A6 U2, B2.2, C5.1, C6, C6.5) is updated for it.
- 2026-12-16 also uncommitted: D-073 (`TemplateSeeder` prompts without lengths). The dev database still has the old prompts, by the owner's choice.

## Update 2026-12-16 — 11.4, 11.5, Dashboard and 11.6 done (uncommitted)
- Phase 11 is built. See D-074 and the CURRENT_STATUS entry of the same date.
- Owner to try in the browser: Settings tabs, turning 2FA on and off, a new device, Google connect/unlink, Quick Generate on `/dashboard`.
- Open: HLD A2 lets unverified users delete their account, the route still requires `verified`; `resources/js/pages/Dashboard.vue` (starter placeholder) is now unused and can be deleted; `password-if-set` middleware is unused.
- The dev database's Gemini provider and model are off with no limits, so the form shows "No AI model available" (set up in Admin → AI Providers).
- `config/ai.php` has uncommitted edits (limits, concurrency, languages, fixed model id) not made as part of these steps; no code reads the new keys as far as searched.
- Next: Stage E (testing and hardening), after approval.
- 2026-12-16 D-075: `AiProviderSeeder` sets up all four models. Owner: add `GEMINI_API_KEY` to `.env`, then `php artisan db:seed --class=AiProviderSeeder`. Uncommitted.

## Update 2026-12-16 — My Tones connected (uncommitted)
- Next: the owner's browser testing, then Stage E.

## Update 2026-12-17 — mock UI removed (D-076, uncommitted)
- `/dev/ui/*` no longer exists; older notes about it are history.
- Next: Stage E (C9 gap check first), after approval.

## Update 2026-12-17 — C9 gap tests and race fixes (D-078, uncommitted)
- `tests/Concurrency` runs in separate processes against the test database (truncates; needs pcntl).
- Next, after approval: Playwright / Vue Test Utils / load test decisions, then the D-016 pre-production gate.
