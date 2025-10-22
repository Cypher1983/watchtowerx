<?php

namespace App\Http\Controllers;

use App\Models\Error;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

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

        $errors = Error::orderBy('occurred_at')
            ->when($search, fn($query) => $query->where('error_message', 'like', "%{$search}%")
            ->orWhere('error_code', 'like', "%{$search}%")
            ->orWhere('error_type', 'like', "%{$search}%"))
            ->paginate($perPage);

        return Inertia::render('Errors/Index', [
            'errors' => $errors
        ]);
    }
}
