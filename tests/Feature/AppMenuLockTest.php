<?php

use App\Models\LicenseApp;
use App\Models\LicenseAppFeature;
use App\Models\LicenseCompany;
use App\Models\MasterApp;
use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\MasterAppMenu;
use App\Models\User;
use App\Services\Licensing\LicenseTokenIssuer;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LucaLongo\Licensing\Models\License;
use Vinkla\Hashids\Facades\Hashids;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->masterApp = MasterApp::create(['code' => 'ermv3', 'name' => 'ERM', 'status' => 'active']);
    $this->hash = Hashids::encode($this->masterApp->id);
    $svc = app(RouteRuleService::class);
    $svc->storeManifest('ermv3', [
        ['name' => 'early-warning.upload.index', 'uri' => 'early-warning/upload', 'methods' => ['GET'], 'controller' => 'Ew@upload'],
        ['name' => 'early-warning.data.index', 'uri' => 'early-warning/data', 'methods' => ['GET'], 'controller' => 'Ew@data'],
        ['name' => 'early-warning.data.export', 'uri' => 'early-warning/data/export', 'methods' => ['GET'], 'controller' => 'Ew@export'],
        ['name' => 'dashboard', 'uri' => '/', 'methods' => ['GET'], 'controller' => 'Home@index'],
    ]);
    $svc->storeMenus('ermv3', [
        ['label' => 'Home', 'path' => '/', 'section' => 'Performance', 'route_name' => 'dashboard', 'uri' => '/', 'order' => 0],
        ['label' => 'Early Warning Upload', 'path' => '/early-warning/upload', 'parent' => 'Early Warning', 'section' => 'Risk', 'route_name' => 'early-warning.upload.index', 'uri' => 'early-warning/upload', 'order' => 1],
        ['label' => 'Early Warning Data', 'path' => '/early-warning/data', 'parent' => 'Early Warning', 'section' => 'Risk', 'route_name' => 'early-warning.data.index', 'uri' => 'early-warning/data', 'order' => 2],
    ]);
});

it('derives the lock pattern from the menu route', function () {
    expect(MasterAppMenu::where('label', 'Early Warning Data')->first()->lockPattern())->toBe('early-warning.data.*')
        ->and(MasterAppMenu::where('label', 'Home')->first()->lockPattern())->toBe('dashboard');
});

it('shows the menu tree and locks a parent menu under one FLK', function () {
    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()
        ->assertSee('Menu aplikasi (3)')->assertSee('Early Warning Data')->assertSee('Kunci menu ini');

    $ids = MasterAppMenu::where('parent', 'Early Warning')->pluck('id')->all();
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/menus/lock", ['menu_ids' => $ids, 'feature_name' => 'Early Warning'])
        ->assertSessionHas('flk_issued', fn ($f) => $f['menu'] === 'Early Warning');

    expect(MasterAppFeature::where('app_code', 'ermv3')->count())->toBe(1)
        ->and(MasterAppFeatureRoute::pluck('pattern')->sort()->values()->all())->toBe(['early-warning.data.*', 'early-warning.upload.*'])
        ->and(MasterAppFeatureRoute::distinct()->count('master_app_feature_id'))->toBe(1);

    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/menus/unlock", ['menu_ids' => [$ids[1]]]);
    expect(MasterAppFeatureRoute::pluck('pattern')->all())->toBe(['early-warning.upload.*']);
});

