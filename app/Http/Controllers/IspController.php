<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\IspRequest;
use App\Models\AlertContact;
use App\Models\Country;
use App\Models\Isp;
use App\Services\Audit\AuditLogger;
use App\Services\Isp\IspNotificationHistoryService;
use App\Services\MonitoredSystemServices\DailyStatusService;
use App\Services\SystemServices\CsvExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IspController extends Controller
{
    /** Days in each site's status strip on the ISP page. */
    private const STRIP_DAYS = 30;

    public function __construct(
        private readonly DailyStatusService $dailyStatus,
        private readonly IspNotificationHistoryService $notificationHistory,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Display a listing of ISPs.
     */
    public function index(Request $request): Response
    {
        $this->authorize('viewAny', Isp::class);

        $isps = Isp::withTrashed()
            ->with('country')
            ->orderBy('name')
            ->get()
            ->transform(function ($isp) {
                $isp->country_display = $isp->country?->name ?: 'N/A';

                return $isp;
            });

        return Inertia::render('Isps/Index', [
            'isps' => $isps,
        ]);
    }

    /**
     * Show the form for creating a new ISP.
     */
    public function create(): Response
    {
        $this->authorize('create', Isp::class);

        $countries = Country::orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('Isps/Create', [
            'countries' => $countries,
        ]);
    }

    /**
     * Store a newly created ISP in storage.
     */
    public function store(IspRequest $request): RedirectResponse
    {
        $this->authorize('create', Isp::class);

        DB::transaction(function () use ($request) {
            $isp = Isp::create([
                'name' => $request->name,
                'code' => strtoupper($request->code),
                'country_id' => $request->country_id,
                'website' => $request->website,
                'info_email' => $request->info_email,
                'info_phone' => $request->info_phone,
                'sales_email' => $request->sales_email,
                'sales_phone' => $request->sales_phone,
                'support_email' => $request->support_email,
                'support_phone' => $request->support_phone,
                'cc_emails' => $request->validated('cc_emails'),
                'outage_email_policy' => $request->validated('outage_email_policy') ?? Isp::EMAIL_POLICY_MANUAL,
                'outage_email_after_minutes' => $request->validated('outage_email_after_minutes'),
                'notes' => $request->notes,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $this->syncOutageCcContacts($isp, $request);
        });

        return redirect()->route('isps.index')
            ->with('message', 'ISP created successfully.');
    }

    /**
     * Display the specified ISP.
     */
    public function show($isp): Response
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('view', $isp);

        $isp->load('country');

        // Sites this ISP carries (not deleted), worst first: what to mention on the call.
        $sites = $isp->monitoredSystems()
            ->orderByDesc('is_active')
            ->orderBy('is_online')
            ->orderBy('name')
            // Full rows: the appended status fields and today's uptime need them; an ISP has few sites.
            ->get();

        return Inertia::render('Isps/Show', [
            'isp' => $isp,
            'sites' => $sites,
            'notifications' => $this->notificationHistory->forIsp($isp),
            'canEditNotifications' => request()->user()?->can('update', $isp) ?? false,
            'dailyStatus' => Inertia::defer(fn () => $this->dailyStatus->forSystems(
                $sites,
                now()->subDays(self::STRIP_DAYS - 1),
                now(),
            )),
        ]);
    }

    /**
     * Show the form for editing the specified ISP.
     */
    public function edit($isp): Response
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        $countries = Country::orderBy('name')->get(['id', 'name', 'code']);

        $selected = $isp->outageCcContacts()->pluck('alert_contacts.id')->all();

        return Inertia::render('Isps/Edit', [
            'isp' => [...$isp->toArray(), 'outage_cc_contact_ids' => $selected],
            'countries' => $countries,
            // Active contacts to pick from, plus any inactive one already picked.
            'alertContacts' => AlertContact::query()
                ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $selected))
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'is_active']),
        ]);
    }

    /**
     * Update the specified ISP in storage.
     */
    public function update(IspRequest $request, $isp): RedirectResponse
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        DB::transaction(function () use ($request, $isp) {
            $isp->update([
                'name' => $request->name,
                'code' => strtoupper($request->code),
                'country_id' => $request->country_id,
                'website' => $request->website,
                'info_email' => $request->info_email,
                'info_phone' => $request->info_phone,
                'sales_email' => $request->sales_email,
                'sales_phone' => $request->sales_phone,
                'support_email' => $request->support_email,
                'support_phone' => $request->support_phone,
                'cc_emails' => $request->validated('cc_emails'),
                ...$request->safe()->only(['outage_email_policy', 'outage_email_after_minutes']),
                'notes' => $request->notes,
                'is_active' => $request->boolean('is_active'),
            ]);

            $this->syncOutageCcContacts($isp, $request);
        });

        return redirect()->route('isps.index')
            ->with('message', 'ISP updated successfully.');
    }

    /**
     * Remove the specified ISP from storage.
     */
    public function destroy($isp): RedirectResponse
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('delete', $isp);

        $isp->delete();

        return redirect()->route('isps.index')
            ->with('message', 'ISP deleted successfully.');
    }

    /**
     * Restore the specified soft deleted ISP.
     */
    public function restore($ispId): RedirectResponse
    {
        $isp = Isp::withTrashed()->findOrFail($ispId);

        $this->authorize('restore', $isp);

        $isp->restore();

        return redirect()->route('isps.index')
            ->with('message', 'ISP restored successfully.');
    }

    /**
     * Permanently delete the specified ISP.
     */
    public function forceDelete($ispId): RedirectResponse
    {
        $isp = Isp::withTrashed()->findOrFail($ispId);

        $this->authorize('forceDelete', $isp);

        $notifications = $isp->notifications()->count();

        if ($notifications > 0) {
            return back()->withErrors([
                'force_delete' => "\"{$isp->name}\" cannot be permanently deleted because it has outage email history (".number_format($notifications).' ISP notifications). It remains soft-deleted and can be restored.',
            ]);
        }

        $isp->forceDelete();

        return redirect()->route('isps.index')
            ->with('message', 'ISP permanently deleted successfully.');
    }

    /**
     * Toggle the active status of an ISP.
     */
    public function toggleActive($isp): RedirectResponse
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        $isp->update([
            'is_active' => ! $isp->is_active,
        ]);

        $status = $isp->is_active ? 'activated' : 'deactivated';

        return back()->with('message', "ISP {$status} successfully.");
    }

    /**
     * Export ISPs to CSV.
     */
    public function export(Request $request, CsvExporter $csv): StreamedResponse
    {
        $this->authorize('export', Isp::class);

        $search = $request->get('search');

        $query = Isp::query()
            ->with('country')
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhereHas('country', function ($countryQuery) use ($search) {
                            $countryQuery->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                        })
                        ->orWhere('website', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $isps = $query->get();

        return $csv->download('isps', [
            'ID',
            'Name',
            'Code',
            'Country',
            'Website',
            'Info Email',
            'Info Phone',
            'Sales Email',
            'Sales Phone',
            'Support Email',
            'Support Phone',
            'Notes',
            'Active',
            'Created At',
            'Updated At',
        ], $isps->map(fn ($isp) => [
            $isp->id,
            $isp->name,
            $isp->code,
            $isp->country?->name ?: 'N/A',
            $isp->website ?: '',
            $isp->info_email ?: '',
            $isp->info_phone ?: '',
            $isp->sales_email ?: '',
            $isp->sales_phone ?: '',
            $isp->support_email ?: '',
            $isp->support_phone ?: '',
            $isp->notes ?: '',
            $isp->is_active ? 'Yes' : 'No',
            $isp->created_at->format('Y-m-d H:i:s'),
            $isp->updated_at->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Our alert contacts copied on this ISP's outage emails, when the form
     * sent them; the change is audited by name.
     */
    private function syncOutageCcContacts(Isp $isp, IspRequest $request): void
    {
        if (! $request->has('outage_cc_contact_ids')) {
            return;
        }

        $before = $isp->outageCcContacts()->pluck('name')->all();
        $isp->outageCcContacts()->sync($request->validated('outage_cc_contact_ids') ?? []);
        $after = $isp->outageCcContacts()->pluck('name')->all();

        $this->audit->recordList($isp, 'outage_cc_contacts', $before, $after);
    }
}
