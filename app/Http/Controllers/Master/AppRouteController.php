<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\LicenseApp;
use App\Models\LicenseAppFeature;
use App\Models\LicenseFeatureActivation;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsAudit;
use App\Models\MasterApp;
use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\MasterAppMenu;
use App\Models\MasterAppRoute;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Vinkla\Hashids\Facades\Hashids;

/**
 * Master → Apps → Routes: lock a route group (or one route) behind an FLK, or mark it free.
 *
 * Routes come from the clients' heartbeat manifests (gemilang/license-client), so nothing about
 * which menu is paid lives in client code.
 */
class AppRouteController extends Controller
{
    public function __construct(protected RouteRuleService $rules) {}

    public function index(string $hash): View
    {
        $app = $this->findOrFail($hash);
        $routes = MasterAppRoute::where('app_code', $app->code)->orderBy('group_prefix')->orderBy('route_key')->get();
        $rules = MasterAppFeatureRoute::with('feature')->where('app_code', $app->code)->get();

        $groups = $routes->groupBy('group_prefix')->map(function ($items, $prefix) use ($rules) {
            $groupRule = $rules->firstWhere('pattern', $prefix.'.*') ?? $rules->firstWhere('pattern', 'uri:'.$prefix.'*');

            return [
                'prefix' => $prefix,
                'routes' => $items->map(function (MasterAppRoute $route) use ($rules) {
                    $match = $rules->filter(fn (MasterAppFeatureRoute $r) => $this->rules->matches($r, $route))
                        ->sortByDesc(fn ($r) => str_contains($r->pattern, '*') ? strlen($r->pattern) : 1000 + strlen($r->pattern))
                        ->first();

                    return ['route' => $route, 'rule' => $match, 'exact' => $rules->firstWhere('pattern', $route->route_name ?? 'uri:'.$route->uri)];
                }),
                'rule' => $groupRule,
                'stale' => $items->every(fn ($r) => $r->is_stale),
            ];
        });

        $lastManifest = LicenseInstallation::where('app_code', $app->code)->whereNotNull('route_manifest_hash')->max('last_success_at');

        // Sidebar menus as the client app shows them: section → parent → items, each with its lock.
        $menus = MasterAppMenu::where('app_code', $app->code)->orderBy('sort_order')->get()
            ->map(fn ($menu) => ['menu' => $menu, 'rule' => $this->rules->ruleForMenu($menu, $rules)]);
        $menuTree = $menus->groupBy(fn ($m) => $m['menu']->section ?: '—')
            ->map(fn ($items) => $items->groupBy(fn ($m) => $m['menu']->parent ?: ''));

        return view('master.apps.routes', [
            'app' => $app,
            'groups' => $groups,
            'rules' => $rules,
            'orphans' => $this->rules->orphanedRules($app->code),
            'menuTree' => $menuTree,
            'menuCount' => $menus->count(),
            'lastManifest' => $lastManifest,
            'features' => MasterAppFeature::where('app_code', $app->code)->where('requires_license', true)->orderBy('name')->get(),
            'liveActivations' => LicenseFeatureActivation::where('app_code', $app->code)->live()
                ->selectRaw('feature_key, count(*) as n')->groupBy('feature_key')->pluck('n', 'feature_key'),
        ]);
    }

    public function lock(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate([
            'pattern' => 'required|string|max:255',
            'feature_name' => 'required|string|max:255',
            // Optional: put this route group under an FLK that already exists (one key, several menus).
            'feature_id' => 'nullable|integer',
        ]);

        $existing = ! empty($data['feature_id'])
            ? MasterAppFeature::where('app_code', $app->code)->where('requires_license', true)->find($data['feature_id'])
            : null;
        // No key typed by the admin: an FLK belongs to a route group, so its internal key is derived
        // from the pattern. Existing keys (pds forecast, kpi, ...) are kept because customers hold them.
        $featureKey = $existing?->feature_key ?? self::keyForPattern($app->code, $data['pattern']);
        $featureName = $existing?->name ?? $data['feature_name'];

        $rule = $this->rules->lock($app->code, $data['pattern'], $featureKey, $featureName, auth()->id());
        $feature = MasterAppFeature::where('app_code', $app->code)->where('feature_key', $featureKey)->first();
        LicenseLogsAudit::record('route_locked', 'master_app', $app->id, ['new' => ['pattern' => $rule->pattern, 'feature_key' => $featureKey]]);

        return back()->with('flk_issued', $this->issuedPayload($app, $feature, $data['pattern']));
    }

