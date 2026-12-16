<?php

namespace Modules\ManajemenMahasiswa\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\SupabaseStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\ManajemenMahasiswa\Models\Kemahasiswaan;
use Modules\ManajemenMahasiswa\Models\RiwayatKegiatan;
use Modules\ManajemenMahasiswa\Models\Prestasi;
use Modules\ManajemenMahasiswa\Models\VerifikasiBukti;
use Modules\ManajemenMahasiswa\Support\PerPage;

class VerifikasiController extends Controller
{
    /**
     * Batas panjang teks pengajuan.
     *
     * Satu tempat, karena angka yang sama dipakai form mahasiswa, form admin di
     * Direktori, dan validasi keduanya. Sebelumnya form mahasiswa dibatasi 50
     * huruf sementara form admin 255 — nama lomba resmi yang ditolak di satu
     * pintu jadi diterima di pintu lain.
     */
    public const MAKS_NAMA  = 150;
    public const MAKS_PERAN = 60;

    /** Baris per halaman bawaan pada daftar milik mahasiswa (bisa diganti lewat "Per page"). */
    private const PER_HALAMAN_MAHASISWA = 10;

    /**
     * Umur tautan berkas bukti, dalam detik.
     *
     * Cukup panjang untuk membuka & membaca satu berkas, cukup pendek supaya
     * tautan yang terlanjur tersalin ke luar tidak berumur panjang.
     */
    private const BUKTI_URL_TTL = 300;

    private const PESAN_UNGGAH_GAGAL = 'Berkas bukti gagal diunggah, jadi pengajuan belum tersimpan. Periksa koneksi Anda lalu coba lagi — bila berkasnya besar, kecilkan dulu ukurannya.';

    /**
     * Pesan validasi berkas bukti (bahasa Indonesia).
     *
     * APP_LOCALE di .env bisa saja `en`, sehingga pesan bawaan Laravel keluar
     * dalam bahasa Inggris. Pesan ditulis eksplisit di sini supaya selalu
     * Indonesia, berapa pun locale aplikasinya.
     */
    private function pesanBukti(): array
    {
        return [
            'bukti_docs.required'   => 'Berkas bukti wajib diunggah.',
            'bukti_docs.array'      => 'Berkas bukti tidak valid.',
            'bukti_docs.size'       => 'Unggah tepat satu berkas bukti.',
            'bukti_docs.*.file'     => 'Bukti harus berupa berkas.',
            'bukti_docs.*.uploaded' => 'Berkas bukti gagal diunggah. Periksa ukurannya (maksimal 5 MB) lalu coba lagi.',
            'bukti_docs.*.mimes'    => 'Bukti harus berupa berkas PDF.',
            'bukti_docs.*.max'      => 'Ukuran bukti maksimal 5 MB.',
        ];
    }

