<?php

namespace App\Services\Licensing;

use App\Models\LicenseApp;
use App\Models\LicenseAppFeature;
use App\Models\LicenseCompany;
use App\Models\LicenseFeatureActivation;
use App\Models\LicenseInstallation;
use App\Models\MasterAppConfig;
use App\Models\MasterAppFeature;
use App\Models\MasterAppFeatureRoute;
use App\Models\MasterConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

use function Illuminate\Support\defer;

/**
 * Asks client installations (gemilang/license-client ≥ 2.2) to send their heartbeat now, so a
 * change made in Gemilang (interval, policy, menu lock, FLK, suspend) reaches them in seconds
 * instead of at their next scheduled heartbeat.
 *
 * The client reports its push URL in every heartbeat. Gemilang POSTs a short-lived, single-use
 * envelope signed with the same key chain as the licence token; the client verifies it and runs
 * its heartbeat, which brings back a fresh token.
 *
 * Automatic pushes are queued while an admin request runs and sent once, after the response, so
 * saving a form never waits on a client.
 */
class HeartbeatPusher
{
    public const TTL = 120;

    public const CONCURRENCY = 5;

    public const TIMEOUT = 40;

    /** What changed, in the admin's words, shown as the push reason. */
    public const LABELS = [
        LicenseCompany::class => 'Lisensi',
        LicenseApp::class => 'Aplikasi di lisensi',
        LicenseAppFeature::class => 'FLK di lisensi',
        MasterAppFeature::class => 'FLK',
        MasterAppFeatureRoute::class => 'Kunci menu',
        MasterAppConfig::class => 'Setting aplikasi',
        MasterConfig::class => 'Setting global',
        LicenseFeatureActivation::class => 'Aktivasi FLK',
        LicenseInstallation::class => 'Status instalasi',
    ];

    /** @var array<string, list<array<string, mixed>>> reason => scopes */
    protected array $pending = [];

    public function __construct(protected SigningService $signer) {}

    /**
     * Push automatically when an admin changes data that ends up in the licence token.
     */
    public static function watch(): void
    {
        $scopes = [
            LicenseCompany::class => fn (LicenseCompany $m) => ['license_company_id' => $m->id],
            LicenseApp::class => fn (LicenseApp $m) => ['license_app_id' => $m->id],
            LicenseAppFeature::class => fn (LicenseAppFeature $m) => ['license_app_id' => $m->license_app_id],
            MasterAppFeature::class => fn (MasterAppFeature $m) => ['app_code' => $m->app_code],
            MasterAppFeatureRoute::class => fn (MasterAppFeatureRoute $m) => ['app_code' => $m->app_code],
            MasterAppConfig::class => fn (MasterAppConfig $m) => ['app_code' => $m->app_code],
            MasterConfig::class => fn () => [],
            LicenseFeatureActivation::class => fn (LicenseFeatureActivation $m) => ['installation_uuid' => $m->installation_uuid],
            LicenseInstallation::class => fn (LicenseInstallation $m) => $m->wasChanged('status') ? ['id' => $m->id] : null,
        ];

        foreach ($scopes as $model => $scope) {
            $handler = function (Model $m, string $event) use ($scope): void {
                if (! auth()->check()) {
                    return;
                }
                if ($event === 'updated' && array_diff(array_keys($m->getChanges()), ['updated_at']) === []) {
                    return;
                }
                $filter = $scope($m);
                if ($filter !== null) {
                    app(self::class)->queue($filter, (self::LABELS[$m::class] ?? class_basename($m)).' '.['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus'][$event]);
                }
            };
            // A new licence has no installations yet, so only its later edits matter.
            if ($model !== LicenseCompany::class) {
                $model::created(fn (Model $m) => $handler($m, 'created'));
            }
            $model::updated(fn (Model $m) => $handler($m, 'updated'));
            $model::deleted(fn (Model $m) => $handler($m, 'deleted'));
        }
    }

    /**
     * Queue a push to every installation matching $filter (empty = all), sent after the response.
     *
     * @param  array<string, mixed>  $filter
     */
    public function queue(array $filter, string $reason): void
    {
        $this->pending[$reason][] = $filter;
        defer(fn () => $this->flush(), 'gemilang-heartbeat-push');
    }

    /**
     * Send everything queued in this request.
     *
     * @return list<array<string, mixed>>
     */
    public function flush(): array
    {
        $pending = $this->pending;
        $this->pending = [];
        $byId = [];
        foreach ($pending as $reason => $filters) {
            foreach ($filters as $filter) {
                foreach ($this->eligible()->where($filter)->get() as $installation) {
                    $byId[$installation->id] ??= [$installation, $reason];
                }
            }
        }

        $results = [];
        foreach (collect($byId)->groupBy(fn ($pair) => $pair[1]) as $reason => $pairs) {
            $results = array_merge($results, $this->push(new Collection($pairs->pluck(0)->all()), (string) $reason));
        }

        return $results;
    }

    /**
     * Installations that can be pushed: v2 client that reported a push URL, not revoked.
     *
     * @return Builder<LicenseInstallation>
     */
    public function eligible(): Builder
    {
        return LicenseInstallation::query()
            ->whereNotIn('status', ['revoked', 'blacklisted', 'deleted'])
            ->where('client_protocol', LicenseTokenIssuer::PROTOCOL)
            ->whereNotNull('meta->push_url');
    }

