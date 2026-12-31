<?php

namespace App\Services\Licensing;

use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\MasterAppMenu;
use App\Models\MasterAppRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Route manifests from clients, and the route rules sent back to them.
 *
 * A rule is a pattern on the route name ("kpi.*", "report.yoy") plus the identities of every
 * route it matched when it was made: names, "METHOD uri" and controller@method. The client locks
 * a route when any of those match, so renaming a route alone does not release it.
 */
class RouteRuleService
{
    /**
     * Store a client's manifest. Routes missing from it are flagged stale, never deleted.
     *
     * @param  list<array{name?: string|null, uri: string, methods?: list<string>|string, controller?: string|null}>  $routes
     * @return array{added: int, stale: int}
     */
    public function storeManifest(string $appCode, array $routes): array
    {
        $seen = [];
        $added = 0;

        foreach ($routes as $entry) {
            // array_key_exists: the root route's "" uri arrives as null (ConvertEmptyStringsToNull).
            if (! is_array($entry) || ! array_key_exists('uri', $entry)) {
                continue;
            }
            $key = MasterAppRoute::keyFor($entry);
            $seen[] = $key;
            $methods = is_array($entry['methods'] ?? null) ? implode('|', $entry['methods']) : (string) ($entry['methods'] ?? 'GET');

            $route = MasterAppRoute::updateOrCreate(
                ['app_code' => $appCode, 'route_key' => Str::limit($key, 250, '')],
                [
                    'route_name' => isset($entry['name']) && $entry['name'] !== '' ? Str::limit((string) $entry['name'], 250, '') : null,
                    'uri' => Str::limit(ltrim((string) $entry['uri'], '/'), 250, ''),
                    'methods' => Str::limit($methods, 100, ''),
                    'controller' => isset($entry['controller']) ? Str::limit((string) $entry['controller'], 250, '') : null,
                    'group_prefix' => Str::limit(MasterAppRoute::groupFor($entry), 100, ''),
                    'is_stale' => false,
                    'last_seen_at' => now(),
                ]
            );
            if ($route->wasRecentlyCreated) {
                $added++;
            }
        }

        $stale = MasterAppRoute::where('app_code', $appCode)
            ->whereNotIn('route_key', $seen)
            ->where('is_stale', false)
            ->update(['is_stale' => true]);

        if ($added > 0) {
            $this->refreshIdentities($appCode);
        }

        return ['added' => $added, 'stale' => $stale];
    }

    /**
     * Store the sidebar menus a client reported. Merged by path: menus are filtered per user, so a
     * report never removes entries another user's report added.
     *
     * @param  list<array{label?: string, path?: string, parent?: string|null, section?: string|null, route_name?: string|null, uri?: string|null, controller?: string|null, order?: int}>  $menus
     */
    public function storeMenus(string $appCode, array $menus): int
    {
        $count = 0;
        foreach (array_slice($menus, 0, 500) as $menu) {
            if (! is_array($menu) || empty($menu['path']) || empty($menu['label'])) {
                continue;
            }
            MasterAppMenu::updateOrCreate(
                ['app_code' => $appCode, 'path' => Str::limit((string) $menu['path'], 250, '')],
                [
                    'label' => Str::limit((string) $menu['label'], 145, ''),
                    'parent' => isset($menu['parent']) ? Str::limit((string) $menu['parent'], 145, '') : null,
                    'section' => isset($menu['section']) ? Str::limit((string) $menu['section'], 145, '') : null,
                    'route_name' => isset($menu['route_name']) ? Str::limit((string) $menu['route_name'], 250, '') : null,
                    'uri' => isset($menu['uri']) || ! empty($menu['route_name']) ? Str::limit((string) ($menu['uri'] ?? ''), 250, '') : null,
                    'controller' => isset($menu['controller']) ? Str::limit((string) $menu['controller'], 250, '') : null,
                    'sort_order' => (int) ($menu['order'] ?? 0),
                    'last_seen_at' => now(),
                ]
            );
            $count++;
        }

        return $count;
    }

    /**
     * The lock rule that applies to a menu, if any (most specific first, like the client).
     */
    public function ruleForMenu(MasterAppMenu $menu, Collection $rules): ?MasterAppFeatureRoute
    {
        $route = $menu->asRoute();

        return $rules->filter(fn (MasterAppFeatureRoute $r) => $this->matches($r, $route))
            ->sortByDesc(fn (MasterAppFeatureRoute $r) => $this->specificity($r->pattern))
            ->first();
    }

