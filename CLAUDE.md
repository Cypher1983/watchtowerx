# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Authoritative Rule Documents

Read `claudecode_rules.md` before writing or reviewing any code — it is the canonical source for architectural, database, notification, and formatting rules. Also cross-reference `storage/app/documentation/architecture_map.md` for the full route/table map.

---

## Development Commands

This project runs under **Laravel Herd** on Windows. Use the Herd PHP 8.4 binary for all Artisan commands:

```powershell
# All-in-one dev (Laravel server + queue worker + log tail + Vite HMR)
composer dev

# Individual services
php artisan serve
npm run dev
php artisan queue:listen --tries=1
php artisan pail
```

### Testing
```powershell
composer test                                   # Full PestPHP suite
./vendor/bin/pest --filter=TestName             # Single test class
./vendor/bin/pest tests/Feature/SomeTest.php    # Single file
```

Tests run against a dedicated, empty MySQL database `watchtowerx_testing` (forced in `phpunit.xml`); SQLite cannot run the MySQL-only isps migration. Create it once:

```sql
CREATE DATABASE watchtowerx_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`Tests\TestCase::createApplication()` aborts if the configured database is anything else, so `RefreshDatabase` can never wipe a real database.

### Linting & Building
```powershell
./vendor/bin/pint          # Format with Laravel Pint (run before committing)
./vendor/bin/pint --check  # Check only
composer analyse           # Larastan (PHPStan level 5) against phpstan-baseline.neon; must stay clean
npm run build              # Production Vite build
```

### Database
```powershell
php artisan migrate
php artisan db:seed
php artisan migrate:fresh --seed   # Full reset
```

> On Windows with Herd, the Bash shell uses PHP 8.2 (system), but the project requires PHP 8.4. If artisan commands fail with a platform version error, prefix with the Herd binary: `"C:\Users\<you>\.config\herd\bin\php84\php.exe" artisan <command>`

### Help screenshots

The Help page (`Pages/Help/Index.vue`, route `help.index`, open to every signed-in user) shows pictures from `public/images/help`. Its sections and steps are filtered by the shared `can` flags. Regenerate the pictures after a UI change with `scripts/help-screenshots.cjs`, against a **scratch database, never the real one**: `HelpDemoSeeder` creates fictional data and a demo admin.

```powershell
# create the empty database watchtowerx_help_shots first (utf8mb4), then, with these set in the shell:
$env:DB_DATABASE = 'watchtowerx_help_shots'; $env:MAIL_MAILER = 'array'; $env:QUEUE_CONNECTION = 'sync'
php artisan migrate --force
php artisan db:seed --class=HelpDemoSeeder --force
npm run build

# serve from public/ with PHP's built-in server; `php artisan serve` drops DB_DATABASE and would hit the real .env database
cd public; php -S 127.0.0.1:8099 ..\vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php

# in another shell
node scripts/help-screenshots.cjs http://127.0.0.1:8099
```

Check the new pictures, then commit the changed PNGs. A section that should show a new picture gets it in the `images` list of `Help/Index.vue`.

---

## Architecture Overview

WatchTowerX is a **Laravel 13 + Vue 3 + Inertia.js 3 + Tailwind 4** site/server monitoring platform (PHP 8.4). The app monitors website uptime (HTTP probes) and server health (BeaconX agent metrics), dispatches alerts via Telegram and email, and provides analytics dashboards.

### Request Flow

```
Browser ──► Web Route (routes/web.php)
              ──► Controller (thin: validate → call service → Inertia::render)
                    ──► Service (business logic)
                          ──► Model (Eloquent only)
                          ──► Job (async side-effects: email, Telegram, screenshots)

POST /v1/report ──► AuthenticateBeacon middleware ──► BeaconController ──► HealthLog
```

### Directory Map

```
app/
  Http/Controllers/      ← thin; validate, call service, return Inertia::render()
  Services/              ← all business logic (UrlMonitorService, TelegramService, ConfigService…)
  Jobs/                  ← async side-effects (SendSiteDownAlertJob, SendSiteUpAlertJob)
  Models/                ← Eloquent + simple domain methods (markHttpOnline, generateApiToken)
  Console/Commands/      ← one-responsibility Artisan commands; ≤20 lines in handle()
  Helpers/               ← autoloaded globals: is_feature_enabled(), app_config()
  Policies/              ← all extend BasePolicy (admin bypass in before())

resources/js/
  Pages/                 ← Inertia page components
  Components/            ← reusable Vue components; Dashboard/ for chart widgets
  Layouts/               ← AuthenticatedLayout (nav, hamburger, permission-reactive links)
  composables/           ← Vue 3 composables
  services/              ← frontend API clients

routes/
  web.php                ← Inertia responses (auth-guarded)
  api.php                ← JSON API (auth:sanctum)
  console.php            ← DB-driven scheduler (loads tasks from scheduled_tasks table)
  auth.php               ← Breeze login/register/password reset
```

### Key Models & Relationships

```
MonitoredSystem          ← central resource; soft-deleted
  → MonitoredSystemStatusLog   (HTTP check results)
  → MonitoredSystemActiveLog   (status change events)
  → HealthLog                  (BeaconX CPU/RAM/disk metrics)
  → Alert, Error, UptimeLog
  → AlertContact (many-to-many)

