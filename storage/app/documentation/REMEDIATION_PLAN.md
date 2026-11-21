# WatchTowerX — Remediation Plan Tracker

Source plan: audit of app + deployed DB (flicker fix, history-preserving data, permissions, upgrades).
Last updated: 2026-11-21 · Head: `5064e88` · Suite: 577 tests passing · `composer audit` 0 · `npm audit --omit=dev` 0

Legend: `[x]` done · `[~]` in progress · `[ ]` open · `[-]` dropped / superseded

## Status at a glance

| Part | Scope | Status |
|------|-------|--------|
| 0 | Make test suite runnable | ✅ Done |
| 1 | Guard rails + security patch updates | ✅ Done |
| 2 | Permissions — single source of truth | ✅ Done |
| 3 | Restore & label lost history | ✅ Done |
| 4 | Beacon status flicker (A–E) | ✅ Done |
| 5 | Major upgrades (Laravel 13, Inertia 3, Tailwind 4…) | ✅ Done |
| 6 | Lossless `health_logs` slimming + compression | ✅ Done (prod run pending) |
| 7 | Derived rollups for fast reads | ✅ Done (prod backfill pending) |
| 8 | Remaining backlog | 🔄 Security done (1 prod action open); correctness / perf / code health open |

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
- [x] H5 Legacy migrations no longer drop health_logs / wipe api_token on re-run — `6d5b08d`, `dda6a77`, `eecef68`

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
- [x] HealthLogPayloadSplitter + tests (0 mismatches on 20k prod payloads) — `cba07d7`, `b012e09`
- [x] AgentSnapshotService + tests; seen range only ever widens — `e4e6929`, `b1486c4`, `98d06aa`
- [x] Ingestion stores slim meta + snapshot link — `c0dc54e`, `cd4e199`
- [x] `HealthLog::fullMetaData()`; site dashboard reads it — `4986155`, `07a1b4a`, `08e77ab`
- [x] `health-logs:slim` backfill (service, command, tests) — `47a1d8d`, `f951b3e`, `bf81d53`
- [x] Compression migration `KEY_BLOCK_SIZE=4` + test + raw-SQL exception doc — `7c05e88`, `b5a5499`, `086d600`

**Verified on scratch with all 466,896 prod rows**
- Backfill: 33 min, meta_data 638.6 MB → 336.0 MB, 0 mismatches.
- Independent cross-DB check against the untouched prod copy: 466,821 rows rebuilt exactly, 0 `updated_at` changes, 16 snapshots in total.
- Compression migration: 1 min 54 s; table 967 MB → **120 MB** (−88%); row count unchanged.

**Prod runbook** (ingestion + `fullMetaData()` reader must ship in the same deploy)
1. `SELECT VERSION(), @@innodb_file_per_table, @@innodb_strict_mode` (need 1 / 1)
2. `mysqldump` of `health_logs`
3. Deploy, but hold back `2026_11_19_000004_compress_health_logs` (or accept it compressing the unslimmed table first — still correct, just slower)
4. `php artisan health-logs:slim --dry-run` → expect 0 mismatches
5. `php artisan health-logs:slim` off-peak (~35 min; resumable via `--from-id`)
6. `php artisan migrate` (compression, ~2 min, beacons keep writing)
7. Verify row count unchanged; record size before/after

## Part 7 — Rollups ✅
Decisions (2026-11-19): every uptime number follows **HTTP + confirmed silences** (the combined-status rule);
hourly health rollup **deferred** until a longer-range health chart is wanted.

Engine rule: observed = from each HTTP check until the next (max 60 min, so a stopped monitor is "unknown",
not "down forever") ∪ from the agent's first beacon on; down = HTTP Down ∪ confirmed silences. Adjacent windows add up exactly.

- [x] `UptimeEngine` + `UptimeMeasurement` + tests — `6b8738e`, `2128550`, `01a468b`, `dded3f0`
- [x] `monitored_system_daily_stats` table + model — `5f5a944`, `49efc74`, `84342ff`
- [x] `StatsRollupService` (upsert per finished day; ranges = stored days + raw gaps) + tests — `982c322`, `8b70cf6`
- [x] `stats:rollup` command, allowlisted, scheduled hourly (`15 * * * *`) — `1917687`, `e19dee2`, `2fc73fc`, `b252536`
- [x] `uptime_30d` via the engine — `1c3de52`, `1fe172d`
- [x] Dashboard + site dashboard uptime (average, current, daily charts) via the engine; N/A instead of 0% — `e9e0888`, `f1b085c`, `323c94b`
- [x] DI cleanup found on the way (UrlMonitorService, MonitoredSitesController) — `b723c66`, `4531709`
- [ ] **Prod:** one-off backfill `php artisan stats:rollup --from=2026-03-30` (~8.5 min on the prod copy; safe to re-run)

