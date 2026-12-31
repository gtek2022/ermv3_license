<?php

namespace App\Services\Licensing;

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\MasterConfig;
use Illuminate\Support\Carbon;

/**
 * The one place a licence's policy and an installation's lifecycle are worked out.
 *
 * Used by the v2 token, the v2 heartbeat, the legacy-client gate, the Heartbeat Monitor and the
 * dashboard, so the server never tells a client one thing and shows the admin another.
 *
 * Lifecycle: Normal → Warning → Disabled.
 *   warn_at    = last successful heartbeat + heartbeat_interval × heartbeat_tolerance
 *   disable_at = warn_at + warning_days
 * A licence with an end date warns warning_days before it and is disabled on it. A suspended,
 * cancelled or expired licence, or a revoked installation, is disabled straight away.
 */
class LicensePolicyResolver
{
    public const STATE_NORMAL = 'normal';

    public const STATE_WARNING = 'warning';

    public const STATE_DISABLED = 'disabled';

    public const LEGACY_DASHBOARD = 'dashboard';

    public const LEGACY_WARNING = 'warning';

    public const LEGACY_ENFORCE = 'enforce';

    public function __construct(protected HeartbeatPolicyResolver $intervals) {}

    /**
     * @return array{heartbeat_interval: int, heartbeat_tolerance: int, warning_days: int, cron_tick_tolerance: int, client_min_version: string, legacy_client_action: string, legacy_client_deadline: string|null}
     */
    public function policyFor(?LicenseCompany $company): array
    {
        $perLicense = (array) (($company?->meta ?? [])['policy'] ?? []);

        $action = (string) ($perLicense['legacy_client_action'] ?? $this->config(['licensing.legacy_client_action'], self::LEGACY_DASHBOARD));
        if (! in_array($action, [self::LEGACY_DASHBOARD, self::LEGACY_WARNING, self::LEGACY_ENFORCE], true)) {
            $action = self::LEGACY_DASHBOARD;
        }

        return [
            'heartbeat_interval' => $this->intervals->intervalFor($company),
            'heartbeat_tolerance' => max(1, (int) ($perLicense['heartbeat_tolerance']
                ?? $this->config(['licensing.heartbeat_retry_limit', 'heartbeat_retry_limit'], config('licensing-policy.heartbeat_tolerance', 3)))),
            'warning_days' => max(1, (int) ($perLicense['warning_days']
                ?? $this->config(['licensing.warning_days', 'warning_days_before_lockout'], config('licensing-policy.warning_days', 3)))),
            'cron_tick_tolerance' => max(120, (int) $this->config(['licensing.cron_tick_tolerance'], 600)),
            'client_min_version' => (string) $this->config(['licensing.client_min_version'], '2.0.0'),
            'legacy_client_action' => $action,
            'legacy_client_deadline' => $perLicense['legacy_client_deadline'] ?? null,
        ];
    }

    /**
     * When a client should start warning and when it should be disabled, counted from its last
     * successful heartbeat, capped by the licence's own end date.
     *
     * @param  array{heartbeat_interval: int, heartbeat_tolerance: int, warning_days: int}  $policy
     * @return array{warn_at: Carbon, disable_at: Carbon}
     */
    public function windowFrom(Carbon $lastSuccess, array $policy, ?LicenseCompany $company = null): array
    {
        $warnAt = $lastSuccess->copy()->addSeconds($policy['heartbeat_interval'] * $policy['heartbeat_tolerance']);
        $disableAt = $warnAt->copy()->addDays($policy['warning_days']);

        if ($company?->expires_at) {
            $expiry = Carbon::parse($company->expires_at);
            $expiryWarn = $expiry->copy()->subDays($policy['warning_days']);
            if ($expiry->lt($disableAt)) {
                $disableAt = $expiry->copy();
            }
            if ($expiryWarn->lt($warnAt)) {
                $warnAt = $expiryWarn;
            }
        }

        return ['warn_at' => $warnAt, 'disable_at' => $disableAt];
    }

    /**
     * The state an installation is in right now, as both the client and the admin should see it.
     *
     * @return array{state: string, reason: string|null, warn_at: string|null, disable_at: string|null}
     */
    public function stateOf(LicenseInstallation $installation): array
    {
        $company = $installation->licenseCompany;

        if ($reason = $this->hardDisabledReason($company, $installation)) {
            return ['state' => self::STATE_DISABLED, 'reason' => $reason, 'warn_at' => null, 'disable_at' => null];
        }

        $last = $installation->last_success_at ?? $installation->last_heartbeat_at;
        if (! $last) {
            return ['state' => self::STATE_WARNING, 'reason' => 'NEVER_VERIFIED', 'warn_at' => null, 'disable_at' => null];
        }

        $window = $this->windowFrom(Carbon::parse($last), $this->policyFor($company), $company);
        $state = match (true) {
            now()->gte($window['disable_at']) => self::STATE_DISABLED,
            now()->gte($window['warn_at']) => self::STATE_WARNING,
            default => self::STATE_NORMAL,
        };

        return [
            'state' => $state,
            'reason' => $state === self::STATE_NORMAL ? null : 'HEARTBEAT_OVERDUE',
            'warn_at' => $window['warn_at']->toIso8601String(),
            'disable_at' => $window['disable_at']->toIso8601String(),
        ];
    }

    /**
     * A reason the licence must be disabled regardless of heartbeats, or null.
     */
    public function hardDisabledReason(?LicenseCompany $company, ?LicenseInstallation $installation = null): ?string
    {
        if (! $company) {
            return 'LICENSE_NOT_FOUND';
        }
        if (in_array($company->status, ['suspended', 'cancelled'], true)) {
            return 'LICENSE_'.strtoupper($company->status);
        }
        if ($company->status !== 'active' || $company->isExpired()) {
            return 'LICENSE_EXPIRED';
        }
        if ($installation && in_array($installation->status, ['revoked', 'blacklisted'], true)) {
            return 'INSTALLATION_'.strtoupper($installation->status);
        }

        return null;
    }

    /**
     * Version status of a client: current, outdated (old package) or legacy (pre-package code).
     */
    public function versionStatus(?string $clientVersion, ?string $minVersion = null): string
    {
        if ($clientVersion === null || $clientVersion === '') {
            return 'legacy';
        }

        return version_compare($clientVersion, $minVersion ?? $this->policyFor(null)['client_min_version'], '>=')
            ? 'current'
            : 'outdated';
    }

    /**
     * First non-null master_configs value among the given keys, else the default.
     *
     * @param  list<string>  $keys
     */
    protected function config(array $keys, mixed $default): mixed
    {
        foreach ($keys as $key) {
            $value = MasterConfig::get($key);
            if ($value !== null && $value !== '') {
                return $value;
            }
        }

        return $default;
    }
}
