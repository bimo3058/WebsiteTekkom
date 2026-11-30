<x-eoffice::manajemen-praktikum.layout contentClass="mp-assessment-page" :breadcrumbPraktikum="$praktikum ?? null" pageTitle="Absensi &amp; Nilai">

    {{-- Header --}}
    <div x-data="{ 
            bobot_tp: {{ $modul->praktikum?->bobot_tp ?? 10 }},
            bobot_praktikum: {{ $modul->praktikum?->bobot_praktikum ?? 30 }},
            bobot_laporan: {{ $modul->praktikum?->bobot_laporan ?? 30 }},
            bobot_responsi: {{ $modul->praktikum?->bobot_responsi ?? 30 }}
        }">
    <div class="mp-page-header">
        <div>
            <div style="display:flex;align-items:center;gap:8px;margin-block-end:4px;">
                <h1 class="mp-page-title">Absensi &amp; Nilai — {{ $modul->nama }}</h1>
                <span class="mp-badge success sm"><span class="dot"></span>Asisten Praktikum</span>
            </div>
            <p class="mp-page-sub">{{ $modul->praktikum?->nama }} · {{ $praktikans->count() }} praktikan</p>
        </div>
        <div class="mp-page-actions">
            <a href="{{ route('eoffice.manprak.asprak.absensi.index') }}" class="mp-btn secondary md"
                style="text-decoration:none;">Kembali</a>
        </div>
    </div>

    {{-- Pilih Modul --}}
    <div class="sec-head">
        <span class="sec-bar"></span>
        <span class="sec-title">Pilih Modul</span>
        <span class="sec-rule"></span>
    </div>

    <div class="flex gap-2 flex-wrap shrink-0">
        @foreach($moduls as $m)
            <a href="{{ route('eoffice.manprak.asprak.absensi.show', $m->id) }}"
                class="{{ $m->id === $modul->id ? 'mp-btn primary md' : 'mp-btn secondary md' }}"
                style="text-decoration:none;">{{ $m->nama }}</a>
        @endforeach
    </div>

    @php
        $kelompoks = $praktikans->pluck('kelompok')->filter()->unique()->sort()->values();
        $shifts = $praktikans->pluck('shift')->filter()->unique()->sort()->values();
    @endphp

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="mp-flash mp-flash-success shrink-0" style="margin-block-start:24px;">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                stroke-linecap="round">
                <polyline points="20 6 9 17 4 12" />
            </svg>
            {{ session('success') }}
        </div>
    @endif

    <div class="mp-card shrink-0"
        style="margin-block-start:24px;margin-block-end:24px;padding:14px 20px;background:#EFF6FF;border-inline-start:3px solid #3B82F6;">
        <p style="font-size:12px;color:#1E3A8A;margin:0;line-height:1.6;">
            <strong>Informasi:</strong> Kehadiran dan Nilai kini digabung dalam satu tabel untuk mempermudah monitoring.
            Kolom Nilai (Tugas Pendahuluan, Praktikum, {{ $praktikum->laporanLabel() }}, Responsi) akan otomatis aktif jika mahasiswa ditandai
            <strong>Hadir</strong>.
            Nilai yang diinput di sini akan tersinkronisasi dua arah dengan form tugas di menu <em>Lihat
                Pengumpulan</em>.
        </p>
    </div>

    {{-- Single Form for Absensi & Nilai --}}
    <form method="POST" action="{{ route('eoffice.manprak.asprak.absensi.store', $modul->id) }}"
        class="mp-card shrink-0" x-data="{ search: '', kelompok: '', shift: '' }">
        @csrf
        <div class="mp-card-header"
            style="position:sticky;inset-inline-start:0; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; z-index:20;">
            <div style="display:flex;align-items:center;gap:12px;">
                <label style="font-size:12px;font-weight:600;color:#353849;">Tanggal Praktikum</label>
                <input type="date" name="tanggal" value="{{ date('Y-m-d') }}" required class="mp-input">
            </div>

            <div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap;">
                <input type="text" x-model="search" placeholder="Cari nama atau NIM..." class="mp-input"
                    style="padding:6px 10px; font-size:13px; inline-size:200px;">

                {{-- Combobox Kelompok --}}
                <div x-data="{
                    open: false,
                    searchStr: '',
                    options: {{ json_encode($kelompoks) }},
                    get filtered() {
                        return this.searchStr === '' 
                            ? this.options 
                            : this.options.filter(o => o.toLowerCase().includes(this.searchStr.toLowerCase()))
                    },
                    selectOption(opt) {
                        kelompok = opt;
                        this.searchStr = '';
                        this.open = false;
                    }
                }" class="relative" @click.away="open = false" @keydown.escape.stop="open=false;$el.querySelector('[role=button]').focus()">
                    <div role="button" tabindex="0" :aria-expanded="open" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" class="mp-input flex items-center justify-between cursor-pointer"
                        style="padding:6px 10px; font-size:13px; inline-size:150px; background:#fff;"
                        @click="open = !open; if(open) $nextTick(() => $refs.searchKel.focus())">
                        <span x-text="kelompok === '' ? 'Semua Kelompok' : kelompok" class="truncate"
                            :style="kelompok === '' ? 'color:#808897' : 'color:#0D0D12; font-weight:500;'"></span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#666D80" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            :style="open ? 'transform:rotate(180deg)' : ''" style="transition:transform 0.2s;">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </div>

                    <div x-show="open" x-transition
                        class="absolute z-50 mt-1 w-full bg-white border border-[#DFE1E7] rounded-lg shadow-lg"
                        style="display: none; max-block-size: 250px; display:flex; flex-direction:column; overflow:hidden;">
                        <div style="padding: 8px; border-block-end: 1px solid #EDF0F4; background:#F9FAFB;">
                            <input x-ref="searchKel" type="text" x-model="searchStr" placeholder="Cari kelompok..."
                                class="mp-input"
                                style="padding: 6px 10px; font-size:12px; inline-size:100%; border-color:#DFE1E7; box-shadow:none;">
                        </div>
                        <div style="overflow-y:auto; flex:1; max-block-size: 200px;">
                            <div role="button" tabindex="0" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" @click="selectOption('')"
                                class="px-3 py-2 text-[13px] cursor-pointer transition-colors"
                                :style="kelompok === '' ? 'background:#EAF0FA; color:#0D1D53; font-weight:600;' : 'color:#353849;'"
                                onmouseover="if(kelompok !== '') this.style.background='#F6F8FA'"
                                onmouseout="if(kelompok !== '') this.style.background='transparent'">
                                Semua Kelompok
                            </div>
                            <template x-for="opt in filtered" :key="opt">
                                <div role="button" tabindex="0" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" @click="selectOption(opt)"
                                    class="px-3 py-2 text-[13px] cursor-pointer transition-colors"
                                    :style="kelompok === opt ? 'background:#EAF0FA; color:#0D1D53; font-weight:600;' : 'color:#353849;'"
                                    onmouseover="if(kelompok !== opt) this.style.background='#F6F8FA'"
                                    onmouseout="if(kelompok !== opt) this.style.background='transparent'" x-text="opt">
                                </div>
                            </template>
                            <div x-show="filtered.length === 0" class="px-3 py-3 text-[12px] text-center"
                                style="color:#A4ABB8;">
                                Hasil Tidak Ditemukan
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Combobox Shift --}}
                <div x-data="{
                    open: false,
                    searchStr: '',
                    options: {{ json_encode($shifts) }},
                    get filtered() {
                        return this.searchStr === '' 
                            ? this.options 
                            : this.options.filter(o => o.toLowerCase().includes(this.searchStr.toLowerCase()))
                    },
                    selectOption(opt) {
                        shift = opt;
                        this.searchStr = '';
                        this.open = false;
                    }
                }" class="relative" @click.away="open = false" @keydown.escape.stop="open=false;$el.querySelector('[role=button]').focus()">
                    <div role="button" tabindex="0" :aria-expanded="open" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" class="mp-input flex items-center justify-between cursor-pointer"
                        style="padding:6px 10px; font-size:13px; inline-size:150px; background:#fff;"
                        @click="open = !open; if(open) $nextTick(() => $refs.searchShf.focus())">
                        <span x-text="shift === '' ? 'Semua Shift' : shift" class="truncate"
                            :style="shift === '' ? 'color:#808897' : 'color:#0D0D12; font-weight:500;'"></span>
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#666D80" stroke-width="2"
                            stroke-linecap="round" stroke-linejoin="round"
                            :style="open ? 'transform:rotate(180deg)' : ''" style="transition:transform 0.2s;">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </div>

                    <div x-show="open" x-transition
                        class="absolute z-50 mt-1 w-full bg-white border border-[#DFE1E7] rounded-lg shadow-lg"
                        style="display: none; max-block-size: 250px; display:flex; flex-direction:column; overflow:hidden;">
                        <div style="padding: 8px; border-block-end: 1px solid #EDF0F4; background:#F9FAFB;">
                            <input x-ref="searchShf" type="text" x-model="searchStr" placeholder="Cari shift..."
                                class="mp-input"
                                style="padding: 6px 10px; font-size:12px; inline-size:100%; border-color:#DFE1E7; box-shadow:none;">
                        </div>
                        <div style="overflow-y:auto; flex:1; max-block-size: 200px;">
                            <div role="button" tabindex="0" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" @click="selectOption('')"
                                class="px-3 py-2 text-[13px] cursor-pointer transition-colors"
                                :style="shift === '' ? 'background:#EAF0FA; color:#0D1D53; font-weight:600;' : 'color:#353849;'"
                                onmouseover="if(shift !== '') this.style.background='#F6F8FA'"
                                onmouseout="if(shift !== '') this.style.background='transparent'">
                                Semua Shift
                            </div>
                            <template x-for="opt in filtered" :key="opt">
                                <div role="button" tabindex="0" @keydown.enter.prevent="$el.click()" @keydown.space.prevent="$el.click()" @click="selectOption(opt)"
                                    class="px-3 py-2 text-[13px] cursor-pointer transition-colors"
                                    :style="shift === opt ? 'background:#EAF0FA; color:#0D1D53; font-weight:600;' : 'color:#353849;'"
                                    onmouseover="if(shift !== opt) this.style.background='#F6F8FA'"
                                    onmouseout="if(shift !== opt) this.style.background='transparent'" x-text="opt">
                                </div>
                            </template>
                            <div x-show="filtered.length === 0" class="px-3 py-3 text-[12px] text-center"
                                style="color:#A4ABB8;">
                                Hasil Tidak Ditemukan
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" class="mp-btn primary md">Simpan Semua (Absensi &amp; Nilai)</button>
            </div>
        </div>

        <div style="overflow-x:auto; padding-block-end: 24px;">
            <table class="mp-table" style="min-inline-size: 1400px; font-family: 'Inter', sans-serif;">
                <thead>
                    <tr style="background:#F9FAFB;">
                                            @include('eoffice::manajemen-praktikum.partials.module-extra-headers', ['extraMode'=>'asprak-show'])
                        <th class="mp-th text-left"
                            style="padding:10px 16px;inline-size:40px;position:sticky;inset-inline-start:0;background:#F9FAFB;z-index:2;">NO
                        </th>
                        <th class="mp-th text-left"
                            style="padding:10px 16px;min-inline-size:200px;position:sticky;inset-inline-start:40px;background:#F9FAFB;z-index:2;border-inline-end:1px solid #DFE1E7;">
                            NAMA MAHASISWA</th>
                        <th class="mp-th text-center"
                            style="padding:10px 16px;inline-size:90px;border-inline-end:1px solid #DFE1E7;">KELOMPOK</th>
                        <th class="mp-th text-center"
                            style="padding:10px 16px;inline-size:70px;border-inline-end:1px solid #DFE1E7;">Shift</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:60px;">Hadir</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:60px;">Izin</th>
                        <th class="mp-th text-center"
                            style="padding:10px 16px;inline-size:60px;border-inline-end:1px solid #DFE1E7;">Alpha</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:110px;background:#EAF0FA;">
                            Tugas Pendahuluan</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:110px;background:#F0FDF4;">
                            Praktikum</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:110px;background:#FEF9C3;">{{ $praktikum->laporanLabel() }}
                        </th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:110px;background:#FFF7ED;">Responsi
                        </th>
                        <th class="mp-th text-left"
                            style="padding:10px 16px;min-inline-size:180px;border-inline-start:1px solid #DFE1E7;">Keterangan</th>
                        <th class="mp-th text-center" style="padding:10px 16px;inline-size:110px;border-inline-start:1px solid #DFE1E7;">Rata-Rata</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($praktikans as $idx => $p)
                        @php
                            $row = $absensi[$p->id] ?? null;
                            $status = $row?->status ?? '';

                            $njMap = $nilaiJenis[$p->id] ?? collect();
                            $nilaiTP = $njMap['tugas_pendahuluan']->nilai ?? null;
                            $nilaiPrak = $njMap['praktikum']->nilai ?? null;
                            $nilaiLap = $njMap['laporan']->nilai ?? null;
                            $nilaiResp = $njMap['responsi']->nilai ?? null;
                        @endphp

                        {{-- Alpine scope to handle disabled states reactively and search filter --}}
                        <tr class="mp-tr group" style="border-block-end:1px solid #DFE1E7;"
                            x-data="{ 
