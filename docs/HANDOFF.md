# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Stage A (D-010). **A0 and A1 are approved** (A1 on 2026-11-26). **A2 Auth page is in progress; A2.1 is done (uncommitted):**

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
- The starter-kit `/login` and `/register` pages are untouched (real Fortify, used for dev login) until Stage C/D.
- Earlier work: A0 (preview gate, mocks, toolbar, isolation guards), A1.S (production artifact safety, D-015), A1 landing page (D-018 maintenance pricing), standing rules D-016/D-017.
- **The user must have `PREVIEW_UI_ENABLED=true` in `.env`**; mock actions and the toolbar need the Vite dev server (`composer run dev`).

## Next steps (each needs user confirmation via modal first)

A2 steps (approved 2026-11-26):

1. ~~A2.1 frame~~ done.
2. ~~A2.2 Log in + Register~~ done. Was: Google button (D-014 action), login form (email, password with show/hide, Remember me, Forgot password link), banner for `errors.email` (invalid, throttled) and `notice` (suspended plus the support email); register form (name, email, password with the 8+ hint, confirm, Terms/Privacy checkbox reusing `LegalDialog`), field errors, the "Registration is currently closed" card when `!registration_enabled || maintenance.enabled` (G-20). Sending through new D-014 auth actions with dev mocks. Design p1–p7, p19.
3. ~~A2.3~~ done. Was: Forgot → check inbox; Reset → expired / password-updated toast; verification-expired with Resend; Google link. Design p8–p14.
4. **A2.4 (next; ask in the modal first)** Admin 2FA setup (QR, key, OTP, step 2 recovery codes Copy/Download/checkbox) and challenge (code / recovery code, attempts, Log out). Design p15–p18.
5. A2.5 Tests, Chrome visual check (all widths, both themes), user review.

## Useful facts

- **Dev-server crash fixed (2026-11-26, Opus 5.5):** the Inertia v3 Vite plugin evaluates `app.ts` in Node for the SSR warm-up, and the preview bootstrap called `document` there, which crashed Vite. `composer run dev` kept restarting it, so the browser reload-looped every ~8 s. Fix: `import.meta.env.DEV && !import.meta.env.SSR` in `app.ts`, plus a `document` guard in `mountPreviewToolbar.ts`. **Lesson:** builds and tests never start the dev server, so after changing `app.ts` or preview bootstrap code, check `timeout 30 npx vp dev --port 5199` stays up (exit 124) with no errors. Do browser reviews against the dev server, not only the production build.

- **Inertia SSR in dev (2026-11-26):** Inertia v3 renders pages through Vite's dev SSR automatically while the Vite dev server runs (`public/hot` exists), so the Blade `<x-inertia::head>` fallback only appears without it. Tests that inspect raw HTML head output must disable SSR (`config(['inertia.ssr.enabled' => false])`, see `LandingPreviewTest`). **Stage C task:** production must disable Inertia SSR explicitly. `config/inertia.php` has `ssr.enabled => true` by default and HLD C1 says no SSR on the droplet; decide the switch via env (e.g. `INERTIA_SSR_ENABLED=false`) when building the backend.

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
