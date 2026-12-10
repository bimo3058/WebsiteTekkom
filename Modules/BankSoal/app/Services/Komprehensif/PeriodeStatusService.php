<?php

namespace Modules\BankSoal\Services\Komprehensif;

use Modules\BankSoal\Models\Komprehensif\PeriodeUjian;

class PeriodeStatusService
{
    public function sync(): void
    {
        $today = now()->toDateString();

        PeriodeUjian::where('status', '!=', 'selesai')
            ->where(function ($query) use ($today) {
                $query->where(function ($query) use ($today) {
                    $query->whereNotNull('tanggal_selesai_ujian')
                        ->where('tanggal_selesai_ujian', '<', $today);
                })->orWhere(function ($query) use ($today) {
                    $query->whereNull('tanggal_selesai_ujian')
                        ->where('tanggal_selesai', '<', $today);
                });
            })
            ->update(['status' => 'selesai']);

        PeriodeUjian::where('status', 'draft')
            ->where('tanggal_mulai', '<=', $today)
            ->update(['status' => 'aktif']);

        PeriodeUjian::where('status', 'aktif')
            ->where('tanggal_mulai', '>', $today)
            ->update(['status' => 'draft']);
    }
}
