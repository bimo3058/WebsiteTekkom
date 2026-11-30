<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Mahasiswa;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\Pengumuman;
use Modules\EOffice\Models\Tugas;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        // Semua praktikum yang diikuti mahasiswa (bisa lebih dari satu)
        $daftarPraktikan = DaftarPraktikan::with(['praktikum.dosens', 'praktikum.koordinator'])
            ->where('user_id', $user->id)
            ->get();

        $belumTerdaftar = $daftarPraktikan->isEmpty();

        // 1. Ambil dari request, fallback ke session, fallback terakhir ke data pertama
        $praktikumAktifId = $request->input('praktikum_id')
            ?? session('mhs_praktikum_id')
            ?? $daftarPraktikan->first()?->praktikum_id;

        // 2. Simpan pilihan ke session
        if ($praktikumAktifId) {
            session(['mhs_praktikum_id' => $praktikumAktifId]);
        }

        // 3. Cari entri pendaftaran yang cocok
        $terdaftarDi = $daftarPraktikan->firstWhere('praktikum_id', $praktikumAktifId)?->praktikum;

        // Fallback jika session menyimpan ID praktikum lama yang sudah tidak diikuti
        if (!$terdaftarDi && $daftarPraktikan->isNotEmpty()) {
            $terdaftarDi = $daftarPraktikan->first()->praktikum;
            if ($terdaftarDi) {
                session(['mhs_praktikum_id' => $terdaftarDi->id]);
            }
        }

        $praktikumIds = $daftarPraktikan->pluck('praktikum_id')->toArray();
        $dpIds = $daftarPraktikan->pluck('id', 'praktikum_id'); // [praktikum_id => daftar_praktikan_id]

        $semuaTugas = collect();
        if (!empty($praktikumIds)) {
            $semuaTugas = Tugas::with([
                'modul.praktikum',
                'pengumpulan' => fn ($q) => $q->whereIn('daftar_praktikan_id', $dpIds->values())
                    ->select('id', 'tugas_id', 'daftar_praktikan_id', 'status_pengumpulan'),
            ])
                ->whereHas('modul', fn($q) => $q->whereIn('praktikum_id', $praktikumIds)->whereHas('praktikum',fn($p)=>$p->where('is_active',true)))
                ->where('is_published', true)
                ->get()
                ->map(function ($t) use ($dpIds) {
                    $dpId = $dpIds[$t->modul->praktikum_id] ?? null;
                    $pengumpulan = $dpId ? $t->pengumpulan->firstWhere('daftar_praktikan_id', $dpId) : null;
                    $t->sudah_kumpul = $pengumpulan && !in_array($pengumpulan->status_pengumpulan, ['revisi','draft'], true);
                    $t->status_tugas = $pengumpulan?->status_pengumpulan ?? 'belum_dikumpul';
                    return $t;
                });
        }

        $now = now();
        $tugasMendatang = $semuaTugas->filter(function ($t) use ($now) {
            return $t->deadline && \Carbon\Carbon::parse($t->deadline)->gte($now) && !$t->sudah_kumpul;
        })->sortBy('deadline')->values();

        $tugasTerlambat = $semuaTugas->filter(function ($t) use ($now) {
            return $t->deadline && \Carbon\Carbon::parse($t->deadline)->lt($now) && !$t->sudah_kumpul;
        })->sortByDesc('deadline')->values();

        $pengumumanPraktikum = Pengumuman::with(['praktikum', 'user'])
            ->forStudentDashboard($user->id)
            ->get();

        $pengumumanRekrutmen = Pengumuman::with(['praktikum', 'periode'])
            ->whereHas('praktikum', function ($q) {
                $q->where('is_active', true);
            })
            ->whereIn('tipe_sistem', ['buka', 'tutup'])
            ->where('is_published', true)
            ->orderByDesc('created_at')
            ->get();

        // Status pendaftaran asprak/koor
        $pengumumanRekrutmen = $pengumumanRekrutmen->filter(fn ($post) => $post->tipe_sistem !== 'buka' || $post->periode?->isSedangBuka())->toBase()->concat(
            app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class)->announcements($user->id)
        )->unique(fn ($post) => $post->tipe_sistem.':'.($post->periode_id ?? $post->id))->sortByDesc('created_at')->values();
        $statusAsprak = PendaftaranAsprak::where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->first();

        $currentYear = now()->year;
        $currentSemester = now()->month <= 6 ? 'Genap' : 'Ganjil';
        $defaultTahunAjaran = $currentSemester === 'Genap' ? $currentYear - 1 : $currentYear;
        $semesterLabel = "Semester {$currentSemester} {$defaultTahunAjaran}/" . ($defaultTahunAjaran + 1);

        $perPage = max(1, min(100, $request->integer('per_page', 5)));
        $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $tugasGabungan = collect($tugasTerlambat)->merge($tugasMendatang);
        $currentItems = $tugasGabungan->slice(($currentPage - 1) * $perPage, $perPage)->values();
        $tugasPaginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $currentItems,
            $tugasGabungan->count(),
            $perPage,
            $currentPage,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(), 'query' => $request->query()]
        );

        return view('eoffice::manajemen-praktikum.mahasiswa.dashboard', compact(
            'daftarPraktikan',
            'terdaftarDi',
            'tugasMendatang',
            'tugasTerlambat',
            'tugasPaginator',
            'pengumumanPraktikum',
            'pengumumanRekrutmen',
            'statusAsprak',
            'belumTerdaftar',
            'semesterLabel'
        ));
    }

}
