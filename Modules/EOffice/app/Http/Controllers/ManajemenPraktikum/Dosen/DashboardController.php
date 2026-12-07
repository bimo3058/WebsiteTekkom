<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Modul;
use Modules\EOffice\Models\Nilai;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\KoorPraktikumService;

class DashboardController extends Controller
{
    public function __construct(protected KoorPraktikumService $koorService)
    {
    }

    public function index()
    {
        $user = auth()->user();

        $praktikums = Praktikum::with(['koordinator', 'modul'])
            ->whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->withCount(['daftarPraktikan', 'modul', 'asprakPraktikum'])
            ->orderByDesc('created_at')
            ->get();

        $praktikums = $praktikums->filter(fn ($praktikum) => $praktikum->is_active && $praktikum->status === 'aktif')->values();
        $totalPraktikumDiampu = $praktikums->count();
        $totalPraktikumAktif = $praktikums->where('status', 'aktif')->count();
        $totalMahasiswa = $praktikums->sum('daftar_praktikan_count');
        $totalModul = $praktikums->sum('modul_count');

        // Praktikum yang belum punya koordinator
        $praktikumTanpaKoor = $praktikums->whereNull('koor_id')->values();

        // Pendaftaran koordinator yang pending (perlu tindakan dosen)
        $pendaftaranKoorPending = PendaftaranKoordinator::with(['user', 'praktikum'])
            ->whereIn('praktikum_id', $praktikums->pluck('id'))
            ->whereHas('praktikum', fn($q) => $q->whereHas('dosens', fn($q2) => $q2->where('users.id', $user->id)))
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->get();

        // Nilai yang belum diapprove dosen
        $nilaiMenungguApproval = Nilai::whereHas('daftarPraktikan.praktikum', fn($q) => $q->whereHas('dosens', fn($q2) => $q2->where('users.id', $user->id)))
            ->whereHas('daftarPraktikan', fn ($q) => $q->whereIn('praktikum_id', $praktikums->pluck('id')))
            ->where('disetujui_koor', true)
            ->where('disetujui_dosen', false)
            ->count();

        $currentYear = now()->year;
        $currentSemester = now()->month <= 6 ? 'Genap' : 'Ganjil';
        $defaultTahunAjaran = $currentSemester === 'Genap' ? $currentYear - 1 : $currentYear;
        $semesterLabel = "Semester {$currentSemester} {$defaultTahunAjaran}/" . ($defaultTahunAjaran + 1);

        return view('eoffice::manajemen-praktikum.dosen.dashboard', compact(
            'praktikums',
            'totalPraktikumDiampu',
            'totalPraktikumAktif',
            'totalMahasiswa',
            'totalModul',
            'praktikumTanpaKoor',
            'nilaiMenungguApproval',
            'pendaftaranKoorPending',
            'semesterLabel'
        ));
    }

    /**
     * Tunjuk koordinator dari NIM mahasiswa.
     */
    public function tunjukKoor(Request $request)
    {
        $request->validate([
            'praktikum_id' => 'required|uuid|exists:eo_prak_praktikum,id',
            'nim' => 'required|string',
        ]);

        $user = auth()->user();

        $praktikum = Praktikum::where('id', $request->praktikum_id)
            ->whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->firstOrFail();

        // Cari user berdasarkan NIM (student_number di tabel students)
        $targetUser = \Modules\EOffice\Services\ManajemenPraktikum\ActiveStudent::apply(User::query())->whereHas('student', fn($q) => $q->where('student_number', $request->nim))
            ->first();

        if (!$targetUser) {
            return back()->with('error', "Mahasiswa dengan NIM {$request->nim} tidak ditemukan.");
        }

        $this->koorService->assign($praktikum, $targetUser);

        return back()->with('success', "Mahasiswa {$targetUser->name} berhasil ditunjuk sebagai koordinator dan otomatis aktif sebagai asprak.");
    }

    public function searchPraktikan(Request $request)
    {
        $q = $request->get('q');
        $praktikumId = $request->get('praktikum_id');
        $user = auth()->user();

        if (strlen($q) < 2)
            return response()->json([]);

        // Pastikan dosen mengampu praktikum ini
        $valid = Praktikum::where('id', $praktikumId)
            ->whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->exists();
        if (!$valid)
            return response()->json([]);

        // Mencari semua mahasiswa di sistem (User yang punya relasi student)
        $praktikan = \Modules\EOffice\Services\ManajemenPraktikum\ActiveStudent::apply(\App\Models\User::with(['student']))
            ->whereHas('student') // Pastikan dia adalah mahasiswa
            ->where(function ($query) use ($q) {
                $query->whereLike('name', "%{$q}%")
                    ->orWhereHas('student', fn($sq) => $sq->whereLike('student_number', "%{$q}%"));
            })
            ->take(10)
            ->get();

        $results = $praktikan->map(function ($p) {
            return [
                'id' => $p->student?->student_number,
                'text' => $p->name . ' - ' . ($p->student?->student_number ?? 'NIM tidak diketahui')
            ];
        });

        return response()->json($results);
    }
}
