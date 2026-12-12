# WatchTowerX — Claude Code Rules & Skills Profile

> This file is the authoritative AI context document for this repository.
> Read it before writing, reviewing, or refactoring any code in this project.
> Cross-reference with `storage/app/documentation/architecture_map.md` for the full route/table map.

---

## PROJECT SKILLS (Tech Stack Matrix)

### Core Framework

| Layer | Technology | Version |
|-------|-----------|---------|
| Language | PHP | `^8.4` (composer platform pinned to 8.4.1) |
| Framework | Laravel | `^13.0` |
| SPA Bridge | Inertia.js (Laravel adapter) | `^3.0` |
| Frontend Framework | Vue 3 | `^3.5` |
| CSS | Tailwind CSS (v4, legacy `tailwind.config.js` loaded via `@config`) | `^4.3` |
| Build Tool | Vite (laravel-vite-plugin) | `^8.3 / ^3.2` |
| API Auth | Laravel Sanctum | `^4.0` |
| RBAC | Spatie Laravel Permission | `^8.0` |
| Testing | PestPHP (PHPUnit 13) — against MySQL `watchtowerx_testing` | `^5.0` |
| Code Style | Laravel Pint | `^1.32` |

### Database

| Engine | Driver | Usage |
|--------|--------|-------|
| MySQL / MariaDB | `mysql` / `mariadb` (production) | Primary datastore — all application data |
| MySQL (test) | `mysql` | Test suite runs on a dedicated `watchtowerx_testing` database (see CLAUDE.md) |

**All data access is via Eloquent ORM.** There are no stored procedures, database views, or raw T-SQL statements in this codebase. Raw `DB::select()` / `DB::statement()` calls must not be introduced without an explicit architectural decision.

### Frontend Dependencies

| Package | Version | Purpose |
|---------|---------|---------|
| `@inertiajs/vue3` | `^3.11` | SPA routing / page components (built-in HTTP client; no axios dependency) |
| `chart.js` | `^4.6` | Dashboard analytics charts |
| `@vuepic/vue-datepicker` | `^14.0` | Date range pickers (props via `time-config` / `formats` / `input-attrs`; CSS classes `dp--*`) |
| `tightenco/ziggy` | `^2.0` | Named Laravel routes in JS |
| `axios` | `^1.21` | HTTP client for the app's own JSON/API calls |

### Infrastructure & Integrations

| Component | Package / Mechanism | Notes |
|-----------|-------------------|-------|
| Background Jobs | Laravel Queue (database driver) | `SendSiteDownAlertJob`, `SendSiteUpAlertJob` — queued, `tries=3`, `timeout=120` |
| Scheduler | `routes/console.php` + DB-driven `scheduled_tasks` table | Tasks loaded dynamically from DB at boot |
| Telegram Alerts | Direct Telegram Bot API via `Http::post()` | Abstracted in `TelegramService`; bot tokens encrypted at rest |
| Email Alerts | Laravel `Mail` facade + Mailables | Sent synchronously from Jobs; gated by feature flag |
| Screenshots | Browserless HTTP API (`ScreenshotService`) | Captured and sent to Telegram on down alerts; `BROWSERLESS_TOKEN` / `BROWSERLESS_ENDPOINT` |
| IMAP / Email Monitoring | `webklex/laravel-imap` `^6.2` | Inbound email processing for ticket systems |
| Feature Flags | DB singleton `configs` table + `ConfigService` | Accessed via `is_feature_enabled()` global helper |

---

## SYSTEM & CODEBASE RULES

### DATABASE RULES

#### 1. Eloquent Only — No Raw SQL
All database interactions **must** use Eloquent models or the Eloquent Query Builder. Never introduce:
- `DB::select()`, `DB::statement()`, `DB::unprepared()`
- Raw SQL string interpolation
- Stored procedures or database views

> **Why:** The codebase has no stored procedures and the MySQL strict mode is enabled (`'strict' => true`). Raw queries bypass the type-casting layer defined in model `$casts` arrays and would silently break boolean/datetime/array columns.

**Approved exceptions** (schema-only DDL the schema builder cannot express; no data access, no user input):
- `2026_11_19_000004_compress_health_logs` — `ALTER TABLE health_logs ROW_FORMAT=COMPRESSED KEY_BLOCK_SIZE=4, ALGORITHM=INPLACE, LOCK=NONE` (MySQL/MariaDB only; skipped on other drivers).

Any new exception must be agreed first and added to this list.

