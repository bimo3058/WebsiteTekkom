<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Services\KoorPraktikumService;
use Modules\EOffice\Services\NotifikasiService;

/** Admin monitoring; legacy final-decision endpoints deliberately return 403. */
class PendaftaranKoorController extends Controller
{
    public function __construct(
        protected NotifikasiService $notif,
        protected KoorPraktikumService $koorService
    ) {}

    public function index(Request $request)
    {
        $request->validate([
            'search'=>'nullable|string|max:255',
            'praktikum_id'=>'nullable|uuid',
            'status'=>'nullable|in:pending,approved,rejected',
            'status_dosen'=>'nullable|in:menunggu,disetujui,ditolak',
            'per_page'=>'nullable|integer|in:5,10,20',
            'page'=>'nullable|integer|min:1',
            'windows_page'=>'nullable|integer|min:1',
        ]);
        $query = PendaftaranKoordinator::with(['user.student', 'praktikum', 'direviewOleh'])
            ->whereHas('praktikum', fn ($q) => $q->where('status', 'aktif')->where('is_active', true))
            ->orderByDesc('created_at');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($statusDosen = $request->input('status_dosen')) {
            $query->where('status_dosen', $statusDosen);
        }
        if ($search = $request->input('search')) {
            $query->whereHas('user', fn($q) => $q->whereLike('name', '%' . $search . '%'));
        }
        if ($praktikumId = $request->input('praktikum_id')) {
            $query->where('praktikum_id', $praktikumId);
        }

        $pendaftaran = $query->paginate($request->input('per_page', 5))->withQueryString();

        $namaBerkasTambahan = collect();
        if (Schema::hasTable('eo_prak_periode_pendaftaran')) {
            $namaBerkasTambahan = PeriodePendaftaran::whereIn('praktikum_id', $pendaftaran->pluck('praktikum_id')->unique())
                ->where('jenis', 'koor')
                ->latest('created_at')
                ->get()
                ->unique('praktikum_id')
                ->pluck('nama_berkas_tambahan', 'praktikum_id');
        }
        
        $praktikumList = \Modules\EOffice\Models\Praktikum::with('matkul')
            ->where('status', 'aktif')
            ->where('is_active', true)
            ->orderByDesc('created_at')
            ->get();

        $registrationWindows = $request->routeIs('eoffice.manprak.cerc.*') && Schema::hasTable('eo_prak_periode_pendaftaran')
            ? PeriodePendaftaran::with(['praktikum', 'dibukaOleh'])->latestOpenedForActivePracticums('koor')
                ->latest('dibuka_pada')->paginate(10, ['*'], 'windows_page')->withQueryString()
            : null;

        return view('eoffice::manajemen-praktikum.admin.pendaftaran-koor', compact(
            'pendaftaran',
            'praktikumList',
            'registrationWindows',
            'namaBerkasTambahan'
        ));
    }

    public function approve(Request $request, int $id)
    {
        abort(403, 'Keputusan akhir pendaftaran dikelola Koordinator CERC.');
    }

    public function reject(Request $request, int $id)
    {
        abort(403, 'Keputusan akhir pendaftaran dikelola Koordinator CERC.');
    }
}
