<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Illuminate\Support\Collection;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\PeriodePendaftaran;

class RegistrationResults
{
    public function model(string $type): string
    {
        return $type === 'koor' ? PendaftaranKoordinator::class : PendaftaranAsprak::class;
    }

    public function coordinatorSelected(string $practicumId): bool
    {
        return PendaftaranKoordinator::where('praktikum_id', $practicumId)
            ->where('status', '!=', 'rejected')
            ->where(fn ($q) => $q->where('status', 'approved')->orWhere('status_dosen', 'disetujui'))->exists();
    }

    public function isOpen(PeriodePendaftaran $window): bool
    {
        return $window->isSedangBuka();
    }

    public function ready(PeriodePendaftaran $window): bool
    {
        if ($this->isOpen($window) || ($window->dibuka_pada && $window->dibuka_pada->isFuture())) return false;
        $query = $this->model($window->jenis)::where('praktikum_id', $window->praktikum_id);
        // Review dosen bukan keputusan akhir penerimaan.
        if ($window->jenis === 'koor' && (clone $query)->where('status', 'approved')->exists()) return true;
        return (clone $query)->exists() && !(clone $query)->where('status', 'pending')->exists();
    }

    public function accepted(PeriodePendaftaran $window, int $viewerId): Collection
    {
        $query = $this->model($window->jenis)::where('praktikum_id', $window->praktikum_id);
        if (!(clone $query)->where('user_id', $viewerId)->exists() || !$this->ready($window)) return collect();
        return $query->where('status', 'approved')->with('user')->orderBy('id')->get()
            ->pluck('user')->filter()->unique('id')->values();
    }

    /** Read-time announcements: deadlines work without a cron job or writes on GET. */
    public function announcements(int $userId): Collection
    {
        $items = collect();
        foreach (['koor', 'asprak'] as $type) {
            $ids = $this->model($type)::where('user_id', $userId)->pluck('praktikum_id');
            $windows = PeriodePendaftaran::latestOpenedForActivePracticums($type)
                ->with('praktikum')->get();
            foreach ($windows as $window) {
                if ($this->isOpen($window)) continue;
                $label = $type === 'koor' ? 'Koordinator' : 'Asisten';
                $ready = $ids->contains($window->praktikum_id) && $this->ready($window);
                $items->push((object) [
                    'id' => ($ready ? 'hasil-' : 'tutup-').$window->id, 'tipe_sistem' => $ready ? 'hasil' : 'tutup',
                    'periode_id' => $window->id,
                    'praktikum_id' => $window->praktikum_id, 'praktikum' => $window->praktikum,
                    'judul' => ($ready ? 'Hasil Seleksi ' : 'Pendaftaran Ditutup — ').$label.' — '.$window->praktikum->nama,
                    'konten' => $ready ? 'Hasil seleksi telah tersedia. Klik Lihat Pengumuman untuk melihat daftar mahasiswa yang diterima.' : 'Pendaftaran telah ditutup. Tunggu informasi selanjutnya mengenai hasil seleksi.',
                    'created_at' => $window->updated_at ?? $window->created_at ?? now(),
                    'url' => route('eoffice.manprak.mahasiswa.daftar-asprak.index', [
                        'praktikum_id' => $window->praktikum_id, 'hasil' => $type,
                    ]),
                ]);
            }
        }
        return $items->sortByDesc('created_at')->values();
    }

    public function closeCoordinator(string $practicumId): void
    {
        PeriodePendaftaran::where('praktikum_id', $practicumId)->where('jenis', 'koor')
            ->where('is_aktif', true)->update(['is_aktif' => false, 'ditutup_pada' => now(), 'updated_at' => now()]);
    }
}
