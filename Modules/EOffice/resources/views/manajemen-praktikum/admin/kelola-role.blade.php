<x-eoffice::manajemen-praktikum.layout :breadcrumbPraktikum="$praktikum ?? null" pageTitle="Kelola Role — Manajemen Praktikum">
<div x-data="{ roleModalOpen: @js($errors->any()) }" style="display:contents;">


{{-- ════════════════════════
     PAGE HEADER
════════════════════════ --}}
<div class="mp-page-header" style="flex-shrink:0;">
    <div>
        <h1 class="mp-page-title">Kelola Role Praktikum</h1>
        <p class="mp-page-sub">Kelola atau cabut role Asisten dan Koordinator per praktikum &bull; {{ now()->locale('id')->isoFormat('D MMMM YYYY') }}</p>
    </div>
    <div class="mp-page-actions">
        <form method="GET" class="flex gap-2 items-center">
            @php
                $praktikumOptions = [];
                foreach($praktikumList as $prak) {
                    $label = $prak->nama;
                    $label .= " · {$prak->semester} {$prak->tahun_ajaran}";
                    $praktikumOptions[] = ['value' => (string)$prak->id, 'label' => $label];
                }
            @endphp
            <x-eoffice::manajemen-praktikum.ui.select 
                name="praktikum_id"
                :options="$praktikumOptions"
                :selected="(string)$praktikumId"
                placeholder="Pilih Praktikum..."
                onChange="$event.target.form.submit()"
                minWidth="240px"
                searchable="true"
                searchPlaceholder="Cari Praktikum..."
            />
        </form>
    </div>
</div>

{{-- Flash messages --}}
@if(session('success'))
<div class="mp-alert success shrink-0">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="flex-shrink:0;"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="mp-alert warning shrink-0">{{ session('error') }}</div>
@endif

@if($praktikumList->isEmpty())
{{-- Empty state --}}
<div class="mp-card shrink-0">
    <div style="padding:56px;text-align:center;">
        <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#DFE1E7" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;"><path d="M9 21V13H5C3.895 13 3 13.895 3 15v4C3 20.105 3.895 21 5 21H9ZM9 21H15M9 21V10C9 8.895 9.895 8 11 8H15V21M15 21H19C20.105 21 21 20.105 21 19V5C21 3.895 20.105 3 19 3h-2C15.895 3 15 3.895 15 5V21Z"/></svg>
        <div style="font-size:13px;font-weight:500;color:#666D80;">Tidak ada praktikum yang tersedia.</div>
    </div>
</div>

@else

{{-- Info strip praktikum terpilih --}}
@if($praktikum)
<div class="mp-card mp-staffing-summary" style="padding:14px 18px;display:flex;flex-direction:row;align-items:center;gap:16px;flex-shrink:0;">
    <div style="flex:1;min-inline-size:0;">
        <div style="font-size:13px;font-weight:700;color:#0D0D12;">
            {{ $praktikum->nama }}
            @if(!$praktikum->is_active)
            <span class="mp-badge warning sm" style="margin-inline-start:8px;"><span class="dot"></span>Non-Aktif</span>
            @endif
        </div>
        <div style="font-size:11px;color:#A4ABB8;margin-block-start:1px;">{{ $praktikum->semester }} {{ $praktikum->tahun_ajaran }}</div>
    </div>
    <div class="mp-staffing-metadata" style="display:flex;gap:16px;flex-shrink:0;">
        <div style="text-align:center;">
            <div style="font-size:10px;font-weight:600;color:#A4ABB8;text-transform:uppercase;letter-spacing:.04em;margin-block-end:3px;">Dosen</div>
            <div style="font-size:12px;font-weight:600;color:#0D0D12;">{{ $praktikum->dosen?->name ?? '—' }}</div>
        </div>
        <div style="inline-size:1px;background:#F0F1F4;"></div>
        <div style="text-align:center;">
            <div style="font-size:10px;font-weight:600;color:#A4ABB8;text-transform:uppercase;letter-spacing:.04em;margin-block-end:3px;">Koordinator</div>
            @if($praktikum->koordinator)
            <div style="font-size:12px;font-weight:600;color:#10B981;">{{ $praktikum->koordinator->name }}</div>
            @else
            <div style="font-size:12px;font-weight:600;color:#EF4444;">Belum ditunjuk</div>
            @endif
        </div>
        <div style="inline-size:1px;background:#F0F1F4;"></div>
        <div style="text-align:center;">
            <div style="font-size:10px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;margin-block-end:3px;">Asisten</div>
            <div style="font-size:12px;font-weight:600;color:#0D0D12;">{{ $anggota->reject(fn ($item) => $item->trashed())->count() }} orang</div>
        </div>
    </div>
