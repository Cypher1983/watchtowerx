<?php

namespace App\Http\Controllers;

use App\Models\Error;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Carbon\Carbon;


class ErrorsController extends Controller
{
    /**
     * Display a listing of scheduled tasks.
     */
    public function index(): Response
    {
        $this->authorize('viewAny', Error::class);

        $perPage = request()->input('perPage', 15);
        $search = request()->input('search', '');

        $errors = Error::orderBy('occurred_at', 'desc')
            ->when(!empty($search), function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('error_message', 'like', "%{$search}%")
                        ->orWhere('error_code', 'like', "%{$search}%")
                        ->orWhere('error_type', 'like', "%{$search}%");
                });
            })
            ->paginate($perPage);

        $errors->getCollection()->transform(function ($t) {
            $t->system_name = $t->monitoredSystem ? $t->monitoredSystem->name : 'N/A';
            $t->system_url = $t->monitoredSystem ? $t->monitoredSystem->url : 'N/A';
            $t->system_isp = $t->monitoredSystem ? ($t->monitoredSystem->isp?->name ?? 'N/A') : 'N/A';
            $t->system_env_type = $t->monitoredSystem ? $t->monitoredSystem->env_type : 'N/A';
            $t->date_occurred = Carbon::parse($t->occurred_at)->format('d M Y H:i');
            return $t;
        });

        return Inertia::render('Errors/Index', [
            'errors' => $errors
        ]);
    }
}