configs (singleton row)  ← feature flags; never query directly — use is_feature_enabled() / app_config()
scheduled_tasks          ← DB-driven cron; never hardcode Schedule::command() for user-facing tasks
```

### BeaconX API

`POST /v1/report` — token-authenticated via `X-Beacon-Token` header (`ms_{id}_{64chars}`). Accepts JSON payload with `system` (cpu/ram/disk), `workload` (failed/pending jobs), `logs`, `database`, `cache`, `performance`. Returns `{"status":"signal_received"}` on success.

`cron.jobs` (BeaconX 9.1+, system cron jobs wrapped with `beaconx-cron`) is not validated with the report: `CronJobSyncService` upserts one `monitored_system_cron_jobs` row per system and job name with the latest run, nulling fields of the wrong type and skipping entries without a valid name, so a malformed section never rejects the beacon. Jobs missing from a report keep their last row (`last_reported_at` tells how old it is).

After the transaction, `SendCronJobAlertJob` checks the reported jobs (gated like the resource alerts, plus maintenance windows). `CronJobAlertService::claimChanges()` alerts each `failed`/`interrupted` run once (keyed by `started_at` in `alerted_problem`/`alerted_run_at`), an `overdue` job once until it runs again, and a recovery once the alerted job is fine; a `running` job settles nothing. Claims are conditional updates, so concurrent workers alert a change once. One combined Telegram message and `CronJobAlert` email per beacon.

Each beacon also queues `SendWorkloadAlertJob` with only its database `status` and `connections_used_pct` and the queue's `pending_jobs` and `failed_jobs`; the database's error text never travels. `WorkloadAlertService::claimChanges()` alerts once when the database cannot be reached, when connections reach `CONNECTIONS_ALERT_PCT` (90 %) or the queue `BACKLOG_ALERT_JOBS` (1,000), and once when each clears; connections and backlog clear only below a lower line, so a figure hovering at the line alerts once. New failed jobs (the count rising since the last beacon; the first beacon only sets the baseline) alert at most once an hour. State lives in the cache like the resource thresholds (`Cache::add` to raise; a recovery is pulled under a lock, since the database store's `forget()` always answers true), and a condition still on after `LATCH_DAYS` alerts again. Changes are claimed even while beacon alerts are off or a window suppresses them. One combined Telegram message and `WorkloadAlert` email per beacon, gated like the cron alerts.

The site page's Cron jobs tab shows them in `CronJobsPanel.vue` (prop `cronJobs` from `SiteDashboardService`, a live prop refreshed every 30 s; `still_reported` is false for jobs the latest beacon left out).

Finished runs are history (`CronJobRunRecorder`, called by the sync): each job's latest run and any listed under `cron.runs` (every run since the last report, `{name, status, started_at, finished_at, duration_ms, exit_code}`, newest `MAX_RUNS`). A run is claimed once through the job's `last_run_recorded_at` (a conditional update; older runs are skipped, a `running` one waits). Failed and interrupted runs, and every run of a job that runs hourly or less often, go to `monitored_system_cron_job_runs`. A frequent job's successes (scheduled more often than hourly, or without a schedule run within the hour of the last) are counted per day in `monitored_system_cron_job_days`: successes, total, shortest and longest duration. Both key on the system and job name, not the job row, and are never deleted. `CronJobHistoryService` gives each job in the `cronJobs` prop a `history`: `STRIP_DAYS` days of successes and failures, and success rates over 7 and 30 days, which the panel shows as a strip.

People with `manageCronJobs` on the site (`manage cron jobs`) give each job settings on the Cron jobs tab (Settings opens `CronJobSettings.vue` in a side panel; `PATCH /monitored-sites/{site}/cron-jobs/{cronJob}`, `CronJobSettingsController`): a friendly name (`label()`, used in alerts), an owner, a criticality (`CRITICALITIES`), notify on success, a must-succeed limit in hours, a longest run in minutes, and mute. They live on the job's row (`MonitoredSystemCronJob::SETTINGS`); beacons only write the run fields. The job is `Audited` for updates of its settings only. A muted job's changes are still claimed and recorded on the timeline, but `CronJobAlertService::claimChanges()` leaves them out of the alerts.

`cron:check-limits` (scheduler allowlist; a migration schedules it every five minutes) has `CronLimitService` check what a beacon cannot: a job with a must-succeed limit whose last success (or first report, if it never succeeded) is older than the limit, which also catches quiet failures and jobs no longer reported or removed from the crontab, and a run past its longest run (`max_run_minutes`), or without one three times (`USUAL_MULTIPLE`) its usual successful run over 30 days once there are `MIN_SAMPLES` runs, whether still running (stuck) or finished (slow). Each is claimed once with a conditional update (`must_succeed_alerted_at`, cleared by the next success with one "succeeded again"; `long_run_alerted_run_at`, the run's start) and recorded on the timeline as `not_succeeded` or `long_run`; muted jobs are claimed but not alerted. `SendCronLimitAlertJob` sends one combined alert per system, gated like the other cron alerts.

A job with notify on success gets a quiet Telegram note for each successful run: when a reported job has `notify_on_success`, the beacon also queues `SendCronJobSuccessJob`, and `CronJobSuccessService::claim()` claims each run once by its start (`success_notified_run_at`, a conditional update), only one that finished within `RECENT_MINUTES` (so turning the setting on does not announce an old run), never for a muted job. It is not an alert: Telegram only, always silent, no email or `Alert` row, gated like the cron alerts and claimed even while they are off.

The jobs that need attention (`MonitoredSystemCronJob::withProblem()`: failed, interrupted or overdue) also show on the main dashboard, the Ops Board and its TV mode. Each system there carries `cron: {problems: [{name, problem}]}`, which `useSystemHealth`'s `cronLine()` turns into the ⏰ line; the main dashboard's summary adds `cron_jobs_total` and `cron_jobs_needing_attention` for its Cron Jobs card.

`composer` (BeaconX 9.3+) carries composer.lock's `content_hash` every report and the production `packages` list only when the lock changed or once a day. `PackageSyncService` (same transaction, not validated with the report) keeps one `monitored_system_packages` row per installed version: unchanged versions get `last_seen_at`, gone ones `removed_at`; rows are history and never deleted. `advisories:sync` (scheduler allowlist; a migration schedules it daily at 05:00, and `releases:sync`, the endoflife.date and BeaconX release lines, at 05:10) fetches Packagist advisories for the installed package names into `package_advisories`; `VulnerablePackageService` matches versions against their ranges with `composer/semver`, for the server page's Package advisories card and the site page's Packages tab (`PackageAdvisoriesPanel.vue`).

The Packages tab also lists what is installed (`PackageInventoryPanel.vue`, deferred prop `packageInventory` from `PackageInventoryService`): Composer and npm side by side, every installed version (at most `MAX_INSTALLED`), and the changes of the last `CHANGE_DAYS` days. A version removed in the same report another version of the package arrived is one upgrade or downgrade (`composer/semver`; `changed` when it cannot compare them); the first list a system reported is not counted as changes.

`npm` (BeaconX 9.4+, top level) is the same for package-lock.json: its `content_hash` every report and the installed production `packages` (lockfile v1–v3, dev and linked packages left out) only when the lock changed or once a day. `NpmPackageSyncService` (same transaction) keeps one `monitored_system_npm_packages` row per installed name and version, as npm can install several versions of one package; rows are history and never deleted. `advisories:sync` also runs `NpmAdvisorySyncService`, which asks OSV.dev (`api.osv.dev/v1/querybatch`, fixed host, names and versions only) which advisories affect each distinct installed version, fetches an advisory's details (`/v1/vulns/{id}`) when it is new or OSV says it changed, and stores the answers in `npm_advisories` and `npm_advisory_matches`. OSV matches the versions itself; a match it no longer gives gets `unmatched_at`, one it gives again is cleared, and a paged or failed answer unmatches nothing. `NpmAdvisoryMatch::current()` leaves out unmatched matches and withdrawn advisories.

`system.updates` (BeaconX 9.3+: `reboot_required`, `pending`, `security`, `checked_at`) is kept as the `os_updates` agent fact (`BeaconController::reportedOsUpdates()`, odd values dropped; stored without nulls like every fact). `ServerSpecService::reportedOsUpdates()` takes it from the newest report of the server's active sites within 7 days, for the server page's OS updates card.

### Site page

`monitored-sites.show` is the one page per site (`MonitoredSites/Show.vue`): `SiteDashboardService::props()` (figures live every 30 s, charts and health deferred) plus `site`, the record from `MonitoredSitesController::siteRecord()` (latest checks and alerts, server, ISP, repository, open Resolv ticket), and `siteContacts` (addresses only for those who may update the site). `AppTabs` with `sync-hash` splits it into Overview, Checks and history, Outage tickets (sites linked to Resolv, or that were), Resources, Agent, Cron jobs, Packages, Contacts and Details. The old `monitored-sites.dashboard` URL, still in sent mail, redirects to it keeping `start_date`/`end_date`.

The Resources tab (`SiteResourcesPanel.vue`, deferred prop `siteResources` from `SiteResourceService`) charts the site's health logs over 24 hours, 7 or 30 days (`?resources_days=`, `WINDOWS`): the last day sampled from the health logs to `POINTS`, longer windows from the hourly summaries (`source: hourly`, averages per hour, peaks the highest single report), or sampled logs until a site has any. It shows CPU, RAM and disk, the job queue, response time and database latency, and network traffic, a rate from the agent's byte counters since boot (none across a restart). Restarts come from the uptime dropping between reports; it also shows the latest uptime and each metric's peak. Disk I/O is left out: BeaconX's single `iostat` report is a since-boot average, not a current rate. `health:rollup-hours` (scheduler allowlist; a migration schedules it at five past every hour) has `HealthHourRollupService` summarise each finished hour with reports into `monitored_system_health_hours` (one row per system and hour: averages and peaks, the highest queue and connection figures, network bytes over the seconds whose counters compared, restarts), oldest first, catching up on `BACKFILL_DAYS` at most `MAX_HOURS_PER_RUN` hours per system per run. Rows are derived and can be rebuilt; health logs stay. Above the charts, `OsUpdatesCard.vue` (shared with the server page) shows the host's pending OS updates and reboot (prop `osUpdates`): its server's, or the site's own when it is on no server.

The Agent tab (`AgentHealthPanel.vue`, deferred prop `agentHealth` from `AgentHealthService`, shown for BeaconX sites or any that reported) answers whether the agent is healthy: the last beacon against the silence threshold, its BeaconX version rated by `VersionStatusService`, the reported environment, how often it reported over the last 24 hours (median interval, longest gap), the silences of the last `HISTORY_DAYS` (and one still open) with their confirmation, and the reports WatchTowerX turned away (`validation_failure`, `ingestion_failure`) with why. Payloads never reach the page, and an ingestion failure's message (it may hold SQL) is replaced by a summary for those who may not update the site.

The Outage tickets tab (`SiteOutageTickets.vue`, prop `outageTickets` from `OutageTicketHistoryService`) lists the site's last 25 `resolv_outage_tickets`: opening, open, joined another site's ticket, or failed with the reason, and whether the recovery was noted. The header shows the current outage's ticket: its link, "Opening…", or "Failed to open", which opens the tab. Retry (`POST /resolv-outage-tickets/{id}/retry`, `manageOutageTicket` on the site, only while `resolv_integration` is on) queues again the step that failed, as `ResolvOutageTicket::retryAction()` says: opening the ticket (bringing along the outages waiting to join it), noting a grouped outage once its shared ticket is open, or posting the recovery. `ResolvOutageService::retry()` claims the ticket with a conditional update, so pressing Retry twice queues one job, and Resolv deduplicates on `external_ref` anyway.

An outage with no ticket at all (it began while the integration was off or before the site was linked) gets Open ticket in the header (`POST /monitored-sites/{site}/resolv-ticket`, `manageOutageTicket` on the site, `site.can_open_ticket`). `ResolvOutageService::canOpenFor()` allows it only for an HTTP outage that was alerted (`http_online` false, `last_alert_sent_at` set), since only those post a recovery; a beacon-only outage gets none. `openFor()` opens it like the first down alert (joining a neighbour's ticket within `GROUP_WINDOW_MINUTES`) with the system's row locked, so two presses open one ticket.

Every event on a Resolv ticket must carry the `external_ref` the ticket was opened with, or Resolv answers 409: `ResolvOutageTicket::ticketExternalRef()` is the shared outage's for an outage that joined another's ticket, else its own (`externalRef()`, used only to open). Acknowledging an outage goes through `OutageAcknowledgementService` (site page button and Telegram's Acknowledge button); unless the same person acknowledged it already, `ResolvOutageService::outageAcknowledged()` queues `PostResolvAcknowledgementEventJob`, an internal `update` note ("… acknowledged in WatchTowerX by Jane at …"), only while `resolv_integration` is on and the outage's ticket is open. A failed note is logged, not retried from the UI.

### Global search

Ctrl K (⌘K) or the header's Search button opens `SearchPalette.vue`, mounted once in `AuthenticatedLayout`. It asks `GET /search?q=` (`SearchController`, throttled) for `GlobalSearchService` results: sites (name or URL), servers (name, hostname or address), ISPs (name or code) and repos (full name), at most `MAX_PER_TYPE` each, each type only for users with its `viewAny` (repos: `view-repos`); sites and servers with something down come first. An empty term returns the sites down now. The palette adds the nav pages the user may open, matched in the browser, and ignores a response for anything but the term typed now.

### Ops Board tickets

`OpsBoardService::board($filters, $page)` reads one page of Resolv tickets (`PER_PAGE` 100, `?page=` up to `MAX_PAGE`), each page cached for 30 s under its own key; it returns `page`, `last_page` (from `meta.total`) and `per_page` for the Tickets tab's pager. A filter change goes back to page 1. Tiles, totals and outage-ticket matching don't depend on the page: outage tickets are matched against the first page of open and pending tickets. Each tile's `counts.oldest_open_at` (from `/applications/summary`) shows as "oldest 3 d" on the wall and TV tiles (`utils/shortAge.js`).

The ticket panel's actions (Assign to me, Unassign, status open/pending/resolved, priority) need `manage resolv tickets` (gate `manage-resolv-tickets`, admin-only at first) and call `PATCH /ops-board/tickets/{reference}`. `ResolvTicketActionService` sends Resolv's `PATCH /api/v1/tickets/{reference}` (resolv PR #63; the key needs `tickets:manage`) with the signed-in user's email as `acting_as`, so Resolv names them; the browser can only send `assignee: "me"` or `null`, never another person. Closing stays in Resolv because it emails the requester. Resolv's refusals become messages (no Resolv agent with your email, key without the scope, Resolv too old), and a successful change calls `OpsBoardService::forgetFreshTickets()`, which bumps a generation in the 30 s cache keys so every board reads Resolv again; the last good copy keeps its key.

The actions live in `Components/Resolv/ResolvTicketActions.vue`; `OutageTicketActions.vue` wraps them with the ticket's state read from `GET /ops-board/tickets/{reference}` (allowed with `view-ops-board` or `manage-resolv-tickets`). It sits behind the site header's Manage ticket button, while the site is down and its outage ticket (`open_ticket`) has a reference, and in the Recent alerts panel, whose alerts' systems carry `open_ticket` (the ongoing opened ticket, newest per site) only for users with `manage-resolv-tickets`.

### Ops Board TV

`/ops-board?tv=1` renders `TvBoard.vue`. Once nothing has changed (no system down, no tile worse by `tileTone()` than at the last reload, no new timeline event, no click or key) for `ops_board_idle_minutes` (Settings › Ops Board; null = off), `useBoardIdle` covers it with `ops_board_idle_url` in an iframe (default `ConfigService::DEFAULT_OPS_BOARD_IDLE_URL`, https://clockie.app/). Standing problems (a breached SLA, a stale agent) don't keep it up; it wakes the moment a system goes down, a tile gets worse or a new event arrives; systems and events in quiet environments neither keep it up nor wake it. The board keeps polling underneath, and `appConfig` reloads with it, so Settings changes reach open screens.

### Deploy maintenance API

A deploy pipeline mutes a system's alerts with `POST /api/v1/systems/{system}/maintenance` (`minutes` 1–120, optional `suppress_status_flips`) before it deploys and `DELETE` on the same URL after. The token needs the `maintenance:write` ability (`POST /api/tokens` with `abilities: ["maintenance:write"]`) and its user `manageMaintenance` on the system (`manage maintenance`). `MaintenanceWindowService` opens a window from now with alerts suppressed, or extends a running one without shortening or weakening it; ending only touches a running window, so a window scheduled for later stays. The cap means a pipeline that dies halfway mutes the system for at most two hours.

People make and revoke their own tokens on their Profile (`ApiTokensForm.vue`, `ProfileApiTokenController`, `POST`/`DELETE /profile/api-tokens`). `ApiTokenService::ABILITIES` is the one list of abilities (`systems:status`, `maintenance:write`), used by the profile and `POST /api/tokens` alike; the profile makes only scoped tokens, with a lifetime of 30, 90 or 365 days or none (`expires_at`, which Sanctum enforces), and full-access tokens stay an API call away. The new secret is flashed once (`newPersonalApiToken`) and shown until dismissed. Creating and revoking record a `PersonalAccessToken` row in the audit log with the name, abilities and expiry, never the secret.

Recurring windows (`maintenance_schedules`: weekdays with 0 = Sunday, a start time in the app timezone, 1–1440 minutes, optional status-flip suppression) are added, paused and removed on the site page's Details tab (`MaintenanceSchedules.vue`, `MaintenanceSchedulesController`, `manageMaintenance` policy). `maintenance:apply` (scheduler allowlist; a migration schedules it every minute) has `MaintenanceScheduleService` open each window that covers now, including one that started the evening before, through `MaintenanceWindowService::start()`, so it extends and never shortens a running window. A one-off window set for later is left in place.

### Telegram delivery log

`TelegramService` logs every send to `telegram_activity`, messages and screenshots alike: `status` is `sent` (with Telegram's `telegram_message_id`), `failed` (with `error`, the bot token redacted, cut to `MAX_ERROR_LENGTH`) or `held` (Telegram paused in Settings), with the `channel` (the `telegram_configs` name), `parse_mode` and `disable_link_preview` it was sent with. Rows are history and never deleted. The Telegram activity page filters by status and counts the failed and held ones. Its Resend (`POST /telegram-activity/{id}/resend`, policy `resend`: view Telegram activity plus update Telegram settings) queues `ResendTelegramMessageJob`, which sends the stored text to the same channel and logs it with `resend_of_id`. `TelegramActivity::canBeResent()` allows only messages not sent, with a channel, and not already delivered by a resend, so a resend goes out once however often it is pressed. Screenshots are not kept and cannot be resent.

### Site alert messages

`SiteAlertMessage` writes the Telegram text of a site's down, reminder and up alerts (`SendSiteDownAlertJob`, `SendSiteUpAlertJob`), and of several sites on one server at once (`serverDown()`, `serverUp()` for `SendServerDownAlertJob`, `SendServerUpAlertJob`: "web-01: both sites DOWN · 12 min", one linked line per site with its error or check, the sites still down, and a link to the server page when the sites share an assigned server). A single site's alert has a first line that says it all ("Customer portal is DOWN · 30 min", "… is still DOWN", "… is back UP · down 30 min"), then the URL, the last error as the cause, server and ISP when set, exact times in the app's timezone ("13 Dec 14:02 SAST"), a hint by error type (`HINTS`) and links to the site page, the open Resolv ticket and the Email ISP link. A down alert goes out at once and its screenshot follows as a reply to it (a down site often keeps the screenshot waiting until it times out); an up alert's screenshot carries the alert as its caption, one post, unless the text is longer than `TelegramService::MAX_CAPTION_LENGTH`. A captioned photo is logged with its caption as the text.

A single site's outage is one Telegram thread: `TelegramIncidentThread::start()` keeps the down alert that got through as a `telegram_incident_posts` row (channel, Telegram message id, its log row, `down_at`), closing posts left open by earlier outages. A reminder then goes as a short reply to it (`reminderReply()`: "Still DOWN · 45 min" and the cause); without a post of the current outage in the site's channel it goes whole and becomes the post. The recovery replies to the post, and `recover()` closes it (a conditional update, so it happens once) and edits the post's title line to "✅ Customer portal recovered · down 30 min" (`recovered()`, logged as an `edit`). Posts are history, counted by `historyCounts()`. A combined server alert is the post of each site it lists (`startAll()`: one row per site, the same message); a combined reminder replies to it when all the sites share it (`sharedPostId()`, `serverReminderReply()`), and recoveries, together or one by one, reply to it and edit it once per message (`recoverAll()`): each recovered site's line is ticked (`tickRecovered()`) and, once the last is back, the title says "all sites recovered" (`allRecovered()`). After each edit the rows point at its log row, so the next edit starts from the edited text.

### ISP outage emails

A site's down alert carries an Email ISP link when its ISP has a support or info address: `IspOutageEmailService::linkFor()` signs a 7-day URL (no login, as it is opened from a phone's Telegram) to `IspOutageEmailController`, which opens a `mailto:` draft (To support, else info; CC the ISP's `cc_emails`, then our alert contacts picked for the ISP on its edit form (`outageCcContacts()`, pivot `alert_contact_isp_outage_cc`, active ones only, changes audited by name), then the site's own `isp_cc_emails` (site form), each address once whatever its case and never the To address; the site, URL, down since, failed checks and last error) and records it through `recordDraft()`. `isp_notifications` keeps every outage email to an ISP: ISP, site or server, the outage (`outage_started_at`, the site's `last_downtime_at`), `channel` (`mail_app` for now), `status` (`drafted`: opened in a mail app, whether it was sent is not known), To, CC, subject and body, and room for the sender, message id, the ISP's reference, the recovery and an error. A draft is recorded once per site and outage, however often the link is opened, under a lock on the site's row. Rows are history and never deleted: a site counts them in `historyCounts()`, an ISP with any cannot be permanently deleted, and a deleted user only empties `sent_by_user_id`. While `isp_email_sending` (Settings › General › ISP outage emails, off to start: turn it on once the sending domain has SPF, DKIM and DMARC) is on, the link shows a preview instead (To, CC, subject, body, and "Open in my mail app instead", not recorded) with a Send button: a POST to a separately signed, hour-long `isp-outage-email.send` URL (CSRF as usual), which `queueSend()` turns into a `queued` row (`channel` `app`, `sent_by_user_id` when someone is signed in) under the same lock, once per site and outage (`sentFor()`: queued, sending or sent; a failed one can be sent again). The site header offers the same as Notify ISP to those who may `notifyIsp` the site (`notify isps`), while it is down (`site.isp_email` from `forSiteHeader()`: the preview and whether this outage's email already went out, then shown as "ISP email sent · 14:05"); its Send posts to `monitored-sites.isp-email.send` (`NotifyIspController`), which queues it as the signed-in user. `SendIspOutageEmailJob` (one try) claims it as `sending` with a conditional update, sends `IspOutageEmail` (plain text, the stored subject and body) and records `sent` with the message id or `failed` with the error; it fails rather than sends if the switch was turned off meanwhile.

An email may list several of an ISP's sites. `isp_notification_sites` records every site an email covers with its outage (`IspNotification::sites()`, pivot `outage_started_at`); a single site's email has one row and keeps `monitored_system_id`, one about several has none there and `server_id` when they share a server. Whether a site was emailed (`sentFor()`, and the draft check) goes by these rows, so a site is emailed once per outage, whichever email covered it, and again in its next outage. A combined server down alert (`SiteAlertMessage::serverDown()`) links one email per ISP of its sites (`linksFor()`): the site's own link when the ISP has one site there, else a signed `isp-outage-email.group` URL (`isp` and the sorted `sites` ids, at most `MAX_GROUP_SITES`; `groupSites()` keeps only the ISP's own sites). That page drafts or previews and sends (`isp-outage-email.group.send`) one email for the sites not emailed yet in their outage (`recordDraftFor()`, `queueSendFor()`, the site rows locked in id order): "Service outage – 3 sites on web-01", one block per site. Before anyone emails the ISP, the preview pages and the site header's Notify ISP show `IspCauseHint`: HTTP failing with the BeaconX agent silent too is `connectivity` ("Likely the ISP"); one of the two still getting through is `not_isp` ("Probably not the ISP"); none when either signal is not monitored. For several sites (`forSites()`, `hintFor()`) it is `connectivity` only when every site says so.

Each ISP has an outage email policy (`isps.outage_email_policy`, ISP edit form): `manual` (the default), `ask` (the site's down alert gets a 📧 Email <ISP> button, `TelegramAlertButtons::ISP_EMAIL`, while sending is on and the ISP has an address; `TelegramCallbackHandler` sends it with `queueSend()` as the linked user who may `notifyIsp` the site, once per outage, and says who in the chat) or `auto`, emailed once an outage has lasted `outage_email_after_minutes` (null: `Isp::DEFAULT_EMAIL_AFTER_MINUTES`, at most a day). `isp-emails:send-due` (scheduler allowlist; a migration schedules it every minute) has `IspAutoEmailService` queue, with no sender, the emails due: while `isp_email_sending` is on, for active down sites of an `auto` ISP whose environment allows it (`environment_alert_policies.isp_email`, the ISP email column of Settings › Alerts by environment, off for every environment to start; `AlertPolicy::ispEmail()`), outside a maintenance window that suppresses alerts, when `IspCauseHint` says `connectivity`, past the wait and not emailed yet this outage. Sites of one ISP on one server share an email (`queueSendFor()`), so each site still goes once per outage.

The same command has `IspRecoveryEmailService` follow up emails WatchTowerX sent itself (`app` channel, `sent`, with a `message_id`, at most `MAX_AGE_DAYS` old) once every site they covered is back up or has moved on to a new outage (`isOver()`): it claims `recovery_sent_at` with a conditional update and queues `SendIspRecoveryEmailJob`, which sends `IspOutageRecoveryEmail` to the same To and CC as a reply ("Re: …", `In-Reply-To` and `References` naming the message id), one line per site with how long it was down, and the ISP's reference when noted. Never retried; a failure goes into the row's `error`. Whoever may `update` the ISP notes its reference (ticket number) on an email from the Outage emails tab (`PATCH isps.notifications.reference`, `IspNotificationReferenceController`).

The ISP page's Outage emails tab (`IspNotificationsPanel.vue`, prop `notifications` from `IspNotificationHistoryService`) lists the newest `MAX_ITEMS` with this month's count.

### Telegram channel routing

`AlertChannelResolver::nameFor($system, $type)` picks the Telegram channel of a system's alert: the system's own active channel, else the alert type's (below), else its environment's channel (`environment_alert_policies.telegram_config_id`, Settings › Alerts by environment, read through `AlertPolicy::telegramConfigIdFor()`), else the monitoring alerts channel (`monitoring_telegram_config_id`). An inactive or deleted channel falls through to the next. Whether an environment alerts on Telegram at all is still its `telegram` switch.

Each type of message (`App\Enums\TelegramAlertType`) may have a channel of its own (Settings › Telegram › Channels by alert type, `PATCH /settings/telegram-alert-routes`): `telegram_alert_routes` keeps one row per type and environment (`Environment::ALL` for every one) with a channel, `is_off`, or neither for the default; rows are `Audited` and only updated. `TelegramAlertRouter::channelFor()` gives the channel of the messages about the whole fleet (daily digest, security findings, WatchTowerX's own health): the type's active channel, else the monitoring alerts channel. Off (`isOff()`) stops only the Telegram message, never the email or the `Alert` row, so check it apart from a missing channel. An alert about a system (`isAboutSystem()`: outages, silent agents, resources, database and queue, cron problems, cron successes, expiry) passes its type to the resolver and sends only when `AlertPolicy::telegramFor($system, $type)`, while `telegram($system)` still decides whether an `Alert` row is written. A type about a system may also have a choice per environment (`environments()`), which comes before the one for every environment, so a channel for Production is used although the type is off elsewhere; `AlertPolicy::environmentOf()` gives a system's (Production for none). Off beats a site's own channel. Where alerts are grouped before they are sent (`UrlMonitorService`, `SendServerCronJobAlertJob`), group by the same type's channel. A new kind of alert needs a case, and `telegram:test-routing` a test for it.

Each environment may have quiet hours (`quiet_from`/`quiet_until`, wall-clock in the app timezone, may cross midnight). `AlertPolicy::silent($system, critical:)` is true inside them; every alert job passes it as `silent:` to `TelegramService` (`disable_notification`), so the alert still arrives without a sound. Only a first site or server down alert is critical and rings; reminders, recoveries, screenshots, resource, cron and beacon alerts go quietly. Nothing is held back.

### Telegram webhook

`POST /telegram/webhook/{config}` (`routes/telegram.php`, outside the web and api groups like the beacon route: no session or CSRF) takes the updates Telegram sends a channel's bot. `TelegramWebhookController` answers 404 for an inactive channel and 403 unless `X-Telegram-Bot-Api-Secret-Token` matches `TelegramWebhookService::secretFor()`, an HMAC of the bot token under the app key (nothing stored; a new token or APP_KEY needs a reconnect). It queues `HandleTelegramUpdateJob`; `TelegramUpdateHandler` answers `/start` in a private chat with a link to the profile and ignores the rest. Settings › Telegram's link button (`POST /api/settings/telegram-configs/webhook`, `update` policy) calls `setWebhook` for an active channel, refuses a non-https APP_URL, and stamps `webhook_connected_at`.

Users link their Telegram account from the profile (`TelegramLinkForm.vue`, `ProfileTelegramController`). `TelegramLinkService::startUrl()` caches a one-time token for 15 minutes and returns `https://t.me/<bot>?start=<token>` for the active channel connected last (bot name from `getMe`, cached). `/start <token>` makes `complete()` store the sender's `telegram_user_id` and `telegram_username` on the user (taking the account off anyone else; inactive users are not linked). The Telegram user id is what later buttons and commands use to know who acts.

