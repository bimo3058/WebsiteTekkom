<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\Pengumuman;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\NotifikasiService;
use Modules\EOffice\Services\PeriodePendaftaranService;

class RegistrationWindowEditor
{
    public function hasApplicants(PeriodePendaftaran $window): bool
    {
        // Legacy applications have no periode_id: protect all applications of this practicum/type.
        $model = $window->jenis === 'koor' ? PendaftaranKoordinator::class : PendaftaranAsprak::class;

        return $model::where('praktikum_id', $window->praktikum_id)->exists();
    }

    public function edit(Request $request, int $id, string $type): void
    {
        $this->locked($id, $type, function ($window) use ($request) {
            $data = $request->validate([
                'nama' => 'nullable|string|max:255', 'judul' => 'nullable|string|max:255',
                'deskripsi' => 'nullable|string|max:500',
                'dibuka_pada' => 'nullable|date', 'ditutup_pada' => 'required|date',
                'nama_berkas_tambahan' => 'nullable|string|max:255',
                'jenis_berkas_tambahan' => 'nullable|string|max:255',
                'keterangan_berkas_tambahan' => 'nullable|string|max:1000',
            ]);
            $applicants = $this->hasApplicants($window);
            if ($window->jenis === 'koor' && app(RegistrationResults::class)->coordinatorSelected($window->praktikum_id)) {
                throw ValidationException::withMessages(['pendaftaran' => 'Koordinator sudah dipilih. Pendaftaran tidak dapat dibuka kembali.']);
            }
            foreach (['dibuka_pada', 'nama_berkas_tambahan', 'jenis_berkas_tambahan', 'keterangan_berkas_tambahan'] as $field) {
                if (! $request->exists($field)) {
                    continue;
                }
                $old = $window->$field;
                $new = $data[$field] ?? null;
                $same = $field === 'dibuka_pada'
                    ? (($old === null && ! $new) || ($old && $new && $old->equalTo(Carbon::parse($new))))
                    : (string) $old === (string) $new;
                if ($applicants && ! $same) {
                    throw ValidationException::withMessages([$field => 'Sudah ada pelamar. Waktu mulai dan persyaratan berkas dikunci.']);
                }
            }
            $end = Carbon::parse($data['ditutup_pada']);
            $start = $data['dibuka_pada'] ?? $window->dibuka_pada;
            if (($start && $end->lt(Carbon::parse($start))) || ($applicants && $window->ditutup_pada && $end->lt($window->ditutup_pada))) {
                throw ValidationException::withMessages(['ditutup_pada' => 'Waktu selesai tidak boleh mendahului waktu mulai atau dipersingkat setelah ada pelamar.']);
            }
            // Saving a future deadline also repairs windows extended before reopening was supported.
            $expired = $window->ditutup_pada && $window->ditutup_pada->lte(now());
            $reopened = (! $window->is_aktif || $expired) && $end->gt(now());
            $data['is_aktif'] = $end->gt(now());
            $window->update($data);
            if ($reopened) {
                $window->loadMissing('praktikum');
                $label = app(PeriodePendaftaranService::class)->jenisLabel($window->jenis);
                $title = "Pendaftaran {$label} Dibuka Kembali";
                $message = "Pendaftaran {$label} untuk praktikum {$window->praktikum->nama} dibuka kembali. Batas pendaftaran: {$end->format('d M Y H:i')}.";
                // Retain old announcements as history, without displaying a stale closed notice.
                Pengumuman::where('periode_id', $window->id)->whereIn('tipe_sistem', ['buka', 'tutup'])->delete();
                Pengumuman::create([
                    'praktikum_id' => $window->praktikum_id, 'periode_id' => $window->id,
                    'user_id' => auth()->id(), 'judul' => $title,
                    'konten' => $message, 'is_published' => true, 'tipe_sistem' => 'buka',
                ]);
                app(NotifikasiService::class)->kirimKeSemuaUser($title, $message);
            }
        });
    }

    public function delete(int $id, string $type): void
    {
        $this->locked($id, $type, function ($window) {
            if ($this->hasApplicants($window)) {
                throw ValidationException::withMessages(['pendaftaran' => 'Pendaftaran sudah memiliki pelamar. Gunakan Tutup Pendaftaran, bukan hapus.']);
            }
            Pengumuman::where('periode_id', $window->id)->delete();
            $window->delete();
        });
    }

    private function locked(int $id, string $type, callable $callback): void
    {
        DB::transaction(function () use ($id, $type, $callback) {
            $candidate = PeriodePendaftaran::where('jenis', $type)->findOrFail($id);
            $practicum = Praktikum::lockForUpdate()->findOrFail($candidate->praktikum_id);
            $allowed = $type === 'koor'
                ? $practicum->dosens()->where('users.id', auth()->id())->exists()
                : (string) $practicum->koor_id === (string) auth()->id();
            abort_unless($allowed, 403);
            abort_unless($practicum->status === 'aktif', 403, 'Praktikum nonaktif tidak dapat membuka pendaftaran.');
            $window = PeriodePendaftaran::where('jenis', $type)->lockForUpdate()->findOrFail($id);
            $callback($window);
        });
    }
}
