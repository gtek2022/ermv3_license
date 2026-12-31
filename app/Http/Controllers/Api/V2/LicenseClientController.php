<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\LicenseApp;
use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsSuspicious;
use App\Services\Licensing\HeartbeatPusher;
use App\Services\Licensing\LicensePolicyResolver;
use App\Services\Licensing\LicenseTokenIssuer;
use App\Services\Licensing\RouteRuleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use LucaLongo\Licensing\Contracts\UsageRegistrar;
use LucaLongo\Licensing\Licensing;
use LucaLongo\Licensing\Models\License;
use LucaLongo\Licensing\Models\LicenseUsage;

/**
 * API for gemilang/license-client (protocol 2).
 *
 *   POST /api/platform/v2/activate   bind a licence to this installation, returns a token
 *   POST /api/platform/v2/heartbeat  renew the token, report state + route manifest
 *   POST /api/platform/v2/alert      report a problem (cron, unlicensed use, tampering)
 *
 * Slots and usages still go through the package (Licensing::register / UsageRegistrar), so v1
 * and v2 clients share one count of installations per licence.
 */
class LicenseClientController extends Controller
{
    public const ALERT_EVENTS = [
        'CRON_NOT_INSTALLED' => 'warning',
        'CRON_STOPPED' => 'warning',
        'HEARTBEAT_FAILING' => 'warning',
        'RUNNING_UNLICENSED' => 'critical',
        'TOKEN_EXPIRED' => 'warning',
        'FINGERPRINT_CHANGED' => 'warning',
        'PACKAGE_MODIFIED' => 'critical',
    ];

    public function __construct(
        protected Licensing $licensing,
        protected UsageRegistrar $usages,
        protected LicenseTokenIssuer $tokens,
        protected LicensePolicyResolver $policies,
        protected RouteRuleService $routes,
    ) {}