A site's down alert (the full one, not a reminder reply) carries 👀 Acknowledge and 🔕 Mute 1 h buttons (`TelegramAlertButtons`, callback data `ack:<id>` / `mute:<id>`) when its channel's webhook is connected. `TelegramCallbackHandler` acts as the active user whose `telegram_user_id` pressed it, through the same policies as the web (`acknowledgeOutage`; `manageMaintenance` for the one-hour maintenance window via `MaintenanceWindowService`), answers on the button, and replies under the alert with who did what. The recovery edit drops the buttons.

The bot answers `/status` (counts, sites down longest first, maintenance), `/down` (every site down with its cause and who acknowledged) and `/help` in private chats and groups (`TelegramCommandHandler::COMMANDS`; `/cmd@OtherBot` is ignored). Senders must be linked and active with `viewAny` on sites; `/help` needs neither. Connecting a webhook also calls `setMyCommands`, so the commands show in Telegram's menu. `/start <token>` is only taken in a private chat.

### Inertia + Vue Patterns

- Controllers always return `Inertia::render('PageComponent', [...props])` — never `view()` on auth routes.
- Permission-reactive UI: `$page.props.auth.user.can?.permissionName` (shared by `SharePermissions` middleware).
- Named routes in Vue via Ziggy: `route('monitored-sites.index')`.
- Dropdown portals use `<Teleport to="body">` to avoid z-index clipping with sticky headers.
- One item's details over a list open in `Components/SidePanel.vue` (a slide-over with `useDialogFocus`; `.side-panel-section` and `.side-panel-facts` for its contents), not on a separate page. The Alerts tabs use it; days are grouped with `utils/groupByDay.js`, and stored Telegram messages (MarkdownV2) are shown through `utils/telegramText.js`.
- Chart.js charts use dynamic imports and `maintainAspectRatio: false`.

