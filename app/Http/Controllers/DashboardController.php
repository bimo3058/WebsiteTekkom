<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\BankSoal\Services\DashboardAnnouncementService;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Models\Pengumuman;
use Modules\EOffice\Services\PeriodePendaftaranService;
use Modules\ManajemenMahasiswa\Models\Pengumuman as MkPengumuman;

class DashboardController extends Controller
{
    public function index(): View|RedirectResponse
    {
        $user = auth()->user();
        app(PeriodePendaftaranService::class)->tutupKadaluarsa();

        if ($user->hasRole('superadmin')) {
            return redirect()->route('superadmin.dashboard');
        }

        if ($user->hasRole('admin_banksoal'))      return redirect()->route('banksoal.dashboard');
        if ($user->hasRole('admin_capstone'))      return redirect()->route('capstone.dashboard');
        if ($user->hasRole('admin_eoffice'))       return redirect()->route('eoffice.dashboard');
        if ($user->hasRole('admin_kemahasiswaan')) return redirect()->route('manajemenmahasiswa.dashboard');
        if ($user->hasRole('admin_praktikum') && ! $user->hasAnyRole(['mahasiswa', 'dosen', 'gpm', 'pengurus_himpunan', 'alumni', 'dosen_koor', 'dpm', 'ketua_departemen'])) return redirect()->route('eoffice.manprak.admin.dashboard');

        $isMahasiswa        = $user->hasRole('mahasiswa');
        $isDosen            = $user->hasRole('dosen') || $user->hasRole('dosen_koor');
        $isAlumni           = $user->hasRole('alumni');
        $isPengurusHimpunan = $user->hasRole('pengurus_himpunan');

        // ── Module cards ────────────────────────────────────────────────────
        if ($isMahasiswa) {
            $bankSoalCard = [
                'icon'        => 'quiz',
                'title'       => 'Ujian Komprehensif',
                'description' => 'Ikuti ujian komprehensif online.',
                'route'       => 'komprehensif.mahasiswa.dashboard',
                'color'       => 'blue',
            ];
        } elseif ($isDosen) {
            $bankSoalCard = [
                'icon'        => 'description',
                'title'       => 'Manajemen RPS / Bank Soal',
                'description' => 'Buat dan kelola RPS mata kuliah.',
                'route'       => 'banksoal.dashboard',
                'color'       => 'blue',
            ];
        } else {
            $bankSoalCard = [
                'icon'        => 'menu_book',
                'title'       => 'Bank Soal',
                'description' => 'Akses soal dan riwayat ujian.',
                'route'       => 'banksoal.dashboard',
                'color'       => 'blue',
            ];
        }

        if ($isMahasiswa || $isPengurusHimpunan) {
            $manajemenTitle = $isPengurusHimpunan ? 'Forum & Kegiatan' : 'Forum Mahasiswa';
            $manajemenDesc  = 'Kegiatan, prestasi, dan forum mahasiswa.';
        } elseif ($isAlumni) {
            $manajemenTitle = 'Portal Alumni';
            $manajemenDesc  = 'Informasi alumni dan jaringan.';
        } else {
            $manajemenTitle = 'Manajemen Mahasiswa';
            $manajemenDesc  = 'Kegiatan, alumni, dan forum mahasiswa.';
        }

        $cards = [
            $bankSoalCard,
            [
                'icon'        => 'school',
                'title'       => 'Capstone & TA',
                'description' => $isMahasiswa
                    ? 'Lihat progress capstone dan tugas akhir.'
                    : 'Manajemen capstone dan tugas akhir.',
                'route'       => 'capstone.dashboard',
                'color'       => 'purple',
            ],
            [
                'icon'        => 'groups',
                'title'       => $manajemenTitle,
                'description' => $manajemenDesc,
                'route'       => 'manajemenmahasiswa.dashboard',
                'color'       => 'green',
            ],
            [
                'icon'        => 'folder_open',
                'title'       => 'E-Office',
                'description' => $isMahasiswa
                    ? 'Praktikum, peminjaman ruangan, dan kerja praktik.'
                    : 'Manajemen praktikum, peminjaman ruangan, dan kerja praktik.',
                'route'       => 'eoffice.dashboard',
                'color'       => 'orange',
            ],
        ];

        // ── Announcements ────────────────────────────────────────────────────
        // Tab eoffice: gabungan periode pendaftaran aktif + pengumuman praktikum published (maks 5 terbaru)
        $eofficeItems = collect();

        // 1. Periode pendaftaran yang sedang aktif/baru dibuka (maks 3 terbaru)
        $periodeAktif = PeriodePendaftaran::with('praktikum')
            ->where('is_aktif', true)
            ->where(fn ($q) => $q->whereNull('dibuka_pada')->orWhere('dibuka_pada', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ditutup_pada')->orWhere('ditutup_pada', '>', now()))
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();

        foreach ($periodeAktif as $periode) {
            if (!$periode->isSedangBuka()) continue;
            $jenisLabel = match ($periode->jenis) {
                'koor' => 'Koordinator',
                'asprak' => 'Asisten Praktikum',
                'praktikan' => 'Praktikan',
                default => ucfirst($periode->jenis),
            };
            $deadline = $periode->ditutup_pada
                ? ' · Batas: ' . $periode->ditutup_pada->format('d M Y H:i')
                : '';

            $url = null;
            if ($isMahasiswa) {
                $url = route('eoffice.manprak.mahasiswa.daftar-asprak.index', ['praktikum_id' => $periode->praktikum_id]);
            }

            $eofficeItems->push([
                'module' => 'eoffice',
                'date'   => $periode->created_at?->diffForHumans() ?? '',
                'title'  => "📢 Pendaftaran {$jenisLabel} Dibuka — {$periode->praktikum?->nama}",
                'body'   => $periode->nama . $deadline,
                'pinned' => true,
                '_ts'    => $periode->created_at?->timestamp ?? 0,
                'url'    => $url,
                'badge'  => 'eoffice',
            ]);
        }

        // 2. Pengumuman praktikum yang published (maks 2 terbaru untuk total 5)
        $pengumumanPraktikum = Pengumuman::query()
            ->with('periode')
            ->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('tipe_sistem')->orWhere('tipe_sistem', 'buka'))
            ->orderByDesc('created_at')
            ->limit(2)
            ->get();

        foreach ($pengumumanPraktikum as $peng) {
            if ($peng->tipe_sistem === 'buka' && !$peng->periode?->isSedangBuka()) continue;
            $url = null;
            if ($isMahasiswa) {
                if ($peng->tipe_sistem === 'buka') {
                    $url = route('eoffice.manprak.mahasiswa.daftar-asprak.index', ['praktikum_id' => $peng->praktikum_id]);
                } else {
                    $url = route('eoffice.manprak.mahasiswa.pengumuman.index', ['praktikum_id' => $peng->praktikum_id]);
                }
            }

            $eofficeItems->push([
                'module' => 'eoffice',
                'date'   => $peng->created_at?->diffForHumans() ?? '',
                'title'  => $peng->judul,
                'body'   => $peng->konten,
                'pinned' => false,
                '_ts'    => $peng->created_at?->timestamp ?? 0,
                'url'    => $url,
                'badge'  => 'eoffice',
            ]);
        }

        // Sort eoffice: pinned dulu, lalu by timestamp terbaru, maks 5
        foreach (app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class)->announcements(auth()->id()) as $result) {
            $eofficeItems->push([
                'module' => 'eoffice', 'date' => $result->created_at?->diffForHumans() ?? '',
                'title' => $result->judul, 'body' => $result->konten,
                'pinned' => true, '_ts' => $result->created_at?->timestamp ?? 0,
                'url' => $result->url, 'badge' => 'eoffice',
            ]);
        }
        $eofficeItems = $eofficeItems
            ->sortByDesc(fn ($i) => [$i['pinned'] ? 1 : 0, $i['_ts'] ?? 0])
            ->take(5)
            ->values()
            ->all();

        // Tab kemahasiswaan: pengumuman published dari ManajemenMahasiswa (5 terbaru, pinned global dulu)
        $kemahasiswaanItems = MkPengumuman::published()
            ->orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get()
            ->map(fn ($p) => [
                'module' => 'kemahasiswaan',
                'date'   => ($p->published_at ?? $p->created_at)?->diffForHumans() ?? '',
                'title'  => $p->judul,
                'body'   => Str::limit(strip_tags($p->konten), 120),
                'pinned' => (bool) $p->is_pinned,
                'url'    => route('manajemenmahasiswa.pengumuman.show', $p->id),
                '_ts'    => ($p->published_at ?? $p->created_at)?->timestamp ?? 0,
                'badge'  => 'kemahasiswaan',
            ])
            ->all();

        // ── Bank Soal: Role-specific announcements ────────
        $bankSoalAnnouncements = [];
        $userRoles = $user->roles->pluck('name')->toArray();

        try {
            $bankSoalAnnouncements = collect(
                app(DashboardAnnouncementService::class)->getForDashboard($user->id, $userRoles)
            )->map(function ($item) {
                $item['badge'] = $item['badge'] ?? 'bank_soal';
                return $item;
            })->take(5)->values()->all();
        } catch (\Throwable $e) {
            logger()->warning('DashboardAnnouncementService failed: ' . $e->getMessage());
        }

        $announcements = [
            'bank_soal'     => $bankSoalAnnouncements,
            'capstone'      => [],
            'kemahasiswaan' => $kemahasiswaanItems,
            'eoffice'       => $eofficeItems,
        ];

        // Tab "all" = maksimal 3 terbaru per modul, digabung dan diurutkan (pinned dulu, timestamp terbaru)
        $allItems = collect();
        foreach ($announcements as $key => $items) {
            $limitedPerModule = collect($items)->take(3);
            foreach ($limitedPerModule as $item) {
                $item['badge'] = $item['badge'] ?? $key;
                $allItems->push(array_merge($item, ['module' => $key]));
            }
        }
        $announcements['all'] = $allItems
            ->sortByDesc(fn ($i) => [$i['pinned'] ? 1 : 0, $i['_ts'] ?? 0])
            ->values()
            ->all();

        $announcementCounts = [
            'all'           => count($announcements['all']),
            'bank_soal'     => count($announcements['bank_soal']),
            'capstone'      => count($announcements['capstone']),
            'kemahasiswaan' => count($announcements['kemahasiswaan']),
            'eoffice'       => count($announcements['eoffice']),
        ];

        return view('dashboard', compact('cards', 'announcements', 'announcementCounts'));
    }
}
