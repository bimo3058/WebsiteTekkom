<div data-mobile-sidebar class="sidebar">
    @php
        $sidebarRoles = auth()->user()->roles->pluck('name')->toArray();
        $showDashboardAnalitik = count(array_intersect($sidebarRoles, ['superadmin', 'admin', 'admin_kemahasiswaan', 'gpm', 'dpm', 'ketua_departemen'])) > 0;
        $showManajemenPengguna = count(array_intersect($sidebarRoles, ['superadmin', 'admin', 'admin_kemahasiswaan', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit'])) > 0;

        $mainDashboardUrl = in_array('superadmin', $sidebarRoles) ? route('superadmin.dashboard') : route('dashboard');
        $currentRoute = request()->route()->getName();
    @endphp

    <style>
        .sidebar {
            display: flex !important;
            flex-direction: column !important;
            height: 100vh !important;
        }

        .sb-brand {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 14px 14px;
            border-bottom: 1px solid #DFE1E7;
            min-height: 60px;
            flex-shrink: 0;
        }

        .sb-brand-logo {
            width: 32px;
            height: 32px;
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sb-brand-text {
            flex: 1;
            min-width: 0;
        }

        .sb-brand-name {
            font-family: 'Geist', 'Inter Tight', sans-serif;
            font-weight: 700;
            font-size: 14px;
            color: #0D0D12;
            letter-spacing: -.01em;
            line-height: 1.2;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sb-brand-tag {
            font-size: 9px;
            color: #808897;
            font-weight: 500;
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sb-collapse-btn {
            flex-shrink: 0;
            width: 28px;
            height: 28px;
            border-radius: 7px;
            border: 1px solid #DFE1E7;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            color: #666D80;
            transition: background .15s, border-color .15s, color .15s;
            padding: 0;
            margin-left: auto;
        }

        .sb-collapse-btn:hover {
            background: #F6F8FA;
            border-color: #C1C7CF;
            color: #0D0D12;
        }

        .sidebar-collapsed .sb-brand {
            justify-content: center;
        }

        .sidebar-collapsed .sb-collapse-btn {
            margin-left: 0;
        }

        .sb-nav {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            padding: 6px 10px 10px;
            display: flex;
            flex-direction: column;
            gap: 1px;
        }

        .sb-nav::-webkit-scrollbar {
            width: 3px;
        }

        .sb-nav::-webkit-scrollbar-track {
            background: transparent;
        }

        .sb-nav::-webkit-scrollbar-thumb {
            background: #DFE1E7;
            border-radius: 9999px;
        }

        .sb-section-label {
            font-size: 10px;
            font-weight: 600;
            color: #808897;
            letter-spacing: .06em;
            text-transform: uppercase;
            padding: 12px 10px 5px;
            white-space: nowrap;
        }

        .sb-footer {
            padding: 8px 10px 12px;
            border-top: 1px solid #DFE1E7;
            display: flex;
            flex-direction: column;
            gap: 1px;
            flex-shrink: 0;
        }

        /* Submenu bergaya SICATA (Modules/Capstone .sb-sublist/.sb-subitem): garis pemandu
           vertikal di kiri, item 28px rata kiri, aktif = latar lembut + pil navy.
           Ditulis di sini (bukan di layout) karena style ini dimuat paling akhir,
           jadi menimpa aturan .sidebar-dropdown-menu/.sub-item di ketiga layout. */
        .sidebar-dropdown-menu {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.25s ease;
            display: flex;
            flex-direction: column;
            gap: 1px;
            margin: 0 14px;
            padding: 0 0 0 10px;
            border-left: 1px solid var(--c-border, #DFE1E7);
        }

        .sidebar-dropdown.open .sidebar-dropdown-menu {
            max-height: 300px;
            padding-top: 2px;
            padding-bottom: 4px;
        }

        .sidebar-dropdown.open .dropdown-arrow {
            transform: rotate(180deg);
        }

        .sidebar .sidebar-dropdown .sub-item {
            height: 28px;
            flex-shrink: 0;
            margin: 0;
            padding: 0 8px !important;
            font-size: 13px;
            white-space: nowrap;
        }

        /* Induk dropdown tidak di-highlight saat sidebar terbuka — penanda aktif cukup di
           sub-item. Saat diciutkan sub-item tersembunyi, jadi highlight induk dipertahankan. */
        body:not(.sidebar-collapsed) .sidebar .sidebar-dropdown-toggle.active {
            background: transparent;
            color: var(--c-fg-sec, #353849);
            font-weight: 500;
        }

        body:not(.sidebar-collapsed) .sidebar .sidebar-dropdown-toggle.active:hover {
            background: var(--c-bg, #F6F8FA);
            color: var(--c-fg, #0D0D12);
        }

        body:not(.sidebar-collapsed) .sidebar .sidebar-dropdown-toggle.active::before {
            display: none;
        }

        body:not(.sidebar-collapsed) .sidebar .sidebar-dropdown-toggle.active svg {
            color: var(--c-fg-muted, #666D80);
        }

        .sidebar .sidebar-dropdown .sub-item .nav-label {
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sidebar-collapsed .sb-section-label,
        .sidebar-collapsed .nav-label,
        .sidebar-collapsed .sb-brand-text,
        .sidebar-collapsed .dropdown-arrow,
        .sidebar-collapsed .sidebar-dropdown-menu {
            display: none !important;
        }
    </style>

    <div class="sb-brand">
        <div class="sb-brand-logo">
            <img src="{{ asset('images/logo-undip.png') }}" alt="UNDIP"
                style="width:32px;height:32px;object-fit:contain;">
        </div>
        <div x-show="sidebarOpen" x-transition:enter="transition duration-150 ease-out"
            x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" class="sb-brand-text">
            <div class="sb-brand-name">SIMENMA</div>
            <div class="sb-brand-tag">Sistem Manajemen Mahasiswa</div>
        </div>
        <button @click="sidebarOpen = !sidebarOpen" class="sb-collapse-btn" title="Toggle Sidebar">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                stroke-linecap="round" stroke-linejoin="round" style="transition:transform .25s ease;"
                :style="sidebarOpen ? '' : 'transform:rotate(180deg)'">
                <path d="M15 18l-6-6 6-6" />
            </svg>
        </button>
    </div>

    <nav class="sb-nav">
        <div x-show="sidebarOpen" class="sb-section-label">Main Menu</div>

        @if($showDashboardAnalitik)
            <a href="{{ route('manajemenmahasiswa.dashboard') }}"
                class="{{ $currentRoute === 'manajemenmahasiswa.dashboard' ? 'active' : '' }}">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/home-01.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow:1;">Dashboard</span>
            </a>
        @endif

        @php
            $isKetua = (bool) array_intersect($sidebarRoles, ['ketua_unit', 'wakil_ketua_unit', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_himpunan', 'wakil_ketua_himpunan']);
            $isAdminVerifier = (bool) array_intersect($sidebarRoles, ['admin', 'admin_kemahasiswaan', 'superadmin', 'dpm']);
            $isStaffHimpunan = in_array('staff_himpunan', $sidebarRoles) && !$isKetua && !$isAdminVerifier;

            $pengumumanDropdownActive = request()->routeIs('manajemenmahasiswa.pengumuman.*');

            // Hitungan pending pengumuman tidak lagi dipakai di sini — semuanya
            // pindah ke lonceng notifikasi topbar (NotifikasiTugasService).
        @endphp

        @if($isKetua || $isAdminVerifier)
            {{-- Dropdown Pengumuman — untuk ketua/admin yang bisa verifikasi pengumuman orang lain --}}
            <div class="sidebar-dropdown {{ $pengumumanDropdownActive ? 'open' : '' }}">
                <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $pengumumanDropdownActive ? 'active' : '' }}"
                    onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                    <span class="nav-icon d-inline-flex">
                        {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/announcement-01.svg'))) !!}
                    </span>
                    <span class="nav-label" style="flex-grow: 1;">Pengumuman</span>
                    <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </a>
                <div class="sidebar-dropdown-menu">
                    <a href="{{ route('manajemenmahasiswa.pengumuman.index') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.pengumuman.index') || request()->routeIs('manajemenmahasiswa.pengumuman.show') || request()->routeIs('manajemenmahasiswa.pengumuman.create') || request()->routeIs('manajemenmahasiswa.pengumuman.edit') ? 'active' : '' }}">
                        <span class="nav-label">Daftar Pengumuman</span>
                    </a>
                    <a href="{{ route('manajemenmahasiswa.pengumuman.verifikasi.index') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.pengumuman.verifikasi.*') ? 'active' : '' }}">
                        <span class="nav-label">Verifikasi Pengumuman</span>
                    </a>
                </div>
            </div>

        @elseif($isStaffHimpunan)
            {{-- Dropdown Pengumuman — untuk staff himpunan: lihat daftar + status verifikasi miliknya --}}
            <div class="sidebar-dropdown {{ $pengumumanDropdownActive ? 'open' : '' }}">
                <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $pengumumanDropdownActive ? 'active' : '' }}"
                    onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                    <span class="nav-icon d-inline-flex">
                        {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/announcement-01.svg'))) !!}
                    </span>
                    <span class="nav-label" style="flex-grow: 1;">Pengumuman</span>
                    <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </a>
                <div class="sidebar-dropdown-menu">
                    <a href="{{ route('manajemenmahasiswa.pengumuman.index') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.pengumuman.index') || request()->routeIs('manajemenmahasiswa.pengumuman.show') || request()->routeIs('manajemenmahasiswa.pengumuman.create') || request()->routeIs('manajemenmahasiswa.pengumuman.edit') ? 'active' : '' }}">
                        <span class="nav-label">Daftar Pengumuman</span>
                    </a>
                    <a href="{{ route('manajemenmahasiswa.pengumuman.riwayat.verifikasi') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.pengumuman.riwayat.verifikasi') ? 'active' : '' }}">
                        <span class="nav-label">Status Verifikasi</span>
                    </a>
                </div>
            </div>

        @else
            {{-- Pengumuman — menu tunggal untuk mahasiswa, alumni, dosen, pengurus:
                 role ini hanya membaca pengumuman, tidak ada submenu verifikasi. --}}
            <a href="{{ route('manajemenmahasiswa.pengumuman.index') }}"
                class="{{ request()->routeIs('manajemenmahasiswa.pengumuman.*') ? 'active' : '' }}">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/announcement-01.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow:1;">Pengumuman</span>
            </a>
        @endif

        <div x-show="sidebarOpen" class="sb-section-label">Direktori Mahasiswa</div>
        @php
            $isDirektoriActive = request()->routeIs('manajemenmahasiswa.direktori.*');
            $canViewAll = (bool) array_intersect($sidebarRoles, ['superadmin', 'admin_kemahasiswaan', 'gpm', 'dpm', 'ketua_departemen', 'dosen', 'pengurus_himpunan', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit', 'staff_himpunan', 'mahasiswa', 'alumni']);
            $mahasiswaRoute = $canViewAll ? route('manajemenmahasiswa.direktori.mahasiswa.index') : route('manajemenmahasiswa.direktori.mahasiswa.profil');
            $alumniRoute = $canViewAll ? route('manajemenmahasiswa.direktori.alumni.index') : route('manajemenmahasiswa.direktori.alumni.profil');

            // Tidak ada lagi subbab "Profil Saya": halaman itu isinya sama persis dengan
            // halaman detail mahasiswa. Sekarang mahasiswa mencari namanya di daftar,
            // lalu tombol Download CV & Edit muncul sendiri di halaman detail miliknya.
        @endphp
        <div class="sidebar-dropdown {{ $isDirektoriActive ? 'open' : '' }}">
            <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $isDirektoriActive ? 'active' : '' }}"
                onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/users-01.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow: 1;">Mahasiswa & Alumni</span>
                <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                    <path d="m6 9 6 6 6-6" />
                </svg>
            </a>
            <div class="sidebar-dropdown-menu">
                <a href="{{ $mahasiswaRoute }}"
                    class="sub-item {{ request()->routeIs('manajemenmahasiswa.direktori.mahasiswa.*') ? 'active' : '' }}">
                    <span class="nav-label">Mahasiswa</span>
                </a>
                <a href="{{ $alumniRoute }}"
                    class="sub-item {{ request()->routeIs('manajemenmahasiswa.direktori.alumni.*') ? 'active' : '' }}">
                    <span class="nav-label">Alumni</span>
                </a>
            </div>
        </div>

        <div x-show="sidebarOpen" class="sb-section-label">Manajemen</div>

        @if($showManajemenPengguna)
            <a href="{{ route('manajemenmahasiswa.pengguna.index') }}"
                class="{{ request()->routeIs('manajemenmahasiswa.pengguna.*') ? 'active' : '' }}">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/users-03.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow:1;">Permission</span>
            </a>
        @endif

        @php
            $kegiatanRoutes = ['manajemenmahasiswa.proker.*', 'manajemenmahasiswa.pelaksanaan.*', 'manajemenmahasiswa.kegiatan.*'];
            $kegiatanActive = collect($kegiatanRoutes)->contains(fn($r) => request()->routeIs($r));
            // Rencana Proker & Pelaksanaan kini punya daftar akses yang sama —
            // satu variabel supaya keduanya tidak lepas sinkron dari route middleware.
            $canViewKegiatanHimpunan = (bool) array_intersect($sidebarRoles, ['superadmin', 'admin_kemahasiswaan', 'dpm', 'gpm', 'ketua_departemen', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit', 'staff_himpunan']);
        @endphp
        <div class="sidebar-dropdown {{ $kegiatanActive ? 'open' : '' }}">
            <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $kegiatanActive ? 'active' : '' }}"
                onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/calendar.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow: 1;">Kegiatan</span>
                <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                    <path d="m6 9 6 6 6-6" />
                </svg>
            </a>
            <div class="sidebar-dropdown-menu">
                @if($canViewKegiatanHimpunan)
                    <a href="{{ route('manajemenmahasiswa.proker.index') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.proker.*') ? 'active' : '' }}">
                        <span class="nav-label">Rencana Proker</span>
                    </a>
                @endif
                @if($canViewKegiatanHimpunan)
                    <a href="{{ route('manajemenmahasiswa.pelaksanaan.index') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.pelaksanaan.*') ? 'active' : '' }}">
                        <span class="nav-label">Pelaksanaan Kegiatan</span>
                    </a>
                @endif
                <a href="{{ route('manajemenmahasiswa.kegiatan.index') }}"
                    class="sub-item {{ request()->routeIs('manajemenmahasiswa.kegiatan.*') ? 'active' : '' }}">
                    <span class="nav-label">Laporan & Arsip</span>
                </a>
            </div>
        </div>

        {{-- Daftar putih, bukan daftar larangan, dan isinya disalin dari middleware
        route verifikasi.index. Pola sebelumnya menyembunyikan menu untuk siapa pun
        yang memegang role dosen — padahal role menumpuk: akun GPM memegang
        "dosen" + "gpm" sekaligus, sehingga menunya hilang karena role dosennya,
        bukan karena keputusan tentang GPM. Daftar putih membuat yang boleh masuk
        tertulis eksplisit, dan role di luar daftar (mis. dosen_koor) tidak lagi
        melihat menu yang berujung 403.

        DPM sengaja TIDAK termasuk (22 Sep 2026) — pemilik modul memutuskan DPM
        tidak perlu bisa melihat bab Verifikasi Data mahasiswa sama sekali,
        bukan sekadar dibuat read-only. Lihat VerifikasiController::isPengawas(). --}}
        @php
            $canViewVerifikasi = (bool) array_intersect($sidebarRoles, [
                'mahasiswa', 'alumni',
                'pengurus_himpunan', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit', 'staff_himpunan',
                'superadmin', 'admin_kemahasiswaan',
                'ketua_departemen', 'gpm',
            ]);
        @endphp
        @if($canViewVerifikasi)
            @php
                // Dropdown terbuka/toggle aktif kalau berada di salah satu dari
                // ketiga subbab. $verifIndexActive & $verifRewardActive dipakai
                // terpisah untuk state aktif per-link, supaya Klaim Prestasi
                // (route sendiri, tanpa query "tab") tidak ikut ke-highlight
                // sebagai Verifikasi Prestasi begitu juga sebaliknya.
                $verifActive = request()->routeIs('manajemenmahasiswa.verifikasi.*');
                $verifIndexActive = request()->routeIs('manajemenmahasiswa.verifikasi.index');
                $verifRewardActive = request()->routeIs('manajemenmahasiswa.verifikasi.reward.*');
                $verifTab = request('tab', 'prestasi');

                // Jumlah pending prestasi/riwayat/klaim reward kini dihitung oleh
                // NotifikasiTugasService dan tampil di lonceng topbar.

                // Alumni cuma bisa lihat (tidak lagi verifikasi/klaim aktif),
                // jadi labelnya dibuat "Riwayat ..." biar tidak menyesatkan.
                // Role lain (mahasiswa, pengurus, superadmin, dst) tetap pakai
                // istilah "Verifikasi"/"Klaim" karena mereka memang jadi aktor.
                $isAlumniSidebar = in_array('alumni', $sidebarRoles);
                $verifLabelPrestasi = $isAlumniSidebar ? 'Riwayat Prestasi' : 'Verifikasi Prestasi';
                $verifLabelKlaim = $isAlumniSidebar ? 'Riwayat Klaim Prestasi' : 'Klaim Prestasi';
                $verifLabelKegiatan = $isAlumniSidebar ? 'Riwayat Kegiatan' : 'Verifikasi Kegiatan';
            @endphp
            <div class="sidebar-dropdown {{ $verifActive ? 'open' : '' }}">
                <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $verifActive ? 'active' : '' }}"
                    onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                    <span class="nav-icon d-inline-flex">
                        {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/check-square-1.svg'))) !!}
                    </span>
                    <span class="nav-label" style="flex-grow: 1;">Verifikasi Data</span>
                    <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                        <path d="m6 9 6 6 6-6" />
                    </svg>
                </a>
                <div class="sidebar-dropdown-menu">
                    <a href="{{ route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi']) }}"
                        class="sub-item {{ $verifIndexActive && $verifTab === 'prestasi' ? 'active' : '' }}">
                        <span class="nav-label">{{ $verifLabelPrestasi }}</span>
                    </a>
                    <a href="{{ route('manajemenmahasiswa.verifikasi.reward.index') }}"
                        class="sub-item {{ $verifRewardActive ? 'active' : '' }}">
                        <span class="nav-label">{{ $verifLabelKlaim }}</span>
                    </a>
                    <a href="{{ route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat']) }}"
                        class="sub-item {{ $verifIndexActive && $verifTab === 'riwayat' ? 'active' : '' }}">
                        <span class="nav-label">{{ $verifLabelKegiatan }}</span>
                    </a>
                </div>
            </div>
        @endif

        <div x-show="sidebarOpen" class="sb-section-label">Komunikasi & Layanan</div>

        @php
            $forumDropdownActive = request()->routeIs('manajemenmahasiswa.forum.*');
        @endphp
        @php
            $canSeeForumReports = in_array('superadmin', $sidebarRoles) || in_array('admin', $sidebarRoles) || in_array('admin_kemahasiswaan', $sidebarRoles);
        @endphp
        <div class="sidebar-dropdown {{ $forumDropdownActive ? 'open' : '' }}">
            <a href="javascript:void(0)" role="button" class="sidebar-dropdown-toggle {{ $forumDropdownActive ? 'active' : '' }}"
                onclick="event.stopPropagation(); this.closest('.sidebar-dropdown').classList.toggle('open')">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/message-text-square.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow: 1;">Forum Diskusi</span>
                <svg class="dropdown-arrow" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transition: transform 0.2s;">
                    <path d="m6 9 6 6 6-6" />
                </svg>
            </a>
            <div class="sidebar-dropdown-menu">
                @php
                    $forumOnlyActive = request()->routeIs('manajemenmahasiswa.forum.*')
                        && !request()->routeIs('manajemenmahasiswa.forum.my')
                        && !request()->routeIs('manajemenmahasiswa.forum.leaderboard')
                        && !request()->routeIs('manajemenmahasiswa.forum.reports');
                @endphp
                <a href="{{ route('manajemenmahasiswa.forum.index') }}"
                    class="sub-item {{ $forumOnlyActive ? 'active' : '' }}">
                    <span class="nav-label">Forum</span>
                </a>
                <a href="{{ route('manajemenmahasiswa.forum.my') }}"
                    class="sub-item {{ request()->routeIs('manajemenmahasiswa.forum.my') ? 'active' : '' }}">
                    <span class="nav-label">Forum Saya</span>
                </a>
                <a href="{{ route('manajemenmahasiswa.forum.leaderboard') }}"
                    class="sub-item {{ request()->routeIs('manajemenmahasiswa.forum.leaderboard') ? 'active' : '' }}">
                    <span class="nav-label">Leaderboard</span>
                </a>
                @if($canSeeForumReports)
                    <a href="{{ route('manajemenmahasiswa.forum.reports') }}"
                        class="sub-item {{ request()->routeIs('manajemenmahasiswa.forum.reports') ? 'active' : '' }}">
                        <span class="nav-label">Laporan</span>
                    </a>
                @endif
            </div>
        </div>

        @if(array_intersect($sidebarRoles, ['mahasiswa', 'pengurus_himpunan', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit', 'staff_himpunan', 'superadmin', 'admin', 'admin_kemahasiswaan', 'gpm', 'dosen', 'dosen_koordinator', 'dpm', 'ketua_departemen']))
            <a href="{{ route('manajemenmahasiswa.pengaduan.index') }}"
                class="{{ request()->routeIs('manajemenmahasiswa.pengaduan.*') ? 'active' : '' }}">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/headphone-01.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow:1;">Layanan Pengaduan</span>
            </a>
        @endif

        {{-- Buku catatan GPM; daftar putih disalin dari middleware route konseling.* --}}
        @if(array_intersect($sidebarRoles, ['gpm', 'superadmin']))
            <a href="{{ route('manajemenmahasiswa.konseling.index') }}"
                class="{{ request()->routeIs('manajemenmahasiswa.konseling.*') ? 'active' : '' }}">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/heart.svg'))) !!}
                </span>
                <span class="nav-label" style="flex-grow:1;">Catatan Konseling</span>
            </a>
        @endif
    </nav>

    <div class="sb-footer">
        <a href="{{ $mainDashboardUrl }}" class="btn-logout">
            <span class="nav-icon d-inline-flex">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:16px;height:16px;">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </span>
            <span class="nav-label">Kembali ke SITKOM</span>
        </a>

        <a href="{{ route('profile.edit') }}" class="btn-logout">
            <span class="nav-icon d-inline-flex">
                {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/gear.svg'))) !!}
            </span>
            <span class="nav-label">Settings</span>
        </a>

        <a href="#" class="btn-logout">
            <span class="nav-icon d-inline-flex">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"
                    stroke-linejoin="round" style="width: 16px; height: 16px;">
                    <path d="M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 015 0c0 1.5-2.5 2-2.5 3.5M12 17h.01" />
                </svg>
            </span>
            <span class="nav-label">Help & Center</span>
        </a>

        <form action="{{ route('logout') }}" method="POST" style="margin-bottom: 0;">
            @csrf
            <button class="btn-logout" type="submit" style="color: #DF1C41;">
                <span class="nav-icon d-inline-flex">
                    {!! str_replace(['#0D0D12', 'black'], 'currentColor', file_get_contents(public_path('images/icons/log-out-01.svg'))) !!}
                </span>
                <span class="nav-label" style="color: #DF1C41 !important;">Logout</span>
            </button>
        </form>
    </div>
</div>
