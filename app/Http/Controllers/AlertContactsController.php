<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AlertContactRequest;
use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AlertContactsController extends Controller
{
    public function __construct(private readonly AlertContactService $contactService) {}

    // ── Global contacts (Settings > Contacts) ──────────────────────────────────

    public function index(): Response
    {
        $this->authorize('viewAny', AlertContact::class);

        return Inertia::render('Settings/Contacts/Index', [
            'contacts' => $this->contactService->getGlobalContacts(),
        ]);
    }

    public function store(AlertContactRequest $request): RedirectResponse
    {
        $this->authorize('create', AlertContact::class);

        $validated = $request->validated();

        // The contact and its system links are written together or not at all.
        DB::transaction(function () use ($validated) {
            $contact = AlertContact::create([
                'name'      => $validated['name'],
                'email'     => $validated['email'],
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $contact->monitoredSystems()->sync($validated['monitored_system_ids'] ?? []);
        });

        return redirect()->back()->with('success', 'Contact added.');
    }

    public function update(AlertContactRequest $request, AlertContact $alertContact): RedirectResponse
    {
        $this->authorize('update', $alertContact);

        $validated = $request->validated();

        DB::transaction(function () use ($alertContact, $validated) {
            $alertContact->update([
                'name'      => $validated['name'],
                'email'     => $validated['email'],
                'is_active' => $validated['is_active'] ?? $alertContact->is_active,
            ]);

            $alertContact->monitoredSystems()->sync($validated['monitored_system_ids'] ?? []);
        });

        return redirect()->back()->with('success', 'Contact updated.');
    }

    public function toggleActive(AlertContact $alertContact): RedirectResponse
    {
        $this->authorize('toggleActive', $alertContact);

        $alertContact->update(['is_active' => !$alertContact->is_active]);

        return redirect()->back()->with('success', 'Contact updated.');
    }

    public function destroy(AlertContact $alertContact): RedirectResponse
    {
        $this->authorize('delete', $alertContact);

        $alertContact->delete();

        return redirect()->back()->with('success', 'Contact removed.');
    }

    // ── Site-level contacts (MonitoredSite > Contacts) ─────────────────────────

    public function siteStore(Request $request, MonitoredSystem $monitoredSite): RedirectResponse
    {
        $this->authorize('update', $monitoredSite);

        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|max:255',
            'is_active' => 'boolean',
        ]);

        DB::transaction(function () use ($validated, $monitoredSite) {
            $contact = AlertContact::create([
                'name'      => $validated['name'],
                'email'     => $validated['email'],
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $contact->monitoredSystems()->attach($monitoredSite->id);
        });

        return redirect()->back()->with('success', 'Site contact added.');
    }

    public function siteToggleActive(MonitoredSystem $monitoredSite, AlertContact $alertContact): RedirectResponse
    {
        $this->authorize('update', $monitoredSite);

        $alertContact->update(['is_active' => !$alertContact->is_active]);

        return redirect()->back()->with('success', 'Contact updated.');
    }

    public function siteDestroy(MonitoredSystem $monitoredSite, AlertContact $alertContact): RedirectResponse
    {
        $this->authorize('update', $monitoredSite);

        $alertContact->monitoredSystems()->detach($monitoredSite->id);

        return redirect()->back()->with('success', 'Site contact removed.');
    }
}