**Verified on scratch (prod copy + rollups):** `uptime_30d` identical from rollups and raw for every system. Matches the old figure
exactly for all 15 HTTP systems; changes for **Reivilo (13)** 94.99% → 0.00% (agent silent since 2026-09-08, no HTTP checks
logged — it has shown Down all along) and **Subscription Consulteaze (28, beacon-only)** null → 98.61%. Fleet 30-day
average ≈ 94% because of Reivilo. Uncached timings: 30-day chart ~1 s, average ~0.9 s, current ~0.7 s, since-April average 2.6 s.
- [-] `health_log_hourly_stats` — deferred (decision above)

## Part 8 — Backlog
**Security**
- [x] CSRF Referer/Origin bypass removed — `6fe166d`, `d009fe2`, `9d6e734`
- [x] `bulkAction` per-user authorization — `ec679d7`
- [x] SSRF: PublicUrl rule on store + update, re-check before each probe, silent-alert probe guarded — `c11d783` … `5a5d1c8`
- [x] `api_token` hidden from browser — `8abd598`
- [x] Validate cron / options, confine output logs to storage/logs, skip bad cron, no exception details in Run now — `ba9ca5c` … `38506bf`
- [x] `admin:reset-password`: no `admin123` default, min 12 chars, `--email` — `7a08138`, `0390f34`
- [x] Seeder: demo accounts get random passwords and are never created in production — `63bb499`, `1b4dcdd`
- [ ] **CRITICAL (prod action):** prod copy shows `admin@` / `manager@` / `viewer@watchtowerx.com` all still on `password123` — change or remove on the live server now
- [x] Current password required for own email / password changes (profile + user management) — `da55eed` … `7c2b6dd`
- [x] `frame-ancestors` defaults to `'self'` — `713c016`, `d288738`
- [x] Mailboxes: public hosts, ports 143/993, re-check before connect, no raw IMAP errors — `0ef20af`, `e27ffcc` … `1f97b66`
- [x] `TrustProxies`: configurable via `TRUSTED_PROXIES`, default kept at `*` by decision (2026-11-20) — `3a26d18`, `4d2c966`. Set it on the server to stop IP/host spoofing.
- [x] Telegram tokens: hidden, not cached, redacted from errors/logs — `3794211` … `3ca636f`
- [x] `sendPhoto*` honours the kill-switch — `c310a00`, `f916210`
- [x] Local test-email page escaped — `94df870`
- [x] Beacon tokens hashed (SHA-256), shown once after regeneration, existing tokens migrated in place (all 20 verified) — `2d75297` … `059a080`

