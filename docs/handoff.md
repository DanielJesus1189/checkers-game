# Handoff - Phase 5 (Administration) - API

## 1) Goal
- Goal: "Phase 5 - Administration" (API side only).
- Files/skills to load first:
  - `AGENTS.md` (root), `api/AGENTS.md`
  - `.agents/skills/checkers-phase-workflow/SKILL.md` (+ `references/phases.md`, `references/defaults.md`)
  - `.agents/skills/checkers-api-laravel/SKILL.md` (+ `references/`)
  - `.agents/skills/checkers-payment-gateway/SKILL.md` (ledger context)
  - `.agents/skills/checkers-project-overview/SKILL.md`
  - `docs/progresso.md`, `docs/contrato-api.md`, `docs/modelo-dados.md`, `docs/decisoes.md`

Rules (repeat): do not run git commit or any git write command. Do not add dependencies. Do not edit Boost-managed files (api/AGENTS.md, api/CLAUDE.md, api/.agents/skills, api/.claude/skills). Only implement Phase 5 API; no frontend/WebSocket changes beyond notes.

## 2) Status table (tasks 1-9)
| Task | Status |
|---|---|
| 1. Data model (admin_logs, user block/note fields, AdminAction enum, AdminLog model/factory, AdminLogger) | done |
| 2. User management (admin routes under /api/admin/users..., list/detail/block/unblock/role/delete/restore/note, logging, safeguards) | done (core implemented; some edge cases like “last active admin” checks may need tightening) |
| 3. System settings (GET/PUT /api/admin/settings, validation, fee_percent locked, SettingsService extended, logging) | done (basic) |
| 4. Statistics/metrics (GET /api/admin/stats) | partial (stub only) |
| 5. Financial audit ledger (GET /api/admin/ledger, export, reconciliation, GET /api/admin/transactions/{id}) | partial (stubs; show implemented) |
| 6. Moderation/audit trail (GET /api/admin/logs, user admin note) | done (logs index + note done; append-only enforced by no update/delete routes) |
| 7. Tests (Pest feature tests for Phase 5) | not started (existing UsersAuthorization/Settings/UserPolicy adjusted/passed; full Phase 5 suite not written) |
| 8. Seeders (admin logs, blocked/deleted demo users) | not started |
| 9. Docs/progress/skill refs updates | not started |

## 3) Partial / not started details
### Task 4 (done, basic)
- Implemented `app/Services/StatsService.php` and wired into `AdminStatsController@index` with `from/to` (default last 30 days), caching (60s keyed by range). Returns users/games/economy/tournaments/top lists (basic aggregates). May need refinement (active users definition, exact fields) to match prompt tests exactly.

### Task 5 (partial, improved)
- `AdminLedgerController@index`: filters include `type,status,user_id,game_id,tournament_id,date_from,date_to,amount_min,amount_max`, totals for completed set, uses `TransactionAdminResource` (includes user nickname/email). Basic CSV export (chunked) and reconciliation now checks (a) wallet sum vs balance and (b) balance_after chain coherence per user (first break reported). Still missing: full (c),(d) checks, more streaming/CSV details if specified, and any additional filters from prompt not yet covered.
- Files: `api/app/Http/Controllers/AdminLedgerController.php`, `api/app/Http/Resources/TransactionAdminResource.php`.

### Task 7 (not started)
- Missing: Pest feature tests per prompt (authz matrix for all admin routes, users flows + safeguards + logs, settings rules + logs + public reflection, stats numbers/caching, ledger filters/totals/export/reconciliation behaviors, logs filters/append-only).
- Next concrete step: start with a narrow feature test file (e.g. `AdminUsersTest.php`) using factories and patterns from existing tests.

### Task 8 (not started)
- Missing: seeders for admin log entries, blocked users, soft-deleted users with reasons (for Phase 8 demo data).
- Files: `api/database/seeders/*` (add/update), call from `DatabaseSeeder.php`.

