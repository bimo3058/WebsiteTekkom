<x-eoffice::manajemen-praktikum.layout :breadcrumbPraktikum="$praktikum ?? null" contentClass="mp-admin-dashboard-page" pageTitle="Dashboard">
@php
    /** @var \Illuminate\Database\Eloquent\Collection|\Modules\EOffice\Models\Praktikum[] $praktikums */
    /** @var \Illuminate\Database\Eloquent\Collection|\Modules\EOffice\Models\Pengumuman[] $pengumumanTerbaru */
    /** @var \Illuminate\Support\Collection|array $dosenTerbaru */
    /** @var \Illuminate\Support\Collection|array $matkulTerbaru */
    $name      = auth()->user()->name;
    $firstName = explode(' ', $name)[0];
    $semesterLabel = $semesterLabel ?? 'Semester Genap 2025/2026';
@endphp

<x-slot name="header">
<div style="display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap;">
    <div>
        <div style="display:flex; align-items:center; gap:8px; margin-block-end:3px;">
            <h1 style="font-size:22px; font-weight:700; color:var(--c-fg); letter-spacing:-0.02em; line-height:1.2;">Dashboard</h1>
            <span style="font-size:10px; font-weight:600; color:var(--c-primary); background:var(--c-primary-subtle); border:1px solid var(--c-primary-border); padding:2px 8px; border-radius:9999px; letter-spacing:0.03em;">{{ auth()->user()->hasRole('superadmin') ? 'Superadmin' : (auth()->user()->hasRole('admin_praktikum') ? 'Admin Praktikum' : 'Admin E-Office') }}</span>
        </div>
        <p style="font-size:12px; color:var(--c-fg-muted);">
            Selamat datang, <span style="color:var(--c-fg); font-weight:600;">{{ $firstName }}</span>
            <span style="margin-inline-start:4px; color:var(--c-fg-placeholder);">·</span>
            <span style="margin-inline-start:4px; color:var(--c-fg-muted);">{{ now()->locale('id')->isoFormat('dddd, D MMMM YYYY') }} · {{ $semesterLabel }}</span>
        </p>
    </div>
</div>
</x-slot>
{{-- ═══════════════════════════════════════════════
     STAT CARDS
═══════════════════════════════════════════════ --}}
<div class="mp-stats-grid cols-3" style="flex-shrink:0;">

    {{-- Praktikum Aktif --}}
    <div class="mp-stat" style="border:1px solid var(--c-border); border-radius:14px; box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <div style="display:flex; align-items:center; gap:12px; margin-block-end:12px;">
            <div class="mp-stat-icon green">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 19.5A2.5 2.5 0 016.5 17H20M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/>
                </svg>
            </div>
            <div class="mp-stat-label" style="font-size:14px; color:var(--c-fg);">Praktikum Aktif</div>
        </div>
        <div class="mp-stat-value" style="font-size:32px;">{{ $totalPraktikumAktif ?? 0 }}</div>
        <div class="mp-stat-sub" style="font-size:13px;">Saat Ini</div>
    </div>

    {{-- Total Dosen --}}
    <div class="mp-stat" style="border:1px solid var(--c-border); border-radius:14px; box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <div style="display:flex; align-items:center; gap:12px; margin-block-end:12px;">
            <div class="mp-stat-icon sky">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/>
                </svg>
            </div>
            <div class="mp-stat-label" style="font-size:14px; color:var(--c-fg);">Total Dosen</div>
        </div>
        <div class="mp-stat-value" style="font-size:32px;">{{ $totalDosen ?? 0 }}</div>
        <div class="mp-stat-sub" style="font-size:13px;">Terdaftar di Sistem</div>
    </div>

    {{-- Koordinator CERC --}}
    <div class="mp-stat mp-cerc-coordinator-card" style="border:1px solid var(--c-border); border-radius:14px; box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <div class="mp-cerc-coordinator-heading" style="display:flex;align-items:center;gap:12px;margin-block-end:12px;">
            <div class="mp-stat-icon sky"><x-eoffice::manajemen-praktikum.ui.icon name="person" size="20" /></div>
            <h2 class="mp-stat-label" style="font-size:14px;color:var(--c-fg);margin:0;">Koordinator CERC</h2>
        </div>
        @if($cercCoordinator)
            <div class="mp-cerc-coordinator-person">
                <div class="mp-av sky mp-cerc-coordinator-avatar">
                    @if($cercCoordinator->avatar_url)
                        <img src="{{ $cercCoordinator->avatar_url }}" alt="" style="inline-size:100%;block-size:100%;object-fit:cover;">
                    @else
                        {{ strtoupper(collect(explode(' ',$cercCoordinator->name))->filter()->take(2)->map(fn($part)=>mb_substr($part,0,1))->implode('')) }}
                    @endif
                </div>
                <div class="mp-cerc-coordinator-details">
                    <div class="mp-cerc-coordinator-name">{{ $cercCoordinator->name }}</div>
                    <div class="mp-cerc-coordinator-meta">{{ $cercCoordinator->email }}</div>
                    <div class="mp-cerc-coordinator-meta">{{ $cercCoordinator->student?->student_number ?? '-' }}</div>
                </div>
            </div>
        @else
            <span class="mp-badge error">Belum ditunjuk</span>
        @endif
    </div>