**Correctness**
- [ ] **Reivilo (13):** agent silent since 2026-09-08 and no HTTP checks logged — investigate the agent / HTTP monitor (now visible as 0% uptime)
- [x] Scheduled task "Clear Logs" `log:clear` → `logs:clear` (still disabled) — `0ceacff`, `34924dd`
- [ ] Drop `set_time_limit(120)` in `DashboardsController::index` once prod timings confirm the rollup speed-up
- [x] Maintenance window −2h drift: server stores instants in app tz, form shows local time — `fb95f46`, `b08000a`, `bae956a`
- [x] Notes overwritten by probe errors → `last_error` column; 5 prod rows moved out of notes — `34117e0`, `c8bf5b1`, `8816178`, `11dfee6`, `e219af4`
- [x] Incidents ignore beacon silences → confirmed silences counted as beacon outages — `dd5356b`, `01f8fca`, `5c2db5d`
- [x] Alert jobs: mail failure no longer blocks Telegram (`SendsAlertEmail`); `retry_after` 90 → 180 — `a74ba92`…`a6cea26`
- [x] Alert rows written even when Telegram notifications are off — `09cc116`…`49f005c`
- [x] `/recent-alerts` fake data; `alert.type` → `alert_type`; `Math.random()` fallback — `e2706ac`, `374d25e`, `348f61c`, `0cefab7`, `a83d7a9`
- [x] Test isolation: `DatabaseTruncation` tests leaked rows into the next `RefreshDatabase` test — `19e1ad4`, `e5bdda2`
- [x] `response_times` mixes HTTP + agent metric → HTTP only, rebuilt from status logs — `9d6c58f`, `a233596`, `a56c27b`
- [x] Timestamps in two conventions → every page shows `21 Nov 2026 14:05` in the app timezone (user decision 2026-11-21): shared `appTimezone`, `useDateTime` composable, `TimezoneService::DISPLAY_*` server formats; maintenance window entered in app time — `b2897ae`…`872c865`
- [x] Dead code: `uptime_logs` model (table kept), `Route::resource('errors')` → index only, ExampleController; site page "Recent checks" now real — `06f9978`…`9c20792`
- [x] `enable_cron_monitoring` vs `http_checks_enabled` overlap → `http_checks_enabled` is the single switch (user decision 2026-11-20); hybrid systems are now probed — Reivilo (13) starts being probed after deploy — `f422cc8`…`ecfc10d`
- [x] **Stored XSS** in delete/restore confirmation modals (`v-html` with user-controlled names) — `694b674`, `816a2d0`, `b4dbd10`
- [x] Create form options ignored by `store`; new beacon system token shown once — `db77f1f`, `2454481`, `dadad8d`, `f45e8b4`
- [x] `url` unique index vs SoftDeletes → message points to restoring the deleted site — `32228f8`, `74596fb`, `a3f17ec`
- [x] `toggleGeneric` on non-booleans — `ConfigService::toggle` booleans only (`SettingsController::bulkUpdate` is unrouted dead code)
- [x] Email monitor: failed messages stay unseen and retry; exit code reflects failures; no feature flag needed (the scheduled task is the switch; "Monitor Mailboxes" is disabled in prod) — `2e4afb3`…`b7cebe4`
- [x] Mailboxes with `mark_as_seen` off re-sent every unseen message on every run — now tracked in `email_mailbox_processed_messages` (Message-ID, else folder+UID) — `5e03e90`…`dd1b7cd`
- [x] Removed legacy per-inbox email commands; seeder now seeds the mailbox monitor (disabled) and `logs:clear` — `0321d79`…`58dab6c`
- [x] Resource alert spam → latch until 10 points below + 1h cooldown per metric/threshold — `27c3092`…`ccf78d0`

**Performance**
- [x] `setInterval` cleanup + no refresh in hidden tabs — `106286f`, `56263d3`
- [x] Date-range validation + 366-day cap on both dashboards — `a8ef7d8`…`6cc0372`
- [x] ~~`api_token` index~~ — `1c94919`
- [x] `Http::pool` for URL checks (first attempts concurrent, max 10) — `f644325`, `40437fe`
- [x] Lazy Inertia props — dashboards build props as closures (partial reloads compute only what they name), defer the charts (and the site health history), refresh charts every 5 min; dropped unused `emailData`/`errorData`; site dashboard counts incidents for one system and loads only the 120 sampled health logs — `e255512`…`2f0233d`

**Code health**
- [x] **CSV injection** in all four exports → shared `CsvExporter` — `49b83ce`…`4c82022`
- [x] `MonitoredSitesController` dashboard moved to `SiteDashboardService` (708 → ~380 lines with the export change) — `1e2efef`, `e999b86`, `ccc1a51`
- [x] Return types on every public/protected method in `app/` (84 controller actions, models, services, middleware, commands) — `25edafa`…`3c261db`
- [x] **IDOR**: routing-rule field extractions editable across rules; rules reachable through any mailbox — `1ca34af`, `de521e1`, `222c43c`
- [x] FormRequests: `IspRequest`, `AlertContactRequest`, `EmailRoutingRuleRequest` (authorize before validating) — `904876d`…`7d1a890`
- [x] Alert contact writes in a transaction — `a74d4d3`
- [x] Rule reorder 500 for non-admins (class instead of instance) — `89eba9a`, `c333bd6`
- [x] FormRequests: `EmailMailboxRequest`; my-profile reuses `ProfileUpdateRequest` — `5a78ad3`…`53ddd5b`
- [x] Removed unrouted actions (settings bulkUpdate/resetToDefaults/toggleTelegramDisabled, Telegram index) — `c5da94f`, `16fb573`
- [x] Telegram settings API update 500 for non-admins; Telegram page delete hit the JSON route — `42991c9`…`5f553a6`
- [x] Spatie Role → `App\Models\Role` in commands — `a75384a`…`bc0cf03`
- [x] Shared Vue formatters composable; site page showed 0% uptime as N/A — `8fae49c`…`0ca7f5f`
- [x] `strict_types` in every file under `app/`, checked with Larastan (level 5 + a level-9 scalar pass); `composer analyse` with baseline — `b6a1157`…`94aa53b`
- [x] Found on the way: unregistered `SetTimezone` middleware would crash every request (removed); six unused email handlers removed; `TimezoneService` implicit nullables

