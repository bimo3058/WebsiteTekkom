<x-eoffice::manajemen-praktikum.layout :breadcrumbPraktikum="$praktikum ?? null" contentClass="mp-period-management-page" pageTitle="Periode Pendaftaran Asprak">

{{-- Page Header --}}
<div class="mp-page-header">
    <div>
        <div style="display:flex;align-items:center;gap:8px;margin-block-end:4px;">
            <h1 class="mp-page-title">Periode Pendaftaran Asisten Praktikum</h1>
            <span class="mp-badge success sm"><span class="dot"></span>Koordinator</span>
        </div>
        <p class="mp-page-sub">Buka / tutup periode pendaftaran Asisten Praktikum untuk praktikum yang Anda koordinir · {{ now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }}</p>
    </div>
</div>

@if(session('success'))
<div class="mp-alert success shrink-0" style="margin-block-end:16px;">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="mp-alert error shrink-0" style="margin-block-end:16px;">{{ session('error') }}</div>
@endif

{{-- ── PILIH PRAKTIKUM ──────────────────────────────────────────────────────── --}}
<div class="sec-head">
    <span class="sec-bar"></span>
    <span class="sec-title">Pilih Praktikum</span>
    <span class="sec-rule"></span>
</div>

<div class="mp-card shrink-0">
    <div class="mp-card-header">
        <span class="mp-card-title">Praktikum yang Anda Koordinir</span>
    </div>
    <div style="padding:24px;">
        @if($praktikumList->isEmpty())
        <div class="mp-alert warning">
            Anda belum di-assign sebagai koordinator pada praktikum aktif manapun.
            Hubungi Dosen pengampu untuk melakukan penugasan.
        </div>
        @else
        <form method="GET" action="{{ route('eoffice.manprak.koordinator.periode-pendaftaran.index') }}" id="form-praktikum">
            <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:4px;">
                Pilih Praktikum <span style="color:#DF1C41;">*</span>
            </label>
            @php
                $praktikumOptions = [];
                if(isset($praktikumList)) {
                    foreach($praktikumList as $p) {
                        $label = $p->nama;
                        $label .= " · {$p->semester} {$p->tahun_ajaran}";
                        $praktikumOptions[] = ['value' => (string)$p->id, 'label' => $label];
                    }
                }
            @endphp
            <x-eoffice::manajemen-praktikum.ui.select 
                name="praktikum_id"
                :options="$praktikumOptions"
                :selected="(string)request('praktikum_id', (isset($praktikum) ? $praktikum?->id : (isset($praktikumId) ? $praktikumId : '')))"
                placeholder="Pilih Praktikum..."
                onChange="$event.target.form.submit()"
                minWidth="240px"
            />
        </form>

        @if($praktikumDipilih)
        <div class="mp-period-practicum-summary" style="display:flex;align-items:center;gap:12px;margin-block-start:16px;padding:12px 16px;border-radius:10px;background:#ECFDF3;">
            <div style="flex:1;font-size:13px;font-weight:600;color:#0D0D12;">{{ $praktikumDipilih->nama }}</div>
            @if($praktikumDipilih->matkul)
            <span style="font-size:11px;color:#666D80;">{{ $praktikumDipilih->matkul->kode }} · Sem {{ $praktikumDipilih->semester }}</span>
            @endif
            @if($praktikumDipilih->dosen)
            <span style="font-size:11px;color:#666D80;">Dosen: {{ $praktikumDipilih->dosen->name }}</span>
            @endif
        </div>
        @endif
        @endif
    </div>
</div>

@if($praktikumDipilih)

@if($praktikumDipilih->is_active)
{{-- ── BUKA PERIODE BARU ────────────────────────────────────────────────────── --}}
<div class="sec-head" style="margin-block-start:24px;">
    <span class="sec-bar"></span>
    <span class="sec-title">Buka Periode Pendaftaran Asisten Praktikum</span>
    <span class="sec-rule"></span>
</div>

