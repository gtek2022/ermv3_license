<?php

use App\Http\Middleware\LegacyClientGate;
use App\Models\LicenseInstallation;
use App\Services\Licensing\LicensePolicyResolver;

function gate(): LegacyClientGate
{
    return new LegacyClientGate(app(LicensePolicyResolver::class));
}

function legacyPolicy(string $action, ?string $deadline = null): array
{
    return ['legacy_client_action' => $action, 'legacy_client_deadline' => $deadline, 'warning_days' => 3];
}

it('never refuses in dashboard mode', function () {
    expect(gate()->shouldRefuse(legacyPolicy('dashboard'), null))->toBeFalse();
});

it('lets one heartbeat through every warning_days minus one in warning mode', function () {
    $recent = new LicenseInstallation(['last_success_at' => now()->subHours(5)]);
    $due = new LicenseInstallation(['last_success_at' => now()->subHours(61)]);

    expect(gate()->shouldRefuse(legacyPolicy('warning'), $recent))->toBeTrue()
        ->and(gate()->shouldRefuse(legacyPolicy('warning'), $due))->toBeFalse();
});

it('refuses everything in enforce mode once the deadline has passed', function () {
    expect(gate()->shouldRefuse(legacyPolicy('enforce', now()->addDay()->toIso8601String()), null))->toBeFalse()
        ->and(gate()->shouldRefuse(legacyPolicy('enforce', now()->subDay()->toIso8601String()), null))->toBeTrue()
        ->and(gate()->shouldRefuse(legacyPolicy('enforce'), null))->toBeTrue();
});

it('keeps a one-day warning window from reaching lockout', function () {
    $policy = ['legacy_client_action' => 'warning', 'legacy_client_deadline' => null, 'warning_days' => 1];

    expect(gate()->shouldRefuse($policy, new LicenseInstallation(['last_success_at' => now()->subHours(11)])))->toBeTrue()
        ->and(gate()->shouldRefuse($policy, new LicenseInstallation(['last_success_at' => now()->subHours(13)])))->toBeFalse();
});
