<?php

namespace Modules\BankSoal\Http\Controllers\BS;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\BankSoal\Models\MataKuliah;
use Modules\BankSoal\Models\Pertanyaan;
use Modules\BankSoal\Models\RpsDetail;
use Modules\BankSoal\Services\Komprehensif\PeriodeStatusService;
use Modules\BankSoal\Services\RpsService;

class DashboardController extends Controller
{
    public function __construct(private PeriodeStatusService $periodeStatusService) {}

    public function gpmNotifications(): JsonResponse
    {
        $items = collect();

        $bankSoal = DB::table('bs_mata_kuliah')
            ->join('bs_pertanyaan', 'bs_mata_kuliah.id', '=', 'bs_pertanyaan.mk_id')
            ->where('bs_pertanyaan.status', 'diajukan')
            ->select('bs_mata_kuliah.id as mk_id', 'bs_mata_kuliah.kode as mk_kode', 'bs_mata_kuliah.nama as mk_nama')
            ->groupBy('bs_mata_kuliah.id', 'bs_mata_kuliah.kode', 'bs_mata_kuliah.nama')
            ->orderBy('bs_mata_kuliah.nama')
            ->take(5)
            ->get();

        foreach ($bankSoal as $item) {
            $items->push([
                'id' => 'bank-soal-'.$item->mk_id,
                'title' => 'Bank Soal · Menunggu Validasi',
                'description' => $item->mk_nama.' ('.$item->mk_kode.')',
                'time' => 'Perlu direview',
                'url' => route('banksoal.soal.gpm.validasi-bank-soal'),
            ]);
        }

        $rpsService = app(RpsService::class);
        $rpsItems = collect($rpsService->getDiajukan(5)->items())
            ->map(fn ($item) => ['item' => $item, 'type' => 'Menunggu Validasi'])
            ->merge(collect($rpsService->getRevisi(5)->items())
                ->map(fn ($item) => ['item' => $item, 'type' => 'Menunggu Revisi']))
            ->take(5);

        foreach ($rpsItems as $entry) {
            $item = $entry['item'];
            $items->push([
                'id' => 'rps-'.$item->id,
                'title' => 'RPS · '.$entry['type'],
                'description' => ($item->mataKuliah?->nama ?? 'Mata kuliah').' ('.($item->mataKuliah?->kode ?? '-').')',
                'time' => 'Perlu direview',
                'url' => route('banksoal.rps.gpm.validasi-rps.review', $item->id),
            ]);
        }

        return response()->json(['notifications' => $items->take(10)->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function dosenNotifications(): JsonResponse
    {
        $user = Auth::user();
        $items = collect();

        $bankSoal = DB::table('bs_mata_kuliah as mk')
            ->join('bs_dosen_pengampu_mk as dpm', 'mk.id', '=', 'dpm.mk_id')
            ->join('bs_pertanyaan as soal', 'mk.id', '=', 'soal.mk_id')
            ->where('dpm.user_id', $user->id)
            ->whereIn('soal.status', ['diajukan', 'revisi'])
            ->select('mk.id as mk_id', 'mk.kode as mk_kode', 'mk.nama as mk_nama', 'soal.status')
            ->selectRaw('COUNT(soal.id) as jumlah_soal')
            ->groupBy('mk.id', 'mk.kode', 'mk.nama', 'soal.status')
            ->orderBy('mk.nama')
            ->take(10)
            ->get();

        foreach ($bankSoal as $item) {
            $status = $item->status === 'revisi' ? 'Perlu Revisi' : 'Menunggu Validasi';
            $items->push([
                'id' => 'bank-soal-'.$item->mk_id.'-'.$item->status,
                'title' => 'Bank Soal · '.$status,
                'description' => $item->mk_nama.' ('.$item->mk_kode.') · '.$item->jumlah_soal.' soal',
                'time' => 'Status terbaru',
                'url' => route('banksoal.soal.dosen.index', [
                    'mk_id' => $item->mk_id,
                    'status' => $item->status,
                ]),
            ]);
        }

        $rpsItems = RpsDetail::with(['mataKuliah', 'dosens'])
            ->whereIn('status', ['diajukan', 'revisi'])
            ->where(function ($query) use ($user) {
                $query->whereHas('dosens', fn ($relation) => $relation->where('users.id', $user->id))
                    ->orWhereHas('mataKuliah.dosenPengampu', fn ($relation) => $relation->where('user_id', $user->id));
            })
            ->orderByDesc('updated_at')
            ->take(10)
            ->get();

        foreach ($rpsItems as $item) {
            $status = $item->status instanceof \BackedEnum ? $item->status->value : (string) $item->status;
            $items->push([
                'id' => 'rps-'.$item->id,
                'title' => 'RPS · '.($status === 'revisi' ? 'Perlu Revisi' : 'Menunggu Validasi'),
                'description' => ($item->mataKuliah?->nama ?? 'Mata kuliah').' ('.($item->mataKuliah?->kode ?? '-').')',
                'time' => 'Status terbaru',
                'url' => $status === 'revisi'
                    ? route('banksoal.rps.dosen.edit', $item->id)
                    : route('banksoal.rps.dosen.preview', $item->id),
            ]);
        }

        return response()->json(['notifications' => $items->take(10)->values()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function index()
    {
        $user = Auth::user();
        $roles = $user->roles->pluck('name');

        // =====================================================================
        // FIX: Cek permission SEBELUM routing berdasarkan role.
        //
        // SEBELUM (BUG):
        //   Controller hanya cek role. User dengan role 'dosen' SELALU
        //   bisa akses dashboard Bank Soal, meskipun permission
        //   banksoal.view sudah dicabut oleh superadmin.
        //
        // SESUDAH (FIX):
        //   Cek banksoal.view dulu. Jika tidak punya → 403.
        //   Superadmin di-bypass otomatis oleh hasPermissionTo().
        // =====================================================================
        if (! $user->can('banksoal.view')) {
            abort(403, 'Anda tidak memiliki izin akses ke modul Bank Soal (banksoal.view).');
        }

        // Superadmin & Admin
        if ($roles->intersect(['superadmin', 'admin', 'admin_banksoal'])->isNotEmpty()) {

            // ── Zona C: Status Periode Aktif ──────────────────────────────────────
            $this->periodeStatusService->sync();

            // Zona C: Status Periode Aktif (date-guarded agar status stale tidak tampil)
            $today = now()->toDateString();

            $periodeAktif = DB::table('bs_periode_ujians')
                ->where('status', 'aktif')
                ->whereNull('deleted_at')
                ->where('tanggal_mulai', '<=', $today)
                ->where(function ($query) use ($today) {
                    $query->where(function ($query) use ($today) {
                        $query->whereNotNull('tanggal_selesai_ujian')
                            ->where('tanggal_selesai_ujian', '>=', $today);
                    })->orWhere(function ($query) use ($today) {
                        $query->whereNull('tanggal_selesai_ujian')
                            ->where('tanggal_selesai', '>=', $today);
                    });
                })
                ->first();

            $statPendaftar = null;
            if ($periodeAktif) {
                $statPendaftar = DB::table('bs_pendaftar_ujians')
                    ->where('periode_ujian_id', $periodeAktif->id)
                    ->whereNull('deleted_at')
                    ->selectRaw("
                        COUNT(*) as total,
                        SUM(CASE WHEN status_pendaftaran = 'pending'  THEN 1 ELSE 0 END) as pending,
                        SUM(CASE WHEN status_pendaftaran = 'approved' THEN 1 ELSE 0 END) as approved,
                        SUM(CASE WHEN status_pendaftaran = 'rejected' THEN 1 ELSE 0 END) as rejected
                    ")
                    ->first();
            }

            $sesiOngoing = DB::table('bs_kompre_session')->where('status', 'ongoing')->count();

            // ── Zona D: Filter Periode ────────────────────────────────────────────
            $semuaPeriode = DB::table('bs_periode_ujians')
                ->whereNull('deleted_at')
                ->orderByDesc('tanggal_mulai')
                ->select('id', 'nama_periode', 'status')
                ->get();

            // Ambil array periode_id dari request, bersihkan dari nilai null/kosong, dan casting ke integer
            $periodeIdFilters = request()->get('periode_id', []);
            if (! is_array($periodeIdFilters)) {
                $periodeIdFilters = $periodeIdFilters ? [$periodeIdFilters] : [];
            }
            $periodeIdFilters = array_filter(array_map('intval', $periodeIdFilters));

            // Closure reusable: sisipkan JOIN jadwal + WHERE IN periode ke query
            $withPeriode = function ($query) use ($periodeIdFilters) {
                $query->join('bs_jadwal_ujians', 'bs_kompre_session.jadwal_id', '=', 'bs_jadwal_ujians.id');
                if (! empty($periodeIdFilters)) {
                    $query->whereIn('bs_jadwal_ujians.periode_ujian_id', $periodeIdFilters);
                }

                return $query;
            };

            // ── Zona D: Analitik CBT ──────────────────────────────────────────────
            // Subquery nilai tertinggi per mahasiswa (identitas NIM, termasuk peserta historis)
            $participantIdentity = 'COALESCE(bs_pendaftar_ujians.nim, students.student_number)';

            $userScoresSubquery = $withPeriode(
                DB::table('bs_kompre_session')
                    ->leftJoin('bs_pendaftar_ujians', 'bs_pendaftar_ujians.id', '=', 'bs_kompre_session.pendaftar_ujian_id')
                    ->leftJoin('students', 'students.user_id', '=', 'bs_kompre_session.user_id')
                    ->where('bs_kompre_session.status', 'finished')
                    ->whereRaw("{$participantIdentity} IS NOT NULL")
            )
                ->selectRaw("
                    {$participantIdentity} as participant_key,
                    MAX(bs_kompre_session.score) as max_score,
                    MAX(CASE WHEN bs_kompre_session.lulus THEN 1 ELSE 0 END) as pernah_lulus
                ")
                ->groupByRaw($participantIdentity);

            $cbtStats = DB::query()->fromSub($userScoresSubquery, 'user_scores')
                ->selectRaw('
                    COUNT(*) as total_users,
                    SUM(CASE WHEN pernah_lulus = 1 THEN 1 ELSE 0 END) as lulus,
                    SUM(CASE WHEN pernah_lulus = 0 THEN 1 ELSE 0 END) as tidak_lulus,
                    ROUND(AVG(max_score)::numeric, 1) as rata_rata
                ')
                ->first();

            $cbTotalPeserta = (int) ($cbtStats->total_users ?? 0);
            $cbtRataRata = $cbTotalPeserta > 0 ? $cbtStats->rata_rata : 0;
            $cbtLulus = (int) ($cbtStats->lulus ?? 0);
            $cbtTidakLulus = (int) ($cbtStats->tidak_lulus ?? 0);

            $cplStats = $withPeriode(
                DB::table('bs_kompre_jawaban')
                    ->join('bs_kompre_session', 'bs_kompre_jawaban.kompre_session_id', '=', 'bs_kompre_session.id')
                    ->where('bs_kompre_session.status', 'finished')
            )->join('bs_pertanyaan', 'bs_kompre_jawaban.pertanyaan_id', '=', 'bs_pertanyaan.id')
                ->join('bs_cpl', 'bs_pertanyaan.cpl_id', '=', 'bs_cpl.id')
                ->leftJoin('bs_jawaban', 'bs_kompre_jawaban.jawaban_dipilih', '=', 'bs_jawaban.id')
                ->selectRaw('bs_cpl.id, bs_cpl.kode as cpl_kode, bs_cpl.deskripsi, COUNT(*) as total, SUM(CASE WHEN bs_jawaban.is_benar = true THEN 1 ELSE 0 END) as benar')
                ->groupBy('bs_cpl.id', 'bs_cpl.kode', 'bs_cpl.deskripsi')
                ->orderBy('bs_cpl.kode')
                ->get()
                ->map(fn ($r) => [
                    'cpl_kode' => preg_replace('/^CPL-0*/', 'CPL ', $r->cpl_kode),
                    'deskripsi' => $r->deskripsi,
                    'total' => (int) $r->total,
                    'benar' => (int) $r->benar,
                    'persentase' => $r->total > 0 ? round(($r->benar / $r->total) * 100, 1) : 0,
                ]);

            // Hasil import tidak memiliki baris jawaban; ambil agregat CPL dari cpl_scores.
            $importCplStats = $withPeriode(
                DB::table('bs_kompre_session')
                    ->where('bs_kompre_session.status', 'finished')
                    ->whereIn('bs_kompre_session.source', ['import_legacy', 'import_template'])
                    ->whereNotNull('bs_kompre_session.cpl_scores')
                    ->whereNotExists(function ($query) {
                        $query->select(DB::raw(1))
                            ->from('bs_kompre_jawaban')
                            ->whereColumn('bs_kompre_jawaban.kompre_session_id', 'bs_kompre_session.id');
                    })
            )
                ->select('bs_kompre_session.cpl_scores')
                ->get()
                ->flatMap(function ($row) {
                    $scores = json_decode((string) $row->cpl_scores, true);

                    return collect(is_array($scores) ? $scores : [])->map(fn ($cpl) => [
                        'kode' => $cpl['kode'] ?? null,
                        'deskripsi' => $cpl['deskripsi'] ?? '',
                        'benar' => (int) ($cpl['benar'] ?? 0),
                        'total' => (int) ($cpl['total'] ?? 0),
                    ]);
                })
                ->filter(fn ($cpl) => ! empty($cpl['kode']) && $cpl['total'] > 0)
                ->groupBy('kode')
                ->map(fn ($items, $kode) => [
                    'kode' => $kode,
                    'deskripsi' => $items->first()['deskripsi'] ?? '',
                    'benar' => $items->sum('benar'),
                    'total' => $items->sum('total'),
                ]);

            if ($importCplStats->isNotEmpty()) {
                $mergedCplStats = collect($cplStats)->keyBy('cpl_kode');

                foreach ($importCplStats as $kode => $stat) {
                    $label = preg_replace('/^CPL-0*/', 'CPL ', $kode);
                    $existing = $mergedCplStats->get($label, [
                        'cpl_kode' => $label,
                        'deskripsi' => $stat['deskripsi'] ?? '',
                        'total' => 0,
                        'benar' => 0,
                    ]);

                    $total = (int) $existing['total'] + (int) $stat['total'];
                    $benar = (int) $existing['benar'] + (int) $stat['benar'];

                    $mergedCplStats->put($label, [
                        'cpl_kode' => $label,
                        'deskripsi' => $existing['deskripsi'] ?: ($stat['deskripsi'] ?? ''),
                        'total' => $total,
                        'benar' => $benar,
                        'persentase' => $total > 0 ? round($benar / $total * 100, 1) : 0,
                    ]);
                }

                $cplStats = $mergedCplStats
                    ->sortBy(fn ($stat) => (int) preg_replace('/\D/', '', $stat['cpl_kode']))
                    ->values();
            }

            $kesalahanPerSoal = $withPeriode(
                DB::table('bs_kompre_jawaban')
                    ->join('bs_kompre_session', 'bs_kompre_jawaban.kompre_session_id', '=', 'bs_kompre_session.id')
                    ->where('bs_kompre_session.status', 'finished')
            )->join('bs_pertanyaan', 'bs_kompre_jawaban.pertanyaan_id', '=', 'bs_pertanyaan.id')
                ->join('bs_cpl', 'bs_pertanyaan.cpl_id', '=', 'bs_cpl.id')
                ->leftJoin('bs_jawaban', 'bs_kompre_jawaban.jawaban_dipilih', '=', 'bs_jawaban.id')
                ->where(fn ($q) => $q->whereNull('bs_jawaban.id')->orWhere('bs_jawaban.is_benar', false))
                ->selectRaw('bs_kompre_jawaban.pertanyaan_id, bs_pertanyaan.soal, bs_cpl.kode as cpl_kode, COUNT(*) as salah_count')
                ->groupBy('bs_kompre_jawaban.pertanyaan_id', 'bs_pertanyaan.soal', 'bs_cpl.kode')
                ->orderByDesc('salah_count')
                ->limit(5)
                ->get();

            // ── Zona E: Tambahan Statistik (Distribusi) ────────────────────────────────
            $soalDisetujui = DB::table('bs_pertanyaan')->where('status', 'disetujui')->count();

            // Distribusi per CPL
            $distCpl = DB::table('bs_pertanyaan')
                ->whereNotNull('bs_pertanyaan.cpl_id')
                ->join('bs_cpl', 'bs_pertanyaan.cpl_id', '=', 'bs_cpl.id')
                ->select('bs_cpl.kode as label', DB::raw('count(*) as total'))
                ->groupBy('bs_cpl.id', 'bs_cpl.kode')
                ->orderBy('bs_cpl.kode', 'asc')
                ->get()
                ->map(function ($item) {
                    $item->label = preg_replace('/^CPL-0*/', 'CPL ', $item->label);

                    return $item;
                });

            // Distribusi per Mata Kuliah
            $distMk = DB::table('bs_pertanyaan')
                ->join('bs_mata_kuliah', 'bs_pertanyaan.mk_id', '=', 'bs_mata_kuliah.id')
                ->select('bs_mata_kuliah.nama as label', DB::raw('count(*) as total'))
                ->groupBy('bs_mata_kuliah.id', 'bs_mata_kuliah.nama')
                ->orderByDesc('total')
                ->get();

            // Distribusi Kesulitan
            $rawKesulitan = DB::table('bs_pertanyaan')
                ->select('kesulitan', DB::raw('count(*) as total'))
                ->groupBy('kesulitan')
                ->pluck('total', 'kesulitan')
                ->toArray();

            $distKesulitan = [
                'Easy' => $rawKesulitan['easy'] ?? 0,
                'Intermediate' => $rawKesulitan['intermediate'] ?? 0,
                'Advanced' => $rawKesulitan['advanced'] ?? 0,
            ];

            $jumlahSesi = DB::table('bs_kompre_session')->count();
            $ujianSelesai = DB::table('bs_kompre_session')->where('status', 'finished')->count();

            return view('banksoal::dashboard.admin', compact(
                'periodeAktif', 'statPendaftar', 'sesiOngoing',
                'semuaPeriode', 'periodeIdFilters',
                'cbTotalPeserta', 'cbtRataRata', 'cbtLulus', 'cbtTidakLulus',
                'cplStats', 'kesalahanPerSoal',
                'soalDisetujui', 'distCpl', 'distMk', 'distKesulitan',
                'jumlahSesi', 'ujianSelesai'
            ));
        }

        // GPM (Hanya jika sesi GPM aktif via switcher)
        if ($roles->contains('gpm') && session('active_banksoal_role') === 'gpm') {
            // 1. Ambil Antrean Bank Soal (Mata kuliah yang belum direview)
            $prioritasBankSoal = DB::table('bs_mata_kuliah')
                ->join('bs_pertanyaan', 'bs_mata_kuliah.id', '=', 'bs_pertanyaan.mk_id')
                ->where('bs_pertanyaan.status', 'diajukan')
                ->select(
                    'bs_mata_kuliah.id as mk_id',
                    'bs_mata_kuliah.kode as mk_kode',
                    'bs_mata_kuliah.nama as mk_nama',
                    DB::raw("'Bank Soal' as tipe_dokumen"),
                    DB::raw('null as rps_id'),
                    DB::raw('null as status'),
                    DB::raw('null as dosens_list')
                )
                ->groupBy('bs_mata_kuliah.id', 'bs_mata_kuliah.kode', 'bs_mata_kuliah.nama')
                ->take(5)
                ->get();

            // 2. Ambil RPS yang sedang dalam pengajuan (DIAJUKAN) dan revisi (REVISI)
            $rpsService = app(RpsService::class);
            $rpsDiajukan = $rpsService->getDiajukan(50);
            $rpsRevisi = $rpsService->getRevisi(50);

            // Map RPS menjadi format yang seragam dengan Bank Soal
            $mapRps = fn ($item, $tipe) => (object) [
                'mk_id' => $item->mk_id,
                'mk_kode' => $item->mataKuliah?->kode ?? 'N/A',
                'mk_nama' => $item->mataKuliah?->nama ?? 'N/A',
                'tipe_dokumen' => 'RPS',
                'rps_id' => $item->id,
                'status' => $item->status,
                'dosens_list' => $item->dosens->pluck('name')->join(', ') ?? null,
                'sub_status' => $tipe,
            ];

            $prioritasRps = collect($rpsDiajukan->items())
                ->map(fn ($r) => $mapRps($r, 'diajukan'))
                ->merge(
                    collect($rpsRevisi->items())->map(fn ($r) => $mapRps($r, 'revisi'))
                )
                ->take(5);

            // Stat counts untuk card
            $statRpsMenunggu = $rpsDiajukan->count() + $rpsRevisi->count();
            $statBankSoalMenunggu = DB::table('bs_mata_kuliah')
                ->join('bs_pertanyaan', 'bs_mata_kuliah.id', '=', 'bs_pertanyaan.mk_id')
                ->where('bs_pertanyaan.status', 'diajukan')
                ->distinct('bs_mata_kuliah.id')
                ->count('bs_mata_kuliah.id');

            // Data untuk card total tugas selesai
            $soalAcc = DB::table('bs_pertanyaan')
                ->where('bs_pertanyaan.status', 'disetujui')
                ->distinct('mk_id')
                ->count('mk_id');

            $rpsAcc = DB::table('bs_rps_detail')
                ->where('bs_rps_detail.status', 'disetujui')
                ->distinct('mk_id')
                ->count('mk_id');

            // Gabungkan kedua data menjadi satu daftar Tugas Prioritas
            $tugasPrioritas = $prioritasBankSoal->merge($prioritasRps);
            $tugasSelesai = $soalAcc + $rpsAcc; // int + int, bukan ->merge()

            // Kirim variabel ke view GPM
            return view('banksoal::dashboard.gpm', compact(
                'tugasPrioritas',
                'statRpsMenunggu',
                'statBankSoalMenunggu',
                'tugasSelesai'
            ));
        }

        // Dosen
        if ($roles->contains('dosen')) {
            $mataKuliah = MataKuliah::whereHas('dosenPengampu', function ($q) use ($user) {
                $q->where('user_id', $user->id);
            })->withCount('pertanyaan')->get();

            $mkIds = $mataKuliah->pluck('id')->toArray();

            // Query Pertanyaan Status Data
            $statusCounts = Pertanyaan::whereIn('mk_id', $mkIds)
                ->selectRaw('status, COUNT(*) as total')
                ->groupBy('status')->pluck('total', 'status');
            $totalSoal = (int) $statusCounts->sum();
            $approved = (int) $statusCounts->get('disetujui', 0);
            $perluReview = (int) $statusCounts->get('diajukan', 0);
            $revisi = (int) $statusCounts->get('revisi', 0);
            $ditolak = (int) $statusCounts->get('ditolak', 0);

            $mkDenganRps = DB::table('bs_rps_detail')->whereIn('mk_id', $mkIds)
                ->distinct()->pluck('mk_id')->flip();

            // Data CPL untuk Bar Chart
            $cplDistRaw = Pertanyaan::whereIn('mk_id', $mkIds)
                ->join('bs_cpl', 'bs_cpl.id', '=', 'bs_pertanyaan.cpl_id')
                ->selectRaw('bs_cpl.kode, COUNT(bs_pertanyaan.id) as count')
                ->groupBy('bs_cpl.id', 'bs_cpl.kode')
                ->get();

            $cplDist = $cplDistRaw->pluck('count', 'kode')->toArray();

            // Data MK untuk Bar Chart
            $mkDist = [];
            $mkTanpaRps = [];
            foreach ($mataKuliah as $mk) {
                $count = (int) $mk->pertanyaan_count;
                $mkDist[] = [
                    'mk' => $mk->kode,
                    'count' => $count,
                    'color' => $count > 0 ? '#22C55E' : '#CBD5E1',
                ];

                // Cek RPS
                if (! $mkDenganRps->has($mk->id)) {
                    $mkTanpaRps[] = $mk->nama;
                }
            }

            $donutData = [
                ['value' => $approved, 'color' => '#22C55E'],
                ['value' => $revisi, 'color' => '#F59E0B'],
                ['value' => $perluReview, 'color' => '#3B82F6'],
                ['value' => $ditolak, 'color' => '#EF4444'],
            ];

            return view('banksoal::dashboard.dosen', compact(
                'mataKuliah',
                'totalSoal',
                'approved',
                'perluReview',
                'revisi',
                'ditolak',
                'cplDist',
                'mkDist',
                'donutData',
                'mkTanpaRps'
            ));
        }

        // Mahasiswa
        if ($roles->contains('mahasiswa')) {
            return view('banksoal::dashboard.mahasiswa');
        }

        abort(403, 'Akses ditolak.');
    }

    /**
     * Switch user active session role in Bank Soal module.
     */
    public function switchRole($role)
    {
        if (! in_array($role, ['dosen', 'gpm'])) {
            abort(400);
        }

        $user = Auth::user();
        $roles = $user->roles->pluck('name');

        if (! $roles->contains($role)) {
            abort(403, 'Anda tidak memiliki peran ini.');
        }

        session(['active_banksoal_role' => $role]);

        $roleLabel = $role === 'gpm' ? 'GPM' : 'Dosen';

        return redirect()->route('banksoal.dashboard')->with('success', 'Berhasil beralih peran ke '.$roleLabel);
    }
}
