{{--
    Menus of a licensed app, as the client reported them in its last heartbeat (gemilang/license-client).
    Every menu is free unless it is locked with an FLK. Nothing here is typed in by hand: new menus in
    the client appear on their own.
--}}
@php
    $allRules = \App\Models\MasterAppFeatureRoute::with('feature')->where('app_code', $la->app_code)->get();
    $menuRows = $appMenus->map(fn ($menu) => ['menu' => $menu, 'rule' => $routeRuleService->ruleForMenu($menu, $allRules)]);
    $lastMenuAt = $appMenus->max('last_seen_at');
    $tree = $menuRows->groupBy(fn ($r) => $r['menu']->section ?: '—')->map(fn ($items) => $items->groupBy(fn ($r) => $r['menu']->parent ?: ''));
@endphp
<div style="font-size:.7rem;color:#64748b;margin-bottom:.5rem;">
    {{ $appMenus->count() }} menu dari heartbeat client terakhir ({{ $lastMenuAt ? \Illuminate\Support\Carbon::parse($lastMenuAt)->diffForHumans() : '—' }}).
    Menu tanpa FLK bebas dipakai. Menu yang dikunci tampil dengan gembok di aplikasi dan baru terbuka setelah FLK-nya diinput.
    Kolom "FLK di lisensi ini": <b>Aktif</b> = customer ini boleh membuka menu dengan FLK tersebut.