### Self-monitoring

`self-health:beat` runs every minute (scheduled in `routes/console.php`, a system task, not a `scheduled_tasks` row). It records the scheduler's beat, queues `RecordQueueHeartbeatJob` (unique; records the queue's beat and pings `HEARTBEAT_PING_URL`, an outside dead-man check, https only), and `SelfHealthService::checkQueue()` sends its channel (`TelegramAlertRouter`) one Telegram alert, directly and not queued, when the queue beat is over `STALE_MINUTES` old, and one when it is back. Beats live in the cache. `GET /api/health/self` answers 200 or 503 with states only, for an outside uptime monitor; Settings › General shows the System health card.

### Certificate and domain expiry

`expiry:check` (scheduler allowlist; a migration schedules it daily at 06:30) runs `ExpiryCheckService` over the active sites. For an https URL, `CertificateFetcher` reads the certificate from an address `PublicAddressGuard` resolves right before connecting (SNI from the host, chain not verified, so an expired certificate still has a date); `DomainExpiryFetcher` asks RDAP (`rdap.org`, fixed host) for the registered domain's expiration, once per domain per run. Results land in the `ssl_*` and `domain_*` columns of `monitored_systems`; a failed lookup keeps the last date and records `*_error`. A warning goes out once per threshold (30, 14 and 7 days, then on expiry), remembered in `ssl_alerted_days`/`domain_alerted_days` and cleared when a renewal moves the date beyond 30 days. `SendExpiryAlertJob` records an `Alert` (Critical at 7 days or less) and sends Telegram through `AlertPolicy` and the channel resolver, unless a maintenance window suppresses alerts. The Sites list shows `ExpiryBadges.vue` within 30 days; the site page's Details tab has a Certificate and domain section.

