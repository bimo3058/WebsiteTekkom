<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin;

use App\Models\Lecturer;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\AssignKoorRequest;
use Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\StorePraktikumRequest;
use Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\UpdatePraktikumRequest;
use Modules\EOffice\Http\Resources\ManajemenPraktikum\Admin\PraktikumResource;
use Modules\EOffice\Models\MatkulPraktikum;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\KoorPraktikumService;

class PraktikumController extends Controller
{
    public function __construct(protected KoorPraktikumService $koorService) {}

    /**
     * GET /eoffice/manprak/admin/praktikum
     */
    public function index(Request $request)
    {
        $query = Praktikum::with(['dosens', 'koordinator', 'matkul'])
            ->withCount('daftarPraktikan')
            ->orderBy('status', 'asc') // 'aktif' di atas 'nonaktif'
            ->orderBy('tahun_ajaran', 'desc') // tahun paling baru ke paling lama
            ->orderBy('created_at', 'desc');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nama', "%{$search}%")
                    ->orWhereLike('kode', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($semester = $request->input('semester')) {
            $query->where('semester', $semester);
        }

        if ($tahunAjaran = $request->input('tahun_ajaran')) {
            $query->where('tahun_ajaran', $tahunAjaran);
        }

        $perPage = in_array((int) $request->input('per_page', 10), [5, 10, 20, 25, 50], true)
            ? (int) $request->input('per_page', 10) : 10;
        $praktikums = $query->paginate($perPage)->withQueryString()->fragment('daftar-praktikum');
        $usedIds=app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumDeletionPolicy::class)->usedIds($praktikums->getCollection());
        foreach ($praktikums as $item) $item->setAttribute('deletion_blocked',in_array((string)$item->id,$usedIds,true));

        // Dosen list untuk dropdown di modal create
        // Filter: hanya tampilkan dosen dengan domain @undip.ac.id (bukan akun seeder @sicata.com)
        $dosenList = Lecturer::with('user')
            ->get()
            ->filter(fn ($l) => $l->user && ! str_contains($l->user->email ?? '', 'sicata.com'))
            ->map(fn ($l) => (object) [
                'id' => $l->user_id,
                'name' => ($l->user->name ?? '—').' · '.($l->user->email ?? ''),
            ])
            ->values();

        // Matkul list untuk dropdown pilih mata kuliah praktikum
        $matkulList = MatkulPraktikum::orderBy('semester')->orderBy('kode')->get();

        $executionPeriods = \Modules\EOffice\Models\PracticumSchedulePeriod::whereDate('ends_on','>=',today())->orderByDesc('starts_on')->get();
        return view('eoffice::manajemen-praktikum.admin.praktikum', compact('praktikums', 'dosenList', 'matkulList', 'executionPeriods'));
    }

    /**
     * POST /eoffice/manprak/admin/praktikum
     * Form submit biasa — return redirect, bukan JSON.
     */
    public function store(StorePraktikumRequest $request)
    {
        $data = $request->validated();
        unset($data['execution_period_id']);

        // Validasi dosen-dosen (skip jika tidak ada yang sesuai role)
        $validDosenIds = [];
        if (! empty($data['dosen_ids'])) {
            foreach ($data['dosen_ids'] as $dosenId) {
                if ($dosenId) {
                    $dosen = User::find($dosenId);
                    if ($dosen && $dosen->hasRole('dosen')) {
                        $validDosenIds[] = $dosenId;
                    }
                }
            }
            if (empty($validDosenIds)) {
                return back()->withInput()->with('error', 'Semua dosen yang dipilih tidak valid atau tidak memiliki role dosen.');
            }
        }

        unset($data['dosen_ids']);
        if (isset($data['status'])) {
            $data['is_active'] = $data['status'] === 'aktif';
        }
        $praktikum = Praktikum::create($data);

        // Sync dosen
        if (! empty($validDosenIds)) {
            $praktikum->dosens()->sync($validDosenIds);
        }

        return redirect()
            ->route('eoffice.manprak.admin.praktikum.index')
            ->with('success', 'Praktikum berhasil ditambahkan.');
    }