extras: {{ json_encode(collect($praktikum->komponen_modul ?? [])->mapWithKeys(fn($c)=>[$c['id']=>$njMap[$c['id']]->nilai ?? ''])->all()) }},
                                status: '{{ $status }}', 
                                name: '{{ addslashes(strtolower($p->user?->name ?? '')) }}', 
                                nim: '{{ addslashes(strtolower($p->user?->student?->student_number ?? $p->user?->email ?? '')) }}', 
                                kel: '{{ addslashes($p->kelompok ?? '') }}', 
                                shf: '{{ addslashes($p->shift ?? '') }}',
                                tp: '{{ $nilaiTP !== null ? number_format($nilaiTP, 0) : '' }}',
                                prak: '{{ $nilaiPrak !== null ? number_format($nilaiPrak, 0) : '' }}',
                                lap: '{{ $nilaiLap !== null ? number_format($nilaiLap, 0) : '' }}',
                                resp: '{{ $nilaiResp !== null ? number_format($nilaiResp, 0) : '' }}'
                            }"
                            x-show="(search === '' || name.includes(search.toLowerCase()) || nim.includes(search.toLowerCase())) && (kelompok === '' || kelompok === kel) && (shift === '' || shift === shf)">
                            <td class="group-hover:brightness-95 transition-all"
                                style="padding:12px 16px;font-size:12px;color:#A4ABB8;font-weight:600;position:sticky;inset-inline-start:0;background:#FFF;z-index:1;">
                                {{ $idx + 1 }}
                            </td>
                            <td class="group-hover:brightness-95 transition-all"
                                style="padding:12px 16px;position:sticky;inset-inline-start:40px;background:#FFF;z-index:1;border-inline-end:1px solid #DFE1E7;">
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div class="mp-av yellow" style="flex-shrink:0;">
                                        {{ strtoupper(substr($p->user?->name ?? 'M', 0, 2)) }}</div>
                                    <div style="min-inline-size:0;">
                                        <div
                                            style="font-weight:600;color:#0D0D12;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">
                                            {{ $p->user?->name ?? '-' }}</div>
                                        <div style="font-size:11px;color:#666D80;">
                                            {{ $p->user?->student?->student_number ?? '-' }}</div>
                                    </div>
                                </div>
                            </td>

                            {{-- KELOMPOK COLUMN --}}
                            <td class="group-hover:bg-gray-50 transition-all"
                                style="padding:12px 16px;text-align:center;vertical-align:middle;border-inline-end:1px solid #DFE1E7;font-size:15px;font-weight:700;color:#0D0D12;">
                                @if($p->kelompok) {{ $p->kelompok }} @else <span
                                style="font-size:11px;color:#A4ABB8;font-weight:normal;">—</span> @endif
                            </td>

                            {{-- SHIFT COLUMN --}}
                            <td class="group-hover:bg-gray-50 transition-all"
                                style="padding:12px 16px;text-align:center;vertical-align:middle;border-inline-end:1px solid #DFE1E7;font-size:15px;font-weight:700;color:#0D0D12;">
                                @if($p->shift) {{ $p->shift }} @else <span
                                style="font-size:11px;color:#A4ABB8;font-weight:normal;">—</span> @endif
                            </td>

                            {{-- Kehadiran Radios --}}
                            <td class="group-hover:bg-gray-50 transition-all" style="padding:12px 16px;text-align:center;vertical-align:middle;">
                                <input type="radio" name="absensi[{{ $p->id }}][status]" value="hadir" x-model="status"
                                    style="accent-color:#10B981;cursor:pointer;inline-size:18px;block-size:18px;">
                            </td>
                            <td class="group-hover:bg-gray-50 transition-all" style="padding:12px 16px;text-align:center;vertical-align:middle;">
                                <input type="radio" name="absensi[{{ $p->id }}][status]" value="izin" x-model="status"
                                    style="accent-color:#3B82F6;cursor:pointer;inline-size:18px;block-size:18px;">
                            </td>
                            <td class="group-hover:bg-gray-50 transition-all"
                                style="padding:12px 16px;text-align:center;vertical-align:middle;border-inline-end:1px solid #DFE1E7;">
                                <input type="radio" name="absensi[{{ $p->id }}][status]" value="tidak_hadir"
                                    x-model="status" style="accent-color:#EF4444;cursor:pointer;inline-size:18px;block-size:18px;">
                            </td>

                            {{-- Tugas Pendahuluan --}}
                            <td class="mp-grade-history-cell group-hover:brightness-95 transition-all" style="position:relative;padding-inline-end:32px!important;padding:8px 12px;text-align:center;vertical-align:middle;"
                                :style="status === 'hadir' ? 'background:#EAF0FA;' : 'background:#F1F5F9;'">
                                <input type="number" name="nilai[{{ $p->id }}][tugas_pendahuluan]"
                                    x-model="tp" min="0" max="100" step="1"
                                    x-bind:disabled="status !== 'hadir'" :placeholder="status === 'hadir' ? '0–100' : '—'"
                                    class="mp-input" style="inline-size:80px;text-align:center;font-size:13px;font-weight:600;color:#0D0D12;"
                                    :style="status === 'hadir' ? 'border-color:#C7D2FE;background:#FFF;' : 'border-color:#E2E8F0;background:#F8FAFC;'">
                            <x-eoffice::manajemen-praktikum.ui.module-score-history :module-id="$modul->id" :student-id="$p->id" score-key="tugas_pendahuluan" score-label="Tugas Pendahuluan" :student-name="$p->user?->name ?? 'Mahasiswa'" /></td>

                            {{-- Praktikum (Tugas Pengganti) --}}
                            <td class="mp-grade-history-cell group-hover:brightness-95 transition-all" style="position:relative;padding-inline-end:32px!important;padding:8px 12px;text-align:center;vertical-align:middle;"
                                :style="status === 'hadir' ? 'background:#F0FDF4;' : 'background:#F1F5F9;'">
                                <input type="number" name="nilai[{{ $p->id }}][tugas_pengganti]"
                                    x-model="prak" min="0" max="100" step="1"
                                    x-bind:disabled="status !== 'hadir'" :placeholder="status === 'hadir' ? '0–100' : '—'"
                                    class="mp-input" style="inline-size:80px;text-align:center;font-size:13px;font-weight:600;color:#0D0D12;"
                                    :style="status === 'hadir' ? 'border-color:#BBF7D0;background:#FFF;' : 'border-color:#E2E8F0;background:#F8FAFC;'">
                            <x-eoffice::manajemen-praktikum.ui.module-score-history :module-id="$modul->id" :student-id="$p->id" score-key="tugas_pengganti" score-label="Praktikum" :student-name="$p->user?->name ?? 'Mahasiswa'" /></td>

                            {{-- Laporan --}}
                            <td class="mp-grade-history-cell group-hover:brightness-95 transition-all" style="position:relative;padding-inline-end:32px!important;padding:8px 12px;text-align:center;vertical-align:middle;"
                                :style="status === 'hadir' ? 'background:#FEF9C3;' : 'background:#F1F5F9;'">
                                <input type="number" name="nilai[{{ $p->id }}][laporan]"
                                    x-model="lap" min="0" max="100" step="1"
                                    x-bind:disabled="status !== 'hadir'" :placeholder="status === 'hadir' ? '0–100' : '—'"
                                    class="mp-input" style="inline-size:80px;text-align:center;font-size:13px;font-weight:600;color:#0D0D12;"
                                    :style="status === 'hadir' ? 'border-color:#FEF08A;background:#FFF;' : 'border-color:#E2E8F0;background:#F8FAFC;'">
                                                <x-eoffice::manajemen-praktikum.ui.module-score-history :module-id="$modul->id" :student-id="$p->id" score-key="laporan" :score-label="$praktikum->laporanLabel()" :student-name="$p->user?->name ?? 'Mahasiswa'" /></td>

                            {{-- Responsi --}}
                            <td class="mp-grade-history-cell group-hover:brightness-95 transition-all" style="position:relative;padding-inline-end:32px!important;padding:8px 12px;text-align:center;vertical-align:middle;"
                                :style="status === 'hadir' ? 'background:#FFF7ED;' : 'background:#F1F5F9;'">
                                <input type="number" name="nilai[{{ $p->id }}][responsi]"
                                    x-model="resp" min="0" max="100" step="1"
                                    x-bind:disabled="status !== 'hadir'" :placeholder="status === 'hadir' ? '0–100' : '—'"
                                    class="mp-input" style="inline-size:80px;text-align:center;font-size:13px;font-weight:600;color:#0D0D12;"
                                    :style="status === 'hadir' ? 'border-color:#FED7AA;background:#FFF;' : 'border-color:#E2E8F0;background:#F8FAFC;'">
                            <x-eoffice::manajemen-praktikum.ui.module-score-history :module-id="$modul->id" :student-id="$p->id" score-key="responsi" score-label="Responsi" :student-name="$p->user?->name ?? 'Mahasiswa'" /></td>

                                            @include('eoffice::manajemen-praktikum.partials.module-extra-cells', ['extraMode'=>'asprak-show'])
                            {{-- Keterangan --}}
                            <td class="group-hover:bg-gray-50 transition-all" style="padding:12px 16px;vertical-align:middle;border-inline-start:1px solid #DFE1E7;">
                                <input name="absensi[{{ $p->id }}][keterangan]" value="{{ $row?->keterangan }}"
                                    class="mp-input w-full" style="font-size:12px;padding:6px 8px;min-inline-size:140px;"
                                    placeholder="Opsional (Sakit, dsb)">
                            </td>
                            
                            {{-- RATA-RATA --}}
                            <td class="group-hover:bg-gray-50 transition-all" style="padding:12px 16px;text-align:center;font-weight:700;color:#0D0D12;font-size:13px;border-inline-start:1px solid #DFE1E7;">
                                <span x-text="(() => {
