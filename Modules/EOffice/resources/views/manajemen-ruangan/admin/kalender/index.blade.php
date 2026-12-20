<x-eoffice::manajemen-ruangan.layout pageTitle="Kalender Ruangan">
    @php
        $bukaInt = (int) substr($jamBuka, 0, 2);
        $tutupInt = (int) substr($jamTutup, 0, 2);
        $jamList = range($bukaInt, max($bukaInt, $tutupInt - 1)); // Dinamis berdasar jam buka/tutup admin

        // Build week days array: Mon-Sun
        $weekDays = [];
        for ($d = 0; $d < 7; $d++) {
            $weekDays[] = $weekStart->copy()->addDays($d);
        }


        // Build absolute events map: [date][ruangan_id] => list of events
        $eventsMap = [];
        $pxPerMinute = 1; // 1 pixel = 1 menit, 1 jam = 60 pixel

        foreach ($bookingsRaw as $b) {
            $tgl = is_string($b->tanggal_pinjam) ? $b->tanggal_pinjam : $b->tanggal_pinjam->format('Y-m-d');
            $eventsMap[$tgl][$b->ruangan_id][] = [
                'id' => 'pm_' . $b->id,
                'status' => $b->status,
                'tujuan' => $b->tujuan ?? '',
                'pengguna' => $b->user->name ?? 'Mahasiswa',
                'user_id' => $b->user_id,
                'telepon' => $b->nomor_telepon ?? '-',
                'jam_mulai' => substr($b->jam_mulai, 0, 5),
                'jam_selesai' => substr($b->jam_selesai, 0, 5),
                'source' => $b->source ?? null,
                'source_label' => $b->source_label ?? 'Peminjaman Langsung',
            ];
        }

        $rutins = collect($internalSchedules)->where('tipe_jadwal', 'rutin');
        $spesifiks = collect($internalSchedules)->where('tipe_jadwal', 'spesifik');

        foreach ([$rutins, $spesifiks] as $scheduleGroup) {
            foreach ($scheduleGroup as $j) {
                if ($j->tipe_jadwal === 'spesifik') {
                    $tgl = \Carbon\Carbon::parse($j->tanggal_spesifik)->format('Y-m-d');
                    $eventsMap[$tgl][$j->ruangan_id][] = [
                        'id' => 'it_' . $j->id,
                        'status' => 'internal',
                        'tipe_jadwal' => 'spesifik',
                        'type' => $j->kategori ?? 'Agenda Internal',
                        'tujuan' => $j->keterangan ?? '',
                        'pengguna' => '-',
                        'telepon' => '-',
                        'jam_mulai' => substr($j->jam_mulai, 0, 5),
                        'jam_selesai' => substr($j->jam_selesai, 0, 5)
                    ];
                } else if ($j->tipe_jadwal === 'rutin') {
                    foreach ($weekDays as $day) {
                        if ($day->dayOfWeekIso == $j->hari) {
                            $tgl = $day->format('Y-m-d');
                            if (!empty($j->tgl_mulai_efektif) && $tgl < $j->tgl_mulai_efektif)
                                continue;
                            if (!empty($j->tgl_selesai_efektif) && $tgl > $j->tgl_selesai_efektif)
                                continue;
                            if (isset($holidays[$tgl]))
                                continue; // Libur Nasional: perkuliahan rutin ditiadakan
                            $eventsMap[$tgl][$j->ruangan_id][] = [
                                'id' => 'it_' . $j->id,
                                'status' => 'internal',
                                'tipe_jadwal' => 'rutin',
                                'type' => $j->kategori ?? 'Jadwal Akademik (Kuliah)',
                                'tujuan' => $j->keterangan ?? '',
                                'pengguna' => '-',
                                'telepon' => '-',
                                'jam_mulai' => substr($j->jam_mulai, 0, 5),
                                'jam_selesai' => substr($j->jam_selesai, 0, 5)
                            ];
                        }
                    }
                }
            }
        }

        // HUKUM MENGALAH (VISUAL OVERRIDE)
        // Menghapus kotak jadwal rutin dari UI jika bertabrakan waktu dengan jadwal spesifik (Blokir Ruangan)
        foreach ($eventsMap as $tgl => &$ruanganEvents) {
            foreach ($ruanganEvents as $rId => &$events) {
                $spesifikEvents = array_filter($events, fn($e) => isset($e['tipe_jadwal']) && $e['tipe_jadwal'] === 'spesifik');
                if (count($spesifikEvents) > 0) {
                    $events = array_filter($events, function ($e) use ($spesifikEvents) {
                        if (!isset($e['tipe_jadwal']) || $e['tipe_jadwal'] !== 'rutin')
                            return true;

                        // Cek apakah waktu rutin ini bertabrakan dengan jadwal spesifik apapun di ruangan dan hari yang sama
                        foreach ($spesifikEvents as $se) {
                            if ($e['jam_mulai'] < $se['jam_selesai'] && $e['jam_selesai'] > $se['jam_mulai']) {
                                return false; // Gusur rutin (jangan di-render ke UI)
                            }
                        }
                        return true;
                    });
                    $events = array_values($events);
                }
            }
        }

        $prevWeek = $weekStart->copy()->subWeek()->format('Y-m-d');
        $nextWeek = $weekStart->copy()->addWeek()->format('Y-m-d');
    @endphp

    {{-- =================== PAGE HEADER =================== --}}
    <div class="mp-page-header">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between w-full gap-3 lg:gap-4">
            <div>
                <h1 class="mp-page-title">Kalender Ruangan</h1>
                <p class="mp-page-sub">Pantau ketersediaan seluruh ruangan dan kelola jadwal secara langsung.</p>
            </div>

            <div class="w-full lg:w-auto flex justify-start lg:justify-end">
                {{-- Room Filter --}}
                <form id="roomFilterForm" method="GET"
                    action="{{ route('eoffice.peminjaman.admin.kalender-global.index') }}" class="w-full sm:w-auto">
                    <input type="hidden" name="week_start" value="{{ $weekStart->format('Y-m-d') }}">

                    <div x-data="{
                            open: false,
                            search: '',
                            activeTab: 'Semua',
                            selectedCat: '{{ request()->get('kategori', 'Semua Kategori') }}',
                            selectedRoomId: '{{ $selectedRoomId }}',
                            selectedRoomName: @js($selectedRoomId ? ($allRuangansDaftar->firstWhere('id', $selectedRoomId)->nama ?? 'Semua Ruangan') : 'Semua Ruangan'),
                            rooms: {{ $allRuangansDaftar->map(fn($r) => ['id' => $r->id, 'nama' => $r->nama, 'kategori' => $r->kategori])->toJson() }},
                            categories: {{ $kategoriList->toJson() }},
                            get displayLabel() {
                                if (this.selectedRoomId && this.selectedRoomName && this.selectedRoomName !== 'Semua Ruangan') {
                                    return this.selectedRoomName;
                                }
                                if (this.selectedCat && this.selectedCat !== 'Semua Kategori' && this.selectedCat !== 'Semua') {
                                    return 'Kategori: ' + this.selectedCat;
                                }
                                return 'Semua Ruangan';
                            },
                            get filteredRooms() {
                                let list = this.rooms;
                                if (this.activeTab !== 'Semua') {
                                    list = list.filter(r => r.kategori === this.activeTab);
                                }
                                if (this.search.trim() !== '') {
                                    const q = this.search.toLowerCase().trim();
                                    list = list.filter(r => r.nama.toLowerCase().includes(q) || (r.kategori && r.kategori.toLowerCase().includes(q)));
                                }
                                return list;
                            },
                            selectCat(cat) {
                                this.selectedCat = cat;
                                this.selectedRoomId = '';
                                this.selectedRoomName = (cat === 'Semua' || cat === 'Semua Kategori') ? 'Semua Ruangan' : 'Semua ' + cat;
                                $refs.ruanganInput.value = '';
                                $refs.kategoriInput.value = (cat === 'Semua' ? 'Semua Kategori' : cat);
                                this.open = false;
                                document.getElementById('roomFilterForm').submit();
                            },
                            selectRoom(id, name, cat) {
                                this.selectedRoomId = id;
                                this.selectedRoomName = name;
                                this.selectedCat = cat || this.selectedCat;
                                $refs.ruanganInput.value = id;
                                $refs.kategoriInput.value = this.selectedCat;
                                this.open = false;
                                document.getElementById('roomFilterForm').submit();
                            },
                            init() {
                                if (this.selectedRoomId !== '') {
                                    let currentRoom = this.rooms.find(r => r.id == this.selectedRoomId);
                                    if (currentRoom && currentRoom.kategori) {
                                        this.selectedCat = currentRoom.kategori;
                                        this.activeTab = currentRoom.kategori;
                                        $refs.kategoriInput.value = currentRoom.kategori;
                                    }
                                } else if (this.selectedCat && this.selectedCat !== 'Semua Kategori' && this.selectedCat !== 'Semua') {
                                    this.activeTab = this.selectedCat;
                                }
                            }
                        }" class="relative w-full sm:w-auto" @click.away="open = false"
                        @keydown.escape.window="open = false">

                        <input type="hidden" name="ruangan_id" x-ref="ruanganInput" :value="selectedRoomId">
                        <input type="hidden" name="kategori" x-ref="kategoriInput" :value="selectedCat">

                        <!-- Trigger Button -->
                        <button type="button"
                            @click="open = !open; if(open && window.innerWidth >= 768 && window.matchMedia('(pointer: fine)').matches) { $nextTick(() => $refs.searchInput && $refs.searchInput.focus()); }"
                            class="w-full sm:w-64 lg:w-72 flex items-center justify-between gap-2.5 px-3 py-1.5 text-[13px] text-slate-800 font-semibold bg-white border border-slate-200 rounded-lg hover:bg-slate-50 hover:border-slate-300 focus:outline-none focus:ring-2 focus:ring-[#0B266E]/20 shadow-sm transition-all cursor-pointer">
                            <span x-text="displayLabel" class="truncate font-semibold"></span>
                            <svg class="w-4 h-4 text-slate-400 transition-transform duration-200 shrink-0"
                                :class="{'rotate-180': open}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>

                        <!-- Combobox Popover -->
                        <div x-show="open" x-cloak x-transition:enter="transition ease-out duration-100"
                            x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
                            x-transition:leave="transition ease-in duration-75"
                            x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                            class="absolute left-0 top-full mt-1.5 w-full bg-white border border-slate-200 rounded-xl shadow-xl z-50 p-2.5 text-left"
                            style="display: none;">

                            <!-- Search Input (Formal, No Icons) -->
                            <div class="relative mb-2">
                                <input type="text" x-ref="searchInput" x-model="search"
                                    placeholder="Cari nama ruangan..."
                                    class="w-full pl-3 pr-7 py-1.5 text-[12px] bg-slate-50 border border-slate-200 rounded-lg focus:bg-white focus:outline-none focus:ring-1 focus:ring-[#0B266E] focus:border-[#0B266E] text-slate-800 placeholder-slate-400 transition-all">
                                <button x-show="search.length > 0" @click="search = ''; $refs.searchInput.focus()"
                                    type="button"
                                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs">
                                    &#x2715;
                                </button>
                            </div>

                            <!-- Category Filter Tabs / Pills -->
                            <div
                                class="flex items-center gap-1 overflow-x-auto pb-1.5 mb-1.5 border-b border-slate-100 text-[11px] [scrollbar-width:none] [-ms-overflow-style:none] [&::-webkit-scrollbar]:hidden">
                                <button type="button" @click="activeTab = 'Semua'"
                                    class="px-2.5 py-1 rounded-md transition-colors cursor-pointer shrink-0"
                                    :class="activeTab === 'Semua' ? 'bg-[#0B266E] text-white font-semibold' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                                    Semua
                                </button>
                                <template x-for="cat in categories" :key="cat">
                                    <button type="button" @click="activeTab = cat"
                                        class="px-2.5 py-1 rounded-md transition-colors cursor-pointer shrink-0"
                                        :class="activeTab === cat ? 'bg-[#0B266E] text-white font-semibold' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                        x-text="cat">
                                    </button>
                                </template>
                            </div>

                            <!-- Macro View: Tampilkan Semua Kategori Ini -->
                            <div class="mb-1">
                                <button type="button" @click="selectCat(activeTab)"
                                    class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-md text-[12px] font-semibold text-left transition-colors cursor-pointer"
                                    :class="(activeTab === 'Semua' ? (selectedCat === 'Semua Kategori' && !selectedRoomId) : (selectedCat === activeTab && !selectedRoomId))
                                        ? 'bg-blue-50 text-[#0B266E]' 
                                        : 'text-slate-700 hover:bg-slate-50'">
                                    <span class="text-left"
                                        x-text="activeTab === 'Semua' ? 'Tampilkan Semua' : 'Tampilkan Semua ' + activeTab"></span>
                                    <template
                                        x-if="activeTab === 'Semua' ? (selectedCat === 'Semua Kategori' && !selectedRoomId) : (selectedCat === activeTab && !selectedRoomId)">
                                        <svg class="w-4 h-4 text-[#0B266E] shrink-0 ml-auto" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                d="M5 13l4 4L19 7" />
                                        </svg>
                                    </template>
                                </button>
                            </div>

                            <div class="h-px bg-slate-100 my-1"></div>

                            <!-- List of Rooms with Checkmark and Badges -->
                            <div class="max-h-52 overflow-y-auto space-y-0.5">
                                <template x-for="r in filteredRooms" :key="r.id">
                                    <button type="button" @click="selectRoom(r.id, r.nama, r.kategori)"
                                        class="w-full flex items-center justify-between px-2.5 py-1.5 rounded-md text-[12px] transition-colors cursor-pointer group"
                                        :class="selectedRoomId == r.id ? 'bg-blue-50 text-[#0B266E] font-semibold' : 'text-slate-700 hover:bg-slate-50'">

                                        <span x-text="r.nama" class="truncate"></span>

                                        <template x-if="selectedRoomId == r.id">
                                            <svg class="w-4 h-4 text-[#0B266E] shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                                    d="M5 13l4 4L19 7" />
                                            </svg>
                                        </template>
                                    </button>
                                </template>

                                <div x-show="filteredRooms.length === 0"
                                    class="py-4 text-center text-xs text-slate-400">
                                    Ruangan tidak ditemukan
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Alpine Wrapper Start --}}
    <div x-data="bookingKalender()" @mouseup.window="stopDragAbsolute()" class="w-full min-w-0 max-w-full">

        {{-- =================== LEGEND =================== --}}
        <div class="flex flex-wrap items-center gap-4 mt-3 mb-5 text-[12px] font-medium text-gray-600">
            <div class="flex items-center gap-1.5">
                <span class="w-3 h-3 rounded-sm bg-emerald-400 inline-block"></span> Tersedia
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-3 h-3 rounded-sm bg-amber-400 inline-block"></span> Menunggu Persetujuan
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-3 h-3 rounded-sm bg-purple-400 inline-block"></span> Disetujui (Peminjaman)
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-3 h-3 rounded-sm bg-blue-400 inline-block"></span> Jadwal Kuliah
            </div>
            <div class="flex items-center gap-1.5">
                <span class="w-3 h-3 rounded-sm bg-red-400 inline-block"></span> Tutup
            </div>
        </div>

        {{-- =================== JADWAL KALENDER =================== --}}
        {{-- Week Nav --}}
        <div class="flex items-center justify-between mb-4 mt-2 gap-1.5 sm:gap-3">
            <div class="flex items-center gap-1 sm:gap-2">
                <a href="{{ request()->fullUrlWithQuery(['week_start' => $prevWeek]) }}"
                    class="inline-flex items-center justify-center gap-1.5 text-[12px] sm:text-[13px] font-semibold px-2.5 sm:px-3.5 py-1.5 sm:py-2 bg-white border border-gray-200 text-gray-700 rounded-lg shadow-sm hover:bg-gray-50 hover:text-[#0B266E] hover:border-gray-300 transition-all min-w-[34px] sm:min-w-[40px] lg:min-w-[120px]"
                    title="Minggu Lalu">
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    <span class="hidden lg:inline">Minggu Lalu</span>
                </a>

                {{-- Hari Ini Button --}}
                @php
                    $todayDate = \Carbon\Carbon::now()->format('Y-m-d');
                    $isTodayView = $todayDate === $weekStart->format('Y-m-d');
                    $todayUrl = request()->fullUrlWithQuery(['week_start' => $todayDate]);
                @endphp
                <a href="{{ $todayUrl }}"
                    class="inline-flex items-center justify-center px-2.5 sm:px-3 py-1.5 sm:py-2 rounded-lg text-[11px] sm:text-[12px] font-bold transition-all border {{ $isTodayView ? 'bg-gray-50 text-gray-400 border-gray-200 cursor-default pointer-events-none' : 'bg-white text-[#0B266E] border-gray-200 hover:bg-[#EFF6FF] hover:border-[#0B266E]/30 shadow-sm' }}"
                    {{ $isTodayView ? 'onclick="return false;"' : '' }} title="Kembali ke Hari Ini">
                    Hari Ini
                </a>
            </div>

            {{-- Date Picker Dropdown (Weekly) --}}
            <div x-data="{ open: false }" class="relative flex-1 flex justify-center min-w-0">
                <button @click="open = !open" type="button"
                    class="flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-3.5 py-1.5 sm:py-2 text-[12px] sm:text-[13px] md:text-[14px] font-bold text-[#0B266E] bg-slate-50 hover:bg-white border border-slate-200 hover:border-slate-300 shadow-sm rounded-lg sm:rounded-xl transition-all cursor-pointer truncate max-w-full group focus:outline-none focus:ring-2 focus:ring-[#0B266E]/15">
                    <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-[#0B266E] shrink-0 opacity-80 group-hover:opacity-100 transition-opacity"
                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                    <span class="truncate">{{ $weekStart->translatedFormat('d M') }} —
                        {{ $weekEnd->translatedFormat('d M Y') }}</span>
                    <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200 shrink-0 group-hover:text-[#0B266E]"
                        :class="{'rotate-180': open}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <div x-show="open" @click.away="open = false" x-cloak
                    x-transition:enter="transition ease-out duration-100" x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100" x-transition:leave="transition ease-in duration-75"
                    x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
                    class="absolute left-1/2 -translate-x-1/2 top-full mt-2 w-[200px] md:w-[220px] bg-white border border-gray-200 rounded-xl shadow-lg z-50 p-3 md:p-4"
                    style="display: none;">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-2 text-center">Pindah ke
                        Tanggal</p>
                    <form method="GET" action="{{ url()->current() }}" class="flex flex-col gap-2">
                        @if(request('ruangan_id'))
                            <input type="hidden" name="ruangan_id" value="{{ request('ruangan_id') }}">
                        @endif
                        @if(request('kategori'))
                            <input type="hidden" name="kategori" value="{{ request('kategori') }}">
                        @endif
                        <input type="date" name="week_start" value="{{ $weekStart->format('Y-m-d') }}"
                            class="w-full text-[13px] border-gray-300 rounded-md shadow-sm focus:ring-[#0B266E] focus:border-[#0B266E] cursor-pointer">
                        <button type="submit"
                            class="w-full bg-[#0B266E] text-white text-[12px] font-bold py-1.5 rounded-md hover:bg-[#091F5E] transition-colors cursor-pointer">Pergi</button>
                    </form>
                </div>
            </div>

            {{-- Right: Next Week --}}
            <a href="{{ request()->fullUrlWithQuery(['week_start' => $nextWeek]) }}"
                class="inline-flex items-center justify-center gap-1.5 text-[12px] sm:text-[13px] font-semibold px-2.5 sm:px-3.5 py-1.5 sm:py-2 bg-white border border-gray-200 text-gray-700 rounded-lg shadow-sm hover:bg-gray-50 hover:text-[#0B266E] hover:border-gray-300 transition-all min-w-[34px] sm:min-w-[40px] lg:min-w-[120px]"
                title="Minggu Depan">
                <span class="hidden lg:inline">Minggu Depan</span>
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </a>
        </div>


        @php 
                            $minTWidth = 64 + (7 * $ruangans->count() * 75);
            $pxPerHour = 60; // 1 menit = 1 pixel
            $totalHours = count($jamList);
            $gridHeight = $totalHours * $pxPerHour;
        @endphp
        {{-- Calendar Grid (Absolute Positioning) --}}
        <div id="calendar-grid-wrapper" class="mp-card overflow-hidden select-none">
            <div id="table-scroll-container" style="overflow-x: auto; position: relative;">
                <table
                    style="width: 100%; table-layout: fixed; border-collapse: collapse; font-size: 12px; min-width: {{ max(900, $minTWidth) }}px;">
                    <thead>
                        <tr style="background: #F1F3F9;">
                            <th
                                style="width: 64px; min-width:64px; border: 1px solid #E5E7EB; padding: 10px 8px; text-align:center; background:#F8F9FB; color: #4B5563; font-weight: 700; position: sticky; left: 0; z-index: 30; border-right: 2px solid #D1D5DB;">
                                Jam</th>
                            @foreach($weekDays as $day)
                                <th colspan="{{ $ruangans->count() }}"
                                    style="border: 1px solid #E5E7EB; padding: 8px 6px; text-align:center; font-weight: 700; color: #0B266E; {{ $day->isToday() ? 'background: #EFF6FF;' : 'background: #F8F9FB;' }}">
                                    <div
                                        style="position: sticky; left: 74px; width: fit-content; margin: 0 auto; display: inline-flex; flex-direction: column; align-items: center; justify-content: center;">
                                        <div style="font-size:13px; font-weight: 700;">{{ $day->translatedFormat('l') }}
                                        </div>
                                        <div style="font-size:11px; font-weight:600; color: #0B266E; margin-top:1px;">
                                            {{ $day->format('d/m') }}</div>
                                    </div>
                                </th>
                            @endforeach
                        </tr>
                        <tr style="background: #FAFAFA;">
                            <th
                                style="border: 1px solid #E5E7EB; background: #FAFAFA; position: sticky; left: 0; z-index: 30; border-right: 2px solid #D1D5DB;">
                            </th>
                            @foreach($weekDays as $day)
                                @foreach($ruangans as $ruang)
                                    <th
                                        style="border: 1px solid #E5E7EB; padding: 6px 4px; text-align:center; font-size:10px; font-weight:700; color:#6B7280; min-width: 72px;">
                                        {{ $ruang->nama }}</th>
                                @endforeach
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            {{-- Kolom Jam --}}
                            <td
                                style="border: 1px solid #E5E7EB; padding: 0; background:#F8F9FB; position: relative; height: {{ $gridHeight }}px; vertical-align: top; width: 64px; min-width: 64px; position: sticky; left: 0; z-index: 20; border-right: 2px solid #D1D5DB;">



                                @foreach($jamList as $index => $jam)
                                    <div
                                        style="position: absolute; top: {{ $index * $pxPerHour }}px; width: 100%; height: {{ $pxPerHour }}px; text-align: center; font-weight:700; font-size:11px; color:#374151; box-sizing: border-box; padding-top: 4px; transform: translateY(-50%);">
                                        {{ str_pad($jam, 2, '0', STR_PAD_LEFT) }}.00
                                    </div>
                                @endforeach
                            </td>

                            {{-- Kolom Hari & Ruangan --}}
                            @foreach($weekDays as $day)
                                @foreach($ruangans as $ruang)
                                    @php
                                        $dateStr = $day->format('Y-m-d');
                                        $isPastDay = $day->isPast() && !$day->isToday();
                                        $isHoliday = isset($holidays[$dateStr]);
                                        $bgCell = '#FFFFFF';

                                        $events = $eventsMap[$dateStr][$ruang->id] ?? [];
                                        $eventBounds = [];
                                        foreach ($events as $ev) {
                                            $mStartArr = explode(':', $ev['jam_mulai']);
                                            $mEndArr = explode(':', $ev['jam_selesai']);
                                            $startMinutes = ((int) $mStartArr[0] * 60 + (int) $mStartArr[1]) - ($bukaInt * 60);
                                            $endMinutes = ((int) $mEndArr[0] * 60 + (int) $mEndArr[1]) - ($bukaInt * 60);
                                            if ($startMinutes < 0)
                                                $startMinutes = 0;
                                            if ($endMinutes > ($totalHours * 60))
                                                $endMinutes = ($totalHours * 60);
                                            if ($endMinutes > $startMinutes) {
                                                $eventBounds[] = [$startMinutes, $endMinutes];
                                            }
                                        }
                                        $eventBoundsJson = json_encode($eventBounds);
                                    @endphp
                                    <td style="border: 1px solid #E5E7EB; padding: 0; position: relative; height: {{ $gridHeight }}px; vertical-align: top; background: {{ $bgCell }}; min-width: 72px;"
                                        @mousedown.prevent="startDragAbsolute($event, '{{ $ruang->id }}', @js($ruang->nama), '{{ $dateStr }}', {{ $bukaInt }}, {{ $totalHours }}, {{ $eventBoundsJson }})"
                                        @mousemove.prevent="doDragAbsolute($event)" @mouseup.prevent="stopDragAbsolute()"
                                        @touchstart.passive="handleTouchStart($event)"
                                        @touchmove.passive="handleTouchMove($event)"
                                        @touchend="handleTouchEnd($event, '{{ $ruang->id }}', @js($ruang->nama), '{{ $dateStr }}', {{ $bukaInt }}, {{ $totalHours }}, {{ $eventBoundsJson }})"
                                        @mouseenter="hoverCol = '{{ $dateStr }}_{{ $ruang->id }}'"
                                        @mouseleave="hoverCol = null; if(isDragging) stopDragAbsolute()"
                                        :style="hoverCol === '{{ $dateStr }}_{{ $ruang->id }}' && !isDragging ? 'background: #F8FAFC;' : ''"
                                        class="cursor-crosshair relative">
                                        <div
                                            style="position: relative; width: 100%; height: 100%; min-height: {{ $gridHeight }}px;">
                                            {{-- Garis Grid per Jam --}}
                                            @foreach($jamList as $index => $jam)
                                                <div
                                                    style="position: absolute; top: {{ $index * $pxPerHour }}px; width: 100%; height: {{ $pxPerHour }}px; border-top: 1px dashed #E5E7EB; box-sizing: border-box; pointer-events: none;">
                                                </div>
                                            @endforeach

                                            {{-- Indikator Hari Libur di background --}}
                                            @if($isHoliday)
                                                <div
                                                    style="position: absolute; inset: 0; background: rgba(254, 226, 226, 0.4); z-index: 1; pointer-events: none; display:flex; align-items:center; justify-content:center;">
                                                    <span
                                                        style="transform: rotate(-90deg); color: #EF4444; font-weight: bold; font-size: 14px; opacity: 0.5; white-space: nowrap;">
                                                        {{ ucwords(strtolower($holidays[$dateStr])) }}
                                                    </span>
                                                </div>
                                            @endif

                                            {{-- Events --}}
                                            @php
                                                $events = $eventsMap[$dateStr][$ruang->id] ?? [];
                                            @endphp
                                            @foreach($events as $ev)
                                                @php
                                                    $mStartArr = explode(':', $ev['jam_mulai']);
                                                    $mEndArr = explode(':', $ev['jam_selesai']);

                                                    $startMinutes = ((int) $mStartArr[0] * 60 + (int) $mStartArr[1]) - ($bukaInt * 60);
                                                    $endMinutes = ((int) $mEndArr[0] * 60 + (int) $mEndArr[1]) - ($bukaInt * 60);

                                                    if ($startMinutes < 0)
                                                        $startMinutes = 0;
                                                    if ($endMinutes > ($totalHours * 60))
                                                        $endMinutes = ($totalHours * 60);

                                                    $top = $startMinutes; // 1 menit = 1 px
                                                    $height = $endMinutes - $startMinutes;
                                                    if ($height <= 0)
                                                        continue;

                                                    $status = $ev['status'];
                                                    $type = $ev['type'] ?? '';
                                                    $isMenunggu = $status === 'menunggu';
                                                    $tujuan = $ev['tujuan'];
                                                    $pengguna = $ev['pengguna'] ?? '-';
                                                    $telepon = $ev['telepon'] ?? '-';

                                                    $bg = '#EDE9FE';
                                                    $border = '#C4B5FD';
                                                    $text = '#5B21B6';
                                                    $eventType = 'Peminjaman';

                                                    if ($status === 'internal') {
                                                        $eventType = 'Jadwal Internal';
                                                        $isKuliah = in_array($type, ['Jadwal Akademik (Kuliah)', 'Kuliah Pengganti', 'Pindah Kelas', 'Pindah / Pengganti Kelas']);
                                                        $isMaintenance = in_array($type, ['Pemeliharaan / Penutupan', 'Pemeliharaan/Penutupan', 'Maintenance / Perbaikan', 'Sterilisasi Ruangan', 'Penutupan Khusus']);
                                                        $isUjian = in_array($type, ['Ujian & Evaluasi', 'Ujian / Evaluasi', 'Ujian / Evaluasi (UTS/UAS)']);

                                                        if ($isKuliah) {
                                                            $bg = '#DBEAFE';
                                                            $border = '#60A5FA';
                                                            $text = '#1E40AF';
                                                        } elseif ($isMaintenance) {
                                                            $bg = '#FEE2E2';
                                                            $border = '#F87171';
                                                            $text = '#991B1B';
                                                        } else {
                                                            $bg = '#EDE9FE';
                                                            $border = '#C4B5FD';
                                                            $text = '#5B21B6';
                                                        }
                                                        $label = trim(str_ireplace(['digunakan untuk', ' - Kelas ', ' (Kelas ', ')'], ['', '-', '-', ''], $tujuan));
                                                    } else {
                                                        $source = $ev['source'] ?? null;
                                                        if ($isMenunggu) {
                                                            $bg = '#FEF9C3';
                                                            $border = '#FBBF24';
                                                            $text = '#B45309';
                                                            $label = 'Menunggu';
                                                            $eventType = $ev['source_label'] ?? 'Peminjaman (Menunggu)';
                                                        } else {
                                                            if (in_array(strtolower(trim((string) $source)), ['kp', 'kerja_praktik', 'kerja praktik', 'kerjapraktik']) || str_contains((string) ($ev['title'] ?? ''), 'Seminar KP') || str_contains((string) ($ev['title'] ?? ''), 'Kerja Praktik')) {
                                                                $bg = '#E0F2FE';
                                                                $border = '#38BDF8';
                                                                $text = '#0369A1';
                                                                $label = 'KP';
                                                                $eventType = 'KP';
                                                            } elseif (strtolower(trim((string) $source)) === 'capstone' || str_contains((string) ($ev['title'] ?? ''), '[CAPSTONE')) {
                                                                $bg = '#F3E8FF';
                                                                $border = '#C084FC';
                                                                $text = '#6B21A8';
                                                                $label = 'CATA';
                                                                $eventType = 'CATA';
                                                            } elseif (strtolower((string) $source) === 'praktikum') {
                                                                $bg = '#FFEDD5';
                                                                $border = '#FB923C';
                                                                $text = '#C2410C';
                                                                $label = 'Praktikum';
                                                                $eventType = 'Praktikum';
                                                            } elseif (strtolower(trim((string) $source)) === 'kemahasiswaan') {
                                                                $bg = '#ECFDF5';
                                                                $border = '#34D399';
                                                                $text = '#047857';
                                                                $label = 'Kemahasiswaan';
                                                                $eventType = 'Kemahasiswaan';
                                                            } else {
                                                                $label = substr($pengguna, 0, 15);
                                                                $eventType = 'Peminjaman Langsung';
                                                            }
                                                        }
                                                    }

                                                    $waktuStr = "{$ev['jam_mulai']} - {$ev['jam_selesai']}";

                                                    $eventDetail = [
                                                        'title' => $label,
                                                        'pengguna' => $pengguna,
                                                        'ruangan' => $ruang->nama,
                                                        'tujuan' => $tujuan,
                                                        'tanggal' => $day->translatedFormat('l, d M Y'),
                                                        'waktu' => $waktuStr,
                                                        'type' => $eventType,
                                                        'telepon' => $telepon
                                                    ];
                                                @endphp
                                                <div @mousedown.stop
                                                    @click.stop="$dispatch('open-event-modal', {{ json_encode($eventDetail) }})"
                                                    class="absolute left-0.5 right-0.5 rounded shadow-sm overflow-hidden flex flex-col justify-center items-center px-1 py-0.5 cursor-pointer hover:shadow-md transition-all z-10"
                                                    style="top: {{ $top }}px; height: {{ $height }}px; background: {{ $bg }}; border: 1px solid {{ $border }}; backdrop-filter: blur(2px);"
                                                    @mouseover="$el.style.transform='translateY(-2px)'"
                                                    @mouseout="$el.style.transform='translateY(0)'">
                                                    <span
                                                        style="font-size: 9px; font-weight: 800; color: {{ $text }}; text-align: center; line-height: 1.1; word-break: break-word;">{{ $label }}</span>
                                                    @if($height >= 30)
                                                        <span
                                                            style="font-size: 8px; font-weight: 600; color: {{ $text }}; opacity: 0.8; margin-top: 1px;">{{ $waktuStr }}</span>
                                                    @endif
                                                </div>
                                            @endforeach

                                            {{-- Indikator Waktu Saat Ini --}}
                                            @if($day->isToday())
                                                @php
                                                    $now = \Carbon\Carbon::now();
                                                    $nowMinutes = ($now->hour * 60 + $now->minute) - ($bukaInt * 60);
                                                @endphp
                                                @if($nowMinutes >= 0 && $nowMinutes <= ($totalHours * 60))
                                                    <div
                                                        style="position: absolute; top: {{ $nowMinutes }}px; left: 0; right: 0; height: 2px; background: #EF4444; z-index: 15; pointer-events: none;">
                                                        <div
                                                            style="position: absolute; left: -4px; top: -3px; width: 8px; height: 8px; border-radius: 50%; background: #EF4444;">
                                                        </div>
                                                    </div>
                                                @endif
                                            @endif

                                            {{-- Area Drag (Aktif saat di-drag) --}}
                                            <template
                                                x-if="isDragging && dragRoom == '{{ $ruang->id }}' && dragDate == '{{ $dateStr }}'">
                                                <div class="absolute left-0 right-0 bg-emerald-500/50 z-20 pointer-events-none"
                                                    :style="`top: ${dragTop}px; height: ${dragHeight}px;`">
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                @endforeach
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>



        <!-- Alpine.js Event Detail Modal -->
        <div x-data="{ open: false, title: '', pengguna: '', ruangan: '', tujuan: '', tanggal: '', waktu: '', type: '', telepon: '' }"
            @open-event-modal.window="
            title = $event.detail.title;
            pengguna = $event.detail.pengguna;
            ruangan = $event.detail.ruangan;
            tujuan = $event.detail.tujuan;
            tanggal = $event.detail.tanggal;
            waktu = $event.detail.waktu;
            type = $event.detail.type;
            telepon = $event.detail.telepon;
            open = true;
         ">
            <div x-show="open" style="display: none;"
                class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-6" aria-labelledby="modal-title"
                role="dialog" aria-modal="true" x-cloak>
                {{-- Backdrop --}}
                <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                    class="fixed inset-0 bg-slate-900/60 transition-opacity" aria-hidden="true" @click="open = false">
                </div>
                <div x-show="open" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                    class="relative bg-white rounded-2xl text-left overflow-hidden shadow-2xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md sm:w-full border border-gray-100 z-50">

                    <div class="bg-white px-5 pt-5 pb-6 sm:p-6 sm:pb-5">
                        <div class="text-[#0B266E] font-extrabold text-[15px] mb-1 text-center w-full pb-3 border-b border-gray-100"
                            x-text="tujuan || title"></div>

                        <div class="w-full mt-3 space-y-2">
                            <div class="flex justify-between items-center text-[12px]" x-show="type">
                                <span class="text-gray-500 font-medium">Jenis Kegiatan</span>
                                <span class="text-gray-800 font-bold" x-text="type"></span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-gray-500 font-medium">Ruangan</span>
                                <span class="text-gray-800 font-bold" x-text="ruangan"></span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-gray-500 font-medium">Tanggal</span>
                                <span class="text-gray-800 font-bold" x-text="tanggal"></span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-gray-500 font-medium">Waktu</span>
                                <span class="text-gray-800 font-bold" x-text="waktu"></span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-gray-500 font-medium">Penanggung Jawab</span>
                                <span class="text-gray-800 font-bold" x-text="pengguna"></span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]"
                                x-show="telepon && telepon !== '-'">
                                <span class="text-gray-500 font-medium">Kontak</span>
                                <span class="text-gray-800 font-bold" x-text="telepon"></span>
                            </div>
                        </div>
                    </div>

                    <div class="bg-gray-50 px-4 py-3 border-t border-gray-100 sm:flex sm:flex-row-reverse">
                        <button type="button" @click="open = false"
                            class="w-full inline-flex justify-center rounded-lg border border-transparent shadow-sm px-4 py-2 bg-[#0B266E] text-sm font-bold text-white hover:bg-[#091F5E] focus:outline-none transition-colors sm:w-auto sm:text-[13px] cursor-pointer">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- =================== JALUR TOL MODAL (Alpine) =================== --}}
        <div x-data="{
                show: false,
                ruangan_id: '',
                ruangan_nama: '',
                tanggal: '',
                jam: '',
                modeAction: 'internal',
                kategoriType: 'Pemeliharaan / Penutupan',
                keterangan: '',
                nim: '',
                jam_selesai: '',
                searchQuery: '',
                isSearching: false,
                suggestions: [],
                showSuggestions: false,
                conflictsList: [],
                hasHardConflict: false,
                hasPendingConflict: false,
                isCheckingCollision: false,
                collisionTimeout: null,
                get formattedTanggalIndo() {
                    if (!this.tanggal) return '';
                    const [y, m, d] = this.tanggal.split('-').map(Number);
                    if (!y || !m || !d) return this.tanggal;
                    const dateObj = new Date(y, m - 1, d);
                    const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][dateObj.getDay()];
                    const bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][m];
                    return `${hari}, ${d} ${bulan} ${y}`;
                },
                get isPastTime() {
                    if (!this.tanggal || !this.jam) return false;
                    let today = new Date();
                    let todayStr = today.getFullYear() + '-' + String(today.getMonth() + 1).padStart(2, '0') + '-' + String(today.getDate()).padStart(2, '0');
                    if (this.tanggal < todayStr) return true;
                    if (this.tanggal === todayStr) {
                        let currentHM = String(today.getHours()).padStart(2, '0') + ':' + String(today.getMinutes()).padStart(2, '0');
                        return this.jam <= currentHM;
                    }
                    return false;
                },
                get isInvalidTimeRange() {
                    if (!this.jam || !this.jam_selesai) return false;
                    return this.jam_selesai <= this.jam;
                },
                checkCollision() {
                    if (!this.ruangan_id || !this.tanggal || !this.jam || !this.jam_selesai || this.isInvalidTimeRange) {
                        this.conflictsList = [];
                        this.hasHardConflict = false;
                        this.hasPendingConflict = false;
                        this.isCheckingCollision = false;
                        return;
                    }
                    if (this.collisionTimeout) clearTimeout(this.collisionTimeout);
                    this.isCheckingCollision = true;
                    this.collisionTimeout = setTimeout(async () => {
                        try {
                            let url = `{{ route('eoffice.peminjaman.admin.kalender-global.check-collision') }}?ruangan_id=${this.ruangan_id}&tanggal=${this.tanggal}&jam_mulai=${this.jam}&jam_selesai=${this.jam_selesai}`;
                            let res = await fetch(url);
                            let data = await res.json();
                            this.conflictsList = data.conflicts_list || [];
                            this.hasHardConflict = data.has_hard_conflict || false;
                            this.hasPendingConflict = data.has_pending_conflict || false;
                        } catch (e) {
                            console.error('Collision check error:', e);
                        } finally {
                            this.isCheckingCollision = false;
                        }
                    }, 250);
                },
                searchUsers() {
                    if (this.searchQuery.length < 2) {
                        this.suggestions = [];
                        this.showSuggestions = false;
                        return;
                    }
                    this.isSearching = true;
                    fetch(`{{ route('eoffice.peminjaman.admin.kalender-global.search-users') }}?q=${encodeURIComponent(this.searchQuery)}`)
                        .then(res => res.json())
                        .then(data => {
                            this.suggestions = data;
                            this.isSearching = false;
                            this.showSuggestions = true;
                        }).catch(() => { this.isSearching = false; });
                },
                selectUser(user) {
                    if (user.is_blacklisted) {
                        alert('Pengguna ' + user.name + ' (' + (user.external_id || user.email) + ') sedang dalam status Blacklist dan tidak dapat meminjam ruangan.');
                        return;
                    }
                    this.nim = user.external_id || user.email;
                    this.searchQuery = user.name + ' (' + this.nim + ')';
                    this.suggestions = [];
                    this.showSuggestions = false;
                }
            }" @open-jalur-tol.window="
                show = true;
                ruangan_id = $event.detail.ruangan_id;
                ruangan_nama = $event.detail.ruangan_nama;
                tanggal = $event.detail.tanggal;
                jam = $event.detail.jam;
                jam_selesai = $event.detail.jam_selesai || (parseInt(jam.split(':')[0]) + 1).toString().padStart(2, '0') + ':00';
                searchQuery = '';
                nim = '';
                keterangan = '';
                suggestions = [];
                showSuggestions = false;
                conflictsList = [];
                hasHardConflict = false;
                hasPendingConflict = false;
                $nextTick(() => checkCollision());
            " x-init="
                $watch('searchQuery', value => { if(nim && !value.includes(nim)) nim = ''; });
                $watch('ruangan_id', () => checkCollision());
                $watch('tanggal', () => checkCollision());
                $watch('jam', () => checkCollision());
                $watch('jam_selesai', () => checkCollision());
                $watch('modeAction', () => checkCollision());
            ">
            <div x-show="show"
                class="fixed inset-0 z-[100] flex items-end sm:items-center justify-center p-0 pt-10 sm:p-6 text-left whitespace-normal"
                aria-labelledby="modal-title" role="dialog" aria-modal="true" style="display: none;" x-cloak>

                {{-- Backdrop --}}
                <div x-show="show" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                    class="fixed inset-0 bg-slate-900/60 transition-opacity" aria-hidden="true" @click="show = false">
                </div>

                <div x-show="show" x-transition:enter="ease-out duration-300"
                    x-transition:enter-start="opacity-0 translate-y-full sm:translate-y-4 sm:scale-95"
                    x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave="ease-in duration-200"
                    x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                    x-transition:leave-end="opacity-0 translate-y-full sm:translate-y-4 sm:scale-95"
                    class="relative bg-white rounded-t-[24px] sm:rounded-t-[20px] rounded-b-none sm:rounded-b-[20px] border-0 sm:border border-gray-100 shadow-2xl w-full max-w-[500px] max-h-[95vh] sm:max-h-[90vh] flex flex-col p-0 overflow-visible">

                    <div class="p-4 sm:p-6 flex flex-col flex-1 min-h-0">
                        {{-- Header --}}
                        <div
                            class="-mx-4 sm:-mx-6 -mt-4 sm:-mt-6 mb-5 px-6 py-4 border-b border-[#0B266E]/10 flex items-center justify-between bg-[#0B266E]/[0.06] rounded-none sm:rounded-t-[20px]">
                            <div class="flex items-center gap-3">
                                <div class="w-9 h-9 rounded-xl bg-[#0B266E] flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor"
                                        viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <div>
                                    <h3 class="text-sm font-bold text-[#1A1C1E] tracking-tight" id="modal-title">Input
                                        Peminjaman</h3>
                                    <p class="text-[10px] text-[#0B266E] font-medium">Penjadwalan langsung untuk
                                        <span class="font-bold" x-text="ruangan_nama"></span> pada <span
                                            class="font-bold" x-text="formattedTanggalIndo + ' pukul ' + jam + ' WIB'"></span></p>
                                </div>
                            </div>
                            <button type="button" @click="show = false"
                                class="text-[#0B266E] hover:text-[#091F5E] hover:bg-[#0B266E]/10 transition-colors w-8 h-8 flex items-center justify-center shrink-0 rounded-lg cursor-pointer">
                                <span class="material-symbols-outlined" style="font-size:20px">close</span>
                            </button>
                        </div>

                        <form id="expressBookingForm" method="POST"
                            action="{{ route('eoffice.peminjaman.admin.kalender-global.express') }}"
                            @submit="if(isInvalidTimeRange) { $event.preventDefault(); return false; }"
                            class="flex flex-col flex-1 min-h-0" autocomplete="off">
                            @csrf
                            <input type="hidden" name="ruangan_id" x-model="ruangan_id">
                            <input type="hidden" name="tanggal" x-model="tanggal">
                            <input type="hidden" name="jam_mulai" x-model="jam">

                            {{-- Scrollable Body --}}
                            <div
                                class="space-y-4 overflow-y-auto overflow-x-hidden flex-1 bg-white whitespace-normal -mx-4 sm:-mx-6 px-4 sm:px-6 pb-2">
                                <div class="space-y-3 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span
                                            class="text-[10px] font-black text-[#0B266E] uppercase tracking-widest">Mode
                                            Tindakan</span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-3">
                                        <label class="border rounded-xl p-3 cursor-pointer transition-colors"
                                            :class="modeAction === 'internal' ? 'bg-blue-50 border-blue-400 ring-2 ring-blue-100' : 'bg-white border-slate-200 hover:bg-slate-50'">
                                            <input type="radio" name="tipe_aksi" value="internal" x-model="modeAction"
                                                class="hidden">
                                            <div class="font-bold text-sm"
                                                :class="modeAction === 'internal' ? 'text-blue-800' : 'text-gray-700'">
                                                Blokir Ruangan</div>
                                            <div class="text-[10px] text-gray-500 mt-1">Blokir Kuliah / Maintenance
                                            </div>
                                        </label>
                                        <label class="border rounded-xl p-3 cursor-pointer transition-colors"
                                            :class="modeAction === 'dosen' ? 'bg-emerald-50 border-emerald-400 ring-2 ring-emerald-100' : 'bg-white border-slate-200 hover:bg-slate-50'">
                                            <input type="radio" name="tipe_aksi" value="dosen" x-model="modeAction"
                                                class="hidden">
                                            <div class="font-bold text-sm"
                                                :class="modeAction === 'dosen' ? 'text-emerald-800' : 'text-gray-700'">
                                                Peminjaman Manual</div>
                                            <div class="text-[10px] text-gray-500 mt-1">Peminjaman langsung disetujui
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                {{-- ================= MODE: JADWAL INTERNAL ================= --}}
                                <div x-show="modeAction === 'internal'" class="space-y-4">
                                    {{-- Waktu & Tanggal --}}
                                    <div class="space-y-3 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                                        <div class="flex items-center gap-2 mb-1">
                                            <span
                                                class="text-[10px] font-black text-[#0B266E] uppercase tracking-widest">Waktu
                                                & Tanggal</span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-4">
                                            <div class="space-y-1.5">
                                                <label
                                                    class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Jam
                                                    Mulai</label>
                                                <input type="time" x-model="jam" :required="modeAction === 'internal'"
                                                    class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all text-gray-800">
                                            </div>
                                            <div class="space-y-1.5">
                                                <label
                                                    class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Jam
                                                    Selesai
                                                    <span class="text-red-500">*</span></label>
                                                <input type="time" name="jam_selesai" x-model="jam_selesai"
                                                    class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all text-gray-800"
                                                    :required="modeAction === 'internal'"
                                                    :disabled="modeAction !== 'internal'">
                                            </div>
                                            <div class="col-span-2 text-[10px] text-slate-500 mt-0.5 ml-0.5">
                                                <p class="leading-relaxed"><b>Info:</b> Jam operasional peminjaman reguler adalah <b>{{ $jamBuka ?? '08:00' }} - {{ $jamTutup ?? '16:00' }}</b>. Sebagai Admin, Anda bebas melewati batas ini untuk pemblokiran 24 jam jika diperlukan.</p>
                                            </div>
                                        </div>

                                        <div x-show="isInvalidTimeRange" x-cloak
                                            class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-3 py-2 rounded-xl font-medium mt-2">
                                            Jam selesai tidak boleh mendahului atau sama dengan jam mulai.
                                        </div>

                                        <div x-show="!isInvalidTimeRange && isPastTime" x-cloak
                                            class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-3 py-2 rounded-xl font-medium mt-2">
                                            <strong>Perhatian:</strong> Waktu jadwal telah berlalu. Tetap dapat disimpan
                                            sebagai rekap susulan (privilege Admin).
                                        </div>

                                        {{-- Kotak Peringatan Bentrok Jadwal Internal --}}
                                        <div x-show="conflictsList.length > 0" x-cloak
                                            class="mt-3 p-3.5 bg-red-50 border border-red-200 rounded-xl flex flex-col gap-2 text-red-700 text-xs">
                                            <div class="font-bold flex items-center gap-2">
                                                <svg class="w-4 h-4 shrink-0 text-red-600" fill="none"
                                                    stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round"
                                                        stroke-width="2"
                                                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                                    </path>
                                                </svg>
                                                <span>Perhatian! Terdapat Jadwal yang Beririsan di Ruangan Ini:</span>
                                            </div>
                                            <div class="flex flex-col gap-1.5 mt-1">
                                                <template x-for="(c, idx) in conflictsList" :key="idx">
                                                    <div class="flex items-start gap-2">
                                                        <span
                                                            class="w-1.5 h-1.5 rounded-full bg-red-500 mt-1.5 shrink-0"></span>
                                                        <span class="leading-relaxed">
                                                            <span class="font-bold"
                                                                x-text="'[' + c.tipe + '] ' + c.nama"></span>
                                                            <span class="text-red-600/80 ml-1 font-medium"
                                                                x-text="'(' + c.waktu + ')'"></span>
                                                        </span>
                                                    </div>
                                                </template>
                                            </div>
                                            <div class="mt-1 text-[11px] text-red-600/90 italic font-medium">
                                                *Sebagai admin, Anda tetap dapat menyimpan jadwal blokir ini. Peminjaman
                                                mahasiswa yang bertabrakan akan otomatis dibatalkan oleh sistem.
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Detail (Kategori & Nama Kegiatan) --}}
                                    <div class="space-y-3 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                                        <div class="flex items-center gap-2 mb-1">
                                            <span
                                                class="text-[10px] font-black text-[#0B266E] uppercase tracking-widest">Detail</span>
                                        </div>
                                        <div class="space-y-1.5 relative z-50">
                                            <label
                                                class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Kategori
                                                <span class="text-red-500">*</span></label>
                                            <div x-data="{ 
                                                    open: false,
                                                    get selectedName() {
                                                        const map = {
                                                            'Pemeliharaan / Penutupan': 'Pemeliharaan / Penutupan',
                                                            'Kuliah Pengganti': 'Kuliah Pengganti',
                                                            'Ujian & Evaluasi': 'Ujian & Evaluasi',
                                                            'Lainnya': 'Lainnya'
                                                        };
                                                        return map[kategoriType] || 'Pilih Kategori...';
                                                    },
                                                    selectItem(val) { 
                                                        kategoriType = val;
                                                        this.open = false; 
                                                    } 
                                                }" class="relative w-full" :class="{'z-50': open, 'z-[1]': !open}"
                                                @click.away="open = false">

                                                <input type="hidden" name="kategori" :value="kategoriType"
                                                    :required="modeAction === 'internal'"
                                                    :disabled="modeAction !== 'internal'">

                                                <button type="button" @click="open = !open"
                                                    class="w-full flex items-center justify-between bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all h-[42px]">
                                                    <span x-text="selectedName" class="truncate"
                                                        :class="{'text-gray-400': !kategoriType, 'text-gray-800': kategoriType}"></span>
                                                    <svg class="w-4 h-4 text-gray-400 transition-transform duration-200 shrink-0"
                                                        :class="{'rotate-180': open}" fill="none" stroke="currentColor"
                                                        viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round"
                                                            stroke-width="2" d="M19 9l-7 7-7-7" />
                                                    </svg>
                                                </button>

                                                <div x-show="open" x-cloak
                                                    x-transition:enter="transition ease-out duration-100"
                                                    x-transition:enter-start="opacity-0 scale-95"
                                                    x-transition:enter-end="opacity-100 scale-100"
                                                    x-transition:leave="transition ease-in duration-75"
                                                    x-transition:leave-start="opacity-100 scale-100"
                                                    x-transition:leave-end="opacity-0 scale-95"
                                                    class="absolute left-0 top-full mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg z-[60] overflow-y-auto max-h-28 [scrollbar-width:thin] [scrollbar-color:#cbd5e1_transparent] [&::-webkit-scrollbar]:w-1.5 [&::-webkit-scrollbar-thumb]:bg-slate-300 [&::-webkit-scrollbar-thumb]:rounded-full [&::-webkit-scrollbar-track]:bg-transparent"
                                                    style="display: none;">
                                                    <div class="p-1 flex flex-col">
                                                        <button type="button"
                                                            @click="selectItem('Pemeliharaan / Penutupan')"
                                                            class="w-full text-left px-3 py-2 text-[13px] font-medium rounded-md transition-colors"
                                                            :class="{'bg-[#EFF6FF] text-[#0B266E] font-bold': kategoriType == 'Pemeliharaan / Penutupan', 'text-gray-700 hover:bg-gray-50': kategoriType != 'Pemeliharaan / Penutupan'}">Pemeliharaan
                                                            / Penutupan</button>
                                                        <button type="button" @click="selectItem('Kuliah Pengganti')"
                                                            class="w-full text-left px-3 py-2 mt-0.5 text-[13px] font-medium rounded-md transition-colors"
                                                            :class="{'bg-[#EFF6FF] text-[#0B266E] font-bold': kategoriType == 'Kuliah Pengganti', 'text-gray-700 hover:bg-gray-50': kategoriType != 'Kuliah Pengganti'}">Kuliah
                                                            Pengganti</button>
                                                        <button type="button" @click="selectItem('Ujian & Evaluasi')"
                                                            class="w-full text-left px-3 py-2 mt-0.5 text-[13px] font-medium rounded-md transition-colors"
                                                            :class="{'bg-[#EFF6FF] text-[#0B266E] font-bold': kategoriType == 'Ujian & Evaluasi', 'text-gray-700 hover:bg-gray-50': kategoriType != 'Ujian & Evaluasi'}">Ujian
                                                            & Evaluasi</button>
                                                        <button type="button" @click="selectItem('Lainnya')"
                                                            class="w-full text-left px-3 py-2 mt-0.5 text-[13px] font-medium rounded-md transition-colors"
                                                            :class="{'bg-[#EFF6FF] text-[#0B266E] font-bold': kategoriType == 'Lainnya', 'text-gray-700 hover:bg-gray-50': kategoriType != 'Lainnya'}">Lainnya</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="space-y-1.5">
                                            <label
                                                class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Nama
                                                Kegiatan <span class="text-red-500">*</span></label>
                                            <input type="text" name="keterangan" x-model="keterangan"
                                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all"
                                                placeholder="Misal: Kuliah Pengganti / Rapat Evaluasi..."
                                                :required="modeAction === 'internal'"
                                                :disabled="modeAction !== 'internal'">
                                        </div>
                                    </div>
                                </div>

                                {{-- ================= MODE: PEMINJAMAN MANUAL ================= --}}
                                <div x-show="modeAction === 'dosen'" style="display:none;"
                                    class="space-y-3 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span
                                            class="text-[10px] font-black text-[#0B266E] uppercase tracking-widest">Detail</span>
                                    </div>
                                    {{-- Jam Mulai dan Jam Selesai --}}
                                    <div class="grid grid-cols-2 gap-4">
                                        <div class="space-y-1.5">
                                            <label
                                                class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Jam
                                                Mulai</label>
                                            <input type="time" x-model="jam" :required="modeAction === 'dosen'"
                                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all text-gray-800">
                                        </div>
                                        <div class="space-y-1.5">
                                            <label
                                                class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Jam
                                                Selesai
                                                <span class="text-red-500">*</span></label>
                                            <input type="time" name="jam_selesai" x-model="jam_selesai"
                                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all text-gray-800"
                                                :required="modeAction === 'dosen'" :disabled="modeAction !== 'dosen'">
                                        </div>
                                        <div class="col-span-2 text-[10px] text-slate-500 mt-0.5 ml-0.5">
                                            <p class="leading-relaxed"><b>Info:</b> Jam operasional peminjaman reguler adalah <b>{{ $jamBuka ?? '08:00' }} - {{ $jamTutup ?? '16:00' }}</b>. Sebagai Admin, Anda bebas melewati batas ini untuk penjadwalan khusus jika diperlukan.</p>
                                        </div>
                                    </div>

                                    <div x-show="isInvalidTimeRange" x-cloak
                                        class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-3 py-2 rounded-xl font-medium mt-2">
                                        Jam selesai tidak boleh mendahului atau sama dengan jam mulai.
                                    </div>

                                    <div x-show="!isInvalidTimeRange && isPastTime" x-cloak
                                        class="text-[11px] text-amber-800 bg-amber-50 border border-amber-200 px-3 py-2 rounded-xl font-medium mt-2">
                                        <strong>Perhatian:</strong> Waktu peminjaman telah berlalu. Tetap dapat disimpan
                                        sebagai rekap susulan (privilege Admin).
                                    </div>

                                    {{-- Kotak Peringatan Bentrok Keras (Jadwal Internal / Peminjaman Disetujui) --}}
                                    <div x-show="hasHardConflict" x-cloak
                                        class="mt-3 p-3.5 bg-red-50 border border-red-200 rounded-xl flex flex-col gap-2 text-red-700 text-xs">
                                        <div class="font-bold flex items-center gap-2">
                                            <svg class="w-4 h-4 shrink-0 text-red-600" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                                                </path>
                                            </svg>
                                            <span>Gagal Menyimpan! Terdapat Jadwal Pasti / Disetujui di Ruangan Ini:</span>
                                        </div>
                                        <div class="flex flex-col gap-1.5 mt-1">
                                            <template x-for="(c, idx) in conflictsList.filter(item => item.status !== 'menunggu')" :key="idx">
                                                <div class="flex items-start gap-2">
                                                    <span
                                                        class="w-1.5 h-1.5 rounded-full bg-red-500 mt-1.5 shrink-0"></span>
                                                    <span class="leading-relaxed">
                                                        <span class="font-bold"
                                                            x-text="'[' + c.tipe + '] ' + c.nama"></span>
                                                        <span class="text-red-600/80 ml-1 font-medium"
                                                            x-text="'(' + c.waktu + ')'"></span>
                                                    </span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>

                                    {{-- Kotak Peringatan Bentrok Antrean Menunggu (Auto-Reject Cascade) --}}
                                    <div x-show="hasPendingConflict && !hasHardConflict" x-cloak
                                        class="mt-3 p-3.5 bg-amber-50 border border-amber-200 rounded-xl flex flex-col gap-2 text-amber-800 text-xs">
                                        <div class="font-bold flex items-center gap-2">
                                            <svg class="w-4 h-4 shrink-0 text-amber-600" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                                                </path>
                                            </svg>
                                            <span>Perhatian! Terdapat Antrean Mahasiswa Menunggu di Jam Ini:</span>
                                        </div>
                                        <div class="flex flex-col gap-1.5 mt-1">
                                            <template x-for="(c, idx) in conflictsList.filter(item => item.status === 'menunggu')" :key="idx">
                                                <div class="flex items-start gap-2">
                                                    <span
                                                        class="w-1.5 h-1.5 rounded-full bg-amber-500 mt-1.5 shrink-0"></span>
                                                    <span class="leading-relaxed">
                                                        <span class="font-bold"
                                                            x-text="'[' + c.tipe + '] ' + c.nama"></span>
                                                        <span class="text-amber-700/80 ml-1 font-medium"
                                                            x-text="'(' + c.waktu + ')'"></span>
                                                    </span>
                                                </div>
                                            </template>
                                        </div>
                                        <div class="mt-1 text-[11px] text-amber-700 italic font-medium">
                                            *Jika Anda menyimpan booking ekspres ini, permohonan antrean di atas akan otomatis ditolak oleh sistem (Auto-Reject Cascade).
                                        </div>
                                    </div>

                                    {{-- Nama Kegiatan --}}
                                    <div class="space-y-1.5">
                                        <label
                                            class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Nama
                                            Kegiatan <span class="text-red-500">*</span></label>
                                        <input type="text" name="keterangan" x-model="keterangan"
                                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all"
                                            placeholder="Misal: Kuliah Pengganti / Rapat Evaluasi..."
                                            :required="modeAction === 'dosen'" :disabled="modeAction !== 'dosen'">
                                    </div>

                                    {{-- Nama atau Email Target --}}
                                    <div class="space-y-1.5 relative" @click.away="showSuggestions = false">
                                        <label
                                            class="text-[10px] font-black text-slate-400 uppercase tracking-widest ml-1">Nama
                                            atau Email Target <span class="text-red-500">*</span></label>
                                        <!-- HIDDEN ACTUAL INPUT -->
                                        <input type="hidden" name="nim" x-model="nim"
                                            :disabled="modeAction !== 'dosen'">
                                        <!-- SEARCH INPUT -->
                                        <input type="search" x-model="searchQuery" @input.debounce.300ms="searchUsers"
                                            @focus="if(searchQuery.length >= 2 && !nim) { showSuggestions = true; if(suggestions.length === 0) searchUsers(); }"
                                            @click="if(searchQuery.length >= 2 && !nim) { showSuggestions = true; if(suggestions.length === 0) searchUsers(); }"
                                            placeholder="Ketik nama atau email peminjam..."
                                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-medium focus:ring-2 focus:ring-blue-100 focus:border-blue-400 outline-none transition-all [&::-webkit-search-cancel-button]:hidden [&::-webkit-search-decoration]:hidden"
                                            autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false"
                                            role="combobox" aria-autocomplete="list" aria-expanded="false"
                                            data-lpignore="true" data-form-type="other"
                                            :required="modeAction === 'dosen'" :disabled="modeAction !== 'dosen'">

                                        <!-- LOADING SPINNER -->
                                        <div x-show="isSearching" class="absolute right-3 top-8 text-primary-500">
                                            <svg class="animate-spin h-4 w-4" xmlns="http://www.w3.org/2000/svg"
                                                fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor"
                                                    stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor"
                                                    d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                            </svg>
                                        </div>

                                        <!-- DROPDOWN SUGGESTIONS -->
                                        <ul x-show="showSuggestions && suggestions.length > 0"
                                            class="absolute z-[100] w-full bg-white mt-1 border border-gray-200 rounded-md shadow-lg max-h-48 overflow-y-auto"
                                            style="display: none;">
                                            <template x-for="user in suggestions" :key="user.id">
                                                <li @click="selectUser(user)"
                                                    class="px-4 py-2.5 hover:bg-primary-50 cursor-pointer border-b border-gray-100 last:border-b-0">
                                                    <div class="font-bold text-sm text-gray-800 flex items-center justify-between">
                                                        <span x-text="user.name"></span>
                                                        <span x-show="user.is_blacklisted" class="text-[10px] font-bold text-red-600 bg-red-100 px-1.5 py-0.5 rounded">BLACKLIST</span>
                                                    </div>
                                                    <div
                                                        class="flex items-center gap-2 mt-0.5 text-[11px] font-medium text-gray-500">
                                                        <span x-text="user.external_id || 'N/A'"></span>
                                                        <span class="text-gray-300">&bull;</span>
                                                        <span x-text="user.email"></span>
                                                    </div>
                                                </li>
                                            </template>
                                        </ul>

                                        <p class="text-[10px] text-gray-400 mt-1">Sistem akan melakukan autorisasi
                                            instan, peminjaman ini akan dikunci dan langsung berstatus 'Disetujui'.</p>
                                    </div>
                                </div>

                                <!-- Mobile Footer (Inside scrollable area so it doesn't follow keyboard) -->
                                <div
                                    class="sm:hidden mt-6 pt-4 pb-2 border-t border-slate-100 flex items-center justify-end gap-3">
                                    <button type="button" @click="show = false"
                                        class="px-5 py-2.5 text-sm font-semibold text-gray-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-200 transition-all text-center cursor-pointer">
                                        Batal
                                    </button>
                                    <button type="submit"
                                        :disabled="isInvalidTimeRange || isCheckingCollision || (modeAction === 'dosen' && hasHardConflict)"
                                        :class="(isInvalidTimeRange || isCheckingCollision || (modeAction === 'dosen' && hasHardConflict)) ? 'opacity-50 cursor-not-allowed bg-slate-400 shadow-none' : 'bg-[#0B266E] hover:bg-[#091F5E] shadow-lg shadow-[#0B266E]/20 cursor-pointer'"
                                        class="px-6 py-2.5 text-sm font-semibold text-white rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0B266E]/50 transition-all text-center flex items-center justify-center">
                                        Simpan
                                    </button>
                                </div>
                            </div>
                        </form>

                        <!-- Desktop Sticky Footer -->
                        <div class="hidden sm:flex mt-5 items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="show = false"
                                class="px-5 py-2.5 text-sm font-semibold text-gray-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-gray-200 transition-all text-center cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" form="expressBookingForm"
                                :disabled="isInvalidTimeRange || isCheckingCollision || (modeAction === 'dosen' && hasHardConflict)"
                                :class="(isInvalidTimeRange || isCheckingCollision || (modeAction === 'dosen' && hasHardConflict)) ? 'opacity-50 cursor-not-allowed bg-slate-400 shadow-none' : 'bg-[#0B266E] hover:bg-[#091F5E] shadow-lg shadow-[#0B266E]/20 cursor-pointer'"
                                class="px-6 py-2.5 text-sm font-semibold text-white rounded-xl focus:outline-none focus:ring-2 focus:ring-[#0B266E]/50 transition-all text-center flex items-center justify-center">
                                Simpan
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </div>

    <script>
        // AJAX Polling setiap 30 detik untuk update Real-time
        document.addEventListener('DOMContentLoaded', () => {
            setInterval(() => {
                const kalenderDiv = document.querySelector('[x-data="bookingKalender()"]');
                if (window.Alpine && kalenderDiv) {
                    try {
                        const data = Alpine.$data(kalenderDiv);
                        // Jangan update UI jika admin sedang berinteraksi dengan modal atau dragging
                        if (data && (data.showModal || data.showDetailModal || data.showBlockModal || data.isDragging)) return;
                    } catch (e) { }
                }

                // Cek modal jalur tol admin
                const jalurTolDiv = document.querySelector('[x-data*="modeAction"]');
                if (window.Alpine && jalurTolDiv) {
                    try {
                        const jtData = Alpine.$data(jalurTolDiv);
                        if (jtData && jtData.show) return;
                    } catch (e) { }
                }

                fetch(window.location.href, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(response => response.text())
                    .then(html => {
                        const parser = new DOMParser();
                        const doc = parser.parseFromString(html, 'text/html');

                        const newContainer = doc.getElementById('calendar-grid-wrapper');
                        const currentContainer = document.getElementById('calendar-grid-wrapper');

                        if (newContainer && currentContainer) {
                            // Cek apakah ada perubahan konten jadwal, jika sama persis abaikan
                            if (newContainer.innerHTML.trim() === currentContainer.innerHTML.trim()) {
                                return;
                            }

                            // Simpan posisi scroll sebelum replace
                            let scrollWrapper = currentContainer.querySelector('#table-scroll-container') || currentContainer.querySelector('div[style*="overflow-x"]');
                            let currentScroll = scrollWrapper ? scrollWrapper.scrollLeft : 0;

                            if (window.Alpine && typeof window.Alpine.destroyTree === 'function') {
                                window.Alpine.destroyTree(currentContainer);
                            }
                            delete currentContainer._x_marker;

                            currentContainer.innerHTML = newContainer.innerHTML;

                            // Kembalikan posisi scroll setelah replace
                            let newScrollWrapper = currentContainer.querySelector('#table-scroll-container') || currentContainer.querySelector('div[style*="overflow-x"]');
                            if (newScrollWrapper) {
                                newScrollWrapper.scrollLeft = currentScroll;
                            }

                            // Inisialisasi ulang Alpine agar tombol dan event handler tetap aktif
                            if (window.Alpine && typeof window.Alpine.initTree === 'function') {
                                window.Alpine.initTree(currentContainer);
                            }
                        }
                    })
                    .catch(err => console.error('Polling error:', err));
            }, 30000);
        });

        document.addEventListener('alpine:init', () => {
            Alpine.data('bookingKalender', () => ({
                isDragging: false,
                dragStartPoint: null,
                dragSelection: [],
                hoverCol: null,

                // Absolute Drag properties
                dragRoom: null,
                dragRoomName: '',
                dragDate: null,
                dragStartY: 0,
                dragCurrentY: 0,
                bukaJam: 0,
                totalDurasiJam: 0,

                // Touch tracking for mobile
                touchStartX: 0,
                touchStartY: 0,
                touchMoved: false,

                handleTouchStart(e) {
                    if (e.touches && e.touches.length === 1) {
                        this.touchStartX = e.touches[0].clientX;
                        this.touchStartY = e.touches[0].clientY;
                        this.touchMoved = false;
                    }
                },

                handleTouchMove(e) {
                    if (e.touches && e.touches.length === 1) {
                        let dx = Math.abs(e.touches[0].clientX - this.touchStartX);
                        let dy = Math.abs(e.touches[0].clientY - this.touchStartY);
                        if (dx > 8 || dy > 8) {
                            this.touchMoved = true;
                        }
                    }
                },

                handleTouchEnd(e, roomId, roomName, date, bukaInt, totalHours, eventBounds = []) {
                    // Jika layar sedang di-scroll (horizontal/vertikal), abaikan
                    if (this.touchMoved) return;

                    // Jika menyentuh kotak event yang sudah ada, biarkan event box yang membuka modal detail
                    if (e.target && e.target.closest && e.target.closest('.cursor-pointer') && e.target !== e.currentTarget) {
                        return;
                    }

                    if (e.cancelable) {
                        e.preventDefault();
                    }

                    let rect = e.currentTarget.getBoundingClientRect();
                    let y = this.touchStartY - rect.top;

                    this.selectSingleTap(roomId, roomName, date, bukaInt, totalHours, y, eventBounds);
                },

                selectSingleTap(roomId, roomName, date, bukaInt, totalHours, y, eventBounds = []) {
                    let snapMin = Math.floor(y / 15) * 15;
                    if (snapMin < 0) snapMin = 0;
                    if (snapMin >= totalHours * 60) snapMin = (totalHours * 60) - 15;

                    // Cek apakah klik berada di dalam event yang sudah ada
                    for (let bound of eventBounds) {
                        if (snapMin >= bound[0] && snapMin < bound[1]) {
                            return;
                        }
                    }

                    // Tentukan durasi default 1 jam (60 menit)
                    let startMin = snapMin;
                    let endMin = startMin + 60;

                    // Batasi jika menabrak event lain di bawahnya atau jam tutup
                    let maxAllowedY = totalHours * 60;
                    for (let bound of eventBounds) {
                        if (bound[0] >= startMin && bound[0] < maxAllowedY) {
                            maxAllowedY = bound[0];
                        }
                    }
                    if (endMin > maxAllowedY) {
                        endMin = maxAllowedY;
                    }
                    if (endMin <= startMin) {
                        return;
                    }

                    let sH = Math.floor(startMin / 60) + bukaInt;
                    let sM = Math.floor(startMin % 60);
                    let eH = Math.floor(endMin / 60) + bukaInt;
                    let eM = Math.floor(endMin % 60);

                    let startHStr = String(sH).padStart(2, '0') + ':' + String(sM).padStart(2, '0');
                    let endHStr = String(eH).padStart(2, '0') + ':' + String(eM).padStart(2, '0');

                    // Dispatch event for Admin Modal (Jalur Tol)
                    window.dispatchEvent(new CustomEvent('open-jalur-tol', {
                        detail: {
                            ruangan_id: roomId,
                            ruangan_nama: roomName,
                            tanggal: date,
                            jam: startHStr,
                            jam_selesai: endHStr
                        }
                    }));
                },

                get dragTop() {
                    return Math.min(this.dragStartY, this.dragCurrentY);
                },
                get dragHeight() {
                    return Math.max(Math.abs(this.dragCurrentY - this.dragStartY), 15); // Minimal 15 menit
                },
                get dragTimeText() {
                    let startMin = this.dragTop;
                    let endMin = this.dragTop + this.dragHeight;

                    let sH = Math.floor(startMin / 60) + this.bukaJam;
                    let sM = Math.floor(startMin % 60);
                    let eH = Math.floor(endMin / 60) + this.bukaJam;
                    let eM = Math.floor(endMin % 60);

                    return `${String(sH).padStart(2, '0')}:${String(sM).padStart(2, '0')} - ${String(eH).padStart(2, '0')}:${String(eM).padStart(2, '0')}`;
                },

                // Absolute Drag Methods
                startDragAbsolute(e, roomId, roomName, date, bukaInt, totalHours, eventBounds = []) {
                    if (e.button !== 0) return; // Hanya klik kiri

                    let rect = e.currentTarget.getBoundingClientRect();
                    let y = e.clientY - rect.top;

                    this.isDragging = true;
                    this.dragRoom = roomId;
                    this.dragRoomName = roomName;
                    this.dragDate = date;
                    this.bukaJam = bukaInt;
                    this.totalDurasiJam = totalHours;
                    this.eventBounds = eventBounds;

                    this.dragStartY = Math.floor(y / 15) * 15; // Snap 15 menit
                    if (this.dragStartY < 0) this.dragStartY = 0;

                    // --- MENCEGAH KLIK DI DALAM EVENT YANG SUDAH ADA ---
                    for (let bound of this.eventBounds) {
                        if (this.dragStartY >= bound[0] && this.dragStartY < bound[1]) {
                            this.isDragging = false;
                            return;
                        }
                    }

                    // --- MENENTUKAN BATAS DRAG (ATAS & BAWAH) BERDASARKAN EVENT LAIN ---
                    this.maxAllowedY = totalHours * 60; // Default mentok bawah
                    this.minAllowedYEvent = 0; // Default mentok atas

                    for (let bound of this.eventBounds) {
                        if (bound[0] >= this.dragStartY) {
                            if (bound[0] < this.maxAllowedY) {
                                this.maxAllowedY = bound[0];
                            }
                        }
                        if (bound[1] <= this.dragStartY) {
                            if (bound[1] > this.minAllowedYEvent) {
                                this.minAllowedYEvent = bound[1];
                            }
                        }
                    }

                    this.dragCurrentY = this.dragStartY + 60; // Default rentang klik = 1 Jam
                    // Jika drag 1 jam nabrak maxAllowedY, sesuaikan
                    if (this.dragCurrentY > this.maxAllowedY) {
                        this.dragCurrentY = this.maxAllowedY;
                    }
                },

                doDragAbsolute(e) {
                    if (!this.isDragging) return;
                    let rect = e.currentTarget.getBoundingClientRect();
                    let y = e.clientY - rect.top;

                    let snappedY = Math.floor(y / 15) * 15;

                    if (snappedY < 0) snappedY = 0;
                    if (snappedY > (this.totalDurasiJam * 60)) snappedY = this.totalDurasiJam * 60;

                    // --- MENCEGAH TARIKAN KE MASA LALU ATAU EVENT LAIN ---
                    if (this.minAllowedYEvent !== undefined && snappedY < this.minAllowedYEvent) {
                        snappedY = this.minAllowedYEvent;
                    }
                    if (this.maxAllowedY !== undefined && snappedY > this.maxAllowedY) {
                        snappedY = this.maxAllowedY;
                    }
                    // -------------------------------------

                    this.dragCurrentY = snappedY;
                },

                stopDragAbsolute() {
                    if (this.isDragging) {
                        let startMin = this.dragTop;
                        let endMin = this.dragTop + this.dragHeight;

                        let sH = Math.floor(startMin / 60) + this.bukaJam;
                        let sM = Math.floor(startMin % 60);
                        let eH = Math.floor(endMin / 60) + this.bukaJam;
                        let eM = Math.floor(endMin % 60);

                        let startHStr = String(sH).padStart(2, '0') + ':' + String(sM).padStart(2, '0');
                        let endHStr = String(eH).padStart(2, '0') + ':' + String(eM).padStart(2, '0');

                        // Dispatch event for Admin Modal
                        window.dispatchEvent(new CustomEvent('open-jalur-tol', {
                            detail: {
                                ruangan_id: this.dragRoom,
                                ruangan_nama: this.dragRoomName,
                                tanggal: this.dragDate,
                                jam: startHStr,
                                jam_selesai: endHStr
                            }
                        }));
                    }
                    this.isDragging = false;
                    this.dragRoom = null;
                }
            }));
        });
    </script>
</x-eoffice::manajemen-ruangan.layout>