</div>
@endif

@if($praktikum)
{{-- Main layout: tabel kiri + form assign kanan --}}
<div style="display:flex;gap:14px;flex:1;min-block-size:0;">

    {{-- ══ TABEL ANGGOTA ══════════════════════════════════════════════════ --}}
    <div style="flex:1;min-inline-size:0;display:flex;flex-direction:column;overflow:hidden;">

        {{-- Toolbar --}}
        <div class="mp-staffing-toolbar" style="background:#fff;border:1px solid #DFE1E7;border-radius:13px;padding:12px 16px;margin-block-end:10px;flex-shrink:0;box-shadow:0 1px 2px rgba(0,0,0,.04);display:flex;align-items:center;justify-content:space-between;">
            <div>
                <div style="font-size:13px;font-weight:700;color:#0D0D12;">Anggota Terdaftar</div>
                <div style="font-size:11px;color:#A4ABB8;margin-block-start:1px;">
                    @php
                        $asprakCount = $anggota->filter(fn ($item) => !$item->trashed() && $item->role === 'asprak')->count();
                        $koorCount = $anggota->filter(fn ($item) => !$item->trashed() && $item->role === 'koor')->count();
                    @endphp
                    {{ $asprakCount }} Asisten &bull; {{ $koorCount }} Koordinator
                </div>
            </div>
            <div class="mp-staffing-actions" style="display:flex;gap:6px;align-items:center;">
                <span class="mp-badge success sm" style="block-size:fit-content;"><span class="dot"></span>{{ $asprakCount }} Asisten</span>
                <span class="mp-badge navy sm" style="block-size:fit-content;"><span class="dot"></span>{{ $koorCount }} Koordinator</span>
                <div style="inline-size:1px;block-size:24px;background:#DFE1E7;margin:0 4px;"></div>
                <button type="button" class="mp-btn primary md" style="block-size:34px;" @click="roleModalOpen = true">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M12 5v14M5 12h14" /></svg>
                    Tambah Role
                </button>
                @if($asprakCount > 0 || $koorCount > 0)
                <form method="POST" action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.revokeAll', $praktikum->id) }}" onsubmit="return confirm('PENTING: Anda akan mencabut SELURUH role Asisten Praktikum dan Koordinator pada praktikum ini.\n\nStatus praktikum tidak berubah.\nLanjutkan?')">
                    @csrf
                    <button type="submit" class="mp-btn destructive md" style="block-size:30px;font-size:12px;padding:0 12px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" style="margin-inline-end:4px;"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                        Cabut Semua Role
                    </button>
                </form>
                @endif
            </div>
        </div>

        {{-- Tabel --}}
        <div style="background:#fff;border:1px solid #DFE1E7;border-radius:13px;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,.04);display:flex;flex-direction:column;flex:1;min-block-size:0;">
            <div style="overflow-y:auto;flex:1;">
                <table style="inline-size:100%;border-collapse:collapse;min-inline-size:420px;">
                    <thead style="position:sticky;inset-block-start:0;z-index:1;">
                        <tr style="border-block-end:1px solid #DFE1E7;background:#FAFAFA;">
                            <th style="padding:12px 16px;text-align:center;font-size:11px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;inline-size:64px;">No</th>
                            <th style="padding:12px 16px;text-align:start;font-size:11px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;">Nama Mahasiswa</th>
                            <th style="padding:12px 16px;text-align:center;font-size:11px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;inline-size:150px;">Role</th>
                            <th style="padding:12px 16px;text-align:center;font-size:11px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;inline-size:120px;">Bergabung</th>
                            <th style="padding:12px 16px;text-align:center;font-size:11px;font-weight:600;color:#666D80;text-transform:uppercase;letter-spacing:.06em;inline-size:140px;">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($anggota as $i => $a)
                        @php
                            $np  = explode(' ', $a->user?->name ?? 'U');
                            $ini = strtoupper(substr($np[0]??'U',0,1).substr($np[1]??$np[0]??'U',0,1));
                            $avc = $a->role === 'koor' ? 'violet' : 'green';
                        @endphp
                        <tr style="border-block-end:1px solid #F8F9FB;transition:background .1s;"
                            onmouseover="this.style.background='#FAFAFA'" onmouseout="this.style.background='transparent'">
                            <td style="padding:13px 16px;font-size:11px;color:#C8CAD4;text-align:center;">{{ $i + 1 }}</td>
                            <td style="padding:13px 16px;">
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="mp-av {{ $avc }}" style="inline-size:30px;block-size:30px;font-size:11px;flex-shrink:0;">{{ $ini }}</div>
                                    <div style="min-inline-size:0;">
                                        <div style="font-size:13px;font-weight:600;color:#0D0D12;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-inline-size:260px;">{{ $a->user?->name ?? '—' }}</div>
                                        <div style="font-size:11px;color:#A4ABB8;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-inline-size:260px;">{{ $a->user?->email ?? '—' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td style="padding:13px 16px;text-align:center;">
                                @if($a->role === 'koor')
                                <span class="mp-badge navy sm"><span class="dot"></span>Koordinator</span>
                                @else
                                <span class="mp-badge success sm"><span class="dot"></span>Asisten</span>
                                @endif
                                @if($a->trashed())
                                    <span class="mp-badge error sm" style="margin-block-start:4px;"><span class="dot"></span>Dicabut</span>
                                @endif
                            </td>
                            <td style="padding:13px 16px;text-align:center;font-size:11px;color:#A4ABB8;white-space:nowrap;">
                                {{ $a->created_at?->locale('id')->isoFormat('D MMM YY') ?? '—' }}
                            </td>
                            <td style="padding:13px 16px;text-align:center;">
                                @if($a->trashed())
                                <form method="POST"
                                      action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.restore', $a->id) }}"
                                      onsubmit="return confirm('Kembalikan role untuk mahasiswa ini?')"
                                      style="display:inline;">
                                    @csrf
                                    <button type="submit"
                                            class="mp-btn"
                                            style="font-size:11px;font-weight:600;padding:5px 10px;border-radius:6px;border:1px solid #D1FAE5;background:#ECFDF5;color:#059669;cursor:pointer;transition:all .12s;display:flex;align-items:center;gap:4px;white-space:nowrap;"
                                            onmouseover="this.style.background='#D1FAE5'" onmouseout="this.style.background='#ECFDF5'">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                                        Kembalikan Role
                                    </button>
                                </form>
                                @else
                                <form method="POST"
                                      action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.revoke', $a->id) }}"
                                      onsubmit="return confirm('Cabut role mahasiswa ini?\n\nJika user tidak terdaftar di praktikum lain, role Spatie akan ikut dicabut.')"
                                      style="display:inline;">
                                    @csrf @method('DELETE')
                                    <button type="submit"
                                            class="mp-btn"
                                            style="font-size:11px;font-weight:600;padding:5px 10px;border-radius:6px;border:1px solid #FADAE1;background:#FFF5F6;color:#DF1C41;cursor:pointer;transition:all .12s;display:flex;align-items:center;gap:4px;white-space:nowrap;"
                                            onmouseover="this.style.background='#FADAE1'" onmouseout="this.style.background='#FFF5F6'">
                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2"/></svg>
                                        Cabut Role
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" style="padding:56px;text-align:center;">
                                <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="#DFE1E7" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 10px;display:block;"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2M9 11a4 4 0 100-8 4 4 0 000 8M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>
                                <div style="font-size:13px;font-weight:600;color:#666D80;">Belum ada Asisten atau Koordinator di praktikum ini.</div>
                                <div style="font-size:12px;color:#A4ABB8;margin-block-start:4px;">Asisten dan Koordinator yang diterima pada menu Pendaftaran akan muncul di sini.</div>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
    {{-- /Tabel --}}
</div>
@endif
@endif

@if($praktikum)
<div x-cloak x-show="roleModalOpen" @keydown.escape.window="roleModalOpen = false"
     style="position:fixed;inset:0;z-index:100;display:flex;align-items:center;justify-content:center;padding:24px;">
    <div @click="roleModalOpen = false" style="position:absolute;inset:0;background:rgba(13,13,18,.48);"></div>
    <div role="dialog" aria-modal="true" aria-label="Kelola Role Praktikum" tabindex="-1" class="mp-card" @click.stop
         style="position:relative;inline-size:min(720px,100%);max-block-size:calc(100vh - 48px);overflow-y:auto;border-radius:14px;box-shadow:0 24px 64px rgba(13,13,18,.24);">
        <div class="mp-card-header" style="position:sticky;inset-block-start:0;z-index:2;justify-content:space-between;">
            <div>
                <h2 class="mp-card-title" style="font-size:16px;">Kelola Role Praktikum</h2>
                <p class="mp-page-sub" style="margin-block-start:3px;">{{ $praktikum->nama }}</p>
            </div>
        </div>

        <div style="padding:20px;display:grid;gap:20px;">
            @if($errors->any())
                <div class="mp-alert warning" style="margin:0;">
                    <div>
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @unless(request()->routeIs('eoffice.manprak.cerc.*'))
            <section>
                <div class="sec-head" style="margin-block-end:12px;"><span class="sec-bar"></span><h3 class="sec-title">Dosen Pengampu</h3><span class="sec-rule"></span></div>
                <form method="POST" action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.dosen.update', $praktikum->id) }}"
                      x-data="{ dosens: @js($praktikum->dosens->pluck('id')->map(fn ($id) => (string) $id)->values()) }">
                    @csrf
                    @method('PUT')
                    <template x-for="(dosenId, index) in dosens" :key="index">
                        <div style="display:flex;gap:10px;margin-block-end:10px;">
                            <select name="dosen_ids[]" x-model="dosens[index]" class="mp-input mp-select" required>
                                <option value="">— Pilih Dosen —</option>
                                @foreach($dosenOptions as $option)
                                    <option value="{{ $option['value'] }}" :disabled="dosens.includes('{{ $option['value'] }}') && dosens[index] !== '{{ $option['value'] }}'">{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                            <button type="button" x-show="dosens.length > 1" @click="dosens.splice(index, 1)"
                                    class="mp-delete-button mp-icon-button" style="inline-size:40px;block-size:38px;border-color:#FADAE1;background:#FFF5F5;color:#DF1C41;" title="Hapus dosen" aria-label="Hapus"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /></button>
                        </div>
                    </template>
                    <button type="button" x-show="dosens.length < 3" @click="dosens.push('')"
                            style="inline-size:100%;block-size:42px;border:1px dashed #DFE1E7;border-radius:9px;background:#FAFBFD;color:#0B266E;font-size:13px;font-weight:600;display:flex;align-items:center;justify-content:center;gap:8px;">
                        <span style="font-size:20px;line-height:1;">+</span> Tambah Dosen Pengampu
                    </button>
                    <div style="margin-block-start:8px;">
                        <span style="font-size:11px;color:#666D80;">Maksimal 3 dosen pengampu</span>
                        <div class="mp-modal-footer mp-modal-footer-bleed" style="margin-block-start:12px;--mp-modal-inline-inset:20px;--mp-modal-bottom-inset:0px;--mp-modal-footer-radius:0px;">
                            <button type="button" @click="roleModalOpen = false" class="mp-btn secondary sm" style="color:#353849;">Batal</button>
                            <button type="submit" class="mp-btn primary sm" style="background:#0B266E;color:#FFFFFF;">Simpan Dosen</button>
                        </div>
                    </div>
                </form>
            </section>
            @endunless

            <section style="border-block-start:1px solid #DFE1E7;padding-block-start:18px;">
                <div class="sec-head" style="margin-block-end:12px;"><span class="sec-bar"></span><h3 class="sec-title">Koordinator</h3><span class="sec-rule"></span></div>
                @if($praktikum->koordinator)
                    <div style="display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #DFE1E7;border-radius:9px;background:#FAFBFD;">
                        <div class="mp-av navy">{{ strtoupper(substr($praktikum->koordinator->name ?? 'K', 0, 2)) }}</div>
                        <div><div style="font-size:13px;font-weight:600;">{{ $praktikum->koordinator->name }}</div><div style="font-size:11px;color:#666D80;">{{ $praktikum->koordinator->email }}</div></div>
                    </div>
                @else
                    <form method="POST" action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.assign') }}" style="display:block;">
                        @csrf
                        <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                        <input type="hidden" name="role" value="koor">
                        <div style="flex:1;min-inline-size:0;">
                            <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:6px;">Pilih Mahasiswa</label>
                            <x-eoffice::manajemen-praktikum.ui.select name="user_id" :options="$mahasiswaOptions->all()" selected="" placeholder="Cari nama mahasiswa..." minWidth="100%" searchable="true" searchPlaceholder="Cari nama mahasiswa..." />
                        </div>
                        <div class="mp-modal-footer mp-modal-footer-bleed" style="margin-block-start:16px;--mp-modal-inline-inset:20px;--mp-modal-bottom-inset:0px;--mp-modal-footer-radius:0px;"><button type="button" @click="roleModalOpen = false" class="mp-btn secondary md" style="block-size:38px;color:#353849;">Batal</button>
                        <button type="submit" class="mp-btn primary md" style="block-size:38px;background:#0B266E;color:#FFFFFF;">Tambah Koordinator</button></div>
                    </form>
                @endif
            </section>

            <section style="border-block-start:1px solid #DFE1E7;padding-block-start:18px;">
                <div class="sec-head" style="margin-block-end:12px;"><span class="sec-bar"></span><h3 class="sec-title">Asisten</h3><span class="sec-rule"></span></div>
                @php
                    $asistenSaatIni = $anggota->filter(fn ($item) => !$item->trashed() && $item->role === 'asprak');
                @endphp
                @if($asistenSaatIni->isNotEmpty())
                    <div style="display:flex;flex-wrap:wrap;gap:8px;margin-block-end:12px;">
                        @foreach($asistenSaatIni as $asisten)
                            <span class="mp-badge neutral sm">{{ $asisten->user?->name ?? 'Akun tidak tersedia' }}</span>
                        @endforeach
                    </div>
                @endif
                @if($asistenOptions->isNotEmpty())
                    <form method="POST" action="{{ route('eoffice.manprak.'.(request()->routeIs('eoffice.manprak.cerc.*')?'cerc':'admin').'.kelola-role.assign') }}" style="display:block;">
                        @csrf
                        <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                        <input type="hidden" name="role" value="asprak">
                        <div style="flex:1;min-inline-size:0;">
                            <label style="display:block;font-size:12px;font-weight:600;color:#353849;margin-block-end:6px;">Cari Mahasiswa</label>
                            <x-eoffice::manajemen-praktikum.ui.select name="user_id" :options="$asistenOptions->all()" selected="" placeholder="Cari nama mahasiswa..." minWidth="100%" searchable="true" searchPlaceholder="Cari nama mahasiswa..." />
                        </div>
                        <div class="mp-modal-footer mp-modal-footer-bleed" style="margin-block-start:16px;--mp-modal-inline-inset:20px;--mp-modal-bottom-inset:20px;--mp-modal-footer-radius:14px;"><button type="button" @click="roleModalOpen = false" class="mp-btn secondary md" style="block-size:38px;color:#353849;">Batal</button>
                        <button type="submit" class="mp-btn primary md" style="block-size:38px;background:#0B266E;color:#FFFFFF;">Tambah Asisten</button></div>
                    </form>
                @else
                    <p style="font-size:12px;color:#666D80;margin:0;">Semua mahasiswa yang tersedia sudah memiliki role pada praktikum ini.</p>
                @endif
            </section>
        </div>
    </div>
</div>
@endif
</div>

</x-eoffice::manajemen-praktikum.layout>