it('stores menus sent with the v2 heartbeat', function () {
    $key = 'LIC-MENU-TEST-0001';
    $company = LicenseCompany::create(['company_id' => 1, 'license_key' => $key, 'license_key_hash' => LicenseCompany::hashKey($key), 'status' => 'active', 'activated_at' => now(), 'max_installations' => 1]);
    LicenseApp::create(['license_company_id' => $company->id, 'app_code' => 'ermv3', 'status' => 'active', 'max_installations' => 1]);
    License::create(['key_hash' => License::hashKey($key), 'status' => 'active', 'activated_at' => now(), 'max_usages' => 1, 'meta' => []]);
    $issuer = Mockery::mock(LicenseTokenIssuer::class);
    $issuer->shouldReceive('issue')->andReturn(['v' => 2]);
    app()->instance(LicenseTokenIssuer::class, $issuer);

    $base = ['license_key' => $key, 'app_code' => 'ermv3', 'fingerprint' => str_repeat('d', 64), 'installation_uuid' => 'u-menu'];
    $this->postJson('/api/platform/v2/activate', $base)->assertOk();
    $this->postJson('/api/platform/v2/heartbeat', $base + ['route_manifest_hash' => 'h', 'routes' => [['name' => 'risk.index', 'uri' => 'risk', 'methods' => ['GET']]],
        'menus' => [['label' => 'Risk Register', 'path' => '/risk', 'section' => 'Risk', 'route_name' => 'risk.index', 'uri' => 'risk']]])->assertOk();

    expect(MasterAppMenu::where('label', 'Risk Register')->value('route_name'))->toBe('risk.index');
});

it('names the locked menus on the licence page', function () {
    $company = LicenseCompany::create(['company_id' => 1, 'license_key' => 'LIC-M', 'license_key_hash' => 'hm', 'status' => 'active', 'activated_at' => now(), 'max_installations' => 1]);
    LicenseApp::create(['license_company_id' => $company->id, 'app_code' => 'ermv3', 'status' => 'active', 'max_installations' => 1]);
    app(RouteRuleService::class)->lock('ermv3', 'early-warning.data.*', 'route_ew', 'Early Warning');

    MasterAppFeature::create(['app_code' => 'ermv3', 'feature_key' => 'asdasd', 'name' => 'Typed by hand', 'requires_license' => true, 'is_active' => true]);

    $this->actingAs($this->user)->get('/licenses/'.Hashids::encode($company->id))->assertOk()
        ->assertSee('3 menu dari heartbeat client terakhir')
        ->assertSee('Early Warning Data')->assertSee('🔒 Early Warning')
        ->assertSee('🔒 Kunci FLK')
        ->assertSee('Feature lama tanpa menu (1)');
});

it('adds a menu locked from the licence page to that licence and shows the FLK', function () {
    $key = 'LIC-MENU-TEST-0002';
    $company = LicenseCompany::create(['company_id' => 1, 'license_key' => $key, 'license_key_hash' => LicenseCompany::hashKey($key), 'status' => 'active', 'activated_at' => now(), 'max_installations' => 1]);
    $licenseApp = LicenseApp::create(['license_company_id' => $company->id, 'app_code' => 'ermv3', 'status' => 'active', 'max_installations' => 1]);
    LicenseAppFeature::create(['license_app_id' => $licenseApp->id, 'app_code' => 'ermv3', 'feature_key' => 'other', 'status' => 'active']);
    $ids = MasterAppMenu::where('parent', 'Early Warning')->pluck('id')->all();
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/menus/lock", ['menu_ids' => $ids, 'feature_name' => 'Early Warning', 'license_app_id' => $licenseApp->id])
        ->assertSessionHas('flk_issued', fn ($f) => str_starts_with((string) $f['key'], 'FLK-'));
    $featureKey = MasterAppFeature::where('app_code', 'ermv3')->value('feature_key');
    expect($licenseApp->features()->where('feature_key', $featureKey)->where('status', 'active')->exists())->toBeTrue();
    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()->assertSee('FLK terbit')->assertSee('Input License');
});

it('never locks Home and always sends it as open', function () {
    $home = MasterAppMenu::where('label', 'Home')->first();
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/menus/lock", ['menu_ids' => [$home->id], 'feature_name' => 'Home'])
        ->assertSessionHas('error');
    $this->actingAs($this->user)->post("/master/apps/{$this->hash}/routes/lock", ['pattern' => 'dash*', 'feature_name' => 'x'])
        ->assertSessionHasErrors('pattern');
    expect(MasterAppFeatureRoute::count())->toBe(0)
        ->and(app(RouteRuleService::class)->rulesFor('ermv3')[0])->toMatchArray(['pattern' => 'uri:', 'action' => 'allow', 'names' => ['dashboard'], 'uris' => ['']]);
    $this->actingAs($this->user)->get("/master/apps/{$this->hash}/routes")->assertOk()->assertSee('Home · selalu terbuka');
});
