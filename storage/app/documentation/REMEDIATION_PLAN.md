# WatchTowerX — Remediation Plan Tracker

Source plan: audit of app + deployed DB (flicker fix, history-preserving data, permissions, upgrades).
Last updated: 2026-11-19 · Head: `cf4f41c` · Suite: 252 tests passing · `composer audit` 0 · `npm audit --omit=dev` 0

Legend: `[x]` done · `[~]` in progress · `[ ]` open · `[-]` dropped / superseded

## Status at a glance

| Part | Scope | Status |
|------|-------|--------|
| 0 | Make test suite runnable | ✅ Done |
| 1 | Guard rails + security patch updates | ✅ Done (1 item open: H5) |
| 2 | Permissions — single source of truth | ✅ Done |
| 3 | Restore & label lost history | ✅ Done |
| 4 | Beacon status flicker (A–E) | ✅ Done |
| 5 | Major upgrades (Laravel 13, Inertia 3, Tailwind 4…) | ✅ Done |
| 6 | Lossless `health_logs` slimming + compression | 🔄 In progress (2/9) |
| 7 | Derived rollups for fast reads | ⏳ Not started |
| 8 | Remaining backlog | 🔄 Security items mostly done; rest open |

Decisions: combined HTTP+beacon status · 2-miss debounce · data fixes as migrations · restore backups to live tables ·
block hard delete when history exists · slim all health_logs + compress · prod PHP ≥ 8.4 · upgrade everything incl. Tailwind 4 ·
separate MySQL test DB · CSRF bypass removed · unenforced permissions removed (reversible).

Data principle: raw history is never deleted; derived data is rebuildable; every transform is verified, idempotent, resumable.

---

## Part 0 — Test suite runnable ✅
- [x] Dedicated MySQL test DB `watchtowerx_testing` (replaced the SQLite / `SHOW INDEX` fix) — `33999ee`, `006607a`, `c3a4078`
- [x] Pin `is_active` in BeaconTest — `8301bfa`
- [x] ScheduledTasksTest redirects — `a1ae64a`
- [x] ExampleTest guest redirect — `bea4f76`
- [x] `Http::preventStrayRequests()` — `484d9ff`
- [x] Factories: HealthLog, BeaconError, StatusLog — `e02d7a5`, `f799da4`, `90867fa`

## Part 1 — Guard rails + security patches ✅
**1a Guard rails**
- [x] H1 Artisan allowlist on execute / store / update + UI select — `008c0b6`, `91c7001`, `066f877`
- [x] H2 Only allowlisted, non-deleted tasks scheduled — `0815b7a`
- [x] H3 Block force delete when history exists — `4d6fbe9`
- [x] H3 FKs → RESTRICT (status_logs, errors, beacon_errors, active_logs, health_logs) — `257a0f9` … `3f56abe`
- [x] H4 `logs:clean-status` needs `--force`, refuses in prod — `5e116b9`
- [x] `DB::prohibitDestructiveCommands()` in production — `a741bb3`
- [ ] **H5 Make `2026_01_23_204331_create_health_logs_table` (still `dropIfExists` in `up()`) and `2026_01_23_203547` api_token migration idempotent**

**1b Security patches**
- [x] laravel/framework 12.73, guzzle/psr7, commonmark/flysystem, symfony — `b60ba53` … `9890356`
- [x] npm in-range updates + audit fix — `ce2e2e1` … `0f22132`
- [x] `security-audit` / `audit:prod` scripts — `8c7cbb3`

## Part 2 — Permissions ✅
- [x] `App\Enums\Permission` — `7f323c7`
- [x] Seeder from enum — `010f259`
- [x] Ensure-permissions data migration (fixes mailbox 500s) — `40a6a86`
- [x] `BasePolicy::allows()` (denies instead of throwing) — `4dc879b`
- [x] All 12 policies on the enum — `d869d85` … `41d6b20`
- [x] Dedicated perms: restore/force delete, token regeneration, exports, role-permission sync, role assignment, alert contacts, telegram activity — `2a1d318` … `46c3268`
- [x] SharePermissions via Gate; no longer bypassed in tests — `e85230c`, `7f32a8c`
- [x] Settings / dashboard / email-test gates — `d5c2b87`, `1437457`
- [x] Tests: no string literals, role × ability matrix — `02cb726`, `8317f87`
- [x] Docs rule — `337ed5a`
- [x] Remove 21 unenforced permissions (reversible `down()`) — `cd8991e`
- [x] `admin:ensure-permissions` uses the enum — `5c53cf4`

