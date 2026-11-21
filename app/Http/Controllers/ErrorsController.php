<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Error;
use App\Services\SystemServices\TimezoneService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;


class ErrorsController extends Controller
{
    /**
     * Display a listing of scheduled tasks.
     */
    private const VALID_VIEWS = ['grouped', 'individual'];

    public function index(): Response
    {
        $this->authorize('viewAny', Error::class);

        $perPage   = request()->input('per_page', 15);
        $search    = request()->input('search', '');
        $siteId    = request()->input('site_id', '');
        $errorType = request()->input('error_type', '');
        $view      = in_array(request()->input('view'), self::VALID_VIEWS)
            ? request()->input('view')
            : 'grouped';

        $baseQuery = Error::query()
            ->with('monitoredSystem.isp')
            ->when(!empty($search), function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('error_message', 'like', "%{$search}%")
                        ->orWhere('error_code', 'like', "%{$search}%")
                        ->orWhere('error_type', 'like', "%{$search}%");
                });
            })
            ->when(!empty($siteId), function ($query) use ($siteId) {
                $query->where('system_id', $siteId);
            })
            ->when(!empty($errorType), function ($query) use ($errorType) {
                $query->where('error_type', $errorType);
            });

        if ($view === 'individual') {
            $errors = (clone $baseQuery)
                ->select('id', 'system_id', 'error_message', 'error_code', 'error_type', 'occurred_at')
                ->orderBy('occurred_at', 'desc')
                ->paginate($perPage);

            $errors->getCollection()->transform(function ($t) {
                $t->system_name    = $t->monitoredSystem ? $t->monitoredSystem->name : 'N/A';
                $t->system_url     = $t->monitoredSystem ? $t->monitoredSystem->url : 'N/A';
                $t->system_isp     = $t->monitoredSystem ? ($t->monitoredSystem->isp?->name ?? 'N/A') : 'N/A';
                $t->system_env_type = $t->monitoredSystem ? $t->monitoredSystem->env_type : 'N/A';
                $t->date_occurred  = Carbon::parse($t->occurred_at)->format(TimezoneService::DISPLAY_DATETIME);
                return $t;
            });
        } else {
            $errors = (clone $baseQuery)
                ->selectRaw('system_id, error_message, error_code, error_type, COUNT(*) as count, MAX(occurred_at) as last_occurred')
                ->groupBy('system_id', 'error_message', 'error_code', 'error_type')
                ->orderBy('last_occurred', 'desc')
                ->paginate($perPage);

            $errors->getCollection()->transform(function ($t) {
                $t->system_name    = $t->monitoredSystem ? $t->monitoredSystem->name : 'N/A';
                $t->system_url     = $t->monitoredSystem ? $t->monitoredSystem->url : 'N/A';
                $t->system_isp     = $t->monitoredSystem ? ($t->monitoredSystem->isp?->name ?? 'N/A') : 'N/A';
                $t->system_env_type = $t->monitoredSystem ? $t->monitoredSystem->env_type : 'N/A';
                $t->date_occurred  = Carbon::parse($t->last_occurred)->format(TimezoneService::DISPLAY_DATETIME);
                return $t;
            });
        }

        $sites = \App\Models\MonitoredSystem::select('id', 'name', 'url')
            ->orderBy('name')
            ->get();

        $errorTypes = \App\Models\Error::select('error_type')
            ->whereNotNull('error_type')
            ->distinct()
            ->pluck('error_type')
            ->sort()
            ->values();

        return Inertia::render('Errors/Index', [
            'errors'     => $errors,
            'sites'      => $sites,
            'errorTypes' => $errorTypes,
            'filters'    => [
                'search'     => $search,
                'per_page'   => $perPage,
                'site_id'    => $siteId,
                'error_type' => $errorType,
                'view'       => $view,
            ],
        ]);
    }
}
