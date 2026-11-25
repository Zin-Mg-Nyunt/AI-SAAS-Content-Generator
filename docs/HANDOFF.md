# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Phase 0, steps 0.1 and 0.2 are done. Step 0.3 (layouts) is next and needs a proposal + user approval.

## Done so far

- 0.1 (committed in `0c38ff6`): MySQL in `.env.example` and `phpunit.xml`; project docs created; CLAUDE.md tracked.
- 0.2 (uncommitted): `resources/css/app.css` now has the Wordcraft tokens for light/dark, plus status tokens (`success|warning|danger|info|neutral` and `*-soft`), `link`, `subtle-foreground`, and a radius scale of sm 6 / md 8 / lg 12 / xl 14. Fonts: Inter and Noto Sans Myanmar via the existing `bunny()` loader in `vite.config.ts` (no @fontsource). `:lang(my)` applies the Burmese font with line-height 1.9. `app.blade.php` pre-paint background colours were updated. The existing cookie-based theme handling is kept; the per-user `users.theme` column comes in Phase 5.

## Next steps (in order, each needs user confirmation via modal first)

1. Propose step 0.3: PublicLayout, UserLayout and AdminLayout. Sidebar is 248px on desktop, 68px icons-only on tablet, a sheet on mobile; top bar is 60px (56px on mobile). Reuse `resources/js/components/ui/sidebar` and the existing `layouts/app/*`. Specs: Design System PDF "App shell anatomy"; screenshots: the User/Admin Application Page PDFs.
2. Continue with steps 0.4–0.6.

## Useful facts

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Remember that the tests reset the shared dev database (D-002).
