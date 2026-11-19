<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\EmailMailbox;
use App\Models\TelegramConfig;
use App\Rules\PublicHost;
use App\Services\EmailMonitorService;
use App\Services\SystemServices\PublicAddressGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Webklex\IMAP\Facades\Client;

class EmailMailboxesController extends Controller
{
    private const INDEX_ROUTE = 'settings.email-mailboxes.index';

    /**
     * Standard IMAP (STARTTLS) and IMAPS ports. Allowing any port let the
     * connection test probe arbitrary services.
     */
    private const IMAP_PORTS = [143, 993];

    public function __construct(
        private readonly EmailMonitorService $emailMonitorService,
        private readonly PublicAddressGuard $addressGuard,
    ) {}

    public function index(): Response
    {
        $this->authorize('viewAny', EmailMailbox::class);

        $mailboxes = EmailMailbox::withTrashed()
            ->withCount('routingRules')
            ->orderBy('name')
            ->get()
            ->map(fn (EmailMailbox $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'host' => $m->host,
                'port' => $m->port,
                'encryption' => $m->encryption,
                'username_masked' => $this->maskUsername($m->username),
                'folder' => $m->folder,
                'mark_as_seen' => $m->mark_as_seen,
                'is_active' => $m->is_active,
                'last_checked_at' => $m->last_checked_at?->format('d M Y H:i'),
                'routing_rules_count' => $m->routing_rules_count,
                'deleted_at' => $m->deleted_at,
            ]);

        return Inertia::render('Settings/EmailMailboxes/Index', [
            'mailboxes' => $mailboxes,
        ]);
    }

    public function create(): Response
    {
        $this->authorize('create', EmailMailbox::class);

        return Inertia::render('Settings/EmailMailboxes/Create', [
            'telegramConfigs' => TelegramConfig::active()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', EmailMailbox::class);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'host' => ['required', 'string', 'max:255', new PublicHost],
            'port' => ['required', 'integer', Rule::in(self::IMAP_PORTS)],
            'encryption' => 'required|in:ssl,tls,none',
            'username' => 'required|string|max:500',
            'password' => 'required|string|max:500',
            'folder' => 'required|string|max:255',
            'mark_as_seen' => 'boolean',
            'is_active' => 'boolean',
        ]);

        EmailMailbox::create($validated);

        return redirect()->route(self::INDEX_ROUTE)
            ->with('success', 'Email mailbox created successfully.');
    }

    public function show(EmailMailbox $emailMailbox): Response
    {
        $this->authorize('view', $emailMailbox);

        $emailMailbox->load(['routingRules.fieldExtractions', 'routingRules.telegramConfig']);

        return Inertia::render('Settings/EmailMailboxes/Show', [
            'mailbox' => $this->formatMailboxForFrontend($emailMailbox),
        ]);
    }

    public function edit(EmailMailbox $emailMailbox): Response
    {
        $this->authorize('update', $emailMailbox);

        $emailMailbox->load(['routingRules.fieldExtractions', 'routingRules.telegramConfig']);

        return Inertia::render('Settings/EmailMailboxes/Edit', [
            'mailbox' => $this->formatMailboxForFrontend($emailMailbox),
            'telegramConfigs' => TelegramConfig::active()->orderBy('name')->get(['id', 'name', 'description']),
        ]);
    }

    public function update(Request $request, EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('update', $emailMailbox);

        $rules = [
            'name' => 'required|string|max:255',
            'host' => ['required', 'string', 'max:255', new PublicHost],
            'port' => ['required', 'integer', Rule::in(self::IMAP_PORTS)],
            'encryption' => 'required|in:ssl,tls,none',
            'folder' => 'required|string|max:255',
            'mark_as_seen' => 'boolean',
            'is_active' => 'boolean',
            // Password optional on update — only update if provided
            'username' => 'sometimes|string|max:500',
            'password' => 'sometimes|nullable|string|max:500',
        ];

        $validated = $request->validate($rules);

        // Only update credentials if explicitly provided
        if (empty($validated['password'])) {
            unset($validated['password']);
        }
        if (empty($validated['username'])) {
            unset($validated['username']);
        }

        $emailMailbox->update($validated);

        return redirect()->route(self::INDEX_ROUTE)
            ->with('success', 'Email mailbox updated successfully.');
    }

    public function destroy(EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('delete', $emailMailbox);

        $emailMailbox->delete();

        return redirect()->route(self::INDEX_ROUTE)
            ->with('success', 'Email mailbox deleted.');
    }

