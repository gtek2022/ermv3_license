<?php

use App\Models\MasterApp;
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
    ]);
});

it('shows route groups', function () {
    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")
        ->assertOk()->assertSee('kpi')->assertSee('Lisensikan')->assertSee('kpi.tender');
});

it('locks a group, frees one route and removes the rule', function () {
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'kpi.*', 'feature_key' => 'kpi', 'feature_name' => 'KPI'])->assertRedirect();
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/allow", ['pattern' => 'kpi.tender'])->assertRedirect();

    expect(MasterAppFeatureRoute::where('app_code', 'pds')->pluck('action', 'pattern')->all())
        ->toBe(['kpi.*' => 'require', 'kpi.tender' => 'allow']);

    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()->assertSee('Dikunci')->assertSee('Bebas');

    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/remove", ['pattern' => 'kpi.tender'])->assertRedirect();
    expect(MasterAppFeatureRoute::where('pattern', 'kpi.tender')->exists())->toBeFalse();
});

it('rejects an invalid feature key', function () {
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'kpi.*', 'feature_key' => 'KPI LEAD', 'feature_name' => 'x'])
        ->assertSessionHasErrors('feature_key');
});