</div>
<div class="table-wrap">
<table style="font-size:.76rem;">
    <thead><tr><th>Menu</th><th>Status</th><th>FLK</th><th>Masa aktif</th><th>FLK di lisensi ini</th><th>Aksi</th></tr></thead>
    <tbody>
    @foreach($tree as $section => $parents)
        <tr><td colspan="6" style="background:#1a3a6b;color:#fff;font-size:.62rem;font-weight:700;letter-spacing:.06em;text-transform:uppercase;padding:.35rem .75rem;">{{ $section }}</td></tr>
        @foreach($parents as $parent => $items)
            @if($parent !== '')
                <tr><td colspan="6" style="background:#f8fafc;font-weight:700;padding:.35rem .75rem;">{{ $parent }}</td></tr>
            @endif
            @foreach($items as $row)
                @php
                    $menu = $row['menu']; $rule = $row['rule'];
                    $locked = $rule && $rule->action === 'require' && $rule->feature;
                    $feat = $locked ? $rule->feature : null;
                    $ent = $feat ? $la->features->firstWhere('feature_key', $feat->feature_key) : null;
                    $live = $feat ? \App\Models\LicenseFeatureActivation::where('feature_key', $feat->feature_key)->where('app_code', $la->app_code)->live()->count() : 0;
                @endphp
                <tr style="{{ $locked ? 'background:#fff7ed;' : '' }}">
                    <td style="{{ $parent !== '' ? 'padding-left:1.5rem;' : '' }}">
                        <div style="font-weight:600;">{{ $menu->label }}</div>
                        <code style="font-size:.6rem;color:#94a3b8;" title="{{ $menu->controller }}">{{ $menu->path }}</code>
                    </td>
                    <td>
                        @if($menu->isHome())<span class="badge badge-success" style="font-size:.6rem;" title="Dipakai setiap aplikasi untuk redirect setelah login">🏠 Home · selalu terbuka</span>
                        @elseif($locked)<span class="badge" style="background:#fee2e2;color:#991b1b;font-size:.6rem;">🔒 {{ $feat->name }}</span>
                        @elseif($rule)<span class="badge badge-success" style="font-size:.6rem;">Bebas</span>
                        @else<span class="badge" style="background:#f1f5f9;color:#475569;font-size:.6rem;">Gratis</span>@endif
                    </td>
                    <td>
                        @if($feat)
                            <div style="display:flex;flex-direction:column;gap:.2rem;">
                                <button onclick="window.__retrieveFLKLic({{ $feat->id }}, '{{ $masterAppHash }}', event)" class="btn btn-secondary btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">Lihat FLK</button>
                                <div id="flk-lic-{{ $feat->id }}" style="display:none;"></div>
                                <span style="font-size:.6rem;color:#166534;">{{ $live }} instalasi aktif</span>
                            </div>
                        @else <span style="color:#94a3b8;">—</span> @endif
                    </td>
                    <td>
                        @if($feat)
                            @php $vForm = $feat->durationForForm(); @endphp
                            <form method="POST" action="{{ route('master.apps.features.duration', [$masterAppHash, $feat->id]) }}" style="display:flex;gap:.2rem;align-items:center;flex-wrap:wrap;margin:0;">
                                @csrf
                                <select name="license_validity_mode" style="font-size:.6rem;padding:.1rem;border:1px solid #cbd5e1;border-radius:4px;" onchange="this.form.license_duration_amount.disabled=this.value!=='term';this.form.license_duration_unit.disabled=this.value!=='term'">
                                    <option value="lifetime" @selected($feat->isLifetime())>∞ Lifetime</option>
                                    <option value="term" @selected(! $feat->isLifetime())>Berjangka</option>
                                </select>
                                <input type="number" min="1" name="license_duration_amount" value="{{ $vForm['amount'] }}" @disabled($feat->isLifetime()) style="width:44px;font-size:.6rem;padding:.1rem;border:1px solid #cbd5e1;border-radius:4px;">
                                <select name="license_duration_unit" @disabled($feat->isLifetime()) style="font-size:.6rem;padding:.1rem;border:1px solid #cbd5e1;border-radius:4px;">
                                    @foreach(['minutes' => 'menit', 'hours' => 'jam', 'days' => 'hari'] as $u => $l)<option value="{{ $u }}" @selected($vForm['unit'] === $u)>{{ $l }}</option>@endforeach
                                </select>
                                <button class="btn btn-secondary btn-sm" type="submit" style="font-size:.58rem;padding:.1rem .3rem;">Simpan</button>
                            </form>
                        @else <span style="color:#94a3b8;">—</span> @endif
                    </td>
                    <td>
                        @if(! $feat)
                            <span style="color:#94a3b8;">—</span>
                        @elseif(! $hasFeatureRestrictions)
                            <span class="badge badge-success" style="font-size:.6rem;" title="Lisensi ini tidak membatasi menu: semua FLK aktif">✓ Aktif</span>
                        @elseif($ent && $ent->status === 'active')
                            <form method="POST" action="{{ route('license.companies.features.toggle', [$hash, $ent->id]) }}" style="margin:0;">@csrf
                                <button class="badge badge-success" style="border:none;cursor:pointer;font-size:.6rem;" title="Klik untuk menonaktifkan FLK ini di lisensi ini">✓ Aktif</button></form>
                        @elseif($ent)
                            <form method="POST" action="{{ route('license.companies.features.toggle', [$hash, $ent->id]) }}" style="margin:0;">@csrf
                                <span class="badge" style="background:#fee2e2;color:#991b1b;font-size:.6rem;">Nonaktif</span> <button class="btn btn-success btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">Aktifkan</button></form>
                        @else
                            <form method="POST" action="{{ route('license.companies.features.add', $hash) }}" style="margin:0;">@csrf
                                <input type="hidden" name="license_app_id" value="{{ $la->id }}"><input type="hidden" name="feature_key" value="{{ $feat->feature_key }}">
                                <span class="badge" style="background:#f1f5f9;color:#475569;font-size:.6rem;">Belum aktif</span> <button class="btn btn-primary btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">Aktifkan</button></form>
                        @endif
                    </td>
                    <td style="white-space:nowrap;">
                        @if($menu->isHome())
                            <span style="font-size:.6rem;color:#64748b;" title="Dipakai setiap aplikasi untuk redirect setelah login">🏠 Tidak bisa dikunci</span>
                        @elseif($locked)
                            <form method="POST" action="{{ route('master.apps.routes.menus.unlock', $masterAppHash) }}" style="margin:0;display:inline"
                                  data-confirm="Buka kunci menu {{ $menu->label }}? Berlaku untuk semua lisensi {{ $la->app_code }}." data-confirm-type="warning">
                                @csrf <input type="hidden" name="menu_ids[]" value="{{ $menu->id }}">
                                <button class="btn btn-secondary btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">Buka kunci</button>
                            </form>
                            <form method="POST" action="{{ route('master.apps.features.regenerate-key', [$masterAppHash, $feat->id]) }}" style="margin:0;display:inline"
                                  data-confirm="Buat FLK baru untuk {{ $feat->name }}? Semua aktivasi lama dicabut." data-confirm-type="danger">
                                @csrf <button class="btn btn-warning btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">Regenerate</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('master.apps.routes.menus.lock', $masterAppHash) }}" style="margin:0;display:flex;gap:.2rem;"
                                  data-confirm="Kunci menu {{ $menu->label }} dengan FLK? Berlaku untuk semua lisensi {{ $la->app_code }}." data-confirm-type="info">
                                @csrf <input type="hidden" name="menu_ids[]" value="{{ $menu->id }}"><input type="hidden" name="feature_name" value="{{ $menu->label }}"><input type="hidden" name="license_app_id" value="{{ $la->id }}">
                                <button class="btn btn-primary btn-sm" style="font-size:.6rem;padding:.15rem .45rem;">🔒 Kunci FLK</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        @endforeach
    @endforeach
    </tbody>
</table>
</div>
