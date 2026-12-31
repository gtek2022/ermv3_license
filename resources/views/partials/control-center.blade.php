{{--
    Fleet control: the live part of the dashboard. Re-rendered every 30 s from dashboard.control-center,
    so everything here must come from $installations / $ccCounts / $ccActions only.
--}}
@php
    use Illuminate\Support\Carbon;

    $stateLabel = ['normal' => 'Normal', 'warning' => 'Warning', 'disabled' => 'Disabled'];
    $stateHint = ['normal' => 'Lisensi aktif, aplikasi jalan normal', 'warning' => 'Aplikasi masih jalan, tapi tampil peringatan ke user', 'disabled' => 'Aplikasi terkunci untuk user'];
    $versionLabel = ['current' => 'v2 terbaru', 'outdated' => 'v2 usang', 'legacy' => 'v1 lama'];
    $cronLabel = ['ok' => 'Cron OK', 'stopped' => 'Cron berhenti', 'never' => 'Cron belum dipasang', 'unknown' => 'Cron —'];

    $active = $installations->whereNotIn('status', ['revoked', 'blacklisted']);
    $total = max(1, $ccCounts['total']);
    $health = (int) round($ccCounts['normal'] / $total * 100);
    $criticalAlerts = collect($ccActions)->where('level', 'critical')->count();
    $attention = $ccCounts['warning'] + $ccCounts['disabled'] + $ccCounts['cron'] + $ccCounts['silent'];
    $tone = ($ccCounts['disabled'] > 0 || $criticalAlerts > 0) ? 'red' : ($attention > 0 || $ccCounts['legacy'] > 0 ? 'amber' : 'green');
    [$headline, $subline] = match ($tone) {
        'green' => ['All systems normal', 'Semua aplikasi client berlisensi aktif dan heartbeat-nya lancar. Tidak ada yang perlu dikerjakan.'],
        'amber' => [$attention > 0 ? $attention.' installation'.($attention > 1 ? 's' : '').' need attention' : 'Running, with things to tidy up', 'Aplikasi masih jalan untuk user. Cek daftar "Needs attention" sebelum ada yang berubah jadi Disabled.'],
        default => ['Action required', ($ccCounts['disabled'] > 0 ? $ccCounts['disabled'].' aplikasi terkunci untuk user' : 'Ada alert kritis').'. Buka item merah di "Needs attention".'],
    };
    $ringColor = ['green' => '#22c55e', 'amber' => '#f59e0b', 'red' => '#ef4444'][$tone];
    $circumference = 2 * M_PI * 42;
