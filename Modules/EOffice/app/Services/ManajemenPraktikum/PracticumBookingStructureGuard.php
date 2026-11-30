<?php

namespace Modules\EOffice\Services\ManajemenPraktikum;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Models\Praktikum;

class PracticumBookingStructureGuard
{
    public const MESSAGE = 'Masih ada peminjaman ruang menunggu atau disetujui. Koordinator CERC perlu membatalkan booking terdampak terlebih dahulu sebelum mengubah shift atau struktur modul, lalu ajukan jadwal baru.';

    public function hasActiveBookings(string $practicumId): bool
    {
        // Read the actual MR status too: meeting state may not yet be synchronized.
        return DB::table('eo_prak_booking_meetings as meeting')
            ->leftJoin('eo_mr_peminjamans as booking', 'booking.id', '=', 'meeting.booking_id')
            ->where('meeting.praktikum_id', $practicumId)
            ->where(function ($query) {
                $query->whereIn('booking.status', ['menunggu', 'disetujui'])
                    ->orWhere(fn ($missing) => $missing->whereNull('booking.id')->whereIn('meeting.state', ['pending', 'approved']));
            })->exists();
    }

    public function assertNoBookings(string $practicumId, string $field = 'pengajuan'): void
    {
        if ($this->hasActiveBookings($practicumId)) {
            throw ValidationException::withMessages([$field => self::MESSAGE]);
        }
    }

    public function assertShiftsUnchanged(Praktikum $practicum, array $shifts): void
    {
        $normalize = fn ($values) => collect($values)->map(fn ($shift) => trim((string) $shift))
            ->filter(fn ($shift) => $shift !== '')->unique()->sort()->values()->all();
        $current = DB::table('eo_prak_daftar_praktikan')->where('praktikum_id', $practicum->id)->pluck('shift');
        if ($normalize($current) !== $normalize($shifts)) {
            $this->assertNoBookings($practicum->id, 'pembagian');
        }
    }
}