#### 2. Always Declare `$fillable` — Never Use `$guarded = []`
Every model must have an explicit `$fillable` array. Mass assignment must be intentional. Adding a new column to a table requires adding it to both the migration and the model's `$fillable` simultaneously.

#### 3. Always Declare `$casts`
Every boolean, datetime, JSON/array, and decimal column **must** be declared in `$casts`. Do not rely on PHP type coercion for database values.

```php
// Correct
protected $casts = [
    'is_active'      => 'boolean',
    'last_checked_at'=> 'datetime',
    'response_times' => 'array',
    'uptime_30d'     => 'decimal:2',
];
```

#### 4. SoftDeletes Is the Default Delete Strategy
Any model that represents a manageable resource (`MonitoredSystem`, `Isp`, `ScheduledTask`, `Role`) **must** use `SoftDeletes`. Hard deletion is only permitted via explicit `forceDelete()` controller actions. Always scope active queries with `withTrashed()` only when intentional.

#### 5. Wrap Multi-Step Writes in `DB::transaction()`
Any controller or service method that writes to more than one table in sequence must wrap those writes in `DB::transaction()`. External HTTP calls (Telegram, email) **must** remain outside the transaction.

```php
// Correct pattern (see BeaconController@store)
DB::transaction(function () use (...) {
    // all DB writes here
});

// HTTP side-effects — always outside the transaction
$this->sendAlerts(...);
```

#### 6. Indexes Must Accompany High-Volume Queries
Any new query that filters on `checked_at`, `occurred_at`, or any foreign key column on a high-write table (`monitored_system_status_logs`, `health_logs`, `errors`) **must** be accompanied by a migration that adds the appropriate index. Do not add queries against these tables without verifying the index exists.

#### 7. Config Values via `ConfigService` / `is_feature_enabled()` Only
Never read from the `configs` table directly in a controller or service. Always use:
- `is_feature_enabled('key')` — for boolean feature gates
- `app_config('key', $default)` — for typed values
- `ConfigService::set()` / `ConfigService::toggle()` — for writes (they bust the cache automatically)

The `configs` table is a singleton row; never call `Config::create()` or `Config::all()` outside `ConfigService`.

---

### ARCHITECTURAL RULES

#### 1. Business Logic Lives in Service Classes, Not Controllers
Controllers are thin. They are responsible for:
- Validating the request
- Calling a Service or dispatching a Job
- Returning an Inertia response or JSON

Complex logic (uptime calculation, probe retry loops, alert throttling) belongs in `app/Services/`. When a service grows beyond a single responsibility, split it by subdomain (e.g., `app/Services/MonitoredSystemServices/`).

```
app/Http/Controllers/   ← thin; validate, call service, respond
app/Services/           ← all business logic
app/Jobs/               ← async side-effects (email, Telegram, screenshots)
app/Models/             ← data access + simple domain methods (markHttpOnline, generateApiToken)
```

#### 2. Models May Hold Simple Domain Methods
It is acceptable to add methods directly to a model when the logic is purely about that model's own data (e.g., `markHttpOnline()`, `markHttpOffline()`, `recomputeOverallStatus()`, `addResponseTime()`). These methods must not trigger external HTTP calls or dispatch jobs — those belong in Services/Jobs.

#### 3. Inertia Page Responses — Always `Inertia::render()`
Web controllers must return `Inertia::render('PageComponent', [...props])`. Never return `view()` from an authenticated web route. JSON responses are only for API routes (`routes/api.php`) or AJAX sub-requests.

#### 4. Permissions Are Checked via Gate, Not Role String Comparison
Use `Gate::allows()` / `$user->can()` / `$this->authorize()`. Do not write `if ($user->hasRole('admin'))` inside controller logic (this is acceptable only in the `SharePermissions` middleware for sharing flags with the frontend). Register policies in `AuthServiceProvider` for each model.

**Permission names live only in `App\Enums\Permission`.**
- Policies call `$this->allows($user, Permission::X)` (`BasePolicy`), which uses `checkPermissionTo()` — a missing permission row denies instead of throwing `PermissionDoesNotExist` (a 500).
- Abilities with no model (dashboard, system settings) are gates in `AuthServiceProvider`, also built on the enum.
- Never pass a string literal to `hasPermissionTo()` / `checkPermissionTo()` / `hasAnyPermission()` in `app/` — `PermissionEnumTest` fails the build if you do.
- Adding a permission = add an enum case + grant it in `RolePermissionSeeder` + an additive data migration for deployed databases (see `2026_11_18_000006_ensure_all_permissions_exist.php`). Never remove permissions in a migration without a reversible `down()`.

