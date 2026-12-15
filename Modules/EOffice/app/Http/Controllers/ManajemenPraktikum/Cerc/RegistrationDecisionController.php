<?php

namespace Modules\EOffice\Http\Controllers\ManajemenPraktikum\Cerc;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService;

class RegistrationDecisionController extends Controller
{
    public function approve(Request $request, int $id, string $type, RegistrationDecisionService $service)
    {
        $service->decide($type, $id, true, $request->user());
        return back()->with('success', 'Pendaftaran disetujui oleh Koordinator CERC.');
    }

    public function reject(Request $request, int $id, string $type, RegistrationDecisionService $service)
    {
        $data = $request->validate(['alasan_penolakan' => 'nullable|string|max:1000']);
        $service->decide($type, $id, false, $request->user(), $data['alasan_penolakan'] ?? null);
        return back()->with('success', 'Pendaftaran ditolak oleh Koordinator CERC.');
    }
}
