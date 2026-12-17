<?php

namespace Modules\EOffice\Http\Controllers\ManajemenRuangan\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Modules\EOffice\Models\Ruangan;
use Modules\EOffice\Models\Peminjaman;
use Modules\EOffice\Models\Pengaturan;
use Modules\EOffice\Models\TanggalLibur;

class UserPeminjamanController extends Controller
{
    // Feature 2 & 3: Catalog & Interactive Calendar Booking
    public function booking(Request $request)
    {
        $ruangans = Ruangan::where('is_active', true)
            ->where('kategori', '!=', Ruangan::KATEGORI_SIDANG)
            ->with([
                'fotos',
                'peminjamans' => function ($q) {
                    $q->where('tanggal_pinjam', now()->format('Y-m-d'))
                        ->whereIn('status', ['menunggu', 'disetujui']);
                }
            ])
            ->orderBy('nama')
            ->get();

        $pendingCount = Peminjaman::where('user_id', auth()->id())
            ->whereIn('status', ['menunggu'])
            ->count();

        return view('eoffice::manajemen-ruangan.user.booking.index', compact('ruangans', 'pendingCount'));
    }

    // Room Detail Page
    public function showRuangan($id)
    {
        $room = Ruangan::where('is_active', true)
            ->where('kategori', '!=', Ruangan::KATEGORI_SIDANG)
            ->with('fotos')
            ->findOrFail($id);
        $fasilitas = is_array($room->fasilitas) ? $room->fasilitas : (json_decode($room->fasilitas, true) ?? []);

        // Upcoming bookings for this room (next 7 days)
        $upcomingBookings = Peminjaman::where('ruangan_id', $id)
            ->whereBetween('tanggal_pinjam', [\Carbon\Carbon::today()->format('Y-m-d'), \Carbon\Carbon::today()->addDays(6)->format('Y-m-d')])
            ->whereIn('status', ['menunggu', 'disetujui'])
            ->orderBy('tanggal_pinjam')
            ->orderBy('jam_mulai')
            ->get();

        $kalenderUrl = route('eoffice.peminjaman.user.kalender', ['ruangan_id' => $id]);

        return view('eoffice::manajemen-ruangan.user.booking.detail', compact('room', 'fasilitas', 'upcomingBookings', 'kalenderUrl'));
    }

