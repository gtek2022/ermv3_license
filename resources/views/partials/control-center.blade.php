{{-- Dashboard control center. Re-rendered every 30 s from dashboard.control-center. --}}
@php
    $stateLabel = ['normal' => 'Aktif', 'warning' => 'Warning', 'disabled' => 'Nonaktif'];
    $versionLabel = ['current' => 'v2 terbaru', 'outdated' => 'v2 usang', 'legacy' => 'v1 lama'];
    $cronLabel = ['ok' => 'Jalan', 'stopped' => 'Berhenti', 'never' => 'Belum dipasang', 'unknown' => '—'];
@endphp
<div id="cc-root" data-alerts="{{ $ccCounts['alerts'] }}">
    <div class="cc-cards">
        @foreach([
            ['all', 'Semua instalasi', $installations->whereNotIn('status', ['revoked', 'blacklisted'])->count(), 'slate'],
            ['normal', 'Aktif', $ccCounts['normal'], 'green'],
            ['warning', 'Warning', $ccCounts['warning'], 'amber'],
            ['disabled', 'Nonaktif', $ccCounts['disabled'], 'red'],
            ['legacy', 'Client v1 (lama)', $ccCounts['legacy'], 'orange'],
            ['cron', 'Cron bermasalah', $ccCounts['cron'], 'amber'],
            ['silent', 'Diam / telat', $ccCounts['silent'], 'slate'],
        ] as [$key, $label, $count, $color])
            <button type="button" class="cc-card cc-{{ $color }}" data-filter="{{ $key }}">
                <b>{{ $count }}</b><span>{{ $label }}</span>
            </button>
        @endforeach
    </div>

    <div class="cc-grid">
        <div class="card cc-actions">
            <div class="card-header">
                <span class="card-title">Perlu tindakan <span class="cc-badge">{{ count($ccActions) }}</span></span>
                <a href="{{ route('license.installations.suspicious.index') }}" class="btn btn-secondary btn-sm">Semua alert</a>
            </div>
            <div class="card-body" style="padding:0;max-height:430px;overflow:auto;">
                @forelse($ccActions as $item)
                    <div class="cc-item cc-lv-{{ $item['level'] }}" @if($item['alert_id']) data-alert="{{ $item['alert_id'] }}" @endif>
                        <span class="cc-dot"></span>
                        <div style="flex:1;min-width:0;">
                            <div class="cc-item-title">{{ $item['title'] }}</div>
                            <div class="cc-item-detail">{{ $item['detail'] }}</div>
                        </div>
                        <div class="cc-item-when" title="{{ $item['when'] }}">{{ $item['when'] ? \Illuminate\Support\Carbon::parse($item['when'])->diffForHumans(short: true) : '' }}</div>
                        @if($item['link'])<a class="cc-item-go" href="{{ $item['link'] }}">›</a>@endif
                    </div>
                @empty
                    <div style="padding:2rem;text-align:center;color:#16a34a;font-size:.82rem;">✓ Tidak ada yang perlu ditindaklanjuti</div>
                @endforelse
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <span class="card-title">Instalasi <span class="cc-filter-label"></span></span>
                <input type="search" class="cc-search" placeholder="Cari domain, app, perusahaan, IP...">
            </div>
            <div class="card-body" style="padding:0;max-height:430px;overflow:auto;">
                <table class="cc-table">
                    <thead><tr><th>Host</th><th>App</th><th>Lisensi</th><th>Status</th><th>Client</th><th>Cron</th><th>Last seen</th><th>Nonaktif pada</th></tr></thead>
                    <tbody>
                    @foreach($installations->whereNotIn('status', ['revoked', 'blacklisted']) as $i)
                        <tr data-state="{{ $i['state'] }}" data-version="{{ $i['version'] }}" data-cron="{{ $i['cron'] }}" data-silent="{{ $i['silent'] ? 1 : 0 }}"
                            data-search="{{ strtolower($i['host'].' '.$i['domain_seen'].' '.$i['app_code'].' '.$i['company'].' '.$i['license'].' '.$i['ip'].' '.$i['hostname']) }}">
                            <td>
                                <a href="{{ route('license.installations.show', Hashids::encode($i['id'])) }}" style="font-weight:600;">{{ $i['host'] }}</a>
                                <div class="cc-sub">{{ $i['ip'] }}@if($i['declared_domain'] && $i['domain_seen'] && $i['declared_domain'] !== $i['domain_seen']) · dipakai: {{ $i['domain_seen'] }}@endif</div>
                            </td>
                            <td><span class="cc-pill">{{ strtoupper($i['app_code']) }}</span></td>
                            <td><div style="font-size:.74rem;">{{ $i['company'] }}</div><div class="cc-sub">{{ $i['license'] }}</div></td>
                            <td><span class="cc-st cc-st-{{ $i['state'] }}">{{ $stateLabel[$i['state']] ?? $i['state'] }}</span>
                                @if($i['reason'] && $i['state'] !== 'normal')<div class="cc-sub">{{ $i['reason'] }}</div>@endif</td>
                            <td><span class="cc-v cc-v-{{ $i['version'] }}">{{ $versionLabel[$i['version']] }}</span>
                                @if($i['version'] === 'legacy')<div class="cc-sub">mode: {{ $i['legacy_action'] }}</div>@endif</td>
                            <td><span class="cc-cron cc-cron-{{ $i['cron'] }}">{{ $cronLabel[$i['cron']] }}</span></td>
                            <td title="{{ $i['last_seen'] }}">{{ $i['last_seen'] ? \Illuminate\Support\Carbon::parse($i['last_seen'])->diffForHumans(short: true) : '—' }}
                                <div class="cc-sub">tiap {{ (int) ($i['interval'] / 60) }} mnt</div></td>
                            <td>@if($i['disable_at'])<span class="cc-countdown" data-at="{{ $i['disable_at'] }}">{{ \Illuminate\Support\Carbon::parse($i['disable_at'])->diffForHumans() }}</span>@else — @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
