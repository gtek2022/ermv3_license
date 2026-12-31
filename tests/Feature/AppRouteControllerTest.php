<?php

use App\Models\MasterApp;
use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\User;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Vinkla\Hashids\Facades\Hashids;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->masterApp = MasterApp::create(['code' => 'pds', 'name' => 'PD System', 'status' => 'active']);
    $this->hash = Hashids::encode($this->masterApp->id);
    app(RouteRuleService::class)->storeManifest('pds', [
        ['name' => 'kpi.index', 'uri' => 'kpi', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\KpiController@index'],
        ['name' => 'kpi.tender', 'uri' => 'kpi/tender/{id}', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\KpiController@tender'],
        ['name' => 'dashboard', 'uri' => '/', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\HomeController@index'],
        ['name' => 'report.yoy', 'uri' => 'report/yoy', 'methods' => ['GET'], 'controller' => 'App\Http\Controllers\ReportController@yoy'],
    ]);
});

it('shows route groups', function () {
    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")
        ->assertOk()->assertSee('kpi')->assertSee('Lisensikan')->assertSee('kpi.tender');
});

it('locks a group, frees one route and removes the rule', function () {
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'kpi.*', 'feature_name' => 'KPI'])->assertRedirect();
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/allow", ['pattern' => 'kpi.tender'])->assertRedirect();

    expect(MasterAppFeatureRoute::where('app_code', 'pds')->pluck('action', 'pattern')->all())
        ->toBe(['kpi.*' => 'require', 'kpi.tender' => 'allow']);

    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()->assertSee('Buat ulang FLK')->assertSee('Bebas');

    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/remove", ['pattern' => 'kpi.tender'])->assertRedirect();
    expect(MasterAppFeatureRoute::where('pattern', 'kpi.tender')->exists())->toBeFalse();
});

it('derives the FLK key from the route pattern and can reuse an existing FLK', function () {
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'kpi.*', 'feature_name' => 'KPI Lead Time'])
        ->assertSessionHas('flk_issued', fn ($f) => str_starts_with((string) $f['key'], 'FLK-') && $f['menu'] === 'KPI Lead Time');

    $feature = MasterAppFeature::where('app_code', 'pds')->sole();
    expect($feature->feature_key)->toBe('route_kpi')->and($feature->name)->toBe('KPI Lead Time')->and($feature->requires_license)->toBeTrue();

    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'report.yoy', 'feature_name' => 'x', 'feature_id' => $feature->id]);
    expect(MasterAppFeatureRoute::where('pattern', 'report.yoy')->value('master_app_feature_id'))->toBe($feature->id)
        ->and(MasterAppFeature::count())->toBe(1);

    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()->assertSee('Buat ulang FLK')->assertDontSee('name="feature_key"', false);
});
