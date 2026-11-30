<x-eoffice::manajemen-praktikum.layout contentClass="mp-assessment-page mp-lms-page" :breadcrumbPraktikum="$praktikum ?? null" pageTitle="Kelola Modul">
    <style>
        .mp-box-body { gap:15px !important; }
        .mp-box-body > .sticky:first-child { margin-block-end:21px !important; }
        .proposal-action { font-size:13px !important; padding:10px 16px !important; }
        .proposal-note { min-block-size:40px; block-size:40px; max-block-size:180px; resize:vertical; overflow-y:auto; }
        .proposal-status { display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;border:1px solid currentColor;font-size:11px;font-weight:700; }
        .proposal-structure-status { display:inline-flex;align-items:center;padding:4px 10px;border-radius:999px;border:1px solid;font-size:11px;font-weight:700; }
        .proposal-review-status { display:inline-flex;padding:4px 9px;border-radius:999px;border:1px solid;font-size:11px;font-weight:700; }
        .proposal-item-status { display:inline-flex;padding:4px 8px;border-radius:999px;font-size:11px;font-weight:700; }
        .proposal-state-ready { color:#047857;background:#ECFDF5;border-color:#A7F3D0; }
        .proposal-state-running { color:#1D4ED8;background:#EFF6FF;border-color:#BFDBFE; }
        .proposal-state-neutral { color:#475569;background:#F8FAFC;border-color:#CBD5E1; }
        .proposal-state-preparing { color:#B45309;background:#FFFBEB;border-color:#FDE68A; }
        .proposal-item-removed { color:#DC2626;background:#FEF2F2; }
        .proposal-item-unchanged { color:#475569;background:#F1F5F9; }
        .proposal-submit-form { align-items:flex-start !important; }
        .proposal-submit-form > button { margin-block-start:22px; }
        .proposal-add-form input[name="urutan"], form[id^="item-form-"] input[name="urutan"] { min-inline-size:0;padding:8px;font-size:13px; }
        .proposal-add-form label { white-space:nowrap; }
        @media (width <= 768px) {
            .proposal-submit-form > button { margin-block-start:0; }
            .proposal-add-form { grid-template-columns: 1fr !important; }
            .proposal-submit-form { align-items: stretch !important; flex-direction: column !important; }
        }
    </style>
    @if(!$praktikum)
        <div class="mp-page-header">
            <div>
                <h1 class="mp-page-title">Kelola Modul Praktikum</h1>
                <p class="mp-page-sub">Belum ada praktikum aktif yang dapat dikelola.</p>
            </div>
        </div>
        <div class="mp-alert warning">Anda belum ditugaskan sebagai koordinator praktikum aktif.</div>
    @else
        <x-eoffice::manajemen-praktikum.koor-header :praktikum="$praktikum" />

        @php
            $statusMeta = match($praktikum->status_pelaksanaan ?? 'persiapan') {
                'siap_berjalan' => ['Siap Berjalan', 'proposal-state-ready'],
                'berjalan' => ['Berjalan', 'proposal-state-running'],
                'selesai' => ['Selesai', 'proposal-state-neutral'],
                default => ['Persiapan', 'proposal-state-preparing'],
            };
            $proposalMeta = $pengajuanAktif ? match($pengajuanAktif->status) {
                'diajukan' => ['Menunggu Persetujuan', 'proposal-state-running'],
                'perlu_revisi' => ['Perlu Revisi', 'proposal-state-preparing'],
                default => ['Draft', 'proposal-state-neutral'],
            } : null;
            $editable = $pengajuanAktif?->dapatDiedit() && !$praktikum->started_at;
        @endphp

        @if($errors->any())
            <div class="mp-alert error" style="margin-block-end:14px;">{{ $errors->first() }}</div>
        @endif

        <div class="mp-card" style="margin-block-end:14px;">
            <div style="padding:18px 20px;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;">
                <div>
                    <div style="display:flex;align-items:center;gap:9px;margin-block-end:5px;">
                        <span class="mp-card-title">Status Struktur Modul</span>
                        <span class="proposal-structure-status {{ $statusMeta[1] }}">{{ $statusMeta[0] }}</span>
                    </div>
                    <div style="font-size:12px;color:#666D80;line-height:1.6;">
                        @if($praktikum->started_at)
                            Struktur dikunci sejak absensi pertama pada {{ $praktikum->started_at->locale('id')->translatedFormat('d M Y, H:i') }}.
                        @elseif($moduls->total() > 0)
                            {{ $moduls->total() }} modul aktif siap digunakan. Revisi masih dapat diajukan sebelum absensi pertama.
                        @else
                            Susunan modul harus disetujui dosen sebelum digunakan untuk pembagian asisten dan penjadwalan.
                        @endif
                    </div>
                </div>

                @if(!$praktikum->started_at && !$pengajuanAktif)
                    <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.create') }}">
                        @csrf
                        @if($moduls->total() === 0)
                        <label for="module-source-year">Sumber tahun ajaran</label>
                        <select class="mp-input" id="module-source-year" name="source_praktikum_id">
                            <option value="">Gunakan sumber terakhir yang tersedia</option>
                            @foreach(app(\Modules\EOffice\Services\PengajuanModulService::class)->sumberTerdahulu($praktikum)->get() as $sourceOption)
                            <option value="{{ $sourceOption->id }}">{{ $sourceOption->nama }} · {{ $sourceOption->semester }} {{ $sourceOption->tahun_ajaran }}</option>
                            @endforeach
                        </select>
                        @endif
                        <button type="submit" class="mp-btn primary proposal-action" style="display:inline-flex;align-items:center;gap:6px;background:#0B266E;color:#FFFFFF;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14"/></svg>
                            {{ $moduls->total() > 0 ? 'Ajukan Revisi Modul' : 'Susun Modul' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if($praktikum)
        @php
            $moduleSources = app(\Modules\EOffice\Services\PengajuanModulService::class)->sumberTerdahulu($praktikum)->get();
        @endphp
        <section class="mp-card" style="padding:16px;margin-block-end:16px"><h2 class="mp-card-title">Modul Tahun Ajaran Terdahulu</h2>
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-start:8px">
                @forelse($moduleSources as $moduleSource)
                <a class="mp-btn secondary sm" href="{{ route('eoffice.manprak.module-history.show', [$praktikum, $moduleSource]) }}">{{ $moduleSource->nama }} · {{ $moduleSource->semester }} {{ $moduleSource->tahun_ajaran }}</a>
                @empty<p style="font-size:12px;color:#666D80;line-height:1.6;">Belum ada sumber terdahulu untuk mata kuliah ini.</p>@endforelse
            </div>
        </section>
        @endif
        @if($pengajuanAktif)
            @if(!empty($hambatanPengajuan))
                <div class="mp-flash mp-flash-error" role="alert" style="border-radius:12px;align-items:flex-start;font-size:13px;line-height:1.6;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" style="flex-shrink:0;margin-block-start:2px;"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
                    <div>
                        <strong style="display:block;margin-block-end:4px;">Persetujuan modul belum dapat diproses</strong>
                        @foreach($hambatanPengajuan as $pesan)<div>{{ $pesan }}</div>@endforeach
                        <div style="margin-block-start:4px;">Status tetap Menunggu Persetujuan. Modul aktif dan penugasan asisten belum berubah.</div>
                    </div>
                </div>
            @endif
            <script src="{{ asset('js/practicum-module-draft.js') }}?v={{ filemtime(public_path('js/practicum-module-draft.js')) }}"></script>
            <div class="mp-card" style="margin-block-end:14px;" x-data="moduleDraftEditor()" @submit.capture="submit($event)">
                <div class="mp-card-header" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
                    <div>
                        <div style="display:flex;align-items:center;gap:9px;">
                            <span class="mp-card-title">Pengajuan Modul Versi {{ $pengajuanAktif->versi }}</span>
                            <span class="proposal-review-status {{ $proposalMeta[1] }}">{{ $proposalMeta[0] }}</span>
                        </div>
                        <div style="font-size:13px;color:#666D80;margin-block-start:4px;">
                            @if($pengajuanAktif->praktikumSumber)
                                Dasar: {{ $pengajuanAktif->praktikumSumber->nama }} · {{ $pengajuanAktif->praktikumSumber->semester }} {{ $pengajuanAktif->praktikumSumber->tahun_ajaran }}
                            @else
                                Pengajuan pertama, dibuat tanpa modul periode sebelumnya.
                            @endif
                        </div>
                    </div>
                    @if(!$praktikum->started_at)
                        @if($pengajuanAktif->status === 'diajukan')
                            <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.cancel', $pengajuanAktif) }}" onsubmit="return confirm('Tarik pengajuan dari dosen?')">
                                @csrf
                                <button type="submit" class="mp-btn proposal-action" style="color:#DF1C41;background:#FFF1F2;border:1px solid #FECDD3;">Tarik Pengajuan</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.cancel', $pengajuanAktif) }}" onsubmit="return confirm('Batalkan draft ini?')">
                                @csrf
                                <button type="submit" class="mp-btn proposal-action" style="color:#DF1C41;background:#FFF1F2;border:1px solid #FECDD3;">Batalkan Draft</button>
                            </form>
                        @endif
                    @endif
                </div>

                @if($pengajuanAktif->status === 'perlu_revisi' && $pengajuanAktif->catatan_reviewer)
                    <div style="margin:15px 20px;padding:12px 14px;border:1px solid #DFE1E7;border-radius:9px;background:#F9FAFB;font-size:13px;color:#475569;overflow-wrap:anywhere;">
                        <strong>Catatan dosen:</strong>
                        {{ $pengajuanAktif->catatan_reviewer }}
                    </div>
                @endif

                <div class="overflow-x-auto">
                    <table class="mp-table">
                        <thead><tr style="background:#F9FAFB;"><th class="mp-th" style="inline-size:90px;">STATUS</th><th class="mp-th">SEBELUM</th><th class="mp-th">SESUDAH</th>@if($editable)<th class="mp-th" style="inline-size:120px;text-align:end;">AKSI</th>@endif</tr></thead>
                        <tbody>
                            @forelse($pengajuanAktif->items as $item)
                                @php
                                    $aksiMeta = match($item->aksi) {
                                        'tambah' => ['Ditambahkan', 'proposal-state-ready'],
                                        'ubah' => ['Diubah', 'proposal-state-running'],
                                        'hapus' => ['Dihapus', 'proposal-item-removed'],
                                        default => ['Tetap', 'proposal-item-unchanged'],
                                    };
                                @endphp
                                <tr class="mp-tr">
                                    <td style="padding:14px 16px;vertical-align:top;"><span class="proposal-item-status {{ $aksiMeta[1] }}">{{ $aksiMeta[0] }}</span></td>
                                    <td style="padding:14px 16px;vertical-align:top;">
                                        @if($item->nama_lama)<div style="font-size:13px;font-weight:600;color:#353849;">{{ $item->urutan_lama }}. {{ $item->nama_lama }}</div>@else<span style="font-size:12px;color:#A4ABB8;">Tidak ada</span>@endif
                                    </td>
                                    <td style="padding:14px 16px;vertical-align:top;">
                                        @if($editable && $item->aksi !== 'hapus')
                                            <form id="item-form-{{ $item->id }}" data-draft-autosave method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.item.update', $item) }}" @input="mark($el)" @change="mark($el)" style="display:grid;grid-template-columns:64px minmax(220px,1fr);gap:8px;">
                                                @csrf @method('PUT')
                                                <input class="mp-input" type="number" name="urutan" min="1" value="{{ $item->urutan_baru }}" required aria-label="Urutan modul">
                                                <input class="mp-input" type="text" name="nama" maxlength="255" value="{{ $item->nama_baru }}" required aria-label="Nama modul">
                                                <span data-save-status role="status" aria-live="polite" style="grid-column:1 / -1;font-size:12px;color:#666D80;">Tersimpan</span>
                                            </form>
                                        @elseif($item->aksi === 'hapus')
                                            <span style="font-size:12px;color:#DC2626;">Tidak digunakan pada periode ini</span>
                                        @else
                                            <div style="font-size:13px;font-weight:600;color:#0D0D12;">{{ $item->urutan_baru }}. {{ $item->nama_baru }}</div>
                                        @endif
                                    </td>
                                    @if($editable)
                                        <td style="padding:14px 16px;vertical-align:top;text-align:end;">
                                            @if($item->aksi === 'hapus')
                                                <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.item.restore', $item) }}">@csrf<button type="submit" class="mp-btn secondary" style="padding:8px 11px;font-size:12px;">Pulihkan</button></form>
                                            @else
                                                <form id="delete-item-form-{{ $item->id }}" method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.item.destroy', $item) }}" onsubmit="return confirm('Hapus modul ini dari rancangan?')">
                                                    @csrf @method('DELETE')
                                                </form>
                                                <div style="display:flex;justify-content:flex-end;gap:6px;">
                                                    <x-eoffice::manajemen-praktikum.ui.action-menu>
                                                    <button form="delete-item-form-{{ $item->id }}" type="submit" class="mp-btn destructive" style="color:#DF1C41;" aria-label="Hapus Modul" title="Hapus Modul"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /><span>Hapus Modul</span></button>
                                                    </x-eoffice::manajemen-praktikum.ui.action-menu>
                                                </div>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="4" style="padding:34px;text-align:center;font-size:13px;color:#666D80;">Draft masih kosong. Tambahkan modul pertama di bawah.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($editable)
                    <div style="padding:18px 20px;border-block-start:1px solid #DFE1E7;background:#FBFCFD;">
                        <div style="font-size:13px;font-weight:700;color:#0D0D12;margin-block-end:10px;">Tambah Modul</div>
                        <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.item.store', $pengajuanAktif) }}" class="proposal-add-form" style="display:grid;grid-template-columns:64px minmax(240px,1fr) auto;gap:10px;align-items:end;">@csrf
                            <div><label style="display:block;font-size:11px;font-weight:700;color:#353849;margin-block-end:6px;">URUTAN <span style="color:#DF1C41;">*</span></label><input class="mp-input" type="number" min="1" name="urutan" value="{{ max(1, (int) $pengajuanAktif->items->where('aksi', '!=', 'hapus')->max('urutan_baru') + 1) }}" required></div>
                            <div><label style="display:block;font-size:11px;font-weight:700;color:#353849;margin-block-end:6px;">NAMA MODUL <span style="color:#DF1C41;">*</span></label><input class="mp-input" type="text" maxlength="255" name="nama" placeholder="Masukkan nama modul" required></div>
                            <button type="submit" class="mp-btn primary proposal-action" style="block-size:40px;background:#0B266E;color:#FFFFFF;">Tambah Modul</button>
                        </form>
                        <form method="POST" action="{{ route('eoffice.manprak.koor.pengajuan-modul.submit', $pengajuanAktif) }}" class="proposal-submit-form" style="margin-block-start:18px;padding-block-start:18px;border-block-start:1px solid #DFE1E7;display:flex;align-items:end;gap:12px;">@csrf
                            <div style="flex:1;"><label style="display:block;font-size:11px;font-weight:700;color:#353849;margin-block-end:6px;">CATATAN UNTUK DOSEN <span style="font-weight:500;color:#808897;">(Maks. 500 karakter, opsional)</span></label><textarea class="mp-input proposal-note" name="catatan" rows="1" maxlength="500" placeholder="Jelaskan alasan perubahan jika diperlukan"></textarea></div>
                            <button type="submit" class="mp-btn primary proposal-action" style="block-size:40px;background:#0B266E;color:#FFFFFF;" onclick="return confirm('Kirim susunan modul ini kepada dosen?')">Ajukan ke Dosen</button>
                        </form>
                    </div>
                @else
                    <div style="padding:14px 20px;border-block-start:1px solid #DFE1E7;background:#F8FAFC;font-size:12px;color:#475569;">Draft dikunci selama menunggu keputusan dosen.</div>
                @endif
            </div>
        @endif

        <div class="mp-card" style="margin-block-end:14px;">
            <div class="mp-card-header" style="display:flex;align-items:center;justify-content:space-between;">
                <div><span class="mp-card-title">Daftar Modul</span><div style="font-size:13px;color:#666D80;margin-block-start:3px;">Hanya modul yang telah disetujui dosen.</div></div>
                @if($moduls->total() > 0)<a href="{{ route('eoffice.manprak.koor.bagi-modul.index') }}" class="mp-btn primary md" style="text-decoration:none;font-size:13px;">Atur Asisten Modul</a>@endif
            </div>
            <div class="overflow-x-auto"><table class="mp-table">
                <thead><tr style="background:#F9FAFB;"><th class="mp-th" style="inline-size:80px;text-align:center;">NO</th><th class="mp-th">NAMA MODUL</th><th class="mp-th">ASISTEN</th><th class="mp-th">KONTEN</th></tr></thead>
                <tbody>
                    @forelse($moduls as $modul)
                        <tr class="mp-tr"><td style="padding:14px 16px;text-align:center;font-size:12px;font-weight:700;color:#666D80;">{{ $modul->urutan }}</td><td style="padding:14px 16px;font-size:13px;font-weight:600;color:#0D0D12;">{{ $modul->nama }}</td><td style="padding:14px 16px;font-size:12px;color:#666D80;">@if($asistenNames = $modul->modulAsprak->pluck('asprak.user.name')->filter()->join(', ')){{ $asistenNames }}@else<span style="color:#DF1C41;">Belum ditentukan</span>@endif</td><td style="padding:14px 16px;font-size:12px;color:#666D80;">{{ $modul->materi->count() }} materi · {{ $modul->tugas->count() }} tugas</td></tr>
                    @empty
                        <tr><td colspan="4" style="padding:42px;text-align:center;"><x-eoffice::manajemen-praktikum.ui.empty-icon name="book" /><div style="font-size:13px;font-weight:600;color:#353849;">Belum ada modul aktif</div><div style="font-size:12px;color:#808897;margin-block-start:4px;">Susun dan ajukan modul untuk mendapatkan persetujuan dosen.</div></td></tr>
                    @endforelse
                </tbody>
            </table></div>
            @if(isset($moduls) && $moduls instanceof \Illuminate\Pagination\LengthAwarePaginator)
                <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$moduls" :options="[5, 10, 20]" />
            @endif
        </div>

        <x-eoffice::manajemen-praktikum.ui.module-history :riwayatPengajuan="$riwayatPengajuan" title="Riwayat Pengajuan Modul" :collapsible="true" />
        <x-eoffice::manajemen-praktikum.ui.module-components :praktikum="$praktikum" />
    @endif
    <x-eoffice::manajemen-praktikum.ui.tugas-akhir-card :praktikum="$praktikum ?? null" role="koor" section="modul" :edit="true" />
</x-eoffice::manajemen-praktikum.layout>
