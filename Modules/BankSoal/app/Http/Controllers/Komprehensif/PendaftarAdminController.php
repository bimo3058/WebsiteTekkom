<?php

namespace Modules\BankSoal\Http\Controllers\Komprehensif;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\BankSoal\Enums\PendaftaranStatus;
use Modules\BankSoal\Http\Requests\Komprehensif\BulkPendaftarRequest;
use Modules\BankSoal\Http\Requests\Komprehensif\StoreAdminPendaftarRequest;
use Modules\BankSoal\Models\Komprehensif\KompreSession;
use Modules\BankSoal\Models\Komprehensif\PendaftarUjian;
use Modules\BankSoal\Models\Komprehensif\PeriodeUjian;
use Modules\BankSoal\Services\Komprehensif\PendaftaranService;
use Modules\BankSoal\Support\SemesterCalculator;

class PendaftarAdminController extends Controller
{
    public function __construct(private PendaftaranService $pendaftaranService) {}

    /**
     * Tampilkan daftar pendaftar ujian dengan filter periode, status, dan pencarian.
     */
    public function index(Request $request)
    {
        $periodes = PeriodeUjian::orderBy('created_at', 'desc')->get();

        // Default ke periode aktif jika tidak ada filter di URL
        if (! $request->filled('periode_id')) {
            $activePeriodeId = $periodes->firstWhere('status', 'aktif')?->id ?? $periodes->first()?->id;
            if ($activePeriodeId) {
                return redirect()->route('banksoal.pendaftaran.index', ['periode_id' => $activePeriodeId]);
            }
        }

        $pendaftars = collect();
        $selectedPeriode = null;
        $totalCount = 0;

        $periodeId = $request->query('periode_id');

        if ($periodeId) {
            $selectedPeriode = PeriodeUjian::find($periodeId);

            $query = PendaftarUjian::query()
                ->where('periode_ujian_id', $periodeId);

            // Filter status
            if ($request->filled('status')) {
                $query->where('status_pendaftaran', $request->status);
            }

            // Search NIM atau Nama
            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function (Builder $q) use ($search) {
                    $q->where('nim', 'ilike', "%{$search}%")
                        ->orWhere('nama_lengkap', 'ilike', "%{$search}%");
                });
            }

            $totalCount = $query->count();
            $perPage = in_array((int) $request->get('per_page', 5), [5, 10, 25, 50])
                ? (int) $request->get('per_page', 5)
                : 5;
            $pendaftars = $query
                ->with(['mahasiswa', 'dosenPembimbing1', 'dosenPembimbing2', 'ditambahkanOleh'])
                ->latest()
                ->paginate($perPage)
                ->withQueryString();

