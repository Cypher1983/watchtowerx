<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who changed what, newest first, filtered by person, kind of record, words in
 * the record's name and dates.
 */
class AuditLogController extends Controller
{
    private const PER_PAGE = 50;

    private const SEARCH_MAX_LENGTH = 100;

    public function index(Request $request): Response
    {
        Gate::authorize('view-audit-log');

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:'.self::SEARCH_MAX_LENGTH],
            'type' => ['nullable', 'string', 'max:100'],
            'user' => ['nullable', 'integer'],
            // One record's entries, from its page's History tab; needs the type.
            'subject' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $entries = AuditLog::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $q) => $query->where(fn (Builder $inner) => $inner
                ->where('subject_label', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('user_name', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('subject_type', $type))
            ->when(($filters['subject'] ?? null) && ($filters['type'] ?? null), fn (Builder $query) => $query->where('subject_id', $filters['subject']))
            ->when($filters['user'] ?? null, fn (Builder $query, int $user) => $query->where('user_id', $user))
            ->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('AuditLog/Index', [
            'entries' => $entries,
            'filters' => $filters,
            'types' => AuditLog::query()->distinct()->orderBy('subject_type')->pluck('subject_type'),
            'people' => User::query()->whereIn('id', AuditLog::query()->whereNotNull('user_id')->distinct()->select('user_id'))
                ->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
