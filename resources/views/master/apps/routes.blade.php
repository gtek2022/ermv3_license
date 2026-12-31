@extends('layouts.app')
@section('title', 'Routes · '.$app->name)
@section('page-title', 'Kunci Menu per Route · '.$app->name)
@section('breadcrumb')
    <a href="{{ route('master.apps.index') }}">Apps</a>
    <span class="breadcrumb-sep">/</span>
    <a href="{{ route('master.apps.show', Hashids::encode($app->id)) }}">{{ $app->name }}</a>
    <span class="breadcrumb-sep">/</span>
    <span>Routes</span>
@endsection

@section('content')
@php
    $hash = Hashids::encode($app->id);
    $lockedGroups = $groups->filter(fn ($g) => $g['rule'] && $g['rule']->action === 'require')->count();
@endphp
<style>
    .rt-summary{display:grid;grid-template-columns:repeat(4,1fr);gap:.75rem;margin-bottom:1rem}
    .rt-stat{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:.8rem 1rem}
    .rt-stat b{display:block;font-size:1.35rem;color:#0f172a}.rt-stat span{font-size:.72rem;color:#64748b}
    .rt-group{border:1px solid #e2e8f0;border-radius:10px;margin-bottom:.6rem;background:#fff;overflow:hidden}
    .rt-group summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.75rem;padding:.7rem 1rem}
    .rt-group summary::-webkit-details-marker{display:none}
    .rt-group[open] summary{border-bottom:1px solid #f1f5f9;background:#f8fafc}
    .rt-name{font-weight:700;font-size:.85rem;min-width:180px}.rt-count{font-size:.72rem;color:#94a3b8}
    .rt-actions{margin-left:auto;display:flex;gap:.4rem;align-items:center}
    .rt-actions form{margin:0;display:flex;gap:.35rem;align-items:center}
    .rt-actions input,.rt-actions select{padding:.3rem .45rem;font-size:.72rem;border:1px solid #cbd5e1;border-radius:6px}
    .rt-table{width:100%;border-collapse:collapse;font-size:.74rem}
    .rt-table td,.rt-table th{padding:.4rem 1rem;border-bottom:1px solid #f8fafc;text-align:left}
    .rt-table th{font-size:.64rem;text-transform:uppercase;color:#64748b;letter-spacing:.04em}
    .rt-table code{font-size:.7rem}.rt-muted{color:#94a3b8}
    .pill{display:inline-block;padding:.12rem .5rem;border-radius:999px;font-size:.64rem;font-weight:700}
    .pill-lock{background:#fee2e2;color:#991b1b}.pill-free{background:#dcfce7;color:#166534}.pill-open{background:#f1f5f9;color:#475569}.pill-stale{background:#fef3c7;color:#92400e}
    .rt-filter{display:flex;gap:.5rem;margin-bottom:.75rem}
    .mn-section{background:#1a3a6b;color:#fff;font-size:.64rem;text-transform:uppercase;letter-spacing:.06em;padding:.4rem 1rem;font-weight:700}
    .mn-row{display:flex;align-items:center;gap:.6rem;padding:.45rem 1rem;border-bottom:1px solid #f1f5f9;font-size:.78rem}
    .mn-parent{background:#f8fafc}.mn-parent .mn-label{font-weight:700}.mn-child{padding-left:2.25rem}
    .mn-label{min-width:200px;font-weight:600}
    .mn-row .rt-actions form{margin:0;display:flex;gap:.3rem;align-items:center}
    .mn-row .rt-actions input,.mn-row .rt-actions select{padding:.25rem .4rem;font-size:.7rem;border:1px solid #cbd5e1;border-radius:6px}
    .rt-filter input{flex:1;padding:.5rem .7rem;border:1px solid #cbd5e1;border-radius:8px;font-size:.8rem}
</style>

@if(session('success'))<div class="alert alert-success" style="margin-bottom:1rem;">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" style="margin-bottom:1rem;">{{ $errors->first() }}</div>@endif

<div class="rt-summary">
    <div class="rt-stat"><b>{{ $menuCount }}</b><span>menu aplikasi ({{ $groups->sum(fn ($g) => $g['routes']->count()) }} route)</span></div>
    <div class="rt-stat"><b>{{ $groups->count() }}</b><span>grup route</span></div>
    <div class="rt-stat"><b>{{ $lockedGroups }}</b><span>grup dikunci FLK</span></div>
    <div class="rt-stat"><b>{{ $lastManifest ? \Illuminate\Support\Carbon::parse($lastManifest)->diffForHumans() : '—' }}</b><span>daftar route terakhir diterima</span></div>
</div>


<div class="card" style="margin-bottom:1rem;">
    <div class="card-header">
        <span class="card-title">Menu aplikasi ({{ $menuCount }})</span>
        <span style="font-size:.7rem;color:#64748b;">Diambil otomatis dari sidebar aplikasi saat admin membukanya. Kunci menu → gembok + modal FLK di client.</span>
    </div>
    <div class="card-body" style="padding:0;">
        @if($menuCount === 0)
            <div style="padding:1.25rem;text-align:center;color:#64748b;font-size:.8rem;">
                Belum ada menu yang dilaporkan. Login ke aplikasi client (yang memakai <code>gemilang/license-client</code> ≥ 2.1), buka halaman mana pun, lalu tunggu heartbeat berikutnya
                (atau jalankan <code>php artisan license:heartbeat --force</code>).
            </div>
        @endif
        @foreach($menuTree as $section => $parents)
            <div class="mn-section">{{ $section }}</div>
            @foreach($parents as $parent => $items)
                @php
                    $ids = $items->reject(fn ($i) => $i['menu']->isHome())->map(fn ($i) => $i['menu']->id)->values()->all();
                    $lockedItems = $items->filter(fn ($i) => $i['rule'] && $i['rule']->action === 'require');
                    $allLocked = $lockedItems->count() === $items->count();
                @endphp
                @if($parent !== '')
                <div class="mn-row mn-parent">
                    <span class="mn-label">{{ $parent }}</span>
                    <span class="rt-count">{{ $items->count() }} submenu</span>
                    @if($allLocked)<span class="pill pill-lock">🔒 semua submenu</span>@elseif($lockedItems->isNotEmpty())<span class="pill pill-lock">🔒 {{ $lockedItems->count() }} submenu</span>@endif
                    <span class="rt-actions">
                        @if(! $allLocked && $ids)
                        <form method="POST" action="{{ route('master.apps.routes.menus.lock', $hash) }}">
                            @csrf @foreach($ids as $id)<input type="hidden" name="menu_ids[]" value="{{ $id }}">@endforeach
                            <input name="feature_name" value="{{ $parent }}" style="width:140px" title="Nama menu di modal FLK">
                            <select name="feature_id" style="max-width:150px"><option value="">FLK baru</option>@foreach($features as $f)<option value="{{ $f->id }}">Pakai FLK: {{ $f->name }}</option>@endforeach</select>
                            <button class="btn btn-primary btn-sm" type="submit">🔒 Kunci menu ini</button>
                        </form>
                        @endif
                        @if($lockedItems->isNotEmpty())
                        <form method="POST" action="{{ route('master.apps.routes.menus.unlock', $hash) }}">
                            @csrf @foreach($ids as $id)<input type="hidden" name="menu_ids[]" value="{{ $id }}">@endforeach
                            <button class="btn btn-secondary btn-sm" type="submit">Buka kunci</button>
                        </form>
                        @endif
                    </span>
                </div>
                @endif
                @foreach($items as $row)
                    @php $menu = $row['menu']; $rule = $row['rule']; $locked = $rule && $rule->action === 'require'; @endphp
                    <div class="mn-row {{ $parent !== '' ? 'mn-child' : '' }}">
                        <span class="mn-label">{{ $menu->label }}</span>
                        <code class="rt-muted" style="font-size:.64rem" title="{{ $menu->controller }}">{{ $menu->path }} · {{ $menu->route_name ?? 'uri:'.$menu->uri }}</code>
                        @if($menu->isHome())<span class="pill pill-free" title="Dipakai setiap aplikasi untuk redirect setelah login">🏠 Home · selalu terbuka</span>@elseif($locked)<span class="pill pill-lock">🔒 {{ $rule->feature?->name }}</span>@elseif($rule)<span class="pill pill-free">Bebas</span>@else<span class="pill pill-open">Gratis</span>@endif
                        <span class="rt-actions">
                            @if($menu->isHome())
                                <span class="rt-muted" style="font-size:.64rem">Tidak bisa dikunci</span>
                            @elseif($locked)
                                <form method="POST" action="{{ route('master.apps.routes.menus.unlock', $hash) }}">
                                    @csrf <input type="hidden" name="menu_ids[]" value="{{ $menu->id }}">
                                    <button class="btn btn-secondary btn-sm" type="submit" title="Hapus aturan {{ $rule->pattern }}">Buka kunci</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('master.apps.routes.menus.lock', $hash) }}">
                                    @csrf <input type="hidden" name="menu_ids[]" value="{{ $menu->id }}">
                                    <input name="feature_name" value="{{ $menu->label }}" style="width:140px" title="Nama menu di modal FLK">
                                    <select name="feature_id" style="max-width:150px"><option value="">FLK baru</option>@foreach($features as $f)<option value="{{ $f->id }}">Pakai FLK: {{ $f->name }}</option>@endforeach</select>
                                    <button class="btn btn-primary btn-sm" type="submit" title="Mengunci {{ $menu->lockPattern() }}">🔒 Kunci</button>
                                </form>
                            @endif
                        </span>
                    </div>
                @endforeach
            @endforeach
        @endforeach
    </div>
</div>

@if($groups->isEmpty())
    <div class="card"><div class="card-body" style="text-align:center;color:#64748b;font-size:.85rem;">
        Belum ada daftar route. Daftar route dikirim otomatis oleh aplikasi yang memakai <code>gemilang/license-client</code> saat heartbeat.
        Jalankan <code>php artisan license:heartbeat --force</code> di server aplikasi.
    </div></div>
@endif

@if($orphans->isNotEmpty())
    <div class="alert alert-warning" style="margin-bottom:1rem;">
        <b>Aturan kunci yang tidak cocok dengan route mana pun:</b>
        @foreach($orphans as $o)<code>{{ $o->pattern }}</code>@if(! $loop->last), @endif @endforeach.
        Kemungkinan route-nya diganti nama di aplikasi dan modul berbayar terbuka. Kunci ulang grup yang baru.
    </div>
@endif

@if($rules->isNotEmpty())
<div class="card" style="margin-bottom:1rem;">
    <div class="card-header"><span class="card-title">Menu terkunci &amp; FLK ({{ $rules->count() }} aturan)</span></div>
    <div class="card-body" style="padding:0;">
        <table class="rt-table">
            <tr><th>Route</th><th>Menu</th><th>FLK</th><th>Masa aktif</th><th>Aktivasi</th><th></th></tr>
            @foreach($rules->sortBy('pattern') as $rule)
            @php $feat = $rule->feature; @endphp
            <tr>
                <td><code>{{ $rule->pattern }}</code>
                    <div class="rt-muted" style="font-size:.64rem">{{ count($rule->identities['names'] ?? []) }} route · {{ count($rule->identities['controllers'] ?? []) }} controller</div></td>
                <td>@if($rule->action === 'allow')<span class="pill pill-free">Bebas</span>@else<span class="pill pill-lock">🔒</span> {{ $feat?->name ?? '—' }}@endif</td>
                <td>
                    @if($feat && $rule->action === 'require')
                        <code class="rt-flk" data-url="{{ route('master.apps.features.retrieve-key', [$hash, $feat->id]) }}">FLK-••••-••••-••••-••••</code>
                        <button type="button" class="btn btn-secondary btn-sm rt-show-flk" style="font-size:.62rem;padding:.15rem .4rem">Lihat</button>
                    @else <span class="rt-muted">—</span> @endif
                </td>
                <td>
                    @if($feat && $rule->action === 'require')
                        @php $dur = $feat->durationForForm(); @endphp
                        <form method="POST" action="{{ route('master.apps.features.duration', [$hash, $feat->id]) }}" style="display:flex;gap:.25rem;align-items:center;margin:0">
                            @csrf
                            <select name="license_validity_mode" style="font-size:.66rem;padding:.15rem;border:1px solid #cbd5e1;border-radius:4px" onchange="this.form.license_duration_amount.disabled=this.value!=='term';this.form.license_duration_unit.disabled=this.value!=='term'">
                                <option value="lifetime" @selected($feat->isLifetime())>Lifetime</option>
                                <option value="term" @selected(! $feat->isLifetime())>Berjangka</option>
                            </select>
                            <input type="number" min="1" name="license_duration_amount" value="{{ $dur['amount'] }}" @disabled($feat->isLifetime()) style="width:52px;font-size:.66rem;padding:.15rem;border:1px solid #cbd5e1;border-radius:4px">
                            <select name="license_duration_unit" @disabled($feat->isLifetime()) style="font-size:.66rem;padding:.15rem;border:1px solid #cbd5e1;border-radius:4px">
                                @foreach(['minutes' => 'menit', 'hours' => 'jam', 'days' => 'hari'] as $u => $l)<option value="{{ $u }}" @selected($dur['unit'] === $u)>{{ $l }}</option>@endforeach
                            </select>
                            <button class="btn btn-secondary btn-sm" type="submit" style="font-size:.62rem;padding:.15rem .4rem">Simpan</button>
                        </form>
                    @else <span class="rt-muted">—</span> @endif
                </td>
                <td>{{ $feat ? ($liveActivations[$feat->feature_key] ?? 0) : '—' }}</td>
                <td style="text-align:right;white-space:nowrap;">
                    @if($feat && $rule->action === 'require')
                    <form method="POST" action="{{ route('master.apps.features.regenerate-key', [$hash, $feat->id]) }}" style="margin:0;display:inline"
                          data-confirm="Buat FLK baru untuk {{ $feat->name }}? Semua aktivasi FLK lama dicabut dan client harus memasukkan FLK baru." data-confirm-type="danger">
                        @csrf <button class="btn btn-secondary btn-sm" type="submit">Buat ulang FLK</button>
                    </form>
                    @endif
                    <form method="POST" action="{{ route('master.apps.routes.remove', $hash) }}" style="margin:0;"
                          data-confirm="Hapus aturan {{ $rule->pattern }}? Route yang tercakup akan terbuka (kecuali ada aturan lain)." data-confirm-type="danger">
                        @csrf <input type="hidden" name="pattern" value="{{ $rule->pattern }}">
                        <button class="btn btn-secondary btn-sm" type="submit">Hapus aturan</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </table>
        <div style="padding:.6rem 1rem;font-size:.72rem;color:#64748b;">FLK dibuat otomatis saat grup route dikunci. Beberapa grup bisa memakai satu FLK lewat pilihan "Pakai FLK". Aturan yang lebih spesifik menang: <code>kpi.tender</code> (Bebas) mengalahkan <code>kpi.*</code>.</div>
    </div>
</div>
@endif

<details class="card" style="padding:.75rem 1rem;margin-bottom:1rem;">
<summary style="cursor:pointer;font-weight:700;font-size:.82rem;">Lanjutan: semua route per grup ({{ $groups->count() }} grup) — untuk route yang tidak ada di menu (API, export, dll)</summary>
<div style="margin-top:.75rem">
<div class="rt-filter"><input type="search" id="rt-search" placeholder="Cari grup atau route... (contoh: kpi, early-warning)"></div>



@foreach($groups as $group)
    @php
        $rule = $group['rule'];
        $state = $rule ? ($rule->action === 'allow' ? 'free' : 'lock') : ($group['routes']->contains(fn ($r) => $r['rule'] && $r['rule']->action === 'require') ? 'partial' : 'open');
    @endphp
    <details class="rt-group" data-search="{{ $group['prefix'] }} {{ $group['routes']->map(fn ($r) => $r['route']->route_key.' '.$r['route']->uri)->implode(' ') }}">
        <summary>
            <span class="rt-name">{{ $group['prefix'] }}</span>
            <span class="rt-count">{{ $group['routes']->count() }} route</span>
            @if($state === 'lock')<span class="pill pill-lock">🔒 {{ $rule->feature?->name }}</span>
            @elseif($state === 'free')<span class="pill pill-free">Bebas</span>
            @elseif($state === 'partial')<span class="pill pill-lock">sebagian dikunci</span>
            @else<span class="pill pill-open">Gratis</span>@endif
            @if($group['stale'])<span class="pill pill-stale">tidak dilaporkan lagi</span>@endif
            <span class="rt-actions" onclick="event.stopPropagation()">
                @if($state !== 'lock')
                <form method="POST" action="{{ route('master.apps.routes.lock', $hash) }}">
                    @csrf
                    <input type="hidden" name="pattern" value="{{ str_starts_with($group['routes']->first()['route']->route_key, 'uri:') ? 'uri:'.$group['prefix'].'*' : $group['prefix'].'.*' }}">
                    <input name="feature_name" value="{{ \Illuminate\Support\Str::headline($group['prefix']) }}" style="width:150px" title="Nama menu yang tampil di modal FLK">
                    <select name="feature_id" title="FLK yang dipakai" style="max-width:170px">
                        <option value="">FLK baru</option>
                        @foreach($features as $f)<option value="{{ $f->id }}">Pakai FLK: {{ $f->name }}</option>@endforeach
                    </select>
                    <button class="btn btn-primary btn-sm" type="submit">🔒 Lisensikan</button>
                </form>
                @endif
                @if($rule)
                <form method="POST" action="{{ route('master.apps.routes.remove', $hash) }}">
                    @csrf <input type="hidden" name="pattern" value="{{ $rule->pattern }}">
                    <button class="btn btn-secondary btn-sm" type="submit">Buka kunci grup</button>
                </form>
                @endif
            </span>
        </summary>
        <table class="rt-table">
            <tr><th>Route</th><th>URI</th><th>Controller</th><th>Status</th><th></th></tr>
            @foreach($group['routes'] as $row)
                @php $r = $row['route']; $m = $row['rule']; $pattern = $r->route_name ?? 'uri:'.$r->uri; @endphp
                <tr @if($r->is_stale) style="opacity:.55" @endif>
                    <td><code>{{ $r->route_name ?? '(tanpa nama)' }}</code></td>
                    <td><span class="rt-muted">{{ $r->methods }}</span> <code>/{{ $r->uri }}</code></td>
                    <td class="rt-muted" style="max-width:280px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="{{ $r->controller }}">{{ class_basename(\Illuminate\Support\Str::before((string) $r->controller, '@')) }}{{ str_contains((string) $r->controller, '@') ? '@'.\Illuminate\Support\Str::after($r->controller, '@') : '' }}</td>
                    <td>
                        @if($m && $m->action === 'require')<span class="pill pill-lock">🔒 {{ $m->feature?->name }}</span>
                        @elseif($m)<span class="pill pill-free">Bebas</span>
                        @else<span class="pill pill-open">Gratis</span>@endif
                    </td>
                    <td style="text-align:right;white-space:nowrap;">
                        @if($row['exact'])
                            <form method="POST" action="{{ route('master.apps.routes.remove', $hash) }}" style="margin:0;display:inline">
                                @csrf <input type="hidden" name="pattern" value="{{ $pattern }}">
                                <button class="btn btn-secondary btn-sm" type="submit" style="font-size:.64rem;">Hapus aturan</button>
                            </form>
                        @elseif($m && $m->action === 'require')
                            <form method="POST" action="{{ route('master.apps.routes.allow', $hash) }}" style="margin:0;display:inline">
                                @csrf <input type="hidden" name="pattern" value="{{ $pattern }}">
                                <button class="btn btn-secondary btn-sm" type="submit" style="font-size:.64rem;">Tandai Bebas</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    </details>
@endforeach

</div>
</details>

<script>
document.addEventListener('click', function (e) {
    var btn = e.target.closest('.rt-show-flk'); if (!btn) return;
    var code = btn.parentElement.querySelector('.rt-flk');
    fetch(code.dataset.url, {credentials: 'same-origin', headers: {'Accept': 'application/json'}}).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.success) { alert(res.message || 'FLK tidak dapat diambil.'); return; }
        code.textContent = res.key; btn.textContent = 'Salin';
        btn.onclick = function (ev) { ev.stopPropagation(); navigator.clipboard && navigator.clipboard.writeText(res.key); btn.textContent = 'Tersalin'; };
    });
});
document.getElementById('rt-search')?.addEventListener('input', function () {
    var q = this.value.toLowerCase().trim();
    document.querySelectorAll('.rt-group').forEach(function (g) {
        g.style.display = !q || g.dataset.search.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
    });
});
</script>
@endsection
