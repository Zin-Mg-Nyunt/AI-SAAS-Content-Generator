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
- Earlier context (A0): two-lock preview gate, persona middleware, mock classes, preview index/toolbar, isolation guards (lint, arch, sentinel), preview-aware nav, CI with MySQL. See DECISIONS D-010–D-014.
- **The user must have `PREVIEW_UI_ENABLED=true` in `.env`** to see `/dev/ui`.

## Next steps (each needs user confirmation via modal first)

A1 steps (approved 2026-11-26):

1. ~~**A1.2 Navbar and hero:**~~ done. Was: sticky navbar (transparent → solid on scroll, IntersectionObserver active section, mobile sheet, theme toggle, CTAs by persona: guest Login/Get Started, signed-in Go to Dashboard/Admin Panel; links via `useNavTarget`), hero (copy, CTAs, animated HTML/CSS preview, reduced-motion), maintenance banner. Read HLD A4.2 §1–2 and the landing PDF p1/p4/p7/p19.
2. A1.3 Features and How it works.
3. A1.4 Templates section (chips, 12 + Show all, persona links, empty/error with partial-reload retry).
4. A1.5 Pricing.
5. A1.6 About, Contact (first D-014 action), Footer, Terms/Privacy dialogs.
6. A1.7 SEO head, tests, review.

Stage E items from D-012 (build exclusion, `verify-build.mjs`, `composer verify:production`, `artisan app:verify-production`, classmap exclusion) are **not** part of A0.

## Useful facts

- Run `npx vp fmt` **without file arguments**: passing explicit paths ignored the project's single-quote setting (seen in A0.5).

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
- Existing preview: `/dev/ui` and `/dev/ui/admin` (`components/dev/UiPreviewContent.vue`); A0 extends this.