### Escalation and on-call

Each environment may set `escalate_after_minutes` (Settings › Alerts by environment, 1–1440; null = never). `alerts:escalate` (scheduler allowlist; a migration schedules it every minute) runs `EscalationService`: a down, active system whose outage is neither acknowledged nor already escalated (`escalated_at` no older than `last_downtime_at`, like the acknowledgement) and past its environment's limit is claimed by a conditional update and handed to `SendEscalationJob`, outside maintenance windows that suppress alerts. People put themselves on call on their Profile (`users.on_call`, `ProfileOnCallController`); the job pages the active ones who may `view` the system: a private Telegram message from the linking bot (`TelegramLinkService::linkBot()`) with the Acknowledge and Mute buttons to those who linked Telegram, and a `SiteEscalationAlert` email, each behind its global notification flag and never silenced by quiet hours. An `Alert` records who was paged, or that nobody was on call. Settings lists who is on call now.

### Audit log

Models that people edit use the `Audited` trait (`app/Models/Concerns`): sites, servers, ISPs, users, roles, environment alert policies, Telegram channels, alert contacts, scheduled tasks, the settings row, email monitors and rules, alert sounds, cron job settings. Each create, update, delete, force delete and restore made by a signed-in person (web or API token) goes through `AuditLogger` into `audit_logs` with the old and new values; the monitor's own writes (no signed-in user) are not recorded, a model leaves out its monitoring state in `auditIgnored()` and can limit its events in `auditEvents()` (the settings row records only updates). Attributes whose names contain password, token, secret, private_key or api_key are stored as `[redacted]`. A user's roles and a role's permissions live in Spatie pivot tables, so `RoleController` and `UserManagementController` call `AuditLogger::recordList()` with the names before and after (nothing when unchanged). Rows are history: never updated or deleted. Settings › Access › Audit log (`audit-log.index`, permission `view audit log`, admin-only to start) lists them with filters. A role's and a user's page have a History tab for those with the permission (`AuditHistoryService`, the latest `LIMIT` entries, `Components/Audit/AuditHistory.vue`): a user's own entries, and a role's own plus each user who was given or lost it (user entries whose `roles` list gained or dropped the role's current name). Its link opens the audit log filtered to the record (`type` and `subject`).

