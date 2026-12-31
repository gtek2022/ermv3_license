<?php

use App\Models\LicenseApp;
use App\Models\LicenseCompany;
use App\Models\MasterApp;
use App\Models\MasterAppFeature;
use App\Models\User;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Vinkla\Hashids\Facades\Hashids;

uses(RefreshDatabase::class);

it('lists the routes each FLK locks instead of the feature key', function () {
    MasterApp::create(['code' => 'pds', 'name' => 'PD System', 'status' => 'active']);
    $company = LicenseCompany::create(['company_id' => 1, 'license_key' => 'LIC-T', 'license_key_hash' => 'h', 'status' => 'active', 'activated_at' => now(), 'max_installations' => 1, 'label' => 'PDS']);
    LicenseApp::create(['license_company_id' => $company->id, 'app_code' => 'pds', 'status' => 'active', 'max_installations' => 1]);

    app(RouteRuleService::class)->storeManifest('pds', [['name' => 'kpi.index', 'uri' => 'kpi', 'methods' => ['GET'], 'controller' => 'K@i']]);
    app(RouteRuleService::class)->lock('pds', 'kpi.*', 'kpi', 'KPI Lead Time Module');
    MasterAppFeature::create(['app_code' => 'pds', 'feature_key' => 'approval', 'name' => 'Approval', 'requires_license' => true, 'is_active' => true]);

    $this->actingAs(User::factory()->create())->get('/licenses/'.Hashids::encode($company->id))
        ->assertOk()
        ->assertSee('Menu terkunci (route)')
        ->assertSee('🔒 kpi.*')
        ->assertSee('Belum terhubung ke route')
        ->assertSee('Kelola menu terkunci');
});
