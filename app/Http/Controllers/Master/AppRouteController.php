<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsAudit;
use App\Models\MasterApp;
use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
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

        return view('master.apps.routes', [
            'app' => $app,
            'groups' => $groups,
            'rules' => $rules,
            'orphans' => $this->rules->orphanedRules($app->code),
            'lastManifest' => $lastManifest,
            'features' => MasterAppFeature::where('app_code', $app->code)->orderBy('name')->get(),
        ]);
    }

    public function lock(Request $request, string $hash): RedirectResponse
    {
        $app = $this->findOrFail($hash);
        $data = $request->validate([
            'pattern' => 'required|string|max:255',
            'feature_key' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_\-]+$/'],
            'feature_name' => 'required|string|max:255',
        ]);

        $rule = $this->rules->lock($app->code, $data['pattern'], $data['feature_key'], $data['feature_name'], auth()->id());
        LicenseLogsAudit::record('route_locked', 'master_app', $app->id, ['new' => ['pattern' => $rule->pattern, 'feature_key' => $data['feature_key']]]);

        return back()->with('success', 'Route "'.$data['pattern'].'" dikunci dengan FLK '.$data['feature_key'].'. Client menerapkannya di heartbeat berikutnya.');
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
     * A default feature key for a group: "early-warning" → "early_warning".
     */
    public static function suggestedKey(string $prefix): string
    {
        return Str::snake(str_replace(['-', '.', '/'], '_', $prefix));
    }

    private function findOrFail(string $hash): MasterApp
    {
        $ids = Hashids::decode($hash);
        abort_if(empty($ids), 404);

        return MasterApp::findOrFail($ids[0]);
    }
}