    /**
     * Push now and wait for the answers. Records the outcome on each installation.
     *
     * @param  Collection<int, LicenseInstallation>  $installations
     * @return list<array{id: int, host: string, ok: bool, queued: bool, http: int|null, message: string, ms: int}>
     */
    public function push(Collection $installations, string $reason = 'manual'): array
    {
        $installations = $installations->filter(fn (LicenseInstallation $i) => self::urlOf($i) !== null)->values();
        if ($installations->isEmpty()) {
            return [];
        }

        // Fallback for clients Gemilang cannot reach (VPN, internal DNS): they poll every minute
        // from their scheduler and heartbeat when this flag is set. Cleared by the heartbeat.
        foreach ($installations as $installation) {
            Cache::put(self::pendingKey($installation->installation_uuid), $reason, now()->addDay());
        }

        $results = [];
        foreach ($installations->chunk(self::CONCURRENCY) as $chunk) {
            $started = microtime(true);
            $envelopes = $chunk->mapWithKeys(fn (LicenseInstallation $i) => [$i->id => $this->envelopeFor($i, $reason)]);
            $responses = Http::pool(fn (Pool $pool) => $chunk->map(
                fn (LicenseInstallation $i) => $pool->as((string) $i->id)->timeout(self::TIMEOUT)->connectTimeout(5)->acceptJson()
                    ->post(self::urlOf($i), ['envelope' => $envelopes[$i->id]])
            )->all());
            $ms = (int) round((microtime(true) - $started) * 1000);

            foreach ($chunk as $installation) {
                $results[] = $this->record($installation, $responses[(string) $installation->id] ?? null, $reason, $ms);
            }
        }

        return $results;
    }

    /**
     * The push URL a client reported, if it points at the installation's own host.
     *
     * Gemilang POSTs to this address, so a client may not point it anywhere else.
     *
     * @param  array<string, mixed>  $heartbeat
     */
    public static function acceptableUrl(?string $url, array $heartbeat, ?LicenseInstallation $installation): ?string
    {
        if (! is_string($url) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $known = array_filter(array_map(fn ($h) => strtolower((string) $h), [
            $heartbeat['domain'] ?? null,
            parse_url((string) ($heartbeat['metadata']['app_url'] ?? ''), PHP_URL_HOST),
            $installation?->declared_domain,
            $installation?->domain,
        ]));

        return $host !== '' && in_array($host, $known, true) ? $url : null;
    }

    public static function pendingKey(string $installationUuid): string
    {
        return 'license-push-pending:'.$installationUuid;
    }

    /**
     * Called by the heartbeat: a queued push has now been delivered through the client's poll.
     */
    public static function delivered(LicenseInstallation $installation): void
    {
        if (Cache::pull(self::pendingKey($installation->installation_uuid)) === null) {
            return;
        }
        $meta = (array) ($installation->meta ?? []);
        if (($meta['push']['queued'] ?? false) && ! isset($meta['push']['delivered_at'])) {
            $meta['push']['ok'] = true;
            $meta['push']['delivered_at'] = now()->toIso8601String();
            $meta['push']['message'] = 'Diterima lewat cron client.';
            $installation->meta = $meta;
            $installation->saveQuietly();
        }
    }

    public static function urlOf(LicenseInstallation $installation): ?string
    {
        $url = ((array) ($installation->meta ?? []))['push_url'] ?? null;

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * @return array{v: int, kid: string, alg: string, data: string, sig: string, cert: string}
     */
    protected function envelopeFor(LicenseInstallation $installation, string $reason): array
    {
        $key = $this->signer->activeSigningKey();
        if (! $key || (string) $key->certificate === '') {
            throw new RuntimeException('No active signing key with a root certificate.');
        }

        return array_merge(['v' => LicenseTokenIssuer::PROTOCOL], $this->signer->signPayload([
            'v' => LicenseTokenIssuer::PROTOCOL,
            'typ' => 'push',
            'app_code' => $installation->app_code,
            'installation_uuid' => $installation->installation_uuid,
            'reason' => $reason,
            'nonce' => Str::random(32),
            'iat' => now()->toIso8601String(),
            'exp' => now()->addSeconds(self::TTL)->toIso8601String(),
        ], $key), ['cert' => (string) $key->certificate]);
    }

    /**
     * @return array{id: int, host: string, ok: bool, queued: bool, http: int|null, message: string, ms: int}
     */
    protected function record(LicenseInstallation $installation, mixed $response, string $reason, int $ms): array
    {
        if ($response instanceof Response) {
            $json = (array) $response->json();
            $ok = $response->successful() && ($json['success'] ?? false) === true;
            $http = $response->status();
            $message = (string) ($json['message'] ?? ($response->status() === 404 ? 'Client belum mendukung push (perlu license-client 2.2).' : 'HTTP '.$response->status()));
            $ms = (int) ($json['duration_ms'] ?? $ms);
        } else {
            $ok = false;
            $http = null;
            $message = 'Tidak bisa dihubungi langsung, client mengambil perubahan di cron berikutnya (≤ 1 menit).';
            $error = Str::limit($response instanceof \Throwable ? $response->getMessage() : 'tidak ada respons', 160);
        }
        $queued = ! $ok && $http === null;

        $entry = ['at' => now()->toIso8601String(), 'ok' => $ok, 'queued' => $queued, 'http' => $http, 'message' => $message, 'error' => $error ?? null, 'reason' => $reason, 'ms' => $ms];
        $installation->refresh();
        $meta = (array) ($installation->meta ?? []);
        $meta['push'] = $entry;
        $meta['push_log'] = array_slice(array_merge([$entry], (array) ($meta['push_log'] ?? [])), 0, 10);
        $installation->meta = $meta;
        $installation->saveQuietly();

        if (! $ok) {
            Log::info('[HeartbeatPusher] push failed', ['installation' => $installation->id, 'http' => $http, 'message' => $message]);
        }

        return ['id' => $installation->id, 'host' => $installation->declared_domain ?: ($installation->domain ?: '—'), 'ok' => $ok, 'queued' => $queued, 'http' => $http, 'message' => $message, 'ms' => $ms];
    }
}