### Task 9 (not started)
- Missing: update `docs/contrato-api.md`, `docs/modelo-dados.md`, `docs/decisoes.md`, `docs/progresso.md`, and skill refs (`checkers-phase-workflow/references/phases.md`, `checkers-api-laravel`, `checkers-websocket-server` notes about blocked users/internal verify behavior) as specified.

## 4) Files created/modified so far (key ones)
Created:
- `api/app/AdminAction.php`
- `api/database/migrations/2026_11_29_192255_add_admin_block_fields_to_users_table.php` (edited to add blocked_at/blocked_reason/blocked_by/admin_note)
- `api/database/migrations/2026_11_29_192502_create_admin_logs_table.php`
- `api/app/Models/AdminLog.php`
- `api/database/factories/AdminLogFactory.php`
- `api/app/Services/AdminLogger.php`
- `api/app/Http/Controllers/AdminSettingsController.php`
- `api/app/Http/Controllers/AdminLogController.php`
- `api/app/Http/Controllers/AdminStatsController.php` (stub)
- `api/app/Http/Controllers/AdminLedgerController.php` (stub)
- `api/app/Http/Resources/AdminUserResource.php`
- `api/app/Http/Resources/AdminLogResource.php`
- `api/app/Http/Requests/AdminBlockUserRequest.php`
- `api/app/Http/Requests/AdminUpdateUserRoleRequest.php`
- `api/app/Http/Requests/AdminUpdateUserNoteRequest.php`

Modified:
- `api/app/Models/User.php` (fillable/casts for admin fields + blockedBy relation)
- `api/app/Http/Controllers/UserController.php` (admin user management methods + logging; route params changed to userId)
- `api/routes/api.php` (admin routes under /api/admin for users/settings/logs/stats/ledger; removed old admin users under /api/users)
- `api/tests/Feature/UsersAuthorizationTest.php` (updated for new admin routes)
- `api/app/Services/SettingsService.php` (added game_clock_seconds/reconnect_grace_seconds to defaults/public)
- `docs/handoff.md` (this file)

## 5) Decisions already made / deviations
- Admin user routes moved to `/api/admin/users...` (replacing previous `/api/users` admin-only index/store/destroy). Self show/update still available via existing `/api/users/{id}` route group with policy (self or admin). Tests updated accordingly.
- `AdminLogger` uses model mass assignment; `AdminLog` has `$fillable` including `admin_id`.
- Settings: `fee_percent` is read-only in admin update; extra editable keys `game_clock_seconds`, `reconnect_grace_seconds` supported via SettingsService/config defaults.
- Stats/Ledger controllers currently return minimal stubs to keep routes working; full logic pending (documented in Task 4/5).
- All existing tests pass after changes (153 passed).

## 6) Failing/skipped tests
- None currently failing (full suite: `cd api && php artisan test --compact` => 153 passed). Re-run after further changes.

## 7) Commands to run
- From repo root:
  - Setup/migrate/seed: `cd api && php artisan migrate:fresh --seed`
  - Route check: `cd api && php artisan route:list --path=api/admin`
  - Narrow tests: `cd api && php artisan test --compact --filter=UsersAuthorization` (or other filters)
  - Full suite: `cd api && php artisan test --compact`
  - Pint (dirty): `cd api && vendor/bin/pint --dirty --format agent`

## 8) Ready-to-paste continuation prompt
Continue Phase 5 from docs/handoff.md. Load the project skills, read the handoff first, then finish the pending tasks (implement StatsService + AdminStatsController, implement ledger listing/export/reconciliation + TransactionAdminResource, add Phase 5 Pest tests, add seeders, update docs/contrato-api/modelo-dados/decisoes/progresso and skill refs), run verification (migrate:fresh --seed, route:list api/admin, full test suite, Pint) and give the final report.

Rules (repeat): do not run git commit or any git write command. Do not add dependencies. Do not edit Boost-managed files (api/AGENTS.md, api/CLAUDE.md, api/.agents/skills, api/.claude/skills). All admin routes under /api/admin with auth:sanctum + not-blocked + role:admin; only wallet changes via WalletService; follow existing conventions.