@endphp
<div id="cc-root" data-alerts="{{ $ccCounts['alerts'] }}">

    {{-- ── Hero: one-sentence fleet status ─────────────────────────────── --}}
    <section class="fc-hero fc-hero-{{ $tone }}">
        <div class="fc-ring" title="{{ $ccCounts['normal'] }} dari {{ $ccCounts['total'] }} instalasi Normal">
            <svg viewBox="0 0 100 100" width="104" height="104">
                <circle cx="50" cy="50" r="42" fill="none" stroke="rgba(255,255,255,.18)" stroke-width="9"/>
                <circle cx="50" cy="50" r="42" fill="none" stroke="{{ $ringColor }}" stroke-width="9" stroke-linecap="round"
                        stroke-dasharray="{{ $circumference }}" stroke-dashoffset="{{ $circumference * (1 - $health / 100) }}" transform="rotate(-90 50 50)"/>
            </svg>
            <div class="fc-ring-label"><b>{{ $ccCounts['total'] ? $health : '—' }}<small>%</small></b><span>healthy</span></div>
        </div>
        <div class="fc-hero-text">
            <div class="fc-eyebrow"><span class="fc-live"></span> Live · License Fleet</div>
            <h2>{{ $headline }}</h2>
            <p>{{ $subline }}</p>
            <div class="fc-hero-meta">
                <span>🖥 {{ $ccCounts['total'] }} installations</span>
                <span>⚡ {{ $ccCounts['pushable'] }} bisa di-push</span>
                <span>🔔 {{ $ccCounts['alerts'] }} alert belum ditinjau</span>
                <span>⟳ Updated <time class="fc-updated" data-at="{{ now()->toIso8601String() }}">{{ now()->format('H:i:s') }}</time></span>
            </div>
        </div>
        <div class="fc-hero-actions">
            <button type="button" class="fc-btn fc-btn-light" data-push="all" @disabled($ccCounts['pushable'] === 0)
                    title="Minta semua client kirim heartbeat sekarang, supaya perubahan di Gemilang langsung berlaku">
                ⚡ Push heartbeat ke semua
            </button>
            <button type="button" class="fc-btn fc-btn-ghost" data-refresh>⟳ Refresh</button>
        </div>
    </section>

    {{-- ── Tiles: click to filter the installations ───────────────────── --}}
    <div class="fc-tiles">
        @foreach([
            ['all', 'All', $ccCounts['total'], 'slate', 'Semua instalasi'],
            ['normal', 'Normal', $ccCounts['normal'], 'green', 'Jalan normal'],
            ['warning', 'Warning', $ccCounts['warning'], 'amber', 'Tampil peringatan'],
            ['disabled', 'Disabled', $ccCounts['disabled'], 'red', 'Terkunci untuk user'],
            ['silent', 'Silent', $ccCounts['silent'], 'slate', 'Heartbeat telat'],
            ['cron', 'Cron issue', $ccCounts['cron'], 'amber', 'Scheduler tidak jalan'],
            ['legacy', 'Client v1', $ccCounts['legacy'], 'orange', 'Perlu upgrade'],
        ] as [$key, $label, $count, $color, $hint])
            <button type="button" class="cc-card fc-tile fc-tile-{{ $color }} {{ $count === 0 && $key !== 'all' ? 'is-zero' : '' }}" data-filter="{{ $key }}">
                <span class="fc-tile-label">{{ $label }}</span>
                <b>{{ $count }}</b>
                <span class="fc-tile-hint">{{ $hint }}</span>
            </button>
        @endforeach
    </div>

    <div class="fc-main">
        {{-- ── Installations ─────────────────────────────────────────── --}}
        <section class="fc-panel">
            <header class="fc-panel-head">
                <div>
                    <h3>Installations <span class="cc-filter-label"></span></h3>
                    <p>Satu kartu per aplikasi client yang terpasang. Bar hijau = waktu menuju heartbeat berikutnya.</p>
                </div>
                <input type="search" class="cc-search fc-search" placeholder="Search domain, app, company, IP…">
            </header>
            <div class="fc-cards">
                @forelse($active as $i)
                    @php
                        $last = $i['last_seen'] ? Carbon::parse($i['last_seen']) : null;
                        $push = $i['push'];
                    @endphp
                    <article class="fc-card fc-card-{{ $i['state'] }}" data-state="{{ $i['state'] }}" data-version="{{ $i['version'] }}" data-cron="{{ $i['cron'] }}" data-silent="{{ $i['silent'] ? 1 : 0 }}"
                             data-search="{{ strtolower($i['host'].' '.$i['domain_seen'].' '.$i['app_code'].' '.$i['company'].' '.$i['license'].' '.$i['ip'].' '.$i['hostname']) }}">
                        <div class="fc-card-top">
                            <span class="fc-dot fc-dot-{{ $i['silent'] ? 'silent' : $i['state'] }}" title="{{ $stateHint[$i['state']] ?? '' }}"></span>
                            <div class="fc-card-title">
                                <a href="{{ route('license.installations.show', Hashids::encode($i['id'])) }}">{{ $i['host'] }}</a>
                                <div class="fc-sub">{{ $i['company'] ?? '—' }} · {{ $i['license'] ?? '—' }}</div>
                            </div>
                            <span class="fc-app">{{ strtoupper($i['app_code']) }}</span>
                        </div>

                        <div class="fc-state-row">
                            <span class="cc-st fc-state fc-state-{{ $i['state'] }}" title="{{ $stateHint[$i['state']] ?? '' }}">{{ $stateLabel[$i['state']] ?? $i['state'] }}</span>
                            @if($i['state'] !== 'normal' && $i['disable_at'])
                                <span class="fc-sub">{{ $i['state'] === 'disabled' ? 'sejak' : 'terkunci' }} <span class="cc-countdown" data-at="{{ $i['disable_at'] }}">{{ Carbon::parse($i['disable_at'])->diffForHumans() }}</span></span>
                            @endif
                        </div>
                        @if($i['reason'] && $i['state'] !== 'normal')<div class="fc-reason">{{ $i['reason'] }}</div>@endif

                        <div class="fc-beat" data-last="{{ $i['last_seen'] }}" data-interval="{{ $i['interval'] }}">
                            <div class="fc-beat-bar"><i style="width:{{ $last ? min(100, max(2, now()->diffInSeconds($last, true) / max(1, $i['interval']) * 100)) : 100 }}%"></i></div>
                            <div class="fc-beat-text">
                                <span>💓 <span class="fc-beat-ago">{{ $last ? $last->diffForHumans(short: true) : 'belum pernah' }}</span></span>
                                <span class="fc-beat-next">tiap {{ $i['interval'] >= 3600 ? round($i['interval'] / 3600, 1).' jam' : (int) ($i['interval'] / 60).' mnt' }}</span>
                            </div>
                        </div>

                        <div class="fc-chips">
                            <span class="cc-v fc-chip fc-chip-{{ $i['version'] === 'current' ? 'ok' : ($i['version'] === 'legacy' ? 'bad' : 'warn') }}" title="Versi gemilang/license-client">{{ $versionLabel[$i['version']] }}{{ $i['client_version'] ? ' · '.$i['client_version'] : '' }}</span>
                            <span class="fc-chip fc-chip-{{ $i['cron'] === 'ok' ? 'ok' : ($i['cron'] === 'unknown' ? 'mute' : 'bad') }}" title="Scheduler client (php artisan schedule:run tiap menit)">{{ $cronLabel[$i['cron']] }}</span>
                            @if($i['can_push'])
                                <span class="fc-chip fc-chip-ok" title="Gemilang bisa meminta heartbeat langsung">Push ready</span>
                            @else
                                <span class="fc-chip fc-chip-mute" title="{{ $i['version'] === 'legacy' ? 'Client v1 tidak mendukung push' : 'Butuh license-client 2.2 dan satu heartbeat' }}">No push</span>
                            @endif
                        </div>

                        <footer class="fc-card-foot">
                            <div class="fc-push-status">
                                @if($push && ($push['queued'] ?? false) && empty($push['delivered_at']))
                                    <span class="fc-wait" title="{{ $push['message'] }} · {{ $push['reason'] ?? '' }}&#10;{{ $push['error'] ?? '' }}">⏳ Push menunggu cron client · {{ Carbon::parse($push['at'])->diffForHumans(short: true) }}</span>
                                @elseif($push && ! empty($push['delivered_at']))
                                    <span class="fc-ok" title="{{ $push['reason'] ?? '' }} · server ini tidak bisa dijangkau langsung dari Gemilang (VPN/DNS internal)">✓ Push via cron · {{ Carbon::parse($push['delivered_at'])->diffForHumans(short: true) }}</span>
                                @elseif($push)
                                    <span class="{{ $push['ok'] ? 'fc-ok' : 'fc-bad' }}" title="{{ $push['message'] }} · {{ $push['reason'] ?? '' }}">
                                        {{ $push['ok'] ? '✓' : '✗' }} Push {{ Carbon::parse($push['at'])->diffForHumans(short: true) }}{{ $push['ok'] ? ' · '.number_format($push['ms'] / 1000, 1).'s' : '' }}
                                    </span>
                                @else
                                    <span class="fc-sub">{{ $i['ip'] ?? '' }}</span>
                                @endif
                            </div>
                            @if($i['can_push'])
                                <button type="button" class="fc-btn fc-btn-sm" data-push="{{ $i['id'] }}" title="Minta client ini kirim heartbeat sekarang">⚡ Push</button>
                            @endif
                            <a class="fc-btn fc-btn-sm fc-btn-ghost-dark" href="{{ route('license.installations.show', Hashids::encode($i['id'])) }}">Detail ›</a>
                        </footer>
                    </article>
                @empty
                    <div class="fc-empty">📡 Belum ada instalasi. Aktifkan lisensi di aplikasi client untuk melihatnya di sini.</div>
                @endforelse
                <div class="fc-empty fc-no-match" style="display:none">Tidak ada instalasi yang cocok dengan filter ini.</div>
            </div>
        </section>

        {{-- ── Needs attention ──────────────────────────────────────── --}}
        <aside class="fc-panel fc-attention">
            <header class="fc-panel-head">
                <div>
                    <h3>Needs attention <span class="cc-badge">{{ count($ccActions) }}</span></h3>
                    <p>Perlu tindakan, paling mendesak di atas. Klik alert untuk detail.</p>
                </div>
                <a href="{{ route('license.installations.suspicious.index') }}" class="fc-btn fc-btn-sm fc-btn-ghost-dark">All alerts</a>
            </header>
            <div class="fc-attention-list">
                @forelse($ccActions as $item)
                    <div class="cc-item fc-item fc-lv-{{ $item['level'] }}" @if($item['alert_id']) data-alert="{{ $item['alert_id'] }}" @endif>
                        <span class="fc-lv-icon">{{ ['critical' => '!', 'warning' => '▲', 'info' => 'i'][$item['level']] }}</span>
                        <div style="flex:1;min-width:0;">
                            <div class="cc-item-title">{{ $item['title'] }}</div>
                            <div class="cc-item-detail">{{ $item['detail'] }}</div>
                        </div>
                        <div class="cc-item-when" title="{{ $item['when'] }}">{{ $item['when'] ? Carbon::parse($item['when'])->diffForHumans(short: true) : '' }}</div>
                        @if($item['link'])<a class="cc-item-go" href="{{ $item['link'] }}">›</a>@endif
                    </div>
                @empty
                    <div class="fc-empty fc-all-good">✓ Nothing to do<br><small>Tidak ada yang perlu ditindaklanjuti</small></div>
                @endforelse
            </div>
        </aside>
    </div>
</div>
