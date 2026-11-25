# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Phase 0, steps 0.1–0.3 are done (0.3 not yet committed). Step 0.4 (shared components) is next and needs a proposal and user approval.

## Done so far

- 0.1 and 0.2 committed (`0c38ff6`, `613d792`): MySQL config, project docs, Wordcraft tokens, Inter and Noto Sans Myanmar fonts.
- 0.3 (uncommitted), app shells:
    - `components/ui/sidebar`: width 248px, icon rail 68px. Mobile sheet below 640px (`isMobile`), forced icon rail at 640–1023px (`isTablet` in `SidebarProvider.vue`), `sm:` instead of `md:` in `Sidebar.vue`.
    - `NavItem.comingSoon`: items for pages that aren't built yet are greyed out and not clickable (`NavMain.vue`). Remove the flag as each page is built.
    - `AppSidebar.vue` (6 user items), new `AdminSidebar.vue` (9 admin items, "Admin" badge, Back to my workspace).
    - `AppSidebarHeader.vue` is now the top bar: title from the layout `title` prop or the last breadcrumb, `CreditsChip`, `ThemeToggle`, and `NavUser` (now a top-bar dropdown). The admin variant shows the Stripe Test Mode chip.
    - `CreditsChip` / `SidebarCreditsCard` read `page.props.credits` (typed in `types/global.d.ts`) and stay hidden until Phase 3 shares it. `stripeTestMode` is shared in Phase 9.
    - Layouts: `AppLayout` (user, max width 1240px), new `AdminLayout` (1320px), new `PublicLayout`. `app.ts` routes `admin/*` → AdminLayout and `public/*` → PublicLayout. Progress bar colour is `#4F46E5`.
    - `NavFooter.vue` and `AppLogoIcon.vue` are now unused by the shell (`AppLogoIcon` is still used by the auth layouts until Phase 2).

## Next steps (in order, each needs user confirmation via modal first)

1. Propose step 0.4: StatusBadge (always icon + word; the statuses are in the Design System PDF "Status badges (catalog)"), StatCard, EmptyState, PageHeader, toast durations (5s, errors 8s).
2. Then 0.5 (config files) and 0.6 (smoke test, Pint, build).

## Useful facts

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Remember that the tests reset the shared dev database (D-002).
