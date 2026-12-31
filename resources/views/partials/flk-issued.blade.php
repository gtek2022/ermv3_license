{{-- Shown once right after a menu is locked: the FLK the admin hands to the customer who bought that menu. --}}
<div id="flkIssued" style="position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:3000;display:flex;align-items:center;justify-content:center;padding:1rem;">
    <div style="background:var(--card-bg,#fff);color:inherit;border-radius:12px;max-width:560px;width:100%;box-shadow:0 20px 50px rgba(0,0,0,.3);overflow:hidden;">
        <div style="padding:1rem 1.25rem;border-bottom:1px solid rgba(0,0,0,.08);display:flex;justify-content:space-between;align-items:center;">
            <strong>🔒 Menu dikunci · FLK terbit</strong>
            <button type="button" onclick="document.getElementById('flkIssued').remove()" style="background:none;border:0;font-size:1.25rem;cursor:pointer;line-height:1;">&times;</button>
        </div>
        <div style="padding:1rem 1.25rem;font-size:.85rem;">
            <table style="width:100%;border-collapse:collapse;margin-bottom:.75rem;">
                <tr><td style="padding:.2rem 0;color:#64748b;width:30%;">Menu</td><td><strong>{{ $flk['menu'] }}</strong>@if(($flk['menus'] ?? $flk['menu']) !== $flk['menu'])<br><small style="color:#64748b;">{{ $flk['menus'] }}</small>@endif</td></tr>
                <tr><td style="padding:.2rem 0;color:#64748b;">Aplikasi</td><td>{{ $flk['app'] }}</td></tr>
                @if(! empty($flk['customer']))
                    <tr><td style="padding:.2rem 0;color:#64748b;">Customer</td><td>{{ $flk['customer'] }} <span class="badge badge-success" style="font-size:.65rem;">✓ FLK aktif di lisensi ini</span></td></tr>
                @endif
                <tr><td style="padding:.2rem 0;color:#64748b;">Masa berlaku</td><td>{{ $flk['term'] }}</td></tr>
            </table>
            @if(! empty($flk['key']))
                <label style="font-size:.75rem;color:#64748b;">Feature License Key (FLK)</label>
                <div style="display:flex;gap:.4rem;margin:.25rem 0 .75rem;">
                    <input id="flkIssuedKey" type="text" readonly value="{{ $flk['key'] }}" class="form-control" style="font-family:monospace;flex:1;" onclick="this.select()">
                    <button type="button" class="btn btn-primary btn-sm" onclick="navigator.clipboard.writeText(document.getElementById('flkIssuedKey').value).then(()=>{this.textContent='Tersalin ✓'})">Salin</button>
                </div>
            @else
                <div class="alert alert-warning" style="margin-bottom:.75rem;">FLK belum tersedia untuk fitur ini. Buat ulang FLK dari halaman Routes.</div>
            @endif
            <div style="background:rgba(59,130,246,.08);border-radius:8px;padding:.6rem .8rem;font-size:.78rem;">
                <strong>Cara pakai di client:</strong>
                <ol style="margin:.3rem 0 0 1rem;padding:0;">
                    <li>Menu ini terkunci setelah heartbeat berikutnya. Di sidebar muncul ikon 🔒.</li>
                    <li>Berikan FLK di atas hanya ke customer yang sudah membeli menu ini.</li>
                    <li>Customer klik menu yang terkunci, tempel FLK di modal "Input License", lalu menu terbuka.</li>
                </ol>
            </div>
        </div>
        <div style="padding:.75rem 1.25rem;border-top:1px solid rgba(0,0,0,.08);text-align:right;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('flkIssued').remove()">Tutup</button>
        </div>
    </div>
</div>
