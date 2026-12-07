<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Modul;
use Modules\EOffice\Models\Praktikum;

/**
 * Admin: Halaman detail satu praktikum — menampilkan info, daftar praktikan,
 * dan daftar asprak dalam satu layout 3 kolom.
 */
class PraktikumDetailController extends Controller
{
    public function show(Request $request, string $id)
    {
        abort_unless(\Illuminate\Support\Str::isUuid($id),404);
        $request->validate([
            'search'=>'nullable|string|max:255',
            'per_page'=>'nullable|integer|in:10,20,30',
            'per_page_asprak'=>'nullable|integer|in:10,20,30',
            'page'=>'nullable|integer|min:1',
            'page_asprak'=>'nullable|integer|min:1',
            'tab'=>'nullable|in:praktikan,asprak',
        ]);
        $praktikum = Praktikum::with(['dosens', 'koordinator', 'matkul'])
            ->findOrFail($id);

        // ── Daftar Praktikan (paginated + searchable) ──────────────────────
        $search = $request->input('search');

        $query = DaftarPraktikan::with(['user'])
            ->where('praktikum_id', $id);

        if ($search) {
            $query->whereHas('user', fn($q) =>
                $q->whereLike('name', "%{$search}%")
                  ->orWhereLike('email', "%{$search}%")
            );
        }

        $perPage = $request->input('per_page', 10);
        $praktikans = $query->paginate($perPage)->withQueryString();

        $perPageAsprak = $request->input('per_page_asprak', 10);
        $aspraks = AsprakPraktikum::with(['user', 'modulAsprak.modul'])
            ->where('praktikum_id', $id)
            ->where('role', 'asprak')
            ->whereNull('deleted_at')
            ->paginate($perPageAsprak, ['*'], 'page_asprak')
            ->withQueryString();

        // ── Total Modul ────────────────────────────────────────────────────
        $totalModul = Modul::where('praktikum_id', $id)->count();

        $canAddParticipants = $praktikum->status === 'aktif' && $praktikum->is_active !== false
            && ! app(\Modules\EOffice\Services\PracticumGroupingLock::class)->isLocked($praktikum->id);
        $studentOptions = $canAddParticipants ? \Modules\EOffice\Services\ManajemenPraktikum\ActiveStudent::apply(\App\Models\User::with('student'))
            ->whereNotIn('id', DaftarPraktikan::where('praktikum_id', $id)->select('user_id'))
            ->orderBy('name')->get()->map(fn ($user) => ['value' => (string) $user->id,
                'label' => $user->name.' · '.$user->student->student_number.' · '.$user->email])->all() : [];

        return view('eoffice::manajemen-praktikum.admin.praktikum-detail', compact(
            'praktikum',
            'praktikans',
            'aspraks',
            'totalModul',
            'search',
            'canAddParticipants',
            'studentOptions'
        ));
    }
}