    /**
     * Lock a group (or a single route) behind a feature, creating the feature and its FLK if needed.
     */
    public function lock(string $appCode, string $pattern, string $featureKey, string $featureName, ?int $userId = null): MasterAppFeatureRoute
    {
        if ($this->coversHome($appCode, $pattern)) {
            throw ValidationException::withMessages(['pattern' => 'Home (/) tidak bisa dikunci FLK: route ini dipakai setiap aplikasi untuk redirect setelah login.']);
        }
        $feature = MasterAppFeature::firstOrCreate(
            ['app_code' => $appCode, 'feature_key' => $featureKey],
            ['name' => $featureName, 'category' => 'route', 'requires_license' => true, 'is_active' => true, 'created_by' => $userId]
        );
        if (! $feature->requires_license) {
            $feature->update(['requires_license' => true]);
        }
        if (! $feature->feature_license_key_hash) {
            $feature->generateFeatureLicenseKey();
        }

        $rule = MasterAppFeatureRoute::updateOrCreate(
            ['app_code' => $appCode, 'pattern' => $pattern],
            ['master_app_feature_id' => $feature->id, 'action' => MasterAppFeatureRoute::ACTION_REQUIRE, 'created_by' => $userId]
        );
        $rule->update(['identities' => $this->mergeIdentities($rule->identities, $this->identitiesFor($appCode, $pattern))]);

        return $rule;
    }

    /**
     * Mark a route (or pattern) as free, overriding any broader lock.
     */
    public function allow(string $appCode, string $pattern, ?int $userId = null): MasterAppFeatureRoute
    {
        $rule = MasterAppFeatureRoute::updateOrCreate(
            ['app_code' => $appCode, 'pattern' => $pattern],
            ['master_app_feature_id' => null, 'action' => MasterAppFeatureRoute::ACTION_ALLOW, 'created_by' => $userId]
        );
        $rule->update(['identities' => $this->identitiesFor($appCode, $pattern)]);

        return $rule;
    }

    public function remove(string $appCode, string $pattern): void
    {
        // One by one, so model events fire and clients are pushed the change.
        MasterAppFeatureRoute::where('app_code', $appCode)->where('pattern', $pattern)->get()->each->delete();
    }

    /**
     * The rules for the token, most specific first.
     *
     * @return list<array{pattern: string, action: string, feature_key: string|null, feature_name: string|null, names: list<string>, uris: list<string>, controllers: list<string>}>
     */
    public function rulesFor(string $appCode): array
    {
        return array_merge([$this->homeRule($appCode)], $this->storedRules($appCode));
    }

    /**
     * Home ("/") is always open: every app redirects there after login, so locking it would lock
     * the whole app. Sent first, and the client applies the first rule that matches.
     *
     * @return array{pattern: string, action: string, feature_key: null, feature_name: null, names: list<string>, uris: list<string>, controllers: list<string>}
     */
    public function homeRule(string $appCode): array
    {
        return [
            'pattern' => 'uri:',
            'action' => MasterAppFeatureRoute::ACTION_ALLOW,
            'feature_key' => null,
            'feature_name' => null,
            'names' => $this->homeRouteNames($appCode),
            'uris' => [''],
            'controllers' => [],
        ];
    }

    /**
     * Would this pattern lock Home ("/")?
     */
    public function coversHome(string $appCode, string $pattern): bool
    {
        if (str_starts_with($pattern, 'uri:')) {
            return Str::is(substr($pattern, 4), '');
        }

        return collect($this->homeRouteNames($appCode))->contains(fn (string $name) => Str::is($pattern, $name));
    }