A new role can start from a template (`RoleTemplates`: Viewer, Operator) or a clone (`roles.create?from=<id>`, needs `view` on the source; `Clone` on the role page), which only fills the Create form: saving still goes through `grantPermissions`. `roles.compare` (`?roles[]=…`, up to `RoleComparisonService::MAX_ROLES`, `viewAny` plus `view` on each) shows roles side by side, one row per permission in area order, with a filter for the differences; it changes nothing.

Actions on a site have their own permissions instead of coming with `update monitored systems`: `manage maintenance` (`manageMaintenance`: schedules, the deploy maintenance API, Telegram's Mute), `run site checks` (`runCheck`), `notify isps` (`notifyIsp`: Notify ISP and Telegram's Email ISP), `manage outage tickets` (`manageOutageTicket`: Open ticket and Retry) and `manage cron jobs` (`manageCronJobs`). The migration that made them gave them to every role holding update, so nobody lost an action; the site page gets `canManageMaintenance` and `canManageCronJobs`. The one-off window on Edit site stays with update.

### Daily digest

`digest:send` (scheduler allowlist; a migration schedules it daily at 07:00) queues `SendDailyDigestJob`. `DailyDigestService::build()` gathers, for active systems: the sites down now (longest first, with who acknowledged), outages that started in the last 24 hours per site (`IncidentCountingService`), certificates and domains expiring within 30 days or lapsed (`ExpiryCheckService::daysLeft()`), cron jobs `withProblem()`, and the open high and critical security findings (counted, with those first seen in the period listed worst first; findings of a deleted site or server left out). `DailyDigestMessage` writes it for Telegram (each section cut to `MAX_ITEMS` lines, one "All quiet" line when there is no news; the security section links the `/security` overview), sent to the digest's channel (`TelegramAlertRouter`) without a sound under `send_monitored_site_notifications`; the `DailyDigest` mail lists everything (security findings linked to their site or server page, since its readers may lack `view security`), sent under `send_monitored_site_email` to active users who turned on Profile › Daily digest (`users.daily_digest`, `ProfileDailyDigestController`) and have `viewAny` on sites.