## Part 3 — History restore ✅
- [x] Restore 35,620 status-log rows (systems 19, 33, 34); backups untouched — `270e428`
- [x] Restore 7 active-log rows — `7869279`
- [x] Backfill `status_logs.source` where certain (PK-range walk) — `1f1cf67`
- [x] Resolve beacon error event rows — `5a418d9`, `1d8a8ba`
- [x] Normalise status vs `is_online` — `5956809`
- [ ] Drop `*_backup_2026072x` tables — **needs separate explicit approval; not planned**

## Part 4 — Beacon flicker ✅
**A Stop dropping beacons**
- [x] Lock system row first; retry on deadlock; single update; uptime outside txn — `c15e20b`, `aedffd2`, `1e0cfb8`, `71dfb9c`
- [x] `/v1/report` outside web middleware; per-token rate limit — `e44ed60`, `e49b491`

**B Debounce + alerting**
- [x] Global threshold in ConfigService — `d45b6ff`
- [x] Miss counter on silence row; 2-miss confirm; locked re-check; pending state — `61bae9c`, `b9b3266`, `5be70ed`, `c8337c9`
- [x] Close silence on beacon; recovery alert only after confirmed silence — `ec632eb`, `295aa9c`, `43ace16`
- [x] Legacy silence miss estimate; uptime counts confirmed silences only — `8fff0ae`, `5c82f37`

**C Combined status**
- [x] `http_online` / `beacon_online`, per-silence `last_alert_sent_at` — `600f8e5`, `fa49d75`
- [x] `recomputeOverallStatus()` + writers refactored — `740e85e` … `8869376`
- [x] Alerts skip if recovered; overall status in messages — `4c52288`, `732a33b`
- [x] UI signal badges; beacon-only uptime — `f1293f8`, `9441a3d`, `4839be8`

**D State hygiene**
- [x] activate/deactivate reset, activeLogs FK, TimezoneService namespace, observed interval warning — `a178543`, `d2ccb75`, `f8d059c`, `b126f08`

**E Tests** — [x] silence / beacon / hybrid / activation / uptime / guard tests added alongside the fixes

## Part 5 — Major upgrades ✅
- [x] PHP `^8.4`, platform pinned 8.4.1 — `14a71be`, `3500f14`
- [x] Laravel 13 + tinker 3, Pest 5, spatie/permission 8, Inertia 3 — `ed08622`, `64ce510`, `658167b`, `bd50e8f`
- [x] sanctum, pail, pint, sail, browsershot, ziggy, symfony/yaml 8 — `05762c6` … `ea7d1d2`
- [x] vue-datepicker 14, concurrently 10 — `8bb249f`, `5159ff9`
- [x] Tailwind 4 (upgrade tool + class renames; screenshots ≤0.1% diff) — `7a69a66` … `115875b`
- [x] Remaining in-range npm updates — `02f39f6` … `e4aff13`
- [x] Docs tech stack — `725ac2c`
- [x] Audits: composer 0, npm prod 0

## Part 6 — Lossless `health_logs` slimming 🔄
Measured on 50k recent rows: 2,940 → **326 bytes/row (−89%)** with nulls dropped + static facts moved + `KEY_BLOCK_SIZE=4`.
Static paths: `runtime`, `security.file_permissions`, `cache.driver`, `database.driver`, `database.connections_max`.
Null keys stripped from associative arrays only (lists untouched). `agent_snapshot_id IS NULL` = original full payload.

