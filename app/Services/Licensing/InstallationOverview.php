<?php

namespace App\Services\Licensing;

use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\LicenseLogsSuspicious;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Vinkla\Hashids\Facades\Hashids;

/**
 * Everything the dashboard shows about installations, computed with the same rules the clients
 * use (LicensePolicyResolver), so the admin sees exactly the state a customer sees.
 */
class InstallationOverview
{
    public function __construct(protected LicensePolicyResolver $policies) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function installations(): Collection
    {
        return LicenseInstallation::with('licenseCompany.company')
            ->whereNotIn('status', ['deleted'])
            ->orderByDesc('last_heartbeat_at')
            ->get()
            ->map(function (LicenseInstallation $i): array {
                $company = $i->licenseCompany;
                $policy = $this->policies->policyFor($company);
                $state = $this->policies->stateOf($i);
                $version = $this->policies->versionStatus($i->client_version, $policy['client_min_version']);
                $interval = $policy['heartbeat_interval'];

                $cron = 'unknown';
                if ($i->client_protocol === 2) {
                    $cron = ! $i->cron_last_tick_at ? 'never'
                        : ($i->cron_last_tick_at->gt(now()->subSeconds($policy['cron_tick_tolerance'] + $interval)) ? 'ok' : 'stopped');
                }

                $next = $i->last_heartbeat_at?->copy()->addSeconds($interval);

                return [
                    'id' => $i->id,
                    'host' => $i->declared_domain ?: ($i->domain ?: $i->hostname ?: '—'),
                    'domain_seen' => $i->domain,
                    'declared_domain' => $i->declared_domain,
                    'hostname' => $i->hostname,
                    'ip' => $i->ip_address,
                    'app_code' => $i->app_code,
                    'company' => $company?->company?->name,
                    'license' => $company?->label,
                    'license_id' => $company?->id,
                    'status' => $i->status,
                    'state' => $state['state'],
                    'reason' => $state['reason'],
                    'warn_at' => $state['warn_at'],
                    'disable_at' => $state['disable_at'],
                    'version' => $version,
                    'client_version' => $i->client_version,
                    'legacy_action' => $version === 'legacy' ? $policy['legacy_client_action'] : null,
                    'cron' => $cron,
                    'cron_tick_at' => $i->cron_last_tick_at?->toIso8601String(),
                    'interval' => $interval,
                    'last_seen' => $i->last_heartbeat_at?->toIso8601String(),
                    'last_success' => ($i->last_success_at ?? $i->last_heartbeat_at)?->toIso8601String(),
                    'next_expected' => $next?->toIso8601String(),
                    'silent' => $i->last_heartbeat_at === null || $i->last_heartbeat_at->lt(now()->subSeconds((int) max(120, $interval * 1.5))),
                    'can_push' => $i->client_protocol === LicenseTokenIssuer::PROTOCOL && HeartbeatPusher::urlOf($i) !== null
                        && ! in_array($i->status, ['revoked', 'blacklisted'], true),
                    'push' => ((array) ($i->meta ?? []))['push'] ?? null,
                    'tolerance' => $policy['heartbeat_tolerance'],
                    'warning_days' => $policy['warning_days'],
                ];
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $installations
     * @return array<string, int>
     */
    public function counts(Collection $installations): array
    {
        $active = $installations->whereNotIn('status', ['revoked', 'blacklisted']);

        return [
            'normal' => $active->where('state', 'normal')->count(),
            'warning' => $active->where('state', 'warning')->count(),
            'disabled' => $active->where('state', 'disabled')->count(),
            'silent' => $active->where('silent', true)->count(),
            'legacy' => $active->where('version', 'legacy')->count(),
            'cron' => $active->whereIn('cron', ['never', 'stopped'])->count(),
            'alerts' => LicenseLogsSuspicious::where('is_reviewed', false)->count(),
            'total' => $active->count(),
            'pushable' => $active->where('can_push', true)->count(),
        ];
    }

    /**
     * The "needs action" list, most urgent first.
     *
     * @param  Collection<int, array<string, mixed>>  $installations
     * @return list<array{level: string, title: string, detail: string, when: string|null, link: string|null, alert_id: int|null}>
     */
    public function actions(Collection $installations): array
    {
        $items = [];

        foreach (LicenseLogsSuspicious::where('is_reviewed', false)->orderByRaw("CASE severity WHEN 'critical' THEN 0 WHEN 'warning' THEN 1 ELSE 2 END")->orderByDesc('occurred_at')->limit(30)->get() as $a) {
            $d = json_decode((string) $a->details, true) ?: [];
            $items[] = [
                'level' => $a->severity === 'critical' ? 'critical' : 'warning',
                'title' => $this->eventLabel($a->event_type).' · '.($a->app_code ?? '?'),
                'detail' => trim(($a->domain ? $a->domain.' · ' : '').'IP '.($d['public_ip'] ?? $a->ip_address).(isset($d['repeat_count']) ? ' · '.$d['repeat_count'].'×' : '')),
                'when' => $a->occurred_at?->toIso8601String(),
                'link' => null,
                'alert_id' => $a->id,
            ];
        }

        foreach ($installations->whereNotIn('status', ['revoked', 'blacklisted']) as $i) {
            if ($i['state'] === 'disabled') {
                $items[] = ['level' => 'critical', 'title' => 'Nonaktif · '.$i['host'], 'detail' => $i['app_code'].' · '.($i['reason'] ?? ''), 'when' => $i['last_success'], 'link' => route('license.installations.show', Hashids::encode($i['id'])), 'alert_id' => null];
            } elseif ($i['state'] === 'warning') {
                $items[] = ['level' => 'warning', 'title' => 'Warning · '.$i['host'], 'detail' => $i['app_code'].' · nonaktif '.($i['disable_at'] ? Carbon::parse($i['disable_at'])->diffForHumans() : '-').($i['version'] === 'legacy' ? ' · client v1' : ''), 'when' => $i['last_success'], 'link' => route('license.installations.show', Hashids::encode($i['id'])), 'alert_id' => null];
            } elseif (in_array($i['cron'], ['never', 'stopped'], true)) {
                $items[] = ['level' => 'warning', 'title' => ($i['cron'] === 'never' ? 'Cron belum dipasang · ' : 'Cron berhenti · ').$i['host'], 'detail' => $i['app_code'].' · aplikasi akan Warning lalu nonaktif kalau heartbeat tidak jalan', 'when' => $i['cron_tick_at'], 'link' => route('license.installations.show', Hashids::encode($i['id'])), 'alert_id' => null];
            } elseif ($i['version'] === 'legacy' && $i['legacy_action'] !== 'dashboard') {
                $items[] = ['level' => 'info', 'title' => 'Client v1 · '.$i['host'], 'detail' => $i['app_code'].' · perlu upgrade ke gemilang/license-client', 'when' => $i['last_seen'], 'link' => null, 'alert_id' => null];
            }
        }

        foreach (LicenseCompany::with('company')->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now()->addDays(30))->get() as $l) {
            $items[] = ['level' => Carbon::parse($l->expires_at)->isPast() ? 'critical' : 'warning', 'title' => 'Lisensi berakhir · '.($l->company?->name ?? ''), 'detail' => ($l->label ?? '').' · '.Carbon::parse($l->expires_at)->format('d M Y'), 'when' => Carbon::parse($l->expires_at)->toIso8601String(), 'link' => route('license.companies.show', Hashids::encode($l->id)), 'alert_id' => null];
        }

        $key = app(SigningService::class)->activeSigningKey();
        if (! $key) {
            $items[] = ['level' => 'critical', 'title' => 'Tidak ada signing key aktif', 'detail' => 'Token client v2 tidak bisa diterbitkan. Jalankan php artisan licensing:keys:issue-signing', 'when' => null, 'link' => null, 'alert_id' => null];
        } elseif ($key->valid_until && Carbon::parse($key->valid_until)->lt(now()->addDays(7))) {
            $items[] = ['level' => 'info', 'title' => 'Signing key '.(Carbon::parse($key->valid_until)->isPast() ? 'lewat masa berlaku' : 'segera habis'), 'detail' => $key->kid.' · client v2 tetap menerima (diverifikasi lewat root key). Rotasi: php artisan licensing:keys:rotate', 'when' => Carbon::parse($key->valid_until)->toIso8601String(), 'link' => null, 'alert_id' => null];
        }

        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        return $items;
    }

    public function eventLabel(string $event): string
    {
        return [
            'RUNNING_UNLICENSED' => 'Aplikasi jalan tanpa lisensi',
            'CRON_NOT_INSTALLED' => 'Cron heartbeat belum dipasang',
            'CRON_STOPPED' => 'Cron heartbeat berhenti',
            'HEARTBEAT_FAILING' => 'Heartbeat gagal terus',
            'TOKEN_EXPIRED' => 'Token lisensi kedaluwarsa',
            'FINGERPRINT_CHANGED' => 'Fingerprint berubah',
            'PACKAGE_MODIFIED' => 'Package lisensi diubah',
        ][$event] ?? $event;
    }
}
