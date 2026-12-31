<?php

namespace App\Http\Controllers;

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsAudit;
use App\Models\LicenseLogsHeartbeat;
use App\Models\LicenseLogsSuspicious;
use App\Models\MasterCompany;
use App\Services\Licensing\HeartbeatPolicyResolver;
use App\Services\Licensing\HeartbeatPusher;
use App\Services\Licensing\InstallationOverview;
use App\Services\Licensing\LicensePolicyResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $totalLicenses = LicenseCompany::count();
        $activeLicenses = LicenseCompany::where('status', 'active')->count();
        $expiredLicenses = LicenseCompany::where('status', 'expired')->count();
        $suspendedLicenses = LicenseCompany::where('status', 'suspended')->count();

        // Licenses expiring in next 30 days (alert metric)
        $expiringIn30 = LicenseCompany::where('status', 'active')
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [now(), now()->addDays(30)])
            ->count();

        $stats = [
            'total_companies' => MasterCompany::count(),
            'total_licenses' => $totalLicenses,
            'active_licenses' => $activeLicenses,
            'expired_licenses' => $expiredLicenses,
            'suspended_licenses' => $suspendedLicenses,
            'expiring_in_30' => $expiringIn30,
            'total_installations' => LicenseInstallation::count(),
            'active_installations' => LicenseInstallation::where('status', 'active')->count(),
            'unreviewed_suspicious' => LicenseLogsSuspicious::where('is_reviewed', false)->count(),
            'heartbeats_last_24h' => LicenseLogsHeartbeat::where('heartbeat_at', '>=', now()->subDay())->count(),
        ];

        // Heartbeat interval (config-driven) so dashboard can compute countdown.
        // Resolved centrally: the setting lives under two config keys and reading only
        // one of them made this countdown disagree with what clients were actually told.
        $heartbeatInterval = app(HeartbeatPolicyResolver::class)->globalInterval();

        // Recent heartbeats with countdown to next expected ping.
        //
        // Revoked and blacklisted installations are left out: this panel is the
        // "Live Heartbeats" view and its own header counts only active installs,
        // so listing installs the server refuses to renew contradicted it. They
        // are still on the Installations page, which is where the audit trail
        // and the un-revoke action live - hidden here, not deleted.
        $recentHeartbeats = LicenseInstallation::whereNotNull('last_heartbeat_at')
            ->whereNotIn('status', ['revoked', 'blacklisted'])
            ->orderByDesc('last_heartbeat_at')
            ->limit(8)
            ->get()
            ->map(function ($inst) {
                $heartbeatInterval = app(HeartbeatPolicyResolver::class)->intervalFor($inst->licenseCompany);
                $nextExpected = $inst->last_heartbeat_at?->copy()->addSeconds($heartbeatInterval);
                $secondsUntilNext = $nextExpected ? (int) now()->diffInSeconds($nextExpected, false) : null;
                $isStale = $secondsUntilNext !== null && $secondsUntilNext < -((int) ($heartbeatInterval * 0.5));

                $inst->next_expected_at = $nextExpected;
                $inst->seconds_until_next = $secondsUntilNext;
                $inst->is_stale = $isStale;

                return $inst;
            });

        // Unreviewed suspicious events
        $suspiciousEvents = LicenseLogsSuspicious::where('is_reviewed', false)
            ->orderByDesc('occurred_at')
            ->limit(5)
            ->get();

        // Always show 5 nearest-to-expire licenses (closest deadline first), regardless of how far away.
        // This way the panel is never empty.
        $upcomingRenewals = LicenseCompany::with('company')
            ->whereNotNull('expires_at')
            ->whereIn('status', ['active', 'expired'])
            ->orderByRaw('CASE WHEN expires_at < ? THEN 1 ELSE 0 END, expires_at ASC', [now()])
            ->limit(5)
            ->get()
            ->map(function ($lic) {
                $daysLeft = (int) round(now()->diffInDays($lic->expires_at, false));
                $lic->days_left = $daysLeft;

                if ($daysLeft < 0) {
                    $lic->urgency = 'expired';
                } elseif ($daysLeft <= 7) {
                    $lic->urgency = 'critical';
                } elseif ($daysLeft <= 30) {
                    $lic->urgency = 'warning';
                } elseif ($daysLeft <= 90) {
                    $lic->urgency = 'soon';
                } else {
                    $lic->urgency = 'safe';
                }

                return $lic;
            });

        // Recent activity feed: combine heartbeat logs + suspicious + recent installs
        $recentActivity = LicenseLogsHeartbeat::with('licenseCompany.company')
            ->orderByDesc('heartbeat_at')
            ->limit(6)
            ->get();

        return view('dashboard', array_merge(compact(
            'stats',
            'recentHeartbeats',
            'suspiciousEvents',
            'upcomingRenewals',
            'recentActivity',
            'heartbeatInterval',
        ), ['policy' => app(LicensePolicyResolver::class)->policyFor(null)], $this->controlCenterData()));
    }

    /**
     * The control-center panel alone, for the 30-second refresh on the dashboard.
     */
    public function controlCenter(): View
    {
        return view('partials.control-center', $this->controlCenterData());
    }

    /**
     * Ask one installation, or every reachable one, to send its heartbeat now.
     */
    public function push(Request $request, HeartbeatPusher $pusher): JsonResponse
    {
        $data = $request->validate(['installation_id' => 'nullable|integer']);
        $installations = $pusher->eligible()
            ->when($data['installation_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->get();
        if ($installations->isEmpty()) {
            return response()->json(['success' => false, 'message' => 'Tidak ada instalasi yang bisa di-push. Client perlu license-client 2.2 dan sudah heartbeat sekali.', 'results' => []], 404);
        }

        $results = $pusher->push($installations, 'manual · '.auth()->user()?->name);
        $ok = collect($results)->where('ok', true)->count();
        $queued = collect($results)->where('queued', true)->count();
        LicenseLogsAudit::record('heartbeat_pushed', 'license_installation', $installations->count() === 1 ? $installations->first()->id : 0, ['new' => ['results' => $results]]);

        return response()->json([
            'success' => $ok + $queued > 0,
            'message' => $ok.' dari '.count($results).' instalasi langsung heartbeat'.($queued ? ', '.$queued.' menyusul lewat cron client (≤ 1 menit)' : '').'.',
            'results' => $results,
        ]);
    }

    /**
     * Mark one alert as reviewed from the dashboard.
     */
    public function reviewAlert(int $id): JsonResponse
    {
        $alert = LicenseLogsSuspicious::findOrFail($id);
        $alert->update(['is_reviewed' => true, 'reviewed_by' => auth()->id(), 'reviewed_at' => now()]);

        return response()->json(['success' => true, 'remaining' => LicenseLogsSuspicious::where('is_reviewed', false)->count()]);
    }

    /**
     * One alert with its details, for the side panel.
     */
    public function alert(int $id): JsonResponse
    {
        $alert = LicenseLogsSuspicious::findOrFail($id);
        $overview = app(InstallationOverview::class);

        return response()->json([
            'id' => $alert->id,
            'event' => $alert->event_type,
            'label' => $overview->eventLabel($alert->event_type),
            'severity' => $alert->severity,
            'app_code' => $alert->app_code,
            'domain' => $alert->domain,
            'ip' => $alert->ip_address,
            'installation_uuid' => $alert->installation_uuid,
            'fingerprint' => $alert->received_fingerprint,
            'occurred_at' => $alert->occurred_at?->toIso8601String(),
            'details' => json_decode((string) $alert->details, true) ?: $alert->details,
        ]);
    }

    /**
     * @return array{installations: Collection, ccCounts: array<string, int>, ccActions: list<array<string, mixed>>}
     */
    private function controlCenterData(): array
    {
        $overview = app(InstallationOverview::class);
        $installations = $overview->installations();

        return [
            'installations' => $installations,
            'ccCounts' => $overview->counts($installations),
            'ccActions' => $overview->actions($installations),
        ];
    }
}