            $this->attachUjianKe($pendaftars, $selectedPeriode);
        }

        // Ambil semua dosen untuk dropdown
        $dosenList = User::role('dosen')
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('banksoal::pendaftaran.index', compact(
            'periodes',
            'pendaftars',
            'selectedPeriode',
            'totalCount',
            'dosenList',
        ));
    }

    /**
     * Hitung nomor ujian berdasarkan NIM, termasuk riwayat historis.
     */
    private function attachUjianKe($pendaftars, ?PeriodeUjian $periode): void
    {
        $setZero = function () use ($pendaftars): void {
            foreach ($pendaftars as $pendaftar) {
                $pendaftar->setAttribute('ujian_ke', 0);
            }
        };

        if (! $periode || $pendaftars->isEmpty()) {
            $setZero();

            return;
        }

        $nims = $pendaftars->getCollection()
            ->pluck('nim')
            ->filter()
            ->unique()
            ->values();

        if ($nims->isEmpty()) {
            $setZero();

            return;
        }

        $sessions = KompreSession::query()
            ->where('status', 'finished')
            ->where(function (Builder $query) use ($nims) {
                $query->whereHas('pendaftar', fn (Builder $pendaftarQuery) => $pendaftarQuery->whereIn('nim', $nims))
                    ->orWhereHas('user.student', fn (Builder $studentQuery) => $studentQuery->whereIn('student_number', $nims));
            })
            ->with([
                'pendaftar:id,nim',
                'user.student:id,user_id,student_number',
                'jadwal:id,tanggal_ujian',
            ])
            ->get();

        $cutoff = $periode->tanggal_selesai_ujian
            ?? $periode->tanggal_selesai
            ?? now();
        $cutoffDate = $cutoff->format('Y-m-d');
        $counts = [];
        $seen = [];

        foreach ($sessions as $session) {
            if (isset($seen[$session->id])) {
                continue;
            }

            $seen[$session->id] = true;
            $nim = $session->pendaftar?->nim ?? $session->user?->student?->student_number;

            if (! $nim) {
                continue;
            }

            $examDate = $session->jadwal?->tanggal_ujian?->format('Y-m-d')
                ?? $session->finished_at?->format('Y-m-d');

            if ($examDate && $examDate <= $cutoffDate) {
                $counts[$nim] = ($counts[$nim] ?? 0) + 1;
            }
        }

        foreach ($pendaftars as $pendaftar) {
            $pendaftar->setAttribute('ujian_ke', $counts[$pendaftar->nim] ?? 0);
        }
    }

    /**
     * Simpan pendaftar baru secara manual oleh admin.
     * Status langsung 'approved'. Kolom ditambahkan_oleh diisi ID admin.
     */
    public function store(StoreAdminPendaftarRequest $request)
    {
        $data = $request->validated();

        try {
            return DB::transaction(function () use ($data) {
                $student = Student::with('user')->where('student_number', $data['nim'])->first();

                if (! $student || ! $student->user) {
                    return back()->withErrors(['nim' => 'Mahasiswa dengan NIM tersebut belum terdaftar di sistem.'], 'pendaftar')->withInput();
                }

                $mahasiswa = $student->user;
                $semester = SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7);

                // Lock + cek duplikat atomik — cegah race double-click.
                // Cek NIM maupun mahasiswa_id agar konsisten dengan unique index.
                $exists = PendaftarUjian::where('periode_ujian_id', $data['periode_ujian_id'])
                    ->where(function (Builder $query) use ($data, $mahasiswa) {
                        $query->where('nim', $data['nim'])
                            ->orWhere('mahasiswa_id', $mahasiswa->id);
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($exists) {
                    throw ValidationException::withMessages(
                        ['nim' => 'Mahasiswa dengan NIM ini sudah terdaftar pada periode ujian tersebut.']
                    )->errorBag('pendaftar');
                }

                if ($this->pendaftaranService->hasPassed($mahasiswa->id)) {
                    return back()
                        ->withErrors(['nim' => 'Mahasiswa ini sudah dinyatakan lulus ujian komprehensif.'], 'pendaftar')
                        ->withInput();
                }

                if ($semester < 7) {
                    return back()
                        ->withErrors([
                            'nim' => "Mahasiswa belum memenuhi syarat minimal Semester 7 (semester saat ini: {$semester}).",
                        ], 'pendaftar')
                        ->withInput();
                }

                PendaftarUjian::create([
                    'periode_ujian_id' => $data['periode_ujian_id'],
                    'mahasiswa_id' => $mahasiswa->id,
                    'nim' => $data['nim'],
                    // Nama dan semester selalu diambil dari data akademik, bukan input form.
                    'nama_lengkap' => $mahasiswa->name,
                    'semester_aktif' => $semester,
                    'target_wisuda' => $data['target_wisuda'] ?? null,
                    'dosen_pembimbing_1_id' => $data['dosen_pembimbing_1_id'] ?? null,
                    'dosen_pembimbing_2_id' => $data['dosen_pembimbing_2_id'] ?? null,
                    'status_pendaftaran' => PendaftaranStatus::Approved->value,
                    'catatan_admin' => $data['catatan_admin'] ?? null,
                    'ditambahkan_oleh' => auth()->id(),
                ]);

                return back()->with('success', 'Peserta berhasil ditambahkan.');
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (QueryException $e) {
            // Fallback DB unique violation (race lolos validasi)
            if (str_contains($e->getMessage(), 'uniq_pendaftar') || $e->getCode() === '23505') {
                return back()->withErrors(['nim' => 'Mahasiswa dengan NIM ini sudah terdaftar pada periode ujian tersebut.'], 'pendaftar')->withInput();
            }
            throw $e;
        }
    }

    /**
     * Update status pendaftaran — hanya untuk approve.
     * Reject tidak menggunakan fungsi ini lagi (langsung destroy).
     */
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status_pendaftaran' => 'required|in:approved',
            'catatan_admin' => 'nullable|string|max:500',
        ]);

        $pendaftar = PendaftarUjian::findOrFail($id);

        if ($pendaftar->mahasiswa_id && $this->pendaftaranService->hasPassed($pendaftar->mahasiswa_id)) {
            return back()->with('error', 'Mahasiswa ini sudah dinyatakan lulus ujian komprehensif.');
        }

        $pendaftar->update([
            'status_pendaftaran' => PendaftaranStatus::Approved->value,
            'catatan_admin' => $request->catatan_admin,
        ]);

        return back()->with('success', "Pendaftaran {$pendaftar->nama_lengkap} berhasil disetujui.");
    }

    /**
     * Setujui banyak pendaftar sekaligus (Bulk Approve).
     * Hanya memproses yang masih berstatus pending — yang sudah approved diabaikan.
     */
    public function bulkApprove(BulkPendaftarRequest $request)
    {
        $pendaftars = PendaftarUjian::whereIn('id', $request->ids)
            ->where('status_pendaftaran', '!=', PendaftaranStatus::Approved->value)
            ->get();

        $eligible = $pendaftars->reject(
            fn (PendaftarUjian $pendaftar) => $pendaftar->mahasiswa_id
                && $this->pendaftaranService->hasPassed($pendaftar->mahasiswa_id)
        );

        $updated = $eligible->isEmpty()
            ? 0
            : PendaftarUjian::whereIn('id', $eligible->pluck('id'))
                ->update(['status_pendaftaran' => PendaftaranStatus::Approved->value]);

        $skipped = $pendaftars->count() - $updated;
        $message = "{$updated} pendaftar berhasil disetujui.";

        if ($skipped > 0) {
            $message .= " {$skipped} mahasiswa sudah lulus dan dilewati.";
        }

        return back()->with('success', $message);
    }

    /**
     * Tolak & hapus banyak pendaftar sekaligus (Bulk Reject).
     * Hanya memproses yang masih berstatus pending — yang sudah approved dilindungi.
     */
    public function bulkReject(BulkPendaftarRequest $request)
    {
        $pendaftars = PendaftarUjian::whereIn('id', $request->ids)
            ->where('status_pendaftaran', '!=', PendaftaranStatus::Approved->value)
            ->get();

        $count = $pendaftars->count();

        foreach ($pendaftars as $pendaftar) {
            $pendaftar->update([
                'jadwal_ujian_id' => null,
                'status_pendaftaran' => PendaftaranStatus::Rejected->value,
            ]);
            $pendaftar->delete(); // soft-delete
        }

        return back()->with('success', "{$count} pendaftar berhasil ditolak dan dihapus.");
    }

    /**
     * Tolak & Hapus pendaftar (gabungan reject + soft-delete).
     *
     * Guard:
     * - Tidak bisa hapus jika status sudah 'approved'
     * - Cabut alokasi sesi sebelum soft-delete
     */
    public function destroy($id)
    {
        $pendaftar = PendaftarUjian::findOrFail($id);

        // Guard: Pendaftar yang sudah disetujui tidak boleh dihapus
        if ($pendaftar->status_pendaftaran === PendaftaranStatus::Approved) {
            return back()->with('error', 'Pendaftar yang sudah disetujui tidak dapat ditolak atau dihapus.');
        }

        // Cabut alokasi sesi sebelum dihapus agar kuota kembali
        $pendaftar->update([
            'jadwal_ujian_id' => null,
            'status_pendaftaran' => PendaftaranStatus::Rejected->value,
        ]);

        $pendaftar->delete();

        return back()->with('success', "Pendaftar {$pendaftar->nama_lengkap} berhasil ditolak dan dihapus.");
    }

    /**
     * AJAX: Lookup mahasiswa berdasarkan NIM (username).
     * Mengembalikan JSON untuk auto-fill nama di modal tambah manual.
     */
    public function lookupNIM(Request $request)
    {
        $nim = trim((string) $request->query('nim'));

        if ($nim === '') {
            return response()->json(['found' => false, 'message' => 'NIM tidak boleh kosong.']);
        }

        // Cari dari tabel students beserta data user-nya
        $student = Student::with('user')->where('student_number', $nim)->first();

        if (! $student || ! $student->user) {
            return response()->json(['found' => false, 'message' => 'Mahasiswa dengan NIM tersebut tidak ditemukan di sistem.']);
        }

        $periode = null;
        if ($request->filled('periode_id')) {
            $periode = PeriodeUjian::find($request->query('periode_id'));
        }

        $alreadyRegistered = $periode
            ? PendaftarUjian::where('periode_ujian_id', $periode->id)
                ->where(function (Builder $query) use ($nim, $student) {
                    $query->where('nim', $nim)
                        ->orWhere('mahasiswa_id', $student->user_id);
                })
                ->exists()
            : false;

        $hasPassed = $this->pendaftaranService->hasPassed($student->user_id);

        // Hitung semester aktif menggunakan kalkulator terpusat
        $semester = SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7);
        $semesterEligible = $semester >= 7;
        $canAdd = ! $alreadyRegistered && ! $hasPassed && $semesterEligible;

        $message = match (true) {
            $hasPassed => 'Mahasiswa ini sudah dinyatakan lulus ujian komprehensif.',
            $alreadyRegistered => 'Mahasiswa ini sudah terdaftar sebagai peserta pada periode ujian tersebut.',
            ! $semesterEligible => "Mahasiswa belum memenuhi syarat minimal Semester 7 (semester saat ini: {$semester}).",
            default => 'Mahasiswa ditemukan.',
        };

        return response()->json([
            'found' => true,
            'can_add' => $canAdd,
            'already_registered' => $alreadyRegistered,
            'has_passed' => $hasPassed,
            'semester_eligible' => $semesterEligible,
            'message' => $message,
            'nama' => $student->user->name,
            'nim' => $student->student_number,
            'semester' => $semester,
        ]);
    }
}