const extraWeights = {{ json_encode(collect($praktikum->komponen_modul ?? [])->pluck('bobot','id')->all()) }};
let totalBobot = Number(bobot_tp || 0) + Number(bobot_praktikum || 0) + Number(bobot_laporan || 0) + Number(bobot_responsi || 0) + Object.values(extraWeights).reduce((sum,w)=>sum+Number(w||0),0);
if (totalBobot !== 100) return '—';
                                    let sum = (parseInt(tp || 0) * (bobot_tp || 0)) + (parseInt(prak || 0) * (bobot_praktikum || 0)) + (parseInt(lap || 0) * (bobot_laporan || 0)) + (parseInt(resp || 0) * (bobot_responsi || 0));
sum += Object.entries(extraWeights).reduce((sum,[key,w])=>sum+Number(extras[key]||0)*Number(w||0),0);
                                    return (sum / totalBobot).toFixed(0);
                                })()"></span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12">
                                <div style="padding:48px;text-align:center;">
                                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#A4ABB8"
                                        stroke-width="1.5" stroke-linecap="round" style="margin:0 auto 12px;display:block;">
                                        <rect x="3" y="4" width="18" height="18" rx="2" />
                                        <path d="M3 10h18M8 2v4M16 2v4" />
                                    </svg>
                                    <div style="font-size:13px;font-weight:500;color:#666D80;">Belum ada praktikan.</div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    </div>
</x-eoffice::manajemen-praktikum.layout>
