<?php

namespace App\Services\Licensing;

use App\Models\LicenseApp;
use App\Models\LicenseCompany;
use App\Models\LicenseFeatureActivation;
use App\Models\LicenseInstallation;
use App\Models\MasterAppFeature;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Issues the v2 licence token: one Ed25519-signed envelope that carries every decision the client
 * acts on (state, policy, route rules, features, warn_at, exp).
 *
 * Envelope: { v: 2, kid, alg, data, sig, cert }
 *   data/sig  the payload, signed by the active signing key (SigningService)
 *   cert      that signing key's certificate, signed by the root key
 *
 * The client pins only the root public key. It checks cert against root, then the payload against
 * the key in cert, so signing keys can rotate without updating any client.
 */
class LicenseTokenIssuer
{
    public const PROTOCOL = 2;

    public function __construct(
        protected SigningService $signer,
        protected LicensePolicyResolver $policies,
        protected RouteRuleService $routes,
    ) {}

    /**
     * @return array{v: int, kid: string, alg: string, data: string, sig: string, cert: string}
     */
    public function issue(LicenseCompany $company, LicenseApp $licenseApp, LicenseInstallation $installation): array
    {
        $policy = $this->policies->policyFor($company);
        $last = Carbon::parse($installation->last_success_at ?? now());
        $window = $this->policies->windowFrom($last, $policy, $company);
        $disabledReason = $this->policies->hardDisabledReason($company, $installation);
        $versionStatus = $this->policies->versionStatus($installation->client_version, $policy['client_min_version']);

        $payload = [
            'v' => self::PROTOCOL,
            'license_id' => $company->id,
            'license_label' => $company->label,
            'company' => $company->company?->name,
            'app_code' => $licenseApp->app_code,
            'installation_uuid' => $installation->installation_uuid,
            'fingerprint' => $installation->fingerprint,
            'domain' => $installation->declared_domain ?? $installation->domain,
            'state' => $disabledReason ? LicensePolicyResolver::STATE_DISABLED : LicensePolicyResolver::STATE_NORMAL,
            'disabled_reason' => $disabledReason,
            'policy' => [
                'heartbeat_interval' => $policy['heartbeat_interval'],
                'heartbeat_tolerance' => $policy['heartbeat_tolerance'],
                'warning_days' => $policy['warning_days'],
                'cron_tick_tolerance' => $policy['cron_tick_tolerance'],
            ],
            'client_outdated' => $versionStatus === 'outdated',
            'client_outdated_deadline' => $versionStatus === 'outdated' ? $policy['legacy_client_deadline'] : null,
            'license_expires_at' => $company->expires_at ? Carbon::parse($company->expires_at)->toIso8601String() : null,
            'features' => $this->features($licenseApp, $installation),
            'route_rules' => $this->routes->rulesFor($licenseApp->app_code),
            'route_manifest_hash' => $installation->route_manifest_hash,
            'issued_at' => now()->toIso8601String(),
            'warn_at' => $window['warn_at']->toIso8601String(),
            'exp' => $window['disable_at']->toIso8601String(),
        ];

        $key = $this->signer->activeSigningKey();
        if (! $key) {
            throw new RuntimeException('No active signing key.');
        }
        $certificate = (string) $key->certificate;
        if ($certificate === '') {
            throw new RuntimeException('Active signing key has no root certificate.');
        }

        return array_merge(['v' => self::PROTOCOL], $this->signer->signPayload($payload, $key), ['cert' => $certificate]);
    }

    /**
     * Features this installation may use: entitled by the licence and, for FLK features, activated
     * and inside their term.
     *
     * @return array<string, array{licensed: bool, requires_license: bool, activated: bool, expires_at: string|null}>
     */
    protected function features(LicenseApp $licenseApp, LicenseInstallation $installation): array
    {
        $entitlements = $licenseApp->features()->get()->keyBy('feature_key');
        $activations = LicenseFeatureActivation::where('app_code', $licenseApp->app_code)
            ->where('installation_uuid', $installation->installation_uuid)
            ->live()
            ->get()
            ->keyBy('feature_key');

        return MasterAppFeature::where('app_code', $licenseApp->app_code)->where('is_active', true)->get()
            ->mapWithKeys(function (MasterAppFeature $feature) use ($entitlements, $activations) {
                $entitled = $entitlements->isEmpty() || (bool) $entitlements->get($feature->feature_key)?->isActive();
                $activation = $activations->get($feature->feature_key);

                return [$feature->feature_key => [
                    'name' => $feature->name,
                    'licensed' => $entitled,
                    'requires_license' => (bool) $feature->requires_license,
                    'activated' => ! $feature->requires_license || $activation !== null,
                    'expires_at' => $activation?->expires_at?->toIso8601String(),
                ]];
            })
            ->all();
    }
}