    /**
     * Lock one or more menus (a whole parent menu, or a single item) under one FLK.
     */
    public function lockMenus(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate([
            'menu_ids' => 'required|array|min:1',
            'menu_ids.*' => 'integer',
            'feature_name' => 'required|string|max:255',
            'feature_id' => 'nullable|integer',
            'license_app_id' => 'nullable|integer',
        ]);
        $menus = MasterAppMenu::where('app_code', $app->code)->whereIn('id', $data['menu_ids'])->get();
        abort_if($menus->isEmpty(), 404);

        $existing = ! empty($data['feature_id'])
            ? MasterAppFeature::where('app_code', $app->code)->where('requires_license', true)->find($data['feature_id'])
            : null;
        $patterns = $menus->map->lockPattern()->unique()->values();
        if ($menus->contains->isHome() || $patterns->contains(fn (string $p) => $this->rules->coversHome($app->code, $p))) {
            return back()->with('error', 'Home (/) tidak bisa dikunci FLK: route ini dipakai setiap aplikasi untuk redirect setelah login.');
        }
        $featureKey = $existing?->feature_key ?? self::keyForPattern($app->code, $patterns->first());
        $featureName = $existing?->name ?? $data['feature_name'];

        foreach ($patterns as $pattern) {
            $this->rules->lock($app->code, $pattern, $featureKey, $featureName, auth()->id());
        }
        LicenseLogsAudit::record('menu_locked', 'master_app', $app->id, ['new' => ['menus' => $menus->pluck('label')->all(), 'patterns' => $patterns->all(), 'feature_key' => $featureKey]]);

        $feature = MasterAppFeature::where('app_code', $app->code)->where('feature_key', $featureKey)->first();
        $licenseApp = ! empty($data['license_app_id'])
            ? LicenseApp::with('licenseCompany.company')->where('app_code', $app->code)->find($data['license_app_id'])
            : null;
        if ($licenseApp && $feature) {
            $this->entitle($licenseApp, $feature);
        }

        return back()->with('flk_issued', $this->issuedPayload($app, $feature, $menus->pluck('label')->implode(', '), $licenseApp));
    }

    /**
     * Include a locked menu in a licence, so the FLK handed to that customer opens it.
     *
     * Only needed when the licence restricts features; a licence without entitlement rows already
     * includes everything.
     */
    protected function entitle(LicenseApp $licenseApp, MasterAppFeature $feature): void
    {
        if ($licenseApp->features()->doesntExist()) {
            return;
        }
        LicenseAppFeature::updateOrCreate(
            ['license_app_id' => $licenseApp->id, 'feature_key' => $feature->feature_key],
            ['app_code' => $licenseApp->app_code, 'status' => 'active', 'created_by' => auth()->id()]
        );
    }

    /**
     * What the admin hands to the customer after locking a menu: the FLK and how to use it.
     *
     * @return array{menu: string, app: string, key: string|null, term: string, customer: string|null}
     */
    protected function issuedPayload(MasterApp $app, ?MasterAppFeature $feature, string $menus, ?LicenseApp $licenseApp = null): array
    {
        return [
            'menu' => $feature?->name ?? $menus,
            'menus' => $menus,
            'app' => $app->name.' ('.$app->code.')',
            'key' => $feature?->retrieveFeatureLicenseKey(),
            'term' => $feature?->validityLabel() ?? '-',
            'customer' => $licenseApp?->licenseCompany?->company?->name,
        ];
    }

    /**
     * Unlock menus: remove the lock rules behind them.
     */
    public function unlockMenus(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate(['menu_ids' => 'required|array|min:1', 'menu_ids.*' => 'integer']);
        $rules = MasterAppFeatureRoute::where('app_code', $app->code)->where('action', MasterAppFeatureRoute::ACTION_REQUIRE)->get();
        $removed = MasterAppMenu::where('app_code', $app->code)->whereIn('id', $data['menu_ids'])->get()
            ->map(fn ($menu) => $this->rules->ruleForMenu($menu, $rules))->filter()->unique('id');
        foreach ($removed as $rule) {
            $this->rules->remove($app->code, $rule->pattern);
        }
        LicenseLogsAudit::record('menu_unlocked', 'master_app', $app->id, ['old' => ['patterns' => $removed->pluck('pattern')->all()]]);

        return back()->with('success', 'Kunci dibuka: '.($removed->pluck('pattern')->implode(', ') ?: 'tidak ada aturan').'.');
    }

    public function allow(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate(['pattern' => 'required|string|max:255']);

        $this->rules->allow($app->code, $data['pattern'], auth()->id());
        LicenseLogsAudit::record('route_allowed', 'master_app', $app->id, ['new' => ['pattern' => $data['pattern']]]);

        return back()->with('success', 'Route "'.$data['pattern'].'" ditandai Bebas.');
    }

    public function remove(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate(['pattern' => 'required|string|max:255']);

        $this->rules->remove($app->code, $data['pattern']);
        LicenseLogsAudit::record('route_rule_removed', 'master_app', $app->id, ['old' => ['pattern' => $data['pattern']]]);

        return back()->with('success', 'Aturan "'.$data['pattern'].'" dihapus.');
    }

    /**
     * Internal feature key for a route pattern: "early-warning.*" → "route_early_warning".
     * Made unique within the app so two patterns never share a key by accident.
     */
    public static function keyForPattern(string $appCode, string $pattern): string
    {
        $base = 'route_'.trim(preg_replace('/[^a-z0-9]+/', '_', strtolower(str_replace(['uri:', '*'], '', $pattern))), '_');
        $base = Str::limit($base !== 'route_' ? $base : 'route_root', 90, '');
        $taken = fn (string $key) => MasterAppFeature::where('app_code', $appCode)->where('feature_key', $key)
            ->whereNotIn('id', MasterAppFeatureRoute::where('app_code', $appCode)->where('pattern', $pattern)->pluck('master_app_feature_id')->filter())
            ->exists();
        $key = $base;
        for ($i = 2; $taken($key); $i++) {
            $key = $base.'_'.$i;
        }

        return $key;
    }

    private function findOrFail(string $hash): MasterApp
    {
        $ids = Hashids::decode($hash);
        abort_if(empty($ids), 404);

        return MasterApp::findOrFail($ids[0]);
    }
}
