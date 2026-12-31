<?php

use App\Models\LicenseApp;
use App\Models\LicenseCompany;
use App\Models\LicenseInstallation;
use App\Models\MasterApp;
use App\Models\User;
use App\Services\Licensing\HeartbeatPusher;
use App\Services\Licensing\LicenseTokenIssuer;
use App\Services\Licensing\RouteRuleService;
use App\Services\Licensing\SigningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LucaLongo\Licensing\Models\License;
use LucaLongo\Licensing\Models\LicensingKey;
use Vinkla\Hashids\Facades\Hashids;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->key = 'LIC-PUSH-0000-0001';
    $this->company = LicenseCompany::create([
        'company_id' => 1, 'license_key' => $this->key, 'license_key_hash' => LicenseCompany::hashKey($this->key),
        'status' => 'active', 'activated_at' => now(), 'max_installations' => 1, 'label' => 'Push',
    ]);
    $this->licenseApp = LicenseApp::create(['license_company_id' => $this->company->id, 'app_code' => 'ermv3', 'status' => 'active', 'max_installations' => 1]);
    License::create(['key_hash' => License::hashKey($this->key), 'status' => 'active', 'activated_at' => now(), 'max_usages' => 1, 'meta' => []]);

    $issuer = Mockery::mock(LicenseTokenIssuer::class);
    $issuer->shouldReceive('issue')->andReturn(['v' => 2]);
    app()->instance(LicenseTokenIssuer::class, $issuer);

    $signer = Mockery::mock(SigningService::class);
    $signer->shouldReceive('activeSigningKey')->andReturn((new LicensingKey)->forceFill(['kid' => 'k1', 'certificate' => '{"certificate":{}}']));
    $signer->shouldReceive('signPayload')->andReturnUsing(fn (array $payload) => ['kid' => 'k1', 'alg' => 'ed25519', 'data' => base64_encode(json_encode($payload)), 'sig' => 'sig']);
    app()->instance(SigningService::class, $signer);
    app()->forgetInstance(HeartbeatPusher::class);

    $this->installation = LicenseInstallation::create([
        'license_company_id' => $this->company->id, 'license_app_id' => $this->licenseApp->id, 'app_code' => 'ermv3',
        'installation_uuid' => 'uuid-push', 'fingerprint' => str_repeat('p', 64), 'status' => 'active',
        'declared_domain' => 'erm.example.com', 'client_protocol' => 2, 'client_version' => '2.2.0',
        'meta' => ['push_url' => 'https://erm.example.com/license-client/push'],
    ]);
});

it('accepts a push URL only on the installation own host', function () {
    $data = ['domain' => 'erm.example.com', 'metadata' => ['app_url' => 'https://erm.example.com']];
    expect(HeartbeatPusher::acceptableUrl('https://erm.example.com/license-client/push', $data, null))->toBe('https://erm.example.com/license-client/push')
        ->and(HeartbeatPusher::acceptableUrl('https://evil.example.net/x', $data, null))->toBeNull()
        ->and(HeartbeatPusher::acceptableUrl('file:///etc/passwd', $data, null))->toBeNull();
});

it('pushes a signed, installation-bound request when an admin changes the licence policy', function () {
    Http::fake(['erm.example.com/*' => Http::response(['success' => true, 'message' => 'OK', 'duration_ms' => 120])]);

    $this->actingAs($this->user);
    $this->company->update(['meta' => ['policy' => ['heartbeat_interval' => 600]]]);
    app(HeartbeatPusher::class)->flush();

    Http::assertSent(function (Request $request) {
        $payload = json_decode(base64_decode($request['envelope']['data']), true);

        return $request->url() === 'https://erm.example.com/license-client/push'
            && $payload['typ'] === 'push' && $payload['installation_uuid'] === 'uuid-push' && strlen($payload['nonce']) === 32
            && $request['envelope']['cert'] === '{"certificate":{}}';
    });
    expect($this->installation->fresh()->meta['push'])->toMatchArray(['ok' => true, 'http' => 200, 'reason' => 'Lisensi diubah']);
});

it('does not push for changes made outside an admin session', function () {
    Http::fake();
    $this->company->update(['meta' => ['policy' => ['heartbeat_interval' => 900]]]);
    app(HeartbeatPusher::class)->flush();
    Http::assertNothingSent();
});