    public function restore(int $id): RedirectResponse
    {
        $emailMailbox = EmailMailbox::withTrashed()->findOrFail($id);
        $this->authorize('restore', $emailMailbox);

        $emailMailbox->restore();

        return redirect()->route(self::INDEX_ROUTE)
            ->with('success', 'Email mailbox restored.');
    }

    public function forceDelete(int $id): RedirectResponse
    {
        $emailMailbox = EmailMailbox::withTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $emailMailbox);

        $emailMailbox->forceDelete();

        return redirect()->route(self::INDEX_ROUTE)
            ->with('success', 'Email mailbox permanently deleted.');
    }

    public function toggleActive(EmailMailbox $emailMailbox): RedirectResponse
    {
        $this->authorize('update', $emailMailbox);

        $emailMailbox->update(['is_active' => ! $emailMailbox->is_active]);

        return redirect()->back()
            ->with('success', 'Email mailbox '.($emailMailbox->is_active ? 'activated' : 'deactivated').'.');
    }

    public function testConnection(EmailMailbox $emailMailbox): JsonResponse
    {
        $this->authorize('view', $emailMailbox);

        // Re-checked at connect time: DNS can change after the host was validated.
        if (! $this->addressGuard->isPublicHost((string) $emailMailbox->host)) {
            return response()->json([
                'success' => false,
                'message' => 'The mailbox host does not resolve to a public address.',
            ]);
        }

        try {
            $client = Client::make([
                'host' => $emailMailbox->host,
                'port' => $emailMailbox->port,
                'encryption' => $emailMailbox->encryption === 'none' ? false : $emailMailbox->encryption,
                'validate_cert' => true,
                'username' => $emailMailbox->username,
                'password' => $emailMailbox->password,
                'protocol' => 'imap',
            ]);

            $client->connect();
            $folder = $client->getFolder($emailMailbox->folder);
            $unseen = $folder->query()->unseen()->count();
            $client->disconnect();

            return response()->json([
                'success' => true,
                'message' => "Connected successfully. {$unseen} unseen message(s) in {$emailMailbox->folder}.",
            ]);
        } catch (\Throwable $e) {
            // The raw error distinguishes "port closed" from "not IMAP" and can echo
            // server details; it goes to the log, the browser gets a summary.
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Could not connect or log in. Check the host, port, encryption, credentials and folder.',
            ]);
        }
    }

    private function formatMailboxForFrontend(EmailMailbox $mailbox): array
    {
        return [
            'id' => $mailbox->id,
            'name' => $mailbox->name,
            'host' => $mailbox->host,
            'port' => $mailbox->port,
            'encryption' => $mailbox->encryption,
            'username' => $mailbox->username,
            'folder' => $mailbox->folder,
            'mark_as_seen' => $mailbox->mark_as_seen,
            'is_active' => $mailbox->is_active,
            'last_checked_at' => $mailbox->last_checked_at?->format('d M Y H:i'),
            'routing_rules' => $mailbox->routingRules->map(fn ($rule) => [
                'id' => $rule->id,
                'name' => $rule->name,
                'priority' => $rule->priority,
                'subject_contains' => $rule->subject_contains,
                'subject_regex' => $rule->subject_regex,
                'from_contains' => $rule->from_contains,
                'from_regex' => $rule->from_regex,
                'match_mode' => $rule->match_mode,
                'telegram_config_id' => $rule->telegram_config_id,
                'telegram_config' => $rule->telegramConfig ? [
                    'id' => $rule->telegramConfig->id,
                    'name' => $rule->telegramConfig->name,
                ] : null,
                'header_text' => $rule->header_text,
                'message_template' => $rule->message_template,
                'stop_processing' => $rule->stop_processing,
                'is_active' => $rule->is_active,
                'field_extractions' => $rule->fieldExtractions->map(fn ($fe) => [
                    'id' => $fe->id,
                    'field_name' => $fe->field_name,
                    'source' => $fe->source,
                    'extraction_type' => $fe->extraction_type,
                    'pattern' => $fe->pattern,
                    'attribute' => $fe->attribute,
                    'max_length' => $fe->max_length,
                    'fallback' => $fe->fallback,
                    'priority' => $fe->priority,
                ])->values(),
            ])->values(),
        ];
    }

    private function maskUsername(string $username): string
    {
        if (str_contains($username, '@')) {
            [$local, $domain] = explode('@', $username, 2);

            return mb_substr($local, 0, 3).'***@'.$domain;
        }

        return mb_substr($username, 0, 3).'***';
    }
}
