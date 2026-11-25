# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Phase 0, steps 0.1–0.4 are done (0.4 not yet committed). Step 0.5 (config files) is next and needs a proposal and user approval.

## Done so far

- 0.1–0.3 committed (`0c38ff6`, `613d792`, `096333f`): MySQL, docs, design tokens, fonts, user/admin/public shells.
- 0.4 (uncommitted):
    - `lib/statuses.ts`: the status catalog (generation, payment, ledger, account, health, message, errorLevel), each mapped to a label and a tone. `StatusBadge.vue` (`domain`, `status`, optional `label`) renders a dot and a word.
    - `StatCard.vue`, `EmptyState.vue`, `PageHeader.vue` (actions slot). `Heading.vue` is kept for the settings pages until Phase 5.
    - Toasts: `ui/sonner/Sonner.vue` defaults to bottom-right with a 5 s duration; `lib/flashToast.ts` exports `ERROR_TOAST_DURATION_MS = 8000` for errors.
    - Local-only preview: `/dev/ui` (user shell) and `/dev/ui/admin` (admin shell), registered in `routes/web.php` only when `app()->isLocal()`. Pages: `pages/dev/UiPreview.vue`, `pages/admin/dev/UiPreview.vue`, `components/dev/UiPreviewContent.vue`. Test: `tests/Feature/DevUiPreviewTest.php` (404 outside local). **Remove all of it in Phase 12.**
    - `vite.config.ts`: the HLD file is in `fmt.ignorePatterns`.

## Next steps (in order, each needs user confirmation via modal first)

1. Propose step 0.5: `config/ai.php` (`max_model_calls_per_request` = 1, driver registry, Gemini model `max_output_tokens`/thinking from env) and `config/generation.php` (HLD Part E starting values and C5 timeouts: 150 < 170 < 180 < 240). Also check `config/queue.php` database `retry_after` = 240. Read HLD Part E, C4.2 and C5 only.
2. Then 0.6 (config smoke test, Pint, build) to close Phase 0.

## Useful facts

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Tests run on `AI_Content_Generator_test` (D-009); dev data is safe.