    /**
     * GET /api/eoffice/manprak/admin/praktikum/{id}
     */
    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return response()->json([
                'success' => false,
                'message' => 'Praktikum tidak ditemukan.',
            ], 404);
        }

        $praktikum = Praktikum::with(['dosens', 'koordinator'])->find($id);

        if (! $praktikum) {
            return response()->json([
                'success' => false,
                'message' => 'Praktikum tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => new PraktikumResource($praktikum),
        ]);
    }

    /**
     * PUT /api/eoffice/manprak/admin/praktikum/{id}
     */
    public function update(UpdatePraktikumRequest $request, string $id)
    {
        /** @var Praktikum|null $praktikum */
        $praktikum = Praktikum::find($id);

        if (! $praktikum) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Praktikum tidak ditemukan.',
                ], 404);
            }

            return redirect()->route('eoffice.manprak.admin.praktikum.index')->with('error', 'Praktikum tidak ditemukan.');
        }

        $data = $request->validated();

        if (($data['status'] ?? $praktikum->status) === 'aktif' && array_key_exists('dosen_ids', $data) && ! empty($data['dosen_ids'])) {
            $validDosenIds = [];
            foreach ($data['dosen_ids'] as $dosenId) {
                if ($dosenId) {
                    $dosen = User::find($dosenId);
                    if ($dosen && $dosen->hasRole('dosen')) {
                        $validDosenIds[] = $dosenId;
                    }
                }
            }
            if (empty($validDosenIds)) {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'User yang dipilih untuk dosen tidak valid atau tidak memiliki role dosen.',
                    ], 422);
                }

                return back()->withInput()->with('error', 'User yang dipilih untuk dosen tidak valid atau tidak memiliki role dosen.');
            }
            // Applied atomically with the status change below.
        }

        if (array_key_exists('koor_id', $data) && ! empty($data['koor_id'])) {
            $koor = User::find($data['koor_id']);
            if (! $koor || ! $koor->hasRole('koor_prak')) {
                if ($request->wantsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'User yang dipilih untuk koordinator tidak valid atau tidak memiliki role koor_prak.',
                    ], 422);
                }

                return back()->withInput()->with('error', 'User yang dipilih untuk koordinator tidak valid atau tidak memiliki role koor_prak.');
            }
        }

        unset($data['dosen_ids']);
        if (isset($data['status'])) {
            $data['is_active'] = $data['status'] === 'aktif';
        }
        $praktikum = app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumLifecycle::class)->save(
            $id, $data, $validDosenIds ?? null, $request->boolean('status_confirmed'), $request->input('previous_status')
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Praktikum berhasil diperbarui.',
                'data' => new PraktikumResource($praktikum->load(['dosens', 'koordinator'])),
            ]);
        }

        return redirect()
            ->route('eoffice.manprak.admin.praktikum.index')
            ->with('success', 'Praktikum berhasil diperbarui.');
    }

    /**
     * DELETE /api/eoffice/manprak/admin/praktikum/{id}
     */
    public function destroy(Request $request, string $id)
    {
        /** @var Praktikum|null $praktikum */
        $praktikum = Praktikum::find($id);

        if (! $praktikum) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Praktikum tidak ditemukan.',
                ], 404);
            }

            return redirect()->route('eoffice.manprak.admin.praktikum.index')->with('error', 'Praktikum tidak ditemukan.');
        }

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
                // Match parent-first locks used by registration, staffing and participant imports.
                $practicum=Praktikum::lockForUpdate()->findOrFail($id);
                $practicum->delete();
            });
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $message=\Modules\EOffice\Services\ManajemenPraktikum\PracticumDeletionPolicy::MESSAGE;
            if ($request->wantsJson() || $request->ajax()) return response()->json(['success'=>false,'message'=>$message],409);
            return back()->with('error',$message);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Praktikum berhasil dihapus.',
            ]);
        }

        return redirect()
            ->route('eoffice.manprak.admin.praktikum.index')
            ->with('success', 'Praktikum berhasil dihapus.');
    }

    /**
     * PUT /api/eoffice/manprak/admin/praktikum/{id}/assign-koor
     */
    public function assignKoor(AssignKoorRequest $request, string $id): JsonResponse
    {
        /** @var Praktikum|null $praktikum */
        $praktikum = Praktikum::find($id);

        if (! $praktikum) {
            return response()->json([
                'success' => false,
                'message' => 'Praktikum tidak ditemukan.',
            ], 404);
        }

        $userId = $request->validated()['user_id'];
        $user = User::find($userId);

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $this->koorService->assign($praktikum, $user);

        return response()->json([
            'success' => true,
            'message' => 'Koordinator berhasil diassign ke Praktikum dan otomatis aktif sebagai asprak.',
            'data' => new PraktikumResource($praktikum->load(['dosens', 'koordinator'])),
        ]);
    }

    /**
     * PATCH /eoffice/manprak/admin/praktikum/{id}/toggle-active
     */
    public function toggleActive(Request $request, string $id)
    {
        $praktikum = Praktikum::findOrFail($id);
        $praktikum = app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumLifecycle::class)->save(
            $id, ['status'=>$praktikum->is_active?'nonaktif':'aktif'], null,
            $request->boolean('status_confirmed'), $request->input('previous_status')
        );

        $statusText = $praktikum->is_active ? 'diaktifkan' : 'ditutup (diarsipkan)';

        return back()->with('success', "Praktikum {$praktikum->nama} berhasil {$statusText}.");
    }

    /**
     * POST /eoffice/manprak/admin/praktikum/bulk-toggle-active
     */
    public function bulkToggleActive(Request $request)
    {
        $request->validate([
            'praktikum_ids' => 'required|array|min:1|max:50',
            'praktikum_ids.*' => 'required|distinct|exists:eo_prak_praktikum,id',
            'action' => 'required|in:activate,deactivate',
            'status_confirmed' => 'required|accepted',
            'previous_statuses' => 'required|array',
            'previous_statuses.*' => 'required|in:aktif,nonaktif',
        ]);

        $isActive = $request->action === 'activate' ? true : false;
        $status = $isActive ? 'aktif' : 'nonaktif';

        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $status) {
            foreach (collect($request->praktikum_ids)->unique()->sort() as $id) {
                $praktikum = Praktikum::lockForUpdate()->findOrFail($id);
                if ($request->input('previous_statuses.'.$id) !== $praktikum->status) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'status' => 'Status praktikum telah berubah. Muat ulang halaman dan pilih kembali.',
                    ]);
                }
                // Selecting a practicum already in the target state must not revoke assignments again.
                if ($praktikum->status === $status) {
                    continue;
                }
                app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumLifecycle::class)->save(
                    $id, ['status'=>$status], null, $request->boolean('status_confirmed'),
                    $request->input('previous_statuses.'.$id)
                );
            }
        });

        return back()->with('success', "Status praktikum terpilih berhasil diperbarui. Praktikum yang sudah sesuai tidak diubah.");
    }
}
