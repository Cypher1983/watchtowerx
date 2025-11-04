<?php

namespace App\Http\Controllers;

use App\Models\Isp;
use App\Models\Country;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

class IspController extends Controller
{
    /**
     * Display a listing of ISPs.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Isp::class);

        $isps = Isp::withTrashed()
            ->with('country')
            ->orderBy('name')
            ->get()
            ->transform(function ($isp) {
                $isp->country_display = $isp->country_name ?: 'N/A';
                return $isp;
            });

        return Inertia::render('Isps/Index', [
            'isps' => $isps,
        ]);
    }

    /**
     * Show the form for creating a new ISP.
     */
    public function create()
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
    public function store(Request $request)
    {
        $this->authorize('create', Isp::class);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => 'required|string|max:10|unique:isps,code',
            'country_id' => 'nullable|exists:countries,id',
            'country_name' => 'nullable|string|max:100',
            'website' => 'nullable|url|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'info_email' => 'nullable|email|max:255',
            'info_phone' => 'nullable|string|max:50',
            'sales_email' => 'nullable|email|max:255',
            'sales_phone' => 'nullable|string|max:50',
            'support_email' => 'nullable|email|max:255',
            'support_phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        Isp::create([
            'name' => $request->name,
            'code' => strtoupper($request->code),
            'country_id' => $request->country_id,
            'country_name' => $request->country_name,
            'website' => $request->website,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'info_email' => $request->info_email,
            'info_phone' => $request->info_phone,
            'sales_email' => $request->sales_email,
            'sales_phone' => $request->sales_phone,
            'support_email' => $request->support_email,
            'support_phone' => $request->support_phone,
            'notes' => $request->notes,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('isps.index')
            ->with('message', 'ISP created successfully.');
    }

    /**
     * Display the specified ISP.
     */
    public function show($isp)
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('view', $isp);

        $isp->load('country');

        return Inertia::render('Isps/Show', [
            'isp' => $isp,
        ]);
    }

    /**
     * Show the form for editing the specified ISP.
     */
    public function edit($isp)
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        $countries = Country::orderBy('name')->get(['id', 'name', 'code']);

        return Inertia::render('Isps/Edit', [
            'isp' => $isp,
            'countries' => $countries,
        ]);
    }

    /**
     * Update the specified ISP in storage.
     */
    public function update(Request $request, $isp)
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'code' => ['required', 'string', 'max:10', Rule::unique('isps', 'code')->ignore($isp->id)],
            'country_id' => 'nullable|exists:countries,id',
            'country_name' => 'nullable|string|max:100',
            'website' => 'nullable|url|max:255',
            'contact_email' => 'nullable|email|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'info_email' => 'nullable|email|max:255',
            'info_phone' => 'nullable|string|max:50',
            'sales_email' => 'nullable|email|max:255',
            'sales_phone' => 'nullable|string|max:50',
            'support_email' => 'nullable|email|max:255',
            'support_phone' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:1000',
            'is_active' => 'boolean',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $isp->update([
            'name' => $request->name,
            'code' => strtoupper($request->code),
            'country_id' => $request->country_id,
            'country_name' => $request->country_name,
            'website' => $request->website,
            'contact_email' => $request->contact_email,
            'contact_phone' => $request->contact_phone,
            'info_email' => $request->info_email,
            'info_phone' => $request->info_phone,
            'sales_email' => $request->sales_email,
            'sales_phone' => $request->sales_phone,
            'support_email' => $request->support_email,
            'support_phone' => $request->support_phone,
            'notes' => $request->notes,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('isps.index')
            ->with('message', 'ISP updated successfully.');
    }

    /**
     * Remove the specified ISP from storage.
     */
    public function destroy($isp)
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
    public function restore($ispId)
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
    public function forceDelete($ispId)
    {
        $isp = Isp::withTrashed()->findOrFail($ispId);

        $this->authorize('forceDelete', $isp);

        $isp->forceDelete();

        return redirect()->route('isps.index')
            ->with('message', 'ISP permanently deleted successfully.');
    }

    /**
     * Toggle the active status of an ISP.
     */
    public function toggleActive($isp)
    {
        if (is_numeric($isp)) {
            $isp = Isp::findOrFail($isp);
        }

        $this->authorize('update', $isp);

        $isp->update([
            'is_active' => !$isp->is_active,
        ]);

        $status = $isp->is_active ? 'activated' : 'deactivated';

        return back()->with('message', "ISP {$status} successfully.");
    }

    /**
     * Export ISPs to CSV.
     */
    public function export(Request $request)
    {
        $this->authorize('viewAny', Isp::class);

        $search = $request->get('search');

        $query = Isp::query()
            ->with('country')
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('country_name', 'like', "%{$search}%")
                        ->orWhere('website', 'like', "%{$search}%")
                        ->orWhere('contact_email', 'like', "%{$search}%")
                        ->orWhere('notes', 'like', "%{$search}%");
                });
            })
            ->orderBy('name');

        $isps = $query->get();

        $filename = 'isps_export_' . now()->format('Y_m_d_H_i_s') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        $callback = function () use ($isps) {
            $file = fopen('php://output', 'w');

            // CSV headers
            fputcsv($file, [
                'ID',
                'Name',
                'Code',
                'Country',
                'Website',
                'Contact Email',
                'Contact Phone',
                'Info Email',
                'Info Phone',
                'Sales Email',
                'Sales Phone',
                'Support Email',
                'Support Phone',
                'Notes',
                'Active',
                'Created At',
                'Updated At'
            ]);

            foreach ($isps as $isp) {
                fputcsv($file, [
                    $isp->id,
                    $isp->name,
                    $isp->code,
                    $isp->country_name ?: ($isp->country?->name ?: 'N/A'),
                    $isp->website ?: '',
                    $isp->contact_email ?: '',
                    $isp->contact_phone ?: '',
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
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}
