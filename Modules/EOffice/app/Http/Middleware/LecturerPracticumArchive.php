<?php

namespace Modules\EOffice\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\EOffice\Models\{Praktikum, PengajuanModul, PendaftaranKoordinator, PeriodePendaftaran};

class LecturerPracticumArchive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethodSafe() || !str_starts_with($request->route()?->getName() ?? '', 'eoffice.manprak.dosen.')) {
            return $next($request);
        }

        $route = $request->route();
        $name = $route->getName();
        $id = $route->parameter('praktikumId') ?? $route->parameter('praktikum') ?? $request->input('praktikum_id');
        if (str_contains($name, '.pengajuan-modul.')) {
            $item = $route->parameter('pengajuan');
            $id = ($item instanceof PengajuanModul ? $item : PengajuanModul::findOrFail($item))->praktikum_id;
        } elseif (str_contains($name, '.pendaftaran-koor.')) {
            $id = PendaftaranKoordinator::findOrFail($route->parameter('id'))->praktikum_id;
        } elseif (str_contains($name, '.periode-pendaftaran.') && $route->parameter('id')) {
            $id = PeriodePendaftaran::findOrFail($route->parameter('id'))->praktikum_id;
        }

        // Fail closed for mutation endpoints without a resolvable practicum.
        abort_unless($id, 403, 'Praktikum untuk perubahan ini tidak ditemukan.');
        return DB::transaction(function () use ($id, $request, $next) {
            $practicum = Praktikum::whereKey($id instanceof Praktikum ? $id->id : $id)->lockForUpdate()->firstOrFail();
            abort_unless($practicum->is_active && $practicum->status === 'aktif', 403,
                'Praktikum nonaktif hanya dapat dibaca. Perubahan data tidak diperbolehkan.');
            return $next($request);
        });
    }
}
