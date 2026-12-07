<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum;

use App\Services\SupabaseStorage;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Models\PengajuanModulItem;
use Modules\EOffice\Services\ManajemenPraktikum\PracticumAttachments;

class ModuleDraftFileController extends Controller
{
    private function authorizeItem(Request $request, PengajuanModulItem $item, bool $write): void
    {
        abort_unless($request->user(), 403);
        $parent = $item->pengajuan->praktikum;
        $coordinator = (string) $parent?->koor_id === (string) $request->user()?->id;
        abort_unless($coordinator || (!$write && ($request->user()?->hasRole('superadmin')
            || $parent?->dosens()->where('users.id', $request->user()?->id)->exists())), 403);
        abort_unless($item->hasFileSnapshotAttribute(), 422, PengajuanModulItem::SNAPSHOT_UNAVAILABLE);
        if ($write) {
            abort_unless($parent->is_active && $item->pengajuan->dapatDiedit() && !$parent->started_at && $parent->status_pelaksanaan !== 'berjalan' && $item->aksi !== 'hapus', 422);
            abort_if($item->file_snapshot === null && $item->modul_sumber_id, 422, 'Buat ulang draft lama agar snapshot file tersedia.');
        }
    }

    public function store(Request $request, PengajuanModulItem $item, SupabaseStorage $storage)
    {
        abort(410, 'Pengajuan hanya mencakup judul modul. Unggah materi dilakukan pada modul aktif.');
    }

    public function destroy(Request $request, PengajuanModulItem $item, int $index)
    {
        abort(410, 'Perubahan berkas dalam pengajuan modul sudah ditutup.');
    }

    public function show(Request $request, PengajuanModulItem $item, int $index, SupabaseStorage $storage)
    {
        $this->authorizeItem($request, $item, false);
        $files = $item->file_snapshot ?? [];
        abort_unless(isset($files[$index]), 404);
        $path = $files[$index]['file_path'] ?? null;
        abort_unless(is_string($path) && $path !== '' && !str_contains($path, '..') && !str_contains($path, '\\') && !str_contains($path, ':') && !str_starts_with($path, '/'), 404);
        $file = $storage->download($path, 'eoffice');
        abort_unless($file, 404, 'Dokumen tidak tersedia.');
        return PracticumAttachments::response($file['content'], basename($path), true, '');
    }
}