it('pushes on demand from the dashboard and reports unreachable clients', function () {
    Http::fake(['erm.example.com/*' => Http::response('Not Found', 404)]);

    $this->actingAs($this->user)->postJson('/dashboard/push', ['installation_id' => $this->installation->id])
        ->assertOk()->assertJsonPath('success', false)->assertJsonPath('results.0.http', 404)
        ->assertJsonPath('results.0.message', 'Client belum mendukung push (perlu license-client 2.2).');

    expect($this->installation->fresh()->meta['push_log'])->toHaveCount(1);
});

it('stores the push URL the client reports in its heartbeat', function () {
    $this->installation->delete();
    $base = ['license_key' => $this->key, 'app_code' => 'ermv3', 'fingerprint' => str_repeat('q', 64), 'installation_uuid' => 'uuid-hb', 'domain' => 'erm.example.com', 'client_version' => '2.2.0'];
    $this->postJson('/api/platform/v2/activate', $base)->assertOk();
    $this->postJson('/api/platform/v2/heartbeat', $base + ['route_manifest_hash' => 'h', 'routes' => [['name' => 'a', 'uri' => 'a', 'methods' => ['GET']]],
        'push_url' => 'https://erm.example.com/license-client/push'])->assertOk();

    expect(LicenseInstallation::where('installation_uuid', 'uuid-hb')->first()->meta['push_url'])->toBe('https://erm.example.com/license-client/push');
});

it('pushes the app installations when a menu is locked or unlocked with FLK', function () {
    Http::fake(['erm.example.com/*' => Http::response(['success' => true, 'message' => 'OK'])]);
    $app = MasterApp::create(['code' => 'ermv3', 'name' => 'ERM', 'status' => 'active']);
    $hash = Hashids::encode($app->id);
    app(RouteRuleService::class)->storeManifest('ermv3', [['name' => 'kpi.index', 'uri' => 'kpi', 'methods' => ['GET']]]);

    $this->actingAs($this->user)->post("/master/apps/{$hash}/routes/lock", ['pattern' => 'kpi.*', 'feature_name' => 'KPI']);
    app(HeartbeatPusher::class)->flush();
    expect($this->installation->fresh()->meta['push']['reason'])->toBe('FLK dibuat');

    $this->actingAs($this->user)->post("/master/apps/{$hash}/routes/remove", ['pattern' => 'kpi.*']);
    app(HeartbeatPusher::class)->flush();
    expect($this->installation->fresh()->meta['push']['reason'])->toBe('Kunci menu dihapus');
    Http::assertSentCount(2);
});

it('shows the fleet dashboard with a push button for pushable installations', function () {
    $this->installation->update(['last_heartbeat_at' => now(), 'last_success_at' => now()]);
    $this->actingAs($this->user)->get('/dashboard')->assertOk()
        ->assertSee('Push heartbeat ke semua')->assertSee('data-push="'.$this->installation->id.'"', false)
        ->assertSee('Push ready')->assertSee('How licensing works');
});

it('queues the push for unreachable clients and marks it delivered on their next heartbeat', function () {
    Http::fake(['erm.example.com/*' => fn () => throw new ConnectionException('Could not resolve host')]);

    $this->actingAs($this->user)->postJson('/dashboard/push', ['installation_id' => $this->installation->id])
        ->assertOk()->assertJsonPath('success', true)->assertJsonPath('results.0.queued', true);
    $this->postJson('/api/platform/v2/pending', ['installation_uuid' => 'uuid-push'])->assertJsonPath('pending', true);
    $this->postJson('/api/platform/v2/pending', ['installation_uuid' => 'someone-else'])->assertJsonPath('pending', false);

    HeartbeatPusher::delivered($this->installation->fresh());

    expect($this->installation->fresh()->meta['push'])->toMatchArray(['ok' => true, 'queued' => true])
        ->and($this->installation->fresh()->meta['push']['delivered_at'])->not->toBeNull();
    $this->postJson('/api/platform/v2/pending', ['installation_uuid' => 'uuid-push'])->assertJsonPath('pending', false);
    $this->actingAs($this->user)->get('/dashboard')->assertOk()->assertSee('Push via cron');
});