    public function activate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => 'required|string|max:128',
            'app_code' => 'required|string|max:50',
            'fingerprint' => 'required|string|max:64',
            'installation_uuid' => 'required|string|max:64',
            'domain' => 'nullable|string|max:255',
            'client_version' => 'nullable|string|max:30',
            'metadata' => 'nullable|array',
        ]);

        [$company, $licenseApp, $package, $error] = $this->resolveLicence($data['license_key'], $data['app_code']);
        if ($error) {
            return $error;
        }
        if ($reason = $this->policies->hardDisabledReason($company)) {
            return $this->error($reason, 'Lisensi tidak aktif.', 423);
        }

        $meta = array_merge($data['metadata'] ?? [], [
            'app_code' => $data['app_code'],
            'client_type' => $data['app_code'],
            'installation_uuid' => $data['installation_uuid'],
            'domain' => $data['domain'] ?? ($data['metadata']['domain'] ?? null),
        ]);

        try {
            $usage = $this->licensing->register($package, $data['fingerprint'], $meta);
        } catch (\RuntimeException $e) {
            $limit = str_contains(strtolower($e->getMessage()), 'limit');

            return $this->error(
                $limit ? 'USAGE_LIMIT_REACHED' : 'ACTIVATION_FAILED',
                $limit ? 'Slot instalasi lisensi ini sudah penuh.' : $e->getMessage(),
                $limit ? 409 : 422
            );
        }

        $installation = $this->syncInstallation($company, $licenseApp, $usage, $data, $request);

        return $this->tokenResponse($company, $licenseApp, $installation);
    }

    public function heartbeat(Request $request): JsonResponse
    {
        $data = $request->validate([
            'license_key' => 'required|string|max:128',
            'app_code' => 'required|string|max:50',
            'fingerprint' => 'required|string|max:64',
            'installation_uuid' => 'required|string|max:64',
            'domain' => 'nullable|string|max:255',
            'client_version' => 'nullable|string|max:30',
            'package_hash' => 'nullable|string|max:64',
            'tick_at' => 'nullable|date',
            'route_manifest_hash' => 'required|string|max:64',
            'push_url' => 'nullable|string|max:255',
            'routes' => 'nullable|array|max:5000',
            'menus' => 'nullable|array|max:500',
            'metadata' => 'nullable|array',
        ]);

        [$company, $licenseApp, $package, $error] = $this->resolveLicence($data['license_key'], $data['app_code']);
        if ($error) {
            return $error;
        }

        $usage = $this->usages->findByFingerprint($package, $data['fingerprint']);
        if (! $usage || ! $usage->isActive()) {
            return $this->error('FINGERPRINT_MISMATCH', 'Instalasi ini tidak terdaftar untuk lisensi tersebut. Aktivasi ulang diperlukan.', 403);
        }

        $installation = LicenseInstallation::where('license_company_id', $company->id)
            ->where('fingerprint', $data['fingerprint'])->first();

        $manifestChanged = ! $installation || $installation->route_manifest_hash !== $data['route_manifest_hash'];
        if ($manifestChanged && empty($data['routes'])) {
            return $this->error('MANIFEST_REQUIRED', 'Kirim ulang heartbeat beserta daftar route.', 409);
        }
        if (! empty($data['routes'])) {
            $this->routes->storeManifest($data['app_code'], $data['routes']);
        }
        if (! empty($data['menus'])) {
            $this->routes->storeMenus($data['app_code'], $data['menus']);
        }

        $this->licensing->heartbeat($usage);
        $currentMeta = (array) ($usage->meta ?? []);
        $currentMeta['client_data'] = ['meta' => array_merge($data['metadata'] ?? [], [
            'installation_uuid' => $data['installation_uuid'],
            'domain' => $data['domain'] ?? null,
            'app_code' => $data['app_code'],
        ])];
        $usage->fill(['meta' => $currentMeta])->save();

        $installation = $this->syncInstallation($company, $licenseApp, $usage->fresh(), $data, $request);
        HeartbeatPusher::delivered($installation);

        return $this->tokenResponse($company, $licenseApp, $installation);
    }

    /**
     * Polled every minute by the client's scheduler: should it heartbeat now?
     *
     * The fallback for installations Gemilang cannot reach directly (VPN, internal DNS). Only a
     * cache lookup, no database, and the answer reveals nothing beyond "yes / no".
     */
    public function pending(Request $request): JsonResponse
    {
        $data = $request->validate(['installation_uuid' => 'required|string|max:64']);

        return response()->json(['success' => true, 'pending' => Cache::has(HeartbeatPusher::pendingKey($data['installation_uuid']))]);
    }

    public function alert(Request $request): JsonResponse
    {
        $data = $request->validate([
            'event' => 'required|string|in:'.implode(',', array_keys(self::ALERT_EVENTS)),
            'app_code' => 'required|string|max:50',
            'license_key' => 'nullable|string|max:128',
            'installation_uuid' => 'nullable|string|max:64',
            'fingerprint' => 'nullable|string|max:64',
            'domain' => 'nullable|string|max:255',
            'details' => 'nullable|array',
        ]);

        $company = ! empty($data['license_key']) ? LicenseCompany::findByKey($data['license_key']) : null;
        $installation = null;
        if (! empty($data['installation_uuid'])) {
            $installation = LicenseInstallation::where('installation_uuid', $data['installation_uuid'])->first();
        }
        if (! $installation && ! empty($data['fingerprint'])) {
            $installation = LicenseInstallation::where('fingerprint', $data['fingerprint'])->first();
        }

        $details = array_merge($data['details'] ?? [], ['public_ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 200)]);

        // One open row per event + source: repeats update it instead of piling up.
        $existing = LicenseLogsSuspicious::where('event_type', $data['event'])
            ->where('is_reviewed', false)
            ->where('ip_address', $request->ip())
            ->where('app_code', $data['app_code'])
            ->when($data['fingerprint'] ?? null, fn ($q, $fp) => $q->where('received_fingerprint', $fp))
            ->where('occurred_at', '>=', now()->subDay())
            ->first();

        if ($existing) {
            $old = json_decode((string) $existing->details, true) ?: [];
            $details['repeat_count'] = (int) ($old['repeat_count'] ?? 1) + 1;
            $details['first_seen_at'] = $old['first_seen_at'] ?? $existing->occurred_at?->toIso8601String();
            $existing->update(['details' => json_encode($details), 'domain' => $data['domain'] ?? $existing->domain, 'occurred_at' => now()]);

            return response()->json(['success' => true, 'id' => $existing->id, 'repeat' => true]);
        }

        $details['first_seen_at'] = now()->toIso8601String();
        $row = LicenseLogsSuspicious::create([
            'installation_id' => $installation?->id,
            'license_company_id' => $company?->id ?? $installation?->license_company_id,
            'app_code' => $data['app_code'],
            'installation_uuid' => $data['installation_uuid'] ?? null,
            'event_type' => $data['event'],
            'registered_fingerprint' => $installation?->fingerprint,
            'received_fingerprint' => $data['fingerprint'] ?? null,
            'ip_address' => $request->ip(),
            'domain' => $data['domain'] ?? null,
            'details' => json_encode($details),
            'severity' => ($installation || $company) ? self::ALERT_EVENTS[$data['event']] : 'critical',
            'is_reviewed' => false,
            'occurred_at' => now(),
        ]);

        return response()->json(['success' => true, 'id' => $row->id]);
    }

    /**
     * @return array{0: LicenseCompany|null, 1: LicenseApp|null, 2: License|null, 3: JsonResponse|null}
     */
    protected function resolveLicence(string $key, string $appCode): array
    {
        $company = LicenseCompany::findByKey($key);
        $package = License::where('key_hash', License::hashKey($key))->first();
        if (! $company || ! $package) {
            return [null, null, null, $this->error('INVALID_KEY', 'License key tidak dikenal.', 404)];
        }
        $licenseApp = $company->licenseApps()->where('app_code', $appCode)->first();
        if (! $licenseApp) {
            return [$company, null, $package, $this->error('APP_NOT_LICENSED', 'Aplikasi ini tidak termasuk dalam lisensi.', 403)];
        }

        return [$company, $licenseApp, $package, null];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function syncInstallation(LicenseCompany $company, LicenseApp $licenseApp, LicenseUsage $usage, array $data, Request $request): LicenseInstallation
    {
        $installation = LicenseInstallation::where('license_company_id', $company->id)
            ->where('fingerprint', $usage->usage_fingerprint)->first();

        $values = [
            'license_app_id' => $licenseApp->id,
            'app_code' => $licenseApp->app_code,
            'status' => in_array($installation?->status, ['blacklisted'], true) ? $installation->status : 'active',
            'ip_address' => $request->ip(),
            'declared_domain' => $data['domain'] ?? $installation?->declared_domain,
            'client_version' => $data['client_version'] ?? null,
            'client_protocol' => LicenseTokenIssuer::PROTOCOL,
            'last_heartbeat_at' => now(),
            'last_success_at' => now(),
        ];
        if (! empty($data['tick_at'])) {
            $values['cron_last_tick_at'] = $data['tick_at'];
        }
        if (! empty($data['package_hash'])) {
            $values['package_hash'] = $data['package_hash'];
        }
        if (! empty($data['route_manifest_hash'])) {
            $values['route_manifest_hash'] = $data['route_manifest_hash'];
        }
        if (! empty($data['metadata']['hostname'])) {
            $values['hostname'] = $data['metadata']['hostname'];
        }
        if (! empty($data['metadata']['app_version'])) {
            $values['app_version'] = substr((string) $data['metadata']['app_version'], 0, 30);
        }
        if (! empty($data['domain'])) {
            $values['domain'] = $data['domain'];
        }
        if (array_key_exists('push_url', $data)) {
            $values['meta'] = array_merge((array) ($installation?->meta ?? []), [
                'push_url' => HeartbeatPusher::acceptableUrl($data['push_url'] ?? null, $data, $installation),
            ]);
        }

        if ($installation) {
            if ($installation->installation_uuid !== $data['installation_uuid']
                && ! LicenseInstallation::where('installation_uuid', $data['installation_uuid'])->where('id', '!=', $installation->id)->exists()) {
                $values['installation_uuid'] = $data['installation_uuid'];
            }
            $installation->update($values);

            return $installation->fresh();
        }

        Log::info('[LicenseV2] installation row created outside the usage listener', ['license_company_id' => $company->id]);

        return LicenseInstallation::create(array_merge($values, [
            'license_company_id' => $company->id,
            'installation_uuid' => $data['installation_uuid'],
            'fingerprint' => $usage->usage_fingerprint,
            'first_verified_at' => now(),
        ]));
    }

    protected function tokenResponse(LicenseCompany $company, LicenseApp $licenseApp, LicenseInstallation $installation): JsonResponse
    {
        try {
            $token = $this->tokens->issue($company->fresh(), $licenseApp, $installation->load('licenseCompany'));
        } catch (\Throwable $e) {
            Log::error('[LicenseV2] token issue failed: '.$e->getMessage());

            return $this->error('TOKEN_ISSUE_FAILED', 'Server lisensi tidak dapat menerbitkan token.', 500);
        }

        return response()->json(['success' => true, 'token' => $token, 'server_time' => now()->toIso8601String()]);
    }

    protected function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['success' => false, 'error' => $code, 'message' => $message], $status);
    }
}
