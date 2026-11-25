# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Stage A (D-010). **A0 is complete and approved** (2026-11-26). **A1 Landing page** is in progress; **A1.1 is done (uncommitted):**

- `routes/dev.php`: `screen.landing` → `/dev/ui/landing` renders `public/Landing` with `MockLanding::page($state, $maintenance)`. States are `default|empty|error`; maintenance comes from the `PreviewPersona::ATTRIBUTE_MAINTENANCE` request attribute.
- `MockCatalog` now matches the landing design: 18 active templates (first 12 by `sort_order` = the design's cards) and 2 inactive. `activeCategories()` hides categories without active templates. The renamed "Google Ads Headlines" is updated in `MockContent` and `MockAdmin`.
- `types/pages/landing.ts`: `LandingPageProps`. `pages/public/Landing.vue` is a frame only (section anchors, prop counts).
- D-014 recorded the action-registry pattern for writes (first used in A1.6).
- Tests: `tests/Feature/Dev/LandingPreviewTest.php`. The A0.5 "empty route map" test became "index and tools stay out of the map".
- **A1.2 done (uncommitted):**
    - New components: `components/landing/LandingNavbar.vue`, `LandingHero.vue`, `HeroPreview.vue` (typing animation; reduced motion shows the finished text), shared `components/MaintenanceBanner.vue`, `components/NavButton.vue` (link, or disabled "Coming soon" via `useNavTarget`), `composables/useActiveSection.ts` (IntersectionObserver plus `scrollToSection()`).
    - `lib/landing.ts` has `landingAuthLinks()`: guest Login/Get Started (register, or login when registration is off or maintenance is on); signed-in Go to Dashboard, admins Admin Panel, hero → `/generate`.
    - `lib/navigation.ts` now matches the path and keeps the query string (`/auth?mode=login` → `/dev/ui/auth?mode=login`).
    - `AppLogo` accepts `name` and `tone="brand"`.
    - The mock maintenance message is now the design's text.
- **A1.S done (uncommitted), production safety (D-015):**
    - `bootstrap/app.php` gate (local + flag + file exists, no `App\Dev` import; `PreviewGate` removed).
    - `app.ts`: own page resolver excluding `pages/dev/**` in production builds; `resources/js/dev/bootstrap.ts` loaded via `import.meta.glob` behind DEV.
    - `.preview-only-paths`, `scripts/verify-build.mjs`, `app/Console/Commands/VerifyProduction.php` (`php artisan app:verify-production`).
    - The `production-artifact` job in `.github/workflows/tests.yml`.
    - Preview feature tests use `withoutVite()`; the preview needs the Vite dev server (`composer run dev`).
    - New tests: `tests/Feature/Dev/PreviewGateTest.php`, `tests/Feature/Console/VerifyProductionTest.php`.
- **A1.3 done (uncommitted):** reusable `components/landing/LandingSection.vue` (anchor id, 96/64px spacing, `tone` base|surface) and `LandingSectionHeader.vue` (eyebrow, H2, subtitle), plus `LandingFeatures.vue` (8 static cards, 4/2/1 columns) and `LandingHowItWorks.vue` (5 steps; horizontal connector on desktop, 3+2 grid on tablet, vertical timeline on mobile). Steps show a number badge without an icon, following the design (the HLD text mentions an icon). `Landing.vue` keeps placeholders only for templates, pricing, about and contact.
- **A1.4 done (uncommitted):** `components/landing/LandingTemplates.vue` (chips filter in the browser, first 12 plus "Show all templates (n)", empty state, error state whose Retry partially reloads `categories,templates,templatesError`) and `TemplateCard.vue` (whole card is a link via `useNavTarget`, disabled "Coming soon" while `/generate` and `/auth` have no preview). `lib/templateIcons.ts` maps the template icon **name** to a Lucide component (fallback FileText); the A10 admin icon picker must offer this same list. `lib/landing.ts` gained `LANDING_TEMPLATE_LIMIT`, `filterTemplatesByCategory()` and `templateHref()` (guest → `/auth?mode=login&intended=<encoded /generate?template=slug>`).
- **Standing rules recorded:** D-016 (Test Before Pre-Production gate and report) and D-017 (never purchase, configure or deploy; explain and wait for approval). Both are also in `CLAUDE.md`.
- Earlier context (A0): two-lock preview gate, persona middleware, mock classes, preview index/toolbar, isolation guards (lint, arch, sentinel), preview-aware nav, CI with MySQL. See DECISIONS D-010–D-014.
- **The user must have `PREVIEW_UI_ENABLED=true` in `.env`** to see `/dev/ui`.

## Next steps (each needs user confirmation via modal first)

A1 steps (approved 2026-11-26):

1. ~~**A1.2 Navbar and hero:**~~ done. Was: sticky navbar (transparent → solid on scroll, IntersectionObserver active section, mobile sheet, theme toggle, CTAs by persona: guest Login/Get Started, signed-in Go to Dashboard/Admin Panel; links via `useNavTarget`), hero (copy, CTAs, animated HTML/CSS preview, reduced-motion), maintenance banner. Read HLD A4.2 §1–2 and the landing PDF p1/p4/p7/p19.
2. ~~A1.3 Features and How it works~~ done.
3. ~~A1.4 Templates section~~ done.
4. **A1.5 Pricing** (next; ask in the modal first): package cards (credits, price, derived per-credit line, Highlighted badge "Best value for most"), CTA by visitor (guest → register with `intended=/billing?package={id}`; unverified → warning toast; verified → `/billing?package={id}`; maintenance → disabled "Purchases are paused during maintenance"), free-credits note, Stripe test-mode note, empty and error states. Read HLD A4.2 §6 and the landing PDF p2–p3.
5. A1.6 About, Contact (first D-014 action), Footer, Terms/Privacy dialogs.
6. A1.7 SEO head, tests, review.

Stage E items from D-012 (build exclusion, `verify-build.mjs`, `composer verify:production`, `artisan app:verify-production`, classmap exclusion) are **not** part of A0.

## Useful facts

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
