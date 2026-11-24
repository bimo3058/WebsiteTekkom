<x-dynamic-component :component="$layout">

    <style>
        /* Badge status, tingkat, reward, kotak isian form, dan modal:
           partials/sitkom-ui. */

        /* ── Empty State ── */
        .empty-state {
            text-align: center;
            padding: 60px 24px;
            color: var(--c-fg-muted);
        }

        .empty-state .empty-icon {
            display: flex;
            justify-content: center;
            margin-bottom: 12px;
            color: var(--c-border);
        }

        /* Tombol sekunder di dalam modal (picker mata kuliah), bukan aksi baris. */
        .btn-claim {
            background: var(--c-primary-subtle);
            color: var(--c-primary);
            border: 1px solid rgba(11, 38, 110, 0.18);
            padding: 5px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s;
        }

        .btn-claim:hover {
            background: rgba(11, 38, 110, 0.12);
            border-color: var(--c-primary-border);
        }

        /* Semua aksi baris berkumpul di menu "⋯" kolom Aksi (partials/aksi-menu),
       sama seperti Direktori Mahasiswa & halaman admin. Kerangka modal (.tp-*)
       & .btn-tinjau ada di partials/tinjau-modal-styles.blade.php — dipakai
       bersama admin. */

        /* Satu-satunya tombol berlatar pekat dalam sebuah baris: navy mengikuti tombol
       primer halaman Superadmin. Hierarkinya dibawa oleh bobot latar (pekat vs
       tipis berbingkai), bukan dengan melepas label Tinjau — labelnya tetap ada
       supaya seragam dengan tabel Riwayat Kegiatan dan halaman admin. */
        .btn-aksi-utama {
            background: var(--c-primary, #0B266E);
            color: #fff;
            border: 1px solid var(--c-primary, #0B266E);
            padding: 6px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all .15s;
            white-space: nowrap;
        }

        .btn-aksi-utama:hover {
            background: var(--c-primary-hover);
            border-color: var(--c-primary-hover);
        }

        /* Kuota habis: tombolnya tetap ada supaya kolom Aksi tidak berubah bentuk,
       tapi kelabu — langkah itu memang sudah tidak bisa diambil. */
        .btn-aksi-utama:disabled {
            background: var(--c-border-strong);
            border-color: var(--c-border-strong);
            cursor: not-allowed;
        }

        .btn-aksi-utama:disabled:hover {
            background: var(--c-border-strong);
            border-color: var(--c-border-strong);
        }

        .jatah-preview {
            margin-top: 10px;
            padding: 10px 12px;
            border-radius: 10px;
            background: var(--c-primary-subtle);
            border: 1px solid rgba(11, 38, 110, 0.18);
            font-size: 14px;
            color: var(--c-primary);
        }

        .jatah-preview strong {
            font-weight: 700;
        }

        /* Kombinasi yang tidak berhak reward (finalis kegiatan invention/expo/fair) */
        .jatah-preview--kosong {
            background: var(--c-error-subtle, #FADAE1);
            border-color: var(--c-error, #DF1C41);
            color: var(--c-error, #DF1C41);
        }

        /* Ringkasan kuota di kanan toolbar tabel — mirip badge "N/3 slots used"
       di Title Bidding Capstone (SICATA): sisa jatah dibaca sejajar judul,
       bukan sebagai strip tambahan di atas tabel. Toolbar-nya sudah
       space-between + flex-wrap, jadi di layar sempit kelompok ini turun
       sendiri ke baris berikutnya. */
        .kuota-toolbar {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            min-width: 0;
        }

        .kuota-ringkas {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }

        .kuota-ringkas-label {
            font-size: 12px;
            color: var(--c-fg-muted);
            font-weight: 500;
        }

        /* Daftar aturan di modal Aturan & rincian — isi .tinjau-info biasa */
        .kuota-aturan {
            margin: 0;
            padding-left: 18px;
            font-size: 12.5px;
            line-height: 1.6;
        }

        .kuota-aturan li+li {
            margin-top: 4px;
        }

        /* Callout "Kuota reward penuh" — padanan alert "Limit Reached" di Title
       Bidding Capstone: ikon, judul, satu kalimat jalan keluar. Strukturnya menyalin
       .alert-info di halaman Pengumuman, warnanya token warning. Hanya tampil
       bila ada kelompok yang penuh, jadi tidak jadi hiasan permanen. */
        .kuota-callout {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px 16px;
            margin-bottom: 16px;
            border-radius: 10px;
            background: var(--c-warning-subtle, #F9ECCB);
            border: 1px solid var(--c-warning, #956321);
            color: var(--c-warning, #956321);
        }

        .kuota-callout svg {
            flex-shrink: 0;
            margin-top: 1px;
        }

        .kuota-callout-judul {
            font-size: 13px;
            font-weight: 700;
            margin: 0 0 2px;
        }

        .kuota-callout-isi {
            font-size: 12px;
            font-weight: 500;
            line-height: 1.5;
            margin: 0;
        }

        /* Rincian kuota tinggal di dalam modal, bukan menumpuk di atas tabel:
       di modul ini detail selalu dibaca lewat modal (pemicunya .btn-tinjau),
       jadi angka "2/2" tetap bisa diperiksa tanpa mendorong tabel keluar
       layar. Isinya memakai kelas yang sudah ada — .tinjau-info, .kuota-pill,
       .tp-chip — supaya tidak lahir pola baru. */
        .kuota-grup+.kuota-grup {
            margin-top: 18px;
        }

        .kuota-grup-judul {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 7px;
        }

        .kuota-grup-judul .tp-pane-heading {
            margin: 0;
        }

        .aturan-box {
            background: #fff;
            border: 1px solid var(--c-border);
            border-radius: 12px;
            padding: 12px 14px;
            margin-bottom: 14px;
        }

        .aturan-box-title {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 14px;
            font-weight: 700;
            color: var(--c-fg);
            margin-bottom: 10px;
        }

        /* Picker usulan mata kuliah (reward) */
        .mk-chosen {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 10px;
        }

        /* Satu baris per MK terpilih: nama MK di kiri, kolom tahun ajarannya di kanan */
        .mk-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .mk-row .mk-chip {
            flex: 1;
            min-width: 0;
            justify-content: space-between;
        }

        .mk-row .mk-row-ta {
            width: 150px;
            flex-shrink: 0;
        }

        /* Chip ringkas untuk sel tabel. Dibiarkan satu baris (tidak wrap) supaya
           nama MK panjang tidak pecah jadi beberapa baris; kolom melebar dan
           tabel sudah bisa discroll horizontal. Daftar utuhnya ada di modal Tinjau. */
        .mk-sel {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }

        .mk-sel-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .mk-sel-ta {
            font-size: 11px;
            color: var(--c-fg-muted);
            white-space: nowrap;
        }

        /* Tabel Klaim Prestasi di layar sempit (laptop ≤ 1680px): tanpa ini tabel
           selebar ±1270px dan kolom Aksi (Ajukan Reward / Tinjau) terdorong keluar
           layar. Di atas 1680px tabel sudah muat, jadi tidak diubah sama sekali.
           Gaya sel ditulis inline di markup, jadi di sini perlu !important —
           hanya di dalam media query ini. Hanya padding yang dikecilkan; nama MK
           dan tahun ajarannya TETAP sejajar dalam satu baris di semua lebar
           layar (keputusan Surya). */
        @media (max-width: 1680px) {
            .klaim-table {
                min-width: 0 !important;
            }

            .klaim-table th,
            .klaim-table td {
                padding-left: 8px !important;
                padding-right: 8px !important;
            }

            .klaim-table th:first-child,
            .klaim-table td:first-child {
                padding-left: 12px !important;
                padding-right: 4px !important;
                width: 40px !important;
            }

            .klaim-table th[style*="min-width:180px"],
            .klaim-table td[style*="min-width:180px"] {
                min-width: 130px !important;
            }

            /* Jaring pengaman: kalau tabel tetap harus digeser, kolom Aksi
               menempel di tepi kanan supaya tombol "⋯" tidak hilang dari pandangan. */
            .klaim-table th:last-child,
            .klaim-table td:last-child {
                position: sticky;
                right: 0;
                box-shadow: -8px 0 8px -8px rgba(15, 23, 42, .12);
            }

            .klaim-table th:last-child {
                background: #FAFAFA;
            }

            .klaim-table td:last-child {
                background: #fff;
            }

            .klaim-table tr:hover td:last-child {
                background: #FAFAFA;
            }

            /* Sel yang menempel membentuk lapisan sendiri, jadi sel baris di
               bawahnya bisa menimpa menu "⋯" yang sedang terbuka — sel yang
               aktif dinaikkan di atas yang lain. */
            .klaim-table td:last-child:focus-within {
                z-index: 5;
            }
        }

        .mk-sel-tag {
            display: inline-flex;
            align-items: center;
            font-size: 11px;
            font-weight: 600;
            color: var(--c-primary);
            background: var(--c-primary-subtle);
            border: 1px solid rgba(11, 38, 110, 0.18);
            border-radius: 50px;
            padding: 2px 8px;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .mk-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            color: var(--c-primary);
            background: var(--c-primary-subtle);
            border: 1px solid rgba(11, 38, 110, 0.18);
            border-radius: 50px;
            padding: 4px 6px 4px 12px;
        }

        /* Nama MK di baris atas, SKS + tahun ajaran di bawahnya — dua baris
           supaya tidak terpotong acak di kolom kanan yang sempit. */
        .mk-chip {
            border-radius: 12px;
        }

        .mk-chip .mk-teks {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-width: 0;
            overflow-wrap: anywhere;
            line-height: 1.3;
        }

        .mk-chip .mk-sks {
            font-size: 11px;
            font-weight: 500;
            color: var(--c-primary-border);
        }

        .mk-chip .mk-remove {
            /* Ukuran dikunci: nama MK panjang membungkus di kolom sempit dan tanpa
               flex-shrink:0 tombol ikut terjepit jadi lonjong / menimpa teks. */
            flex: 0 0 18px;
            width: 18px;
            height: 18px;
            padding: 0;
            align-self: center;
            border-radius: 50%;
            background: rgba(11, 38, 110, 0.18);
            color: var(--c-primary);
            border: none;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            line-height: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .mk-chip .mk-remove:hover {
            background: var(--c-primary-border);
        }

        /* Petunjuk & catatan di bawah pilihan mata kuliah: poin-poin pendek,
           satu ukuran huruf dan satu jarak baris untuk keduanya. */
        .mk-bantuan {
            margin: 6px 0 0;
            padding-left: 16px;
            font-size: 11.5px;
            line-height: 1.55;
            color: var(--c-fg-muted);
        }

        .mk-bantuan li+li {
            margin-top: 3px;
        }

        .mk-bantuan-judul {
            margin: 14px 0 0;
            font-size: 11.5px;
            font-weight: 700;
            color: var(--c-fg-sec);
        }

        .mk-counter {
            font-size: 13px;
            font-weight: 600;
            color: var(--c-fg-muted);
            margin-top: 8px;
        }

        .mk-counter.over {
            color: var(--c-error);
        }

        /* Preview styles */
        .preview-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 10px;
        }

        .preview-item {
            position: relative;
            width: 100px;
            text-align: center;
        }

        .preview-item img {
            width: 100px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid var(--c-border);
            cursor: pointer;
            transition: opacity .15s;
        }

        .preview-item img:hover {
            opacity: 0.8;
        }

        .preview-item .preview-name {
            font-size: 11px;
            color: var(--c-fg-muted);
            margin-top: 4px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        /* Hanya posisi; warna & ukuran dari .mk-btn. */
        .preview-item .preview-remove {
            position: absolute;
            top: 4px;
            right: 4px;
            z-index: 2;
        }

        .doc-preview-list {
            margin-top: 10px;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }

        .doc-preview-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: #fafafa;
            border: 1px solid var(--c-border);
            border-radius: 10px;
            font-size: 14px;
        }

        .doc-preview-item .doc-icon {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 11px;
            color: #fff;
            flex-shrink: 0;
        }

        .doc-preview-item .doc-icon.pdf {
            background: var(--c-error);
        }

        /* Warna jenis berkas mengikuti konvensi umum (PDF merah, DOC biru, XLS hijau,
           PPT oranye), sengaja di luar palet SITKOM supaya langsung dikenali. */
        .doc-preview-item .doc-icon.doc {
            background: #2563eb;
        }

        .doc-preview-item .doc-icon.xls {
            background: #16a34a;
        }

        .doc-preview-item .doc-icon.ppt {
            background: #ea580c;
        }

        .doc-preview-item .doc-icon.other {
            background: var(--c-fg-muted);
        }

        .doc-preview-item .doc-name {
            flex: 1;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            color: var(--c-fg-sec);
        }

        .doc-preview-item .doc-remove {
            flex-shrink: 0;
        }

        /* Lightbox */
        .lightbox-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.85);
            z-index: 99999;
            justify-content: center;
            align-items: center;
            cursor: pointer;
        }

        .lightbox-overlay.active {
            display: flex;
        }

        .lightbox-overlay img {
            max-width: 90%;
            max-height: 90%;
            border-radius: 14px;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.5);
            cursor: default;
        }

        .lightbox-close {
            position: absolute;
            top: 20px;
            right: 30px;
            color: #fff;
            font-size: 36px;
            font-weight: 300;
            cursor: pointer;
            z-index: 100000;
            line-height: 1;
        }

        .lightbox-close:hover {
            color: var(--c-border);
        }

        /* Header & baris tabel disamakan dengan tabel User Management global
           (resources/views/superadmin/users/_table.blade.php): latar #FAFAFA
           polos, tanpa uppercase/letter-spacing, tanpa zebra-stripe, hover
           netral — sudah diatur lewat style inline pada thead/tr di bawah,
           jadi tidak perlu ditimpa lagi di sini. */
    </style>

    @include('manajemenmahasiswa::verifikasi.partials.tinjau-modal-styles')
    {{-- Juga mendeklarasikan token warna: layout mahasiswa (akun mahasiswa & alumni)
         tidak memuatnya, sehingga tanpa ini garis tabel & aksen navy hilang. --}}
    @include('manajemenmahasiswa::partials.sitkom-ui')

    @php
        // Dipakai juga oleh modal pengajuan yang berada di luar blok per-tab,
        // jadi didefinisikan di sini — bukan di dalam @if($tab === 'prestasi').
        $P = \Modules\ManajemenMahasiswa\Models\Prestasi::class;

        // Kuota reward dihitung di awal karena dipakai callout di atas kartu,
        // toolbar tabel, dan kolom Aksi. Variabel kuota hanya
        // dikirim controller untuk tab klaim.
        //
        // Yang dihitung penuh adalah disetujui + yang masih menunggu: slot
        // yang sudah dipesan pengajuan lain bukan slot yang tersisa.
        $kuotaSemuaPenuh = false;
        $grupPenuh       = [];
        $adaMenunggu     = false;
        // Ada kelompok tanpa batas → toolbar membaca "Kuota reward: tanpa batas"
        // diikuti pil "Kuota <kelompok terbatas>: sisa X dari N"
        $adaTanpaBatas   = in_array(null, $P::KUOTA_MAKS, true);
        if ($tab === 'klaim') {
            foreach ($P::KUOTA_MAKS as $grupCek => $maksCek) {
                if ($P::kuotaPenuh($grupCek, $kuotaTerpakai[$grupCek] ?? 0)) {
                    $grupPenuh[] = $P::KUOTA_LABELS[$grupCek];
                }
            }
            // Semua grup habis = tidak ada kategori apa pun yang masih bisa
            // lolos, jadi tombol Ajukan Reward di kolom Aksi boleh dikelabukan.
            // Selama ada kelompok tanpa batas, keadaan ini tidak pernah terjadi.
            // Kalau hanya salah satu yang habis, grupnya baru ketahuan setelah
            // mahasiswa memilih kategori — rambunya menyusul di dalam modal.
            $kuotaSemuaPenuh = count($grupPenuh) === count($P::KUOTA_MAKS);
            $adaMenunggu     = array_sum($kuotaMenunggu ?? []) > 0;
        }
    @endphp

<!-- Page Header -->
    <x-manajemenmahasiswa::ui.page-header bordered
        :title="match($tab) { 'klaim' => 'Klaim Prestasi', 'riwayat' => 'Riwayat Kegiatan Saya', default => 'Prestasi Saya' }">
        @if($tab === 'prestasi')
            Ajukan prestasi lomba untuk diverifikasi admin. Prestasi yang sudah disetujui akan ditampilkan di halaman
            profil Anda pada bab Direktori Mahasiswa dan otomatis masuk ke fitur CV generator.
        @elseif($tab === 'klaim')
            Ajukan reward untuk prestasi Anda yang sudah disetujui pada verifikasi prestasi. Reward berupa
            peningkatan nilai mata kuliah sesuai dengan SK FT 774.
        @else
            Ajukan riwayat keikutsertaan kegiatan di luar sistem untuk diverifikasi admin. Riwayat yang sudah disetujui
            akan ditampilkan di halaman profil Anda pada bab Direktori Mahasiswa dan otomatis masuk ke fitur CV generator.
        @endif
    </x-manajemenmahasiswa::ui.page-header>

    <!-- Flash Messages -->
    <x-manajemenmahasiswa::ui.flash type="success" :message="session('success')" class="mb-3" />
    <x-manajemenmahasiswa::ui.flash type="error" :message="session('error')" class="mb-3" />
    @php
        // Gagal validasi dari form Ajukan Riwayat / Ajukan Prestasi: modalnya
        // dibuka lagi (lihat skrip di bawah) dan galatnya ditampilkan di dalam
        // modal itu, karena daftar di halaman tertutup lapisan modal. Kedua form
        // dibedakan lewat isian lama (old input) yang khas masing-masing.
        $bukaModal = null;
        if ($errors->any()) {
            $oldInput = session()->getOldInput();
            if (array_key_exists('nama_kegiatan_manual', $oldInput)) {
                $bukaModal = 'addRiwayatModal';
            } elseif (array_key_exists('nama_prestasi', $oldInput)) {
                $bukaModal = 'addPrestasiModal';
            }
        }
    @endphp
    <x-manajemenmahasiswa::ui.flash type="error" :messages="$bukaModal ? [] : $errors->all()" class="mb-3" />
    @php
        // Batasnya diambil dari controller, satu angka untuk form & validasinya
        $maksNama  = \Modules\ManajemenMahasiswa\Http\Controllers\VerifikasiController::MAKS_NAMA;
        $maksPeran = \Modules\ManajemenMahasiswa\Http\Controllers\VerifikasiController::MAKS_PERAN;

        $canSubmit = auth()->user()->hasAnyRole([
            'mahasiswa',
            'pengurus_himpunan',
            'ketua_himpunan', 'wakil_ketua_himpunan',
            'ketua_bidang', 'wakil_ketua_bidang',
            'ketua_unit', 'wakil_ketua_unit',
            'staff_himpunan',
            'superadmin',
            'admin_kemahasiswaan'
        ]);
    @endphp

    @if($tab === 'riwayat')
        <!-- Riwayat Kegiatan - Global Style Table Card -->
        <div
            style="background:#fff; border:1px solid var(--c-border); border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.04); display:flex; flex-direction:column; margin-bottom:18px;">
            <!-- Table Toolbar -->
            <div
                style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--c-border); gap:10px; flex-wrap:wrap;">
                <h2
                    style="font-size:14px; font-weight:700; color:var(--c-fg); margin:0; display:flex; align-items:center; gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--c-primary)" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect>
                        <line x1="16" x2="16" y1="2" y2="6"></line>
                        <line x1="8" x2="8" y1="2" y2="6"></line>
                        <line x1="3" x2="21" y1="10" y2="10"></line>
                    </svg>
                    Riwayat Kegiatan
                </h2>
                @if($canSubmit)
                    <button class="mk-btn mk-btn--primary" data-bs-toggle="modal" data-bs-target="#addRiwayatModal">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19"></line>
                            <line x1="5" y1="12" x2="19" y2="12"></line>
                        </svg>
                        Ajukan Riwayat Kegiatan
                    </button>
                @endif
            </div>

            @if($riwayatData->count() > 0)
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; min-width:600px;">
                        <thead>
                            <tr style="border-bottom:1px solid var(--c-border); background:#FAFAFA;">
                                <th
                                    style="padding:11px 12px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:48px;">
                                    No</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; min-width:200px;">
                                    Nama Kegiatan</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Peran</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Tanggal</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Status</th>
                                <th
                                    style="padding:11px 16px; text-align:center; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:72px;">
                                    Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($riwayatData as $i => $rw)
                                @php
                                    // Payload modal Tinjau — modal yang sama dengan halaman admin,
                                    // hanya tanpa panel keputusan dan tanpa identitas mahasiswa
                                    // (di sini semua barisnya memang milik yang sedang login).
                                    $rwDiputus = $rw->verification_status !== 'pending';
                                    $tinjauRiwayatPayload = [
                                        'judul' => 'Detail Pengajuan Kegiatan',
                                        'pending' => !$rwDiputus,
                                        'readonly' => $rwDiputus
                                            ? 'Pengajuan ini sudah diverifikasi admin.'
                                            : 'Pengajuan ini masih menunggu verifikasi admin.',
                                        'sections' => [
                                            [
                                                'judul' => 'Data yang Anda ajukan',
                                                'items' => array_values(array_filter([
                                                    ['Kegiatan', $rw->nama_kegiatan_manual ?? 'Kegiatan tidak diketahui'],
                                                    ['Peran', $rw->peran_manual ?? ucfirst($rw->peran ?? '')],
                                                    ['Tanggal', $rw->tanggal_kegiatan?->translatedFormat('d M Y')],
                                                    ['Diajukan', $rw->created_at?->translatedFormat('d M Y, H:i')],
                                                    // Badge memakai kelas yang sama dengan kolom Status di tabel,
                                                    // jadi statusnya terbaca sama di daftar maupun di modal.
                                                    [
                                                        'Status',
                                                        $rwDiputus
                                                        ? ($rw->verification_status === 'approved' ? 'Disetujui' : 'Ditolak')
                                                        : 'Menunggu Review',
                                                        'status-verif ' . $rw->verification_status
                                                    ],
                                                    $rwDiputus && $rw->verified_at ? ['Diverifikasi', $rw->verified_at->translatedFormat('d M Y, H:i')] : null,
                                                    $rwDiputus && $rw->verification_note ? ['Catatan', $rw->verification_note] : null,
                                                ])),
                                            ]
                                        ],
                                        'bukti' => ($rw->buktiFiles ?? collect())->map(fn($b) => [
                                            'url' => $b->url_akses,
                                            'nama' => $b->nama_file,
                                            'is_image' => $b->isImage(),
                                        ])->values()->all(),
                                        // Selama masih menunggu, pengajuan boleh ditarik lalu
                                        // diajukan ulang — sebelumnya salah ketik hanya bisa
                                        // dibetulkan setelah admin menolaknya lebih dulu.
                                        'aksi' => (!$rwDiputus && $canSubmit) ? [
                                            'label' => 'Tarik Pengajuan',
                                            'gaya' => 'tolak',
                                            'panggil' => 'openTarikConfirm',
                                            'args' => ['tarikRiwayatForm' . $rw->id, $rw->nama_kegiatan_manual ?? 'kegiatan ini'],
                                        ] : null,
                                    ];
                                @endphp
                                <tr style="border-bottom:1px solid #F3F4F6; transition:background .12s;"
                                    onmouseover="this.style.background='#FAFAFA'" onmouseout="this.style.background='transparent'">
                                    <td style="padding:14px 12px; font-size:13px; color:var(--c-fg-muted); width:48px;">
                                        {{ ($riwayatData->currentPage() - 1) * $riwayatData->perPage() + $i + 1 }}
                                    </td>
                                    <td style="padding:14px 16px; min-width:200px;">
                                        <p
                                            style="font-size:13px; font-weight:600; color:var(--c-fg); margin:0; overflow-wrap:break-word; line-height:1.5; max-width:260px;">
                                            {{ $rw->nama_kegiatan_manual ?? 'Kegiatan tidak diketahui' }}</p>
                                    </td>
                                    <td style="padding:14px 16px; font-size:13px; color:var(--c-fg-sec);">
                                        {{ $rw->peran_manual ?? ucfirst($rw->peran ?? '') }}</td>
                                    <td style="padding:14px 16px; white-space:nowrap;">
                                        @if($rw->tanggal_kegiatan)
                                            <span
                                                style="font-size:12px; font-weight:500; color:var(--c-fg-sec);">{{ $rw->tanggal_kegiatan->translatedFormat('d M Y') }}</span>
                                        @else
                                            <span style="font-size:12px; color:var(--c-fg-muted);">-</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px;">
                                        {{-- Badge saja — catatan verifikasi dibaca utuh di modal Tinjau,
                                        bukan sebagai potongan kalimat di dalam sel ini. --}}
                                        <span class="status-verif {{ $rw->verification_status }}">
                                            @if($rw->verification_status === 'pending') Menunggu Review
                                            @elseif($rw->verification_status === 'approved') Disetujui
                                            @else Ditolak
                                            @endif
                                        </span>
                                    </td>
                                    <td style="padding:14px 16px; text-align:center;">
                                        @if(!$rwDiputus && $canSubmit)
                                            {{-- Satu form per baris, disembunyikan: tombolnya tinggal di
                                            dalam modal Tinjau supaya baru bisa diambil setelah isinya
                                            terbaca — pola yang sama dengan pembatalan klaim reward.
                                            Diletakkan di dalam sel karena <form> yang menganggur di
                                            antara baris tabel akan dilempar keluar tabel oleh parser
                                            HTML, terpisah dari input CSRF-nya. --}}
                                            <form method="POST" id="tarikRiwayatForm{{ $rw->id }}" style="display:none;"
                                                action="{{ route('manajemenmahasiswa.verifikasi.riwayat.destroy', $rw->id) }}">
                                                @csrf @method('DELETE')
                                            </form>
                                        @endif
                                        {{-- Satu pintu masuk seperti halaman admin: bukti, tanggal, dan
                                        catatan verifikasi semuanya dibuka dari sini. --}}
                                        @include('manajemenmahasiswa::verifikasi.partials.aksi-menu', ['items' => [
                                            ['label' => 'Tinjau', 'fn' => 'openTinjau', 'payload' => $tinjauRiwayatPayload],
                                        ]])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @include('manajemenmahasiswa::partials.table-footer', ['paginator' => $riwayatData])
            @else
                <div class="empty-state">
                    <div class="empty-icon"><svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="color:var(--c-border);"
                            stroke="currentColor" stroke-width="1.5">
                            <path d="M21 8V21H3V8"></path>
                            <path d="M23 3H1v5h22V3z"></path>
                            <path d="M10 12h4"></path>
                        </svg></div>
                    <p
                        style="font-size:12px; font-weight:600; color:var(--c-fg-muted); text-transform:uppercase; letter-spacing:0.06em; margin:0;">
                        Belum ada riwayat kegiatan</p>
                    <p style="font-size:11px; color:var(--c-fg-placeholder); margin:4px 0 0 0;">Riwayat kegiatan yang Anda
                        ajukan akan muncul di sini</p>
                </div>
            @endif
        </div>
    @endif

    @if($tab === 'prestasi')
        <!-- Prestasi Lomba - Global Style Table Card -->
        <div
            style="background:#fff; border:1px solid var(--c-border); border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.04); display:flex; flex-direction:column; margin-bottom:18px;">
            <!-- Table Toolbar -->
            <div
                style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--c-border); gap:10px; flex-wrap:wrap;">
                <h2
                    style="font-size:14px; font-weight:700; color:var(--c-fg); margin:0; display:flex; align-items:center; gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--c-primary)" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="7"></circle>
                        <polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline>
                    </svg>
                    Prestasi Lomba
                </h2>
                @if($canSubmit)
                    <button class="mk-btn mk-btn--primary" data-bs-toggle="modal" data-bs-target="#addPrestasiModal">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                            stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="5" x2="12" y2="19" />
                            <line x1="5" y1="12" x2="19" y2="12" />
                        </svg>
                        Ajukan Prestasi
                    </button>
                @endif
            </div>

            @if($prestasiData->count() > 0)
                <div style="overflow-x:auto;">
                    <table style="width:100%; border-collapse:collapse; min-width:680px;">
                        <thead>
                            <tr style="border-bottom:1px solid var(--c-border); background:#FAFAFA;">
                                <th
                                    style="padding:11px 12px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:48px;">
                                    No</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; min-width:180px;">
                                    Nama Prestasi</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Tingkat</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Tanggal</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Status Verifikasi</th>
                                <th
                                    style="padding:11px 16px; text-align:center; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:72px;">
                                    Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($prestasiData as $i => $p)
                                @php
                                    $pDiputus = $p->verification_status !== 'pending';
                                    $pDisetujui = $p->verification_status === 'approved';
                                    $pBukti = ($p->buktiFiles ?? collect())->map(fn($b) => [
                                        'url' => $b->url_akses,
                                        'nama' => $b->nama_file,
                                        'is_image' => $b->isImage(),
                                    ])->values()->all();

                                    $blokPengajuan = [
                                        'judul' => 'Data yang Anda ajukan',
                                        'items' => array_values(array_filter([
                                            ['Prestasi', $p->nama_prestasi],
                                            ['Tingkat', ucfirst($p->tingkat)],
                                            ['Tgl Raih', $p->tanggal?->translatedFormat('d M Y')],
                                            ['Diajukan', $p->created_at?->translatedFormat('d M Y, H:i')],
                                            // Badge memakai kelas yang sama dengan kolom Status di tabel,
                                            // jadi statusnya terbaca sama di daftar maupun di modal.
                                            [
                                                'Status',
                                                $pDiputus
                                                ? ($pDisetujui ? 'Disetujui' : 'Ditolak')
                                                : 'Menunggu Review',
                                                'status-verif ' . $p->verification_status
                                            ],
                                            $pDiputus && $p->verified_at ? ['Diverifikasi', $p->verified_at->translatedFormat('d M Y, H:i')] : null,
                                            $pDiputus && $p->verification_note ? ['Catatan', $p->verification_note] : null,
                                            // Reward sekarang dikelola di subbab Klaim Prestasi — modal
                                            // Tinjau di sini cukup mengarahkan, tanpa menduplikasi datanya.
                                            $pDisetujui ? ['Reward', 'Lihat & ajukan di subbab Klaim Prestasi'] : null,
                                        ])),
                                    ];

                                    // Payload modal Tinjau — modal yang sama dengan halaman admin,
                                    // hanya tanpa panel keputusan dan tanpa identitas mahasiswa
                                    // (di sini semua barisnya memang milik yang sedang login).
                                    $tinjauPrestasiPayload = [
                                        'judul' => 'Detail Pengajuan Prestasi',
                                        'pending' => !$pDiputus,
                                        'readonly' => $pDiputus
                                            ? 'Pengajuan ini sudah diverifikasi admin.'
                                            : 'Pengajuan ini masih menunggu verifikasi admin.',
                                        'sections' => [$blokPengajuan],
                                        'bukti' => $pBukti,
                                        'aksi' => (!$pDiputus && $canSubmit) ? [
                                            'label' => 'Tarik Pengajuan',
                                            'gaya' => 'tolak',
                                            'panggil' => 'openTarikConfirm',
                                            'args' => ['tarikPrestasiForm' . $p->id, $p->nama_prestasi],
                                        ] : null,
                                    ];
                                @endphp
                                <tr style="border-bottom:1px solid #F3F4F6; transition:background .12s;"
                                    onmouseover="this.style.background='#FAFAFA'" onmouseout="this.style.background='transparent'">
                                    <td style="padding:14px 12px; font-size:13px; color:var(--c-fg-muted); width:48px;">
                                        {{ ($prestasiData->currentPage() - 1) * $prestasiData->perPage() + $i + 1 }}
                                    </td>
                                    <td style="padding:14px 16px; min-width:180px;">
                                        <p
                                            style="font-size:13px; font-weight:600; color:var(--c-fg); margin:0; overflow-wrap:break-word; line-height:1.5; max-width:220px;">
                                            {{ $p->nama_prestasi }}</p>
                                    </td>
                                    <td style="padding:14px 16px;"><span
                                            class="tingkat-badge {{ $p->tingkat }}">{{ ucfirst($p->tingkat) }}</span></td>
                                    <td style="padding:14px 16px; white-space:nowrap;">
                                        @if($p->tanggal)
                                            <span
                                                style="font-size:12px; font-weight:500; color:var(--c-fg-sec);">{{ \Carbon\Carbon::parse($p->tanggal)->translatedFormat('d M Y') }}</span>
                                        @else
                                            <span style="font-size:12px; color:var(--c-fg-muted);">-</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px;">
                                        {{-- Badge saja — catatan verifikasi dibaca utuh di modal Tinjau,
                                        bukan sebagai potongan kalimat di dalam sel ini. --}}
                                        <span class="status-verif {{ $p->verification_status }}">
                                            @if($p->verification_status === 'pending') Menunggu Review
                                            @elseif($p->verification_status === 'approved') Disetujui
                                            @else Ditolak
                                            @endif
                                        </span>
                                    </td>
                                    <td style="padding:14px 16px; text-align:center;">
                                        @if(!$pDiputus && $canSubmit)
                                            {{-- Lihat catatan pada form tarik di tabel Riwayat Kegiatan --}}
                                            <form method="POST" id="tarikPrestasiForm{{ $p->id }}" style="display:none;"
                                                action="{{ route('manajemenmahasiswa.verifikasi.prestasi.destroy', $p->id) }}">
                                                @csrf @method('DELETE')
                                            </form>
                                        @endif
                                        @include('manajemenmahasiswa::verifikasi.partials.aksi-menu', ['items' => [
                                            ['label' => 'Tinjau', 'fn' => 'openTinjau', 'payload' => $tinjauPrestasiPayload],
                                        ]])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @include('manajemenmahasiswa::partials.table-footer', ['paginator' => $prestasiData])
            @else
                <div class="empty-state">
                    <div class="empty-icon"><svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="color:var(--c-border);"
                            stroke="currentColor" stroke-width="1.5">
                            <circle cx="12" cy="8" r="7"></circle>
                            <polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline>
                        </svg></div>
                    <p
                        style="font-size:12px; font-weight:600; color:var(--c-fg-muted); text-transform:uppercase; letter-spacing:0.06em; margin:0;">
                        Belum ada prestasi lomba</p>
                    <p style="font-size:11px; color:var(--c-fg-placeholder); margin:4px 0 0 0;">Prestasi lomba yang Anda ajukan
                        akan muncul di sini</p>
                </div>
            @endif
        </div>
    @endif

    @if($tab === 'klaim' && count($grupPenuh))
        {{-- Callout kuota penuh — padanan "Limit Reached" di Title Bidding Capstone:
             muncul hanya saat jatah habis, dan selalu memberi jalan keluar. --}}
        <div class="kuota-callout" role="status">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                stroke-linecap="round" stroke-linejoin="round">
                <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3" />
                <path d="M12 9v4" />
                <path d="M12 17h.01" />
            </svg>
            <div>
                @if($kuotaSemuaPenuh)
                    <p class="kuota-callout-judul">Kuota reward habis</p>
                    <p class="kuota-callout-isi">
                        Semua jatah reward Anda sudah terpakai, jadi belum ada prestasi yang bisa diajukan.
                        @if($adaMenunggu)
                            Bila ingin memakai jatahnya untuk prestasi lain, batalkan pengajuan yang masih menunggu
                            lewat tombol Tinjau pada barisnya.
                        @else
                            Buka Aturan &amp; rincian untuk melihat prestasi mana yang memakainya.
                        @endif
                    </p>
                @else
                    <p class="kuota-callout-judul">Kuota {{ implode(' & ', $grupPenuh) }} habis</p>
                    <p class="kuota-callout-isi">
                        Prestasi lain tetap bisa diajukan. Buka Aturan &amp; rincian untuk melihat prestasi
                        mana yang memakai jatah ini.
                    </p>
                @endif
            </div>
        </div>
    @endif

    @if($tab === 'klaim')
        <!-- Klaim Prestasi - Global Style Table Card -->
        <div
            style="background:#fff; border:1px solid var(--c-border); border-radius:14px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,.04); display:flex; flex-direction:column; margin-bottom:18px;">
            <!-- Table Toolbar -->
            <div
                style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--c-border); gap:10px; flex-wrap:wrap;">
                <h2
                    style="font-size:14px; font-weight:700; color:var(--c-fg); margin:0; display:flex; align-items:center; gap:8px;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--c-primary)" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h6" />
                        <path d="M9 12l2 2 4-4" />
                        <path d="M16 5h6M19 2v6" />
                    </svg>
                    Klaim Prestasi
                </h2>

                {{-- Ringkasan kuota di kanan toolbar, sejajar judul tabel — mengisi
                     ruang kosong di sebelah judul, bukan strip tambahan di atas
                     tabel. Dua pil sejajar: "Kuota reward: tanpa batas" dan
                     "Kuota [kelompok terbatas]: sisa X dari N". Penjelasan lengkapnya di
                     modal lewat tombol sekunder — bukan tooltip, yang tidak
                     muncul di HP. --}}
                <div class="kuota-toolbar">
                    <div class="kuota-ringkas">
                        @if($adaTanpaBatas)
                            <span class="kuota-pill">Kuota reward: tanpa batas</span>
                        @else
                            <span class="kuota-ringkas-label">Kuota reward:</span>
                        @endif
                        @foreach($P::KUOTA_MAKS as $grup => $maks)
                            @continue($maks === null)
                            @php
                                // Disetujui + menunggu: keduanya sama-sama mengunci slot
                                $sisa = max($maks - ($kuotaTerpakai[$grup] ?? 0), 0);
                            @endphp
                            <span class="kuota-pill {{ $sisa === 0 ? 'penuh' : ($sisa === 1 && $maks > 1 ? 'hampir' : '') }}">
                                {{ $adaTanpaBatas ? 'Kuota ' : '' }}{{ ucfirst($P::KUOTA_LABELS[$grup]) }}: {{ $sisa === 0 ? 'habis' : "sisa {$sisa} dari {$maks}" }}
                            </span>
                        @endforeach
                    </div>
                    <button type="button" class="mk-btn mk-btn--secondary mk-btn--sm" data-bs-toggle="modal"
                        data-bs-target="#rincianKuotaModal">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="8" y1="6" x2="21" y2="6" />
                            <line x1="8" y1="12" x2="21" y2="12" />
                            <line x1="8" y1="18" x2="21" y2="18" />
                            <line x1="3" y1="6" x2="3.01" y2="6" />
                            <line x1="3" y1="12" x2="3.01" y2="12" />
                            <line x1="3" y1="18" x2="3.01" y2="18" />
                        </svg>
                        Aturan &amp; rincian
                    </button>
                </div>
            </div>

            {{-- Peringatan kuota penuh ada di callout di atas kartu ini. --}}
            @if($prestasiData->count() > 0)
                <div style="overflow-x:auto;">
                    <table class="klaim-table" style="width:100%; border-collapse:collapse; min-width:1100px;">
                        <thead>
                            <tr style="border-bottom:1px solid var(--c-border); background:#FAFAFA;">
                                <th
                                    style="padding:11px 12px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:48px;">
                                    No</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; min-width:180px;">
                                    Nama Prestasi</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Tingkat</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Tanggal Raih</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    SKS Diklaim</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted);">
                                    Mata Kuliah</th>
                                <th
                                    style="padding:11px 16px; text-align:left; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap;">
                                    Status Reward</th>
                                <th
                                    style="padding:11px 16px; text-align:center; font-size:11px; font-weight:600; color:var(--c-fg-muted); white-space:nowrap; width:72px;">
                                    Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($prestasiData as $i => $p)
                                @php
                                    $P = \Modules\ManajemenMahasiswa\Models\Prestasi::class;
                                    $pBukti = ($p->buktiFiles ?? collect())->map(fn($b) => [
                                        'url' => $b->url_akses,
                                        'nama' => $b->nama_file,
                                        'is_image' => $b->isImage(),
                                    ])->values()->all();

                                    // Semua baris di sini sudah pasti approved (difilter di
                                    // controller), jadi cukup ringkasan data prestasinya saja —
                                    // status verifikasi ada di subbab Verifikasi Prestasi.
                                    $blokPengajuan = [
                                        'judul' => 'Data Prestasi',
                                        'items' => array_values(array_filter([
                                            ['Prestasi', $p->nama_prestasi],
                                            ['Tingkat', ucfirst($p->tingkat)],
                                            ['Tgl Raih', $p->tanggal?->translatedFormat('d M Y')],
                                            $p->verified_at ? ['Diverifikasi', $p->verified_at->translatedFormat('d M Y, H:i')] : null,
                                        ])),
                                    ];

                                    $mkUsulan = $p->reward_mk_diajukan ?? [];
                                    // Modal Tinjau membaca daftar teks, jadi tahun ajaran tiap MK
                                    // ikut ditempel di labelnya.
                                    $mkUsulanLabel = array_map(
                                        fn ($m) => $m['nama'] . ($m['ta_label'] ? ' — ' . $m['ta_label'] : ''),
                                        $p->reward_mk_list
                                    );
                                    // Nama kelas badge mengikuti .claim-badge di tabel, bukan nilai
                                    // statusnya — 'belum_ajukan' tidak punya padanan kelas.
                                    $rewardKelas = match ($p->reward_status) {
                                            $P::CLAIM_DIAJUKAN => 'diajukan',
                                            $P::CLAIM_DISETUJUI => 'disetujui',
                                            $P::CLAIM_DITOLAK => 'ditolak',
                                        default => 'belum',
                                    };
                                    $blokReward = [
                                        'judul' => 'Reward (SK FT 774)',
                                        'items' => array_values(array_filter([
                                            ['Status', $p->reward_status_label, 'claim-badge ' . $rewardKelas],
                                            $p->reward_penyelenggara_label ? ['Penyelenggara', $p->reward_penyelenggara_label] : null,
                                            $p->reward_capaian_label ? [
                                                'Capaian',
                                                $p->reward_capaian_label
                                                . ($p->reward_is_invention ? ' · invention/expo/fair' : '')
                                            ] : null,
                                            $p->reward_jml_mk_max ? ['Jatah', $p->reward_jml_mk_max . ' mata kuliah, maksimal ' . $p->reward_sks_max . ' SKS'] : null,
                                            $p->reward_sks_diajukan !== null ? ['SKS diklaim', $p->reward_sks_diajukan . ' SKS'] : null,
                                            count($mkUsulan) ? [($p->reward_status === $P::CLAIM_DISETUJUI ? 'Mata kuliah disetujui' : 'Mata kuliah usulan'), $mkUsulanLabel] : null,
                                            (!count($mkUsulan) && $p->reward_mk_disetujui) ? ['Mata kuliah disetujui', $p->reward_mk_disetujui] : null,
                                            $p->reward_note ? [($p->reward_status === $P::CLAIM_DITOLAK ? 'Alasan' : 'Catatan'), $p->reward_note] : null,
                                            $p->reward_status === $P::CLAIM_BELUM_AJUKAN
                                            ? ['Keterangan', 'Reward belum diajukan. Tekan "Ajukan Reward" pada kolom Aksi.']
                                            : null,
                                        ])),
                                    ];

                                    // Payload modal Tinjau — sama kerangkanya dengan modal di subbab
                                    // Verifikasi Prestasi (partial yang sama), tapi fokus ke data reward.
                                    $tinjauKlaimPayload = [
                                        'judul' => 'Detail Klaim Reward',
                                        'pending' => false,
                                        'readonly' => 'Prestasi ini sudah diverifikasi admin.',
                                        'sections' => [$blokPengajuan, $blokReward],
                                        'bukti' => $pBukti,
                                        'aksi' => $p->reward_status === $P::CLAIM_DIAJUKAN ? [
                                            'label' => 'Batalkan Pengajuan Reward',
                                            'gaya' => 'tolak',
                                            'panggil' => 'openBatalConfirm',
                                            'args' => ['batalRewardForm' . $p->id, $p->nama_prestasi],
                                        ] : null,
                                    ];

                                     // Payload modal Ajukan/Ajukan Ulang Reward — kerangkanya sama dengan
                                     // modal Tinjau (bukti di kiri, data di kanan), isinya formulir.
                                     $ajukanRewardPayload = [
                                         'id' => $p->id,
                                         'judul' => $p->reward_status === $P::CLAIM_DITOLAK
                                             ? 'Ajukan Ulang Reward Prestasi'
                                             : 'Ajukan Reward Prestasi',
                                         'sections' => [$blokPengajuan],
                                         'bukti' => $pBukti,
                                         // SK 774 poin 9 — hanya penanda, pengajuan tetap boleh
                                         'pra_sk' => $p->rewardSebelumMasaBerlaku(),
                                     ];

                                     // Langkah maju yang benar-benar bisa diambil pada baris ini.
                                     // Umur prestasi tidak menghalangi apa pun di sisi mahasiswa — klaim
                                     // yang lewat 1 tahun hanya ditandai untuk admin.
                                     $rewardBisaDiajukan = !($isAlumni ?? false)
                                         && !in_array($p->reward_status, [$P::CLAIM_DIAJUKAN, $P::CLAIM_DISETUJUI], true);
                                     $rewardLabelAksi = $p->reward_status === $P::CLAIM_DITOLAK
                                         ? 'Ajukan Ulang Reward'
                                         : 'Ajukan Reward';
                                @endphp
                                <tr style="border-bottom:1px solid #F3F4F6; transition:background .12s;"
                                    onmouseover="this.style.background='#FAFAFA'" onmouseout="this.style.background='transparent'">
                                    <td style="padding:14px 12px; font-size:13px; color:var(--c-fg-muted); width:48px;">
                                        {{ ($prestasiData->currentPage() - 1) * $prestasiData->perPage() + $i + 1 }}
                                    </td>
                                    <td style="padding:14px 16px; min-width:180px;">
                                        <p
                                            style="font-size:13px; font-weight:600; color:var(--c-fg); margin:0; overflow-wrap:break-word; line-height:1.5; max-width:220px;">
                                            {{ $p->nama_prestasi }}</p>
                                    </td>
                                    <td style="padding:14px 16px;"><span
                                            class="tingkat-badge {{ $p->tingkat }}">{{ ucfirst($p->tingkat) }}</span></td>
                                    <td style="padding:14px 16px; white-space:nowrap;">
                                        @if($p->tanggal)
                                            <span
                                                style="font-size:12px; font-weight:500; color:var(--c-fg-sec);">{{ \Carbon\Carbon::parse($p->tanggal)->translatedFormat('d M Y') }}</span>
                                        @else
                                            <span style="font-size:12px; color:var(--c-fg-muted);">-</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px; font-size:13px; white-space:nowrap;">
                                        @if($p->reward_sks_diajukan !== null)
                                            <span style="font-weight:600;">{{ $p->reward_sks_diajukan }} SKS</span>
                                            @if($p->reward_sks_max)
                                                <div style="font-size:11px; color:var(--c-fg-muted);">maks
                                                    {{ $p->reward_sks_max }}</div>
                                            @endif
                                        @else
                                            <span style="color:var(--c-border-strong);">—</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px;">
                                        @if(count($mkUsulan))
                                            {{-- Satu baris per MK dengan tahun ajarannya sendiri — maksimal 3 MK,
                                            jadi daftarnya ditampilkan utuh. --}}
                                            <div class="mk-sel">
                                                @foreach($p->reward_mk_list as $mkItem)
                                                    <div class="mk-sel-item">
                                                        <span class="mk-sel-tag">{{ $mkItem['nama'] }}</span>
                                                        <span class="mk-sel-ta">{{ $mkItem['ta_label'] ?? '—' }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @else
                                            <span style="color:var(--c-border-strong);">—</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px;">
                                        @if($p->reward_status === $P::CLAIM_DIAJUKAN)
                                            <span class="claim-badge diajukan">Menunggu Review</span>
                                            {{-- Tombol Batalkan tinggal di dalam modal Tinjau; formnya
                                            tetap di sini karena satu form milik satu baris. --}}
                                            <form method="POST" id="batalRewardForm{{ $p->id }}"
                                                action="{{ route('manajemenmahasiswa.verifikasi.prestasi.reward.batal', $p->id) }}"
                                                style="display:none;">
                                                @csrf @method('PATCH')
                                            </form>
                                        @elseif($p->reward_status === $P::CLAIM_DISETUJUI)
                                            <span class="claim-badge disetujui">Reward disetujui</span>
                                        @elseif($p->reward_status === $P::CLAIM_DITOLAK)
                                            <span class="claim-badge ditolak">Reward ditolak</span>
                                        @else
                                            <span class="claim-badge belum">Belum diajukan</span>
                                        @endif
                                    </td>
                                    <td style="padding:14px 16px; text-align:center;">
                                        @php
                                            // Langkah maju (Ajukan Reward) di atas, Tinjau di bawah.
                                            // Kedua kelompok kuota habis: kategori apa pun yang dipilih
                                            // pasti tertahan, jadi butirnya dimatikan supaya mahasiswa
                                            // tidak mengisi formulir lalu menunggu penolakan.
                                            $itemAksiKlaim = [];
                                            if ($rewardBisaDiajukan) {
                                                $itemAksiKlaim[] = $kuotaSemuaPenuh
                                                    ? [
                                                        'label'    => 'Kuota reward habis',
                                                        'icon'     => 'gift',
                                                        'disabled' => true,
                                                        'title'    => 'Semua kuota reward Anda sudah habis. Buka "Aturan & rincian" di kanan atas tabel untuk melihat prestasi mana yang memakainya.',
                                                    ]
                                                    : [
                                                        'label'   => $rewardLabelAksi,
                                                        'icon'    => 'gift',
                                                        'fn'      => 'openAjukanReward',
                                                        'payload' => $ajukanRewardPayload,
                                                    ];
                                            }
                                            $itemAksiKlaim[] = ['label' => 'Tinjau', 'fn' => 'openTinjau', 'payload' => $tinjauKlaimPayload];
                                        @endphp
                                        @include('manajemenmahasiswa::verifikasi.partials.aksi-menu', ['items' => $itemAksiKlaim])
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @include('manajemenmahasiswa::partials.table-footer', ['paginator' => $prestasiData])
            @else
                <div class="empty-state">
                    <div class="empty-icon"><svg width="40" height="40" fill="none" viewBox="0 0 24 24" style="color:var(--c-border);"
                            stroke="currentColor" stroke-width="1.5">
                            <path d="M20 12v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h6" />
                            <path d="M9 12l2 2 4-4" />
                            <path d="M16 5h6M19 2v6" />
                        </svg></div>
                    <p
                        style="font-size:12px; font-weight:600; color:var(--c-fg-muted); text-transform:uppercase; letter-spacing:0.06em; margin:0;">
                        Belum ada prestasi yang bisa diklaim</p>
                    <p style="font-size:11px; color:var(--c-fg-placeholder); margin:4px 0 0 0;">Prestasi yang sudah disetujui
                        admin akan muncul di sini untuk diajukan rewardnya</p>
                </div>
            @endif
        </div>
    @endif

    {{-- Modal Tinjau — kerangka & perilakunya sama persis dengan halaman admin
    (partial yang sama), hanya tanpa panel keputusan: mahasiswa membaca, tidak
    memutus. Sejak kolom Bukti dihapus dari tabel, berkas bukti dilihat di sini. --}}
    @include('manajemenmahasiswa::verifikasi.partials.tinjau-modal', ['tinjauAksi' => false])

    {{-- Modal Aturan & Rincian Kuota Reward — dibuka dari ringkasan kuota di
    toolbar tabel. Ditaruh di modal, bukan dibentang inline, karena rincian yang
    dibuka inline akan mendorong tabel keluar layar, padahal rinciannya dibaca
    justru untuk dibandingkan dengan tabel. Selalu tersedia, juga sebelum ada
    klaim: aturannya justru paling dibutuhkan sebelum mengajukan. --}}
    @if($tab === 'klaim')
        <div class="modal fade" id="rincianKuotaModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <x-manajemenmahasiswa::ui.modal-header subtitle="Ketentuan klaim reward prestasi mahasiswa">
                        <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="8" y1="6" x2="21" y2="6" /><line x1="8" y1="12" x2="21" y2="12" /><line x1="8" y1="18" x2="21" y2="18" /><line x1="3" y1="6" x2="3.01" y2="6" /><line x1="3" y1="12" x2="3.01" y2="12" /><line x1="3" y1="18" x2="3.01" y2="18" /></svg></x-slot:icon>
                        Aturan &amp; Rincian Kuota Reward
                    </x-manajemenmahasiswa::ui.modal-header>
                    <div class="modal-body">
                        <p style="font-size:11px; color:var(--c-fg-muted); margin:0 0 16px;">
                            Dasar aturan: {{ $P::SK_BERLAKU }}, dengan batas kuota dari kebijakan departemen.
                        </p>

                        @php
                            $maksInvention = $P::KUOTA_MAKS[$P::KUOTA_INVENTION];
                        @endphp
                        <div class="kuota-grup">
                            <p class="tp-pane-heading" style="margin-bottom:7px;">Aturan</p>
                            <div class="tinjau-info">
                                <ul class="kuota-aturan">
                                    <li>
                                        Aturan ini mengacu pada Surat Keputusan (SK) Nomor 774 tentang pemberian reward
                                        prestasi mahasiswa.
                                    </li>
                                    <li>
                                        Peningkatan nilai mata kuliah dapat dilakukan pada prestasi yang memenuhi syarat
                                        dengan kuota tidak terbatas tiap mahasiswa, kecuali untuk prestasi dengan kategori
                                        invention/expo/fair.
                                    </li>
                                    <li>
                                        Khusus kegiatan dengan kategori <b>invention/expo/fair</b>, mahasiswa berhak
                                        mengklaim
                                        @if($maksInvention === null)
                                            tanpa batas jumlah selama kuliah.
                                        @else
                                            maksimal {{ $maksInvention }} kali selama kuliah.
                                        @endif
                                    </li>
                                    <li>Setiap mata kuliah hanya bisa dinaikkan nilainya satu tingkat lebih tinggi, dan harus bernilai minimal C.</li>
                                    <li>Mata kuliah yang sudah mendapatkan reward tidak bisa dipilih lagi.</li>
                                    <li>Hanya mata kuliah yang sudah pernah diambil yang bisa diajukan kenaikan nilainya.</li>
                                    <li>Khusus kuota invention/expo/fair, pengajuan yang masih dalam tahap menunggu review tetap memakai jatah kuota tersebut selama belum diproses.</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="mk-btn mk-btn--secondary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Modal Ajukan Riwayat -->
    <div class="modal fade" id="addRiwayatModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('manajemenmahasiswa.verifikasi.riwayat.store') }}"
                    enctype="multipart/form-data">
                    @csrf
                    <x-manajemenmahasiswa::ui.modal-header subtitle="Catat kegiatan di luar sistem untuk diverifikasi admin">
                        <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect><line x1="16" x2="16" y1="2" y2="6"></line><line x1="8" x2="8" y1="2" y2="6"></line><line x1="3" x2="21" y1="10" y2="10"></line></svg></x-slot:icon>
                        Ajukan Riwayat Kegiatan
                    </x-manajemenmahasiswa::ui.modal-header>
                    <div class="modal-body">
                        @if($bukaModal === 'addRiwayatModal')
                            <x-manajemenmahasiswa::ui.flash type="error" :messages="$errors->all()" class="mb-3" />
                        @endif
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label-custom mb-0">Nama Kegiatan<span class="required">*</span></label>
                                <span class="text-muted" style="font-size: 11px;" id="charCount_nama_kegiatan_manual">0
                                    / {{ $maksNama }} huruf</span>
                            </div>
                            <input type="text" name="nama_kegiatan_manual" class="form-control form-control-custom"
                                required maxlength="{{ $maksNama }}" value="{{ old('nama_kegiatan_manual') }}"
                                placeholder="Contoh: Lomba Debat Nasional 2026"
                                oninput="document.getElementById('charCount_nama_kegiatan_manual').innerText = this.value.length + ' / {{ $maksNama }} huruf'">
                            <small class="text-muted" style="font-size: 11px;">Ketik nama kegiatan yang pernah Anda
                                ikuti</small>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label-custom mb-0">Peran <span class="required">*</span></label>
                                <span class="text-muted" style="font-size: 11px;" id="charCount_peran_manual">0 / {{ $maksPeran }}
                                    huruf</span>
                            </div>
                            <input type="text" name="peran_manual" class="form-control form-control-custom" required
                                maxlength="{{ $maksPeran }}" value="{{ old('peran_manual') }}"
                                placeholder="Contoh: Peserta, Delegasi, Koordinator"
                                oninput="document.getElementById('charCount_peran_manual').innerText = this.value.length + ' / {{ $maksPeran }} huruf'">
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom">Tanggal Kegiatan <span class="required">*</span></label>
                            {{-- max hari ini: kegiatan yang belum terjadi belum punya bukti,
                            dan tahunnya ikut terbawa ke statistik. Divalidasi ulang di server. --}}
                            <input type="date" name="tanggal_kegiatan" class="form-control form-control-custom"
                                required max="{{ date('Y-m-d') }}" value="{{ old('tanggal_kegiatan') }}">
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                    style="vertical-align: -2px; color: var(--c-error);">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                </svg>
                                Bukti Kegiatan <span class="required">*</span>
                            </label>
                            <input type="file" name="bukti_docs[]" id="riwayatDocs"
                                class="form-control form-control-custom" required accept="application/pdf,.pdf"
                                style="padding: 8px 14px;">
                            <div id="riwayatDocsError" role="alert"
                                style="display: none; font-size: 11px; font-weight: 600; color: var(--c-error, #DF1C41); margin-top: 4px;"></div>
                            <small class="text-muted" style="font-size: 11px;">Gabungkan semua bukti (sertifikat, surat
                                tugas, foto, dsb.) dalam <b>1 file PDF</b>. Maks 5MB.</small>
                            <div class="doc-preview-list" id="riwayatDocsPreview"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="mk-btn mk-btn--secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="mk-btn mk-btn--primary" data-submit-once>Ajukan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Ajukan Prestasi -->
    <div class="modal fade" id="addPrestasiModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('manajemenmahasiswa.verifikasi.prestasi.store') }}"
                    enctype="multipart/form-data">
                    @csrf
                    <x-manajemenmahasiswa::ui.modal-header subtitle="Kirim prestasi lomba untuk diverifikasi admin">
                        <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg></x-slot:icon>
                        Ajukan Prestasi Lomba
                    </x-manajemenmahasiswa::ui.modal-header>
                    <div class="modal-body">
                        @if($bukaModal === 'addPrestasiModal')
                            <x-manajemenmahasiswa::ui.flash type="error" :messages="$errors->all()" class="mb-3" />
                        @endif
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <label class="form-label-custom mb-0">Nama Prestasi<span class="required">*</span></label>
                                <span class="text-muted" style="font-size: 11px;" id="charCount_nama_prestasi">0 / {{ $maksNama }}
                                    huruf</span>
                            </div>
                            <input type="text" name="nama_prestasi" class="form-control form-control-custom" required
                                maxlength="{{ $maksNama }}" value="{{ old('nama_prestasi') }}"
                                placeholder="Contoh: Juara 1 Hackathon IT Del 2026"
                                oninput="document.getElementById('charCount_nama_prestasi').innerText = this.value.length + ' / {{ $maksNama }} huruf'">
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom">Tingkat <span class="required">*</span></label>
                            <x-manajemenmahasiswa::ui.select name="tingkat" size="lg" required>
                                <option value="">Pilih tingkat...</option>
                                @foreach($P::TINGKAT_LIST as $tk)
                                    <option value="{{ $tk }}" {{ old('tingkat') === $tk ? 'selected' : '' }}>{{ ucfirst($tk) }}</option>
                                @endforeach
                            </x-manajemenmahasiswa::ui.select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label-custom">Tanggal <span class="required">*</span></label>
                            {{-- Lihat catatan max pada tanggal kegiatan --}}
                            <input type="date" name="tanggal" class="form-control form-control-custom" required
                                max="{{ date('Y-m-d') }}" value="{{ old('tanggal', date('Y-m-d')) }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label-custom">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                    style="vertical-align: -2px; color: var(--c-error);">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                </svg>
                                Bukti Kegiatan <span class="required">*</span>
                            </label>
                            <input type="file" name="bukti_docs[]" id="prestasiDocs"
                                class="form-control form-control-custom" required accept="application/pdf,.pdf"
                                style="padding: 8px 14px;">
                            <div id="prestasiDocsError" role="alert"
                                style="display: none; font-size: 11px; font-weight: 600; color: var(--c-error, #DF1C41); margin-top: 4px;"></div>
                            <small class="text-muted" style="font-size: 11px;">Gabungkan semua bukti (sertifikat, surat
                                tugas/lomba, foto, dsb.) dalam <b>1 file PDF</b>. Maks 5MB.</small>
                            <div class="doc-preview-list" id="prestasiDocsPreview"></div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="mk-btn mk-btn--secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="mk-btn mk-btn--primary" data-submit-once>Ajukan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Ajukan Reward Prestasi (SK FT 774) -->
    {{-- Memakai kerangka yang sama dengan modal Tinjau: bukti di kiri, data di kanan.
    Bedanya kolom kanan berisi formulir, bukan hasil keputusan — jadi mahasiswa
    bisa membaca sertifikatnya sendiri sambil memilih kategori & capaian. --}}
    <div class="modal fade tinjau-modal" id="ajukanRewardModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content" style="overflow: hidden;">
                <form method="POST" id="ajukanRewardForm">
                    @csrf @method('PATCH')
                    <x-manajemenmahasiswa::ui.modal-header subtitle="Pilih kategori, capaian, dan mata kuliah yang diajukan">
                        <x-slot:icon><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg></x-slot:icon>
                        <span id="arJudul">Ajukan Reward Prestasi</span>
                    </x-manajemenmahasiswa::ui.modal-header>
                    <div class="modal-body" style="padding: 0;">
                        <div class="tp-grid">
                            @include('manajemenmahasiswa::verifikasi.partials.tinjau-bukti-pane')

                            <div class="tp-pane-data">
                                {{-- Blok data prestasi disusun oleh tpRenderSections — daftar yang
                                sama persis dengan yang tampil di modal Tinjau. --}}
                                <div id="arFields"></div>

                                {{-- #arFields berisi .tp-section sendiri, jadi aturan sibling
                                .tp-section + .tp-section tidak mengenai blok ini; jaraknya diberi manual. --}}
                                <div class="tp-section" style="margin-top:28px;">
                                    <p class="tp-pane-heading">Formulir reward</p>
                                    {{-- SK 774 poin 9 — penanda saja, pengajuan tetap bisa dikirim --}}
                                    <div id="arPraSk" class="sk-lawas" style="display:none; margin:0 0 12px;">
                                        Prestasi ini bertanggal sebelum SK 774 berlaku (1 Januari 2025). Menurut poin 9,
                                        prestasi tersebut masih diatur SE 176/2020, jadi departemen dapat menolaknya.
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-custom">Kategori Penyelenggara <span class="required">*</span></label>
                                        <x-manajemenmahasiswa::ui.select name="reward_penyelenggara" id="arPenyelenggara"
                                            size="lg" required>
                                            <option value="">Pilih kategori...</option>
                                            @foreach(\Modules\ManajemenMahasiswa\Models\Prestasi::PENYELENGGARA_LABELS as $val => $lbl)
                                                <option value="{{ $val }}">{{ $lbl }}</option>
                                            @endforeach
                                        </x-manajemenmahasiswa::ui.select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label-custom">Capaian / Peringkat <span class="required">*</span></label>
                                        <x-manajemenmahasiswa::ui.select name="reward_capaian" id="arCapaian"
                                            size="lg" required disabled>
                                            <option value="">Pilih penyelenggara dulu...</option>
                                        </x-manajemenmahasiswa::ui.select>
                                    </div>
                                    <div class="mb-3" id="arInventionWrap" style="display:none;">
                                        <label
                                            style="font-size:13px; color:var(--c-fg-sec); display:flex; align-items:flex-start; gap:8px; cursor:pointer;">
                                            <input type="checkbox" name="reward_is_invention" id="arInvention" value="1"
                                                style="margin-top:3px;">
                                            @php $maksInv = $P::KUOTA_MAKS[$P::KUOTA_INVENTION]; @endphp
                                            <span>Kegiatan bertema <b>invention / innovation / innovative / exhibition /
                                                    convention / expo / inventor / fair</b> dsb. (SK 774 poin 2.e–2.f). Jika
                                                dicentang, hanya juara/medali yang mendapat jatah (maks 2 SKS{{ $maksInv !== null ? ", kuota khusus maks. {$maksInv}× selama kuliah" : '' }});
                                                finalis tidak mendapat reward.</span>
                                        </label>
                                    </div>
                                    {{-- Rambu kuota tampil begitu kelompoknya ketahuan (kategori,
                                    plus centang invention) — sebelum itu sistem memang belum
                                    tahu klaim ini masuk kelompok yang mana. --}}
                                    <div id="arKuotaWarn" style="display:none; margin-bottom:10px;"></div>

                                    <div class="jatah-preview" id="arJatahPreview" style="display:none;"></div>

                                    <div class="mb-3 mt-3" id="arMkWrap" style="display:none;">
                                        {{-- Judul dibuat pendek seperti label isian lain; batas jumlahnya
                                        sudah tampil di kotak jatah di atas dan penghitung di bawah. --}}
                                        <label class="form-label-custom">Mata Kuliah <span class="required">*</span></label>
                                        <x-manajemenmahasiswa::ui.select id="arMkSelect" size="lg">
                                            <option value="">Pilih mata kuliah...</option>
                                            @foreach(\Modules\ManajemenMahasiswa\Models\Prestasi::MATA_KULIAH as $smt => $mks)
                                                <optgroup label="{{ $smt }}">
                                                    @foreach($mks as $namaMk => $sksMk)
                                                        <option value="{{ $namaMk }}">{{ $namaMk }} ({{ $sksMk }} SKS)
                                                        </option>
                                                    @endforeach
                                                </optgroup>
                                            @endforeach
                                        </x-manajemenmahasiswa::ui.select>
                                        {{-- Tahun ajaran diisi per mata kuliah: begitu sebuah MK dipilih, barisnya
                                        muncul dengan kolom tahun ajaran di sebelah kanannya, karena tiap MK
                                        bisa diambil di semester yang berbeda. Jatah maksimal 3 MK, jadi
                                        disediakan 3 baris tetap yang dinyalakan satu per satu oleh JS.
                                        Daftar tahun ajaran dihitung dari tanggal hari ini, jadi bertambah
                                        sendiri tiap semester berganti. --}}
                                        <div id="arMkChosen" class="mk-chosen">
                                            @for($slot = 0; $slot < 3; $slot++)
                                                <div class="mk-row" data-slot="{{ $slot }}" style="display:none;">
                                                    <span class="mk-chip">
                                                        <span class="mk-teks">
                                                            <span class="mk-nama"></span>
                                                            <span class="mk-sks"></span>
                                                        </span>
                                                        <button type="button" class="mk-remove" aria-label="Hapus mata kuliah">&times;</button>
                                                    </span>
                                                    <x-manajemenmahasiswa::ui.select id="arMkTa{{ $slot }}" size="lg" :block="false"
                                                        class="mk-row-ta" data-slot="{{ $slot }}">
                                                        <option value="">Tahun ajaran...</option>
                                                        @foreach(\Modules\ManajemenMahasiswa\Models\Prestasi::tahunAjaranList() as $taKode => $taLabel)
                                                            <option value="{{ $taKode }}">{{ $taLabel }}</option>
                                                        @endforeach
                                                    </x-manajemenmahasiswa::ui.select>
                                                </div>
                                            @endfor
                                        </div>
                                        <div id="arMkCounter" class="mk-counter"></div>
                                        <div id="arMkHidden"></div>
                                        <ul class="mk-bantuan">
                                            <li>Pilih mata kuliah kurikulum Teknik Komputer yang nilainya ingin dinaikkan.</li>
                                            <li>Setelah dipilih, isi tahun ajaran saat mata kuliah itu diambil di kolom
                                                sebelah kanannya.</li>
                                            <li>Mata kuliah yang sudah mendapatkan reward tidak bisa dipilih lagi.</li>
                                        </ul>
                                    </div>

                                    <p class="mk-bantuan-judul">Catatan</p>
                                    <ul class="mk-bantuan">
                                        <li>Reward hanya untuk mata kuliah bernilai minimal C, dan setiap mata kuliah hanya
                                            bisa dinaikkan sekali.</li>
                                        <li>Departemen berwenang menyetujui atau menolak usulan mata kuliah ini sesuai
                                            dengan SK 774 poin 7. Harap memperhatikan alasan penolakan yang tertera sebelum
                                            mengajukan kembali.</li>
                                        <li>Aturan kuota lengkapnya ada di "Aturan &amp; rincian" di kanan atas tabel.</li>
                                    </ul>
                                </div>

                                {{-- Tombol memakai bentuk yang sama dengan panel keputusan di modal
                                Tinjau, jadi kedua modal terasa satu keluarga. --}}
                                <div class="tp-aksi">
                                    <button type="button" class="mk-btn mk-btn--secondary" data-bs-dismiss="modal">Batal</button>
                                    <button type="submit" id="arSubmitBtn" class="mk-btn mk-btn--primary" disabled
                                        data-submit-once>
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="2.5" stroke-linecap="round"
                                            stroke-linejoin="round">
                                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14" />
                                            <polyline points="22 4 12 14.01 9 11.01" />
                                        </svg>
                                        <span id="arSubmitLabel">Ajukan Reward</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @php
        $rewardJatahMap = [];
        foreach (\Modules\ManajemenMahasiswa\Models\Prestasi::CAPAIAN_BY_PENYELENGGARA as $peny => $caps) {
            foreach ($caps as $cap) {
                $rewardJatahMap[$peny][$cap] = \Modules\ManajemenMahasiswa\Models\Prestasi::hitungJatahReward($peny, $cap, false);
            }
        }
        // Jatah invention per capaian (SK 2.e–2.f): juara/medali dapat, finalis 0.
        $rewardJatahInvention = [];
        foreach (\Modules\ManajemenMahasiswa\Models\Prestasi::CAPAIAN_BY_PENYELENGGARA[\Modules\ManajemenMahasiswa\Models\Prestasi::PENYELENGGARA_LAINNYA] as $cap) {
            $rewardJatahInvention[$cap] = \Modules\ManajemenMahasiswa\Models\Prestasi::hitungJatahReward(
                \Modules\ManajemenMahasiswa\Models\Prestasi::PENYELENGGARA_LAINNYA, $cap, true
            );
        }
    @endphp

    <!-- Modal Konfirmasi Batalkan Pengajuan Reward -->
    <div class="modal fade" id="claimConfirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
            <div class="modal-content">
                <div class="modal-body" style="padding: 28px 24px 20px; text-align: center;">
                    <div id="claimConfirmIcon"
                        style="width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px;">
                    </div>
                    <h5 id="claimConfirmTitle" class="fw-bold mb-2" style="color: var(--c-fg);"></h5>
                    <p id="claimConfirmText"
                        style="color: var(--c-fg-muted); font-size: 14px; line-height: 1.5; margin-bottom: 0;"></p>
                </div>
                <div class="modal-footer" style="justify-content: center; gap: 8px;">
                    <button type="button" class="mk-btn mk-btn--secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" id="claimConfirmBtn" class="mk-btn mk-btn--primary"></button>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal "Detail Reward" dihapus: rincian rewardnya kini jadi salah satu blok
    di dalam modal Tinjau, supaya satu baris hanya punya satu tempat melihat. --}}

    <!-- Lightbox Overlay -->
    <div class="lightbox-overlay" id="lightboxOverlay" onclick="closeLightbox()">
        <span class="lightbox-close" onclick="closeLightbox()">&times;</span>
        <img id="lightboxImg" src="" alt="Preview">
    </div>
    {{-- Bootstrap tidak dimuat lagi di sini: layout sudah memuatnya di akhir body.
    Dua salinan membuat modal di halaman ini dikendalikan dua instance Bootstrap
    yang berbeda — penyebab klasik backdrop gelap yang tidak hilang & halaman
    yang tidak bisa di-scroll setelah menutup modal. Skripnya dipindah ke stack
    'scripts' supaya tetap berjalan setelah Bootstrap milik layout siap. --}}
    @push('scripts')
    <script>
        // =========================================================================
        // File Preview Manager — handles image thumbnails + doc list with remove
        // =========================================================================
        const ICON_HAPUS_BERKAS = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

        class FilePreviewManager {
            constructor(inputId, previewId, type) {
                this.input = document.getElementById(inputId);
                this.previewContainer = document.getElementById(previewId);
                this.type = type; // 'image' or 'doc'
                this.files = [];
                if (this.input) this.input.addEventListener('change', () => this.handleFiles());
            }

            handleFiles() {
                const newFiles = Array.from(this.input.files);
                // Input multiple menumpuk; input tunggal (PDF bukti) mengganti file lama.
                this.files = this.input.multiple ? [...this.files, ...newFiles] : newFiles;
                this.syncInput();
                this.render();
            }

            removeFile(index) {
                this.files.splice(index, 1);
                this.syncInput();
                this.render();
            }

            syncInput() {
                const dt = new DataTransfer();
                this.files.forEach(f => dt.items.add(f));
                this.input.files = dt.files;
            }

            render() {
                this.previewContainer.innerHTML = '';
                if (this.type === 'image') {
                    this.files.forEach((file, idx) => {
                        const reader = new FileReader();
                        reader.onload = (e) => {
                            const item = document.createElement('div');
                            item.className = 'preview-item';
                            const removeBtn = document.createElement('button');
                            removeBtn.type = 'button';
                            removeBtn.className = 'preview-remove mk-btn mk-btn--secondary mk-btn--sm mk-btn--icon';
                            removeBtn.title = 'Hapus foto';
                            removeBtn.setAttribute('aria-label', 'Hapus foto ' + file.name);
                            removeBtn.innerHTML = ICON_HAPUS_BERKAS;
                            removeBtn.onclick = () => this.removeFile(idx);

                            const img = document.createElement('img');
                            img.src = e.target.result;
                            img.title = 'Klik untuk preview';
                            img.onclick = () => openLightbox(e.target.result);

                            const nameDiv = document.createElement('div');
                            nameDiv.className = 'preview-name';
                            nameDiv.title = file.name;
                            nameDiv.textContent = file.name;

                            item.appendChild(removeBtn);
                            item.appendChild(img);
                            item.appendChild(nameDiv);
                            this.previewContainer.appendChild(item);
                        };
                        reader.readAsDataURL(file);
                    });
                } else {
                    this.files.forEach((file, idx) => {
                        const ext = file.name.split('.').pop().toLowerCase();
                        let iconClass = 'other';
                        let iconText = ext.toUpperCase();
                        if (ext === 'pdf') iconClass = 'pdf';
                        else if (['doc', 'docx'].includes(ext)) { iconClass = 'doc'; iconText = 'DOC'; }
                        else if (['xls', 'xlsx'].includes(ext)) { iconClass = 'xls'; iconText = 'XLS'; }
                        else if (['ppt', 'pptx'].includes(ext)) { iconClass = 'ppt'; iconText = 'PPT'; }

                        const item = document.createElement('div');
                        item.className = 'doc-preview-item';

                        const icon = document.createElement('div');
                        icon.className = 'doc-icon ' + iconClass;
                        icon.textContent = iconText;

                        const nameEl = document.createElement('div');
                        nameEl.className = 'doc-name';
                        nameEl.title = file.name;
                        nameEl.textContent = file.name;

                        const removeBtn = document.createElement('button');
                        removeBtn.type = 'button';
                        removeBtn.className = 'doc-remove mk-btn mk-btn--secondary mk-btn--sm mk-btn--icon';
                        removeBtn.title = 'Hapus dokumen';
                        removeBtn.setAttribute('aria-label', 'Hapus dokumen ' + file.name);
                        removeBtn.innerHTML = ICON_HAPUS_BERKAS;
                        removeBtn.onclick = () => this.removeFile(idx);

                        item.appendChild(icon);
                        item.appendChild(nameEl);
                        item.appendChild(removeBtn);
                        this.previewContainer.appendChild(item);
                    });
                }
            }
        }

        // Initialize preview managers (bukti = 1 file PDF per modal)
        window.__fpm_riwayatDocs = new FilePreviewManager('riwayatDocs', 'riwayatDocsPreview', 'doc');
        window.__fpm_prestasiDocs = new FilePreviewManager('prestasiDocs', 'prestasiDocsPreview', 'doc');

        // Reset previews when modals close
        ['addRiwayatModal', 'addPrestasiModal'].forEach(modalId => {
            const el = document.getElementById(modalId);
            if (el) el.addEventListener('hidden.bs.modal', () => {
                const prefix = modalId === 'addRiwayatModal' ? 'riwayat' : 'prestasi';
                const mgr = window[`__fpm_${prefix}Docs`];
                if (mgr) { mgr.files = []; mgr.syncInput(); mgr.render(); }
            });
        });

        // Lightbox
        function openLightbox(src) {
            document.getElementById('lightboxImg').src = src;
            document.getElementById('lightboxOverlay').classList.add('active');
            document.body.style.overflow = 'hidden';
        }
        function closeLightbox() {
            document.getElementById('lightboxOverlay').classList.remove('active');
            document.body.style.overflow = '';
        }
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeLightbox();
        });

        // =========================================================================
        // Konfirmasi Batalkan Pengajuan Reward (reuse claimConfirmModal markup)
        // =========================================================================
        (function () {
            const modalEl = document.getElementById('claimConfirmModal');
            if (!modalEl) return;

            const ccModal = new bootstrap.Modal(modalEl);
            const iconEl = document.getElementById('claimConfirmIcon');
            const titleEl = document.getElementById('claimConfirmTitle');
            const textEl = document.getElementById('claimConfirmText');
            const btnEl = document.getElementById('claimConfirmBtn');

            const ICON_WARN = '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>';

            let activeFormId = null;

            window.openBatalConfirm = function (formId, namaPrestasi) {
                activeFormId = formId;
                iconEl.style.background = 'var(--c-warning-subtle)'; iconEl.style.color = 'var(--c-warning)';
                iconEl.innerHTML = ICON_WARN;
                titleEl.textContent = 'Batalkan Pengajuan Reward';
                textEl.innerHTML = 'Batalkan pengajuan reward untuk prestasi <strong class="cc-nama"></strong>? Anda bisa mengajukan ulang nanti.';
                const namaEl = textEl.querySelector('.cc-nama');
                if (namaEl) namaEl.textContent = '"' + namaPrestasi + '"';
                btnEl.textContent = 'Ya';
                ccModal.show();
            };

            // Menarik pengajuan yang masih menunggu — datanya benar-benar dihapus
            // beserta berkasnya, jadi konfirmasinya menyebut itu apa adanya.
            window.openTarikConfirm = function (formId, nama) {
                activeFormId = formId;
                iconEl.style.background = 'var(--c-warning-subtle)'; iconEl.style.color = 'var(--c-warning)';
                iconEl.innerHTML = ICON_WARN;
                titleEl.textContent = 'Tarik Pengajuan';
                textEl.innerHTML = 'Tarik pengajuan <strong class="cc-nama"></strong> dari antrean verifikasi? Data & berkas buktinya dihapus, dan Anda perlu mengunggah ulang bila ingin mengajukannya lagi.';
                const namaEl = textEl.querySelector('.cc-nama');
                if (namaEl) namaEl.textContent = '"' + nama + '"';
                btnEl.textContent = 'Ya';
                ccModal.show();
            };

            btnEl.addEventListener('click', function () {
                if (!activeFormId) return;
                const form = document.getElementById(activeFormId);
                if (form) {
                    btnEl.disabled = true;
                    form.submit();
                }
            });

            // Reset tombol konfirmasi tiap kali modal ditutup
            modalEl.addEventListener('hidden.bs.modal', function () {
                btnEl.disabled = false;
            });
        })();

        // =========================================================================
        // Modal Ajukan Reward — opsi capaian dinamis + preview jatah (SK FT 774)
        // =========================================================================
        (function () {
            const modalEl = document.getElementById('ajukanRewardModal');
            if (!modalEl) return;

            const arModal = new bootstrap.Modal(modalEl);
            const form = document.getElementById('ajukanRewardForm');
            const judulEl = document.getElementById('arJudul');
            const fieldsEl = document.getElementById('arFields');
            const submitLabelEl = document.getElementById('arSubmitLabel');
            const penyEl = document.getElementById('arPenyelenggara');
            const capEl = document.getElementById('arCapaian');
            const invWrap = document.getElementById('arInventionWrap');
            const invEl = document.getElementById('arInvention');
            const previewEl = document.getElementById('arJatahPreview');
            const kuotaEl = document.getElementById('arKuotaWarn');
            const praSkEl = document.getElementById('arPraSk');
            const submitBtn = document.getElementById('arSubmitBtn');

            // Picker usulan mata kuliah
            const mkWrap = document.getElementById('arMkWrap');
            const mkSelect = document.getElementById('arMkSelect');
            const mkChosen = document.getElementById('arMkChosen');
            // 3 baris tetap (jatah maksimal 3 MK), tiap baris punya dropdown tahun ajaran sendiri
            const mkRows = Array.from(mkChosen.querySelectorAll('.mk-row'));
            const mkCounter = document.getElementById('arMkCounter');
            const mkHidden = document.getElementById('arMkHidden');

            const LABELS = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::CAPAIAN_LABELS);
            const CAP_BY_PENY = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::CAPAIAN_BY_PENYELENGGARA);
            const JATAH = @json($rewardJatahMap);
            const JATAH_INV = @json($rewardJatahInvention);
            const PENY_LAINNYA = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::PENYELENGGARA_LAINNYA);
            const MK_SKS = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::mataKuliahFlat());
            const TA_LABEL = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::tahunAjaranList());
            const BASE_URL = @json(url('manajemen-mahasiswa/verifikasi'));

            // Kuota milik mahasiswa ini — angkanya sama dengan yang dipakai guard
            // server: disetujui + yang masih menunggu, karena keduanya mengunci slot.
            const KUOTA_PAKAI = @json($kuotaTerpakai);
            const KUOTA_MAKS = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::KUOTA_MAKS);
            const KUOTA_LABEL = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::KUOTA_LABELS);
            const KUOTA_UMUM = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::KUOTA_UMUM);
            const KUOTA_INV = @json(\Modules\ManajemenMahasiswa\Models\Prestasi::KUOTA_INVENTION);

            // SK 774 poin 4: MK yang sudah dipakai klaim lain (disetujui/menunggu)
            // tidak boleh diusulkan lagi — daftarnya sama dengan yang dicek server.
            const MK_TERPAKAI = @json($mkTerpakai ?? []);

            Array.from(mkSelect.options).forEach(function (opt) {
                if (opt.value && MK_TERPAKAI.indexOf(opt.value) !== -1) {
                    opt.disabled = true;
                    opt.textContent = opt.textContent.trim() + ' — sudah dipakai';
                }
            });
            syncSelect(mkSelect);

            /**
             * Memberi tahu dropdown Alpine (x-manajemenmahasiswa::ui.select) bahwa isi atau
             * nilai <select> ini baru diubah dari sisi JS, supaya tampilannya ikut menyusul.
             * Perlu dipanggil manual karena mengubah .value / .innerHTML tidak memicu event.
             */
            function syncSelect(el) {
                el.dispatchEvent(new CustomEvent('mk-select:refresh'));
            }

            let arMkList = [];   // nama MK yang dipilih
            let arMkTa = {};     // nama MK -> kode tahun ajaran pengambilannya
            let arJatahOk = false;
            let arKuotaOk = true; // kelompok kuota yang dituju masih tersisa
            let arCap = 0;    // maks jumlah MK
            let arSksMax = 0;    // maks total SKS

            function renderMk() {
                mkHidden.innerHTML = '';
                let totalSks = 0;
                let tanpaTa = 0;
                mkRows.forEach(function (row, i) {
                    const name = arMkList[i];
                    if (!name) { row.style.display = 'none'; return; }

                    const sks = MK_SKS[name] || 0;
                    totalSks += sks;
                    if (!arMkTa[name]) tanpaTa++;

                    row.style.display = 'flex';
                    row.querySelector('.mk-nama').textContent = name;
                    row.querySelector('.mk-sks').textContent = sks + ' SKS';
                    const taSel = row.querySelector('select');
                    taSel.value = arMkTa[name] || '';
                    syncSelect(taSel);

                    const hid = document.createElement('input');
                    hid.type = 'hidden';
                    hid.name = 'reward_mk_diajukan[]';
                    hid.value = name;
                    mkHidden.appendChild(hid);
                    // Sejajar dengan reward_mk_diajukan[] — server memasangkannya per indeks
                    const hidTa = document.createElement('input');
                    hidTa.type = 'hidden';
                    hidTa.name = 'reward_mk_ta[]';
                    hidTa.value = arMkTa[name] || '';
                    mkHidden.appendChild(hidTa);
                });
                const over = (arMkList.length > arCap) || (totalSks > arSksMax);
                mkCounter.className = 'mk-counter' + (over ? ' over' : '');
                mkCounter.textContent = 'Dipilih ' + arMkList.length + '/' + arCap + ' mata kuliah • Total ' + totalSks + ' SKS (maks ' + arSksMax + ')'
                    + (tanpaTa ? ' • Isi tahun ajaran ' + tanpaTa + ' mata kuliah' : '');
            }

            function currentTotalSks() {
                return arMkList.reduce(function (sum, name) { return sum + (MK_SKS[name] || 0); }, 0);
            }

            function refreshSubmit() {
                const totalSks = currentTotalSks();
                const valid = arKuotaOk && arJatahOk
                    && arMkList.every(function (n) { return !!arMkTa[n]; })
                    && arMkList.length >= 1 && arMkList.length <= arCap && totalSks <= arSksMax;
                // Tampilan nonaktifnya diatur .mk-btn:disabled, jadi cukup flagnya
                submitBtn.disabled = !valid;
            }

            // Rambu kuota. Aturan kelompoknya disalin dari Prestasi::tentukanKuotaGrup()
            // — kalau kelompok itu sudah habis, pengajuan pasti tertahan guard server,
            // jadi lebih baik ditahan di sini sekalian dengan alasannya.
            function updateKuota() {
                const peny = penyEl.value;
                kuotaEl.innerHTML = '';

                if (!peny) {
                    kuotaEl.style.display = 'none';
                    arKuotaOk = true;
                    return;
                }

                const grup = (peny === PENY_LAINNYA && invEl.checked) ? KUOTA_INV : KUOTA_UMUM;
                const pakai = KUOTA_PAKAI[grup] || 0;
                const maks = KUOTA_MAKS[grup];   // null = tanpa batas
                const sisa = maks === null ? null : Math.max(maks - pakai, 0);
                const penuh = sisa === 0;
                arKuotaOk = !penuh;

                // Hanya muncul saat kuota habis — alasan tombol Ajukan terkunci
                if (penuh) {
                    const ket = document.createElement('div');
                    ket.className = 'sk-lawas';
                    ket.textContent = 'Kuota ' + (KUOTA_LABEL[grup] || grup) + ' Anda sudah habis, jadi pengajuan ini tidak bisa dikirim. '
                        + 'Buka "Aturan & rincian" di kanan atas tabel untuk melihat prestasi mana yang memakainya.';
                    kuotaEl.appendChild(ket);
                }

                kuotaEl.style.display = penuh ? 'block' : 'none';
            }

            // Begitu sebuah MK dipilih, MK itu langsung masuk sebagai baris baru; kolom
            // tahun ajarannya muncul di sebelah kanan dan wajib diisi sebelum Ajukan.
            mkSelect.addEventListener('change', function () {
                const v = mkSelect.value;
                if (!v) return;
                mkSelect.value = '';
                syncSelect(mkSelect);
                if (MK_TERPAKAI.indexOf(v) !== -1) return;   // sudah dipakai klaim lain
                if (arMkList.indexOf(v) !== -1) return;      // sudah ada di daftar
                if (arMkList.length >= arCap) return;        // jumlah MK sudah penuh
                if (currentTotalSks() + (MK_SKS[v] || 0) > arSksMax) return;   // melebihi plafon SKS
                arMkList.push(v);
                renderMk();
                refreshSubmit();
            });

            // Tahun ajaran milik tiap MK diisi di baris MK itu sendiri
            mkRows.forEach(function (row, i) {
                row.querySelector('select').addEventListener('change', function (e) {
                    const name = arMkList[i];
                    if (!name) return;
                    arMkTa[name] = e.target.value;
                    renderMk();
                    refreshSubmit();
                });
            });

            mkChosen.addEventListener('click', function (e) {
                const btn = e.target.closest('.mk-remove');
                if (!btn) return;
                const name = arMkList[Number(btn.closest('.mk-row').dataset.slot)];
                arMkList = arMkList.filter(function (x) { return x !== name; });
                delete arMkTa[name];
                renderMk();
                refreshSubmit();
            });

            // Payloadnya sebentuk dengan modal Tinjau (judul + sections + bukti), jadi
            // blok data prestasi & penampil buktinya digambar oleh fungsi yang sama.
            window.openAjukanReward = function (data) {
                form.action = BASE_URL + '/prestasi/' + data.id + '/reward/ajukan';
                judulEl.textContent = data.judul || 'Ajukan Reward Prestasi';
                submitLabelEl.textContent = data.judul && data.judul.indexOf('Ulang') !== -1
                    ? 'Ajukan Ulang'
                    : 'Ajukan Reward';
                tpRenderSections(fieldsEl, data.sections);
                tpRenderBukti(modalEl.querySelector('[data-tp-bukti]'), data.bukti, 0);
                praSkEl.style.display = data.pra_sk ? 'block' : 'none';
                penyEl.value = '';
                capEl.innerHTML = '<option value="">Pilih penyelenggara dulu...</option>';
                capEl.disabled = true;
                syncSelect(penyEl);
                syncSelect(capEl);
                invWrap.style.display = 'none';
                invEl.checked = false;
                previewEl.style.display = 'none';
                kuotaEl.style.display = 'none';
                kuotaEl.innerHTML = '';
                arMkList = [];
                arMkTa = {};
                arJatahOk = false;
                arKuotaOk = true;
                arCap = 0;
                arSksMax = 0;
                mkWrap.style.display = 'none';
                mkSelect.value = '';
                syncSelect(mkSelect);
                renderMk();
                submitBtn.disabled = true;
                arModal.show();
            };

            function rebuildCapaian() {
                const peny = penyEl.value;
                capEl.innerHTML = '<option value="">Pilih capaian...</option>';
                if (!peny || !CAP_BY_PENY[peny]) {
                    capEl.disabled = true;
                } else {
                    CAP_BY_PENY[peny].forEach(function (code) {
                        const opt = document.createElement('option');
                        opt.value = code;
                        opt.textContent = LABELS[code] || code;
                        capEl.appendChild(opt);
                    });
                    capEl.disabled = false;
                }
                syncSelect(capEl);
                invWrap.style.display = (peny === PENY_LAINNYA) ? 'block' : 'none';
                if (peny !== PENY_LAINNYA) invEl.checked = false;
            }

            function updatePreview() {
                updateKuota();

                const peny = penyEl.value;
                const cap = capEl.value;
                let jatah = null;
                if (peny && cap) {
                    if (peny === PENY_LAINNYA && invEl.checked) {
                        jatah = JATAH_INV[cap] || null;
                    } else {
                        jatah = (JATAH[peny] && JATAH[peny][cap]) ? JATAH[peny][cap] : null;
                    }
                }
                previewEl.classList.remove('jatah-preview--kosong');
                if (jatah && jatah.jml_mk_max === 0) {
                    // SK 2.e–2.f: finalis kegiatan invention/expo/fair tidak berhak reward
                    previewEl.classList.add('jatah-preview--kosong');
                    previewEl.innerHTML = '<strong>Tidak mendapat reward.</strong> Pada kegiatan invention/expo/fair, hanya juara/medali yang berhak (SK 774 poin 2.e–2.f).';
                    previewEl.style.display = 'block';
                    arJatahOk = false;
                    arCap = 0;
                    arSksMax = 0;
                    arMkList = [];
                    renderMk();
                    mkWrap.style.display = 'none';
                } else if (jatah) {
                    previewEl.innerHTML = 'Jatah reward: maksimal <strong>' + jatah.jml_mk_max + ' mata kuliah</strong> dengan total <strong>' + jatah.sks_max + ' SKS</strong> (nilai dinaikkan satu tingkat).';
                    previewEl.style.display = 'block';
                    arJatahOk = true;
                    arCap = jatah.jml_mk_max;
                    arSksMax = jatah.sks_max;
                    mkWrap.style.display = 'block';
                    // bila jatah mengecil (ganti kategori), pangkas pilihan yang melebihi
                    if (arMkList.length > arCap) arMkList = arMkList.slice(0, arCap);
                    renderMk();
                } else {
                    previewEl.style.display = 'none';
                    arJatahOk = false;
                    arCap = 0;
                    arSksMax = 0;
                    mkWrap.style.display = 'none';
                }
                refreshSubmit();
            }

            penyEl.addEventListener('change', function () { rebuildCapaian(); updatePreview(); });
            capEl.addEventListener('change', updatePreview);
            invEl.addEventListener('change', updatePreview);
        })();

        // =========================================================================
        // Cek berkas bukti sebelum kirim — harus PDF dan maks 5 MB. Dipasang
        // SEBELUM blok Anti Double-Submit di bawah supaya pengiriman yang
        // dibatalkan di sini tidak sempat mengunci tombol "Ajukan". Validasi
        // server tetap berlaku.
        // =========================================================================
        (function () {
            const MAKS_BUKTI = 5 * 1024 * 1024;

            function pesanBerkas(file) {
                if (!file) return '';
                const pdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name);
                if (!pdf) return 'Berkas bukti harus PDF.';
                if (file.size > MAKS_BUKTI) return 'Ukuran berkas bukti maksimal 5 MB.';
                return '';
            }

            [['riwayatDocs', 'riwayatDocsError', 'addRiwayatModal'],
             ['prestasiDocs', 'prestasiDocsError', 'addPrestasiModal']].forEach(([inputId, errId, modalId]) => {
                const input = document.getElementById(inputId);
                const errEl = document.getElementById(errId);
                if (!input || !errEl || !input.form) return;

                const tampil = (msg) => {
                    errEl.textContent = msg;
                    errEl.style.display = msg ? 'block' : 'none';
                };

                input.addEventListener('change', () => tampil(pesanBerkas(input.files[0])));

                input.form.addEventListener('submit', function (e) {
                    const msg = pesanBerkas(input.files[0]);
                    tampil(msg);
                    if (msg) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                    }
                });

                const modalEl = document.getElementById(modalId);
                if (modalEl) modalEl.addEventListener('hidden.bs.modal', () => tampil(''));
            });
        })();

        // =========================================================================
        // Anti Double-Submit — cegah form di-submit lebih dari sekali
        // =========================================================================
        document.querySelectorAll('form').forEach(form => {
            form.addEventListener('submit', function (e) {
                const btn = this.querySelector('button[data-submit-once]');
                if (!btn) return;

                // Jika sudah pernah di-submit sebelumnya, tolak
                if (this.dataset.submitted === 'true') {
                    e.preventDefault();
                    return;
                }

                // Tandai form sudah di-submit
                this.dataset.submitted = 'true';

                // Disable tombol dan tampilkan loading state
                btn.disabled = true;
                btn.style.opacity = '0.65';
                btn.style.cursor = 'not-allowed';
                btn.innerHTML = `
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"
                 style="animation: spin 1s linear infinite;">
                <path d="M21 12a9 9 0 1 1-6.219-8.56"/>
            </svg>
            Mengajukan...
        `;
            });
        });

        // Tambahkan CSS animasi spin
        (function () {
            const style = document.createElement('style');
            style.textContent = '@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }';
            document.head.appendChild(style);
        })();

        // Reset form state ketika modal ditutup (agar bisa digunakan lagi jika dibuka ulang)
        ['addRiwayatModal', 'addPrestasiModal'].forEach(modalId => {
            const el = document.getElementById(modalId);
            if (el) el.addEventListener('hidden.bs.modal', () => {
                const form = el.querySelector('form');
                if (form) {
                    delete form.dataset.submitted;
                    const btn = form.querySelector('button[data-submit-once]');
                    if (btn) {
                        btn.disabled = false;
                        btn.style.opacity = '';
                        btn.style.cursor = '';
                        btn.innerHTML = 'Ajukan';
                    }
                }
            });
        });

        @if($bukaModal)
        // Gagal validasi di form Ajukan Riwayat/Prestasi → buka modalnya lagi
        // supaya isian lama (old()) terlihat dan galatnya terbaca.
        (function () {
            const el = document.getElementById(@json($bukaModal));
            if (el) bootstrap.Modal.getOrCreateInstance(el).show();
        })();
        @endif
    </script>
    @endpush
</x-dynamic-component>