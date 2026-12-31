<?php

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\MasterConfig;
use App\Services\Licensing\LicensePolicyResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function makeCompany(array $overrides = []): LicenseCompany
{
    return LicenseCompany::create(array_merge([
        'company_id' => 1,
        'license_key' => 'LIC-TEST-'.uniqid(),
        'license_key_hash' => hash('sha256', uniqid('', true)),
        'status' => 'active',
        'activated_at' => now(),
        'max_installations' => 1,
    ], $overrides));
}

function makeInstallation(LicenseCompany $company, array $overrides = []): LicenseInstallation
{
    return LicenseInstallation::create(array_merge([
        'license_app_id' => 1,
        'license_company_id' => $company->id,
        'app_code' => 'ermv3',
        'installation_uuid' => (string) Str::uuid(),
        'fingerprint' => hash('sha256', uniqid('', true)),
        'status' => 'active',
    ], $overrides));
}

it('uses per-licence policy over global configs', function () {
    MasterConfig::create(['config_key' => 'licensing.warning_days', 'config_value' => '5', 'config_type' => 'integer', 'category' => 'licensing']);
    $company = makeCompany(['meta' => ['policy' => ['heartbeat_tolerance' => 2, 'warning_days' => 4, 'heartbeat_interval' => 600]]]);

    $policy = app(LicensePolicyResolver::class)->policyFor($company);

    expect($policy['heartbeat_interval'])->toBe(600)
        ->and($policy['heartbeat_tolerance'])->toBe(2)
        ->and($policy['warning_days'])->toBe(4)
        ->and($policy['legacy_client_action'])->toBe('dashboard');
});

it('falls back to global configs then defaults', function () {
    MasterConfig::create(['config_key' => 'licensing.warning_days', 'config_value' => '5', 'config_type' => 'integer', 'category' => 'licensing']);

    $policy = app(LicensePolicyResolver::class)->policyFor(makeCompany());

    expect($policy['warning_days'])->toBe(5)
        ->and($policy['heartbeat_tolerance'])->toBe(3)
        ->and($policy['cron_tick_tolerance'])->toBe(600);
});

it('computes warn and disable times from the last successful heartbeat', function () {
    $company = makeCompany(['meta' => ['policy' => ['heartbeat_tolerance' => 3, 'warning_days' => 3, 'heartbeat_interval' => 3600]]]);
    $resolver = app(LicensePolicyResolver::class);

    $window = $resolver->windowFrom(Carbon::parse('2026-01-05 10:00:00'), $resolver->policyFor($company), $company);

    expect($window['warn_at']->toDateTimeString())->toBe('2026-01-05 13:00:00')
        ->and($window['disable_at']->toDateTimeString())->toBe('2026-01-08 13:00:00');
});

it('caps the window at the licence end date', function () {
    Carbon::setTestNow('2026-01-05 10:00:00');
    $company = makeCompany(['expires_at' => '2026-01-06 00:00:00', 'meta' => ['policy' => ['warning_days' => 3]]]);
    $resolver = app(LicensePolicyResolver::class);

    $window = $resolver->windowFrom(now(), $resolver->policyFor($company), $company);

    expect($window['disable_at']->toDateTimeString())->toBe('2026-01-06 00:00:00')
        ->and($window['warn_at']->lt(now()))->toBeTrue();
    Carbon::setTestNow();
});

it('moves an installation through normal, warning and disabled', function () {
    $company = makeCompany(['meta' => ['policy' => ['heartbeat_tolerance' => 3, 'warning_days' => 3, 'heartbeat_interval' => 3600]]]);
    $resolver = app(LicensePolicyResolver::class);

    $fresh = makeInstallation($company, ['last_success_at' => now()->subHour()]);
    $late = makeInstallation($company, ['last_success_at' => now()->subHours(5)]);
    $gone = makeInstallation($company, ['last_success_at' => now()->subDays(4)]);

    expect($resolver->stateOf($fresh)['state'])->toBe('normal')
        ->and($resolver->stateOf($late)['state'])->toBe('warning')
        ->and($resolver->stateOf($gone)['state'])->toBe('disabled');
});

it('disables a suspended licence immediately', function () {
    $company = makeCompany(['status' => 'suspended']);
    $installation = makeInstallation($company, ['last_success_at' => now()]);

    expect(app(LicensePolicyResolver::class)->stateOf($installation))
        ->state->toBe('disabled')
        ->reason->toBe('LICENSE_SUSPENDED');
});

it('classifies client versions', function () {
    $resolver = app(LicensePolicyResolver::class);

    expect($resolver->versionStatus(null, '2.0.0'))->toBe('legacy')
        ->and($resolver->versionStatus('1.9.0', '2.0.0'))->toBe('outdated')
        ->and($resolver->versionStatus('2.1.0', '2.0.0'))->toBe('current');
});
