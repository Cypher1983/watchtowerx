<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GitHub\RepositoryOverviewService;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ReposController extends Controller
{
    public function __construct(private readonly RepositoryOverviewService $repos) {}

    public function index(): Response
    {
        Gate::authorize('view-repos');

        return Inertia::render('Repos/Index', [
            'overview' => $this->repos->overview(Gate::allows('view-security-alerts')),
        ]);
    }
}