<div class="mp-card shrink-0">
    <div class="mp-card-header">
        <span class="mp-card-title">Form Pembukaan Periode</span>
    </div>
    <div style="padding:24px;">
        @php
            $periodeAktif = $periodeList->firstWhere('is_aktif', true);
        @endphp

        @if($periodeAktif && $periodeAktif->isSedangBuka())
        <div class="mp-alert warning" style="margin-block-end:16px;">
            <div style="font-size:13px;font-weight:600;color:#7C5309;">Periode Asisten Praktikum Sedang Dibuka</div>
            <div style="font-size:12px;color:#956321;margin-block-start:4px;">
                <strong>{{ $periodeAktif->nama }}</strong>
                @if($periodeAktif->ditutup_pada)
                · Ditutup otomatis: {{ $periodeAktif->ditutup_pada->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}
                @else
                · Tanpa batas waktu
                @endif
            </div>
            <form method="POST" action="{{ route('eoffice.manprak.koordinator.periode-pendaftaran.tutup', $periodeAktif->id) }}"
                  style="margin-block-start:12px;" onsubmit="return confirm('Tutup periode pendaftaran asisten praktikum sekarang?')">
                @csrf
                <button type="submit" class="mp-btn error sm"><x-eoffice::manajemen-praktikum.ui.icon name="lock" /> Tutup Periode Sekarang</button>
            </form>
        </div>
        @endif

        @if($periodeList->isNotEmpty())
            <a class="mp-btn secondary md" href="{{ route('eoffice.manprak.koor.pendaftaran-asprak.index', ['praktikum_id' => $praktikumDipilih->id]) }}">Lihat / Edit Pendaftaran Terkini</a>
        @else
        <form method="POST" action="{{ route('eoffice.manprak.koordinator.periode-pendaftaran.store') }}">
            @csrf
            <input type="hidden" name="praktikum_id" value="{{ $praktikumDipilih->id }}">

            <div class="mp-period-form-grid" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;margin-block-end:16px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:4px;">
                        Nama Periode <span style="color:#666D80;font-weight:400;">(opsional)</span>
                    </label>
                    <input type="text" name="nama" class="mp-input w-full"
                           placeholder="cth. Pendaftaran Asisten Praktikum Gasal 2025/2026"
                           value="{{ old('nama') }}">
                </div>
                <div style="display:flex;align-items:flex-end;">
                    <div class="mp-inline-note">
                        <x-eoffice::manajemen-praktikum.ui.icon name="info" /><span>Hanya mahasiswa yang terlihat di menu Pendaftaran Asisten Praktikum ketika periode ini aktif.
                        Membuka periode baru akan otomatis menutup periode aktif sebelumnya.</span>
                    </div>
                </div>
            </div>

            <div class="mp-period-form-grid" style="display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;margin-block-end:20px;">
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:4px;">
                        Dibuka Pada
                    </label>
                    <input type="datetime-local" name="dibuka_pada" class="mp-input w-full"
                           value="{{ old('dibuka_pada', now()->format('Y-m-d\TH:i')) }}">
                    <p style="font-size:11px;color:#666D80;margin-block-start:4px;">Kosongkan untuk langsung dibuka saat ini.</p>
                </div>
                <div>
                    <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:4px;">
                        Ditutup Pada <span style="color:#DF1C41;">*</span>
                    </label>
                    <input type="datetime-local" name="ditutup_pada" class="mp-input w-full"
                           value="{{ old('ditutup_pada') }}" required>
                    <p style="font-size:11px;color:#666D80;margin-block-start:4px;">Wajib diisi sebagai batas waktu penutupan pendaftaran.</p>
                </div>
            </div>

            <button type="submit" class="mp-btn primary md">
                <x-eoffice::manajemen-praktikum.ui.icon name="announcement" /> Buka Periode Pendaftaran Asisten Praktikum
            </button>
        </form>
        @endif
    </div>
</div>
@endif

{{-- ── RIWAYAT PERIODE ─────────────────────────────────────────────────────── --}}
@if($periodeList->isNotEmpty())
<div class="sec-head" style="margin-block-start:24px;">
    <span class="sec-bar"></span>
    <span class="sec-title">Riwayat Periode Pendaftaran Asisten Praktikum</span>
    <span class="sec-rule"></span>
</div>

<div class="mp-card shrink-0">
    <div class="mp-card-header">
        <span class="mp-card-title">Semua Periode — {{ $praktikumDipilih->nama }}</span>
        <span class="mp-badge neutral sm">{{ $periodeList->count() }} periode</span>
    </div>
    <div class="mp-table-wrap">
        <table class="mp-table">
            <thead>
                <tr>
                    <th>Nama Periode</th>
                    <th>Dibuka</th>
                    <th>Ditutup</th>
                    <th>Dibuka Oleh</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($periodeList as $p)
                <tr>
                    <td style="font-weight:600;">{{ $p->nama }}</td>
                    <td style="font-size:12px;">
                        {{ $p->dibuka_pada?->locale('id')->isoFormat('D MMM YYYY, HH:mm') ?? '—' }}
                    </td>
                    <td style="font-size:12px;">
                        {{ $p->ditutup_pada?->locale('id')->isoFormat('D MMM YYYY, HH:mm') ?? 'Tanpa batas' }}
                    </td>
                    <td style="font-size:12px;">{{ $p->dibukaOleh?->name ?? '—' }}</td>
                    <td>
                        @if($p->isSedangBuka())
                            <span class="mp-badge success sm"><span class="dot"></span>Sedang Buka</span>
                        @elseif($p->is_aktif)
                            <span class="mp-badge warning sm"><span class="dot"></span>Aktif (Belum Buka)</span>
                        @else
                            <span class="mp-badge neutral sm">Ditutup</span>
                        @endif
                    </td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            @if($praktikumDipilih->is_active)
                                <x-eoffice::manajemen-praktikum.ui.action-menu>
                                @if($p->is_aktif)
                                <form method="POST" action="{{ route('eoffice.manprak.koordinator.periode-pendaftaran.tutup', $p->id) }}"
                                      onsubmit="return confirm('Tutup periode ini?')">
                                    @csrf
                                    <button type="submit" class="mp-btn error xs">Tutup</button>
                                </form>
                                @endif
                                @if(!app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationWindowEditor::class)->hasApplicants($p))
                                <form method="POST" action="{{ route('eoffice.manprak.koordinator.periode-pendaftaran.destroy', $p->id) }}"
                                      onsubmit="return confirm('Hapus periode ini?')">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="mp-delete-button mp-btn neutral xs" aria-label="Hapus" title="Hapus"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /></button>
                                </form>
                                @endif
                                </x-eoffice::manajemen-praktikum.ui.action-menu>
                            @else
                                <span class="mp-badge neutral sm">Read-only</span>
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