- [x] Create `monitored_system_agent_snapshots` (FK RESTRICT, unique system+hash) — `cfd19ad`
- [x] Add `health_logs.agent_snapshot_id` (INSTANT, no index/FK) — `cf4f41c`
- [~] `feat(beacon): add HealthLogPayloadSplitter service` — written, uncommitted, untested
- [ ] `test(beacon): HealthLogPayloadSplitter round-trips real payload fixtures`
- [ ] `feat(beacon): store static agent facts as snapshots on ingestion` (find-or-create by system+hash; touch `last_seen_at` ≤ hourly)
- [ ] `feat(models): add HealthLog::fullMetaData()`
- [ ] `refactor(sites): read health metrics via fullMetaData()` (`buildHealthMetrics`, `latestHealth` meta reads)
- [ ] `feat(commands): add health-logs:slim backfill` (`--dry-run`, `--chunk`, `--system`, `--from-id`; verify per row; abort on mismatch)
- [ ] `test(commands): health-logs:slim is lossless, idempotent and resumable`
- [ ] `feat(db): compress health_logs with ROW_FORMAT=COMPRESSED KEY_BLOCK_SIZE=4` (INPLACE, LOCK=NONE; MySQL only)
- [ ] `docs(rules): record approved raw-SQL exception for table compression`

**Prod runbook**
1. `SELECT VERSION(), @@innodb_file_per_table`
2. `mysqldump` of `health_logs`
3. Deploy through the backfill command
4. `health-logs:slim --dry-run` → expect 0 mismatches
5. Run for real, off-peak (resumable via `--from-id`)
6. Deploy the compression migration
7. Verify row count unchanged; record size before/after

## Part 7 — Rollups ⏳
- [ ] `monitored_system_daily_stats` table
- [ ] `health_log_hourly_stats` table
- [ ] `StatsRollupService` (idempotent upsert)
- [ ] `stats:rollup` command + `scheduled_tasks` row (+ add to `ALLOWED_COMMANDS`)
- [ ] Single uptime engine (daily stats + today's raw)
- [ ] Dashboard reads rollups for ranges > 1 day
- [ ] Tests: rollup = raw, idempotent, uptime equivalence
- [ ] One-off backfill `stats:rollup --from=2026-03-30`

## Part 8 — Backlog
**Security**
- [x] CSRF Referer/Origin bypass removed — `6fe166d`, `d009fe2`, `9d6e734`
- [x] `bulkAction` per-user authorization — `ec679d7`
- [x] SSRF: PublicUrl rule on store + update, re-check before each probe, silent-alert probe guarded — `c11d783` … `5a5d1c8`
- [x] `api_token` hidden from browser — `8abd598`
- [ ] Validate `appendOutputTo` / `cron_expression`; stop flashing command output
- [ ] `ResetAdminPassword` `admin123` default
- [ ] Require current password for own email/password change
- [ ] `frame-ancestors *` fallback
- [ ] IMAP test port-scan
- [ ] `TrustProxies '*'`
- [ ] Telegram token leaks (cache / JSON)
- [ ] `sendPhoto*` kill-switch
- [ ] Local test-email routes XSS
- [ ] Hash beacon tokens at rest

**Correctness**
- [ ] Maintenance window −2h drift (`Edit.vue` `toISOString`)
- [ ] Notes overwritten by probe errors → `last_error` column
- [ ] Incidents ignore beacon silences
- [ ] Alert jobs: mail before Telegram, no try/catch; `retry_after` 90 < timeout 120
- [ ] `/recent-alerts` fake data; `alert.type` → `alert_type`; `Math.random()` fallback
- [ ] Timestamps in two conventions; `response_times` mixes HTTP + agent metric
- [ ] Dead code: `uptime_logs`, `Route::resource('errors')`, ExampleController
- [ ] `enable_cron_monitoring` vs `http_checks_enabled` overlap
- [ ] `url` unique index vs SoftDeletes
- [ ] `toggleGeneric` on non-booleans
- [ ] Email monitor commands: feature flag, mark-seen on failure, exit code
- [ ] Resource alert spam → hysteresis + cooldown

**Performance**
- [ ] Lazy Inertia props · `setInterval` cleanup · date-range caps · `api_token` index · `Http::pool` for URL checks

**Code health**
- [ ] `strict_types` (per directory) · return types · FormRequests · split `MonitoredSitesController` · shared Vue helpers composable · Spatie Role usage in commands

**Enhancements**
- [ ] Group alerts by shared host · agent `sent_at` · policy + email handler tests

## Housekeeping
- [ ] Stop local dev server on port 8765 (scratch DB)
- [ ] Remove `smoke@example.test` user from scratch DB
- [ ] Prod check after one week: silence durations, confirmed silences reaching ≥2 misses, zero deadlock rows
