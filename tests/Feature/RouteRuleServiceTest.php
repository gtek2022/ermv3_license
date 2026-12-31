<?php

use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\MasterAppRoute;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function manifest(): array
{
    return [
        ['name' => 'kpi.index', 'uri' => 'kpi', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\KpiController@index'],
        ['name' => 'kpi.data', 'uri' => 'kpi/data', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\KpiController@data'],
        ['name' => 'kpi.tender', 'uri' => 'kpi/tender/{id}', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\KpiController@tender'],
        ['name' => 'report.index', 'uri' => 'report', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\ReportController@index'],
        ['name' => null, 'uri' => 'outstanding', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\OutstandingController@index'],
    ];
}

it('stores a manifest grouped by name prefix and flags missing routes as stale', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', manifest());

    expect(MasterAppRoute::where('app_code', 'pds')->count())->toBe(5)
        ->and(MasterAppRoute::where('route_key', 'kpi.index')->value('group_prefix'))->toBe('kpi')
        ->and(MasterAppRoute::where('route_key', 'uri:outstanding')->value('group_prefix'))->toBe('outstanding');

    $service->storeManifest('pds', array_slice(manifest(), 0, 3));

    expect(MasterAppRoute::where('route_key', 'report.index')->value('is_stale'))->toBeTrue();
});

it('locks a group behind a feature with an FLK and captures identities', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', manifest());

    $rule = $service->lock('pds', 'kpi.*', 'kpi', 'KPI Lead Time');

    $feature = MasterAppFeature::where('app_code', 'pds')->where('feature_key', 'kpi')->first();
    expect($feature->requires_license)->toBeTrue()
        ->and($feature->feature_license_key_hash)->not->toBeNull()
        ->and($rule->identities['names'])->toContain('kpi.index', 'kpi.data', 'kpi.tender')
        ->and($rule->identities['uris'])->toContain('kpi', 'kpi/data');
});

it('orders rules most specific first so an allow beats a group lock', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', manifest());
    $service->lock('pds', 'kpi.*', 'kpi', 'KPI');
    $service->allow('pds', 'kpi.tender');

    $rules = $service->rulesFor('pds');

    expect($rules[1]['pattern'])->toBe('kpi.tender')
        ->and($rules[1]['action'])->toBe('allow')
        ->and($rules[2]['feature_key'])->toBe('kpi');
});

it('keeps a rule matching a renamed route through its identities', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', manifest());
    $rule = $service->lock('pds', 'kpi.*', 'kpi', 'KPI');

    $renamed = MasterAppRoute::create([
        'app_code' => 'pds', 'route_key' => 'performance.index', 'route_name' => 'performance.index',
        'uri' => 'kpi', 'methods' => 'GET', 'controller' => 'App\Http\Controllers\KpiController@index', 'group_prefix' => 'performance',
    ]);

    expect($service->matches($rule->fresh(), $renamed))->toBeTrue();
});

it('reports lock rules that match no current route', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', manifest());
    $service->lock('pds', 'forecast.*', 'forecast', 'Forecast');

    expect($service->orphanedRules('pds')->pluck('pattern')->all())->toBe(['forecast.*']);
    expect(MasterAppFeatureRoute::count())->toBe(1);
});

it('stores the root route even when its empty uri arrives as null', function () {
    $service = app(RouteRuleService::class);
    $service->storeManifest('pds', [['name' => 'home', 'uri' => null, 'methods' => ['GET'], 'controller' => 'Closure']]);

    expect(MasterAppRoute::where('route_name', 'home')->value('uri'))->toBe('')
        ->and($service->coversHome('pds', 'home'))->toBeTrue()
        ->and($service->coversHome('pds', 'kpi.*'))->toBeFalse()
        ->and($service->rulesFor('pds')[0]['names'])->toBe(['home']);
});
