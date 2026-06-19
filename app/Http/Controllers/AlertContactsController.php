<?php

namespace App\Http\Controllers;

use App\Models\AlertContact;
use App\Models\MonitoredSystem;
use App\Services\AlertContactService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AlertContactsController extends Controller
{
    public function __construct(private readonly AlertContactService $contactService) {}

    // ── Global contacts (Settings > Contacts) ──────────────────────────────────

    public function index()
    {
        if (!auth()->user()->hasPermissionTo('view system settings')) {
            abort(403);
        }

        return Inertia::render('Settings/Contacts/Index', [
            'contacts' => $this->contactService->getGlobalContacts(),
        ]);
    }

    public function store(Request $request)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name'                  => 'required|string|max:255',
            'email'                 => 'required|email|max:255',
            'is_active'             => 'boolean',
            'monitored_system_ids'  => 'nullable|array',
            'monitored_system_ids.*' => 'exists:monitored_systems,id',
        ]);

        $contact = AlertContact::create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $contact->monitoredSystems()->sync($validated['monitored_system_ids'] ?? []);

        return redirect()->back()->with('status', 'Contact added.');
    }

    public function update(Request $request, AlertContact $alertContact)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $validated = $request->validate([
            'name'                  => 'required|string|max:255',
            'email'                 => 'required|email|max:255',
            'is_active'             => 'boolean',
            'monitored_system_ids'  => 'nullable|array',
            'monitored_system_ids.*' => 'exists:monitored_systems,id',
        ]);

        $alertContact->update([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'is_active' => $validated['is_active'] ?? $alertContact->is_active,
        ]);

        $alertContact->monitoredSystems()->sync($validated['monitored_system_ids'] ?? []);

        return redirect()->back()->with('status', 'Contact updated.');
    }

    public function toggleActive(AlertContact $alertContact)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $alertContact->update(['is_active' => !$alertContact->is_active]);

        return redirect()->back()->with('status', 'Contact updated.');
    }

    public function destroy(AlertContact $alertContact)
    {
        if (!auth()->user()->hasPermissionTo('update system settings')) {
            abort(403);
        }

        $alertContact->delete();

        return redirect()->back()->with('status', 'Contact removed.');
    }

    // ── Site-level contacts (MonitoredSite > Contacts) ─────────────────────────

    public function siteStore(Request $request, MonitoredSystem $monitoredSite)
    {
        $this->authorize('update', $monitoredSite);

        $validated = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => 'required|email|max:255',
            'is_active' => 'boolean',
        ]);

        $contact = AlertContact::create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $contact->monitoredSystems()->attach($monitoredSite->id);

        return redirect()->back()->with('status', 'Site contact added.');
    }

    public function siteToggleActive(MonitoredSystem $monitoredSite, AlertContact $alertContact)
    {
        $this->authorize('update', $monitoredSite);

        $alertContact->update(['is_active' => !$alertContact->is_active]);

        return redirect()->back()->with('status', 'Contact updated.');
    }

    public function siteDestroy(MonitoredSystem $monitoredSite, AlertContact $alertContact)
    {
        $this->authorize('update', $monitoredSite);

        $alertContact->monitoredSystems()->detach($monitoredSite->id);

        return redirect()->back()->with('status', 'Site contact removed.');
    }
}