{{-- ── RIWAYAT PENGUMUMAN ───────────────────────────────────────────────────── --}}
@if($riwayatPengumuman->isNotEmpty())
<div class="sec-head" style="margin-block-start:24px;">
    <span class="sec-bar"></span>
    <span class="sec-title">Riwayat Pengumuman Sistem</span>
    <span class="sec-rule"></span>
</div>

<div class="mp-card shrink-0">
    <div class="mp-card-header">
        <span class="mp-card-title">Log Pengumuman Otomatis</span>
        <span class="mp-badge neutral sm">{{ $riwayatPengumuman->count() }} entri</span>
    </div>
    <div class="mp-table-wrap">
        <table class="mp-table">
            <thead>
                <tr>
                    <th>Judul</th>
                    <th>Tipe</th>
                    <th>Waktu</th>
                    <th>Visibilitas</th>
                </tr>
            </thead>
            <tbody>
                @foreach($riwayatPengumuman as $pg)
                <tr>
                    <td style="font-size:13px;">{{ $pg->judul }}</td>
                    <td>
                        @if($pg->tipe_sistem === 'buka')
                            <span class="mp-badge success sm">Buka</span>
                        @elseif($pg->tipe_sistem === 'tutup')
                            <span class="mp-badge error sm">Tutup</span>
                        @else
                            <span class="mp-badge neutral sm">{{ $pg->tipe_sistem }}</span>
                        @endif
                    </td>
                    <td style="font-size:12px;">{{ $pg->created_at->locale('id')->isoFormat('D MMM YYYY, HH:mm') }}</td>
                    <td>
                        @if($pg->trashed())
                            <span class="mp-badge neutral sm">Disembunyikan</span>
                        @else
                            <span class="mp-badge success sm">Tampil</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@endif {{-- end if praktikumDipilih --}}

</x-eoffice::manajemen-praktikum.layout>
