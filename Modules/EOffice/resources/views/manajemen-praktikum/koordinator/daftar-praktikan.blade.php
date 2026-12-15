<x-eoffice::manajemen-praktikum.layout contentClass="mp-enrollment-page mp-koor-participants-page" :breadcrumbPraktikum="$praktikum ?? null" pageTitle="{{ $praktikum ? $praktikum->nama : 'Belum Ada Praktikum' }} / Daftar Praktikan">
    @if(isset($praktikum) && $praktikum)
        <x-eoffice::manajemen-praktikum.koor-header :praktikum="$praktikum" />
    @endif


{{-- Page Header --}}


@if(!$praktikum)
<div class="mp-alert warning shrink-0">Anda belum memiliki praktikum aktif.</div>
@else

@if ($errors->any())
<div class="mp-flash mp-flash-error" style="border-radius:10px;border:1px solid #DF1C41;margin-block-end:16px;">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <div style="flex:1;">
        <div style="font-weight:700;">Gagal:</div>
        <ul style="margin:4px 0 0;padding-inline-start:20px;list-style-type:disc;">
            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
</div>
@endif

@if (session('success'))
<div class="mp-flash mp-flash-success" style="border-radius:10px;border:1px solid #10B981;margin-block-end:16px;padding:12px 16px;display:flex;gap:10px;background:#ECFDF5;">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-block-start:2px;"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
    <div style="flex:1;">
        <div style="font-size:13px;color:#065F46;font-weight:500;">{{ session('success') }}</div>
    </div>
</div>
@endif

<div x-data="manajemenKelompok()" class="flex flex-col" style="gap:15px;">
    
    {{-- TOMBOL UTAMA KELOLA KELOMPOK --}}
    

    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    {{-- SECTION: Tabel Praktikan Terdaftar (Read-Only)      --}}
    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    

<x-eoffice::manajemen-praktikum.ui.practicum-shift-summary :praktikum="$praktikum" role="koor" />
    <div class="mp-card shrink-0" style="overflow:visible">
        <x-eoffice::manajemen-praktikum.ui.participants-header :search="$search" :praktikum="$praktikum" :export-url="route('eoffice.manprak.koor.praktikan.export')" />

        <div class="mp-koor-participants-scroll" style="overflow-x:auto;">
            @php
                $shiftRowspan = [];
                $kelompokRowspan = [];
                
                $items = $praktikans->items();
                $totalItems = count($items);

                // Calculate rowspan for shift
                $i = 0;
                while ($i < $totalItems) {
                    $val = $items[$i]->shift;
                    if (empty($val)) {
                        $shiftRowspan[$i] = 1;
                        $i++;
                        continue;
                    }
                    $count = 1;
                    while ($i + $count < $totalItems && $items[$i + $count]->shift === $val) {
                        $count++;
                    }
                    $shiftRowspan[$i] = $count;
                    for ($j = 1; $j < $count; $j++) {
                        $shiftRowspan[$i + $j] = 0;
                    }
                    $i += $count;
                }

                // Calculate rowspan for kelompok
                $i = 0;
                while ($i < $totalItems) {
                    $valK = $items[$i]->kelompok;
                    $valS = $items[$i]->shift;
                    if (empty($valK)) {
                        $kelompokRowspan[$i] = 1;
                        $i++;
                        continue;
                    }
                    $count = 1;
                    while (
                        $i + $count < $totalItems && 
                        $items[$i + $count]->kelompok === $valK && 
                        $items[$i + $count]->shift === $valS
                    ) {
                        $count++;
                    }
                    $kelompokRowspan[$i] = $count;
                    for ($j = 1; $j < $count; $j++) {
                        $kelompokRowspan[$i + $j] = 0;
                    }
                    $i += $count;
                }
            @endphp
            <table class="mp-table" style="min-inline-size:900px;">
                <thead>
                    <tr style="background:#F9FAFB;">
                        <th class="mp-th text-left" style="padding:10px 16px;inline-size:40px;">NO</th>
                        <th class="mp-th text-left" style="padding:10px 16px;">NAMA MAHASISWA</th>
                        <th class="mp-th text-left" style="padding:10px 16px;inline-size:140px;">NIM</th>
