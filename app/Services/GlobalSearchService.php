<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\GitHubRepository;
use App\Models\Isp;
use App\Models\MonitoredSystem;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The search behind Ctrl K: sites, servers, ISPs and repositories whose names
 * (or addresses) contain the term, each type only for users who may see it,
 * and within a type the ones with problems first.
 */
class GlobalSearchService
{
    public const MAX_PER_TYPE = 6;

    public const MAX_TERM_LENGTH = 100;

    /**
     * @return list<array{key: string, label: string, items: list<array<string, mixed>>}>
     */
    public function search(User $user, string $term): array
    {
        $like = '%'.$this->escapeLike(trim($term)).'%';

        return array_values(array_filter([
            $user->can('viewAny', MonitoredSystem::class) ? $this->group('sites', 'Sites', $this->sites($like)) : null,
            $user->can('viewAny', Server::class) ? $this->group('servers', 'Servers', $this->servers($like)) : null,
            $user->can('viewAny', Isp::class) ? $this->group('isps', 'ISPs', $this->isps($like)) : null,
            $user->can('view-repos') ? $this->group('repos', 'Repos', $this->repos($like)) : null,
        ], fn (?array $group): bool => $group !== null && $group['items'] !== []));
    }

    /**
     * The sites down right now, for the palette before anything is typed.
     *
     * @return list<array<string, mixed>>
     */
    public function attention(User $user): array
    {
        if (! $user->can('viewAny', MonitoredSystem::class)) {
            return [];
        }

        $items = MonitoredSystem::query()
            ->where('is_active', true)
            ->where('is_online', false)
            ->orderBy('last_downtime_at')
            ->limit(self::MAX_PER_TYPE)
            ->get(['id', 'name', 'url', 'is_active', 'is_online'])
            ->map(fn (MonitoredSystem $site): array => [
                'id' => $site->id,
                'title' => $site->name,
                'detail' => $site->url,
                'status' => 'down',
                'url' => route('monitored-sites.show', $site),
            ])->all();

        return $items === [] ? [] : [$this->group('attention', 'Down now', $items)];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array{key: string, label: string, items: list<array<string, mixed>>}
     */
    private function group(string $key, string $label, array $items): array
    {
        return ['key' => $key, 'label' => $label, 'items' => $items];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sites(string $like): array
    {
        return MonitoredSystem::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', $like)->orWhere('url', 'like', $like))
            // Monitored sites before paused ones, and down before up.
            ->orderByDesc('is_active')
            ->orderBy('is_online')
            ->orderBy('name')
            ->limit(self::MAX_PER_TYPE)
            ->get(['id', 'name', 'url', 'is_active', 'is_online', 'env_type'])
            ->map(fn (MonitoredSystem $site): array => [
                'id' => $site->id,
                'title' => $site->name,
                'detail' => $site->url,
                'status' => ! $site->is_active ? 'paused' : ($site->is_online ? 'up' : 'down'),
                'url' => route('monitored-sites.show', $site),
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function servers(string $like): array
    {
        return Server::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', $like)
                ->orWhere('hostname', 'like', $like)
                ->orWhere('ip_addresses', 'like', $like))
            ->withCount(['monitoredSystems as down_count' => fn (Builder $query) => $query->where('is_active', true)->where('is_online', false)])
            ->orderByDesc('down_count')
            ->orderBy('name')
            ->limit(self::MAX_PER_TYPE)
            ->get(['id', 'name', 'hostname', 'is_active'])
            ->map(fn (Server $server): array => [
                'id' => $server->id,
                'title' => $server->name,
                'detail' => $server->hostname,
                'status' => ! $server->is_active ? 'paused' : ($server->getAttribute('down_count') > 0 ? 'down' : 'up'),
                'url' => route('servers.show', $server),
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function isps(string $like): array
    {
        return Isp::query()
            ->where(fn (Builder $query) => $query->where('name', 'like', $like)->orWhere('code', 'like', $like))
            ->orderBy('name')
            ->limit(self::MAX_PER_TYPE)
            ->get(['id', 'name', 'code'])
            ->map(fn (Isp $isp): array => [
                'id' => $isp->id,
                'title' => $isp->name,
                'detail' => $isp->code,
                'status' => null,
                'url' => route('isps.show', $isp),
            ])->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function repos(string $like): array
    {
        return GitHubRepository::query()
            ->where('full_name', 'like', $like)
            ->orderBy('archived')
            ->orderBy('name')
            ->limit(self::MAX_PER_TYPE)
            ->get(['id', 'name', 'full_name', 'archived'])
            ->map(fn (GitHubRepository $repo): array => [
                'id' => $repo->id,
                'title' => $repo->full_name,
                'detail' => $repo->archived ? 'Archived' : null,
                'status' => null,
                'url' => route('repos.index', ['q' => $repo->name]),
            ])->all();
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
