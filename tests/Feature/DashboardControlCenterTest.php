<?php

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsSuspicious;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $company = LicenseCompany::create(['company_id' => 1, 'license_key' => 'LIC-X', 'license_key_hash' => 'h1', 'status' => 'active', 'activated_at' => now(), 'max_installations' => 3, 'label' => 'Prod']);
    LicenseInstallation::create(['license_app_id' => 1, 'license_company_id' => $company->id, 'app_code' => 'ermv3', 'installation_uuid' => 'u1', 'fingerprint' => 'f1', 'status' => 'active', 'domain' => 'ok.example.com', 'client_version' => '2.0.2', 'client_protocol' => 2, 'last_heartbeat_at' => now(), 'last_success_at' => now(), 'cron_last_tick_at' => now()]);
    LicenseInstallation::create(['license_app_id' => 1, 'license_company_id' => $company->id, 'app_code' => 'pds', 'installation_uuid' => 'u2', 'fingerprint' => 'f2', 'status' => 'active', 'domain' => 'old.example.com', 'client_protocol' => 1, 'last_heartbeat_at' => now(), 'last_success_at' => now()->subHours(5)]);
    LicenseLogsSuspicious::create(['app_code' => 'ermv3', 'event_type' => 'RUNNING_UNLICENSED', 'ip_address' => '1.2.3.4', 'domain' => 'copy.example.com', 'details' => json_encode(['public_ip' => '1.2.3.4']), 'severity' => 'critical', 'is_reviewed' => false, 'occurred_at' => now()]);
});

it('shows the control center with states, client versions and alerts', function () {
    $this->actingAs($this->user)->get('/dashboard')->assertOk()
        ->assertSee('Perlu tindakan')->assertSee('Aplikasi jalan tanpa lisensi')
        ->assertSee('ok.example.com')->assertSee('v1 lama')->assertSee('Warning');
});

it('refreshes the panel and reviews an alert', function () {
    $this->actingAs($this->user)->get('/dashboard/control-center')->assertOk()->assertSee('copy.example.com');

    $id = LicenseLogsSuspicious::first()->id;
    $this->actingAs($this->user)->getJson("/dashboard/alerts/{$id}")->assertOk()->assertJsonPath('label', 'Aplikasi jalan tanpa lisensi');
    $this->actingAs($this->user)->postJson("/dashboard/alerts/{$id}/review")->assertOk()->assertJsonPath('remaining', 0);
});