### Security findings

`security:evaluate` (scheduler allowlist; a migration schedules it hourly at :15) has `SecurityFindingService` run every `FindingSource` tagged `SecurityFindingService::SOURCE_TAG` (listed in `AppServiceProvider::SECURITY_FINDING_SOURCES`). Each source looks at the whole fleet and returns every `FindingData` it sees: a site or server (`subject_type` `site`/`server`, a morph map in `AppServiceProvider`), a fingerprint, a severity (`SecurityFinding::SEVERITIES`, low to critical), a title, a recommendation and details. `security_findings` keeps one row per subject, source and fingerprint: a new one opens, one seen again is refreshed, one a source no longer returns gets `resolved_at`, and one that comes back reopens (`reopened_count`, `alerted_at` cleared). Rows are history and never deleted. A source that throws is skipped, so its findings stay as they were rather than resolving.

Sources (`app/Services/Security/Sources`): `composer_advisory` (one per installed package an advisory affects, from `VulnerablePackageService`, as severe as its worst advisory, medium when Packagist gives none), `runtime_version` (PHP, Laravel, the database and cache servers and the OS from each active BeaconX site's newest snapshot with versions, `AgentFacts`, rated by `VersionStatusService`: end of life high, security fixes only or end of life within 90 days medium, behind the line's latest low; the OS belongs to the site's server when it has one), `beaconx_version` (an agent behind the newest BeaconX release: low, medium on an unsupported major), `debug_mode` (`security.debug_mode` on while the app's `environment` fact, BeaconX's `meta.environment`, is production, or the site is filed under Production when the agent sends none: critical), `os_updates` (per server, from `ServerSpecService::reportedOsUpdatesForServers()`, and per active BeaconX site on no server from its own reports, `reportedOsUpdatesForSystems()`: pending security updates high, other pending updates low, reboot required medium), `expiry` (a certificate or domain within 14 days high, lapsed critical), `github_alerts` (per site and tool, the newest Dependabot or code scanning snapshot of its linked, unarchived repository within 7 days with critical or high alerts: critical when any is critical; nothing while the GitHub integration is off, so they resolve), `app_settings` (`AppSettingsSource`, from BeaconX 9.4's `security.php_config` and `security.session_config`: `allow_url_include` on: high; `display_errors` on, counted only when read from a SAPI other than the CLI the agent runs in: medium; a session cookie not limited to https on an https site, or readable by scripts: medium; `SameSite=None`: low), `exposed_files` (`ExposedFilesSource`, from `security.exposed_files`: a `.env` every user on the server can read: high; one finding per file BeaconX lists in `public/`, fingerprint `public:<name>`: `.env*`, version control, `.ssh`, `.htpasswd`, `auth.json` and SQL/SQLite dumps critical, phpinfo/adminer pages, archives and backups high, the rest medium), `host_exposure` (`HostExposureSource`, from `security.listening_ports` and the opt-in `security.ssh`, filed under the site's server when it has one so sites sharing it raise each finding once: a database, cache or search port (`SERVICE_PORTS`) bound to every address or a public one: high, the Docker API (2375) critical, private and link-local binds ignored; SSH `PermitRootLogin yes`: high; password logins: medium), `site_scan` (`SiteScanSource`, per active https site from `security:scan`: the TLS setup from the newest scan that connected within 3 days, headers and cookies from the newest whose http checks worked, so a failed scan resolves nothing; a scan of another host than the URL's is ignored. Nothing newer than TLS 1.0/1.1, a certificate that does not verify, or a weak key: high; a cipher under 128 bits, no HSTS, no https redirect, or a cookie without Secure: medium; TLS 1.0/1.1 still accepted, short HSTS, missing CSP/X-Content-Type-Options/framing protection, version leaks, or a session cookie without HttpOnly: low) and `npm_advisory` (`NpmAdvisorySource`, one per site and installed npm package with a current OSV match, fingerprint `npm:<name>`, listing every affected version, as severe as its worst advisory, medium when OSV gives none). `environment`, `security.debug_mode` and BeaconX 9.4's `security.php_config`, `session_config`, `exposed_files`, `listening_ports` and `ssh` are agent facts (`HealthLogPayloadSplitter::STATIC_PATHS`), stored once per distinct value rather than on every health log.