**Enhancements**
- [x] **Servers** (new): CRUD with identity, hosting, specs, tech stack, lifecycle; agent-reported versions; sites assignable; permissions mirror monitored systems — `780328a`…`3fdda63`
- [x] Combined down alerts per server (assigned server, else resolved IP; per Telegram channel); one message lists the affected sites — `fa27be5`…`3e7203e`
- [x] Combined recovery ("back online") alerts per server — `1cdba4f`…`11e3e1d`
- [x] Combined alerts say "Server Down" / "Server Back Online" only when every site on the server is down / back; otherwise "Sites Down" (with how many are still up) / "Sites Back Online" (listing sites still down) — `91b7399`…`9b7571d`
- [ ] Agent `sent_at` (needs a BeaconX agent change)
- [x] Policy tests: record-level ability matrix for every policy; own-account, last-admin and role-deletion edge cases — `e844cd3`, `d32ac41`
- [x] Nobody (admins included) can delete or deactivate their own account; activation has its own `toggleStatus` ability; the last active admin cannot be deactivated — `532899b`…`9329377`
- [x] Users pages hide activation/delete controls the user may not use (own account, missing permission) and show refused-action errors — `c8a1fe2`…`40214b0`

## Telegram channels (user request 2026-11-22) ✅ code · ⏳ prod steps
Three channels: **General Support** (support@consulteaze.com inbox), **Sasol** (rasupport@consulteaze.com inbox, "RA Support" mailbox), **Server** (every site and server alert). Decisions: watch each inbox; all site alerts to Server; retire `sanral` and `Watchtower Testing`.
- [x] "Monitoring alerts channel" setting (Settings → General → Monitoring); `AlertChannelResolver` = site's own active channel, else that setting; all 7 hard-coded `'support'` fallbacks gone — `11b5ece`…`acea298`
- [x] `email:monitor-mailboxes --skip-existing` marks waiting mail handled without forwarding (no backlog flood) — `cb9af62`…`cf2aca8`
- [x] Data migration `2026_11_22_000002`: support→General Support, sasol→Sasol (activated), Server & Site Monitoring→Server; sanral/Watchtower Testing off; Server = monitoring channel; per-site overrides cleared; RA Support mailbox on, i-Technologies off — `142da2a`; tests `ffe58f7`…`f0e476d`
- [ ] **Prod:** deploy + `php artisan migrate`
- [ ] **Prod:** Settings → Email mailboxes → add the support@consulteaze.com inbox (host mail.consulteaze.com, IMAP 993/SSL) with one routing rule, no conditions (catch-all), channel **General Support**
- [ ] **Prod:** check the RA Support mailbox is the rasupport@consulteaze.com inbox and its 3 rules (Request approval / Priority Upgraded / Resolved → Sasol) are what Sasol should get; add a catch-all rule if it should get everything
- [ ] **Prod:** `php artisan email:monitor-mailboxes --skip-existing` once, then enable the "Monitor Mailboxes" scheduled task
- [x] `telegram:test-routing` (one marked test per channel and per alert type, routed like real alerts; `--dry-run`) — `7d8d584`…`5064e88`; sent from local against the migrated scratch copy 2026-11-22: all 6 accepted by Telegram (General Support, Sasol, Server ×4)
- [ ] **Prod:** after the steps above, `php artisan telegram:test-routing` (also checks each mailbox rule's channel)

## Housekeeping
- [x] Stop local dev server on port 8765 (scratch DB)
- [ ] Remove `smoke@example.test` user from scratch DB
- [ ] Prod check after one week: silence durations, confirmed silences reaching ≥2 misses, zero deadlock rows
