<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Praktikum;

/**
 * Dosen: Lihat anggota (Asisten Praktikum & Praktikan) yang diampu berdasarkan list praktikum.
 */
class AsprakController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        $praktikumList = Praktikum::whereHas('dosens', fn($q) => $q->where('users.id', $user->id))
            ->orderByDesc('created_at')
            ->get();

        $praktikumId = $request->input('praktikum_id', $praktikumList->first()?->id);
        $praktikum   = $praktikumList->firstWhere('id', $praktikumId);

        $search = $request->input('search');

        $perPageAsisten = $request->input('per_page_asisten', 10);
        $perPagePraktikan = in_array($request->integer('per_page_praktikan', 10), [10, 20, 30], true)
            ? $request->integer('per_page_praktikan', 10) : 10;

        // Asisten & Koordinator
        $queryAsisten = AsprakPraktikum::with(['user', 'user.student', 'modulAsprak.modul'])
            ->where('praktikum_id', $praktikum->id ?? null)
            ->whereNull('deleted_at')
            ->orderBy('role', 'desc');

        // Select one representative per person BEFORE pagination; coordinator takes precedence.
        $representatives = AsprakPraktikum::where('praktikum_id', $praktikum?->id)
            ->selectRaw("COALESCE(MIN(CASE WHEN role IN ('koor', 'koordinator') THEN id END), MIN(id))")
            ->groupBy('user_id');
        $aspraks = $praktikum
            ? $queryAsisten->whereIn('id', $representatives)->orderBy('id')->paginate($perPageAsisten, ['*'], 'page_asisten')->withQueryString()
            : collect();

        if ($praktikum && $aspraks->isNotEmpty()) {
            $assignments = AsprakPraktikum::with('modulAsprak.modul')
                ->where('praktikum_id', $praktikum->id)
                ->whereIn('user_id', $aspraks->pluck('user_id'))->get()->groupBy('user_id');
            foreach ($aspraks as $member) {
                $member->setRelation('merged_modul_asprak', $assignments->get($member->user_id, collect())
                    ->flatMap(fn ($assignment) => $assignment->modulAsprak)->unique('modul_id')->values());
            }
        }

        // Praktikans
        $queryPraktikan = DaftarPraktikan::with(['user', 'user.student'])
            ->where('praktikum_id', $praktikumId)
            ->orderByRaw("CASE WHEN (shift IS NULL OR shift = '') THEN 1 ELSE 0 END, shift ASC")
            ->orderByRaw("CASE WHEN (kelompok IS NULL OR kelompok = '') THEN 1 ELSE 0 END, kelompok ASC")
            ->orderBy('created_at');

        if ($search) {
            $queryPraktikan->whereHas('user', fn($q) => $q->whereLike('name', "%{$search}%")
                ->orWhereLike('email', "%{$search}%"));
        }

        $praktikans = $praktikum 
            ? $queryPraktikan->paginate($perPagePraktikan, ['*'], 'page_praktikan')->withQueryString() 
            : collect();

        $modulPraktikum = $praktikum
            ? $praktikum->modul()->orderBy('urutan')->get()
            : collect();

        return view('eoffice::manajemen-praktikum.dosen.asprak', compact(
            'praktikumList',
            'praktikum',
            'aspraks',
            'praktikans',
            'search',
            'modulPraktikum'
        ));
    }
}
