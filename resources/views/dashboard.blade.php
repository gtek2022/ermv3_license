@extends('layouts.app')
@section('title', 'Dashboard')
@section('page-title', 'Dashboard')

@push('styles')
<style>
    /* ── Fleet control dashboard ─────────────────────────────────────── */
    .fc-hero{display:flex;align-items:center;gap:1.5rem;padding:1.4rem 1.6rem;border-radius:16px;color:#fff;margin-bottom:1rem;position:relative;overflow:hidden;
        background:radial-gradient(circle at 85% -20%,rgba(41,171,226,.45),transparent 55%),linear-gradient(135deg,#0f2549,#1a3a6b 60%,#1f4f8f)}
    .fc-hero::after{content:"";position:absolute;inset:auto -60px -80px auto;width:260px;height:260px;border-radius:50%;background:rgba(255,255,255,.04)}
    .fc-hero-amber{box-shadow:inset 4px 0 0 #f59e0b}.fc-hero-red{box-shadow:inset 4px 0 0 #ef4444}.fc-hero-green{box-shadow:inset 4px 0 0 #22c55e}
    .fc-ring{position:relative;flex-shrink:0}.fc-ring circle{transition:stroke-dashoffset .8s ease}
    .fc-ring-label{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;line-height:1}
    .fc-ring-label b{font-size:1.6rem;font-weight:800}.fc-ring-label small{font-size:.8rem;opacity:.7}.fc-ring-label span{font-size:.6rem;letter-spacing:.1em;text-transform:uppercase;opacity:.7;margin-top:.2rem}
    .fc-hero-text{flex:1;min-width:0;z-index:1}.fc-hero-text h2{margin:.15rem 0 .3rem;font-size:1.45rem;font-weight:800;letter-spacing:-.01em}
    .fc-hero-text p{margin:0;font-size:.82rem;opacity:.85;max-width:640px}
    .fc-eyebrow{font-size:.62rem;letter-spacing:.14em;text-transform:uppercase;opacity:.75;display:flex;align-items:center;gap:.4rem}
    .fc-live{width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.7);animation:fcPing 1.8s infinite}
    .fc-hero-meta{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.7rem}
    .fc-hero-meta span{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.12);padding:.2rem .55rem;border-radius:999px;font-size:.68rem}
    .fc-hero-actions{display:flex;flex-direction:column;gap:.45rem;z-index:1}

    .fc-btn{border:0;border-radius:9px;padding:.5rem .9rem;font-size:.76rem;font-weight:700;cursor:pointer;text-decoration:none;display:inline-flex;align-items:center;gap:.3rem;justify-content:center;transition:transform .12s,box-shadow .12s,opacity .12s;background:#1a3a6b;color:#fff}
    .fc-btn:hover{transform:translateY(-1px);box-shadow:0 6px 14px -6px rgba(15,23,42,.4)}.fc-btn:disabled{opacity:.45;cursor:not-allowed;transform:none;box-shadow:none}
    .fc-btn-light{background:#fff;color:#0f2549}.fc-btn-ghost{background:rgba(255,255,255,.1);color:#fff;border:1px solid rgba(255,255,255,.25)}
    .fc-btn-sm{padding:.3rem .6rem;font-size:.66rem;border-radius:7px}.fc-btn-ghost-dark{background:#f1f5f9;color:#1e293b}
    .fc-btn.is-busy{pointer-events:none;opacity:.75}.fc-btn.is-busy::before{content:"";width:10px;height:10px;border:2px solid currentColor;border-right-color:transparent;border-radius:50%;animation:fcSpin .7s linear infinite}

    .fc-tiles{display:grid;grid-template-columns:repeat(7,1fr);gap:.6rem;margin-bottom:1rem}
    .fc-tile{border:1px solid #e2e8f0;background:#fff;border-radius:12px;padding:.7rem .85rem;text-align:left;cursor:pointer;transition:all .15s;position:relative;overflow:hidden}
    .fc-tile::before{content:"";position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--tc)}
    .fc-tile:hover{transform:translateY(-2px);box-shadow:0 8px 18px -10px rgba(15,23,42,.25)}
    .fc-tile.active{border-color:var(--tc);box-shadow:0 0 0 3px color-mix(in srgb,var(--tc) 18%,transparent)}
    .fc-tile b{display:block;font-size:1.55rem;line-height:1.1;color:var(--tc);font-variant-numeric:tabular-nums}
    .fc-tile.is-zero b{color:#cbd5e1}
    .fc-tile-label{font-size:.66rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#334155}.fc-tile-hint{font-size:.64rem;color:#94a3b8}
    .fc-tile-slate{--tc:#334155}.fc-tile-green{--tc:#16a34a}.fc-tile-amber{--tc:#d97706}.fc-tile-red{--tc:#dc2626}.fc-tile-orange{--tc:#ea580c}

    .fc-main{display:grid;grid-template-columns:1fr 360px;gap:1rem;align-items:start;margin-bottom:1rem}
    .fc-panel{background:#fff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden}
    .fc-panel-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;padding:.9rem 1.1rem;border-bottom:1px solid #f1f5f9}
    .fc-panel-head h3{margin:0;font-size:.92rem;font-weight:800;color:#0f172a}.fc-panel-head p{margin:.15rem 0 0;font-size:.68rem;color:#64748b}
    .fc-search{padding:.45rem .7rem;border:1px solid #cbd5e1;border-radius:9px;font-size:.74rem;width:250px}
    .fc-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:.75rem;padding:1rem;max-height:720px;overflow:auto;background:#f8fafc}
    .fc-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:.85rem .9rem;display:flex;flex-direction:column;gap:.55rem;transition:box-shadow .15s,transform .15s}
    .fc-card:hover{box-shadow:0 10px 24px -14px rgba(15,23,42,.35);transform:translateY(-1px)}
    .fc-card-warning{border-color:#fcd34d;background:linear-gradient(#fffbeb,#fff 40%)}.fc-card-disabled{border-color:#fca5a5;background:linear-gradient(#fef2f2,#fff 40%)}
    .fc-card.fc-flash{animation:fcFlash 1.2s ease}
    .fc-card-top{display:flex;gap:.55rem;align-items:flex-start}.fc-card-title{flex:1;min-width:0}
    .fc-card-title a{font-weight:700;font-size:.82rem;color:#0f172a;text-decoration:none;word-break:break-all}.fc-card-title a:hover{color:#1a3a6b;text-decoration:underline}
    .fc-sub{font-size:.66rem;color:#94a3b8}
    .fc-app{background:#e0ecff;color:#1e40af;border-radius:6px;padding:.12rem .45rem;font-size:.6rem;font-weight:800;letter-spacing:.04em}
    .fc-dot{width:10px;height:10px;border-radius:50%;margin-top:.3rem;flex-shrink:0}
    .fc-dot-normal{background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:fcPing 2.2s infinite}.fc-dot-warning{background:#f59e0b}.fc-dot-disabled{background:#ef4444}.fc-dot-silent{background:#94a3b8}
    .fc-state-row{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
    .fc-state{border-radius:999px;padding:.15rem .6rem;font-size:.66rem;font-weight:800}
    .fc-state-normal{background:#dcfce7;color:#166534}.fc-state-warning{background:#fef3c7;color:#92400e}.fc-state-disabled{background:#fee2e2;color:#991b1b}
    .fc-reason{font-size:.66rem;color:#7c2d12;background:#fff7ed;border-radius:6px;padding:.3rem .5rem}
    .fc-beat-bar{height:6px;border-radius:99px;background:#e2e8f0;overflow:hidden}
    .fc-beat-bar i{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#22c55e,#4ade80);transition:width 1s linear}
    .fc-beat.is-due .fc-beat-bar i{background:linear-gradient(90deg,#f59e0b,#fbbf24)}.fc-beat.is-late .fc-beat-bar i{background:linear-gradient(90deg,#ef4444,#f87171)}
    .fc-beat-text{display:flex;justify-content:space-between;font-size:.66rem;color:#475569;margin-top:.25rem;font-variant-numeric:tabular-nums}
    .fc-chips{display:flex;flex-wrap:wrap;gap:.3rem}
    .fc-chip{border-radius:6px;padding:.12rem .45rem;font-size:.6rem;font-weight:700}
    .fc-chip-ok{background:#ecfdf5;color:#047857}.fc-chip-warn{background:#fffbeb;color:#b45309}.fc-chip-bad{background:#fef2f2;color:#b91c1c}.fc-chip-mute{background:#f1f5f9;color:#64748b}
    .fc-card-foot{display:flex;align-items:center;gap:.35rem;border-top:1px dashed #e2e8f0;padding-top:.5rem;margin-top:auto}
    .fc-push-status{flex:1;min-width:0;font-size:.64rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.fc-ok{color:#047857;font-weight:700}.fc-wait{color:#b45309;font-weight:700}.fc-bad{color:#b91c1c;font-weight:700}
    .fc-empty{grid-column:1/-1;text-align:center;color:#94a3b8;font-size:.78rem;padding:2rem 1rem}.fc-all-good{color:#16a34a;font-weight:700}

    .fc-attention-list{max-height:720px;overflow:auto}
    .fc-item{display:flex;gap:.6rem;align-items:center;padding:.65rem 1rem;border-bottom:1px solid #f1f5f9}
    .fc-item[data-alert]{cursor:pointer}.fc-item[data-alert]:hover{background:#f8fafc}
    .fc-lv-icon{width:22px;height:22px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.66rem;font-weight:900;flex-shrink:0}
    .fc-lv-critical .fc-lv-icon{background:#fee2e2;color:#dc2626}.fc-lv-warning .fc-lv-icon{background:#fef3c7;color:#d97706}.fc-lv-info .fc-lv-icon{background:#dbeafe;color:#2563eb}
    .cc-item-title{font-size:.75rem;font-weight:700;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .cc-item-detail{font-size:.66rem;color:#64748b;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
    .cc-item-when{font-size:.62rem;color:#94a3b8;white-space:nowrap}.cc-item-go{font-weight:800;color:#1a3a6b;text-decoration:none;font-size:1rem}
    .cc-badge{background:#fee2e2;color:#991b1b;border-radius:999px;padding:.05rem .45rem;font-size:.62rem;margin-left:.25rem;vertical-align:middle}

    .fc-lifecycle{display:grid;grid-template-columns:repeat(3,1fr);gap:0;margin:0;padding:1rem 1.1rem;counter-reset:s}
    .fc-step{position:relative;padding:.2rem .9rem .2rem 2.4rem}
    .fc-step::before{counter-increment:s;content:counter(s);position:absolute;left:0;top:0;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:.75rem;color:#fff;background:var(--sc)}
    .fc-step:not(:last-child)::after{content:"→";position:absolute;right:.2rem;top:.2rem;color:#cbd5e1;font-weight:800}
    .fc-step h4{margin:0;font-size:.8rem;color:var(--sc)}.fc-step p{margin:.15rem 0 0;font-size:.68rem;color:#475569}
    .fc-step code{background:#f1f5f9;border-radius:4px;padding:0 .25rem;font-size:.64rem}
    .fc-bottom{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
    .fc-row{display:flex;gap:.75rem;align-items:center;padding:.6rem 1.1rem;border-bottom:1px solid #f1f5f9;text-decoration:none;color:inherit}
    .fc-row:hover{background:#f8fafc}.fc-row:last-child{border-bottom:0}
    .fc-days{min-width:52px;text-align:center;border-radius:10px;padding:.3rem .2rem;font-weight:800;font-variant-numeric:tabular-nums;line-height:1}
    .fc-days small{display:block;font-size:.55rem;font-weight:600;text-transform:uppercase;letter-spacing:.05em;margin-top:.15rem}
    .fc-days-expired,.fc-days-critical{background:#fee2e2;color:#b91c1c}.fc-days-warning{background:#fef3c7;color:#b45309}.fc-days-soon{background:#dbeafe;color:#1d4ed8}.fc-days-safe{background:#dcfce7;color:#15803d}
    .fc-tl{position:relative;padding:.4rem 1.1rem .6rem 2rem}.fc-tl::before{content:"";position:absolute;left:1.05rem;top:.6rem;bottom:.6rem;width:2px;background:#e2e8f0}
    .fc-tl-item{position:relative;padding:.35rem 0;font-size:.72rem;color:#334155;display:flex;gap:.5rem}
    .fc-tl-item::before{content:"";position:absolute;left:-1.2rem;top:.6rem;width:9px;height:9px;border-radius:50%;background:#22c55e;border:2px solid #fff;box-shadow:0 0 0 1px #e2e8f0}
    .fc-tl-item.fail::before{background:#ef4444}.fc-tl-item span:first-child{flex:1;min-width:0}.fc-tl-time{color:#94a3b8;font-size:.64rem;white-space:nowrap}
    .fc-kpis{display:flex;gap:1.25rem;flex-wrap:wrap;padding:.7rem 1.1rem;border-top:1px solid #f1f5f9;background:#f8fafc;font-size:.68rem;color:#64748b}
    .fc-kpis b{color:#0f172a;font-size:.85rem;margin-right:.2rem}.fc-kpis a{color:inherit;text-decoration:none}.fc-kpis a:hover b{color:#1a3a6b}

    #cc-drawer{position:fixed;top:0;right:-480px;width:460px;max-width:100vw;height:100vh;background:#fff;box-shadow:-10px 0 30px rgba(15,23,42,.15);z-index:2000;transition:right .2s;padding:1.25rem;overflow:auto}
    #cc-drawer.open{right:0}#cc-drawer h3{margin:0 0 .25rem;font-size:1rem}
    #cc-drawer dl{display:grid;grid-template-columns:120px 1fr;gap:.35rem .75rem;font-size:.76rem;margin:1rem 0}
    #cc-drawer dt{color:#64748b}#cc-drawer dd{margin:0;word-break:break-all}
    #cc-drawer pre{background:#0f172a;color:#e2e8f0;border-radius:8px;padding:.75rem;font-size:.68rem;white-space:pre-wrap}

    @keyframes fcPing{0%{box-shadow:0 0 0 0 rgba(34,197,94,.55)}70%{box-shadow:0 0 0 8px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
    @keyframes fcSpin{to{transform:rotate(360deg)}}
    @keyframes fcFlash{0%{box-shadow:0 0 0 0 rgba(34,197,94,.7)}100%{box-shadow:0 0 0 14px rgba(34,197,94,0)}}
    @media (max-width:1300px){.fc-tiles{grid-template-columns:repeat(4,1fr)}.fc-main{grid-template-columns:1fr}}
    @media (max-width:900px){.fc-hero{flex-direction:column;align-items:flex-start}.fc-hero-actions{flex-direction:row}.fc-bottom,.fc-lifecycle{grid-template-columns:1fr}.fc-tiles{grid-template-columns:repeat(2,1fr)}.fc-search{width:100%}}
</style>
@endpush

@section('content')

<div id="cc-host">@include('partials.control-center')</div>

{{-- ── How licensing works, with the real global numbers ──────────────── --}}
@php
    $fmt = fn (int $s) => $s >= 86400 ? round($s / 86400, 1).' hari' : ($s >= 3600 ? round($s / 3600, 1).' jam' : (int) round($s / 60).' menit');
@endphp
<section class="fc-panel" style="margin-bottom:1rem;">
    <header class="fc-panel-head">
        <div>
            <h3>How licensing works</h3>
            <p>Siklus status setiap instalasi, dengan setting global saat ini. Lisensi bisa punya setting sendiri di halaman lisensinya.</p>
        </div>
        <a href="{{ route('guide.lisensi') }}" class="fc-btn fc-btn-sm fc-btn-ghost-dark">📘 Panduan</a>
    </header>
    <div class="fc-lifecycle">
        <div class="fc-step" style="--sc:#16a34a">
            <h4>Normal</h4>
            <p>Client kirim heartbeat tiap <code>{{ $fmt($policy['heartbeat_interval']) }}</code> lewat cron. Tiap heartbeat memperbarui token lisensi.</p>
        </div>
        <div class="fc-step" style="--sc:#d97706">
            <h4>Warning</h4>
            <p>Kalau {{ $policy['heartbeat_tolerance'] }}× heartbeat terlewat (<code>{{ $fmt($policy['heartbeat_interval'] * $policy['heartbeat_tolerance']) }}</code> tanpa kabar), aplikasi tampil banner peringatan. Masih bisa dipakai.</p>
        </div>
        <div class="fc-step" style="--sc:#dc2626">
            <h4>Disabled</h4>
            <p>Setelah <code>{{ $policy['warning_days'] }} hari</code> Warning, aplikasi terkunci. Suspend/cancel lisensi langsung Disabled. ⚡ Push membuat perubahan berlaku dalam hitungan detik.</p>
        </div>
    </div>
    <div class="fc-kpis">
        <a href="{{ route('master.companies.index') }}"><b>{{ $stats['total_companies'] }}</b>companies</a>
        <a href="{{ route('license.companies.index') }}"><b>{{ $stats['active_licenses'] }}</b>active licenses</a>
        @if($stats['expiring_in_30'])<a href="{{ route('license.companies.index') }}" style="color:#b45309"><b style="color:#b45309">{{ $stats['expiring_in_30'] }}</b>expiring in 30 days</a>@endif
        @if($stats['suspended_licenses'])<span style="color:#b91c1c"><b style="color:#b91c1c">{{ $stats['suspended_licenses'] }}</b>suspended</span>@endif
        <a href="{{ route('license.installations.index') }}"><b>{{ $stats['active_installations'] }}</b>active installations</a>
        <span><b>{{ number_format($stats['heartbeats_last_24h']) }}</b>heartbeats / 24h</span>
        <span>client minimum <b>{{ $policy['client_min_version'] }}</b></span>
    </div>
</section>

<div class="fc-bottom">
    <section class="fc-panel">
        <header class="fc-panel-head">
            <div><h3>Upcoming renewals</h3><p>Lisensi yang paling dekat masa berakhirnya.</p></div>
            <a href="{{ route('license.companies.index') }}" class="fc-btn fc-btn-sm fc-btn-ghost-dark">All licenses</a>
        </header>
        @forelse($upcomingRenewals as $lic)
            <a class="fc-row" href="{{ route('license.companies.show', Hashids::encode($lic->id)) }}">
                <div class="fc-days fc-days-{{ $lic->urgency }}">
                    {{ abs($lic->days_left) }}<small>{{ $lic->days_left < 0 ? 'days ago' : ($lic->days_left === 0 ? 'today' : 'days left') }}</small>
                </div>
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:700;font-size:.78rem;color:#0f172a;">{{ $lic->company?->name ?? '—' }}</div>
                    <div class="fc-sub">{{ $lic->label ?? 'No label' }} · berakhir {{ $lic->expires_at->format('d M Y') }}</div>
                </div>
            </a>
        @empty
            <div class="fc-empty">📋 Tidak ada lisensi dengan tanggal berakhir (semua lifetime).</div>
        @endforelse
    </section>

    <section class="fc-panel">
        <header class="fc-panel-head">
            <div><h3>Recent heartbeats</h3><p>Heartbeat terakhir yang diterima server, merah = ditolak.</p></div>
            <a href="{{ route('license.installations.index') }}" class="fc-btn fc-btn-sm fc-btn-ghost-dark">Installations</a>
        </header>
        <div class="fc-tl">
            @forelse($recentActivity as $act)
                <div class="fc-tl-item {{ $act->status === 'success' ? '' : 'fail' }}">
                    <span>
                        <b>{{ $act->licenseCompany?->company?->name ?? $act->app_code ?? '—' }}</b>
                        @if($act->app_code)<span class="fc-app" style="margin-left:.2rem;">{{ strtoupper($act->app_code) }}</span>@endif
                        <span class="fc-sub">{{ $act->domain }} · {{ $act->ip_address }}</span>
                        @if($act->status !== 'success')<div style="color:#b91c1c;font-size:.66rem;">{{ $act->failure_reason ?? 'failed' }}</div>@endif
                    </span>
                    <span class="fc-tl-time">{{ $act->heartbeat_at?->diffForHumans(short: true) }}</span>
                </div>
            @empty
                <div class="fc-empty">📡 Belum ada heartbeat.</div>
            @endforelse
        </div>
    </section>
</div>

<div id="cc-drawer" aria-hidden="true">
    <button type="button" class="btn btn-secondary btn-sm" style="float:right" onclick="ccCloseDrawer()">Tutup</button>
    <h3 id="cc-d-title">Alert</h3><div id="cc-d-sub" style="font-size:.72rem;color:#64748b"></div>
    <dl id="cc-d-list"></dl>
    <pre id="cc-d-json"></pre>
    <button type="button" class="btn btn-primary btn-sm" id="cc-d-review">Tandai sudah ditinjau</button>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var filter = 'all', search = '', baseTitle = document.title.replace(/^\(\d+\)\s*/, '');
    var csrf = @json(csrf_token());
    var toast = function (type, msg) { if (window.GToast && GToast[type]) { GToast[type](msg); } else { alert(msg); } };

    function applyFilter() {
        var root = document.getElementById('cc-root'); if (!root) return;
        root.querySelectorAll('.cc-card').forEach(function (c) { c.classList.toggle('active', c.dataset.filter === filter); });
        var shown = 0;
        root.querySelectorAll('.fc-card').forEach(function (card) {
            var d = card.dataset;
            var ok = filter === 'all' || d.state === filter || (filter === 'legacy' && d.version === 'legacy')
                || (filter === 'cron' && (d.cron === 'never' || d.cron === 'stopped')) || (filter === 'silent' && d.silent === '1');
            if (ok && search) ok = d.search.indexOf(search) !== -1;
            card.style.display = ok ? '' : 'none';
            if (ok) shown++;
        });
        var none = root.querySelector('.fc-no-match'); if (none) none.style.display = shown || !root.querySelector('.fc-card') ? 'none' : '';
        var n = root.dataset.alerts | 0; document.title = (n ? '(' + n + ') ' : '') + baseTitle;
        tickBeats();
    }

    function refresh() {
        if (document.getElementById('cc-drawer').classList.contains('open')) return Promise.resolve();
        return fetch(@json(route('dashboard.control-center')), {headers: {'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.text() : null; })
            .then(function (html) {
                if (!html) return;
                var keep = document.querySelector('.cc-search'); var val = keep ? keep.value : '';
                document.getElementById('cc-host').innerHTML = html;
                var s = document.querySelector('.cc-search'); if (s) s.value = val;
                applyFilter();
            }).catch(function () {});
    }

    function push(target, btn) {
        var all = target === 'all';
        if (all && !confirm('Minta semua client yang mendukung push untuk kirim heartbeat sekarang?')) return;
        btn.classList.add('is-busy');
        fetch(@json(route('dashboard.push')), {
            method: 'POST', credentials: 'same-origin',
            headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json'},
            body: JSON.stringify(all ? {} : {installation_id: +target})
        }).then(function (r) { return r.json(); }).then(function (res) {
            var fails = (res.results || []).filter(function (x) { return !x.ok && !x.queued; });
            var queued = (res.results || []).filter(function (x) { return x.queued; });
            if (queued.length) { toast('info', '⏳ ' + queued.map(function (q) { return q.host; }).join(', ') + ': tidak terjangkau langsung, perubahan diambil client di cron berikutnya (≤ 1 menit).'); }
            if (!fails.length) { if (res.success) toast('success', '⚡ ' + res.message); }
            else if (res.success) { toast('warning', res.message + ' Gagal: ' + fails.map(function (f) { return f.host + ' (' + f.message + ')'; }).join('; ')); }
            else { toast('danger', fails.length ? fails[0].host + ': ' + fails[0].message : (res.message || 'Push gagal.')); }
            return refresh().then(function () {
                (res.results || []).forEach(function (x) {
                    var b = document.querySelector('[data-push="' + x.id + '"]'); var card = b && b.closest('.fc-card');
                    if (card && x.ok) card.classList.add('fc-flash');
                });
            });
        }).catch(function () { toast('danger', 'Push gagal: server tidak merespons.'); })
          .finally(function () { btn.classList.remove('is-busy'); });
    }

    /* Heartbeat bars: fill up from the last heartbeat to the next expected one. */
    function short(s) {
        s = Math.abs(s);
        if (s < 60) return s + 's';
        if (s < 3600) return Math.floor(s / 60) + 'm ' + (s % 60) + 's';
        if (s < 86400) return Math.floor(s / 3600) + 'h ' + Math.floor(s % 3600 / 60) + 'm';
        return Math.floor(s / 86400) + 'd ' + Math.floor(s % 86400 / 3600) + 'h';
    }
    function tickBeats() {
        var now = Date.now();
        document.querySelectorAll('.fc-beat').forEach(function (el) {
            if (!el.dataset.last) return;
            var interval = +el.dataset.interval || 3600, since = Math.round((now - Date.parse(el.dataset.last)) / 1000), left = interval - since;
            el.querySelector('.fc-beat-bar i').style.width = Math.min(100, Math.max(2, since / interval * 100)) + '%';
            el.querySelector('.fc-beat-ago').textContent = short(since) + ' ago';
            el.querySelector('.fc-beat-next').textContent = left > 0 ? 'next in ' + short(left) : (left > -interval * .5 ? 'due now' : 'late ' + short(left));
            el.classList.toggle('is-due', left <= 0 && left > -interval * .5);
            el.classList.toggle('is-late', left <= -interval * .5);
        });
        document.querySelectorAll('.cc-countdown').forEach(function (el) {
            var s = Math.round((Date.parse(el.dataset.at) - now) / 1000);
            el.textContent = s <= 0 ? short(s) + ' lalu' : 'dalam ' + short(s);
        });
    }

    document.addEventListener('click', function (e) {
        var p = e.target.closest('[data-push]'); if (p && !p.disabled) { push(p.dataset.push, p); return; }
        if (e.target.closest('[data-refresh]')) { var b = e.target.closest('[data-refresh]'); b.classList.add('is-busy'); refresh().finally(function () { b.classList.remove('is-busy'); }); return; }
        var card = e.target.closest('.cc-card'); if (card) { filter = card.dataset.filter; applyFilter(); return; }
        var item = e.target.closest('.cc-item[data-alert]'); if (item && !e.target.closest('a')) openAlert(item.dataset.alert);
    });
    document.addEventListener('input', function (e) { if (e.target.classList.contains('cc-search')) { search = e.target.value.toLowerCase().trim(); applyFilter(); } });

    var alertId = null;
    function openAlert(id) {
        alertId = id;
        fetch(@json(url('dashboard/alerts')) + '/' + id, {credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (a) {
            document.getElementById('cc-d-title').textContent = a.label;
            document.getElementById('cc-d-sub').textContent = a.event + ' · ' + a.severity + ' · ' + (a.occurred_at || '');
            var rows = [['Aplikasi', a.app_code], ['Domain', a.domain], ['IP publik', (a.details && a.details.public_ip) || a.ip], ['Installation', a.installation_uuid], ['Fingerprint', a.fingerprint], ['Hostname', a.details && a.details.hostname], ['APP_URL', a.details && a.details.app_url], ['Domain terdaftar', a.details && a.details.declared_domain], ['Berulang', a.details && a.details.repeat_count]];
            document.getElementById('cc-d-list').innerHTML = rows.filter(function (r) { return r[1]; }).map(function (r) { return '<dt>' + r[0] + '</dt><dd>' + String(r[1]).replace(/</g, '&lt;') + '</dd>'; }).join('');
            document.getElementById('cc-d-json').textContent = JSON.stringify(a.details, null, 2);
            document.getElementById('cc-drawer').classList.add('open');
        });
    }
    window.ccCloseDrawer = function () { document.getElementById('cc-drawer').classList.remove('open'); };
    document.getElementById('cc-d-review').addEventListener('click', function () {
        if (!alertId) return;
        fetch(@json(url('dashboard/alerts')) + '/' + alertId + '/review', {method: 'POST', credentials: 'same-origin', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}})
            .then(function () { ccCloseDrawer(); refresh(); });
    });

    applyFilter();
    setInterval(function () { if (!document.hidden) refresh(); }, 30000);
    setInterval(tickBeats, 1000);
})();
</script>
@endpush
