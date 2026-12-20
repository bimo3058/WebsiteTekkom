<?php

namespace Modules\EOffice\Http\Controllers\ManajemenRuangan\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\EOffice\Services\RoomBookingService;

class RoomIntegrationController extends Controller
{
    protected RoomBookingService $bookingService;

    public function __construct(RoomBookingService $bookingService)
    {
        $this->bookingService = $bookingService;
    }

    /**
     * Endpoint API untuk mengecek ketersediaan seluruh ruangan.
     * Digunakan oleh Dropdown di Modul KP, Capstone, dan Kanvas Modul Praktikum.
     */
    public function checkAvailability(Request $request)
    {
        $request->validate([
            'tanggal' => 'required|date',
            'jam_mulai' => 'required',
            'jam_selesai' => 'required',
            'kapasitas' => 'nullable|integer',
            'kategori' => 'nullable|string',
            'bypass_h_min' => 'nullable|boolean',
            'source' => 'nullable|string',
        ]);

        $rawSource = $request->input('source');
        $normalizedSource = $rawSource !== null ? strtolower(trim((string) $rawSource)) : null;
        if ($normalizedSource === '') {
            $normalizedSource = null;
        }
        if (in_array($normalizedSource, ['kp', 'kerja_praktik', 'kerja praktik', 'kerjapraktik'], true)) {
            $normalizedSource = 'kp';
        }
        if ($normalizedSource !== null && !in_array($normalizedSource, ['kp', 'capstone', 'praktikum', 'kemahasiswaan'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Parameter source tidak valid.',
                'data' => [],
            ], 422);
        }

        $user = $request->user();
        $isPrivileged = $user && $user->hasAnyRole(['superadmin', 'admin_eoffice', 'dosen']);

        if ($normalizedSource === 'capstone' && !$isPrivileged) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk melihat ketersediaan Ruang Sidang.',
                'data' => [],
            ], 403);
        }

        try {
            $bypassHMin = $isPrivileged
                ? ($request->has('bypass_h_min')
                    ? filter_var($request->input('bypass_h_min'), FILTER_VALIDATE_BOOLEAN)
                    : true)
                : false;

            $rooms = $this->bookingService->getAvailableRooms(
                $request->input('tanggal'),
                $request->input('jam_mulai'),
                $request->input('jam_selesai'),
                $request->input('kapasitas'),
                $request->input('kategori'),
                $bypassHMin,
                $normalizedSource
            );

            return response()->json([
                'success' => true,
                'data' => $rooms,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'data' => [],
            ], 422);
        }
    }
}
