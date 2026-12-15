<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Schema;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PeriodePendaftaran;

class PendaftaranAsprakController extends Controller
{
    public function index(Request $request)
    {
        $query = PendaftaranAsprak::with(['user.student', 'praktikum'])
            ->whereHas('praktikum', fn ($q) => $q->where('status', 'aktif')->where('is_active', true))
            ->orderByDesc('created_at');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->input('search')) {
            $query->whereHas('user', fn($q) => $q->whereLike('name', '%' . $search . '%'));
        }
        if ($praktikumId = $request->input('praktikum_id')) {
            $query->where('praktikum_id', $praktikumId);
        }
        if ($statusKoor = $request->input('status_koor')) {
            $query->where('status_koor', $statusKoor);
        }

        $pendaftaran = $query->paginate($request->input('per_page', 5))->withQueryString();

        $namaBerkasTambahan = collect();
        if (Schema::hasTable('eo_prak_periode_pendaftaran')) {
            $namaBerkasTambahan = PeriodePendaftaran::whereIn('praktikum_id', $pendaftaran->pluck('praktikum_id')->unique())
                ->where('jenis', 'asprak')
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
            ? PeriodePendaftaran::with(['praktikum', 'dibukaOleh'])->latestOpenedForActivePracticums('asprak')
                ->latest('dibuka_pada')->paginate(10, ['*'], 'windows_page')->withQueryString()
            : null;

        return view('eoffice::manajemen-praktikum.admin.pendaftaran-asprak', compact(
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
