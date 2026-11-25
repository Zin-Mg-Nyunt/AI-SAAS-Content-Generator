# Handoff

_Last updated: 2026-11-25_

## Where work stopped

Phase 0, step 0.1 (switch to MySQL) is done and verified. Step 0.2 is next. The project documentation (CLAUDE.md, docs/DECISIONS.md, docs/CURRENT_STATUS.md, docs/HANDOFF.md) was just created. Nothing is committed.

## Done so far

- Discovery: full HLD v0.7 and all UI-Template PDFs reviewed; 13-phase plan approved (see `docs/CURRENT_STATUS.md`).
- Step 0.1:
  - `.env.example`: `DB_CONNECTION=mysql`, host `127.0.0.1:3306`; database name/user edited by the user (`AI_Content_Generator`).
  - `phpunit.xml`: `DB_CONNECTION=mysql`, SQLite `:memory:` line removed, so tests use the `.env` database (D-002).
  - `config/database.php`: unchanged (already utf8mb4 / `utf8mb4_unicode_ci`).
  - The user's `.env` now has `DB_CONNECTION=mysql`; verified with `migrate:status`.
- `.gitignore`: `/CLAUDE.md` removed so CLAUDE.md is tracked (AGENTS.md stays ignored).

## Next steps (in order, each needs user confirmation via modal first)

1. Propose step 0.2 (design tokens + fonts + theme before first paint). Read only the Design System PDF tokens: run `pdftotext -layout` on `UI-Template/Design_System — AI Content Generator SaaS.pdf`. Its "shadcn-vue theme variables" block lists the exact `:root` and `.dark` values. Also look at the current `resources/css/app.css` and `resources/views/app.blade.php`.
2. Continue with steps 0.3–0.6.

## Useful facts

- Starter kit already ships shadcn-vue components in `resources/js/components/ui/` (sidebar, sheet, dialog, sonner, etc.) and layouts in `resources/js/layouts/`. Reuse them.
- Build scripts use Vite+ (`vp build`); check with `npm run build`.
- Remember that the tests reset the shared dev database (D-002).