    /**
     * Pesan validasi untuk satu kolom catatan (verification_note / reward_note).
     *
     * @param string|null $wajib Pesan bila kolom wajib diisi; null = kolom opsional.
     */
    private function pesanCatatan(string $field, int $maks, ?string $wajib = null): array
    {
        $pesan = [
            "{$field}.string" => 'Catatan harus berupa teks.',
            "{$field}.max"    => "Catatan maksimal {$maks} karakter.",
        ];

        if ($wajib !== null) {
            $pesan["{$field}.required"] = $wajib;
        }

        return $pesan;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function hasRole(string ...$roles): bool
    {
        $userRoles = Auth::user()->roles->pluck('name')->toArray();
        foreach ($roles as $r) {
            if (\in_array($r, $userRoles)) {
                return true;
            }
        }
        return false;
    }

    private function isVerificator(): bool
    {
        return $this->hasRole('superadmin', 'admin_kemahasiswaan');
    }

    /**
     * Pengawas (read-only): GPM & Ketua Departemen.
     * Boleh MELIHAT seluruh daftar verifikasi, tetapi TIDAK boleh menyetujui/menolak.
     *
     * GPM sempat dikecualikan total (2 Sep 2026), lalu dikembalikan read-only
     * (22 Sep 2026) disamakan dengan Ketua Departemen.
     *
     * DPM sempat singgah di sini juga (read-only, 22 Sep 2026) setelah
     * sebelumnya berstatus verifikator penuh — tapi pemilik modul langsung
     * mengoreksi: DPM tidak perlu bisa melihat bab Verifikasi Data mahasiswa
     * SAMA SEKALI, bukan sekadar dibuat read-only. Jadi DPM dicabut total,
     * bukan dipindah ke sini — disamakan dengan bagaimana GPM pernah
     * dikecualikan total sebelum 22 Sep 2026. Batasnya ditegakkan berlapis:
     * middleware route menolak DPM, sidebar tidak menampilkan menunya, dan
     * method ini tidak menyertakannya.
     */
    private function isPengawas(): bool
    {
        return $this->hasRole('ketua_departemen', 'gpm');
    }

    /**
     * Boleh membuka halaman Klaim Reward Prestasi.
     * Verifikator (kelola) + pengawas — GPM & Ketua Departemen (read-only).
     */
    private function canAccessReward(): bool
    {
        return $this->isVerificator() || $this->isPengawas();
    }

    /**
     * Boleh memutus klaim reward — menyetujui, menolak, atau membatalkan
     * persetujuan konversi nilai mata kuliah.
     *
     * Sengaja lebih sempit dari isVerificator(). Yang diputus di sini bukan
     * benar-tidaknya sebuah prestasi, melainkan kenaikan nilai mata kuliah
     * (SK FT 774) — kewenangan admin kemahasiswaan. Ketua Departemen & GPM
     * tetap boleh membuka daftar klaimnya untuk memantau (lihat isPengawas());
     * DPM tidak bisa sama sekali — lihat catatan di isPengawas().
     *
     * Dipakai untuk menyembunyikan tombolnya; penjaga sebenarnya ada di
     * middleware route, dengan daftar role yang sama persis.
     */
    private function canReviewReward(): bool
    {
        return $this->hasRole('superadmin', 'admin_kemahasiswaan');
    }

    private function resolveLayout(): string
    {
        $user  = Auth::user();
        $roles = $user->roles->pluck('name')->toArray();

        // DPM sengaja TIDAK dicek di sini — ia tidak boleh membuka bab Verifikasi
        // Data sama sekali (lihat isPengawas()), jadi tidak pernah sampai ke
        // method ini lewat controller ini.
        if (\in_array('superadmin', $roles) || \in_array('admin_kemahasiswaan', $roles)
            || \in_array('ketua_departemen', $roles) || \in_array('gpm', $roles)) {
            // Ketua Departemen & GPM melihat tabel monitoring read-only → gunakan shell admin
            return 'manajemenmahasiswa::layouts.admin';
        }


        // Semua jenis pengurus himpunan menggunakan layout admin
        $pengurus = ['pengurus_himpunan', 'ketua_himpunan', 'wakil_ketua_himpunan', 'ketua_bidang', 'wakil_ketua_bidang', 'ketua_unit', 'wakil_ketua_unit', 'staff_himpunan'];
        foreach ($pengurus as $role) {
            if (\in_array($role, $roles)) {
                return 'manajemenmahasiswa::layouts.admin';
            }
        }

        return 'manajemenmahasiswa::layouts.mahasiswa';
    }

    // -------------------------------------------------------------------------
    // Helper — Pencarian bebas pada daftar verifikasi
    //
    // Cakupan pencarian sengaja dibuat sama persis dengan kolom yang tampil di
    // tabel: apa pun yang admin baca pada sebuah baris harus bisa dipakai untuk
    // menemukan baris itu kembali. Menampilkan kolom yang tidak bisa dicari
    // membuat admin mengira datanya hilang.
    // -------------------------------------------------------------------------

    /**
     * Pola pencocokan untuk ILIKE.
     *
     * ILIKE, bukan LIKE: basis data ini PostgreSQL, dan di sana LIKE bersifat
     * case-sensitive — "surya" tidak akan menemukan "Surya Hari Putra".
     * % dan _ yang diketik admin di-escape agar diperlakukan sebagai teks biasa,
     * bukan wildcard yang menarik seluruh isi tabel.
     */
    private function likePattern(string $search): string
    {
        return '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
    }

    /**
     * Tingkat prestasi yang cocok dengan kata kunci.
     *
     * Dicocokkan dari awal kata, bukan LIKE %...%, supaya "nasional" tidak ikut
     * menarik "internasional". Daftarnya tetap dan pendek, jadi pencocokan di
     * PHP lebih murah sekaligus lebih mudah ditebak hasilnya.
     *
     * @return list<string>
     */
    private function cocokkanTingkat(string $search): array
    {
        $kata = mb_strtolower(trim($search));

        if ($kata === '') {
            return [];
        }

        return array_values(array_filter(
            Prestasi::TINGKAT_LIST,
            fn (string $tingkat) => str_starts_with($tingkat, $kata)
        ));
    }

    /**
     * Cari riwayat kegiatan berdasarkan kolom yang tampil di tabel admin:
     * nama & NIM mahasiswa, nama kegiatan, dan peran.
     */
    private function applyRiwayatSearch(Builder $query, string $search): void
    {
        $like = $this->likePattern($search);

        $query->where(function ($q) use ($like) {
            $q->whereHas('student.user', function ($u) use ($like) {
                $u->where('name', 'ilike', $like);
            })
            ->orWhereHas('student', function ($s) use ($like) {
                $s->where('student_number', 'ilike', $like);
            })
            ->orWhere('nama_kegiatan_manual', 'ilike', $like)
            // Dua kolom peran: daftar admin hanya memuat entri manual, tetapi
            // keduanya ikut dicari agar sama dengan yang ditampilkan kolom Peran
            // (lihat RiwayatKegiatan::getPeranLabelAttribute).
            ->orWhere('peran_manual', 'ilike', $like)
            ->orWhere('peran', 'ilike', $like);
        });
    }

    /**
     * Cari prestasi berdasarkan kolom yang tampil di tabel Verifikasi Prestasi
     * dan Klaim Reward: nama & NIM mahasiswa, nama prestasi, dan tingkat.
     */
    private function applyPrestasiSearch(Builder $query, string $search): void
    {
        $like    = $this->likePattern($search);
        $tingkat = $this->cocokkanTingkat($search);

        $query->where(function ($q) use ($like, $tingkat) {
            // Closure dalam wajib: tanpa itu orWhere('nim') lepas dari kunci
            // relasi, sehingga exists() cocok untuk semua baris prestasi.
            $q->whereHas('kemahasiswaan', function ($k) use ($like) {
                $k->where(function ($w) use ($like) {
                    $w->where('nama', 'ilike', $like)
                      ->orWhere('nim', 'ilike', $like);
                });
            })
            ->orWhere('nama_prestasi', 'ilike', $like);

            if ($tingkat) {
                $q->orWhereIn('tingkat', $tingkat);
            }
        });
    }

    // -------------------------------------------------------------------------
    // Helper — Auto-provision student + kemahasiswaan record jika belum ada
    // Digunakan agar pengurus (ketua_unit, dll) bisa langsung submit tanpa
    // harus didaftarkan manual oleh admin terlebih dahulu.
    // -------------------------------------------------------------------------

    /**
     * Mahasiswa yang belum terdaftar di Direktori tidak boleh diberi NIM darurat.
     *
     * Auto-provision di bawah memakai NIM palsu "PENGURUS-<id>" — masuk akal untuk
     * pengurus/admin yang memang tidak punya baris kemahasiswaan, tetapi untuk
     * mahasiswa NIM palsu itu ikut tampil di tabel verifikasi admin dan mengotori
     * dropdown filter angkatan dengan tahun berjalan. Untuk mereka, pengajuan
     * ditahan sampai datanya dimasukkan admin.
     */
    private function belumTerdaftarSebagaiMahasiswa(): bool
    {
        return $this->hasRole('mahasiswa')
            && !Kemahasiswaan::where('user_id', Auth::id())->exists();
    }

    private function pesanBelumTerdaftar()
    {
        return redirect()
            ->back()
            ->with('error', 'Data mahasiswa Anda belum terdaftar di Direktori Mahasiswa, jadi pengajuan belum bisa dikirim. Hubungi admin kemahasiswaan untuk didaftarkan lebih dulu.');
    }

    private function ensureStudentRecord(\App\Models\User $user): Student
    {
        // Cari atau buat record mk_kemahasiswaan terlebih dahulu
        $mhs = Kemahasiswaan::firstOrCreate(
            ['user_id' => $user->id],
            [
                'nama'     => $user->name,
                'nim'      => 'PENGURUS-' . $user->id,
                'angkatan' => (int) date('Y'),
                // PERINGATAN (S-53, 29 Okt 2026): status tak lagi dikelola di Direktori Mahasiswa;
                // diisi hanya karena kolomnya NOT NULL dan Dashboard Analitik masih membacanya.
                'status'   => Kemahasiswaan::STATUS_AKTIF,
            ]
        );

        // Cari atau buat record students
        $student = Student::firstOrCreate(
            ['user_id' => $user->id],
            [
                'student_number' => $mhs->nim,
                'cohort_year'    => $mhs->angkatan ?? (int) date('Y'),
            ]
        );

        return $student;
    }

    // -------------------------------------------------------------------------
    // Index — Render view sesuai role
    // -------------------------------------------------------------------------

    public function index(Request $request)
    {
        $user = Auth::user();

        if ($this->isVerificator()) {
            return $this->adminIndex($request);
        }

        // GPM & Ketua Departemen — pengawas: lihat seluruh daftar verifikasi
        // dalam mode read-only (tanpa tombol setujui/tolak/klaim reward).
        // DPM TIDAK termasuk di sini — lihat isPengawas().
        if ($this->isPengawas()) {
            return $this->adminIndex($request, readOnly: true);
        }

        return $this->mahasiswaIndex($request);
    }

    // -------------------------------------------------------------------------
    // Buka Berkas Bukti — satu-satunya pintu menuju sertifikat mahasiswa
    // -------------------------------------------------------------------------

    /**
     * Alihkan ke berkas bukti setelah aksesnya diperiksa.
     *
     * Sebelumnya berkas ditempel ke halaman memakai URL publik Supabase, yang
     * tidak pernah menanyakan siapa yang membukanya: sekali tautannya tersalin
     * keluar, sertifikat beserta nama & NIM di dalamnya terbuka untuk siapa pun
     * tanpa akun, selamanya — dan tetap hidup meski akun penyalinnya sudah
     * dicabut. Berhubung aturan pengajuan meminta seluruh bukti digabung dalam
     * satu PDF, satu tautan bocor berarti satu berkas pribadi utuh.
     *
     * Sekarang tautan di halaman menunjuk ke sini. Aksesnya diperiksa dulu, lalu
     * permintaannya dialihkan ke tautan bertanda tangan yang berumur pendek,
     * sehingga tautan yang terlanjur tersebar mati dengan sendirinya.
     */
    public function bukti(int $id)
    {
        $bukti = VerifikasiBukti::findOrFail($id);

        if (!$this->bolehLihatBukti($bukti)) {
            abort(403, 'Anda hanya dapat membuka berkas bukti milik sendiri.');
        }

        $url = app(SupabaseStorage::class)->signedUrl($bukti->path_file, self::BUKTI_URL_TTL);

        abort_if(
            $url === null,
            503,
            'Berkas bukti sedang tidak dapat dibuka. Coba beberapa saat lagi.'
        );

        return redirect()->away($url);
    }

    /**
     * Verifikator & pengawas boleh membuka bukti milik siapa pun — itu memang
     * pekerjaan mereka. Selain keduanya hanya berkas milik sendiri.
     *
     * Berkas yang pengajuannya sudah tidak ada tidak bisa dibuka siapa pun:
     * baris bukti yatim memang seharusnya ikut terhapus, tetapi selama masih
     * ada yang tertinggal, tidak ada pemilik yang bisa dijadikan dasar izin.
     */
    private function bolehLihatBukti(VerifikasiBukti $bukti): bool
    {
        $bolehSemua = $this->isVerificator() || $this->isPengawas();

        if ($bukti->bukti_type === VerifikasiBukti::TYPE_RIWAYAT) {
            $induk = RiwayatKegiatan::with('student')->find($bukti->bukti_id);

            return $induk !== null && ($bolehSemua || $this->ownsRiwayat($induk));
        }

        if ($bukti->bukti_type === VerifikasiBukti::TYPE_PRESTASI) {
            $induk = Prestasi::with('kemahasiswaan')->find($bukti->bukti_id);

            return $induk !== null && ($bolehSemua || $this->ownsPrestasi($induk));
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Admin View — Dashboard verifikasi semua data
    // -------------------------------------------------------------------------

    private function adminIndex(Request $request, bool $readOnly = false)
    {
        // Tab di luar daftar → tab bawaan (prestasi), supaya ?tab=xyz tidak
        // menghasilkan judul tanpa tabel.
        $tab    = $request->get('tab', 'prestasi');
        if (!\in_array($tab, ['prestasi', 'riwayat'], true)) {
            $tab = 'prestasi';
        }

        // Parameter berbentuk array (?search[]=a) dianggap kosong — fungsi
        // pencarian menuntut string, dan angkatan array dianggap "semua".
        $search = $request->get('search');
        $search = \is_string($search) ? $search : null;
        $angkatan = $request->get('angkatan');
        $angkatan = \is_string($angkatan) ? $angkatan : null;

        // Filter status verifikasi — pilihannya dikunci ke isi dropdown. Nilai di
        // luar daftar dianggap "semua" agar URL yang diubah manual tidak berujung
        // tabel kosong tanpa penjelasan, sama seperti perlakuan filter tingkat.
        //
        // Default saat halaman dibuka tanpa query "status": verifikator yang memang
        // bertugas menyetujui/menolak langsung disodori antrean "Menunggu Verifikasi"
        // — itu pekerjaan mereka. Pengawas read-only (GPM/Ketua Departemen) tetap
        // default "semua" karena mereka memantau seluruh riwayat, bukan mengerjakan
        // antrean.
        $status = $request->get('status', $readOnly ? 'semua' : 'pending');
        if (!\in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = 'semua';
        }

        // Filter tingkat — hanya berlaku pada tab Prestasi; riwayat kegiatan tidak
        // punya kolom tingkat. Nilai di luar daftar resmi dianggap "semua" supaya
        // URL yang diubah manual tidak menghasilkan tabel kosong tanpa penjelasan.
        $tingkat = $request->get('tingkat');
        if (!\in_array($tingkat, Prestasi::TINGKAT_LIST, true)) {
            $tingkat = 'semua';
        }

        // Baris per halaman — dipilih lewat "Per page" di footer tabel. Satu nilai untuk kedua
        // tab karena hanya satu tab yang tampil sekaligus.
        $perPage = PerPage::resolve($request);

        // ── Riwayat Kegiatan (manual only) ──
        $riwayatQuery = RiwayatKegiatan::with(['student.user', 'kegiatan', 'verifiedBy', 'buktiFiles'])
            ->manualOnly();

        if ($status && $status !== 'semua') {
            $riwayatQuery->where('verification_status', $status);
        }

        if ($search) {
            $this->applyRiwayatSearch($riwayatQuery, $search);
        }

        if ($angkatan && $angkatan !== 'semua') {
            // Samakan sumber angkatan dengan dropdown (mk_kemahasiswaan.angkatan),
            // dipetakan ke student lewat user_id agar konsisten dengan tab prestasi.
            $userIds = Kemahasiswaan::where('angkatan', $angkatan)->pluck('user_id');
            $riwayatQuery->whereHas('student', function ($q) use ($userIds) {
                $q->whereIn('user_id', $userIds);
            });
        }

        $riwayatData = $riwayatQuery->orderByDesc('created_at')->paginate($perPage, ['*'], 'riwayat_page');

        // ── Prestasi ──
        $prestasiQuery = Prestasi::with(['kemahasiswaan.user', 'verifiedBy', 'claimedBy', 'reviewedBy', 'buktiFiles']);

        if ($status && $status !== 'semua') {
            $prestasiQuery->where('verification_status', $status);
        }

        if ($search) {
            $this->applyPrestasiSearch($prestasiQuery, $search);
        }

        if ($angkatan && $angkatan !== 'semua') {
            $prestasiQuery->whereHas('kemahasiswaan', function ($q) use ($angkatan) {
                $q->where('angkatan', $angkatan);
            });
        }

        if ($tingkat !== 'semua') {
            $prestasiQuery->where('tingkat', $tingkat);
        }

        $prestasiData = $prestasiQuery->orderByDesc('created_at')->paginate($perPage, ['*'], 'prestasi_page');

        // Counters
        $pendingRiwayat  = RiwayatKegiatan::manualOnly()->pending()->count();
        $pendingPrestasi = Prestasi::pending()->count();

        // ── Stat cards — global counts per tab (tidak terpengaruh filter search/angkatan) ──
        if ($tab === 'riwayat') {
            $adminStats = [
                'pending'  => RiwayatKegiatan::manualOnly()->pending()->count(),
                'approved' => RiwayatKegiatan::manualOnly()->where('verification_status', 'approved')->count(),
                'rejected' => RiwayatKegiatan::manualOnly()->where('verification_status', 'rejected')->count(),
            ];
        } else {
            $adminStats = [
                'pending'  => Prestasi::pending()->count(),
                'approved' => Prestasi::where('verification_status', 'approved')->count(),
                'rejected' => Prestasi::where('verification_status', 'rejected')->count(),
            ];
        }

        // Angkatan list for filter
        $angkatanList = Kemahasiswaan::select('angkatan')
            ->distinct()
            ->orderBy('angkatan', 'desc')
            ->pluck('angkatan');

        // Daftar tingkat diambil dari konstanta, bukan dari data: tingkat adalah
        // enum tetap, jadi pilihannya harus utuh dan urutannya konsisten meskipun
        // salah satu tingkat belum pernah dipakai.
        $tingkatList = Prestasi::TINGKAT_LIST;

        // Pengawas (GPM/Kadep) hanya melihat — sembunyikan tombol setujui/tolak.
        $canVerify = !$readOnly;

        return view('manajemenmahasiswa::verifikasi.admin', compact(
            'riwayatData',
            'prestasiData',
            'pendingRiwayat',
            'pendingPrestasi',
            'tab',
            'status',
            'search',
            'angkatan',
            'angkatanList',
            'tingkat',
            'tingkatList',
            'adminStats',
            'canVerify',
        ))->with('layout', $this->resolveLayout());
    }

    // -------------------------------------------------------------------------
    // Klaim Prestasi — subbab ke-3 Verifikasi Data, dipakai bersama oleh admin/
    // pengawas maupun mahasiswa lewat satu route yang sama (route inilah yang
    // sebelumnya cuma bisa dibuka lewat tombol "Klaim Reward" di header
    // Verifikasi Prestasi). Didispatch per role persis seperti index().
    // -------------------------------------------------------------------------

    public function rewardIndex(Request $request)
    {
        if ($this->isVerificator() || $this->isPengawas()) {
            return $this->adminRewardIndex($request);
        }

        return $this->mahasiswaRewardIndex($request);
    }

    // -------------------------------------------------------------------------
    // Admin/Pengawas View — Halaman khusus daftar Klaim Reward Prestasi (Request Bu Bellia / B.2)
    // -------------------------------------------------------------------------

    private function adminRewardIndex(Request $request)
    {
        // Parameter berbentuk array dianggap kosong (lihat adminIndex).
        $search   = $request->get('search');
        $search   = \is_string($search) ? $search : null;
        $angkatan = $request->get('angkatan');
        $angkatan = \is_string($angkatan) ? $angkatan : null;

        // Nilai di luar isi dropdown dikembalikan ke default supaya dropdown
        // selalu punya opsi terpilih dan tabelnya tidak kosong misterius.
        // Default: peninjau 'menunggu' (antreannya), pengawas read-only
        // 'semua' — sama dengan default halaman Verifikasi (adminIndex).
        $rewardDefault = (!$this->isVerificator() && $this->isPengawas()) ? 'semua' : 'menunggu';
        $reward = $request->get('reward', $rewardDefault);
        if (!\in_array($reward, ['semua', 'menunggu', 'disetujui', 'ditolak'], true)) {
            $reward = $rewardDefault;
        }

        // Filter tingkat — sama dengan Verifikasi Prestasi (adminIndex).
        // Nilai di luar daftar resmi dianggap "semua" supaya URL yang diubah
        // manual tidak menghasilkan tabel kosong tanpa penjelasan.
        $tingkat = $request->get('tingkat');
        if (!\in_array($tingkat, Prestasi::TINGKAT_LIST, true)) {
            $tingkat = 'semua';
        }

        $rewardStatusMap = [
            'menunggu'  => Prestasi::CLAIM_DIAJUKAN,
            'disetujui' => Prestasi::CLAIM_DISETUJUI,
            'ditolak'   => Prestasi::CLAIM_DITOLAK,
        ];

        $rewardQuery = Prestasi::with(['kemahasiswaan.user', 'reviewedBy', 'buktiFiles']);

        if ($reward === 'semua') {
            // "Semua" tetap dibatasi ketiga status klaim — prestasi yang rewardnya
            // belum pernah diajukan bukan bagian dari antrean halaman ini.
            $rewardQuery->whereIn('claim_status', array_values($rewardStatusMap));
        } else {
            $rewardQuery->where('claim_status', $rewardStatusMap[$reward] ?? Prestasi::CLAIM_DIAJUKAN);
        }

        if ($search) {
            $this->applyPrestasiSearch($rewardQuery, $search);
        }

        if ($angkatan && $angkatan !== 'semua') {
            $rewardQuery->whereHas('kemahasiswaan', function ($q) use ($angkatan) {
                $q->where('angkatan', $angkatan);
            });
        }

        if ($tingkat !== 'semua') {
            $rewardQuery->where('tingkat', $tingkat);
        }

        $rewardData = $rewardQuery->orderByDesc('claimed_at')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        $pendingPrestasiReward = Prestasi::rewardDiajukan()->count();

        // Hitungan status klaim untuk kartu statistik (selaras dgn Verifikasi Prestasi)
        $rewardStats = [
            'menunggu'  => $pendingPrestasiReward,
            'disetujui' => Prestasi::rewardDisetujui()->count(),
            'ditolak'   => Prestasi::rewardDitolak()->count(),
        ];

        $kuotaMap = $this->rewardKuotaMap(
            $rewardData->pluck('kemahasiswaan_id')->filter()->unique()->all()
        );

        $angkatanList = Kemahasiswaan::select('angkatan')
            ->distinct()
            ->orderBy('angkatan', 'desc')
            ->pluck('angkatan');

        $tingkatList = Prestasi::TINGKAT_LIST;

        // Hanya admin kemahasiswaan yang memutus konversi SKS — sembunyikan
        // tinjau/setujui/tolak/batalkan dari Ketua Departemen & GPM (satu-
        // satunya pengawas yang bisa sampai ke halaman ini; DPM sudah dicabut
        // total sebelum sampai sini — lihat isPengawas()).
        $canReview = $this->canReviewReward();

        return view('manajemenmahasiswa::verifikasi.reward', compact(
            'rewardData',
            'reward',
            'search',
            'angkatan',
            'angkatanList',
            'tingkat',
            'tingkatList',
            'pendingPrestasiReward',
            'rewardStats',
            'kuotaMap',
            'canReview',
        ))->with('layout', $this->resolveLayout());
    }

    // -------------------------------------------------------------------------
    // Mahasiswa View — Klaim Prestasi (ajukan reward) untuk prestasi milik sendiri
    //
    // Bedanya dengan daftar admin di atas: di sini yang ditampilkan adalah
    // prestasi yang SUDAH disetujui (approved) — bukan yang klaimnya sudah
    // punya aktivitas. Justru di situlah tombol "Ajukan Reward" pertama kali
    // muncul, jadi prestasi approved yang belum diklaim wajib ikut tampil.
    // -------------------------------------------------------------------------

    private function mahasiswaRewardIndex(Request $request)
    {
        $user    = Auth::user();
        $tab     = 'klaim';
        $mhs     = Kemahasiswaan::where('user_id', $user->id)->first();
        $perPage = PerPage::resolve($request, PerPage::TABEL, self::PER_HALAMAN_MAHASISWA);

        $prestasiData = ($mhs
                ? Prestasi::with(['verifiedBy', 'reviewedBy', 'buktiFiles'])
                    ->where('kemahasiswaan_id', $mhs->id)
                    ->where('verification_status', Prestasi::VERIF_APPROVED)
                : Prestasi::whereRaw('1 = 0'))
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'klaim_page')
            ->withQueryString();

        // Rincian & jatah kuota — sama persis dengan yang dipakai mahasiswaIndex(),
        // supaya angka yang dibaca mahasiswa di kedua tempat selalu konsisten.
        $kuotaDipakai = $mhs
            ? $this->rewardKuotaDipakai($mhs->id)
            : [Prestasi::KUOTA_UMUM => [], Prestasi::KUOTA_INVENTION => []];

        $kuota = array_map('count', $kuotaDipakai);

        $kuotaMenungguDipakai = $mhs
            ? $this->rewardKuotaMenungguDaftar($mhs->id)
            : [Prestasi::KUOTA_UMUM => [], Prestasi::KUOTA_INVENTION => []];

        $kuotaMenunggu = array_map('count', $kuotaMenungguDipakai);

        $kuotaTerpakai = [];
        foreach (Prestasi::KUOTA_MAKS as $grup => $maks) {
            $kuotaTerpakai[$grup] = ($kuota[$grup] ?? 0) + ($kuotaMenunggu[$grup] ?? 0);
        }

        // MK yang sudah dipakai klaim lain (SK 774 poin 4) — dikunci di dropdown
        // modal Ajukan Reward, sama dengan daftar yang dipakai guard server.
        $mkTerpakai = $mhs ? $this->rewardMkTerpakai($mhs->id) : [];

        $isAlumni = $this->hasRole('alumni');

        return view('manajemenmahasiswa::verifikasi.mahasiswa', compact(
            'prestasiData',
            'kuota',
            'kuotaDipakai',
            'kuotaMenunggu',
            'kuotaMenungguDipakai',
            'kuotaTerpakai',
            'mkTerpakai',
            'tab',
            'isAlumni',
        ))->with('layout', $this->resolveLayout());
    }

    // -------------------------------------------------------------------------
    // Mahasiswa View — Data pengajuan milik sendiri
    // -------------------------------------------------------------------------

    private function mahasiswaIndex(Request $request)
    {
        $user = Auth::user();
        $tab  = $request->get('tab', 'prestasi');
        if (!\in_array($tab, ['prestasi', 'riwayat'], true)) {
            $tab = 'prestasi';
        }
        $student =Student::where('user_id', $user->id)->first();
        $mhs = Kemahasiswaan::where('user_id', $user->id)->first();
        $perPage = PerPage::resolve($request, PerPage::TABEL, self::PER_HALAMAN_MAHASISWA);

        // Dipisah per tab & dihalamankan: daftar milik satu mahasiswa bisa
        // panjang, dan sebelumnya seluruhnya dimuat sekaligus tanpa alat bantu.
        // Paginator kosong dibuat lewat query yang pasti tidak cocok, supaya
        // tampilan tetap punya objek paginator meski datanya belum ada.
        $riwayatData = ($student
                ? RiwayatKegiatan::with(['kegiatan', 'verifiedBy', 'buktiFiles'])
                    ->where('student_id', $student->id)
                    ->manualOnly()
                : RiwayatKegiatan::whereRaw('1 = 0'))
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'riwayat_page')
            ->withQueryString();

        $prestasiData = ($mhs
                ? Prestasi::with(['verifiedBy', 'reviewedBy', 'buktiFiles'])
                    ->where('kemahasiswaan_id', $mhs->id)
                : Prestasi::whereRaw('1 = 0'))
            ->orderByDesc('created_at')
            ->paginate($perPage, ['*'], 'prestasi_page')
            ->withQueryString();

        // Rincian dulu, angkanya diturunkan dari situ — supaya "2/2" yang dibaca
        // mahasiswa selalu sama isinya dengan daftar yang menjelaskannya.
        $kuotaDipakai = $mhs
            ? $this->rewardKuotaDipakai($mhs->id)
            : [Prestasi::KUOTA_UMUM => [], Prestasi::KUOTA_INVENTION => []];

        $kuota = array_map('count', $kuotaDipakai);

        // Jatah yang sedang dipesan klaim yang masih menunggu. Ditampilkan
        // terpisah dari yang sudah disetujui — keduanya beda arti bagi mahasiswa
        // — tetapi dijumlahkan saat menentukan masih ada slot atau tidak.
        $kuotaMenungguDipakai = $mhs
            ? $this->rewardKuotaMenungguDaftar($mhs->id)
            : [Prestasi::KUOTA_UMUM => [], Prestasi::KUOTA_INVENTION => []];

        $kuotaMenunggu = array_map('count', $kuotaMenungguDipakai);

        $kuotaTerpakai = [];
        foreach (Prestasi::KUOTA_MAKS as $grup => $maks) {
            $kuotaTerpakai[$grup] = ($kuota[$grup] ?? 0) + ($kuotaMenunggu[$grup] ?? 0);
        }

        // MK yang sudah dipakai klaim lain (SK 774 poin 4) — dikunci di dropdown
        // modal Ajukan Reward, sama dengan daftar yang dipakai guard server.
        $mkTerpakai = $mhs ? $this->rewardMkTerpakai($mhs->id) : [];

        $isAlumni = $this->hasRole('alumni');

        return view('manajemenmahasiswa::verifikasi.mahasiswa', compact(
            'riwayatData',
            'prestasiData',
            'kuota',
            'kuotaDipakai',
            'kuotaMenunggu',
            'kuotaMenungguDipakai',
            'kuotaTerpakai',
            'mkTerpakai',
            'tab',
            'isAlumni',
        ))->with('layout', $this->resolveLayout());
    }

    // -------------------------------------------------------------------------
    // Store Riwayat — Mahasiswa/Pengurus/Alumni ajukan riwayat kegiatan
    // -------------------------------------------------------------------------

    public function storeRiwayat(Request $request)
    {
        if ($this->hasRole('alumni')) {
            return redirect()->back()->with('error', 'Role alumni tidak dapat mengajukan data baru.');
        }

        if ($this->belumTerdaftarSebagaiMahasiswa()) {
            return $this->pesanBelumTerdaftar();
        }

        $request->validate([
            'nama_kegiatan_manual' => 'required|string|max:' . self::MAKS_NAMA,
            'peran_manual'         => 'required|string|max:' . self::MAKS_PERAN,
            // Kegiatan yang belum terjadi tidak punya bukti — tanpa batas ini
            // tahun kegiatan bisa terisi masa depan dan ikut terbawa ke statistik.
            'tanggal_kegiatan'     => 'required|date|before_or_equal:today',
            'bukti_docs'           => 'required|array|size:1',
            'bukti_docs.*'         => 'file|mimes:pdf|max:5120',
        ], array_merge([
            'nama_kegiatan_manual.required'    => 'Nama kegiatan wajib diisi.',
            'nama_kegiatan_manual.string'      => 'Nama kegiatan harus berupa teks.',
            'nama_kegiatan_manual.max'         => 'Nama kegiatan maksimal ' . self::MAKS_NAMA . ' karakter.',
            'peran_manual.required'            => 'Peran wajib diisi.',
            'peran_manual.string'              => 'Peran harus berupa teks.',
            'peran_manual.max'                 => 'Peran maksimal ' . self::MAKS_PERAN . ' karakter.',
            'tanggal_kegiatan.required'        => 'Tanggal kegiatan wajib diisi.',
            'tanggal_kegiatan.date'            => 'Tanggal kegiatan tidak valid.',
            'tanggal_kegiatan.before_or_equal' => 'Tanggal kegiatan tidak boleh melewati hari ini.',
        ], $this->pesanBukti()), ['bukti_docs' => 'bukti kegiatan']);

        $user    = Auth::user();
        $student = $this->ensureStudentRecord($user);

        if ($this->riwayatDuplikat($student->id, $request->nama_kegiatan_manual, $request->tanggal_kegiatan)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Kegiatan dengan nama & tanggal yang sama sudah pernah Anda ajukan. Buka daftar di halaman ini untuk melihat statusnya.');
        }

        // Unggah dulu, simpan belakangan: pengajuan yang berkasnya gagal naik
        // tidak boleh tertinggal di antrean admin tanpa bukti apa pun.
        $berkas = $this->unggahBukti($request, VerifikasiBukti::TYPE_RIWAYAT);

        if ($berkas === null) {
            return redirect()->back()->withInput()->with('error', self::PESAN_UNGGAH_GAGAL);
        }

        $riwayat = RiwayatKegiatan::create([
            'student_id'           => $student->id,
            'kegiatan_id'          => null,
            'peran'                => null,
            'nama_kegiatan_manual' => $request->nama_kegiatan_manual,
            'peran_manual'         => $request->peran_manual,
            'tanggal_kegiatan'     => $request->tanggal_kegiatan,
            'verification_status'  => 'pending',
        ]);

        $this->simpanBukti(VerifikasiBukti::TYPE_RIWAYAT, $riwayat->id, $berkas);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
            ->with('success', 'Riwayat kegiatan berhasil diajukan untuk verifikasi.');
    }

    // -------------------------------------------------------------------------
    // Store Prestasi — Mahasiswa/Pengurus/Alumni ajukan prestasi
    // -------------------------------------------------------------------------

    public function storePrestasi(Request $request)
    {
        if ($this->hasRole('alumni')) {
            return redirect()->back()->with('error', 'Role alumni tidak dapat mengajukan data baru.');
        }

        if ($this->belumTerdaftarSebagaiMahasiswa()) {
            return $this->pesanBelumTerdaftar();
        }

        $request->validate([
            'nama_prestasi' => 'required|string|max:' . self::MAKS_NAMA,
            'tingkat'       => 'required|in:' . implode(',', Prestasi::TINGKAT_LIST),
            // Prestasi yang belum diraih tidak punya sertifikat — lihat catatan
            // yang sama pada tanggal kegiatan.
            'tanggal'       => 'required|date|before_or_equal:today',
            'bukti_docs'    => 'required|array|size:1',
            'bukti_docs.*'  => 'file|mimes:pdf|max:5120',
        ], array_merge([
            'nama_prestasi.required'  => 'Nama prestasi wajib diisi.',
            'nama_prestasi.string'    => 'Nama prestasi harus berupa teks.',
            'nama_prestasi.max'       => 'Nama prestasi maksimal ' . self::MAKS_NAMA . ' karakter.',
            'tingkat.required'        => 'Tingkat wajib dipilih.',
            'tingkat.in'              => 'Tingkat yang dipilih tidak valid.',
            'tanggal.required'        => 'Tanggal prestasi wajib diisi.',
            'tanggal.date'            => 'Tanggal prestasi tidak valid.',
            'tanggal.before_or_equal' => 'Tanggal prestasi tidak boleh melewati hari ini.',
        ], $this->pesanBukti()), ['bukti_docs' => 'bukti kegiatan']);

        $user = Auth::user();

        // Auto-provision mk_kemahasiswaan jika belum ada (untuk pengurus seperti ketua_unit)
        $mhs = Kemahasiswaan::firstOrCreate(
            ['user_id' => $user->id],
            [
                'nama'     => $user->name,
                'nim'      => 'PENGURUS-' . $user->id,
                'angkatan' => (int) date('Y'),
                // PERINGATAN (S-53, 29 Okt 2026): status tak lagi dikelola di Direktori Mahasiswa;
                // diisi hanya karena kolomnya NOT NULL dan Dashboard Analitik masih membacanya.
                'status'   => Kemahasiswaan::STATUS_AKTIF,
            ]
        );

        if ($this->prestasiDuplikat($mhs->id, $request->nama_prestasi, $request->tanggal)) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', 'Prestasi dengan nama & tanggal yang sama sudah pernah Anda ajukan. Buka daftar di halaman ini untuk melihat statusnya.');
        }

        // Unggah dulu, simpan belakangan — lihat catatan pada storeRiwayat().
        $berkas = $this->unggahBukti($request, VerifikasiBukti::TYPE_PRESTASI);

        if ($berkas === null) {
            return redirect()->back()->withInput()->with('error', self::PESAN_UNGGAH_GAGAL);
        }

        $prestasi = Prestasi::create([
            'kemahasiswaan_id'    => $mhs->id,
            'nama_prestasi'       => $request->nama_prestasi,
            'tingkat'             => $request->tingkat,
            'tanggal'             => $request->tanggal,
            'verification_status' => 'pending',
            'claim_status'        => Prestasi::CLAIM_BELUM_AJUKAN,
        ]);

        $this->simpanBukti(VerifikasiBukti::TYPE_PRESTASI, $prestasi->id, $berkas);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
            ->with('success', 'Prestasi berhasil diajukan untuk verifikasi.');
    }