</div>

{{-- ═══════════════════════════════════════════════
     MIDDLE ROW: Daftar Praktikum & Pendaftaran
═══════════════════════════════════════════════ --}}
<div class="mp-content-grid">

    {{-- Panel Daftar Praktikum --}}
    <div id="dashboard-daftar-praktikum" style="background:#fff; border:1px solid var(--c-border); border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.04);">
        <div class="mp-dashboard-panel-heading" style="display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-block-end:1px solid var(--c-border);">
            <div style="font-size:15px; font-weight:700; color:var(--c-fg);">Daftar Praktikum</div>
            <a href="{{ route('eoffice.manprak.admin.praktikum.index') }}"
               style="font-size:12px; font-weight:600; color:var(--c-primary); text-decoration:none;">Lihat Semua &rarr;</a>
        </div>
        <div class="mp-dashboard-practicum-columns" style="display:grid; grid-template-columns:1fr 100px; padding:12px 20px; border-block-end:1px solid var(--c-border); background:#FAFAFA;">
            <div style="font-size:12px; font-weight:600; color:var(--c-fg-sec);">Nama Praktikum</div>
            <div style="font-size:12px; font-weight:600; color:var(--c-fg-sec); text-align:end;">Status</div>
        </div>
        @forelse($praktikums ?? [] as $p)
        <div class="mp-dashboard-practicum-row" style="display:grid; grid-template-columns:1fr 100px; padding:14px 20px; border-block-end:1px solid var(--c-border); align-items:center;">
            <div style="font-size:13px; font-weight:600; color:var(--c-fg);">{{ $p->nama }}</div>
            <div style="text-align:end;">
                @if($p->status === 'aktif')
                <span class="mp-badge success sm">Aktif</span>
                @else
                <span class="mp-badge neutral sm">Tutup</span>
                @endif
            </div>
        </div>
        @empty
        <div style="padding:40px 24px; text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:12px;">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="var(--c-border-strong)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/>
                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>
            </svg>
            <span style="font-size:13px; font-weight:500; color:var(--c-fg-muted); max-inline-size:280px; line-height:1.5;">Daftar Praktikum Aktif belum tersedia</span>
        </div>
        @endforelse
        <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$praktikums" :options="[5, 10, 20]" per-page-name="dashboard_practicum_per_page" fragment="dashboard-daftar-praktikum" />
    </div>

    {{-- Panel Daftar Dosen --}}
