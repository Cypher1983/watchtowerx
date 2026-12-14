<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Security\SecurityOverviewService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    public function __construct(private readonly SecurityOverviewService $security) {}

    public function index(Request $request): Response
    {
        $this->authorize('view-security');

        $filters = $request->validate([
            'severity' => ['nullable', Rule::in(['low', 'medium', 'high', 'critical'])],
            'source' => ['nullable', 'string', 'max:100'],
            'environment' => ['nullable', Rule::in(['all', 'production', 'staging', 'development'])],
        ]);

        return Inertia::render('Security/Index', [
            'overview' => $this->security->overview($filters),
        ]);
    }
}
