<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GitHubRepository;
use App\Services\GitHub\RepositoryOverviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ReposController extends Controller
{
    public function __construct(private readonly RepositoryOverviewService $repos) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view-repos');

        $filters = $request->validate([
            'filter' => ['nullable', Rule::in(RepositoryOverviewService::FILTERS)],
            'site' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:100'],
            'archived' => ['nullable', 'boolean'],
        ]);

        return Inertia::render('Repos/Index', [
            'overview' => $this->repos->overview(Gate::allows('view-security-alerts'), $filters),
        ]);
    }

    /**
     * JSON for the repository slide-over. A repository gone from GitHub 404s.
     */
    public function show(GitHubRepository $repository): JsonResponse
    {
        Gate::authorize('view-repos');

        return response()->json([
            'data' => $this->repos->detail($repository, Gate::allows('view-security-alerts')),
        ]);
    }
}
