<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Mahasiswa;

use App\Services\SupabaseStorage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Models\Praktikum;

class DaftarAsprakController extends Controller
{
    public function __construct(private SupabaseStorage $supabase) {}

    private function getPeriodeAktif(string $praktikumId, string $jenis): ?PeriodePendaftaran
    {
        if (!Praktikum::whereKey($praktikumId)->where('status', 'aktif')->where('is_active', true)->exists()) return null;
        if ($jenis === 'koor' && app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class)->coordinatorSelected($praktikumId)) return null;
        return PeriodePendaftaran::where('praktikum_id', $praktikumId)
            ->where('jenis', $jenis)
            ->where('is_aktif', true)
            ->where(fn($q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', now()))
            ->where(fn($q) => $q->whereNull('ditutup_pada')->orWhere('ditutup_pada', '>', now()))
            ->latest('created_at')
            ->first();
    }

    public function index(Request $request)
    {
        $user = auth()->user();

        // Muat periode sekaligus agar jumlah query tidak bertambah per praktikum.
        $praktikumDenganPeriode = Praktikum::where('status', 'aktif')
            ->where('is_active', true)
            ->whereHas('periodePendaftaran', fn ($q) => $q->whereIn('jenis', ['koor', 'asprak'])
                ->where(fn ($opened) => $opened->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', now())))
            ->with(['matkul', 'dosens', 'periodePendaftaran' => fn ($q) => $q->latest('id')])
            ->get();

        // Cek periode aktif per praktikum (asprak & koor)
        $periodeAktif = [];
        foreach ($praktikumDenganPeriode as $p) {
            $periodeAktif[$p->id] = [
                'asprak' => $p->periodePendaftaran->firstWhere('jenis', 'asprak'),
                'koor'   => $p->periodePendaftaran->firstWhere('jenis', 'koor'),
            ];
        }

        // Sudah punya role aktif?
        $sudahJadiAsprak = $user->hasRole('asprak');
        $sudahJadiKoor   = $user->hasRole('koor_prak');

        $selectedPraktikumId = $request->input('praktikum_id', $praktikumDenganPeriode->first()?->id);
        $selectedPraktikum = $praktikumDenganPeriode->firstWhere('id', $selectedPraktikumId);
        $praktikumIds = $praktikumDenganPeriode->modelKeys();
        $pendaftaranAsprakByPraktikum = collect();
        $pendaftaranKoorByPraktikum = collect();
        $rolesByPraktikum = collect();
        if ($praktikumIds) {
            $pendaftaranAsprakByPraktikum = PendaftaranAsprak::where('user_id', $user->id)
                ->whereIn('praktikum_id', $praktikumIds)->latest('created_at')->get()->unique('praktikum_id')->keyBy('praktikum_id');
            $pendaftaranKoorByPraktikum = PendaftaranKoordinator::where('user_id', $user->id)
                ->whereIn('praktikum_id', $praktikumIds)->latest('created_at')->get()->unique('praktikum_id')->keyBy('praktikum_id');
            $rolesByPraktikum = AsprakPraktikum::where('user_id', $user->id)
                ->whereIn('praktikum_id', $praktikumIds)->get()->groupBy('praktikum_id');
        }
        $existingAsprak = $pendaftaranAsprakByPraktikum->get($selectedPraktikum?->id);
        $existingKoor = $pendaftaranKoorByPraktikum->get($selectedPraktikum?->id);
        $rolesPraktikum = $rolesByPraktikum->get($selectedPraktikum?->id, collect())->pluck('role');

        $isAsprakDiPraktikumIni = $rolesPraktikum->contains('asprak');
        $isKoorDiPraktikumIni = $rolesPraktikum->contains('koor');

        return view('eoffice::manajemen-praktikum.mahasiswa.daftar-asprak', compact(
            'praktikumDenganPeriode',
            'periodeAktif',
            'pendaftaranAsprakByPraktikum',
            'pendaftaranKoorByPraktikum',
            'rolesByPraktikum',
            'sudahJadiAsprak',
            'sudahJadiKoor',
            'selectedPraktikumId',
            'selectedPraktikum',
            'existingAsprak',
            'existingKoor',
            'isAsprakDiPraktikumIni',
            'isKoorDiPraktikumIni'
        ));
    }

    /**
     * Submit pendaftaran asprak.
     * Syarat: periode asprak harus terbuka. Tidak perlu sudah terdaftar sebagai praktikan.
     */
    public function store(Request $request)
    {
        $request->validate([
            'praktikum_id' => 'required|uuid|exists:eo_prak_praktikum,id',
            'ipk'          => 'required|numeric|min:0|max:4',
            'motivasi'     => 'nullable|string|max:1000',
            'transkrip'    => 'required|file|max:5120|mimes:pdf|extensions:pdf',
            'berkas_cerc'  => 'nullable|file|max:5120|mimes:pdf|extensions:pdf',
            'berkas_tambahan' => 'nullable|file|max:5120|mimes:pdf|extensions:pdf',
        ]);

        $user = auth()->user();

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $user) {
        Praktikum::whereKey($request->praktikum_id)->lockForUpdate()->firstOrFail();
        // Cek periode asprak masih terbuka
        $periode = $this->getPeriodeAktif($request->praktikum_id, 'asprak');
        if (!$periode) {
            return back()->with('error', 'Pendaftaran Asisten Praktikum untuk praktikum ini sedang tidak dibuka.');
        }

        // Cek sudah daftar sebelumnya (pending/approved)
        $existing = PendaftaranAsprak::where('user_id', $user->id)
            ->where('praktikum_id', $request->praktikum_id)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();
        if ($existing) {
            return back()->with('error', 'Anda sudah memiliki pendaftaran asprak aktif untuk praktikum ini.');
        }


        $transkripPath = $request->hasFile('transkrip')
            ? $this->supabase->upload($request->file('transkrip'), 'asprak-transkrip/' . $user->id, 'eoffice')
            : null;

        $berkasCercPath = $request->hasFile('berkas_cerc')
            ? $this->supabase->upload($request->file('berkas_cerc'), 'asprak-cerc/' . $user->id, 'eoffice')
            : null;

        $berkasTambahanPath = $request->hasFile('berkas_tambahan')
            ? $this->supabase->upload($request->file('berkas_tambahan'), 'asprak-tambahan/' . $user->id, 'eoffice')
            : null;

        PendaftaranAsprak::create([
            'user_id'        => $user->id,
            'praktikum_id'   => $request->praktikum_id,
            'ipk'            => $request->ipk,
            'motivasi'       => $request->motivasi,
            'cv_path'        => null,
            'transkrip_path' => $transkripPath,
            'berkas_cerc_path' => $berkasCercPath,
            'berkas_tambahan_path' => $berkasTambahanPath,
            'status'         => 'pending',
        ]);

        return back()->with('success', 'Pendaftaran Asisten Praktikum berhasil dikirim! Tunggu konfirmasi dari Koordinator.');
        });
    }

    /**
     * Submit pendaftaran koordinator.
     * Syarat: periode koor harus terbuka.
     */
    public function daftarKoor(Request $request)
    {
        $request->validate([
            'praktikum_id' => 'required|uuid|exists:eo_prak_praktikum,id',
            'ipk'          => 'required|numeric|min:0|max:4',
            'transkrip'    => 'required|file|max:5120|mimes:pdf|extensions:pdf',
            'berkas_cerc'  => 'nullable|file|max:5120|mimes:pdf|extensions:pdf',
            'berkas_tambahan' => 'nullable|file|max:5120|mimes:pdf|extensions:pdf',
        ]);

        $user = auth()->user();

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $user) {
        Praktikum::whereKey($request->praktikum_id)->lockForUpdate()->firstOrFail();
        // Cek periode koor masih terbuka
        $periode = $this->getPeriodeAktif($request->praktikum_id, 'koor');
        if (!$periode) {
            return back()->with('error', 'Pendaftaran Koordinator untuk praktikum ini sedang tidak dibuka.');
        }

        // Cek sudah daftar sebelumnya
        $existing = PendaftaranKoordinator::where('user_id', $user->id)
            ->where('praktikum_id', $request->praktikum_id)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();
        if ($existing) {
            return back()->with('error', 'Anda sudah memiliki pendaftaran koordinator aktif untuk praktikum ini.');
        }

        $transkripPath = $request->hasFile('transkrip')
            ? $this->supabase->upload($request->file('transkrip'), 'koor-transkrip/' . $user->id, 'eoffice')
            : null;

        $berkasCercPath = $request->hasFile('berkas_cerc')
            ? $this->supabase->upload($request->file('berkas_cerc'), 'koor-cerc/' . $user->id, 'eoffice')
            : null;
            
        $berkasTambahanPath = $request->hasFile('berkas_tambahan')
            ? $this->supabase->upload($request->file('berkas_tambahan'), 'koor-tambahan/' . $user->id, 'eoffice')
            : null;

        PendaftaranKoordinator::create([
            'user_id'        => $user->id,
            'praktikum_id'   => $request->praktikum_id,
            'ipk'            => $request->ipk,
            'transkrip_path' => $transkripPath,
            'berkas_cerc_path' => $berkasCercPath,
            'berkas_tambahan_path' => $berkasTambahanPath,
            'status'         => 'pending',
        ]);

        return back()->with('success', 'Pendaftaran Koordinator berhasil dikirim! Tunggu konfirmasi dari Dosen.');
        });
    }
}
