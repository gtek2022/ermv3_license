<?php

namespace App\Http\Middleware;

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsHeartbeat;
use App\Services\Licensing\LicensePolicyResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Heartbeats from clients still running the old licence code (before gemilang/license-client).
 *
 * The old code reads no message from the server: its only warning is "heartbeat failed
 * heartbeat_tolerance times", and its only lockout is "and that lasted warning_days". So the
 * server drives those existing screens by refusing heartbeats with 426 CLIENT_OUTDATED, a code
 * the old pds client does not treat as "wipe the key".
 *
 * Per licence (form Policy), default from master_configs licensing.legacy_client_action:
 *   dashboard  never refuse; the dashboard just flags the install as legacy
 *   warning    refuse, but accept one heartbeat 12 hours before the old client would lock, so it warns without locking
 *   enforce    refuse everything once legacy_client_deadline has passed (or at once without one)
 *
 * Refused heartbeats are still recorded, so the install never looks silent.
 */
class LegacyClientGate
{
    protected const HEARTBEAT_PATH = 'api/licensing/v1/heartbeat';

    public function __construct(protected LicensePolicyResolver $policies) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->path() !== self::HEARTBEAT_PATH || ! $request->isMethod('post')) {
            return $next($request);
        }

        try {
            [$company, $installation] = $this->lookup($request);
        } catch (\Throwable $e) {
            Log::warning('[LegacyClientGate] lookup failed: '.$e->getMessage());

            return $next($request);
        }

        if (! $company) {
            return $next($request);
        }

        $policy = $this->policies->policyFor($company);
        if ($this->shouldRefuse($policy, $installation)) {
            $this->record($installation, $request, 'rejected_outdated');

            return response()->json([
                'success' => false,
                'error' => ['code' => 'CLIENT_OUTDATED', 'message' => 'Modul lisensi aplikasi ini perlu diperbarui ke versi terbaru (gemilang/license-client). Hubungi Gemilang.'],
                'message' => 'Modul lisensi aplikasi ini perlu diperbarui ke versi terbaru (gemilang/license-client). Hubungi Gemilang.',
            ], 426);
        }

        $response = $next($request);

        if ($installation && $response->getStatusCode() === 200) {
            $installation->forceFill(['last_success_at' => now(), 'client_protocol' => 1, 'client_version' => null])->save();
        }

        return $response;
    }

    /**
     * @param  array{legacy_client_action: string, legacy_client_deadline: string|null, warning_days: int}  $policy
     */
    public function shouldRefuse(array $policy, ?LicenseInstallation $installation): bool
    {
        return match ($policy['legacy_client_action']) {
            LicensePolicyResolver::LEGACY_WARNING => ! $this->dueForAcceptedBeat($installation, $policy['warning_days']),
            LicensePolicyResolver::LEGACY_ENFORCE => $policy['legacy_client_deadline'] === null
                || now()->gte(Carbon::parse($policy['legacy_client_deadline'])),
            default => false,
        };
    }

    /**
     * In warning mode, one heartbeat is let through 12 hours before warning_days runs out. That resets the
     * old client's failure counter before warning_days runs out, so it warns without locking.
     */
    protected function dueForAcceptedBeat(?LicenseInstallation $installation, int $warningDays): bool
    {
        $last = $installation?->last_success_at;
        if (! $last) {
            return true;
        }

        // Half a day before the old client would lock, never less than an hour.
        return Carbon::parse($last)->lte(now()->subHours(max(1, $warningDays * 24 - 12)));
    }

    /**
     * @return array{0: LicenseCompany|null, 1: LicenseInstallation|null}
     */
    protected function lookup(Request $request): array
    {
        $key = (string) $request->input('license_key', '');
        if ($key === '') {
            return [null, null];
        }
        $company = LicenseCompany::findByKey($key);
        if (! $company) {
            return [null, null];
        }
        $installation = LicenseInstallation::where('license_company_id', $company->id)
            ->where('fingerprint', (string) $request->input('fingerprint'))
            ->first();

        return [$company, $installation];
    }

    protected function record(?LicenseInstallation $installation, Request $request, string $status): void
    {
        if (! $installation) {
            return;
        }
        // The first refusal keeps the previous heartbeat as the last success, so the dashboard counts
        // the warning window from the same moment the old client does.
        $installation->forceFill([
            'last_success_at' => $installation->last_success_at ?? $installation->last_heartbeat_at,
            'last_heartbeat_at' => now(),
            'ip_address' => $request->ip(),
            'client_protocol' => 1,
        ])->save();

        try {
            LicenseLogsHeartbeat::create([
                'installation_id' => $installation->id,
                'license_company_id' => $installation->license_company_id,
                'app_code' => $installation->app_code,
                'installation_uuid' => $installation->installation_uuid,
                'fingerprint' => $installation->fingerprint,
                'ip_address' => $request->ip(),
                'domain' => $installation->domain,
                'status' => $status,
                'failure_reason' => 'CLIENT_OUTDATED',
                'heartbeat_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('[LegacyClientGate] could not log heartbeat: '.$e->getMessage());
        }
    }
}
