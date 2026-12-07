<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\Praktikum;

use Modules\EOffice\Services\ManajemenPraktikum\PracticumListQuery;

class PraktikumController extends Controller
{
    /**
     * Menampilkan daftar semua praktikum yang diampu oleh Dosen.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = Praktikum::with(['dosens', 'koordinator', 'modul', 'asistenPraktikum'])
            ->whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->withCount(['daftarPraktikan', 'modul', 'asprakPraktikum'])
;
        $praktikums = PracticumListQuery::apply($query, $request, true)
            ->orderByDesc('created_at')
            ->orderBy('id')->paginate(PracticumListQuery::perPage($request))->withQueryString();

        $currentYear = now()->year;
        $currentSemester = now()->month <= 6 ? 'Genap' : 'Ganjil';
        $defaultTahunAjaran = $currentSemester === 'Genap' ? $currentYear - 1 : $currentYear;
        $semesterLabel = "Semester {$currentSemester} {$defaultTahunAjaran}/" . ($defaultTahunAjaran + 1);

        return view('eoffice::manajemen-praktikum.dosen.praktikum', compact(
            'praktikums',
            'semesterLabel'
        ));
    }

    /**
     * Menampilkan halaman detail drill-down untuk satu praktikum tertentu.
     */
    public function show($id)
    {
        $user = auth()->user();

        // Pastikan praktikum ini memang diampu oleh dosen yang sedang login
        $praktikum = Praktikum::with(['koordinator'])
            ->where('id', $id)
            ->whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->firstOrFail();

        // Load pengumumans for this praktikum (hanya manual/non-sistem)
        $pengumumans = \Modules\EOffice\Models\Pengumuman::where('praktikum_id', $id)
            ->whereNull('tipe_sistem')
            ->where('is_published', true)
            ->with(['user'])
            ->pinnedFirst()
            ->orderByDesc('created_at')
            ->paginate(10);

        return view('eoffice::manajemen-praktikum.dosen.praktikum-detail', compact('praktikum', 'pengumumans'));
    }
}