    /**
     * @return list<string>
     */
    protected function homeRouteNames(string $appCode): array
    {
        return MasterAppRoute::where('app_code', $appCode)->where('uri', '')->where('is_stale', false)
            ->whereNotNull('route_name')->pluck('route_name')->unique()->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function storedRules(string $appCode): array
    {
        return MasterAppFeatureRoute::with('feature')
            ->where('app_code', $appCode)
            ->get()
            ->filter(fn (MasterAppFeatureRoute $r) => $r->action === MasterAppFeatureRoute::ACTION_ALLOW || ($r->feature && $r->feature->is_active))
            ->sortByDesc(fn (MasterAppFeatureRoute $r) => $this->specificity($r->pattern))
            ->map(fn (MasterAppFeatureRoute $r) => [
                'pattern' => $r->pattern,
                'action' => $r->action,
                'feature_key' => $r->feature?->feature_key,
                'feature_name' => $r->feature?->name,
                'names' => array_values($r->identities['names'] ?? []),
                'uris' => array_values($r->identities['uris'] ?? []),
                'controllers' => array_values($r->identities['controllers'] ?? []),
            ])
            ->values()
            ->all();
    }

    /**
     * Lock rules whose pattern matches no current route: usually a rename the identities did not
     * catch, and a sign that a paid module may be open.
     *
     * @return Collection<int, MasterAppFeatureRoute>
     */
    public function orphanedRules(string $appCode): Collection
    {
        $routes = MasterAppRoute::where('app_code', $appCode)->where('is_stale', false)->get();

        return MasterAppFeatureRoute::where('app_code', $appCode)
            ->where('action', MasterAppFeatureRoute::ACTION_REQUIRE)
            ->get()
            ->filter(fn (MasterAppFeatureRoute $rule) => $routes->first(fn (MasterAppRoute $route) => $this->matches($rule, $route)) === null)
            ->values();
    }

    /**
     * Does this stored route fall under the rule, by name pattern or by a captured identity?
     */
    public function matches(MasterAppFeatureRoute $rule, MasterAppRoute $route): bool
    {
        if ($route->route_name && Str::is($rule->pattern, $route->route_name)) {
            return true;
        }
        if (str_starts_with($rule->pattern, 'uri:') && Str::is(substr($rule->pattern, 4), $route->uri)) {
            return true;
        }
        $ids = $rule->identities ?? [];
        if ($route->route_name && in_array($route->route_name, $ids['names'] ?? [], true)) {
            return true;
        }
        if ($route->controller && in_array($route->controller, $ids['controllers'] ?? [], true)) {
            return true;
        }

        return in_array($route->uri, $ids['uris'] ?? [], true);
    }

    /**
     * Add identities of newly reported routes that now fall under existing patterns.
     */
    protected function refreshIdentities(string $appCode): void
    {
        MasterAppFeatureRoute::where('app_code', $appCode)->get()->each(function (MasterAppFeatureRoute $rule) use ($appCode): void {
            $rule->update(['identities' => $this->mergeIdentities($rule->identities, $this->identitiesFor($appCode, $rule->pattern))]);
        });
    }

    /**
     * @return array{names: list<string>, uris: list<string>, controllers: list<string>}
     */
    protected function identitiesFor(string $appCode, string $pattern): array
    {
        $routes = MasterAppRoute::where('app_code', $appCode)->where('is_stale', false)->get()
            ->filter(function (MasterAppRoute $route) use ($pattern): bool {
                if (str_starts_with($pattern, 'uri:')) {
                    return Str::is(substr($pattern, 4), $route->uri);
                }

                return $route->route_name !== null && Str::is($pattern, $route->route_name);
            });

        return [
            'names' => $routes->pluck('route_name')->filter()->unique()->values()->all(),
            'uris' => $routes->pluck('uri')->filter()->unique()->values()->all(),
            // Controllers are only an identity when they serve no route outside the pattern,
            // otherwise a shared controller would lock unrelated routes.
            'controllers' => $routes->pluck('controller')->filter(fn ($c) => $c && ! str_contains($c, 'Closure'))
                ->unique()
                ->filter(fn ($c) => MasterAppRoute::where('app_code', $appCode)->where('controller', $c)->where('is_stale', false)
                    ->get()->every(fn (MasterAppRoute $r) => $routes->contains('id', $r->id)))
                ->values()->all(),
        ];
    }

    /**
     * Identities only grow, so a route keeps its lock after it is renamed.
     *
     * @param  array<string, list<string>>|null  $old
     * @param  array<string, list<string>>  $new
     * @return array{names: list<string>, uris: list<string>, controllers: list<string>}
     */
    protected function mergeIdentities(?array $old, array $new): array
    {
        $merged = [];
        foreach (['names', 'uris', 'controllers'] as $k) {
            $merged[$k] = array_values(array_unique(array_merge($old[$k] ?? [], $new[$k] ?? [])));
        }

        return $merged;
    }

    protected function specificity(string $pattern): int
    {
        return str_contains($pattern, '*') ? strlen(str_replace('*', '', $pattern)) : 1000 + strlen($pattern);
    }
}
