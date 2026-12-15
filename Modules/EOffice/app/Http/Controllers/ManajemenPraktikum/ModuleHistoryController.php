<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum;

use App\Services\SupabaseStorage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\MateriModul;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\ManajemenPraktikum\PracticumAttachments;
use Modules\EOffice\Services\PengajuanModulService;

class ModuleHistoryController extends Controller
{
    private function authorizeSource(Request $request, Praktikum $praktikum, Praktikum $source): void
    {
        abort_unless($request->user(), 403);
        abort_unless($request->user()?->hasRole('superadmin')
            || (string) $praktikum->koor_id === (string) $request->user()?->id
            || $praktikum->dosens()->where('users.id', $request->user()?->id)->exists(), 403);
        abort_unless(app(PengajuanModulService::class)->sumberTerdahulu($praktikum)->whereKey($source->id)->exists(), 404);
    }

    public function show(Request $request, Praktikum $praktikum, Praktikum $source)
    {
        $this->authorizeSource($request, $praktikum, $source);
        $source->load(['modul.materi.user', 'pengajuanModul.pengaju', 'pengajuanModul.reviewer']);
        return view('eoffice::manajemen-praktikum.module-history', compact('praktikum', 'source'));
    }

    public function document(Request $request, Praktikum $praktikum, Praktikum $source, MateriModul $materi, SupabaseStorage $storage)
    {
        $this->authorizeSource($request, $praktikum, $source);
        abort_unless((string) $materi->modul?->praktikum_id === (string) $source->id, 404);
        $path = $materi->file_path;
        abort_unless(is_string($path) && $path !== '' && !str_contains($path, '..') && !str_contains($path, '\\') && !str_contains($path, ':') && !str_starts_with($path, '/'), 404);
        $file = $storage->download($path, 'eoffice');
        abort_unless($file, 404);
        return PracticumAttachments::response($file['content'], basename($path), true, '');
    }
}
