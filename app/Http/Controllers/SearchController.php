<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GlobalSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ctrl K: the records matching what was typed, or the sites down right now
 * when nothing was typed yet.
 */
class SearchController extends Controller
{
    public function __construct(
        private readonly GlobalSearchService $search,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:'.GlobalSearchService::MAX_TERM_LENGTH],
        ]);
        $term = trim((string) ($validated['q'] ?? ''));

        return response()->json([
            'groups' => $term === ''
                ? $this->search->attention($request->user())
                : $this->search->search($request->user(), $term),
        ]);
    }
}
