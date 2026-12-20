<?php

namespace Modules\EOffice\Http\Controllers\ManajemenRuangan\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\EOffice\Models\MrJadwalInternal;
use Modules\EOffice\Models\Ruangan;
use Modules\EOffice\Models\Pengaturan;

class JadwalController extends Controller
{
    /**
     * Dispatcher to Academic or Event view.
     */
    public function index(Request $request)
    {
        $routeName = $request->route()->getName();
        $isAkademik = strpos($routeName, 'jadwal-akademik') !== false;

        $viewMode = $isAkademik ? 'akademik' : 'event';
        $tipe = $request->query('tipe', $isAkademik ? 'rutin' : 'spesifik');

        $search = $request->query('search');
        $filterHari = $request->query('hari');
        $filterRuangan = $request->query('ruangan_id');
        $filterKategori = $request->query('kategori');
        $filterStatusWaktu = $request->query('status_waktu');
        $sort = $request->query('sort', $isAkademik ? 'waktu' : 'terbaru');

        $query = MrJadwalInternal::with('ruangan');

        if ($isAkademik) {
            if ($sort === 'waktu') {
                $query->orderBy('hari', 'asc')->orderBy('jam_mulai', 'asc');
            } elseif ($sort === 'matkul_asc') {
                $query->orderBy('mata_kuliah', 'asc');
            } elseif ($sort === 'matkul_desc') {
                $query->orderBy('mata_kuliah', 'desc');
            } elseif ($sort === 'ruangan') {
                $query->join('eo_mr_ruangans', 'eo_mr_jadwal_internal.ruangan_id', '=', 'eo_mr_ruangans.id')
                    ->orderBy('eo_mr_ruangans.nama', 'asc')
                    ->select('eo_mr_jadwal_internal.*');
            } elseif ($sort === 'terbaru') {
                $query->orderBy('created_at', 'desc');
            } else {
                $query->orderBy('hari', 'asc')->orderBy('jam_mulai', 'asc');
            }
        } else {
            // Sorting khusus Blokir Ruangan
            if ($sort === 'pelaksanaan_asc') {
                $query->orderBy('tanggal_spesifik', 'asc')->orderBy('jam_mulai', 'asc');
            } elseif ($sort === 'pelaksanaan_desc') {
                $query->orderBy('tanggal_spesifik', 'desc')->orderBy('jam_mulai', 'asc');
            } elseif ($sort === 'ruangan_asc') {
                $query->join('eo_mr_ruangans', 'eo_mr_jadwal_internal.ruangan_id', '=', 'eo_mr_ruangans.id')
                    ->orderBy('eo_mr_ruangans.nama', 'asc')
                    ->select('eo_mr_jadwal_internal.*');
            } elseif ($sort === 'ruangan_desc') {
                $query->join('eo_mr_ruangans', 'eo_mr_jadwal_internal.ruangan_id', '=', 'eo_mr_ruangans.id')
                    ->orderBy('eo_mr_ruangans.nama', 'desc')
                    ->select('eo_mr_jadwal_internal.*');
            } elseif ($sort === 'terlama') {
                $query->orderBy('created_at', 'asc');
            } else {
                // Default: terbaru
                $query->orderBy('created_at', 'desc');
            }
        }

        if ($isAkademik) {
            $query->where('eo_mr_jadwal_internal.kategori', 'Jadwal Akademik (Kuliah)');

            if ($search) {
                // Gunakan LOWER() untuk memastikan case-insensitive searching lintas Database (terutama PostgreSQL)
                $searchTerm = strtolower($search);
                $query->where(function ($q) use ($searchTerm) {
                    $q->whereRaw('LOWER(mata_kuliah) LIKE ?', ["%{$searchTerm}%"])
                        ->orWhereRaw('LOWER(kode_mk) LIKE ?', ["%{$searchTerm}%"])
                        ->orWhereRaw('LOWER(kelas) LIKE ?', ["%{$searchTerm}%"])
                        ->orWhereRaw('LOWER(pengampu) LIKE ?', ["%{$searchTerm}%"]);
                });
            }
            if ($filterHari) {
                $query->where('eo_mr_jadwal_internal.hari', $filterHari);
            }
            if ($filterRuangan) {
                $query->where('eo_mr_jadwal_internal.ruangan_id', $filterRuangan);
            }
        } else {
            $query->where('eo_mr_jadwal_internal.kategori', '!=', 'Jadwal Akademik (Kuliah)');

            if ($search) {
                $searchTerm = strtolower($search);
                $query->whereRaw('LOWER(keterangan) LIKE ?', ["%{$searchTerm}%"]);
            }

            if ($filterKategori) {
                $query->where('eo_mr_jadwal_internal.kategori', $filterKategori);
            }

            if ($filterRuangan) {
                $query->where('eo_mr_jadwal_internal.ruangan_id', $filterRuangan);
            }

            if ($filterStatusWaktu) {
                $today = \Carbon\Carbon::today()->format('Y-m-d');
                if ($filterStatusWaktu === 'mendatang') {
                    $query->where('eo_mr_jadwal_internal.tanggal_spesifik', '>=', $today);
                } elseif ($filterStatusWaktu === 'lewat') {
                    $query->where('eo_mr_jadwal_internal.tanggal_spesifik', '<', $today);
                }
            }
        }

        if ($tipe === 'rutin' || $tipe === 'spesifik') {
            $query->where('eo_mr_jadwal_internal.tipe_jadwal', $tipe);
        }

        $jadwals = $query->paginate((int) $request->query('per_page', 10))->withQueryString();
        $ruangans = Ruangan::where('is_active', true)->get();

        $jamBuka = Pengaturan::where('key', 'jam_buka')->value('value') ?? '08:00';
        $jamTutup = Pengaturan::where('key', 'jam_tutup')->value('value') ?? '16:00';

        $bladeFile = $isAkademik ? 'index' : 'maintenance';
        return view('eoffice::manajemen-ruangan.admin.jadwal.' . $bladeFile, compact('jadwals', 'tipe', 'ruangans', 'viewMode', 'search', 'filterHari', 'filterRuangan', 'sort', 'filterKategori', 'filterStatusWaktu', 'jamBuka', 'jamTutup'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'ruangan_id' => 'nullable|exists:eo_mr_ruangans,id',
            'ruangan_ids' => 'nullable|array',
            'ruangan_ids.*' => 'exists:eo_mr_ruangans,id',
            'tipe_jadwal' => 'required|in:rutin,spesifik',
            'kategori' => 'required|string|max:100',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'keterangan' => 'required_unless:kategori,Jadwal Akademik (Kuliah)|nullable|string|max:255',
            'tgl_mulai_efektif' => 'nullable|date',
            'tgl_selesai_efektif' => 'nullable|date|after_or_equal:tgl_mulai_efektif',
            'mata_kuliah' => 'nullable|string|max:255',
            'kode_mk' => 'nullable|string|max:100',
            'kelas' => 'nullable|string|max:50',
            'sks' => 'nullable|integer',
            'kuota' => 'nullable|integer',
            'pengampu' => 'nullable|string|max:255',
            'is_multiday' => 'nullable|boolean',
            'tanggal_mulai' => 'nullable|date',
            'tanggal_selesai' => 'nullable|date|after_or_equal:tanggal_mulai',
        ]);

        // Normalisasi Ruangan (Dukung 1 ruangan atau banyak ruangan sekaligus)
        $ruangans = [];
        if ($request->has('ruangan_ids') && is_array($request->ruangan_ids) && count($request->ruangan_ids) > 0) {
            $ruangans = $request->ruangan_ids;
        } elseif ($request->has('ruangan_id') && $request->ruangan_id) {
            $ruangans = [$request->ruangan_id];
        }

        if (empty($ruangans)) {
            return redirect()->back()->withErrors(['collision' => 'Silakan pilih minimal 1 ruangan.'])->withInput();
        }

        // Normalisasi Tanggal (Dukung 1 hari atau rentang multi-hari)
        $dates = [];
        if ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)') {
            $request->validate(['hari' => 'required|integer|between:1,7']);
            $dates = [$request->hari];
        } else {
            if ($request->has('is_multiday') && filter_var($request->is_multiday, FILTER_VALIDATE_BOOLEAN)) {
                $request->validate([
                    'tanggal_mulai' => 'required|date',
                    'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
                ]);
                $start = \Carbon\Carbon::parse($request->tanggal_mulai);
                $end = \Carbon\Carbon::parse($request->tanggal_selesai);
                for ($d = $start; $d->lte($end); $d->addDay()) {
                    $dates[] = $d->format('Y-m-d');
                }
            } else {
                $request->validate(['tanggal_spesifik' => 'required|date']);
                $dates[] = $request->tanggal_spesifik;
            }
        }

        $isRutin = ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)');

        // Backend Collision Prevention (Loop)
        foreach ($ruangans as $r_id) {
            foreach ($dates as $dateOrHari) {
                $queryCheck = MrJadwalInternal::where('ruangan_id', $r_id)
                    ->where(function ($q) use ($request) {
                        $q->where('jam_mulai', '<', $request->jam_selesai)
                            ->where('jam_selesai', '>', $request->jam_mulai);
                    });

                if ($isRutin) {
                    $queryCheck->where('tipe_jadwal', 'rutin')
                        ->where('hari', $dateOrHari);
                    if ($request->filled('tgl_mulai_efektif')) {
                        $queryCheck->where(function ($ef) use ($request) {
                            $ef->whereNull('tgl_selesai_efektif')
                                ->orWhere('tgl_selesai_efektif', '>=', $request->tgl_mulai_efektif);
                        });
                    }
                    if ($request->filled('tgl_selesai_efektif')) {
                        $queryCheck->where(function ($ef) use ($request) {
                            $ef->whereNull('tgl_mulai_efektif')
                                ->orWhere('tgl_mulai_efektif', '<=', $request->tgl_selesai_efektif);
                        });
                    }
                } else {
                    $queryCheck->where('tipe_jadwal', 'spesifik')
                        ->where('tanggal_spesifik', $dateOrHari);
                }

                $conflict = $queryCheck->first();
                if ($conflict) {
                    $nama = $conflict->kategori === 'Jadwal Akademik (Kuliah)' ? ($conflict->mata_kuliah . ' - ' . $conflict->kelas) : $conflict->keterangan;
                    $msg = "Gagal menyimpan! Ruangan beririsan dengan jadwal: {$nama} (" . substr($conflict->jam_mulai, 0, 5) . " s.d " . substr($conflict->jam_selesai, 0, 5) . ")";
                    return redirect()->back()->withErrors(['collision' => $msg])->withInput();
                }
            }
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            foreach ($ruangans as $r_id) {
                foreach ($dates as $dateOrHari) {
                    MrJadwalInternal::create([
                        'ruangan_id' => $r_id,
                        'tipe_jadwal' => $request->tipe_jadwal,
                        'kategori' => $request->kategori,
                        'hari' => ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)') ? $dateOrHari : null,
                        'tanggal_spesifik' => $request->tipe_jadwal === 'spesifik' ? $dateOrHari : null,
                        'jam_mulai' => $request->jam_mulai,
                        'jam_selesai' => $request->jam_selesai,
                        'keterangan' => $request->kategori === 'Jadwal Akademik (Kuliah)' ? ($request->mata_kuliah . '-' . $request->kelas) : $request->keterangan,
                        'tgl_mulai_efektif' => $request->tgl_mulai_efektif,
                        'tgl_selesai_efektif' => $request->tgl_selesai_efektif,
                        'mata_kuliah' => $request->mata_kuliah,
                        'kode_mk' => $request->kode_mk,
                        'kelas' => $request->kelas,
                        'sks' => $request->sks,
                        'kuota' => $request->kuota,
                        'pengampu' => $request->pengampu,
                    ]);

                    // Super Override: Pembatalan Otomatis Jadwal Mahasiswa (berlaku untuk jadwal spesifik maupun rutin/akademik)
                    $isRutinSchedule = ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)');
                    $this->cancelOverlappingBookings(
                        $r_id,
                        $isRutinSchedule,
                        $dateOrHari,
                        $request->jam_mulai,
                        $request->jam_selesai,
                        (string) $request->kategori,
                        $request->tgl_mulai_efektif,
                        $request->tgl_selesai_efektif
                    );
                }
            }

            \Illuminate\Support\Facades\DB::commit();

            $redirectRoute = $request->kategori === 'Jadwal Akademik (Kuliah)'
                ? 'eoffice.peminjaman.admin.jadwal-akademik.index'
                : 'eoffice.peminjaman.admin.jadwal-internal.index';

            return redirect()->route($redirectRoute)
                ->with('success', 'Jadwal berhasil ditambahkan. Ruangan terkait otomatis terblokir pada waktu tersebut.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return redirect()->back()->withErrors(['collision' => 'Terjadi kesalahan sistem saat menyimpan data: ' . $e->getMessage()])->withInput();
        }
    }

    public function update(Request $request, $id)
    {
        $jadwal = MrJadwalInternal::findOrFail($id);

        $request->validate([
            'ruangan_id' => 'required|exists:eo_mr_ruangans,id',
            'tipe_jadwal' => 'required|in:rutin,spesifik',
            'kategori' => 'required|string|max:100',
            'jam_mulai' => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
            'keterangan' => 'required_unless:kategori,Jadwal Akademik (Kuliah)|nullable|string|max:255',
            'tgl_mulai_efektif' => 'nullable|date',
            'tgl_selesai_efektif' => 'nullable|date|after_or_equal:tgl_mulai_efektif',
            'mata_kuliah' => 'nullable|string|max:255',
            'kode_mk' => 'nullable|string|max:100',
            'kelas' => 'nullable|string|max:50',
            'sks' => 'nullable|integer',
            'kuota' => 'nullable|integer',
            'pengampu' => 'nullable|string|max:255',
        ]);

        $isRutin = ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)');

        if ($isRutin) {
            $request->validate(['hari' => 'required|integer|between:1,7']);
        } else {
            $request->validate(['tanggal_spesifik' => 'required|date']);
        }

        // Backend Collision Prevention (Update Mode)
        $queryCheckUpdate = MrJadwalInternal::where('ruangan_id', $request->ruangan_id)
            ->where('id', '!=', $id)
            ->where(function ($q) use ($request) {
                $q->where('jam_mulai', '<', $request->jam_selesai)
                    ->where('jam_selesai', '>', $request->jam_mulai);
            });

        if ($isRutin) {
            $queryCheckUpdate->where('tipe_jadwal', 'rutin')
                ->where('hari', $request->hari);
            if ($request->filled('tgl_mulai_efektif')) {
                $queryCheckUpdate->where(function ($ef) use ($request) {
                    $ef->whereNull('tgl_selesai_efektif')
                        ->orWhere('tgl_selesai_efektif', '>=', $request->tgl_mulai_efektif);
                });
            }
            if ($request->filled('tgl_selesai_efektif')) {
                $queryCheckUpdate->where(function ($ef) use ($request) {
                    $ef->whereNull('tgl_mulai_efektif')
                        ->orWhere('tgl_mulai_efektif', '<=', $request->tgl_selesai_efektif);
                });
            }
        } else {
            $queryCheckUpdate->where('tipe_jadwal', 'spesifik')
                ->where('tanggal_spesifik', $request->tanggal_spesifik);
        }

        $conflictUpdate = $queryCheckUpdate->first();
        if ($conflictUpdate) {
            $namaUpdate = $conflictUpdate->kategori === 'Jadwal Akademik (Kuliah)' ? ($conflictUpdate->mata_kuliah . ' - ' . $conflictUpdate->kelas) : $conflictUpdate->keterangan;
            $msgUpdate = "Gagal memperbarui! Waktu beririsan dengan jadwal: {$namaUpdate} (" . substr($conflictUpdate->jam_mulai, 0, 5) . " s.d " . substr($conflictUpdate->jam_selesai, 0, 5) . ")";
            return redirect()->back()->withErrors(['collision' => $msgUpdate])->withInput();
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            $jadwal->update([
                'ruangan_id' => $request->ruangan_id,
                'tipe_jadwal' => $request->tipe_jadwal,
                'kategori' => $request->kategori,
                'hari' => ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)') ? $request->hari : null,
                'tanggal_spesifik' => $request->tipe_jadwal === 'spesifik' ? $request->tanggal_spesifik : null,
                'jam_mulai' => $request->jam_mulai,
                'jam_selesai' => $request->jam_selesai,
                'keterangan' => $request->kategori === 'Jadwal Akademik (Kuliah)' ? ($request->mata_kuliah . '-' . $request->kelas) : $request->keterangan,
                'tgl_mulai_efektif' => $request->tgl_mulai_efektif,
                'tgl_selesai_efektif' => $request->tgl_selesai_efektif,
                'mata_kuliah' => $request->mata_kuliah,
                'kode_mk' => $request->kode_mk,
                'kelas' => $request->kelas,
                'sks' => $request->sks,
                'kuota' => $request->kuota,
                'pengampu' => $request->pengampu,
            ]);

            // Super Override: Pembatalan Otomatis Jadwal Mahasiswa (berlaku untuk jadwal spesifik maupun rutin/akademik)
            $isRutinSchedule = ($request->tipe_jadwal === 'rutin' || $request->kategori === 'Jadwal Akademik (Kuliah)');
            $this->cancelOverlappingBookings(
                $request->ruangan_id,
                $isRutinSchedule,
                $isRutinSchedule ? $request->hari : $request->tanggal_spesifik,
                $request->jam_mulai,
                $request->jam_selesai,
                (string) $request->kategori,
                $request->tgl_mulai_efektif,
                $request->tgl_selesai_efektif
            );

            \Illuminate\Support\Facades\DB::commit();

            $redirectRoute = $request->kategori === 'Jadwal Akademik (Kuliah)'
                ? 'eoffice.peminjaman.admin.jadwal-akademik.index'
                : 'eoffice.peminjaman.admin.jadwal-internal.index';

            return redirect()->route($redirectRoute)
                ->with('success', 'Konfigurasi Jadwal berhasil diperbarui.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return redirect()->back()->withErrors(['collision' => 'Terjadi kesalahan sistem saat memperbarui data: ' . $e->getMessage()])->withInput();
        }
    }

    public function destroy($id)
    {
        $jadwal = MrJadwalInternal::findOrFail($id);
        $redirectRoute = $jadwal->kategori === 'Jadwal Akademik (Kuliah)'
            ? 'eoffice.peminjaman.admin.jadwal-akademik.index'
            : 'eoffice.peminjaman.admin.jadwal-internal.index';

        $jadwal->delete();
        return redirect()->route($redirectRoute)
            ->with('success', 'Jadwal berhasil dihapus. Pemblokiran ruangan telah dicabut.');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'exists:eo_mr_jadwal_internal,id'
        ]);

        MrJadwalInternal::whereIn('id', $request->ids)->delete();

        return redirect()->back()->with('success', 'Berhasil menghapus jadwal yang dipilih.');
    }

    public function resetAkademik()
    {
        MrJadwalInternal::where('kategori', 'Jadwal Akademik (Kuliah)')->delete();
        return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
            ->with('success', 'Reset data berhasil. Seluruh jadwal akademik telah dihapus.');
    }



    public function importPreview(Request $request)
    {
        $request->validate([
            'file_excel' => 'required|file|mimes:csv,txt,xlsx,xls'
        ]);

        $file = $request->file('file_excel');
        $csvData = [];
        $ext = strtolower($file->getClientOriginalExtension());

        // WE WILL ALWAYS USE PhpSpreadsheet SO IT SUPPORTS CSV and XLSX UNIVERSALLY 
        // AND APPLIES THE SIAP EXTRACTION ENGINE TO ALL!
        // This prevents the bug where uploading a CSV bypasses the SIAP structure match.

        try {
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath());
            $sheet = $spreadsheet->getSheet(0)->toArray();

            $debugLog = "=== UPLOAD DEBUG ===\n";
            $debugLog .= "Total Rows in Sheet 0: " . count($sheet) . "\n";
            if (count($sheet) > 0) {
                $debugLog .= "Row[0] Raw JSON: " . json_encode($sheet[0]) . "\n";
                $debugLog .= "Row[1] Raw JSON: " . (isset($sheet[1]) ? json_encode($sheet[1]) : 'null') . "\n";
                $debugLog .= "Row[20] Raw JSON: " . (isset($sheet[20]) ? json_encode($sheet[20]) : 'null') . "\n";
            }

            $semuaRuangan = Ruangan::where('is_active', true)->get();
            $normalizedRooms = $semuaRuangan->map(function ($r) {
                return [
                    'id' => $r->id,
                    'clean' => strtoupper(str_replace([' ', '.', '-'], '', (string) $r->nama)),
                ];
            })->filter(fn ($r) => $r['clean'] !== '')
                ->sortByDesc(fn ($r) => strlen($r['clean']))
                ->values();

            $matchRoomId = function (string $roomText) use ($normalizedRooms): ?int {
                $cleanInput = str_replace([' ', '.', '-'], '', strtoupper($roomText));
                if ($cleanInput === '') {
                    return null;
                }

                // 1. Prioritaskan kecocokan persis (===)
                foreach ($normalizedRooms as $room) {
                    if ($cleanInput === $room['clean']) {
                        return $room['id'];
                    }
                }

                // 2. Fallback substring dari nama ruangan terpanjang ke terpendek
                foreach ($normalizedRooms as $room) {
                    if (strpos($cleanInput, $room['clean']) !== false) {
                        return $room['id'];
                    }
                }

                return null;
            };
            $hariMap = [
                'SEN' => 1, 'SENIN' => 1,
                'SEL' => 2, 'SELASA' => 2,
                'RAB' => 3, 'RABU' => 3,
                'KAM' => 4, 'KAMIS' => 4,
                'JUM' => 5, 'JUMAT' => 5, "JUM'AT" => 5,
                'SAB' => 6, 'SABTU' => 6,
                'MIN' => 7, 'MINGGU' => 7, 'AHAD' => 7,
            ];

            $failHariCount = 0;
            $failGateCount = 0;
            $failedRows = [];
            $dedupIndexMap = [];
            $trackedSchedules = [];

            // Header-Based Column Mapping (scan 30 baris pertama untuk mendeteksi posisi kolom secara dinamis)
            $colMap = null;
            $startRowIdx = 0;
            $scanLimit = min(30, count($sheet));
            for ($rIdx = 0; $rIdx < $scanLimit; $rIdx++) {
                $candidateMap = [];
                foreach ($sheet[$rIdx] as $cIdx => $cellVal) {
                    $h = strtolower(trim(preg_replace('/\s+/', ' ', (string) $cellVal)));
                    if ($h === '') continue;

                    if (in_array($h, ['waktu', 'jadwal', 'hari / jam', 'hari/jam', 'jam'], true)) {
                        $candidateMap['waktu'] = $cIdx;
                    } elseif (in_array($h, ['mata kuliah', 'matakuliah', 'matkul', 'nama mata kuliah'], true)) {
                        $candidateMap['matkul'] = $cIdx;
                    } elseif (in_array($h, ['kode mk', 'kode_mk', 'kode matkul', 'kode'], true)) {
                        $candidateMap['kode_mk'] = $cIdx;
                    } elseif (in_array($h, ['kelas', 'kls'], true)) {
                        $candidateMap['kelas'] = $cIdx;
                    } elseif ($h === 'sks') {
                        $candidateMap['sks'] = $cIdx;
                    } elseif ($h === 'kuota') {
                        $candidateMap['kuota'] = $cIdx;
                    } elseif (in_array($h, ['pengampu', 'dosen', 'dosen pengampu'], true)) {
                        $candidateMap['pengampu'] = $cIdx;
                    } elseif (in_array($h, ['ruang', 'ruangan', 'lokasi'], true)) {
                        $candidateMap['ruang'] = $cIdx;
                    }
                }

                if (isset($candidateMap['waktu'], $candidateMap['matkul'], $candidateMap['kelas'], $candidateMap['ruang'])) {
                    $colMap = $candidateMap;
                    $startRowIdx = $rIdx + 1;
                    break;
                }
            }

            $normalizeSiapTime = function (?string $rawTime): string {
                $t = str_replace('.', ':', trim((string) $rawTime));
                if (preg_match('/^(\d{1,2}):(\d{2})/', $t, $m)) {
                    return str_pad($m[1], 2, '0', STR_PAD_LEFT) . ':' . $m[2];
                }
                return $t;
            };

            foreach ($sheet as $i => $row) {
                if ($i < $startRowIdx) {
                    continue;
                }

                $sheetWidth = count($row);
                $waktuIdx = $colMap['waktu'] ?? 0;
                $matkulIdx = $colMap['matkul'] ?? 1;
                $kodeMkIdx = $colMap['kode_mk'] ?? 2;
                $kelasIdx = $colMap['kelas'] ?? 3;
                $sksIdx = $colMap['sks'] ?? 4;
                $kuotaIdx = $colMap['kuota'] ?? 5;
                $pengIdx = $colMap['pengampu'] ?? ($sheetWidth >= 10 ? 8 : 6);
                $roomIdx = $colMap['ruang'] ?? ($sheetWidth >= 10 ? 9 : 7);

                $rawWaktu = trim((string) ($row[$waktuIdx] ?? ''));
                $matkulPreview = trim((string) ($row[$matkulIdx] ?? ''));
                $kodeMkPreview = trim((string) ($row[$kodeMkIdx] ?? ''));

                // Ekstrak 2 pola jam (HH:MM atau HH.MM) baik dipisah koma, spasi, newline, '-' maupun 's.d.'
                preg_match_all('/\b(\d{1,2}[:.]\d{2})\b/', $rawWaktu, $timeMatches);
                if ($rawWaktu === '' || count($timeMatches[1]) < 2) {
                    if ($matkulPreview !== '' || $kodeMkPreview !== '') {
                        $failedRows[] = [
                            'row' => $i + 1,
                            'reason' => $rawWaktu === ''
                                ? 'Kolom waktu kosong'
                                : 'Format waktu/jam tidak lengkap ("' . \Illuminate\Support\Str::limit($rawWaktu, 40) . '")',
                        ];
                        $failGateCount++;
                    }
                    continue;
                }

                preg_match('/^\s*([A-Za-z\']+)/', $rawWaktu, $dayMatch);
                $hariStr = strtoupper(trim($dayMatch[1] ?? ''));

                if (!isset($hariMap[$hariStr])) {
                    $failHariCount++;
                    $failedRows[] = [
                        'row' => $i + 1,
                        'reason' => 'Nama hari tidak dikenali ("' . \Illuminate\Support\Str::limit($rawWaktu, 40) . '")',
                    ];
                    continue;
                }

                $hariId = $hariMap[$hariStr];

                $jamMulai = $normalizeSiapTime($timeMatches[1][0]);
                $jamSelesai = $normalizeSiapTime($timeMatches[1][1]);

                $rawRoom = (string) ($row[$roomIdx] ?? '');
                $rawRoomUpper = strtoupper($rawRoom);
                
                $ruanganIdTarget = null;

                if (strpos($rawRoomUpper, '|') !== false) {
                    $parts = explode('|', $rawRoomUpper);
                    $roomCode = trim($parts[0]);
                    $buildingInfo = trim($parts[1] ?? '');
                    
                    // Bersihkan dari titik dan spasi untuk pengecekan keyword (contoh: 'T. Kom' menjadi 'TKOM')
                    $cleanBuildingInfo = str_replace([' ', '.'], '', $buildingInfo);
                    
                    $isTekkom = false;
                    if (strpos($cleanBuildingInfo, 'TKOM') !== false || 
                        strpos($cleanBuildingInfo, 'TEKKOM') !== false || 
                        strpos($cleanBuildingInfo, 'TEKNIKKOMPUTER') !== false) {
                        $isTekkom = true;
                    }
                    
                    if ($isTekkom) {
                        $ruanganIdTarget = $matchRoomId($roomCode);
                    } else {
                        // Jika bukan Tekkom (misal Teknik Mesin S1), ruanganIdTarget dibiarkan null 
                        // agar muncul di sandbox dengan status kuning (unmapped).
                        $ruanganIdTarget = null;
                    }
                } else {
                    // Kasus tanpa delimiter '|' (misal 'R. Dexlite 401')
                    $ruanganIdTarget = $matchRoomId($rawRoomUpper);
                }

                $matkulRaw = trim((string) ($row[$matkulIdx] ?? ''));
                $kelasRaw = trim((string) ($row[$kelasIdx] ?? ''));
                $sks = (int) filter_var($row[$sksIdx] ?? '0', FILTER_SANITIZE_NUMBER_INT);
                $pengampu = str_replace("\n", " / ", (string) ($row[$pengIdx] ?? ''));

                if (empty($matkulRaw) || empty($kelasRaw) || empty($jamMulai)) {
                    $missingFields = [];
                    if ($matkulRaw === '') {
                        $missingFields[] = 'Mata kuliah kosong';
                    }
                    if ($kelasRaw === '') {
                        $missingFields[] = 'Kelas kosong';
                    }
                    if ($jamMulai === '') {
                        $missingFields[] = 'Jam mulai kosong';
                    }
                    $failedRows[] = [
                        'row' => $i + 1,
                        'reason' => implode(', ', $missingFields),
                    ];
                    if ($failGateCount < 10) {
                        $debugLog .= "Fail Gate pada Row $i. Data: RTarget($ruanganIdTarget) Matkul($matkulRaw) Kelas($kelasRaw) Jam($jamMulai)\n";
                    }
                    $failGateCount++;
                    continue;
                }

                // Deduplikasi baris kembar multi-dosen SIAP (gabungkan pengampu secara unik menjadi 1 jadwal)
                $roomDedupKey = $ruanganIdTarget !== null
                    ? ('id:' . $ruanganIdTarget)
                    : ('raw:' . strtoupper(trim($rawRoom)));
                $dedupKey = implode('|', [
                    $hariId,
                    $roomDedupKey,
                    $jamMulai,
                    $jamSelesai,
                    mb_strtolower($matkulRaw),
                    mb_strtolower($kelasRaw),
                ]);

                $pengampuClean = trim(preg_replace('/\s*\/\s*/', ' / ', trim($pengampu)));

                if (isset($dedupIndexMap[$dedupKey])) {
                    $existingIdx = $dedupIndexMap[$dedupKey];
                    $existingList = array_filter(array_map('trim', explode('/', (string) $csvData[$existingIdx][9])));
                    $incomingList = array_filter(array_map('trim', explode('/', $pengampuClean)));
                    $mergedPengampu = array_values(array_unique(array_merge($existingList, $incomingList)));
                    $csvData[$existingIdx][9] = implode(' / ', $mergedPengampu);
                    continue;
                }

                // Collision Check (Hanya cek antar-jadwal dalam file Excel jika ruangannya sudah terpetakan)
                $conflictMsg = '';
                if ($ruanganIdTarget !== null) {
                    if (!isset($trackedSchedules[$ruanganIdTarget][$hariId])) {
                        $trackedSchedules[$ruanganIdTarget][$hariId] = [];
                    }
                    foreach ($trackedSchedules[$ruanganIdTarget][$hariId] as $exist) {
                        // Cek Irisan Waktu (Overlap)
                        if ($jamMulai < $exist['selesai'] && $jamSelesai > $exist['mulai']) {
                            $conflictMsg = 'Konflik jam dengan: ' . $exist['matkul'];
                            break;
                        }
                    }
                    $trackedSchedules[$ruanganIdTarget][$hariId][] = [
                        'mulai' => $jamMulai,
                        'selesai' => $jamSelesai,
                        'matkul' => $matkulRaw . ($kelasRaw !== '' ? ' (' . $kelasRaw . ')' : ''),
                    ];
                }

                $dedupIndexMap[$dedupKey] = count($csvData);
                $csvData[] = [
                    $hariId,
                    $ruanganIdTarget,   // NO CAST to (int)
                    $jamMulai,
                    $jamSelesai,
                    $matkulRaw,
                    trim((string) ($row[$kodeMkIdx] ?? '')),
                    $kelasRaw,
                    $sks,
                    (int) ($row[$kuotaIdx] ?? 0),
                    $pengampuClean,
                    $conflictMsg, // [10] Peringatan Tabrakan Soft-Warning
                    trim($rawRoom) // [11] Raw Room String if not mapped
                ];
            }

            $debugLog .= "Total Succcess: " . count($csvData) . "\n";
            $debugLog .= "Total Fail HariMap: $failHariCount\n";
            $debugLog .= "Total Fail Gate: $failGateCount\n";
            \Log::info($debugLog);

        } catch (\Exception $e) {
            \Log::error('[SIAP Import] PhpSpreadsheet gagal: ' . $e->getMessage());
            return back()->withErrors(['file_excel' => 'Gagal membaca file SIAP: ' . $e->getMessage()]);
        }

        $ruangans = Ruangan::where('is_active', true)->get()->keyBy('id');
        return view('eoffice::manajemen-ruangan.admin.jadwal.import-preview', compact('csvData', 'ruangans', 'failedRows'));
    }

    public function executeImport(Request $request)
    {
        $request->validate([
            'validated_payload' => 'required|string',
            'tgl_mulai_efektif_global' => 'required|date',
            'tgl_selesai_efektif_global' => 'required|date|after_or_equal:tgl_mulai_efektif_global',
        ]);

        $payload = json_decode($request->input('validated_payload'), true);

        if (!$payload || !is_array($payload)) {
            return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
                ->withErrors(['File atau format payload jadwal tidak valid.']);
        }

        $validRooms = Ruangan::where('is_active', true)->pluck('nama', 'id')->all();
        $tglMulaiGlobal = $request->tgl_mulai_efektif_global;
        $tglSelesaiGlobal = $request->tgl_selesai_efektif_global;

        // Ambil jadwal rutin yang periode efektifnya beririsan dengan periode impor saat ini (1 query saja)
        $existingSchedules = MrJadwalInternal::where('tipe_jadwal', 'rutin')
            ->where(function ($q) use ($tglSelesaiGlobal) {
                $q->whereNull('tgl_mulai_efektif')
                    ->orWhere('tgl_mulai_efektif', '<=', $tglSelesaiGlobal);
            })
            ->where(function ($q) use ($tglMulaiGlobal) {
                $q->whereNull('tgl_selesai_efektif')
                    ->orWhere('tgl_selesai_efektif', '>=', $tglMulaiGlobal);
            })
            ->get(['ruangan_id', 'hari', 'jam_mulai', 'jam_selesai', 'mata_kuliah', 'kelas']);

        $existingKeys = [];
        foreach ($existingSchedules as $ex) {
            $exKey = implode('|', [
                (string) $ex->ruangan_id,
                (int) $ex->hari,
                substr((string) $ex->jam_mulai, 0, 5),
                substr((string) $ex->jam_selesai, 0, 5),
                mb_strtolower(trim((string) $ex->mata_kuliah)),
                mb_strtolower(trim((string) ($ex->kelas ?? ''))),
            ]);
            $existingKeys[$exKey] = true;
        }

        $insertBatch = [];
        $skippedCount = 0;
        $duplicateCount = 0;
        $now = now();

        foreach ($payload as $row) {
            // 1. Lewati baris jika ruangan masih kosong / unmapped
            if (empty($row['ruangan_id'])) {
                $skippedCount++;
                continue;
            }

            $ruanganId = (string) $row['ruangan_id'];

            // 2. Pastikan ruangan_id sah dan aktif di database
            if (!isset($validRooms[$ruanganId])) {
                $skippedCount++;
                continue;
            }

            // 3. Validasi hari (1 = Senin s.d. 7 = Minggu)
            $hari = (int) ($row['hari'] ?? 0);
            if ($hari < 1 || $hari > 7) {
                $skippedCount++;
                continue;
            }

            // 4. Validasi & normalisasi format jam ke HH:MM (terima HH:MM maupun HH:MM:SS)
            $jamMulaiRaw = trim((string) ($row['jam_mulai'] ?? ''));
            $jamSelesaiRaw = trim((string) ($row['jam_selesai'] ?? ''));

            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $jamMulaiRaw) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $jamSelesaiRaw)) {
                $skippedCount++;
                continue;
            }

            $jamMulai = substr($jamMulaiRaw, 0, 5);
            $jamSelesai = substr($jamSelesaiRaw, 0, 5);

            if ($jamMulai >= $jamSelesai) {
                $skippedCount++;
                continue;
            }

            // 5. Validasi mata kuliah
            $mataKuliah = trim((string) ($row['mata_kuliah'] ?? ''));
            if ($mataKuliah === '') {
                $skippedCount++;
                continue;
            }

            $kelas = trim((string) ($row['kelas'] ?? ''));

            // 6. Cegah duplikasi jadwal dengan periode efektif yang beririsan (DB maupun batch yang sama)
            $dupKey = implode('|', [
                $ruanganId,
                $hari,
                $jamMulai,
                $jamSelesai,
                mb_strtolower($mataKuliah),
                mb_strtolower($kelas),
            ]);

            if (isset($existingKeys[$dupKey])) {
                $duplicateCount++;
                continue;
            }
            $existingKeys[$dupKey] = true;

            $insertBatch[] = [
                'id' => \Illuminate\Support\Str::uuid()->toString(),
                'ruangan_id' => $ruanganId,
                'tipe_jadwal' => 'rutin',
                'kategori' => 'Jadwal Akademik (Kuliah)',
                'hari' => $hari,
                'tanggal_spesifik' => null,
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'keterangan' => $mataKuliah . ($kelas !== '' ? '-' . $kelas : ''),
                'tgl_mulai_efektif' => $request->tgl_mulai_efektif_global,
                'tgl_selesai_efektif' => $request->tgl_selesai_efektif_global,
                'mata_kuliah' => $mataKuliah,
                'kode_mk' => $row['kode_mk'] ?? null,
                'kelas' => $kelas ?: null,
                'sks' => isset($row['sks']) ? (int) $row['sks'] : null,
                'kuota' => isset($row['kuota']) ? (int) $row['kuota'] : null,
                'pengampu' => $row['pengampu'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (empty($insertBatch)) {
            if ($duplicateCount > 0) {
                $msgEmpty = "Tidak ada jadwal baru: seluruh {$duplicateCount} jadwal sudah terdaftar pada periode ini";
                if ($skippedCount > 0) {
                    $msgEmpty .= " ({$skippedCount} ruangan belum dipilih)";
                }
                return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
                    ->with('success', $msgEmpty . '.');
            }

            return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
                ->withErrors(['Tidak ada jadwal perkuliahan valid yang dapat disimpan. Pastikan pemetaan ruangan telah dipilih dengan benar di sandbox.']);
        }

        $ditolakCount = 0;
        $dibatalkanCount = 0;

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($insertBatch, &$ditolakCount, &$dibatalkanCount) {
                foreach (array_chunk($insertBatch, 100) as $chunk) {
                    MrJadwalInternal::insert($chunk);
                }

                // --- MULAI: LOGIKA SAPU BERSIH (AUTO-REJECT / AUTO-REVOKE) ---
                $todayStr = \Carbon\Carbon::today()->format('Y-m-d');
                $holidayDates = \Modules\EOffice\Models\TanggalLibur::where('tanggal', '>=', $todayStr)
                    ->pluck('tanggal')
                    ->map(fn ($d) => substr((string) $d, 0, 10))
                    ->flip()
                    ->all();

                $peminjamans = \Modules\EOffice\Models\Peminjaman::whereIn('status', ['menunggu', 'disetujui'])
                    ->where('tanggal_pinjam', '>=', $todayStr)
                    ->get();

                foreach ($peminjamans as $p) {
                    $tglPinjam = $p->tanggal_pinjam instanceof \Carbon\CarbonInterface
                        ? $p->tanggal_pinjam->format('Y-m-d')
                        : substr((string) $p->tanggal_pinjam, 0, 10);

                    // Pada hari libur nasional, kuliah rutin ditiadakan sehingga tidak memicu Sapu Bersih
                    if (isset($holidayDates[$tglPinjam])) {
                        continue;
                    }
                    $hariPinjam = (int) \Carbon\Carbon::parse($tglPinjam)->format('N');
                    $jamMulaiPinjam = substr((string) $p->jam_mulai, 0, 5);
                    $jamSelesaiPinjam = substr((string) $p->jam_selesai, 0, 5);

                    $isConflict = false;
                    foreach ($insertBatch as $jadwal) {
                        if ($jadwal['ruangan_id'] == $p->ruangan_id && (int) $jadwal['hari'] === $hariPinjam) {
                            $startEfektif = $jadwal['tgl_mulai_efektif'];
                            $endEfektif = $jadwal['tgl_selesai_efektif'];
                            if ($tglPinjam >= $startEfektif && $tglPinjam <= $endEfektif) {
                                if ($jamMulaiPinjam < $jadwal['jam_selesai'] && $jamSelesaiPinjam > $jadwal['jam_mulai']) {
                                    $isConflict = true;
                                    break;
                                }
                            }
                        }
                    }

                    if ($isConflict) {
                        $kategori = 'Jadwal Perkuliahan Akademik';
                        $ruanganNama = $p->ruangan ? $p->ruangan->nama : 'Ruangan';
                        $tglFormatted = \Carbon\Carbon::parse($p->tanggal_pinjam)->translatedFormat('d M Y');
                        $jamMulai = substr($p->jam_mulai, 0, 5);
                        $jamSelesai = $p->jam_selesai ? substr($p->jam_selesai, 0, 5) : null;
                        $waktuFormatted = $jamSelesai ? "{$jamMulai} - {$jamSelesai} WIB" : "{$jamMulai} WIB";

                        if ($p->status === 'menunggu') {
                            $alasan = "Ditolak oleh Admin: Ruangan dialokasikan untuk {$kategori}. Silakan mengajukan permohonan di ruangan atau waktu lain.";
                            $notifMsg = "Pengajuan peminjaman {$ruanganNama} pada {$tglFormatted} pukul {$waktuFormatted} telah ditolak oleh Admin karena {$kategori}.";
                            $p->update([
                                'status' => 'ditolak',
                                'alasan_penolakan' => $alasan,
                                'waktu_approval' => now()
                            ]);
                            $ditolakCount++;
                            try {
                                \Modules\EOffice\Notifications\PeminjamanStatusUpdated::sendUnique($p->user, $p, false, $notifMsg);
                            } catch (\Throwable $e) {
                                // Notification failure is non-blocking
                            }
                            try {
                                event(new \Modules\EOffice\Events\RoomBookingStatusChanged($p, 'ditolak', 'menunggu', $alasan));
                            } catch (\Throwable $e) {
                                // Event failure is non-blocking
                            }
                        } elseif ($p->status === 'disetujui') {
                            $alasan = "Dibatalkan oleh Admin: Terjadi perubahan alokasi ruangan mendesak untuk {$kategori}. Hak penggunaan ruangan pada jadwal ini dicabut. Silakan mengajukan jadwal pengganti atau hubungi Admin.";
                            $notifMsg = "Izin peminjaman {$ruanganNama} pada {$tglFormatted} pukul {$waktuFormatted} yang sebelumnya telah disetujui, terpaksa dibatalkan oleh Admin karena {$kategori}.";
                            $p->update([
                                'status' => 'dibatalkan',
                                'alasan_penolakan' => $alasan,
                                'waktu_approval' => now()
                            ]);
                            $dibatalkanCount++;
                            try {
                                \Modules\EOffice\Notifications\PeminjamanStatusUpdated::sendUnique($p->user, $p, true, $notifMsg);
                            } catch (\Throwable $e) {
                                // Notification failure is non-blocking
                            }
                            try {
                                event(new \Modules\EOffice\Events\RoomBookingStatusChanged($p, 'dibatalkan', 'disetujui', $alasan));
                            } catch (\Throwable $e) {
                                // Event failure is non-blocking
                            }
                        }
                    }
                }
                // --- SELESAI: LOGIKA SAPU BERSIH ---
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('[SIAP Execute Import] Transaksi database gagal: ' . $e->getMessage());
            return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
                ->withErrors(['Gagal menyimpan jadwal perkuliahan: Terjadi kesalahan database (' . $e->getMessage() . ')']);
        }

        $notes = [];
        if ($duplicateCount > 0) {
            $notes[] = "{$duplicateCount} sudah terdaftar";
        }
        if ($skippedCount > 0) {
            $notes[] = "{$skippedCount} ruangan belum dipilih";
        }

        $msgInfo = 'Impor berhasil: ' . count($insertBatch) . ' jadwal baru ditambahkan';
        if (!empty($notes)) {
            $msgInfo .= ' (' . implode(', ', $notes) . ')';
        }
        $msgInfo .= '.';

        if ($ditolakCount > 0 || $dibatalkanCount > 0) {
            $msgInfo .= " Sterilisasi: {$ditolakCount} permohonan ditolak otomatis & {$dibatalkanCount} jadwal disetujui dibatalkan otomatis karena bentrok.";
        }

        return redirect()->route('eoffice.peminjaman.admin.jadwal-akademik.index')
            ->with('success', $msgInfo);
    }

    /**
     * API untuk AJAX Cek Bentrok Realtime di UI
     * Versi Upgrade: Mendukung Multi-Room, Multi-Hari, & Summarization
     */
    public function checkCollision(Request $request)
    {
        $tipe = $request->tipe_jadwal; // rutin atau spesifik
        $kategori = $request->kategori;
        $jamMulai = $request->jam_mulai;
        $jamSelesai = $request->jam_selesai;
        $excludeId = $request->exclude_id; // id jika sedang edit

        if (!$jamMulai || !$jamSelesai) {
            return response()->json(['conflict' => false]);
        }

        // Normalisasi Ruangan
        $ruangans = [];
        if ($request->has('ruangan_ids') && is_array($request->ruangan_ids) && count($request->ruangan_ids) > 0) {
            $ruangans = $request->ruangan_ids;
        } elseif ($request->has('ruangan_id') && $request->ruangan_id) {
            $ruangans = [$request->ruangan_id];
        }

        if (empty($ruangans)) {
            return response()->json(['conflict' => false]);
        }

        // Normalisasi Tanggal
        $dates = [];
        if ($tipe === 'rutin' || $kategori === 'Jadwal Akademik (Kuliah)') {
            if (!$request->hari) return response()->json(['conflict' => false]);
            $dates = [$request->hari];
        } else {
            if ($request->has('is_multiday') && filter_var($request->is_multiday, FILTER_VALIDATE_BOOLEAN)) {
                if (!$request->tanggal_mulai || !$request->tanggal_selesai) return response()->json(['conflict' => false]);
                $start = \Carbon\Carbon::parse($request->tanggal_mulai);
                $end = \Carbon\Carbon::parse($request->tanggal_selesai);
                for ($d = $start; $d->lte($end); $d->addDay()) {
                    $dates[] = $d->format('Y-m-d');
                }
            } else {
                if (!$request->tanggal_spesifik) return response()->json(['conflict' => false]);
                $dates[] = $request->tanggal_spesifik;
            }
        }

        $conflictsList = [];
        $akademikDetails = [];
        $peminjamanDetails = [];

        foreach ($ruangans as $r_id) {
            foreach ($dates as $dateOrHari) {
                // 1. Hitung Bentrok dengan Jadwal Internal (Akademik & Agenda Internal Lainnya)
                $queryCheck = MrJadwalInternal::where('ruangan_id', $r_id)
                    ->where(function ($q) use ($jamMulai, $jamSelesai) {
                        $q->where('jam_mulai', '<', $jamSelesai)
                            ->where('jam_selesai', '>', $jamMulai);
                    });

                if ($excludeId) {
                    $queryCheck->where('id', '!=', $excludeId);
                }

                if ($tipe === 'rutin' || $kategori === 'Jadwal Akademik (Kuliah)') {
                    $queryCheck->where('hari', $dateOrHari);
                } else {
                    // Tipe spesifik: cek spesifik lain DAN cek perkuliahan rutin yang aktif di hari tersebut
                    $dayOfWeek = \Carbon\Carbon::parse($dateOrHari)->dayOfWeekIso;
                    $isHoliday = \Modules\EOffice\Models\TanggalLibur::where('tanggal', $dateOrHari)->exists();

                    $queryCheck->where(function ($cq) use ($dateOrHari, $dayOfWeek, $isHoliday) {
                        $cq->where('tanggal_spesifik', $dateOrHari);
                        if (!$isHoliday) {
                            $cq->orWhere(function ($rq) use ($dayOfWeek, $dateOrHari) {
                                $rq->where('tipe_jadwal', 'rutin')
                                    ->where('hari', $dayOfWeek)
                                    ->where(function ($tq) use ($dateOrHari) {
                                        $tq->whereNull('tgl_mulai_efektif')
                                            ->orWhere('tgl_mulai_efektif', '<=', $dateOrHari);
                                    })
                                    ->where(function ($tq) use ($dateOrHari) {
                                        $tq->whereNull('tgl_selesai_efektif')
                                            ->orWhere('tgl_selesai_efektif', '>=', $dateOrHari);
                                    });
                            });
                        }
                    });
                }

                $conflicts = $queryCheck->get();
                foreach ($conflicts as $c) {
                    $isAkademik = ($c->kategori === 'Jadwal Akademik (Kuliah)' || !empty($c->mata_kuliah));
                    if ($isAkademik) {
                        $tipeLabel = $c->tipe_jadwal === 'rutin' ? 'Kuliah Rutin' : 'Akademik';
                        $nama = $c->mata_kuliah ? ($c->mata_kuliah . ($c->kelas ? ' - Kelas ' . $c->kelas : '')) : ($c->keterangan ?: 'Jadwal Perkuliahan');
                    } else {
                        $tipeLabel = 'Agenda Internal';
                        $nama = $c->keterangan ?: ($c->kategori ?: 'Pemeliharaan / Blokir Ruangan');
                    }

                    $waktuRange = substr($c->jam_mulai, 0, 5) . ' - ' . substr($c->jam_selesai, 0, 5) . ' WIB';
                    $tglIndo = $tipe === 'rutin' ? null : \Carbon\Carbon::parse($dateOrHari)->locale('id')->translatedFormat('l, d F Y');

                    $conflictsList[] = [
                        'tipe' => $tipeLabel,
                        'nama' => $nama,
                        'waktu' => $waktuRange,
                        'tanggal' => $tglIndo,
                    ];

                    $akademikDetails[] = [
                        'nama' => $nama,
                        'waktu' => substr($c->jam_mulai, 0, 5) . ' - ' . substr($c->jam_selesai, 0, 5)
                    ];
                }

                // 2. Hitung Bentrok dengan Peminjaman Mahasiswa
                if ($tipe === 'spesifik' && $kategori !== 'Jadwal Akademik (Kuliah)') {
                    $peminjamanConflicts = \Modules\EOffice\Models\Peminjaman::with('user')->where('ruangan_id', $r_id)
                        ->where('tanggal_pinjam', $dateOrHari)
                        ->whereIn('status', ['menunggu', 'disetujui'])
                        ->where(function ($q) use ($jamMulai, $jamSelesai) {
                            $q->where('jam_mulai', '<', $jamSelesai)
                                ->where('jam_selesai', '>', $jamMulai);
                        })->get();
                    
                    foreach ($peminjamanConflicts as $p) {
                        $namaPemohon = $p->user ? " ({$p->user->name})" : '';
                        $nama = ($p->tujuan ?: 'Peminjaman Ruangan') . $namaPemohon;
                        $waktuRange = substr($p->jam_mulai, 0, 5) . ' - ' . substr($p->jam_selesai, 0, 5) . ' WIB';
                        $tglIndo = \Carbon\Carbon::parse($dateOrHari)->locale('id')->translatedFormat('l, d F Y');

                        $statusBadge = $p->status === 'menunggu' ? ' (Menunggu)' : ' (Disetujui)';
                        $conflictsList[] = [
                            'tipe' => 'Peminjaman Mahasiswa' . $statusBadge,
                            'status' => $p->status,
                            'nama' => $nama,
                            'waktu' => $waktuRange,
                            'tanggal' => $tglIndo,
                        ];

                        $peminjamanDetails[] = [
                            'nama' => $p->tujuan,
                            'waktu' => substr($p->jam_mulai, 0, 5) . ' - ' . substr($p->jam_selesai, 0, 5)
                        ];
                    }
                }
            }
        }

        $totalConflicts = count($conflictsList);
        if ($totalConflicts > 0) {
            return response()->json([
                'conflict' => true,
                'count' => $totalConflicts,
                'message' => "Terdapat {$totalConflicts} jadwal yang beririsan dengan waktu yang dipilih.",
                'conflicts' => $conflictsList,
                'akademik_details' => $akademikDetails,
                'peminjaman_details' => $peminjamanDetails,
            ]);
        }

        return response()->json(['conflict' => false]);
    }

    /**
     * Batalkan/tolak otomatis peminjaman yang bertabrakan dengan jadwal internal (spesifik maupun rutin/akademik).
     */
    private function cancelOverlappingBookings(
        $ruanganId,
        bool $isRutin,
        $dateOrHari,
        string $jamMulai,
        string $jamSelesai,
        string $kategori,
        ?string $tglMulaiEfektif = null,
        ?string $tglSelesaiEfektif = null
    ): void {
        if (!$isRutin) {
            $peminjamans = \Modules\EOffice\Models\Peminjaman::with(['user', 'ruangan'])
                ->where('ruangan_id', $ruanganId)
                ->where('tanggal_pinjam', $dateOrHari)
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where(function ($q) use ($jamMulai, $jamSelesai) {
                    $q->where('jam_mulai', '<', $jamSelesai)
                        ->where('jam_selesai', '>', $jamMulai);
                })
                ->get();
        } else {
            $today = \Carbon\Carbon::today()->format('Y-m-d');
            $holidayDates = \Modules\EOffice\Models\TanggalLibur::where('tanggal', '>=', $today)
                ->pluck('tanggal')
                ->map(fn($d) => $d instanceof \Carbon\CarbonInterface ? $d->format('Y-m-d') : substr((string) $d, 0, 10))
                ->flip()
                ->all();

            $candidates = \Modules\EOffice\Models\Peminjaman::with(['user', 'ruangan'])
                ->where('ruangan_id', $ruanganId)
                ->where('tanggal_pinjam', '>=', $today)
                ->whereIn('status', ['menunggu', 'disetujui'])
                ->where(function ($q) use ($jamMulai, $jamSelesai) {
                    $q->where('jam_mulai', '<', $jamSelesai)
                        ->where('jam_selesai', '>', $jamMulai);
                })
                ->get();

            $targetHari = (int) $dateOrHari;
            $peminjamans = $candidates->filter(function ($p) use ($targetHari, $tglMulaiEfektif, $tglSelesaiEfektif, $holidayDates) {
                $tglPinjam = $p->tanggal_pinjam instanceof \Carbon\CarbonInterface
                    ? $p->tanggal_pinjam->format('Y-m-d')
                    : substr((string) $p->tanggal_pinjam, 0, 10);

                if ((int) \Carbon\Carbon::parse($tglPinjam)->format('N') !== $targetHari) {
                    return false;
                }
                if (!empty($tglMulaiEfektif) && $tglPinjam < $tglMulaiEfektif) {
                    return false;
                }
                if (!empty($tglSelesaiEfektif) && $tglPinjam > $tglSelesaiEfektif) {
                    return false;
                }
                if (isset($holidayDates[$tglPinjam])) {
                    return false;
                }
                return true;
            });
        }

        $kategoriLabel = $kategori ?: 'Pemeliharaan / Penutupan';
        foreach ($peminjamans as $p) {
            $prevStatus = $p->status;
            $isApprovedBefore = ($prevStatus === 'disetujui');
            $newStatus = $isApprovedBefore ? 'dibatalkan' : 'ditolak';

            $ruanganNama = $p->ruangan ? $p->ruangan->nama : 'Ruangan';
            $tglFormatted = \Carbon\Carbon::parse($p->tanggal_pinjam)->translatedFormat('d M Y');
            $pJamMulai = substr($p->jam_mulai, 0, 5);
            $pJamSelesai = $p->jam_selesai ? substr($p->jam_selesai, 0, 5) : null;
            $waktuFormatted = $pJamSelesai ? "{$pJamMulai} - {$pJamSelesai} WIB" : "{$pJamMulai} WIB";

            if ($isApprovedBefore) {
                $alasan = "Dibatalkan oleh Admin: Terjadi perubahan alokasi ruangan mendesak untuk {$kategoriLabel}. Hak penggunaan ruangan pada jadwal ini dicabut. Silakan mengajukan jadwal pengganti atau hubungi Admin.";
                $notifMsg = "Izin peminjaman {$ruanganNama} pada {$tglFormatted} pukul {$waktuFormatted} yang sebelumnya telah disetujui, terpaksa dibatalkan oleh Admin karena {$kategoriLabel}.";
            } else {
                $alasan = "Ditolak oleh Admin: Ruangan dialokasikan untuk {$kategoriLabel}. Silakan mengajukan permohonan di ruangan atau waktu lain.";
                $notifMsg = "Pengajuan peminjaman {$ruanganNama} pada {$tglFormatted} pukul {$waktuFormatted} telah ditolak oleh Admin karena {$kategoriLabel}.";
            }

            $p->update([
                'status' => $newStatus,
                'alasan_penolakan' => $alasan,
                'waktu_approval' => now(),
            ]);

            if ($p->user) {
                \Modules\EOffice\Notifications\PeminjamanStatusUpdated::sendUnique($p->user, $p, $isApprovedBefore, $notifMsg);
            }

            event(new \Modules\EOffice\Events\RoomBookingStatusChanged($p, $newStatus, $prevStatus, $alasan));
        }
    }

}
