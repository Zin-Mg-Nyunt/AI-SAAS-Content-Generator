# Handoff

_Last updated: 2026-11-26_

## Where work stopped

Stage A (D-010). **A0–A4 are approved.** A5 Generate workspace is approved (A5.1–A5.6; A5.3 engine on Opus 5.5); **A5.1 is committed; A5.2 is done (uncommitted)**; next is **A5.3 generation engine (Opus 5.5)** after the user confirms in the modal.

- A5.1: `types/pages/generate.ts` (`CategoryChip`, `GeneratePageProps`: categories, options, selectedTemplateId, activeGeneration, lastCompleted, lastDidNotComplete); `app/Dev/Mock/MockGenerate.php` (states default, queued, streaming, completed, did-not-complete; `?template=` slug preselects); route `screen.generate` → `user/Generate`. `components/generate/TemplateBrowser.vue` (search, category chips, grouped list; `focusSearch()` exposed), `lib/templates.ts` (`filterTemplates`, `groupByCategory`). Page: desktop sticky pane + workspace; below lg a "Choose template" field opens a left `Sheet`; `?browse=templates` opens the sheet (phones) or focuses search (desktop). Workspace placeholder until A5.2. Design deviation: the browser is a bordered pane inside the page padding, not edge-to-edge.
- A5.2: `composables/useGenerationForm.ts` (shared by Quick Generate and the Generate page: fields, counter, block reason, validation, `submit()` → `useGenerationActions().start`); `components/generate/WorkspaceForm.vue` (template comes from the browser via `templateId` prop; prompt, tone, language, Generate, block reason). Generate page: workspace card (template header + form) and the empty output panel; available credits from the shared `credits` prop. "Change template" reads "Change" below sm.
- Plan: A5.4 installs `@tiptap/vue-3`, `@tiptap/starter-kit`, `dompurify` (approved D-004).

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
- **Open gap (HLD A6):** the top-bar credits chip should link to Billing; it is a plain span. Propose making it a link when Billing (A7) has a preview.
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

A5 steps (approved 2026-11-26):

1. ~~A5.1 page + template browser~~ done.
2. ~~A5.2~~ done. Was: Workspace form: prompt + counter, tone, language, Generate with cost; shared block reasons (`lib/quickGenerate.ts`). Design p6, p15.
3. **A5.3 (next, Opus 5.5)** Shared generation engine: queued polling every 2 s + Cancel, EventSource with Last-Event-ID and seq dedupe, completed / incomplete / failed / cancelled, resume from `activeGeneration`; D-014 transport + preview mock (prompt words "cutoff" / "fail").
4. A5.4 Output panel: animated logo, live Markdown, auto-scroll; Completed TipTap editor with explicit Save, unsaved prompt, Copy, Export TXT, Open in History, New generation; Incomplete amber notice; Failed clears; did-not-complete toast. Install TipTap + DOMPurify.
5. A5.5 Dashboard Quick Generate on the same engine.
6. A5.6 Tests, Chrome review (phone/tablet, both themes), user review.

## Useful facts

- **Dev-server crash fixed (2026-11-26, Opus 5.5):** the Inertia v3 Vite plugin evaluates `app.ts` in Node for the SSR warm-up, and the preview bootstrap called `document` there, which crashed Vite. `composer run dev` kept restarting it, so the browser reload-looped every ~8 s. Fix: `import.meta.env.DEV && !import.meta.env.SSR` in `app.ts`, plus a `document` guard in `mountPreviewToolbar.ts`. **Lesson:** builds and tests never start the dev server, so after changing `app.ts` or preview bootstrap code, confirm the dev server stays up. **If the user's `composer run dev` is running (`public/hot` exists), never start a second Vite:** on exit it deletes `public/hot`, which breaks the user's preview (this happened in A2.4; restored to `http://127.0.0.1:5173`). Check through the user's server instead (pages load, Boost `browser-logs` show no `[vite] server connection lost`). Only when no dev server runs, use `timeout 30 npx vp dev --port 5199` (exit 124 = stayed up). Do browser reviews against the dev server, not only the production build.

- **Inertia SSR in dev (2026-11-26):** Inertia v3 renders pages through Vite's dev SSR automatically while the Vite dev server runs (`public/hot` exists), so the Blade `<x-inertia::head>` fallback only appears without it. Tests that inspect raw HTML head output must disable SSR (`config(['inertia.ssr.enabled' => false])`, see `LandingPreviewTest`). **Stage C task:** production must disable Inertia SSR explicitly. `config/inertia.php` has `ssr.enabled => true` by default and HLD C1 says no SSR on the droplet; decide the switch via env (e.g. `INERTIA_SSR_ENABLED=false`) when building the backend.

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