    // -------------------------------------------------------------------------
    // Tarik Pengajuan — pemilik menghapus pengajuannya sendiri selama pending
    //
    // Sebelum ini satu-satunya cara membetulkan salah ketik atau salah berkas
    // adalah menunggu admin menolaknya lebih dulu.
    // -------------------------------------------------------------------------

    public function destroyRiwayat(int $id)
    {
        $riwayat = RiwayatKegiatan::with('student')->findOrFail($id);

        if (!$this->ownsRiwayat($riwayat)) {
            abort(403, 'Anda hanya dapat menarik pengajuan milik sendiri.');
        }

        if ($riwayat->verification_status !== RiwayatKegiatan::VERIF_PENDING) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
                ->with('error', 'Pengajuan yang sudah diverifikasi tidak dapat ditarik.');
        }

        $this->hapusBukti(VerifikasiBukti::TYPE_RIWAYAT, $riwayat->id);
        $riwayat->delete();

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
            ->with('success', 'Pengajuan riwayat kegiatan berhasil ditarik. Anda bisa mengajukannya kembali.');
    }

    public function destroyPrestasi(int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        if (!$this->ownsPrestasi($prestasi)) {
            abort(403, 'Anda hanya dapat menarik pengajuan milik sendiri.');
        }

        if ($prestasi->verification_status !== Prestasi::VERIF_PENDING) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
                ->with('error', 'Pengajuan yang sudah diverifikasi tidak dapat ditarik.');
        }

        $this->hapusBukti(VerifikasiBukti::TYPE_PRESTASI, $prestasi->id);
        $prestasi->delete();

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
            ->with('success', 'Pengajuan prestasi berhasil ditarik. Anda bisa mengajukannya kembali.');
    }

    // -------------------------------------------------------------------------
    // Approve Riwayat
    // -------------------------------------------------------------------------

    public function approveRiwayat(Request $request, int $id)
    {
        $request->validate([
            'verification_note' => 'nullable|string|max:200',
        ], $this->pesanCatatan('verification_note', 200));

        $riwayat = RiwayatKegiatan::with('student')->findOrFail($id);

        // Guard: hanya pengajuan yang masih menunggu yang dapat diverifikasi
        if ($riwayat->verification_status !== 'pending') {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
                ->with('error', 'Riwayat kegiatan ini sudah pernah diverifikasi sebelumnya.');
        }

        // Guard: verifikator tidak boleh memverifikasi pengajuannya sendiri
        if ($this->ownsRiwayat($riwayat)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
                ->with('error', 'Anda tidak dapat memverifikasi riwayat kegiatan yang Anda ajukan sendiri.');
        }

        $riwayat->update([
            'verification_status' => 'approved',
            'verified_by'         => Auth::id(),
            'verified_at'         => now(),
            'verification_note'   => $request->verification_note ?: null,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
            ->with('success', 'Riwayat kegiatan berhasil disetujui.');
    }

    // -------------------------------------------------------------------------
    // Reject Riwayat
    // -------------------------------------------------------------------------

    public function rejectRiwayat(Request $request, int $id)
    {
        $request->validate([
            'verification_note' => 'required|string|max:200',
        ], $this->pesanCatatan('verification_note', 200, 'Alasan penolakan wajib diisi.'));

        $riwayat = RiwayatKegiatan::with('student')->findOrFail($id);

        // Guard: hanya pengajuan yang masih menunggu yang dapat diverifikasi
        if ($riwayat->verification_status !== 'pending') {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
                ->with('error', 'Riwayat kegiatan ini sudah pernah diverifikasi sebelumnya.');
        }

        // Guard: verifikator tidak boleh memverifikasi pengajuannya sendiri
        if ($this->ownsRiwayat($riwayat)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
                ->with('error', 'Anda tidak dapat memverifikasi riwayat kegiatan yang Anda ajukan sendiri.');
        }

        $riwayat->update([
            'verification_status' => 'rejected',
            'verified_by'         => Auth::id(),
            'verified_at'         => now(),
            'verification_note'   => $request->verification_note,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'riwayat'])
            ->with('success', 'Riwayat kegiatan telah ditolak.');
    }

    // -------------------------------------------------------------------------
    // Approve Prestasi
    // -------------------------------------------------------------------------

    public function approvePrestasi(Request $request, int $id)
    {
        $request->validate([
            'verification_note' => 'nullable|string|max:200',
        ], $this->pesanCatatan('verification_note', 200));

        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        // Guard: hanya pengajuan yang masih menunggu yang dapat diverifikasi
        if ($prestasi->verification_status !== Prestasi::VERIF_PENDING) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
                ->with('error', 'Prestasi ini sudah pernah diverifikasi sebelumnya.');
        }

        // Guard: verifikator tidak boleh memverifikasi prestasinya sendiri
        if ($this->ownsPrestasi($prestasi)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
                ->with('error', 'Anda tidak dapat memverifikasi prestasi yang Anda ajukan sendiri.');
        }

        $prestasi->update([
            'verification_status' => 'approved',
            'verified_by'         => Auth::id(),
            'verified_at'         => now(),
            'verification_note'   => $request->verification_note ?: null,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
            ->with('success', 'Prestasi berhasil disetujui.');
    }

    // -------------------------------------------------------------------------
    // Reject Prestasi
    // -------------------------------------------------------------------------

    public function rejectPrestasi(Request $request, int $id)
    {
        $request->validate([
            'verification_note' => 'required|string|max:200',
        ], $this->pesanCatatan('verification_note', 200, 'Alasan penolakan wajib diisi.'));

        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        // Guard: hanya pengajuan yang masih menunggu yang dapat diverifikasi
        if ($prestasi->verification_status !== Prestasi::VERIF_PENDING) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
                ->with('error', 'Prestasi ini sudah pernah diverifikasi sebelumnya.');
        }

        // Guard: verifikator tidak boleh memverifikasi prestasinya sendiri
        if ($this->ownsPrestasi($prestasi)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
                ->with('error', 'Anda tidak dapat memverifikasi prestasi yang Anda ajukan sendiri.');
        }

        $prestasi->update([
            'verification_status' => 'rejected',
            'verified_by'         => Auth::id(),
            'verified_at'         => now(),
            'verification_note'   => $request->verification_note,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.index', ['tab' => 'prestasi'])
            ->with('success', 'Prestasi telah ditolak.');
    }

    // -------------------------------------------------------------------------
    // Ajukan Reward — Mahasiswa pemilik mengajukan reward prestasinya
    // (Request Bu Bellia / B.2 — dasar SK FT 774/2025)
    // -------------------------------------------------------------------------

    public function ajukanReward(Request $request, int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        // Hanya pemilik prestasi yang boleh mengajukan
        if (!$this->ownsPrestasi($prestasi)) {
            abort(403, 'Anda hanya dapat mengajukan reward untuk prestasi milik sendiri.');
        }

        // Guard 1: hanya prestasi yang sudah diverifikasi (approved)
        if ($prestasi->verification_status !== Prestasi::VERIF_APPROVED) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Prestasi harus diverifikasi (disetujui) dulu sebelum bisa diajukan reward.');
        }

        // Guard 2: belum ada pengajuan aktif (boleh ajukan ulang bila sebelumnya ditolak)
        if (!$prestasi->rewardBisaDiajukan()) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Reward prestasi ini sudah diajukan atau sudah disetujui.');
        }

        // Tidak ada guard batas waktu 1 tahun: klaim yang lewat setahun sejak
        // tanggal prestasi tetap diterima, dan mahasiswa tidak diberi tahu.
        // Penandanya hanya tampil bagi admin (Prestasi::rewardTerlambat()), yang
        // berhak menyetujui atau menolaknya.

        $validated = $request->validate([
            'reward_penyelenggara' => 'required|in:' . implode(',', Prestasi::PENYELENGGARA_LIST),
            'reward_capaian'       => 'required|string',
            'reward_is_invention'  => 'nullable|boolean',
        ], [
            'reward_penyelenggara.required' => 'Penyelenggara wajib dipilih.',
            'reward_penyelenggara.in'       => 'Penyelenggara yang dipilih tidak valid.',
            'reward_capaian.required'       => 'Capaian wajib dipilih.',
            'reward_capaian.string'         => 'Capaian yang dipilih tidak valid.',
            'reward_is_invention.boolean'   => 'Isian invention/expo/fair tidak valid.',
        ]);

        $penyelenggara = $validated['reward_penyelenggara'];
        $capaian       = $validated['reward_capaian'];
        // is_invention hanya relevan untuk kategori "lainnya"
        $isInvention   = $penyelenggara === Prestasi::PENYELENGGARA_LAINNYA
            ? $request->boolean('reward_is_invention')
            : false;

        // Validasi capaian harus valid untuk penyelenggara yang dipilih
        if (!\in_array($capaian, Prestasi::CAPAIAN_BY_PENYELENGGARA[$penyelenggara], true)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Kombinasi penyelenggara dan capaian tidak valid.');
        }

        // Guard 3: kuota grup ini sudah habis (lihat Prestasi::KUOTA_MAKS —
        // kelompok tanpa batas tidak pernah tertahan di sini).
        //
        // Klaim yang masih menunggu ikut dihitung memakai jatah. Tanpa itu kuota
        // hanya menahan di meja admin: mahasiswa bisa mengantrekan berapa pun
        // klaim baru, yang semuanya pasti tertahan saat ditinjau satu per satu.
        $grup = Prestasi::tentukanKuotaGrup($penyelenggara, $isInvention);
        $maks = Prestasi::KUOTA_MAKS[$grup];

        $disetujui = $this->rewardKuotaTerpakai($prestasi->kemahasiswaan_id)[$grup] ?? 0;
        $menunggu  = $this->rewardKuotaMenunggu($prestasi->kemahasiswaan_id)[$grup] ?? 0;

        if (Prestasi::kuotaPenuh($grup, $disetujui + $menunggu)) {
            $labelGrup = Prestasi::KUOTA_LABELS[$grup];
            $alasan    = $menunggu > 0
                ? "sudah terpakai atau sedang dipesan pengajuan yang menunggu ({$disetujui} disetujui + {$menunggu} menunggu dari maks {$maks}×)"
                : "sudah habis (maks {$maks}×)";

            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', "Kuota reward {$labelGrup} Anda {$alasan}. Batalkan salah satu pengajuan yang masih menunggu, atau buka \"Aturan & rincian\" di kanan atas tabel untuk melihat prestasi mana yang memakainya.");
        }

        $jatah = Prestasi::hitungJatahReward($penyelenggara, $capaian, $isInvention);

        // Kombinasi yang memang tidak berhak reward (finalis kegiatan invention/
        // expo/fair) — ditolak dengan alasannya, bukan lewat "maksimal 0 MK".
        if ($jatah['jml_mk_max'] === 0) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Finalis pada kegiatan invention/expo/fair tidak mendapat reward (SK 774 poin 2.e–2.f). Hanya juara/medali yang berhak.');
        }

        // Usulan MK: hanya MK kurikulum yang valid, jumlah maks sesuai jatah (SK 774)
        $mkFlat     = Prestasi::mataKuliahFlat();
        $mkValid    = array_keys($mkFlat);
        $mkInput    = array_values((array) $request->input('reward_mk_diajukan', []));
        $taInput    = array_values((array) $request->input('reward_mk_ta', []));

        // Tahun ajaran dikirim sejajar dengan MK-nya (indeks yang sama), jadi
        // dipasangkan dulu sebelum disaring — kalau disaring lebih dulu,
        // posisinya bergeser dan tahun ajaran bisa menempel di MK yang salah.
        // Daftar tahun ajaran dibangun ulang tiap permintaan, jadi semester yang
        // baru dibuka langsung sah tanpa ada yang perlu diperbarui manual.
        $taValid    = array_keys(Prestasi::tahunAjaranList());
        $mkTa       = [];
        foreach ($mkInput as $i => $mk) {
            if (!\in_array($mk, $mkValid, true) || isset($mkTa[$mk])) {
                continue;
            }
            $ta = $taInput[$i] ?? null;
            if (!\in_array($ta, $taValid, true)) {
                return redirect()
                    ->route('manajemenmahasiswa.verifikasi.reward.index')
                    ->with('error', "Tahun ajaran untuk mata kuliah \"{$mk}\" belum diisi atau tidak valid.");
            }
            $mkTa[$mk] = $ta;
        }
        $mkDiajukan = array_keys($mkTa);

        if (empty($mkDiajukan)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Pilih minimal satu mata kuliah yang ingin dinaikkan nilainya sebelum mengajukan reward.');
        }

        // SK 774 poin 4: kenaikan nilai hanya untuk mata kuliah yang berbeda.
        // MK yang sudah disetujui atau sedang dipesan klaim lain tidak boleh
        // diusulkan lagi.
        $mkBentrok = array_values(array_intersect(
            $mkDiajukan,
            $this->rewardMkTerpakai($prestasi->kemahasiswaan_id, $prestasi->id)
        ));

        if (!empty($mkBentrok)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Mata kuliah berikut sudah dipakai di klaim reward Anda yang lain: ' . implode('; ', $mkBentrok) . '. Menurut SK 774 poin 4, kenaikan nilai hanya untuk mata kuliah yang berbeda.');
        }

        if (count($mkDiajukan) > $jatah['jml_mk_max']) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', "Maksimal {$jatah['jml_mk_max']} mata kuliah untuk capaian ini.");
        }

        // Total SKS usulan tidak boleh melebihi plafon SKS jatah (SK 774)
        $totalSks = array_sum(array_map(fn ($mk) => $mkFlat[$mk] ?? 0, $mkDiajukan));
        if ($totalSks > $jatah['sks_max']) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', "Total SKS mata kuliah yang dipilih ({$totalSks} SKS) melebihi batas {$jatah['sks_max']} SKS untuk capaian ini.");
        }

        $prestasi->update([
            'reward_penyelenggara' => $penyelenggara,
            'reward_capaian'       => $capaian,
            'reward_is_invention'  => $isInvention,
            // Dasar aturan dibekukan di sini, satu momen dengan jatah MK/SKS,
            // supaya satu klaim selalu tunduk pada satu SK secara utuh —
            // termasuk bila SK berganti sementara klaim ini masih menunggu.
            'reward_kuota_grup'    => Prestasi::tentukanKuotaGrup($penyelenggara, $isInvention),
            'reward_sk_ref'        => Prestasi::SK_BERLAKU,
            'reward_jml_mk_max'    => $jatah['jml_mk_max'],
            'reward_sks_max'       => $jatah['sks_max'],
            'reward_mk_diajukan'   => $mkDiajukan,
            'reward_mk_ta'         => $mkTa,
            // Bobot SKS ikut dicap: nilainya berasal dari konstanta kurikulum,
            // yang bisa berubah setelah klaim ini diputus.
            'reward_sks_diajukan'  => $totalSks,
            'claim_status'         => Prestasi::CLAIM_DIAJUKAN,
            'claimed_by'           => Auth::id(),
            'claimed_at'           => now(),
            // bersihkan jejak review lama jika ini pengajuan ulang setelah ditolak
            'reward_mk_disetujui'  => null,
            'reward_reviewed_by'   => null,
            'reward_reviewed_at'   => null,
            'reward_note'          => null,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index')
            ->with('success', 'Pengajuan reward berhasil dikirim. Menunggu persetujuan departemen.');
    }

    // -------------------------------------------------------------------------
    // Batalkan Reward — Mahasiswa pemilik membatalkan pengajuan (selama diajukan)
    // -------------------------------------------------------------------------

    public function batalkanReward(int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        if (!$this->ownsPrestasi($prestasi)) {
            abort(403, 'Anda hanya dapat membatalkan pengajuan reward milik sendiri.');
        }

        if (!$prestasi->isRewardDiajukan()) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Hanya pengajuan yang masih menunggu persetujuan yang dapat dibatalkan.');
        }

        $prestasi->update([
            'claim_status'         => Prestasi::CLAIM_BELUM_AJUKAN,
            'claimed_by'           => null,
            'claimed_at'           => null,
            'reward_penyelenggara' => null,
            'reward_capaian'       => null,
            'reward_is_invention'  => false,
            // Cap aturan ikut dilepas: klaim yang sudah dibatalkan tidak boleh
            // menyandang kelompok kuota & nomor SK milik pengajuan yang tak ada.
            'reward_kuota_grup'    => null,
            'reward_sk_ref'        => null,
            'reward_jml_mk_max'    => null,
            'reward_sks_max'       => null,
            'reward_sks_diajukan'  => null,
            'reward_mk_diajukan'   => null,
            'reward_mk_ta'         => null,
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index')
            ->with('success', 'Pengajuan reward berhasil dibatalkan.');
    }

    // -------------------------------------------------------------------------
    // Setujui Reward — Admin/Departemen menyetujui & menetapkan MK
    // -------------------------------------------------------------------------

    public function setujuiReward(Request $request, int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        if (!$prestasi->isRewardDiajukan()) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Hanya pengajuan yang menunggu persetujuan yang dapat disetujui.');
        }

        if ($tolak = $this->tolakTinjauKlaimSendiri($prestasi)) {
            return $tolak;
        }

        $request->validate([
            'reward_note' => 'nullable|string|max:300',
        ], $this->pesanCatatan('reward_note', 300));

        // MK final = usulan mahasiswa (admin hanya melihat, tidak mengubah)
        $mkFinal = implode(', ', $prestasi->reward_mk_diajukan ?? []);
        if ($mkFinal === '') {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Pengajuan ini belum memuat usulan mata kuliah dari mahasiswa, tidak dapat disetujui.');
        }

        // Guard kuota keras — batas kebijakan departemen (Prestasi::KUOTA_MAKS).
        // Batas SK 774 yang lebih ketat hanya diperingatkan di modal Tinjau.
        $grup     = $prestasi->rewardKuotaGrup();
        $maks     = Prestasi::KUOTA_MAKS[$grup];
        $terpakai = $this->rewardKuotaTerpakai($prestasi->kemahasiswaan_id);

        if (Prestasi::kuotaPenuh($grup, $terpakai[$grup] ?? 0)) {
            $labelGrup = Prestasi::KUOTA_LABELS[$grup];
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', "Kuota reward {$labelGrup} mahasiswa ini sudah habis (maks {$maks}×). Pengajuan tidak dapat disetujui.");
        }

        // SK 774 poin 4 (MK berbeda) — dicek ulang terhadap klaim yang sudah
        // disetujui, karena klaim lama sempat lolos sebelum guard pengajuan ada.
        $mkBentrok = array_values(array_intersect(
            $prestasi->reward_mk_diajukan ?? [],
            $this->rewardMkTerpakai($prestasi->kemahasiswaan_id, $prestasi->id, [Prestasi::CLAIM_DISETUJUI])
        ));

        if (!empty($mkBentrok)) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Mata kuliah ' . implode('; ', $mkBentrok) . ' sudah dinaikkan lewat klaim lain milik mahasiswa ini (SK 774 poin 4: mata kuliah harus berbeda). Tolak pengajuan ini agar mahasiswa mengajukan ulang dengan mata kuliah lain.');
        }

        $prestasi->update([
            'claim_status'        => Prestasi::CLAIM_DISETUJUI,
            'reward_mk_disetujui' => $mkFinal,
            'reward_note'         => $request->reward_note ?: null,
            'reward_reviewed_by'  => Auth::id(),
            'reward_reviewed_at'  => now(),
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index')
            ->with('success', 'Pengajuan reward disetujui.');
    }

    // -------------------------------------------------------------------------
    // Tolak Reward — Admin/Departemen menolak pengajuan dengan alasan
    // -------------------------------------------------------------------------

    public function tolakReward(Request $request, int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        if (!$prestasi->isRewardDiajukan()) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index')
                ->with('error', 'Hanya pengajuan yang menunggu persetujuan yang dapat ditolak.');
        }

        if ($tolak = $this->tolakTinjauKlaimSendiri($prestasi)) {
            return $tolak;
        }

        $request->validate([
            'reward_note' => 'required|string|max:300',
        ], $this->pesanCatatan('reward_note', 300, 'Alasan penolakan wajib diisi.'));

        $prestasi->update([
            'claim_status'       => Prestasi::CLAIM_DITOLAK,
            'reward_note'=> $request->reward_note,
            'reward_reviewed_by' => Auth::id(),
            'reward_reviewed_at' => now(),
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index')
            ->with('success', 'Pengajuan reward ditolak.');
    }

    // -------------------------------------------------------------------------
    // Batalkan Persetujuan Reward — admin membatalkan reward yg sudah disetujui
    // (mis. Fakultas menolak menaikkan nilai). Jadi DITOLAK + alasan, kuota balik.
    // -------------------------------------------------------------------------

    public function batalkanPersetujuanReward(Request $request, int $id)
    {
        $prestasi = Prestasi::with('kemahasiswaan')->findOrFail($id);

        if (!$prestasi->isRewardDisetujui()) {
            return redirect()
                ->route('manajemenmahasiswa.verifikasi.reward.index', ['reward' => 'disetujui'])
                ->with('error', 'Hanya reward yang sudah disetujui yang dapat dibatalkan.');
        }

        if ($tolak = $this->tolakTinjauKlaimSendiri($prestasi)) {
            return $tolak;
        }

        $request->validate([
            'reward_note' => 'required|string|max:300',
        ], $this->pesanCatatan('reward_note', 300, 'Alasan pembatalan wajib diisi.'));

        $prestasi->update([
            'claim_status'       => Prestasi::CLAIM_DITOLAK,
            // MK yang pernah ditetapkan ikut dilepas: klaim yang batal tidak boleh
            // tetap memajang "MK disetujui" bersebelahan dengan lencana Ditolak.
            'reward_mk_disetujui' => null,
            'reward_note'        => $request->reward_note,
            'reward_reviewed_by' => Auth::id(),
            'reward_reviewed_at' => now(),
        ]);

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index', ['reward' => 'ditolak'])
            ->with('success', 'Persetujuan reward dibatalkan. Status diubah menjadi ditolak & kuota mahasiswa dikembalikan.');
    }

    // -------------------------------------------------------------------------
    // Helper — Cek apakah prestasi milik user yang sedang login
    // -------------------------------------------------------------------------

    private function ownsPrestasi(Prestasi $prestasi): bool
    {
        return $prestasi->kemahasiswaan
            && $prestasi->kemahasiswaan->user_id === Auth::id();
    }

    // -------------------------------------------------------------------------
    // Helper — Cek apakah riwayat kegiatan milik user yang sedang login
    // -------------------------------------------------------------------------

    private function ownsRiwayat(RiwayatKegiatan $riwayat): bool
    {
        return $riwayat->student
            && $riwayat->student->user_id === Auth::id();
    }

    // -------------------------------------------------------------------------
    // Helper — Kuota reward terpakai (disetujui) untuk satu mahasiswa
    // -------------------------------------------------------------------------

    /**
     * Klaim yang memakan kuota, per grup — selalu kedua grup ada kuncinya.
     *
     * Dipakai halaman mahasiswa untuk merinci angka kuotanya sendiri. Sengaja
     * lewat rewardKuotaMap(): daftar & jumlahnya lahir dari baris yang sama,
     * jadi rincian yang dibaca mahasiswa tidak mungkin berbeda dari angka yang
     * dipakai guard saat admin menyetujui.
     */
    private function rewardKuotaDipakai(int $kemahasiswaanId): array
    {
        $map = $this->rewardKuotaMap([$kemahasiswaanId])[$kemahasiswaanId] ?? [];

        return [
            Prestasi::KUOTA_UMUM      => $map[Prestasi::KUOTA_UMUM] ?? [],
            Prestasi::KUOTA_INVENTION => $map[Prestasi::KUOTA_INVENTION] ?? [],
        ];
    }

    private function rewardKuotaTerpakai(int $kemahasiswaanId): array
    {
        return array_map('count', $this->rewardKuotaDipakai($kemahasiswaanId));
    }

    /**
     * Klaim yang sedang menunggu persetujuan, per grup — jatah yang sudah dipesan.
     *
     * Belum memakan kuota secara resmi, tetapi sudah mengunci slotnya: menyetujui
     * lebih banyak dari maks tidak mungkin, jadi pengajuan berikutnya ditahan di
     * depan alih-alih menumpuk di antrean admin sebagai pekerjaan yang pasti
     * berakhir ditolak.
     */
    private function rewardKuotaMenungguDaftar(int $kemahasiswaanId): array
    {
        $daftar = [Prestasi::KUOTA_UMUM => [], Prestasi::KUOTA_INVENTION => []];

        $rows = Prestasi::rewardDiajukan()
            ->where('kemahasiswaan_id', $kemahasiswaanId)
            ->orderBy('claimed_at')
            ->get(['id', 'nama_prestasi', 'claimed_at', 'reward_kuota_grup', 'reward_penyelenggara', 'reward_is_invention']);

        foreach ($rows as $r) {
            $daftar[$r->rewardKuotaGrup()][] = [
                'id'      => $r->id,
                'nama'    => $r->nama_prestasi,
                'tanggal' => $r->claimed_at?->translatedFormat('d M Y'),
            ];
        }

        return $daftar;
    }

    /** Sama seperti rewardKuotaTerpakai(): angkanya diturunkan dari daftarnya. */
    private function rewardKuotaMenunggu(int $kemahasiswaanId): array
    {
        return array_map('count', $this->rewardKuotaMenungguDaftar($kemahasiswaanId));
    }

    /**
     * Mata kuliah yang sudah dipakai klaim reward lain milik satu mahasiswa.
     *
     * SK 774 poin 4 mensyaratkan mata kuliah yang berbeda, dan berlaku lintas
     * kelompok kuota: MK yang nilainya sudah dinaikkan tidak dinaikkan lagi.
     * Sumbernya reward_mk_diajukan — admin tidak bisa mengubah usulan MK, jadi
     * isinya sama dengan MK yang disetujui. Klaim ditolak tidak dihitung.
     *
     * @return string[]
     */
    private function rewardMkTerpakai(
        int $kemahasiswaanId,
        ?int $kecualiId = null,
        array $status = [Prestasi::CLAIM_DISETUJUI, Prestasi::CLAIM_DIAJUKAN]
    ): array {
        return Prestasi::where('kemahasiswaan_id', $kemahasiswaanId)
            ->whereIn('claim_status', $status)
            ->when($kecualiId, fn ($q) => $q->where('id', '!=', $kecualiId))
            ->get(['id', 'reward_mk_diajukan'])
            ->flatMap(fn ($r) => $r->reward_mk_diajukan ?? [])
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Verifikator tidak boleh memutus klaim reward miliknya sendiri.
     *
     * Penjaga yang sama sudah ada pada verifikasi prestasi & riwayat; tanpa ini
     * seorang admin yang prestasinya disetujui rekannya bisa menyetujui sendiri
     * kenaikan nilai mata kuliahnya.
     */
    private function tolakTinjauKlaimSendiri(Prestasi $prestasi)
    {
        if (!$this->ownsPrestasi($prestasi)) {
            return null;
        }

        return redirect()
            ->route('manajemenmahasiswa.verifikasi.reward.index')
            ->with('error', 'Anda tidak dapat meninjau klaim reward yang Anda ajukan sendiri. Mintakan ke verifikator lain.');
    }

    // -------------------------------------------------------------------------
    // Helper — Peta kuota terpakai untuk banyak mahasiswa sekaligus (admin view)
    // -------------------------------------------------------------------------

    /**
     * Peta klaim yang sudah memakan kuota reward, per mahasiswa & per grup.
     *
     * Sengaja menyimpan barisnya, bukan hanya jumlahnya: modal Tinjau perlu
     * menunjukkan klaim mana yang memakai kuota, supaya angka "2/2" bisa
     * diperiksa dan admin tahu klaim mana yang harus dibatalkan bila keliru.
     * Jumlahnya tinggal count(). Tetap satu query untuk seluruh halaman.
     */
    private function rewardKuotaMap(array $kemahasiswaanIds): array
    {
        if (empty($kemahasiswaanIds)) {
            return [];
        }

        $rows = Prestasi::rewardDisetujui()
            ->whereIn('kemahasiswaan_id', $kemahasiswaanIds)
            ->orderBy('reward_reviewed_at')
            ->get([
                'id',
                'kemahasiswaan_id',
                'nama_prestasi',
                'reward_kuota_grup',
                'reward_penyelenggara',
                'reward_is_invention',
                'reward_mk_diajukan',
                'reward_mk_disetujui',
                'reward_reviewed_at',
            ]);

        $map = [];
        foreach ($rows as $r) {
            // Kelompok yang dibekukan saat pengajuan — bukan dihitung ulang,
            // supaya daftar ini tidak berubah isinya saat SK berganti.
            $grup = $r->rewardKuotaGrup();

            // MK final tetap teks di reward_mk_disetujui — itu yang diputus admin.
            // Bentuk daftarnya hanya dipakai bila keduanya memang identik: nama MK
            // bisa memuat koma ("Switching, Routing dan Jaringan Nirkabel"), jadi
            // teks itu tidak boleh dipecah sendiri di sisi tampilan.
            $mkList = $r->reward_mk_diajukan ?? [];
            if (implode(', ', $mkList) !== (string) $r->reward_mk_disetujui) {
                $mkList = [];
            }

            $map[$r->kemahasiswaan_id][$grup][] = [
                'id'      => $r->id,
                'nama'    => $r->nama_prestasi,
                'mk'      => $r->reward_mk_disetujui,
                'mk_list' => $mkList,
                'tanggal' => $r->reward_reviewed_at?->translatedFormat('d M Y'),
            ];
        }

        return $map;
    }


    // -------------------------------------------------------------------------
    // Helper — Berkas bukti
    // -------------------------------------------------------------------------

    /**
     * Unggah berkas bukti ke Supabase, sebelum baris pengajuan dibuat.
     *
     * Mengembalikan null bila ada satu saja berkas yang gagal naik; pemanggil
     * wajib membatalkan pengajuannya. Perilaku lama menelan kegagalan diam-diam:
     * pengajuan tetap tersimpan, mahasiswa tetap menerima notifikasi hijau, dan
     * barisnya sampai ke antrean admin tanpa berkas apa pun — beberapa di
     * antaranya bahkan sudah terlanjur disetujui tanpa bukti.
     *
     * Hanya melayani bukti_docs. Slot bukti_images lama ikut dihapus karena
     * aturan validasinya sudah tidak ada, sehingga jalur itu menerima berkas
     * jenis & ukuran apa pun.
     *
     * @return list<array{nama_file:string,path_file:string,tipe_file:string}>|null
     */
    private function unggahBukti(Request $request, string $type): ?array
    {
        $supabase = app(SupabaseStorage::class);
        $berkas   = [];

        foreach ((array) $request->file('bukti_docs', []) as $file) {
            $path = $supabase->upload($file, 'mk_verifikasi/' . $type . '/docs');

            if (!$path) {
                // Bersihkan berkas yang sempat naik agar tidak jadi sampah di bucket
                foreach ($berkas as $sudah) {
                    $supabase->delete($sudah['path_file']);
                }

                return null;
            }

            $berkas[] = [
                'nama_file' => $file->getClientOriginalName(),
                'path_file' => $path,
                'tipe_file' => VerifikasiBukti::TIPE_DOCUMENT,
            ];
        }

        return $berkas;
    }

    /**
     * @param list<array{nama_file:string,path_file:string,tipe_file:string}> $berkas
     */
    private function simpanBukti(string $type, int $parentId, array $berkas): void
    {
        foreach ($berkas as $b) {
            VerifikasiBukti::create($b + [
                'bukti_type' => $type,
                'bukti_id'   => $parentId,
            ]);
        }
    }

    /** Hapus berkas bukti sebuah pengajuan, dari basis data maupun dari bucket. */
    private function hapusBukti(string $type, int $parentId): void
    {
        $supabase = app(SupabaseStorage::class);

        $rows = VerifikasiBukti::where('bukti_type', $type)
            ->where('bukti_id', $parentId)
            ->get();

        foreach ($rows as $row) {
            $supabase->delete($row->path_file);
            $row->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Helper — Deteksi pengajuan kembar
    //
    // Nama + tanggal yang sama dari orang yang sama hampir selalu berarti kiriman
    // ulang, bukan dua kegiatan berbeda. Yang sudah ditolak sengaja tidak
    // dihitung: mengajukan ulang setelah ditolak memang alurnya.
    // -------------------------------------------------------------------------

    private function riwayatDuplikat(int $studentId, string $nama, string $tanggal): bool
    {
        return RiwayatKegiatan::where('student_id', $studentId)
            ->manualOnly()
            ->whereIn('verification_status', [RiwayatKegiatan::VERIF_PENDING, RiwayatKegiatan::VERIF_APPROVED])
            ->whereRaw('lower(nama_kegiatan_manual) = ?', [mb_strtolower(trim($nama))])
            ->whereDate('tanggal_kegiatan', $tanggal)
            ->exists();
    }

    private function prestasiDuplikat(int $kemahasiswaanId, string $nama, string $tanggal): bool
    {
        return Prestasi::where('kemahasiswaan_id', $kemahasiswaanId)
            ->whereIn('verification_status', [Prestasi::VERIF_PENDING, Prestasi::VERIF_APPROVED])
            ->whereRaw('lower(nama_prestasi) = ?', [mb_strtolower(trim($nama))])
            ->whereDate('tanggal', $tanggal)
            ->exists();
    }
}