The site page and the server page each have a Security tab (`Components/Security/SecurityFindingsPanel.vue`, prop `securityFindings` from `SecurityPanelService`): a site shows its own open findings and its server's, a server its own and its sites', worst first, with counts per severity, an A–F grade (`SecurityGrade`: F with anything critical, D with three or more high, C with one or two, B with medium, else A) and when `security:evaluate` last ran (`SecurityFindingService::EVALUATED_AT_CACHE_KEY`). Beside the findings, `SecurityGradeLegend.vue` explains the grade from the panel's `legend`: every grade's rule (`SecurityGrade::legend()`, worded beside the rules themselves), the fewest findings to resolve for a better one (`nextStep()`) and whether the server's or its sites' findings count too. Only a finding's https links and package advisories reach the page.

The fleet `/security` overview (`SecurityController`, `SecurityOverviewService`) lists every open finding worst first for users with `view security`, admin-only to start. It supports severity, source and environment filters and links each finding to its site or server; only https evidence and advisory links reach the Vue page.

After each run `security:evaluate` calls `SecurityFindingAlertService::queueNew()`, which claims every open finding of `MIN_SEVERITY` (high) or worse, or listed in `ALSO_ALERTED` (the medium `os_updates` reboot finding), whose `alerted_at` is empty with a conditional update. While `security_alerts` (Settings › General › Security, off to start) is off, claiming only marks the findings as seen: that is the baseline, so turning alerts on never sends the findings already open. While on, the claimed ids go to `SendSecurityFindingAlertJob`, which sends one quiet message to the security findings' channel (`TelegramAlertRouter`; `SecurityFindingAlertMessage`: worst first, each site or server linked, cut to `MAX_ITEMS`), leaving out findings resolved since. A finding that resolves and comes back has `alerted_at` cleared by `sync()`, so it alerts again.

### Site security scans

`security:scan` (scheduler allowlist; a migration schedules it daily at 06:45) has `SiteSecurityScanService` scan every active site whose URL is https, on the URL's port (443 by default), and keep one `site_security_scans` row per site per run (history, never deleted; counted in `historyCounts()`). It connects only to the first address `PublicAddressGuard` resolves right before the scan; a host that resolves to nothing public is recorded with that error and never contacted. `TlsProbe` tries a verified connection, then an unverified one (the chain error kept), first at OpenSSL's default security level and then lowered (`DEFAULT@SECLEVEL=0`) for endpoints that only speak legacy protocols, and records the negotiated protocol, cipher and bits, the certificate's key type and size, and which of TLS 1.0 and 1.1 the endpoint still accepts (the negotiated protocol must match). A scan that cannot connect is kept with its `error`.

Once TLS connects, `HeaderProbe` asks the same URL over https at the same vetted address (curl pinned with `CURLOPT_RESOLVE`, no redirects followed, certificates not verified) and keeps the status, the security headers sent (`SECURITY_HEADERS`: HSTS, CSP, X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy), headers that give away a version (`VERSION_HEADERS`, only when the value carries one: "nginx/1.18.0", not "nginx"), each cookie's name and Secure/HttpOnly/SameSite flags (never its value), and `https_redirect`: whether plain http on port 80, at the same address, redirects to https (null when port 80 does not answer). A failed https request is kept in `headers_error` beside the TLS results.

### Scheduler

Tasks are stored in `scheduled_tasks` (with cron expression + JSON options). `routes/console.php` loads them dynamically. Do not add `Schedule::command()` for tasks that users should manage via the UI.

### Authorization

All policies extend `BasePolicy` (admin bypass via `before()`). Use `Gate::allows()` / `$user->can()` / `$this->authorize()` in controllers. Never check `hasRole()` in controller logic. The custom `App\Models\Role` (not Spatie's) must always be used — it's registered in `AppServiceProvider`.

The role forms' permission grid (`Components/Roles/PermissionGrid.vue`) explains itself from `PermissionCatalog`: `AREAS` describes each area (a permission's name after its action) and `PERMISSIONS` the permissions whose name doesn't say it all, every one outside the grid included; a search box filters both. `PermissionCatalogTest` fails when a new permission or area has no description.

---

## Critical Rules (summary — see claudecode_rules.md for full detail)

- **Eloquent only** — no `DB::select()`, raw SQL, or stored procedures.
- **`$fillable` and `$casts` required** on every model; boolean/datetime/JSON/decimal columns need explicit casts.
- **SoftDeletes by default** on resource models; hard-delete only via explicit `forceDelete()`.
- **Multi-table writes** → wrap in `DB::transaction()`; HTTP side-effects go outside the transaction.
- **Feature flags before every alert** — check `is_feature_enabled()` before sending Telegram or email.
- **Telegram MarkdownV2** — all dynamic values must go through `escapeMarkdownV2()`.
- **`declare(strict_types=1)`** at the top of every new PHP file.
- **Constructor property promotion** with `readonly` for all injected dependencies.
- **Return types mandatory** on all public and protected methods.
- **No magic numbers** — use `private const` for thresholds, timeouts, retry counts.
- **Services are injected**, never instantiated with `new`.
- New async side-effects (email, Telegram) → queued Job, not inline in controller.

---

## Security Rules

### CSRF
- **Never bypass CSRF for named routes** — do not add login or any other route to `VerifyCsrfToken::$except` or skip CSRF in `handle()` based on `Origin`/`Referer` headers. Those headers are attacker-controlled.
- CORS and CSRF are orthogonal. `HandleCors` middleware manages cross-origin headers; `VerifyCsrfToken` must remain unconditional for all state-mutating web routes.
- The session cookie is `SameSite=none` (required for iframe embedding) — this means there is no browser-level CSRF mitigation; the token is the only defence.

### Artisan / Scheduled Tasks
- **Never call `Artisan::call()` with a raw DB-sourced or user-supplied string.** Always validate against an explicit `private const ALLOWED_COMMANDS = [...]` allowlist before dispatching.
- Enforce the same allowlist in both the `execute()` method and the `store()`/`update()` validation rules (`Rule::in(self::ALLOWED_COMMANDS)`).
- `php artisan tinker --execute="..."` is a registered command and provides full RCE — any unrestricted `Artisan::call()` path is a critical vulnerability.

### URL / SSRF
- Re-validate URLs against the private-IP blocklist immediately before each HTTP probe in `UrlMonitorService`, not only at form-submission time. DNS can change between validation and probe.
- Never pass a user-supplied URL to `Http::get()` without a same-tick DNS resolution check.
