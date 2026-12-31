@extends('layouts.app')
@section('title', $app->name)
@section('page-title', $app->name)
@section('breadcrumb')
    <a href="{{ route('master.apps.index') }}">Apps</a>
    <span class="breadcrumb-sep">/</span>
    <span>{{ $app->name }}</span>
@endsection

@section('content')
<div style="display:grid;grid-template-columns:280px 1fr;gap:1.25rem;align-items:start;">

    {{-- App Info --}}
    <div class="card">
        <div class="card-header">
            <span class="card-title">App Info</span>
            <div style="display:flex;gap:.5rem;">
                <a href="{{ route('master.apps.routes.index', Hashids::encode($app->id)) }}" class="btn btn-primary btn-sm">🔒 Routes</a>
                <a href="{{ route('master.apps.edit', Hashids::encode($app->id)) }}" class="btn btn-secondary btn-sm">Edit</a>
                <form method="POST" action="{{ route('master.apps.destroy', Hashids::encode($app->id)) }}"
                      data-confirm="Hapus app {{ $app->name }}? Semua feature ikut terhapus. Akan diblok kalau ada lisensi/aktivasi aktif."
                      data-confirm-type="danger"
                      data-confirm-title="Hapus Aplikasi"
                      data-confirm-ok="Ya, Hapus"
                      style="margin:0;">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                </form>
            </div>
        </div>
        <div class="card-body">
            @foreach([['Code','code'],['Version','version'],['Status','status'],['Base URL','base_url']] as [$label,$field])
            <div style="display:flex;padding:.4rem 0;border-bottom:1px solid #f1f5f9;">
                <span style="font-size:.72rem;color:#64748b;width:75px;flex-shrink:0;">{{ $label }}</span>
                <span style="font-size:.82rem;word-break:break-all;">{{ $app->$field ?? '—' }}</span>
            </div>
            @endforeach
            @if($app->description)
            <p style="font-size:.78rem;color:#64748b;margin-top:.75rem;line-height:1.5;">{{ $app->description }}</p>
            @endif

            {{-- Active licenses using this app --}}
            @if($licenseApps->isNotEmpty())
            <div style="margin-top:1rem;padding-top:.85rem;border-top:1px solid #f1f5f9;">
                <div style="font-size:.68rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.05em;margin-bottom:.5rem;">
                    Lisensi Aktif ({{ $licenseApps->count() }})
                </div>
                @foreach($licenseApps as $la)
                <div style="display:flex;align-items:center;gap:.4rem;padding:.3rem 0;border-bottom:1px solid #f8fafc;">
                    <div style="flex:1;min-width:0;">
                        <div style="font-size:.75rem;font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                            {{ $la->licenseCompany?->company?->name ?? '—' }}
                        </div>
                        <div style="font-size:.65rem;color:#94a3b8;">
                            {{ $la->licenseCompany?->label ?? substr($la->licenseCompany?->license_key ?? '', 0, 12) }}…
                        </div>
                    </div>
                    <span class="badge badge-success" style="font-size:.58rem;">aktif</span>
                </div>
                @endforeach
            </div>
            @else
            <div style="margin-top:.85rem;padding:.6rem;background:#f8fafc;border-radius:7px;font-size:.75rem;color:#94a3b8;text-align:center;">
                Belum ada lisensi aktif untuk app ini
            </div>
            @endif
        </div>
    </div>

    {{-- Features --}}
    <div class="card">
        <div class="card-header">
            <span class="card-title">Features ({{ $features->count() }})</span>
        </div>
        <div class="card-body" style="padding:0;">

            {{-- Add feature form --}}
            <div style="padding:.85rem 1.25rem;border-bottom:1px solid #f1f5f9;background:#f8fafc;">
                <div style="font-size:.7rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.5rem;">
                    Tambah Feature Baru
                </div>
                <form method="POST" action="{{ route('master.apps.features.store', Hashids::encode($app->id)) }}"
                    style="display:grid;grid-template-columns:1.5fr 1.5fr 1fr .8fr auto;gap:.5rem;align-items:end;">
                    @csrf
                    <div>
                        <label class="form-label" style="font-size:.62rem;">Feature Key *</label>
                        <input type="text" name="feature_key" class="form-control @error('feature_key') is-invalid @enderror"
                            placeholder="export_excel" required style="padding:.4rem .6rem;font-size:.78rem;">
                    </div>
                    <div>
                        <label class="form-label" style="font-size:.62rem;">Nama *</label>
                        <input type="text" name="name" class="form-control"
                            placeholder="Export Excel" required style="padding:.4rem .6rem;font-size:.78rem;">
                    </div>
                    <div>
                        <label class="form-label" style="font-size:.62rem;">Kategori</label>
                        <select name="category" class="form-control" style="padding:.4rem .6rem;font-size:.78rem;">
                            <option value="core">Core</option>
                            <option value="premium">Premium</option>
                            <option value="addon">Addon</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" style="font-size:.62rem;">Masa Aktif</label>
                        <div style="display:flex;gap:.5rem;align-items:center;">
                            @php $vMode = old('license_validity_mode', 'lifetime'); @endphp
                            <label style="display:flex;align-items:center;gap:.2rem;font-size:.68rem;cursor:pointer;white-space:nowrap;">
                                <input type="radio" name="license_validity_mode" value="lifetime"
                                    @checked($vMode !== 'term') data-validity-radio style="accent-color:#1a3a6b;">
                                Lifetime
                            </label>
                            <label style="display:flex;align-items:center;gap:.2rem;font-size:.68rem;cursor:pointer;white-space:nowrap;">
                                <input type="radio" name="license_validity_mode" value="term"
                                    @checked($vMode === 'term') data-validity-radio style="accent-color:#1a3a6b;">
                                Berjangka
                            </label>
                            {{-- Jumlah + satuan. Satuan menit dipakai untuk demo dan trial singkat;
                                 sebelumnya masa aktif terpendek yang bisa dibuat adalah 1 hari. --}}
                            <input type="number" name="license_duration_amount" min="1"
                                class="form-control @error('license_duration_amount') is-invalid @enderror"
                                placeholder="jumlah" value="{{ old('license_duration_amount') }}"
                                @disabled($vMode !== 'term') data-validity-days
                                style="width:64px;padding:.35rem .4rem;font-size:.75rem;">
                            <select name="license_duration_unit"
                                @disabled($vMode !== 'term') data-validity-unit
                                style="padding:.35rem .4rem;font-size:.75rem;border:1px solid #cbd5e1;border-radius:4px;">
                                <option value="minutes" @selected(old('license_duration_unit') === 'minutes')>menit</option>
                                <option value="hours" @selected(old('license_duration_unit') === 'hours')>jam</option>
                                <option value="days" @selected(old('license_duration_unit', 'days') === 'days')>hari</option>
                            </select>
                        </div>
                        @error('license_duration_amount')
                            <div style="font-size:.62rem;color:#b91c1c;margin-top:.2rem;">{{ $message }}</div>
                        @enderror
                    </div>
                    <div style="display:flex;flex-direction:column;gap:.35rem;">
                        <label style="display:flex;align-items:center;gap:.35rem;font-size:.7rem;cursor:pointer;white-space:nowrap;">
                            <input type="checkbox" name="requires_license" value="1"
                                style="width:14px;height:14px;accent-color:#1a3a6b;">
                            Butuh Lisensi
                        </label>
                        <button type="submit" class="btn btn-primary btn-sm">+ Tambah</button>
                    </div>
                </form>
                <div style="font-size:.62rem;color:#94a3b8;margin-top:.4rem;">
                    <strong>Lifetime</strong>: sekali diaktivasi, tidak pernah kedaluwarsa.
                    <strong>Berjangka</strong>: dihitung sejak instalasi menukarkan FLK — setelah lewat,
                    modul terkunci kembali di aplikasi client pada heartbeat berikutnya.
                </div>

                {{-- Kolom hari hanya hidup kalau modenya Berjangka. Dinonaktifkan (bukan hanya
                     diabaikan) supaya tidak ada angka nyangkut yang terlihat seolah berlaku padahal
                     pilihannya Lifetime. Field yang disabled tidak ikut terkirim, jadi required_if
                     tetap yang menjaga sisi server. --}}
                <script>
                // Menunggu DOM siap: blok ini berada di atas tabel fitur, jadi saat parse berjalan
                // editor masa aktif per-baris belum ada dan querySelectorAll tidak akan menemukannya.
                document.addEventListener('DOMContentLoaded', function () {
                    document.querySelectorAll('[data-validity-days]').forEach(function (days) {
                        var scope = days.closest('form') || document;
                        var radios = scope.querySelectorAll('[data-validity-radio]');
                        if (!radios.length) return;

                        // fromUser: hanya pindahkan kursor kalau admin memang baru mengklik Berjangka.
                        // Saat load awal, memanggil focus() akan merebut fokus halaman tanpa diminta.
                        // Satuan ikut dinonaktifkan, tapi TIDAK ikut dikosongkan atau difokuskan.
                        // Mengosongkan <select> membuat pilihannya hilang, dan kalau di-enable lagi
                        // satuannya terkirim kosong lalu diam-diam dibaca sebagai "hari" - jadi admin
                        // yang memilih "menit" bisa mendapat masa aktif dalam hari tanpa peringatan.
                        // Fokus tetap ke kolom angka, karena itu yang perlu diisi.
                        var unit = scope.querySelector('[data-validity-unit]');

                        function sync(fromUser) {
                            var term = scope.querySelector('[data-validity-radio][value="term"]');
                            var isTerm = term && term.checked;
                            days.disabled = !isTerm;
                            if (unit) {
                                unit.disabled = !isTerm;
                            }
                            if (!isTerm) {
                                days.value = '';
                            } else if (fromUser) {
                                days.focus();
                            }
                        }

                        radios.forEach(function (r) {
                            r.addEventListener('change', function () { sync(true); });
                        });
                        sync(false);
                    });
                });
                </script>
            </div>

            {{-- Instalasi yang memegang FLK app ini.
                 Muncul supaya instalasi hantu - sisa dari instalasi yang kehilangan uuid-nya karena
                 storage terhapus atau APP_KEY berputar - kelihatan dan bisa dicabut, bukan hanya
                 menggelembungkan angka "instalasi aktif" tanpa penjelasan. --}}
            @if($installations->count() > 0)
            <div style="padding:.85rem 1.25rem;border-bottom:1px solid #f1f5f9;">
                <div style="font-size:.7rem;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.5rem;">
                    Instalasi ({{ $installations->count() }})
                </div>
                @if($installations->count() > 1)
                <div style="font-size:.65rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:.4rem .6rem;margin-bottom:.5rem;">
                    Lebih dari satu instalasi memegang FLK app ini. Kalau app ini semestinya terpasang
                    di satu tempat saja, yang lama biasanya sisa dari deploy yang menghapus storage atau
                    memutar APP_KEY — cabut yang <em>terakhir aktif</em>-nya paling tua.
                </div>
                @endif
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Installation UUID</th>
                                <th>Aktif</th>
                                <th>Pertama</th>
                                <th>Terakhir aktif</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($installations as $uuid => $info)
                            <tr>
                                <td>
                                    <code style="font-size:.68rem;">{{ $uuid }}</code>
                                    @if($info['fingerprints'] > 1)
                                        <div style="font-size:.6rem;color:#92400e;">
                                            {{ $info['fingerprints'] }} fingerprint — APP_KEY pernah berubah
                                        </div>
                                    @endif
                                </td>
                                <td style="font-size:.7rem;">
                                    @if($info['live'] > 0)
                                        <span class="badge badge-success" style="font-size:.6rem;">{{ $info['live'] }} fitur</span>
                                    @else
                                        <span class="badge badge-secondary" style="font-size:.6rem;">—</span>
                                    @endif
                                    @if($info['lapsed'] > 0)
                                        <span class="badge badge-warning" style="font-size:.6rem;background:#fee2e2;color:#b91c1c;">{{ $info['lapsed'] }} habis</span>
                                    @endif
                                    @if($info['revoked'] > 0)
                                        <span style="font-size:.6rem;color:#94a3b8;">{{ $info['revoked'] }} dicabut</span>
                                    @endif
                                </td>
                                <td style="font-size:.66rem;color:#64748b;">{{ $info['first_seen'] }}</td>
                                <td style="font-size:.66rem;color:#64748b;">{{ $info['last_seen'] }}</td>
                                <td>
                                    {{-- Dua langkah, sengaja: Cabut selagi masih hidup, Hapus setelah
                                         tidak ada yang hidup. Jadi satu klik tidak bisa menghapus
                                         catatan instalasi yang sedang dipakai pelanggan. --}}
                                    <div style="display:flex;gap:.3rem;justify-content:flex-end;">
                                    @if($info['live'] > 0)
                                    <form method="POST" action="{{ route('master.apps.revoke-installation', Hashids::encode($app->id)) }}"
                                        data-confirm="Cabut {{ $info['live'] }} aktivasi instalasi ini? Kalau instalasi ini masih hidup, modulnya akan terkunci dan perlu aktivasi FLK ulang."
                                        data-confirm-type="danger" data-confirm-title="Cabut Instalasi" data-confirm-ok="Ya, Cabut">
                                        @csrf
                                        <input type="hidden" name="installation_uuid" value="{{ $uuid }}">
                                        <button type="submit" class="btn btn-warning btn-sm" style="font-size:.62rem;padding:.15rem .45rem;">
                                            Cabut semua
                                        </button>
                                    </form>
                                    @else
                                    <form method="POST" action="{{ route('master.apps.delete-installation', Hashids::encode($app->id)) }}"
                                        data-confirm="Hapus permanen {{ $info['total'] }} catatan aktivasi instalasi ini? Tidak ada aktivasi yang hidup, jadi tidak ada yang kehilangan akses — hanya membersihkan data lama."
                                        data-confirm-type="danger" data-confirm-title="Hapus Catatan Instalasi" data-confirm-ok="Ya, Hapus">
                                        @csrf @method('DELETE')
                                        <input type="hidden" name="installation_uuid" value="{{ $uuid }}">
                                        <button type="submit" class="btn btn-danger btn-sm" style="font-size:.62rem;padding:.15rem .45rem;">
                                            Hapus
                                        </button>
                                    </form>
                                    @endif
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            @endif

            {{-- Feature list --}}
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Feature Key</th>
                            <th>Nama</th>
                            <th>Kategori</th>
                            <th>Tipe</th>
                            <th>Masa Aktif</th>
                            <th>Status</th>
                            <th>Lisensi ke...</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($features as $feat)
                        @php
                            // Dihitung sekali per baris: dipakai kolom Masa Aktif dan kolom Lisensi ke...
                            // live()   = status aktif DAN masih di dalam masa aktif
                            // lapsed() = status masih aktif tapi tenggatnya sudah lewat
                            $liveNow = $feat->requires_license
                                ? \App\Models\LicenseFeatureActivation::where('feature_key', $feat->feature_key)
                                    ->where('app_code', $app->code)->live()->count()
                                : 0;
                            $lapsedNow = $feat->requires_license
                                ? \App\Models\LicenseFeatureActivation::where('feature_key', $feat->feature_key)
                                    ->where('app_code', $app->code)->lapsed()->count()
                                : 0;
                        @endphp
                        <tr>
                            <td><code style="font-size:.72rem;">{{ $feat->feature_key }}</code></td>
                            <td style="font-size:.82rem;font-weight:500;">{{ $feat->name }}</td>
                            <td>
                                @php $catColor = ['core'=>'badge-blue','premium'=>'badge-green','addon'=>'badge-secondary']; @endphp
                                <span class="badge {{ $catColor[$feat->category] ?? 'badge-secondary' }}">{{ $feat->category ?? '—' }}</span>
                            </td>
                            <td>
                                @if($feat->requires_license)
                                    <span class="badge badge-warning" style="background:#fef3c7;color:#92400e;">🔑 Licensed</span>
                                @else
                                    <span class="badge badge-info">Free</span>
                                @endif
                            </td>
                            <td>
                                {{-- Masa aktif FLK. Bisa diubah di sini karena semua fitur sudah
                                     terdaftar sebelum masa aktif ada; menghapus lalu mendaftar ulang
                                     akan mencabut semua aktivasi yang sedang berjalan. --}}
                                @if($feat->requires_license)
                                    <div style="margin-bottom:.25rem;">
                                        @if($feat->isLifetime())
                                            <span class="badge badge-blue" style="font-size:.6rem;">∞ Lifetime</span>
                                        @else
                                            <span class="badge badge-secondary" style="font-size:.6rem;">
                                                {{ $feat->validityLabel() }}
                                            </span>
                                        @endif
                                    </div>
                                    <form method="POST" action="{{ route('master.apps.features.duration', [Hashids::encode($app->id), $feat->id]) }}"
                                        data-confirm="Ubah masa aktif FLK &quot;{{ $feat->name }}&quot;? Hanya berlaku untuk aktivasi berikutnya — {{ $liveNow }} aktivasi yang sedang berjalan tetap memakai tenggat lamanya."
                                        data-confirm-type="warning"
                                        data-confirm-title="Ubah Masa Aktif FLK"
                                        data-confirm-ok="Ya, Simpan"
                                        style="display:flex;align-items:center;gap:.3rem;flex-wrap:wrap;">
                                        @csrf
                                        <label style="display:flex;align-items:center;gap:.15rem;font-size:.62rem;cursor:pointer;">
                                            <input type="radio" name="license_validity_mode" value="lifetime"
                                                @checked($feat->isLifetime()) data-validity-radio
                                                style="accent-color:#1a3a6b;">∞
                                        </label>
                                        <label style="display:flex;align-items:center;gap:.15rem;font-size:.62rem;cursor:pointer;">
                                            <input type="radio" name="license_validity_mode" value="term"
                                                @checked(! $feat->isLifetime()) data-validity-radio
                                                style="accent-color:#1a3a6b;">jangka
                                        </label>
                                        {{-- Ditampilkan kembali dalam satuan terbesar yang membagi
                                             habis, supaya "30 hari" tidak muncul sebagai 43200 menit. --}}
                                        @php $vForm = $feat->durationForForm(); @endphp
                                        <input type="number" name="license_duration_amount" min="1"
                                            value="{{ $vForm['amount'] }}" placeholder="30"
                                            @disabled($feat->isLifetime()) data-validity-days
                                            style="width:52px;padding:.15rem .3rem;font-size:.68rem;border:1px solid #cbd5e1;border-radius:4px;">
                                        <select name="license_duration_unit"
                                            @disabled($feat->isLifetime()) data-validity-unit
                                            style="padding:.15rem .2rem;font-size:.62rem;border:1px solid #cbd5e1;border-radius:4px;">
                                            <option value="minutes" @selected($vForm['unit'] === 'minutes')>menit</option>
                                            <option value="hours" @selected($vForm['unit'] === 'hours')>jam</option>
                                            <option value="days" @selected($vForm['unit'] === 'days')>hari</option>
                                        </select>
                                        <button type="submit" class="btn btn-secondary btn-sm"
                                            style="font-size:.6rem;padding:.12rem .35rem;">Simpan</button>
                                    </form>
                                    @if($lapsedNow > 0)
                                        <div style="font-size:.62rem;color:#b91c1c;margin-top:.2rem;">
                                            {{ $lapsedNow }} instalasi kedaluwarsa
                                        </div>
                                    @endif
                                @else
                                    <span style="font-size:.68rem;color:#94a3b8;">—</span>
                                @endif
                            </td>
                            <td>
                                {{-- Toggle active/inactive --}}
                                <form method="POST" action="{{ route('master.apps.features.toggle', [Hashids::encode($app->id), $feat->id]) }}" style="display:inline;">
                                    @csrf
                                    <button type="submit"
                                        class="badge {{ $feat->is_active ? 'badge-success' : 'badge-secondary' }}"
                                        style="border:none;cursor:pointer;padding:.25rem .6rem;font-size:.65rem;"
                                        title="Klik untuk toggle">
                                        {{ $feat->is_active ? '✓ Aktif' : '✗ Nonaktif' }}
                                    </button>
                                </form>
                            </td>
                            <td>
                                @if($feat->requires_license)
                                    {{-- Show key management for licensed features --}}
                                    <div style="display:flex;flex-direction:column;gap:.3rem;">
                                        @if($feat->feature_license_key_hash)
                                            <div style="display:flex;gap:.3rem;flex-wrap:wrap;">
                                                <button onclick="retrieveFLK({{ $feat->id }}, '{{ Hashids::encode($app->id) }}')"
                                                    class="btn btn-secondary btn-sm" style="font-size:.65rem;padding:.2rem .5rem;">
                                                    Lihat Kunci
                                                </button>
                                                <form method="POST" action="{{ route('master.apps.features.regenerate-key', [Hashids::encode($app->id), $feat->id]) }}"
                                                    data-confirm="Generate kunci baru? Semua aktivasi lama akan dicabut." data-confirm-type="danger" data-confirm-title="Regenerate Kunci" data-confirm-ok="Ya, Generate">
                                                    @csrf
                                                    <button type="submit" class="btn btn-warning btn-sm" style="font-size:.65rem;padding:.2rem .5rem;">
                                                        Regenerate
                                                    </button>
                                                </form>
                                            </div>
                                            <div id="flk-result-{{ $feat->id }}" style="display:none;"></div>
                                            {{-- Aktivasi yang benar-benar berjalan: status aktif DAN
                                                 masih di dalam masa aktifnya. Sebelumnya hitungan ini
                                                 memakai status saja, jadi instalasi yang masa aktifnya
                                                 sudah habis masih terhitung aktif di sini padahal
                                                 modulnya sudah terkunci di sisi client. --}}
                                            @if($liveNow > 0)
                                            <span style="font-size:.65rem;color:#166534;">{{ $liveNow }} instalasi aktif</span>
                                            @endif
                                            @if($lapsedNow > 0)
                                            <span style="font-size:.65rem;color:#b91c1c;">{{ $lapsedNow }} masa aktif habis</span>
                                            @endif
                                        @else
                                            <span style="font-size:.68rem;color:#94a3b8;font-style:italic;">Kunci belum dibuat</span>
                                        @endif
                                    </div>
                                @else
                                    {{-- Free feature: show license-to buttons --}}
                                    @if($licenseApps->isEmpty())
                                        <span style="font-size:.72rem;color:#94a3b8;">—</span>
                                    @else
                                        <div style="display:flex;gap:.3rem;flex-wrap:wrap;align-items:center;">
                                            @foreach($licenseApps as $la)
                                            @php
                                                $alreadyLicensed = $la->features()->where('feature_key', $feat->feature_key)->where('status','active')->exists();
                                                $licCompanyId = $la->licenseCompany?->id;
                                                $licHash = $licCompanyId ? Hashids::encode($licCompanyId) : null;
                                            @endphp
                                            @if(! $licHash)
                                                {{-- Orphan license_app — no company; skip --}}
                                                @continue
                                            @endif
                                            @if($alreadyLicensed)
                                                <span style="display:inline-flex;align-items:center;gap:.2rem;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:5px;padding:.12rem .4rem;font-size:.62rem;color:#166534;">
                                                    ✓ {{ $la->licenseCompany?->company?->name ?? 'Lic #'.$la->id }}
                                                </span>
                                            @else
                                                <form method="POST" action="{{ route('license.companies.features.add', $licHash) }}">
                                                    @csrf
                                                    <input type="hidden" name="license_app_id" value="{{ $la->id }}">
                                                    <input type="hidden" name="feature_key" value="{{ $feat->feature_key }}">
                                                    <button type="submit" style="display:inline-flex;align-items:center;gap:.2rem;background:#eff6ff;border:1px solid #bfdbfe;border-radius:5px;padding:.12rem .4rem;font-size:.62rem;color:#1e40af;cursor:pointer;">
                                                        + {{ $la->licenseCompany?->company?->name ?? 'Lic #'.$la->id }}
                                                    </button>
                                                </form>
                                            @endif
                                            @endforeach
                                        </div>
                                    @endif
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('master.apps.features.destroy', [Hashids::encode($app->id), $feat->id]) }}"
                                    data-confirm="Hapus feature ini? Semua lisensi yang menggunakan feature ini akan terpengaruh." data-confirm-type="danger" data-confirm-title="Hapus Feature" data-confirm-ok="Ya, Hapus">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:2rem;">Belum ada feature.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function retrieveFLK(featureId, appHash) {
    var btn = event.target;
    btn.disabled = true; btn.textContent = '...';
    fetch(window.location.origin + '/master/apps/' + appHash + '/features/' + featureId + '/retrieve-key', {
        credentials: 'same-origin',
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json',
                   'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
    })
    .then(r => r.json())
    .then(data => {
        btn.disabled = false; btn.textContent = 'Lihat Kunci';
        if (data.success) {
            var appLabel = data.app_name || 'aplikasi client';
            GModal.alert({
                type: 'info',
                title: 'Feature License Key (FLK)',
                message: '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:.75rem 1rem;margin:.5rem 0;">'
                    + '<div style="font-size:.68rem;color:#1e40af;font-weight:700;margin-bottom:.35rem;">Feature License Key:</div>'
                    + '<div style="font-family:monospace;font-size:.9rem;color:#1a3a6b;font-weight:800;letter-spacing:.06em;word-break:break-all;">' + data.key + '</div>'
                    + '</div>'
                    + '<p style="font-size:.75rem;color:#64748b;margin-top:.5rem;">Berikan kunci ini ke client untuk aktivasi fitur di <strong>' + appLabel + '</strong>.</p>',
                confirmText: 'Tutup',
            });
        } else {
            GToast.danger(data.message);
        }
    })
    .catch(() => { btn.disabled = false; btn.textContent = 'Lihat Kunci'; GToast.danger('Gagal menghubungi server.'); });
}
</script>
@endpush