<th class="mp-th text-center" style="padding:10px 16px;inline-size:150px;border-inline-start:1px solid #DFE1E7;border-inline-end:1px solid #DFE1E7;">KELOMPOK</th>
<th class="mp-th text-center" style="padding:10px 16px;inline-size:150px;border-inline-end:1px solid #DFE1E7;">SHIFT</th>
<th class="mp-th text-left" style="padding:10px 16px;inline-size:100px;">STATUS</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($praktikans as $idx => $p)
                    <tr class="mp-tr" style="border-block-end:1px solid #DFE1E7; transition: background 0.2s;" onmouseover="this.style.background='#F9FAFB'" onmouseout="this.style.background='transparent'">
                        <td style="padding:12px 16px;font-size:12px;color:#A4ABB8;font-weight:600;">
                            {{ $praktikans->firstItem() + $idx }}
                        </td>
                        <td style="padding:12px 16px;">
                            <div class="mp-koor-participant-person flex items-center gap-2.5">
                                <div class="mp-av yellow" style="inline-size:28px;block-size:28px;font-size:11px;">{{ strtoupper(substr($p->user?->name ?? 'M', 0, 2)) }}</div>
                                <div>
                                    <div style="font-weight:600;color:#0D0D12;font-size:13px;">{{ $p->user?->name ?? '-' }}</div>
                                    <div style="font-size:11px;color:#666D80;">{{ $p->user?->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td style="padding:12px 16px;font-size:12px;font-weight:600;color:#353849;">
                            {{ $p->user?->student?->student_number ?? '-' }}
                        </td>
                        
                        {{-- KELOMPOK COLUMN with Dynamic Rowspan --}}
                        @if(isset($kelompokRowspan[$idx]) && $kelompokRowspan[$idx] > 0)
                            <td rowspan="{{ $kelompokRowspan[$idx] }}" style="padding:16px;text-align:center;vertical-align:middle;border-inline-start:1px solid #DFE1E7;border-inline-end:1px solid #DFE1E7;background:#FFF;font-size:15px;font-weight:700;color:#0D0D12;">
                                @if($p->kelompok)
                                    {{ $p->kelompok }}
                                @else
                                    <span style="font-size:11px;color:#A4ABB8;font-weight:normal;">-</span>
                                @endif
                            </td>
                        @endif
                        
                        {{-- SHIFT COLUMN with Dynamic Rowspan --}}
                        @if(isset($shiftRowspan[$idx]) && $shiftRowspan[$idx] > 0)
                            <td rowspan="{{ $shiftRowspan[$idx] }}" style="padding:16px;text-align:center;vertical-align:middle;border-inline-end:1px solid #DFE1E7;background:#FFF;font-size:15px;font-weight:700;color:#0D0D12;">
                                @if($p->shift)
                                    {{ $p->shift }}
                                @else
                                    <span style="font-size:11px;color:#A4ABB8;font-weight:normal;">-</span>
                                @endif
                            </td>
                        @endif

                        <td style="padding:12px 16px;">
                            <span class="mp-badge success sm"><span class="dot"></span>{{ $p->status ?? 'terdaftar' }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <div style="padding:48px;text-align:center;">
                                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#A4ABB8" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                                <div style="font-size:13px;font-weight:500;color:#666D80;">Belum ada praktikan yang terdaftar.</div>
                            </div>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        
        @if(isset($praktikans) && $praktikans instanceof \Illuminate\Pagination\LengthAwarePaginator)
            <x-eoffice::manajemen-praktikum.ui.pagination :paginator="$praktikans" :options="[10, 20, 30]" />
        @endif

    </div>

    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    {{-- MODAL UTAMA: KELOLA KELOMPOK & SHIFT                  --}}
    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    

    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    
    
    @if($groupingLocked)
    @else
    <div class="mp-card" style="margin-block-start: 24px; margin-block-end: 24px;">
        <div style="padding: 24px;">
            <div style="font-weight:700; font-size:16px; color:#0D0D12; margin-block-end:16px;">Buat Kelompok & Shift</div>
            <form action="{{ route('eoffice.manprak.koor.praktikan.settings') }}" method="POST" onsubmit="return confirm('Buat draft baru? Draft yang belum diterapkan akan diganti, sedangkan pembagian aktif tetap aman.');">
                        @csrf
                        <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                        <div style="display:flex; gap:16px; align-items:flex-end; flex-wrap:wrap;">
                            <div style="flex:1;min-inline-size:150px;">
                                <label class="block text-[12px] font-semibold text-[#353849] mb-1">Jumlah Kelompok <span style="color:#DF1C41;">*</span></label>
                                <input type="text" inputmode="numeric" pattern="[0-9]+" required name="jumlah_kelompok" value="{{ $praktikum->jumlah_kelompok ?? 0 }}" onfocus="if(this.value === '0') this.select()" onclick="if(this.value === '0') this.select()" class="mp-input" style="inline-size:100%; block-size:38px;">
                            </div>
                            <div style="flex:1;min-inline-size:150px;">
                                <label class="block text-[12px] font-semibold text-[#353849] mb-1">Jumlah Shift <span style="color:#DF1C41;">*</span></label>
                                <input type="text" inputmode="numeric" pattern="[0-9]+" required name="jumlah_shift" value="{{ $praktikum->jumlah_shift ?? 0 }}" onfocus="if(this.value === '0') this.select()" onclick="if(this.value === '0') this.select()" class="mp-input" style="inline-size:100%; block-size:38px;">
                            </div>
                            <div style="flex:1.5;min-inline-size:180px;">
                                <label class="block text-[12px] font-semibold text-[#353849] mb-1">Metode Pembagian <span style="color:#DF1C41;">*</span></label>
                                <x-eoffice::manajemen-praktikum.ui.select name="method" :options="[['value' => 'urutan_sistem', 'label' => 'Berurutan'], ['value' => 'acak', 'label' => 'Acak'], ['value' => 'manual', 'label' => 'Manual']]" :selected="$praktikum->metode_pembagian ?? 'urutan_sistem'" />
                            </div>
                            <div style="flex:1.5;min-inline-size:190px;">
                                <button type="submit" class="mp-btn primary md" style="inline-size:100%; background:#0B266E; block-size:38px; display:flex; align-items:center; justify-content:center; gap:6px;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                                    Buat Draft Pembagian
                                </button>
                            </div>
                        </div>
                    </form>

        </div>
        
        <div style="border-block-start:1px dashed #DFE1E7; margin:0 24px;"></div>
        
        <div style="padding: 24px;">
            @if($hasDraft)
                <form action="{{ route('eoffice.manprak.koor.praktikan.auto-plot') }}" method="POST" class="mb-4 rounded-[10px] border border-[#DFE1E7] p-4">
                    @csrf
                    <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                    <input type="hidden" name="remaining_only" value="1">
                    <div style="display:flex;gap:16px;align-items:flex-end;flex-wrap:wrap;">
                        <div style="flex:1;min-inline-size:220px;">
                            <div style="font-size:14px;font-weight:600;color:#353849;">Bagikan Sisa Praktikan</div>
                            <p style="font-size:12px;color:#666D80;margin:4px 0 0;">Anggota yang sudah ditempatkan tidak dipindahkan. Sisanya mengisi kelompok dengan anggota paling sedikit.</p>
                        </div>
                        <div style="min-inline-size:180px;">
                            <label class="block text-[12px] font-semibold text-[#353849] mb-1">Metode untuk sisa praktikan</label>
                            <x-eoffice::manajemen-praktikum.ui.select name="method" :options="[['value' => 'urutan_sistem', 'label' => 'Berurutan'], ['value' => 'acak', 'label' => 'Acak']]" selected="urutan_sistem" />
                        </div>
                        <button type="submit" class="mp-btn primary md" :disabled="unassignedCount === 0">Bagikan Sisanya</button>
                    </div>
                </form>
                <div class="mb-4 rounded-[10px] border px-4 py-3.5 {{ empty($draftErrors) ? 'border-[#A7F3D0] bg-[#ECFDF5]' : 'border-[#FCD34D] bg-[#FFFBEB]' }}">
                    <div style="font-size:13px;font-weight:700;color:#0D0D12;">Preview Draft {{ ucfirst(str_replace('_', ' ', $praktikum->metode_pembagian ?? 'manual')) }}</div>
                    @if(empty($draftErrors))
                        <div style="font-size:12px;color:#047857;margin-block-start:4px;">Draft valid dan siap diterapkan.</div>
                    @else
                        <ul style="font-size:12px;color:#92400E;margin:6px 0 0;padding-inline-start:18px;list-style:disc;">
                            @foreach($draftErrors as $draftError)<li>{{ $draftError }}</li>@endforeach
                        </ul>
                    @endif
                </div>
            @endif
            <div class="mp-enrollment-group-heading" style="display:flex; justify-content:space-between; align-items:flex-end; margin-block-end:16px;">
                        <div>
                            <div style="font-weight:700; font-size:15px; color:#0D0D12;">Kelola Manual Anggota Kelompok</div>
                            <div style="font-size:12px; color:#666D80; margin-block-start:2px;">Klik ikon pensil pada kelompok untuk mengubah anggota.</div>
                        </div>
                        <div x-cloak style="font-size:12px; font-weight:600; padding:6px 12px; background:#FEF2F2; color:#DC2626; border-radius:6px; border:1px solid #FECACA;" x-show="allPraktikans.length > 0 && unassignedCount > 0">
                            <span x-text="unassignedCount"></span> Praktikan belum dapat kelompok!
                        </div>
                        <div x-cloak style="font-size:12px; font-weight:600; padding:6px 12px; background:#ECFDF5; color:#059669; border-radius:6px; border:1px solid #A7F3D0;" x-show="allPraktikans.length > 0 && unassignedCount === 0">
                            Semua praktikan sudah terdistribusi
                        </div>
                    </div>

                    @if($draftGroups->isNotEmpty())
                      <div class="mp-group-grid" style="display:grid;gap:16px;">
                          @foreach($draftGroups as $draftGroup)
                              @php
                                  $groupName = $draftGroup['name'];
                                  $groupShift = $draftGroup['shift'];
                                  $jmlAnggota = $praktikansSemuaJSON->where('kel', $groupName)->count();
                              @endphp
                              <div style="border:1px solid #DFE1E7; border-radius:10px; padding:16px; background:#FFF; display:flex; justify-content:space-between; align-items:center; transition:border 0.2s;" onmouseover="this.style.borderColor='#A4ABB8'" onmouseout="this.style.borderColor='#DFE1E7'">
                                  <div>
                                      <div style="font-weight:700; color:#0D0D12; font-size:14px; margin-block-end:4px;">Kelompok {{ $groupName }}</div>
                                      <div style="font-size:12px; color:#666D80;">Shift {{ $groupShift !== '' ? $groupShift : 'Belum dipilih' }} <span style="margin:0 4px;">-</span> <strong>{{ $jmlAnggota }}</strong> Anggota</div>
                                  </div>
                                  <button @click="openEditModal(@js($groupName), @js($groupShift))" style="background:transparent; border:none; padding:8px; border-radius:6px; cursor:pointer; color:#0B266E; transition:opacity 0.2s;" onmouseover="this.style.opacity='0.7'" onmouseout="this.style.opacity='1'" title="Edit Anggota Kelompok {{ $groupName }}">
                                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"/></svg>
                                  </button>
                              </div>
                          @endforeach
                      </div>
                  @else
                      <div style="padding:48px 24px; text-align:center; color:#666D80; font-size:14px; border:1px dashed #DFE1E7; border-radius:12px; background:#FAFAFA;">
                          <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#A4ABB8" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M9 3v18"/><path d="M15 3v18"/><path d="M3 9h18"/><path d="M3 15h18"/></svg>
                          Kelompok belum tersedia
                      </div>
                  @endif

            <div class="mp-grouping-action-bar">
            @if($hasDraft)
                    <form action="{{ route('eoffice.manprak.koor.praktikan.discard-draft') }}" method="POST" onsubmit="return confirm('Batalkan draft? Pembagian aktif tidak akan berubah.');">
                        @csrf
                        <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                        <button type="submit" class="mp-btn secondary md">Batalkan Draft</button>
                    </form>
                    <form action="{{ route('eoffice.manprak.koor.praktikan.apply-plot') }}" method="POST" onsubmit="return confirm('Terapkan draft ini sebagai pembagian aktif?');">
                        @csrf
                        <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                        <button type="submit" class="mp-btn primary md" @disabled(!empty($draftErrors))>Terapkan Pembagian</button>
                    </form>
            @endif

            @if(!$hasDraft && $praktikansSemua->contains(fn($p) => filled($p->kelompok) || filled($p->shift)))
            <div class="mp-grouping-reset">
                <form action="{{ route('eoffice.manprak.koor.praktikan.reset-plot') }}" method="POST" onsubmit="return confirm('Data mahasiswa tidak akan hilang, hanya pembagian kelompok dan shiftnya saja yang direset menjadi kosong.');">
                            @csrf
                            <input type="hidden" name="praktikum_id" value="{{ $praktikum->id }}">
                            <button type="submit" class="mp-btn secondary md mp-grouping-reset-button" aria-label="Hapus Kelompok &amp; Shift"><x-eoffice::manajemen-praktikum.ui.icon name="trash" :size="14" /><span>Hapus Kelompok &amp; Shift</span></button>
                        </form>
            </div>
            @endif
            </div>
        </div>
    </div>


    @endif
    {{-- MODAL SUB: EDIT ANGGOTA KELOMPOK                      --}}
    {{-- â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€â”€ --}}
    <template x-teleport="body">
        <div x-show="showEditModal" x-cloak @keydown.escape.window="closeEditModal()"
             class="mp-enrollment-overlay fixed inset-0 z-60 flex items-center justify-center overflow-y-auto p-4"
             aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div x-show="showEditModal" x-transition.opacity
                 class="absolute inset-0 bg-[#0D0D12]/50"
                 aria-hidden="true" @click="closeEditModal()"></div>
            <div x-show="showEditModal"
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 translate-y-3 scale-95"
                 x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                 x-transition:leave-end="opacity-0 translate-y-3 scale-95"
                 class="mp-enrollment-dialog mp-group-members-dialog relative z-10 w-full max-w-xl max-h-[90vh] overflow-hidden rounded-2xl bg-white text-left shadow-xl flex flex-col">
                
                {{-- Header --}}
                <div class="px-6 py-4 border-b border-[#DFE1E7] shrink-0 bg-white">
                    <div id="modal-title" style="font-weight:700; font-size:16px; color:#0D0D12;" x-text="'Pilih Anggota Kelompok ' + activeKelompok"></div>
                    <div style="font-size:12px; color:#666D80; margin-block-start:2px;">Anggota dari kelompok lain dapat langsung dipindahkan ke kelompok ini.</div>
                </div>

                {{-- Filter --}}
                <div style="padding:16px 24px; border-block-end:1px solid #DFE1E7;">
                    <div style="display:grid;grid-template-columns:minmax(0,1fr);gap:12px;">
                        <div>
                            <label for="group-member-search" class="block text-[12px] font-semibold text-[#353849] mb-1">Nama Mahasiswa</label>
                            <input id="group-member-search" type="text" x-model="searchQuery" @click="suggestionsOpen=true" @keydown.arrow-down.prevent="suggestionsOpen=true" @input="suggestionsOpen=true" @keydown.escape.stop="suggestionsOpen=false" placeholder="Cari nama atau NIM..." class="mp-input" style="inline-size:100%;" :aria-expanded="suggestionsOpen" aria-controls="group-member-suggestions" autocomplete="off">
                        </div>
                    </div>
                </div>
                
                {{-- Daftar Mahasiswa --}}
                <div style="flex:1;min-block-size:0;position:relative;padding:8px 24px;">
                  <div id="group-member-suggestions" x-show="suggestionsOpen" x-cloak
                       x-transition:enter="transition ease-out duration-200"
                       x-transition:enter-start="opacity-0 -translate-y-1"
                       x-transition:enter-end="opacity-100 translate-y-0"
                       x-transition:leave="transition ease-in duration-150"
                       x-transition:leave-start="opacity-100 translate-y-0"
                       x-transition:leave-end="opacity-0 -translate-y-1"
                       @click.outside="if($event.target.id !== 'group-member-search') suggestionsOpen=false"
                       style="display:none;position:absolute;inset-block-start:0;inset-inline-start:24px;inset-inline-end:24px;z-index:30;background:#fff;max-block-size:216px;overflow-y:auto;overscroll-behavior:contain;border:1px solid #DFE1E7;border-radius:10px;box-shadow:0 8px 24px #0D0D1214;">
                    <template x-for="section in availableSections" :key="section.key">
                        <div>
                            <template x-for="p in section.items" :key="section.key + '-' + p.id">
                                <label class="mp-group-member group cursor-pointer" tabindex="0" @keydown.space.prevent="$el.querySelector('input').click()" style="align-items:center; gap:12px; min-block-size:72px;box-sizing:border-box;padding:10px 12px; border-radius:8px; transition:background 0.2s;" onmouseover="this.style.background='#F0F1F4'" onmouseout="this.style.background='transparent'">
                                    <div class="relative flex items-center justify-center cursor-pointer">
                                          <input type="checkbox" :value="p.id" x-model="selectedMembers" class="hidden">
                                          <div class="w-5 h-5 rounded-md border-[1.5px] transition-all flex items-center justify-center group-hover:border-[#A4ABB8]"
                                               :class="selectedMembers.includes(p.id) || selectedMembers.includes(p.id.toString()) ? 'bg-[#0B266E] border-[#0B266E]' : 'bg-white border-[#DFE1E7]'">
                                              <svg class="w-3.5 h-3.5 text-white transition-opacity" 
                                                   :class="selectedMembers.includes(p.id) || selectedMembers.includes(p.id.toString()) ? 'opacity-100' : 'opacity-0'" 
                                                   viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                                  <polyline points="20 6 9 17 4 12"></polyline>
                                              </svg>
                                          </div>
                                      </div>
                                    <div class="mp-av yellow" style="inline-size:32px;block-size:32px;font-size:12px;" x-text="p.inisial"></div>
                                    <div style="flex:1;min-inline-size:0;">
                                        <div style="font-weight:600; color:#353849; font-size:13px;overflow-wrap:anywhere;" :title="p.nama" x-text="p.nama"></div>
                                        <div style="font-size:12px; color:#666D80; " x-text="p.nim"></div>
                                    </div>
                                    <span class="mp-badge sm" :class="selectedMembers.some(id => String(id) === String(p.id)) || p.kel ? 'neutral' : 'error'" style="flex-shrink:0;" x-text="selectedMembers.some(id => String(id) === String(p.id)) ? 'Kelompok ' + activeKelompok : (p.kel ? 'Kelompok ' + p.kel : 'Belum ada kelompok')"></span>
                                </label>
                            </template>
                        </div>
                    </template>
                    <p x-show="availableSections.length === 0" style="padding:16px;font-size:12px;color:#666D80;">Tidak ada mahasiswa yang sesuai.</p>
                  </div>

                  <div style="max-block-size:40vh;min-block-size:min(216px,40vh);overflow-y:auto;overscroll-behavior:contain;">
                    <div style="font-size:12px; color:#A4ABB8; margin:8px 0; font-weight:600;">ANGGOTA KELOMPOK (<span x-text="memberPraktikans.length"></span>)</div>
                    
                    <template x-for="p in memberPraktikans" :key="p.id">
                        <label class="mp-group-member group" tabindex="0" @keydown.space.prevent="$el.querySelector('input').click()" style="align-items:center; gap:12px; padding:10px 12px; border-radius:8px; cursor:pointer; transition:background 0.2s;" onmouseover="this.style.background='#F0F1F4'" onmouseout="this.style.background='transparent'">
                            <div class="relative flex items-center justify-center cursor-pointer">
                                  <input type="checkbox" :value="p.id" x-model="selectedMembers" class="hidden">
                                  <div class="w-5 h-5 rounded-md border-[1.5px] transition-all flex items-center justify-center group-hover:border-[#A4ABB8]"
                                       :class="selectedMembers.includes(p.id) || selectedMembers.includes(p.id.toString()) ? 'bg-[#0B266E] border-[#0B266E]' : 'bg-white border-[#DFE1E7]'">
                                              <svg class="w-3.5 h-3.5 text-white transition-opacity" 
                                                   :class="selectedMembers.includes(p.id) || selectedMembers.includes(p.id.toString()) ? 'opacity-100' : 'opacity-0'" 
                                                   viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                                                  <polyline points="20 6 9 17 4 12"></polyline>
                                              </svg>
                                  </div>
                              </div>
                            <div class="mp-av yellow" style="inline-size:32px;block-size:32px;font-size:12px;" x-text="p.inisial"></div>
                            <div style="flex:1;min-inline-size:0;overflow-wrap:anywhere;">
                                <div style="font-weight:600; color:#0D0D12; font-size:13px;" x-text="p.nama"></div>
                                <div style="font-size:12px; color:#666D80; " x-text="p.nim"></div>
                            </div>
                            <div class="mp-group-member-badge" x-show="p.kel === activeKelompok" style="font-size:11px; background:#ECFDF5; color:#059669; padding:2px 8px; border-radius:4px; font-weight:600;">Anggota</div>
                            <div class="mp-group-member-badge" x-show="p.kel === null || p.kel === ''" style="font-size:11px; background:#FEF2F2; color:#DC2626; padding:2px 8px; border-radius:4px; font-weight:600;">Kosong</div>
                        </label>
                    </template>
                    <div x-show="memberPraktikans.length === 0" style="padding:32px; text-align:center; color:#666D80; font-size:13px;">
                          <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="#A4ABB8" stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;"><path d="M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                          <span x-show="searchQuery === ''">Kelompok <span x-text="activeKelompok"></span> belum memiliki anggota.</span>
                          <span x-show="searchQuery !== ''">Kelompok <span x-text="activeKelompok"></span> belum memiliki anggota dengan nama tersebut.</span>
                      </div>
                </div>

                  </div>
                {{-- Footer --}}
                <div class="mp-modal-footer mp-modal-footer-split" style="border-radius:0 0 12px 12px;">
                    <div style="font-size:13px; font-weight:600; color:#0D0D12;">
                        <span style="color:#0D0D12;font-size:12px;font-weight:600;" x-text="memberRecommendation"></span>
                    </div>
                    <div class="mp-modal-actions" style="display:flex; gap:8px;">
                        <button @click="closeEditModal()" type="button" class="mp-btn secondary sm" style="color:#353849;">Batal</button>
                        <button @click="saveMembers()" :disabled="isSaving || activeShift.trim() === ''" type="button" class="mp-btn primary sm" style="min-inline-size: 90px; justify-content: center; background:#0B266E; border-color:#0B266E;">
                            <span x-show="!isSaving">Simpan</span>
                            <span x-show="isSaving">Menyimpan...</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>

</div>

<script type="application/json" id="manajemen-kelompok-config">{!! json_encode([
    'praktikans' => $praktikansSemuaJSON,
    'groupCount' => $draftGroups->count(),
    'csrf' => csrf_token(),
    'saveUrl' => route('eoffice.manprak.koor.praktikan.save-group-members'),
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

<script>
    document.addEventListener('alpine:init', () => {
        const kelompokConfig = JSON.parse(document.getElementById('manajemen-kelompok-config').textContent);

        Alpine.data('manajemenKelompok', () => ({
            showMainModal: false,
            showEditModal: false,
            activeKelompok: '',
            activeShift: '',
            searchQuery: '',
            suggestionsOpen: false,
            isSaving: false,
            selectedMembers: [],
            allPraktikans: kelompokConfig.praktikans,
            groupCount: Number(kelompokConfig.groupCount || 0),

            get memberRecommendation() {
                if (this.groupCount < 1 || this.allPraktikans.length === 0) return 'Rekomendasi: — anggota';
                const average = this.allPraktikans.length / this.groupCount;
                const lower = Math.floor(average);
                const upper = Math.ceil(average);
                return `Rekomendasi: ${lower === upper ? lower : lower + '–' + upper} anggota`;
            },
            
            get unassignedCount() {
                return this.allPraktikans.filter(p => p.kel === null || p.kel === '').length;
            },

            matchesSearch(p) {
                let q = this.searchQuery.toLowerCase();
                return q === '' || p.nama.toLowerCase().includes(q) || p.nim.toLowerCase().includes(q);
            },

            get availableSections() {
                const hasGroup = p => String(p.kel ?? '').trim() !== '';
                const items = this.allPraktikans.filter(p => this.matchesSearch(p))
                    .sort((a, b) => Number(hasGroup(a)) - Number(hasGroup(b)));
                return items.length ? [{key: 'students', items}] : [];
            },

            get memberPraktikans() {
                return this.allPraktikans.filter(p => {
                    return this.selectedMembers.some(id => String(id) === String(p.id));
                });
            },

            openMainModal() {
                this.showMainModal = true;
            },
            closeMainModal() {
                this.showMainModal = false;
            },
            
            openEditModal(kel, shift) {
                this.activeKelompok = kel.toString();
                this.activeShift = shift.toString();
                this.searchQuery = '';
                this.suggestionsOpen = false;
                
                // Pre-fill checkboxes based on current members of this group
                this.selectedMembers = this.allPraktikans
                    .filter(p => p.kel === this.activeKelompok)
                    .map(p => p.id);
                    
                this.showEditModal = true;
            },
            closeEditModal() {
                this.showEditModal = false;
            },
            
            saveMembers() {
                this.isSaving = true;
                let formData = new FormData();
                formData.append('_token', kelompokConfig.csrf);
                formData.append('praktikum_id', '{{ $praktikum->id }}');
                formData.append('kelompok', this.activeKelompok);
                formData.append('shift', this.activeShift);
                
                this.selectedMembers.forEach(id => {
                    formData.append('members[]', id);
                });
                
                fetch(kelompokConfig.saveUrl, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                .then(r => r.json())
                .then(res => {
                    if(res.success) {
                        window.location.reload();
                    } else {
                        alert('Gagal menyimpan. Pastikan data valid.');
                        this.isSaving = false;
                    }
                })
                .catch(() => {
                    alert('Terjadi kesalahan jaringan.');
                    this.isSaving = false;
                });
            }
        }))
    })
</script>

@endif

</x-eoffice::manajemen-praktikum.layout>