    public function storeBooking(Request $request)
    {
        $user = auth()->user();
        $isPhoneLocked = !empty($user->whatsapp);

        $request->validate([
            'ruangan_id' => [
                'required',
                Rule::exists('eo_mr_ruangans', 'id')
                    ->where('is_active', true)
                    ->whereNot('kategori', Ruangan::KATEGORI_SIDANG),
            ],
            'nomor_telepon' => $isPhoneLocked
                ? 'required|string|max:30'
                : [
                    'required',
                    'string',
                    'regex:/^(?:\+62|62|0)8[1-9][0-9]{7,10}$/',
                    function ($attribute, $value, $fail) {
                        $digits = preg_replace('/[^0-9]/', '', (string) $value);
                        // Cegah pola digit berulang ekstrem (seperti 081111111111 atau 082222222222)
                        if (preg_match('/(.)\1{7,}/', $digits)) {
                            $fail('Nomor WhatsApp tidak valid. Masukkan nomor seluler aktif yang benar.');
                        }
                    },
                ],
            'tujuan' => 'required|string|max:500',
            'tanggal_pinjam' => 'required|date',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'file_berkas' => 'required|file|mimes:pdf|max:2048'
        ], [
            'ruangan_id.required' => 'Ruangan wajib dipilih.',
            'ruangan_id.exists' => 'Ruangan yang dipilih sedang dinonaktifkan atau tidak tersedia untuk peminjaman umum.',
            'nomor_telepon.required' => 'Nomor telepon / WhatsApp wajib diisi.',
            'nomor_telepon.regex' => 'Nomor WhatsApp tidak valid. Masukkan nomor seluler aktif Indonesia (contoh: 08123456789).',
            'jam_mulai.required' => 'Jam mulai peminjaman wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai tidak valid (contoh: 08:00).',
            'jam_selesai.required' => 'Jam selesai peminjaman wajib diisi.',
            'jam_selesai.date_format' => 'Format jam selesai tidak valid (contoh: 10:00).',
            'jam_selesai.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
        ]);

        // Sanitasi dan standardisasi format nomor telepon / WhatsApp
        $rawPhone = trim((string) $request->nomor_telepon);
        $cleanDigits = preg_replace('/[^0-9]/', '', $rawPhone);

        if (str_starts_with($cleanDigits, '628')) {
            $nomorTelepon = '0' . substr($cleanDigits, 2);
            $waProfile = '+62' . substr($cleanDigits, 2);
        } elseif (str_starts_with($cleanDigits, '08')) {
            $nomorTelepon = $cleanDigits;
            $waProfile = '+62' . substr($cleanDigits, 1);
        } elseif (str_starts_with($cleanDigits, '8')) {
            $nomorTelepon = '0' . $cleanDigits;
            $waProfile = '+62' . $cleanDigits;
        } else {
            $nomorTelepon = !empty($cleanDigits) ? $cleanDigits : $rawPhone;
            $waProfile = !empty($cleanDigits) ? '+' . $cleanDigits : null;
        }

        // Jika profil user belum memiliki nomor WhatsApp, otomatis simpan ke profil user
        if (empty($user->whatsapp) && !empty($waProfile)) {
            $user->updateQuietly([
                'whatsapp' => $waProfile,
            ]);

            // Sinkronisasi ke direktori kemahasiswaan jika ada
            try {
                if (class_exists(\Modules\ManajemenMahasiswa\Models\Kemahasiswaan::class)) {
                    \Modules\ManajemenMahasiswa\Models\Kemahasiswaan::where('user_id', $user->id)
                        ->where(function ($q) {
                            $q->whereNull('kontak')->orWhere('kontak', '');
                        })
                        ->update(['kontak' => $waProfile]);
                }
            } catch (\Throwable $e) {
                // Silently continue
            }
        } elseif (!empty($user->whatsapp)) {
            // Jika profil sudah memiliki nomor resmi, gunakan nomor dari profil untuk menjaga integritas data
            $userDigits = preg_replace('/[^0-9]/', '', $user->whatsapp);
            if (str_starts_with($userDigits, '628')) {
                $nomorTelepon = '0' . substr($userDigits, 2);
            } elseif (str_starts_with($userDigits, '08')) {
                $nomorTelepon = $userDigits;
            }
        }

        // Interceptor: Cek status blacklist / Banned account 
        $blacklist = \Modules\EOffice\Models\MrBlacklist::where('user_id', auth()->id())->first();
        if ($blacklist) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['Suspend' => 'Akun Anda sedang ditangguhkan dari layanan peminjaman ruangan. Alasan: ' . ($blacklist->alasan ?? 'Pelanggaran ketentuan')]);
        }

        // Cek hari libur
        $isHoliday = TanggalLibur::where('tanggal', $request->tanggal_pinjam)->exists();
        if ($isHoliday) {
            return redirect()->back()->withErrors('Tidak dapat melakukan peminjaman. Tanggal yang Anda pilih adalah hari libur.');
        }

        // Cek akhir pekan (Sabtu/Minggu)
        $dayOfWeek = \Carbon\Carbon::parse($request->tanggal_pinjam)->format('N');
        $bukaAkhirPekan = filter_var(Pengaturan::where('key', 'buka_akhir_pekan')->value('value') ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$bukaAkhirPekan && ($dayOfWeek == 6 || $dayOfWeek == 7)) {
            return redirect()->back()->withErrors('Peminjaman tidak tersedia pada akhir pekan (Sabtu/Minggu).');
        }

        // Cek jam operasional
        $jamBuka = substr((string) (Pengaturan::where('key', 'jam_buka')->value('value') ?? '08:00'), 0, 5);
        $jamTutup = substr((string) (Pengaturan::where('key', 'jam_tutup')->value('value') ?? '16:00'), 0, 5);
        if ($request->jam_mulai < $jamBuka || $request->jam_selesai > $jamTutup) {
            return redirect()->back()->withErrors("Jam peminjaman harus berada di dalam jam operasional ({$jamBuka} - {$jamTutup}).");
        }

        // Cek batas minimum H- booking
        $batasHMinBooking = (int) (Pengaturan::where('key', 'batas_h_min_booking')->value('value') ?? 0);
        $minDate = \Carbon\Carbon::today()->addDays($batasHMinBooking);
        if (\Carbon\Carbon::parse($request->tanggal_pinjam)->startOfDay()->lt($minDate)) {
            return redirect()->back()->withErrors("Peminjaman gagal! Pengajuan harus dilakukan sekurang-kurangnya H-{$batasHMinBooking} dari tanggal pemakaian.");
        }

        // Cek peminjaman jam lampau pada hari yang sama
        $todayDate = now()->format('Y-m-d');
        $currentTime = now()->format('H:i');
        if ($request->tanggal_pinjam === $todayDate && $request->jam_mulai <= $currentTime) {
            return redirect()->back()
                ->withInput()
                ->withErrors(['Jam Terlewat' => 'Waktu mulai peminjaman tidak boleh menggunakan jam yang telah berlalu hari ini.']);
        }

        $filePath = null;

        try {
            DB::transaction(function () use ($request, $nomorTelepon, &$filePath, $dayOfWeek) {
                // 1. Pessimistic Lock: Gembok baris ruangan agar submit bersamaan di milidetik yang sama mengantre tertib
                $ruangan = Ruangan::where('id', $request->ruangan_id)->lockForUpdate()->first();
                if (!$ruangan || !$ruangan->is_active) {
                    throw new \Exception('Ruangan yang dipilih tidak ditemukan atau sedang tidak aktif.');
                }

                // 2. Pengecekan Bentrok Jadwal Peminjaman (Global Checks) di dalam transaksi terkunci
                // Mengunci jika sudah disetujui, atau masih menunggu milik user sendiri (cegah double-submit) / agenda akademik
                $isConflict = Peminjaman::where('ruangan_id', $request->ruangan_id)
                    ->where('tanggal_pinjam', $request->tanggal_pinjam)
                    ->where(function ($statusQ) {
                        $statusQ->where('status', 'disetujui')
                            ->orWhere(function ($pendingQ) {
                                $pendingQ->where('status', 'menunggu')
                                    ->where(function ($subQ) {
                                        $subQ->where('user_id', auth()->id())
                                            ->orWhereNotNull('source');
                                    });
                            });
                    })
                    ->where(function ($query) use ($request) {
                        $query->where('jam_mulai', '<', $request->jam_selesai)
                            ->where('jam_selesai', '>', $request->jam_mulai);
                    })
                    ->exists();

                if ($isConflict) {
                    throw new \Exception('Mohon maaf, Ruangan tersebut telah lebih dulu disetujui, sedang diajukan untuk agenda akademik, atau Anda sudah memiliki pengajuan menunggu pada rentang jam tersebut.');
                }

                // 3. Pengecekan Bentrok Jadwal Internal (Akademik, Kuliah, Rapat)
                $isInternalConflict = \Modules\EOffice\Models\MrJadwalInternal::where('ruangan_id', $request->ruangan_id)
                    ->where(function ($query) use ($request, $dayOfWeek) {
                        $query->where(function ($q) use ($dayOfWeek, $request) {
                            $q->where('tipe_jadwal', 'rutin')
                                ->where('hari', $dayOfWeek)
                                ->where(function ($tq) use ($request) {
                                    $tq->whereNull('tgl_mulai_efektif')
                                        ->orWhere('tgl_mulai_efektif', '<=', $request->tanggal_pinjam);
                                })
                                ->where(function ($tq) use ($request) {
                                    $tq->whereNull('tgl_selesai_efektif')
                                        ->orWhere('tgl_selesai_efektif', '>=', $request->tanggal_pinjam);
                                });
                        })->orWhere(function ($q) use ($request) {
                            $q->where('tipe_jadwal', 'spesifik')->where('tanggal_spesifik', $request->tanggal_pinjam);
                        });
                    })
                    ->where(function ($query) use ($request) {
                        $query->where('jam_mulai', '<', $request->jam_selesai)
                            ->where('jam_selesai', '>', $request->jam_mulai);
                    })
                    ->first();

                if ($isInternalConflict) {
                    throw new \Exception('Mohon maaf, ruangan terblokir secara otomatis karena terbentrok dengan Agenda Internal Kampus (Kategori: ' . $isInternalConflict->kategori . ').');
                }

                // 4. Upload ke Cloud Supabase setelah seluruh validasi & cek bentrok lolos
                if ($request->hasFile('file_berkas')) {
                    $filePath = app(\App\Services\SupabaseStorage::class)->upload($request->file('file_berkas'), 'eo_mr_berkas', 'eoffice');
                }

                // 5. Simpan Pengajuan Peminjaman
                Peminjaman::create([
                    'user_id' => auth()->id(),
                    'ruangan_id' => $request->ruangan_id,
                    'nomor_telepon' => $nomorTelepon,
                    'tujuan' => $request->tujuan,
                    'tanggal_pinjam' => $request->tanggal_pinjam,
                    'jam_mulai' => $request->jam_mulai,
                    'jam_selesai' => $request->jam_selesai,
                    'berkas_pendukung' => $filePath,
                    'status' => 'menunggu',
                    'created_by' => auth()->id()
                ]);
            });

            $feedbackMsg = 'Form Booking Ruangan berhasil diajukan dan masuk ke daftar tunggu persetujuan Admin.';

            return redirect()->route('eoffice.peminjaman.user.saya')
                ->with('success', $feedbackMsg);

        } catch (\Exception $e) {
            if ($filePath) {
                try {
                    app(\App\Services\SupabaseStorage::class)->delete($filePath, 'eoffice');
                } catch (\Throwable $cleanupEx) {
                    // Abaikan error cleanup agar pesan error utama tetap tampil ke user
                }
            }

            return redirect()->back()
                ->withInput()
                ->withErrors(['Bentrok' => $e->getMessage()]);
        }
    }

    public function kalender(Request $request)
    {
        $today = \Carbon\Carbon::today();

        // --- Week Mode ---
        $weekStart = $request->get('week_start')
            ? \Carbon\Carbon::parse($request->get('week_start'))
            : $today->copy();
        $weekEnd = $weekStart->copy()->addDays(6);

        // Handle Room Filter & Sensible Default
        $selectedRoomId = $request->get('ruangan_id');
        $selectedKategori = $request->get('kategori');

        $allRuangansQuery = Ruangan::where('is_active', true)
            ->where('kategori', '!=', Ruangan::KATEGORI_SIDANG)
            ->orderBy('nama');

        // List semua ruangan (yang boleh dipinjam mahasiswa) untuk dropdown filter
        $allRuangansDaftar = $allRuangansQuery->get();
        $kategoriList = $allRuangansDaftar->pluck('kategori')->filter()->unique()->values();

        // Validasi input kategori jika URL dimanipulasi dengan kategori selain yang diizinkan
        if ($selectedKategori && !in_array($selectedKategori, Ruangan::KATEGORI_MAHASISWA) && $selectedKategori !== 'Semua Kategori' && $selectedKategori !== 'Semua') {
            $selectedKategori = null;
        }

        // Sensible Default: Jika tidak ada ruangan/kategori yang dipilih, default ke Kelas
        if (!$selectedRoomId && !$selectedKategori) {
            $selectedKategori = Ruangan::KATEGORI_KELAS;
        }

        if ($selectedRoomId) {
            $ruangans = $allRuangansDaftar->where('id', $selectedRoomId)->values();
        } elseif ($selectedKategori && $selectedKategori !== 'Semua Kategori') {
            $ruangans = $allRuangansDaftar->where('kategori', $selectedKategori)->values();
        } else {
            $ruangans = $allRuangansDaftar;
        }

        // Fetch bookings for the week range
        $bookingsRaw = Peminjaman::with('user:id,name')
            ->whereBetween('tanggal_pinjam', [$weekStart->format('Y-m-d'), $weekEnd->format('Y-m-d')])
            ->whereIn('status', ['menunggu', 'disetujui'])
            ->get(['id', 'user_id', 'ruangan_id', 'tanggal_pinjam', 'jam_mulai', 'jam_selesai', 'status', 'tujuan', 'source', 'source_id']);

        // Ambil Data Hari Libur (khusus rentang minggu aktif) dan Jam Operasional
        $holidays = TanggalLibur::whereBetween('tanggal', [$weekStart->format('Y-m-d'), $weekEnd->format('Y-m-d')])
            ->pluck('keterangan', 'tanggal')->toArray();
        $jamBuka = Pengaturan::where('key', 'jam_buka')->value('value') ?? '08:00';
        $jamTutup = Pengaturan::where('key', 'jam_tutup')->value('value') ?? '16:00';
        $bukaAkhirPekan = filter_var(Pengaturan::where('key', 'buka_akhir_pekan')->value('value') ?? false, FILTER_VALIDATE_BOOLEAN);
        $batasHMinBooking = (int) (Pengaturan::where('key', 'batas_h_min_booking')->value('value') ?? 0);

        $user = auth()->user();
        $nim = $user->student?->student_number ?? $user->lecturer?->employee_number ?? $user->external_id ?? '-';

        // Ambil nomor kontak dari profil pengguna jika tersedia
        $phone = '';
        if (!empty($user->whatsapp)) {
            $rawWa = trim($user->whatsapp);
            $cleanDigits = preg_replace('/[^0-9]/', '', $rawWa);
            if (str_starts_with($cleanDigits, '628')) {
                $phone = '0' . substr($cleanDigits, 2);
            } elseif (str_starts_with($cleanDigits, '08')) {
                $phone = $cleanDigits;
            } else {
                $phone = $rawWa;
            }
        }

        $internalSchedules = \Modules\EOffice\Models\MrJadwalInternal::all()->map(function ($jadwal) {
            if (in_array($jadwal->kategori, ['Lainnya', 'Lainnya...', 'Event / Kegiatan', 'Rapat Internal'])) {
                $jadwal->keterangan = 'Terpakai';
            }
            return $jadwal;
        });

        return view('eoffice::manajemen-ruangan.user.kalender.index', compact(
            'ruangans',
            'allRuangansDaftar',
            'selectedRoomId',
            'kategoriList',
            'selectedKategori',
            'bookingsRaw',
            'internalSchedules',
            'weekStart',
            'weekEnd',
            'today',
            'holidays',
            'jamBuka',
            'jamTutup',
            'bukaAkhirPekan',
            'batasHMinBooking',
            'user',
            'nim',
            'phone'
        ));
    }

    // Feature 4: Peminjaman Saya
    public function saya()
    {
        $now = \Carbon\Carbon::now();
        $dateToday = $now->copy()->format('Y-m-d');
        $timeNow = $now->copy()->format('H:i:s');

        $peminjamans = Peminjaman::with(['ruangan', 'user', 'creator.roles'])
            ->where('user_id', auth()->id())
            ->where(function ($q) use ($dateToday, $timeNow) {
                $q->where('status', 'menunggu')
                    ->orWhere(function ($subQ) use ($dateToday, $timeNow) {
                        $subQ->where('status', 'disetujui')
                            ->where(function ($timeQ) use ($dateToday, $timeNow) {
                                $timeQ->where('tanggal_pinjam', '>', $dateToday)
                                    ->orWhere(function ($dayQ) use ($dateToday, $timeNow) {
                                        $dayQ->where('tanggal_pinjam', '=', $dateToday)
                                            ->where('jam_selesai', '>', $timeNow);
                                    });
                            });
                    });
            })
            ->orderBy('tanggal_pinjam', 'asc')
            ->orderBy('jam_mulai', 'asc')
            ->get();

        return view('eoffice::manajemen-ruangan.user.peminjaman.index', compact('peminjamans'));
    }

    public function batalkanBooking($id)
    {
        $userId = auth()->id();

        try {
            $redirectError = null;

            DB::transaction(function () use ($id, $userId, &$redirectError) {
                $peminjaman = Peminjaman::where('id', $id)
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->firstOrFail();

                // Validasi Otorisasi: Peminjaman dari modul atau yang didaftarkan oleh Admin/TU tidak boleh dibatalkan mandiri oleh mahasiswa
                $isSelfSubmitted = empty($peminjaman->source) && (!$peminjaman->created_by || (int) $peminjaman->created_by === (int) $userId);
                if (!$isSelfSubmitted) {
                    $penjelasan = !empty($peminjaman->source)
                        ? "Jadwal ini merupakan agenda resmi dari modul {$peminjaman->source_label}."
                        : "Jadwal ini dialokasikan resmi oleh Admin Ruang/TU.";
                    $redirectError = "{$penjelasan} Pembatalan tidak dapat dilakukan secara mandiri oleh mahasiswa. Silakan hubungi Admin Ruang atau koordinator modul terkait.";
                    return;
                }

                // Validasi apakah waktu mulai peminjaman sudah berlalu atau sedang berlangsung
                $tglPinjam = is_string($peminjaman->tanggal_pinjam)
                    ? $peminjaman->tanggal_pinjam
                    : $peminjaman->tanggal_pinjam->format('Y-m-d');
                $waktuMulai = \Carbon\Carbon::parse("{$tglPinjam} {$peminjaman->jam_mulai}");

                if (now()->gte($waktuMulai)) {
                    $redirectError = 'Peminjaman yang sedang berlangsung atau sudah lampau tidak dapat dibatalkan. Silakan hubungi Admin jika perlu penyesuaian jadwal.';
                    return;
                }

                if ($peminjaman->status == 'menunggu' || $peminjaman->status == 'disetujui') {
                    $prevStatus = $peminjaman->status;
                    $peminjaman->update([
                        'status' => 'dibatalkan',
                        'waktu_approval' => now()
                    ]);

                    // Dispatch event agar kalender dan modul listener otomatis tersinkronisasi
                    event(new \Modules\EOffice\Events\RoomBookingStatusChanged($peminjaman, 'dibatalkan', $prevStatus, 'Dibatalkan mandiri oleh pemohon'));
                    return;
                }

                $redirectError = 'Aksi tidak diijinkan atau status sudah tidak bisa dibatalkan.';
            });

            if ($redirectError !== null) {
                return redirect()->back()->withErrors($redirectError);
            }

            return redirect()->back()->with('success', 'Peminjaman berhasil dibatalkan secara mandiri.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return redirect()->back()->withErrors('Terjadi kendala saat membatalkan peminjaman. Silakan coba lagi.');
        }
    }

    /**
     * Tampilkan berkas pendukung secara aman dengan otorisasi dan URL bertanda tangan.
     */
    public function lihatBerkas($id, \App\Services\SupabaseStorage $storage)
    {
        $booking = Peminjaman::with('ruangan')->findOrFail($id);

        $user = auth()->user();
        $isOwner = (int) $booking->user_id === (int) $user->id;
        $isAdmin = method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['superadmin', 'admin_eoffice']);

        if (!$isOwner && !$isAdmin) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk melihat dokumen ini.');
        }

        if (!$booking->berkas_pendukung) {
            abort(404, 'Berkas pendukung tidak ditemukan.');
        }

        $file = $storage->download($booking->berkas_pendukung, 'eoffice');

        if (!$file || empty($file['content'])) {
            abort(404, 'File tidak ditemukan di server penyimpanan.');
        }

        // Format nama file: Surat_Peminjaman_{NamaRuang}_{Tanggal}_{ShortHash}.pdf
        $cleanRoomName = \Illuminate\Support\Str::slug($booking->ruangan->nama ?? 'Ruangan');
        $dateStr = $booking->tanggal_pinjam ? \Carbon\Carbon::parse($booking->tanggal_pinjam)->format('Ymd') : date('Ymd');
        $shortHash = substr(md5($booking->id . ($booking->created_at ?? '')), 0, 5);

        $extension = pathinfo($booking->berkas_pendukung, PATHINFO_EXTENSION) ?: 'pdf';
        $fileName = "Surat_Peminjaman_{$cleanRoomName}_{$dateStr}_{$shortHash}.{$extension}";
        $mimeType = $file['mime_type'] ?? 'application/pdf';

        return response($file['content'], 200, [
            'Content-Type' => $mimeType,
            'Content-Disposition' => "inline; filename=\"{$fileName}\"",
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    // Feature 5: Riwayat Peminjaman (Finished/Rejected/Canceled)
    // Feature 5: Riwayat Peminjaman (Finished/Rejected/Canceled)
    public function riwayat()
    {
        $now = \Carbon\Carbon::now();
        $dateToday = $now->copy()->format('Y-m-d');
        $timeNow = $now->copy()->format('H:i:s');

        // Cleanup otomatis: Sembunyikan riwayat yang lebih dari 14 hari
        Peminjaman::where('user_id', auth()->id())
            ->where('is_hidden_by_user', false)
            ->where(function ($q) {
                // Yang ditolak/dibatalkan lebih dari 14 hari yang lalu
                $q->where(function ($subQ) {
                    $subQ->whereIn('status', ['ditolak', 'dibatalkan'])
                        ->where('updated_at', '<', now()->subDays(14));
                })
                    // Yang disetujui dan sudah selesai pelaksanaannya 14 hari yang lalu
                    ->orWhere(function ($subQ) {
                    $subQ->where('status', 'disetujui')
                        ->where('tanggal_pinjam', '<', now()->subDays(14)->format('Y-m-d'));
                });
            })
            ->update(['is_hidden_by_user' => true]);

        $riwayats = Peminjaman::with(['ruangan', 'user', 'creator.roles'])
            ->where('user_id', auth()->id())
            ->where('is_hidden_by_user', false)
            ->where(function ($q) use ($dateToday, $timeNow) {
                // Yang ditolak/dibatalkan
                $q->whereIn('status', ['ditolak', 'dibatalkan'])
                    // PLUS yang Disetujui tapi waktunya sudah SELESAI
                    ->orWhere(function ($subQ) use ($dateToday, $timeNow) {
                    $subQ->where('status', 'disetujui')
                        ->where(function ($timeQ) use ($dateToday, $timeNow) {
                            $timeQ->where('tanggal_pinjam', '<', $dateToday)
                                ->orWhere(function ($dayQ) use ($dateToday, $timeNow) {
                                    $dayQ->where('tanggal_pinjam', '=', $dateToday)
                                        ->where('jam_selesai', '<=', $timeNow);
                                });
                        });
                });
            })
            ->latest('updated_at')
            ->paginate((int) request('per_page', 10))->withQueryString();
        return view('eoffice::manajemen-ruangan.user.riwayat.index', compact('riwayats'));
    }

    public function hideRiwayat($id)
    {
        $peminjaman = Peminjaman::where('id', $id)
            ->where('user_id', auth()->id())
            ->firstOrFail();

        $peminjaman->update(['is_hidden_by_user' => true]);
        return redirect()->back()->with('success', 'Riwayat berhasil dihapus dari daftar Anda.');
    }

    /**
     * Mark a specific notification as read and redirect to its URL
     */
    public function markNotificationAsRead(Request $request, $id)
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $peminjamanId = $notification->data['peminjaman_id'] ?? null;
        $url = $notification->data['url'] ?? route('eoffice.peminjaman.user.riwayat');

        if ($peminjamanId) {
            $peminjaman = \Modules\EOffice\Models\Peminjaman::find($peminjamanId);
            if ($peminjaman) {
                if ($peminjaman->status == 'disetujui') {
                    $now = now();
                    $date = $now->format('Y-m-d');
                    $time = $now->format('H:i:s');

                    $tglPinjam = $peminjaman->tanggal_pinjam instanceof \Carbon\CarbonInterface
                        ? $peminjaman->tanggal_pinjam->format('Y-m-d')
                        : substr((string) $peminjaman->tanggal_pinjam, 0, 10);
                    $jamSelesai = $peminjaman->jam_selesai ? substr((string) $peminjaman->jam_selesai, 0, 8) : '23:59:59';

                    $isPast = ($tglPinjam < $date) || ($tglPinjam === $date && $jamSelesai <= $time);

                    if ($isPast) {
                        $url = route('eoffice.peminjaman.user.riwayat');
                    } else {
                        $url = route('eoffice.peminjaman.user.saya');
                    }
                } else {
                    // Ditolak / Dibatalkan
                    $url = route('eoffice.peminjaman.user.riwayat');
                }
            }
        }

        return redirect()->to($url);
    }

    /**
     * Get the current unread notification count
     */
    public function getUnreadCount()
    {
        $count = auth()->check()
            ? auth()->user()->unreadNotifications()->where('type', \Modules\EOffice\Notifications\PeminjamanStatusUpdated::class)->count()
            : 0;
        return response()->json(['count' => $count]);
    }

    /**
     * Mark all notifications as read
     */
    public function markAllNotificationsAsRead(Request $request)
    {
        auth()->user()
            ->unreadNotifications()
            ->where('type', \Modules\EOffice\Notifications\PeminjamanStatusUpdated::class)
            ->update(['read_at' => now()]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back()->with('success', 'Semua notifikasi telah ditandai sebagai dibaca');
    }

    /**
     * Get recent notifications via API (AJAX)
     */
    public function getNotificationsApi()
    {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['notifications' => [], 'count' => 0]);
        }

        $notifType = \Modules\EOffice\Notifications\PeminjamanStatusUpdated::class;

        $notifications = $user->notifications()
            ->where('type', $notifType)
            ->limit(10)
            ->get()
            ->map(function ($notif) {
                $notifMessage = htmlspecialchars($notif->data['message'] ?? 'Pemberitahuan Baru');
                $notifMessage = preg_replace('/(disetujui)/i', '<span class="font-bold text-emerald-600">$1</span>', $notifMessage);
                $notifMessage = preg_replace('/(ditolak)/i', '<span class="font-bold text-rose-600">$1</span>', $notifMessage);
                $notifMessage = preg_replace('/(dibatalkan(?: oleh admin)?)/i', '<span class="font-bold text-rose-600">$1</span>', $notifMessage);

                return [
                    'id' => $notif->id,
                    'title' => $notif->data['title'] ?? 'Pemberitahuan Sistem',
                    'message' => $notifMessage,
                    'time' => $notif->created_at->diffForHumans(),
                    'is_read' => $notif->read_at !== null,
                    'url' => route('eoffice.peminjaman.user.notifikasi.read', $notif->id)
                ];
            });

        return response()->json([
            'notifications' => $notifications,
            'count' => $user->unreadNotifications()->where('type', $notifType)->count()
        ]);
    }
}
