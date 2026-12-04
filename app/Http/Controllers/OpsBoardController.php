<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Resolv\OpsBoardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OpsBoardController extends Controller
{
    public function __construct(private readonly OpsBoardService $board) {}

    public function index(Request $request): Response
    {
        Gate::authorize('view-ops-board');

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(OpsBoardService::STATUS_FILTERS)],
            'priority' => ['nullable', Rule::in(OpsBoardService::PRIORITY_FILTERS)],
            'application' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'sla' => ['nullable', Rule::in(OpsBoardService::SLA_FILTERS)],
        ]);

        return Inertia::render('OpsBoard/Index', [
            'board' => $this->board->board($filters),
        ]);
    }
}