<div id="daftar-dosen" style="background:#fff; border:1px solid var(--c-border); border-radius:14px; overflow:visible; box-shadow:0 1px 3px rgba(0,0,0,.04); flex-shrink:0;min-inline-size:0;">
    <div class="mp-dashboard-panel-heading" style="display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-block-end:1px solid var(--c-border);">
        <div style="font-size:15px; font-weight:700; color:var(--c-fg);">Daftar Dosen</div>
        
        <form id="dosen_filter_form" method="GET" action="{{ url()->current() }}#daftar-dosen" style="display:flex; gap:10px; margin:0;">
            <div class="relative flex items-center">
                <svg class="absolute left-3 w-4 h-4 text-gray-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                <input type="text" name="search_dosen" value="{{ request('search_dosen') }}" placeholder="Cari dosen" onchange="this.form.submit()" style="padding:6px 12px 6px 32px; border:1px solid var(--c-border); border-radius:8px; font-size:13px; outline:none; min-inline-size:200px;">
            </div>
        </form>
    </div>
    
    <div class="mp-data-scroll">
    <div class="grid gap-4 px-5 py-3 bg-[#FAFAFA] border-b border-[#DFE1E7]"
         style="grid-template-columns: 50px 2fr 1.5fr 150px 130px;">
        <div class="text-[11px] font-semibold text-[#666D80] tracking-[0.06em] uppercase">No</div>
        <div class="text-[11px] font-semibold text-[#666D80] tracking-[0.06em] uppercase">Nama Dosen</div>
        <div class="text-[11px] font-semibold text-[#666D80] tracking-[0.06em] uppercase">Email</div>
        <div class="text-[11px] font-semibold text-[#666D80] tracking-[0.06em] uppercase">NIP</div>
        <div class="text-[11px] font-semibold text-[#666D80] tracking-[0.06em] uppercase text-center">Praktikum Diampu</div>
    </div>

    @forelse($dosenTerbaru ?? [] as $i => $d)
    @php
        $parts   = explode(' ', $d['name'] ?? 'D');
        $ini     = strtoupper(substr($parts[0] ?? 'D', 0, 1) . substr($parts[1] ?? $parts[0], 0, 1));
    @endphp
    <div class="grid gap-4 px-5 py-4 border-b border-[#F6F8FA] hover:bg-[#FAFAFA] transition-colors items-center"
         style="grid-template-columns: 50px 2fr 1.5fr 150px 130px;">
        {{-- No --}}
        <div class="text-[12px] font-semibold text-[#666D80]">
            {{ $dosenPaginator->firstItem() + $i }}
        </div>

        {{-- Nama --}}
        <div class="flex items-center gap-2.5 min-w-0 pr-3">
            <div class="mp-av sky shrink-0">
                @if($d['avatar_url'] ?? null)
                <img src="{{ $d['avatar_url'] }}" alt="" style="inline-size:100%; block-size:100%; object-fit:cover; border-radius:50%;">
                @else
                {{ $ini }}
                @endif
            </div>
            <div class="min-w-0">
                <div class="text-[13px] font-semibold text-[#0D0D12] truncate">{{ $d['name'] }}</div>
            </div>
        </div>

        {{-- Email --}}
        <div class="text-[12px] text-[#666D80] truncate">{{ $d['email'] }}</div>
        
        {{-- NIP --}}
        <div class="text-[12px] font-medium text-[#353849]">{{ $d['employee_number'] }}</div>
        
        {{-- Praktikum Diampu --}}
        <div class="text-center">
            <span class="text-[13px] font-medium text-[#353849]">{{ $d['jumlah_praktikum'] ?? 0 }}</span>
            <span class="text-[12px] font-medium text-[#353849]"> praktikum</span>
        </div>
    </div>
    @empty
    <div style="padding:32px; text-align:center; font-size:13px; color:var(--c-fg-muted);">Belum ada data dosen.</div>
    @endforelse

    </div>{{-- /mp-data-scroll --}}
    {{-- Pagination Custom Fungsional --}}
    @if(isset($dosenPaginator) && $dosenPaginator instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$dosenPaginator" :options="[5, 10, 20]" />
    @endif
</div>

</div>{{-- /mp-content-grid: Praktikum and Dosen --}}
</x-eoffice::manajemen-praktikum.layout>