#### 5. Custom Role Model Is Registered in `AppServiceProvider`
The app uses a custom `App\Models\Role` (extends Spatie's Role with SoftDeletes + protection on the `admin` role). The override is registered via:
```php
config(['permission.models.role' => \App\Models\Role::class]);
```
Never instantiate `Spatie\Permission\Models\Role` directly — always use `App\Models\Role`.

#### 6. Scheduler Is DB-Driven
Do not hardcode new `Schedule::command()` calls in `routes/console.php`. New recurring tasks should be inserted into the `scheduled_tasks` table (with a cron expression and optional `withoutOverlapping`/`runInBackground` options). The bootstrap loop in `routes/console.php` picks them up automatically.

Exception: internal bootstrap commands that must always run and cannot be managed by non-developer users may be added as hard-coded schedule entries, but they must be commented with a reason.

#### 7. Artisan Commands Are One-Responsibility
Each `app/Console/Commands/` class does one thing and delegates to a Service. The `handle()` method should be ≤ 20 lines. All probe logic lives in `UrlMonitorService`, not in `MonitorUrls`.

---

### NOTIFICATION & TELEMETRY RULES

#### 1. All Alerts Are Gated by Feature Flags
Before sending any Telegram or email notification, check the relevant feature flag:

```php
if (is_feature_enabled('send_monitored_site_notifications')) {
    // send Telegram
}
if (is_feature_enabled('send_monitored_site_email')) {
    // send email
}
```

Never send alerts unconditionally. The `telegram_disabled` flag is checked inside `TelegramService::sendMessage()` automatically — but the outer feature flags must still be checked before calling the service.

#### 2. Telegram Messages Must Use MarkdownV2 + `escapeMarkdownV2()`
All dynamic values inserted into a Telegram message string **must** be passed through `TelegramService::escapeMarkdownV2()` before concatenation. Parentheses and special characters must be escaped with `\\(` / `\\)` in literal string context.

```php
// Correct
"• " . $telegram->escapeMarkdownV2($label) . ": " . $telegram->escapeMarkdownV2($value) . "% " .
"\\(threshold: " . $telegram->escapeMarkdownV2((string) $threshold) . "%\\)"
```

#### 3. Telegram Bot Tokens Are Always Encrypted at Rest
`TelegramConfig::bot_token` uses mutator/accessor encryption via `Crypt::encryptString()`. Never store a raw bot token string in the database or in code. Retrieve tokens only via `TelegramConfigService::getToken($name)`.

#### 4. Combine Alerts — One Message per Event
Do not send multiple Telegram messages for the same logical event. If multiple metrics cross thresholds simultaneously, send one combined message. See `BeaconController::sendResourceThresholdAlerts()` for the reference pattern.

#### 5. Telegram Activity Is Always Logged
`TelegramService::logActivity()` is called automatically inside `sendMessage()` (including when the global kill-switch is active). Do not bypass this. The `telegram_activity` table is the audit trail for all outbound messages.

#### 6. Jobs for All Async Side-Effects
Email sending and screenshot capture are always dispatched as queued jobs (`SendSiteDownAlertJob`, `SendSiteUpAlertJob`). Never call `Mail::send()` synchronously from a controller. BeaconController is a deliberate exception (inline email for threshold alerts) — new alert types should follow the Job pattern.

#### 7. Alert Throttling — Respect `last_alert_sent_at`
Down alerts are only sent when `consecutive_failures === failureThreshold` (first confirmed down), or when `last_alert_sent_at` is more than 30 minutes in the past (reminder). Stamp `last_alert_sent_at = now()` **before** dispatching the job, not after, to avoid race conditions with queue latency.

#### 8. Log Failures — Never Silently Swallow Them
All external service calls (Telegram, email, screenshots) must log on failure via `Log::error()` with context including `server_id` / `site_id` and the error message. The pattern is:

```php
if (!$result['success']) {
    Log::error('Failed to send X', [
        'server_id' => $server->id,
        'error'     => $result['error'] ?? 'Unknown error',
    ]);
}
```

---

### EXTERNAL INTEGRATION RULES

#### 1. HTTP Calls via Laravel `Http` Facade Only
Use `Illuminate\Support\Facades\Http` for all outbound HTTP. Never use raw `curl_*` functions or `file_get_contents()` for remote URLs. This ensures consistent timeout handling and test mocking.

#### 2. SSL Verification Is Per-Site and User-Configurable
The `verify_ssl` boolean column on `MonitoredSystem` controls whether SSL certificates are verified during URL probes. Use `.when(!($site->verify_ssl ?? true), fn($h) => $h->withoutVerifying())`. Default is `true` (verify). Never disable verification globally.

#### 3. BeaconX Token Authentication
BeaconX agent requests are authenticated via the `AuthenticateBeacon` middleware using the `X-Beacon-Token` header matched against `monitored_systems.api_token`. Tokens are prefixed `ms_{id}_` + 64 random chars. The token must be regenerated via `MonitoredSystem::generateApiToken()` — never write a raw token string into code.

#### 4. IMAP Email Monitoring
The `webklex/laravel-imap` package processes inbound support emails. Email monitor commands (`MonitorRASupportEmail`, `MonitorSanralEmail`) are scheduled tasks. Any new inbound email handler must extend the established pattern in `app/Services/EmailHandlers/`.

---

### FORMATTING & STYLE RULES

#### 1. Strict Types on All New Files
Every new PHP file must begin with `declare(strict_types=1);` immediately after the opening `<?php` tag.

```php
<?php

declare(strict_types=1);

namespace App\Services;
```

#### 2. Constructor Property Promotion for Injected Dependencies
Use PHP 8.x constructor property promotion for all injected services and readonly values:

```php
// Correct
public function __construct(
    private readonly TelegramService $telegram,
    private readonly ScreenshotService $screenshots,
) {}

// Avoid
private TelegramService $telegram;
public function __construct(TelegramService $telegram) {
    $this->telegram = $telegram;
}
```

#### 3. Return Types Are Mandatory on All Public and Protected Methods
Every public and protected method must declare a return type. Use `void` when nothing is returned. Nullable returns must use `?Type` syntax.

```php
public function sendAlert(MonitoredSystem $server): void { ... }
public function findByToken(string $token): ?MonitoredSystem { ... }
```

#### 4. Typed Properties on All New Models
All model properties accessed in business logic must have corresponding `$casts` entries. New migration columns of type `boolean`, `json`, `datetime`, `decimal`, or `float` require a matching cast — not a runtime cast inside a method.

#### 5. No Magic Numbers — Use Private Constants
Threshold values, timeouts, retry counts, and interval durations must be defined as `private const` on the class that owns them. See `BeaconController::RESOURCE_ALERT_THRESHOLDS` and `UrlMonitorService::$failureThreshold` as reference.

```php
private const RESOURCE_ALERT_THRESHOLDS = [50, 75, 90];
private const FAILURE_THRESHOLD = 2;
```

#### 6. Service Classes Are Injected, Not Instantiated
Never call `new TelegramService()` or `new UrlMonitorService()` directly. Resolve from the container via constructor injection, `app(TelegramService::class)`, or method injection on Job `handle()` methods. This ensures the container can swap implementations in tests.

#### 7. Code Style — Laravel Pint (PSR-12 Based)
The project uses Laravel Pint for formatting. Run `./vendor/bin/pint` before committing. Do not submit code with mixed indentation, trailing spaces, or non-PSR-12 brace placement.

#### 8. No Comments That Describe What the Code Does
Comments are reserved for non-obvious WHY information (hidden constraints, workaround for a known bug, subtle invariant). Do not write docblocks on simple getters, setters, or self-evident methods. Do not write inline comments that restate the code.

---

## QUICK REFERENCE — PATTERN CHECKLIST

Use this before submitting any new feature or fix:

- [ ] New migration? → Added column to model `$fillable` and `$casts`
- [ ] New DB query on high-volume table? → Verified or added index in a migration
- [ ] Multi-table write? → Wrapped in `DB::transaction()`
- [ ] Telegram message? → All dynamic values escaped with `escapeMarkdownV2()`
- [ ] Alert dispatch? → Gated by `is_feature_enabled()` check
- [ ] External HTTP call? → Uses `Http::` facade, inside a try/catch, failure logged
- [ ] New async side-effect (email/Telegram)? → Dispatched as a queued Job
- [ ] New scheduled task? → Inserted into `scheduled_tasks` table, not hardcoded in `console.php`
- [ ] New PHP file? → Has `declare(strict_types=1)`, return types on all methods
- [ ] Business logic? → Lives in a Service class, not a Controller
- [ ] New injectable dependency? → Uses constructor property promotion with `readonly`
