<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Asprak;

use Illuminate\Routing\Controller;
use Illuminate\Http\Request;
use Modules\EOffice\Models\AsistenPraktikum;
use Modules\EOffice\Models\Praktikum;

use Modules\EOffice\Services\ManajemenPraktikum\PracticumListQuery;

class PraktikumController extends Controller
{
    /**
     * Menampilkan daftar praktikum yang diampu sebagai asisten.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        $query = Praktikum::with(['dosens', 'modul', 'asistenPraktikum'])
            ->whereHas('asprakPraktikum', fn ($q) => $q->where('user_id', $user->id)->where('role', 'asprak')->whereNull('deleted_at'))
            ->withCount(['daftarPraktikan', 'modul', 'asprakPraktikum']);
        $praktikums = PracticumListQuery::apply($query, $request)
            ->orderByDesc('created_at')->orderBy('id')
            ->paginate(PracticumListQuery::perPage($request))->withQueryString();

        $currentYear = now()->year;
        $currentSemester = now()->month <= 6 ? 'Genap' : 'Ganjil';
        $defaultTahunAjaran = $currentSemester === 'Genap' ? $currentYear - 1 : $currentYear;
        $semesterLabel = "Semester {$currentSemester} {$defaultTahunAjaran}/" . ($defaultTahunAjaran + 1);

        return view('eoffice::manajemen-praktikum.asprak.praktikum', compact(
            'praktikums',
            'semesterLabel'
        ));
    }

    /**
     * Set session for the selected praktikum context
     */
    public function show($id)
    {
        $user = auth()->user();

        $asprak = AsistenPraktikum::where('user_id', $user->id)
            ->where('praktikum_id', $id)
            ->where('role', 'asprak')
            ->whereNull('deleted_at')
            ->firstOrFail();

        // Set session explicitly before redirect
        session(['manprak_asprak_praktikum_id' => $id]);
        session()->save(); // Force save before redirect

        // Also pass praktikum_id as query param so middleware on next request
        // is guaranteed to pick the correct praktikum, regardless of session state
        return redirect()->route('eoffice.manprak.asprak.pengumuman.index', [
            'praktikum_id' => $id,
        ]);
    }
}
