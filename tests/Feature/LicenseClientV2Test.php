<?php

use App\Models\LicenseApp;
use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsSuspicious;
use App\Models\MasterAppRoute;
use App\Services\Licensing\LicenseTokenIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LucaLongo\Licensing\Models\License;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->key = 'LIC-AAAA-BBBB-CCCC-DDDD';
    $this->company = LicenseCompany::create([
        'company_id' => 1, 'license_key' => $this->key, 'license_key_hash' => LicenseCompany::hashKey($this->key),
        'status' => 'active', 'activated_at' => now(), 'max_installations' => 1, 'label' => 'Test',
    ]);
    LicenseApp::create(['license_company_id' => $this->company->id, 'app_code' => 'ermv3', 'status' => 'active', 'max_installations' => 1]);
    License::create(['key_hash' => License::hashKey($this->key), 'status' => 'active', 'activated_at' => now(), 'max_usages' => 1, 'meta' => []]);

    $issuer = Mockery::mock(LicenseTokenIssuer::class);
    $issuer->shouldReceive('issue')->andReturn(['v' => 2, 'kid' => 'k', 'alg' => 'ed25519', 'data' => 'd', 'sig' => 's', 'cert' => 'c']);
    app()->instance(LicenseTokenIssuer::class, $issuer);

    $this->payload = [
        'license_key' => $this->key, 'app_code' => 'ermv3', 'fingerprint' => str_repeat('a', 64),
        'installation_uuid' => '11111111-2222-3333-4444-555555555555', 'domain' => 'erm.example.com', 'client_version' => '2.0.0',
    ];
});

it('activates and records the declared domain before any pointing', function () {
    $this->postJson('/api/platform/v2/activate', $this->payload)
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('token.v', 2);

    $installation = LicenseInstallation::where('license_company_id', $this->company->id)->first();
    expect($installation->declared_domain)->toBe('erm.example.com')
        ->and($installation->client_version)->toBe('2.0.0')
        ->and($installation->last_success_at)->not->toBeNull();
});

it('rejects an unknown key and an app outside the licence', function () {
    $this->postJson('/api/platform/v2/activate', array_merge($this->payload, ['license_key' => 'LIC-NOPE']))->assertStatus(404);
    $this->postJson('/api/platform/v2/activate', array_merge($this->payload, ['app_code' => 'pds']))->assertStatus(403)->assertJsonPath('error', 'APP_NOT_LICENSED');
});

it('refuses activation of a suspended licence', function () {
    $this->company->update(['status' => 'suspended']);

    $this->postJson('/api/platform/v2/activate', $this->payload)->assertStatus(423)->assertJsonPath('error', 'LICENSE_SUSPENDED');
});

it('enforces the installation slot limit', function () {
    $this->postJson('/api/platform/v2/activate', $this->payload)->assertOk();
    $this->postJson('/api/platform/v2/activate', array_merge($this->payload, ['fingerprint' => str_repeat('b', 64), 'installation_uuid' => 'other']))
        ->assertStatus(409)->assertJsonPath('error', 'USAGE_LIMIT_REACHED');
});

it('requires the route list when the manifest hash changes, then stores it', function () {
    $this->postJson('/api/platform/v2/activate', $this->payload)->assertOk();

    $beat = array_merge($this->payload, ['route_manifest_hash' => 'h1', 'tick_at' => now()->toIso8601String()]);
    $this->postJson('/api/platform/v2/heartbeat', $beat)->assertStatus(409)->assertJsonPath('error', 'MANIFEST_REQUIRED');

    $beat['routes'] = [['name' => 'early-warning.data.index', 'uri' => 'early-warning/data', 'methods' => ['GET'], 'controller' => 'X@y']];
    $this->postJson('/api/platform/v2/heartbeat', $beat)->assertOk();

    expect(MasterAppRoute::where('app_code', 'ermv3')->count())->toBe(1);
    $installation = LicenseInstallation::first();
    expect($installation->route_manifest_hash)->toBe('h1')->and($installation->cron_last_tick_at)->not->toBeNull();

    unset($beat['routes']);
    $this->postJson('/api/platform/v2/heartbeat', $beat)->assertOk();
});

it('rejects a heartbeat from a fingerprint that never activated', function () {
    $this->postJson('/api/platform/v2/heartbeat', array_merge($this->payload, ['route_manifest_hash' => 'h']))
        ->assertStatus(403)->assertJsonPath('error', 'FINGERPRINT_MISMATCH');
});

it('accepts alerts without a licence and keeps one open row per source', function () {
    $alert = ['event' => 'RUNNING_UNLICENSED', 'app_code' => 'ermv3', 'fingerprint' => str_repeat('c', 64), 'domain' => 'copy.example.com'];

    $this->postJson('/api/platform/v2/alert', $alert)->assertOk();
    $this->postJson('/api/platform/v2/alert', $alert)->assertOk()->assertJsonPath('repeat', true);

    $row = LicenseLogsSuspicious::sole();
    expect($row->severity)->toBe('critical')
        ->and($row->domain)->toBe('copy.example.com')
        ->and($row->ip_address)->toBe('127.0.0.1')
        ->and(json_decode($row->details, true)['repeat_count'])->toBe(2);
});

it('rejects unknown alert events', function () {
    $this->postJson('/api/platform/v2/alert', ['event' => 'HELLO', 'app_code' => 'ermv3'])->assertStatus(422);
});
