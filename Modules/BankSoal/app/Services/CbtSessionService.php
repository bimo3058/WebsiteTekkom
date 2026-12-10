<?php

namespace Modules\BankSoal\Services;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\BankSoal\Enums\JadwalStatus;
use Modules\BankSoal\Enums\KompreSessionStatus;
use Modules\BankSoal\Jobs\AutoFinishExamJob;
use Modules\BankSoal\Models\Komprehensif\JadwalUjian;
use Modules\BankSoal\Models\Komprehensif\KompreJawaban;
use Modules\BankSoal\Models\Komprehensif\KompreSession;
use Modules\BankSoal\Models\Pertanyaan;
use Modules\BankSoal\Models\Shared\Cpl;
use Modules\BankSoal\Services\Komprehensif\KompreResultService;
use Modules\BankSoal\Services\Komprehensif\KompreSettingService;

class CbtSessionService
{
    /** Durasi ujian dalam menit. */
    public const EXAM_DURATION_MINUTES = 100;

    /** Jumlah soal yang diambil per CPL. */
    private const SOAL_PER_CPL = 10;

    /** Jumlah CPL yang digunakan dalam satu sesi. */
    private const TOTAL_CPL = 10;

    /**
     * Mulai sesi ujian baru untuk mahasiswa.
     *
     * Bersifat idempoten: jika mahasiswa sudah punya sesi ongoing, sesi itu
     * yang dikembalikan (tidak pernah ada dua sesi ongoing untuk satu user).
     *
     * Perlindungan race condition berlapis:
     * 1. Advisory lock per user (PostgreSQL) — menyerialkan request paralel
     *    meskipun belum ada baris sesi untuk di-lock.
     * 2. Pengecekan ongoing di dalam transaksi.
     * 3. Unique partial index `uniq_kompre_session_ongoing_user` sebagai
     *    jaring pengaman terakhir; pelanggarannya ditangkap dan sesi
     *    pemenang yang dipakai.
     */
    public function startSession(JadwalUjian $jadwal, int $userId): KompreSession
    {
        if (KompreSession::where('user_id', $userId)
            ->where('status', KompreSessionStatus::Finished)
            ->where('lulus', true)
            ->exists()) {
            throw new \RuntimeException('Anda sudah dinyatakan lulus ujian komprehensif.');
        }

        try {
            return DB::transaction(function () use ($jadwal, $userId) {
                if (DB::connection()->getDriverName() === 'pgsql') {
                    DB::select('SELECT pg_advisory_xact_lock(?)', [$userId]);
                }

                $existing = KompreSession::where('user_id', $userId)
                    ->where('status', KompreSessionStatus::Ongoing)
                    ->first();

                if ($existing) {
                    return $existing;
                }

                $session = KompreSession::create([
                    'user_id' => $userId,
                    'jadwal_id' => $jadwal->id,
                    'title' => 'Ujian Komprehensif '.$jadwal->nama_sesi,
                    'started_at' => now(),
                    'status' => KompreSessionStatus::Ongoing,
                    // Snapshot aturan kelulusan saat ujian dimulai agar
                    // perubahan setting tidak memengaruhi sesi berjalan.
                    'passing_rule' => app(KompreSettingService::class)->passingRule(),
                ]);

                $this->generateSoal($session);

                // ✅ Ketat: end_time = min(started_at + 100 menit, waktu_selesai jadwal)
                // Mahasiswa yang terlambat masuk mendapat sisa waktu gate, bukan penuh 100 menit.
                $gateClose = Carbon::parse(
                    $jadwal->tanggal_ujian->format('Y-m-d').' '.$jadwal->waktu_selesai
                );
                $endByDuration = $session->started_at->copy()->addMinutes(self::EXAM_DURATION_MINUTES);
                $endTime = $endByDuration->lt($gateClose) ? $endByDuration : $gateClose;

                // Dispatch auto-finish job dari server sebagai perlindungan
                // terhadap manipulasi timer client-side.
                // Hanya aktif jika queue driver bukan 'sync'.
                if (config('queue.default') !== 'sync') {
                    AutoFinishExamJob::dispatch($session->id)
                        ->delay($endTime->copy()->addSeconds(30)); // 30 detik buffer
                }

                return $session;
            });
        } catch (QueryException $exception) {
            // Balapan request paralel: request lain menang membuat sesi lebih dulu.
            if ($this->isUniqueViolation($exception)) {
                $winner = KompreSession::where('user_id', $userId)
                    ->where('status', KompreSessionStatus::Ongoing)
                    ->first();

                if ($winner) {
                    return $winner;
                }
            }

            throw $exception;
        }
    }

    /**
     * Cek apakah QueryException merupakan pelanggaran unique constraint (SQLSTATE 23505).
     */
    private function isUniqueViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? $exception->getCode()) === '23505';
    }

    /**
     * Hasilkan soal ujian dengan distribusi tingkat kesulitan adaptif.
     *
     * Alur:
     * 1. Analisis kelemahan CPL dari sesi terakhir yang gagal (jika ada)
     * 2. Tentukan distribusi target (easy/intermediate/advanced) per CPL
     * 3. Balance pool soal jika distribusi di bank soal timpang
     * 4. Pilih soal sesuai distribusi, acak di dalam tiap CPL, gabung berurutan
     *    CPL 1 → CPL 10 (no. 1-10 = CPL 1, 11-20 = CPL 2, dst.), bulk insert
     *
     * Jika mahasiswa belum pernah ujian → distribusi default (3/4/3).
     * Jika pernah gagal → CPL lemah mendapat soal lebih mudah,
     * CPL kuat mendapat soal lebih sulit.
     */
    public function generateSoal(KompreSession $session): void
    {
        // ── Step 1: Analisis CPL weakness dari riwayat ujian sebelumnya ──
        $cplWeakness = $this->analyzeCplWeakness($session->user_id);

        // ── Step 2: Ambil 10 CPL berurutan by kode (CPL-001..CPL-010) dan semua soal disetujui ──
        $cplIds = Cpl::orderBy('kode')->limit(self::TOTAL_CPL)->pluck('id');

        $allPertanyaans = Pertanyaan::whereIn('cpl_id', $cplIds)
            ->where('status', Pertanyaan::STATUS_DISETUJUI)
            ->with('jawaban:id,soal_id')
            ->get();

        $soals = collect();

        // ── Step 3: Per CPL, balance pool lalu pilih soal ──
        foreach ($cplIds as $cplId) {
            $pool = $allPertanyaans->where('cpl_id', $cplId);

            // Tentukan distribusi target berdasarkan weakness map
            $kategori = $cplWeakness[$cplId] ?? 'default';
            $distribution = $this->getDifficultyDistribution($kategori);

            // Balance pool: promosikan soal surplus ke level defisit
            $balancedPool = $this->balancePool($pool, $distribution);

            // Pilih soal sesuai distribusi dari pool yang sudah balanced
            $picked = collect();
            foreach ($distribution as $level => $count) {
                if ($count <= 0) {
                    continue;
                }
                $picked = $picked->merge(
                    $balancedPool[$level]->take($count)
                );
            }

            // Fallback terakhir: jika masih kurang, ambil dari sisa apapun
            if ($picked->count() < self::SOAL_PER_CPL) {
                $remaining = $pool->diff($picked)->shuffle();
                $picked = $picked->merge(
                    $remaining->take(self::SOAL_PER_CPL - $picked->count())
                );
            }

            // Acak urutan soal DI DALAM CPL ini saja — gabungan antar-CPL tetap
            // berurutan (CPL 1 → CPL 10) karena loop berjalan sesuai urutan kode CPL.
            $soals = $soals->merge($picked->take(self::SOAL_PER_CPL)->shuffle()->values());
        }

        // ── Step 4: (sengaja tidak ada shuffle global — urutan per CPL dipertahankan) ──

        // ── Step 5: Validasi minimum soal ──
        $required = self::SOAL_PER_CPL * self::TOTAL_CPL;
        if ($soals->count() < $required) {
            throw new \RuntimeException(sprintf(
                'Bank soal tidak mencukupi. Dibutuhkan %d soal (%d CPL × %d soal), hanya %d tersedia. Hubungi admin untuk menambah soal.',
                $required,
                self::TOTAL_CPL,
                self::SOAL_PER_CPL,
                $soals->count()
            ));
        }

        // ── Step 6: Satu bulk INSERT (tidak berubah) ──
        $now = now();
        $rows = $soals->map(function ($soal, $idx) use ($session, $now) {
            $opsiIds = $soal->jawaban->pluck('id')->shuffle()->toArray();

            return [
                'kompre_session_id' => $session->id,
                'pertanyaan_id' => $soal->id,
                'urutan_soal' => $idx + 1,
                'urutan_opsi' => json_encode($opsiIds),
                'kesulitan_now' => $soal->kesulitan, // tetap simpan kesulitan ASLI
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->toArray();

        KompreJawaban::insert($rows);
    }

    /**
     * Hitung skor akhir sebagai persentase jawaban benar.
     *
     * Mengembalikan float antara 0–100 (dibulatkan 2 desimal).
     * Sumber tunggal kebenaran untuk kalkulasi skor — dipakai oleh
     * student self-submit maupun admin force-submit.
     */
    public function calculateScore(KompreSession $session): float
    {
        $jawabans = KompreJawaban::where('kompre_session_id', $session->id)
            ->with('opsiTerpilih')
            ->get();

        $total = $jawabans->count();

        if ($total === 0) {
            return 0.0;
        }

        $benar = $jawabans->filter(
            fn ($j) => $j->opsiTerpilih && $j->opsiTerpilih->is_benar
        )->count();

        return round(($benar / $total) * 100, 2);
    }

    /**
     * Selesaikan sesi ongoing yang sudah melewati batas waktu server.
     */
    public function finishExpiredSessions(): int
    {
        $finished = 0;

        $sessions = KompreSession::with('jadwal')
            ->where('status', KompreSessionStatus::Ongoing)
            ->whereNotNull('started_at')
            ->get();

        foreach ($sessions as $session) {
            try {
                if ($this->getEndTime($session)->gt(now())) {
                    continue;
                }

                $this->finishSession($session);
                $finished++;
            } catch (\Throwable $exception) {
                Log::warning('Gagal menyelesaikan sesi ujian kedaluwarsa.', [
                    'session_id' => $session->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        $this->finishExpiredSchedules();

        return $finished;
    }

    /**
     * Tutup jadwal yang waktu selesainya sudah lewat.
     */
    private function finishExpiredSchedules(): void
    {
        $now = now();

        JadwalUjian::where('status', '!=', JadwalStatus::Selesai->value)
            ->whereNotNull('tanggal_ujian')
            ->whereNotNull('waktu_selesai')
            ->get()
            ->filter(fn (JadwalUjian $jadwal) => Carbon::parse(
                $jadwal->tanggal_ujian->format('Y-m-d').' '.$jadwal->waktu_selesai
            )->lte($now))
            ->each(fn (JadwalUjian $jadwal) => $jadwal->update([
                'status' => JadwalStatus::Selesai->value,
                'token' => null,
            ]));
    }

    /**
     * Selesaikan sesi ujian: hitung skor dan tandai sebagai finished.
     */
    public function finishSession(KompreSession $session): void
    {
        $result = (new KompreResultService)->evaluate($session);

        $session->update([
            'status' => KompreSessionStatus::Finished,
            'finished_at' => now(),
            'score' => $result['score'],
            'lulus' => $result['lulus'],
            'cpl_scores' => $result['cpl_scores'],
            'passing_rule' => $result['passing_rule'],
        ]);
    }

    /**
     * Hitung waktu berakhirnya ujian.
     *
     * Menggunakan aturan KETAT: end_time = min(started_at + 100 menit, waktu_selesai sesi).
     * Mahasiswa yang terlambat masuk hanya mendapat sisa waktu gate, bukan penuh 100 menit.
     *
     * Membutuhkan relasi 'jadwal' di-load sebelumnya.
     */
    public function getEndTime(KompreSession $session): Carbon
    {
        $endByDuration = $session->started_at->copy()->addMinutes(self::EXAM_DURATION_MINUTES);

        // Jika jadwal tersedia, cap di waktu_selesai gate
        if ($session->relationLoaded('jadwal') && $session->jadwal) {
            $gateClose = Carbon::parse(
                $session->jadwal->tanggal_ujian->format('Y-m-d').' '.$session->jadwal->waktu_selesai
            );

            return $endByDuration->lt($gateClose) ? $endByDuration : $gateClose;
        }

        // Fallback: tanpa jadwal, gunakan durasi penuh (backward-compatible)
        return $endByDuration;
    }

    // =========================================================================
    // Adaptive Difficulty Logic
    // =========================================================================

    /**
     * Analisis kelemahan CPL dari sesi terakhir yang gagal.
     *
     * Selalu mengambil sesi TERAKHIR yang gagal (lulus = false).
     * Bersifat iteratif: jika gagal 3x, yang dianalisis adalah kegagalan ke-3.
     * Jika tidak ada riwayat gagal (ujian pertama), return array kosong
     * sehingga distribusi default diterapkan.
     *
     * Mahasiswa yang sudah lulus tidak bisa ujian lagi, jadi tidak perlu
     * cek apakah pernah lulus setelah gagal.
     *
     * @return array<int, string> [cpl_id => 'sangat_lemah'|'lemah'|'cukup'|'baik']
     */
    private function analyzeCplWeakness(int $userId): array
    {
        $lastFailedSession = KompreSession::where('user_id', $userId)
            ->where('status', KompreSessionStatus::Finished)
            ->where('source', 'cbt')
            ->where('lulus', false)
            ->orderByDesc('finished_at')
            ->first();

        // Ujian pertama kali atau tidak ada riwayat gagal
        if (! $lastFailedSession) {
            return [];
        }

        $cplScores = $lastFailedSession->cpl_scores;

        if (empty($cplScores)) {
            $cplScores = (new KompreResultService)->calculateCplScores($lastFailedSession);
        }

        $cplMap = [];

        foreach ($cplScores as $cpl) {
            $nilai = (float) ($cpl['nilai'] ?? 0);

            $cplMap[$cpl['cpl_id']] = match (true) {
                $nilai <= 3.0 => 'sangat_lemah',
                $nilai <= 5.0 => 'lemah',
                $nilai <= 7.0 => 'cukup',
                default => 'baik',
            };
        }

        return $cplMap;
    }

    /**
     * Distribusi target soal per tingkat kesulitan berdasarkan kategori CPL.
     *
     * @return array{easy: int, intermediate: int, advanced: int}
     */
    private function getDifficultyDistribution(string $kategori): array
    {
        return match ($kategori) {
            'sangat_lemah' => ['easy' => 7, 'intermediate' => 3, 'advanced' => 0],
            'lemah' => ['easy' => 4, 'intermediate' => 4, 'advanced' => 2],
            'cukup' => ['easy' => 2, 'intermediate' => 5, 'advanced' => 3],
            'baik' => ['easy' => 1, 'intermediate' => 4, 'advanced' => 5],
            default => ['easy' => 3, 'intermediate' => 4, 'advanced' => 3],
        };
    }

    /**
     * Smart Pool Balancer — seimbangkan pool soal per CPL.
     *
     * Jika suatu level kesulitan tidak punya cukup soal untuk memenuhi
     * distribusi target, ambil soal dari level TERDEKAT yang surplus
     * sebagai "decoy". Soal yang dipromosikan tetap menyimpan kesulitan
     * aslinya — promosi hanya mempengaruhi slot distribusi.
     *
     * Prioritas promosi (dari level terdekat):
     *   - Defisit intermediate → isi dari easy dulu, baru advanced
     *   - Defisit advanced     → isi dari intermediate dulu, baru easy
     *   - Defisit easy         → isi dari intermediate dulu, baru advanced
     *
     * @param  Collection  $pool  Semua soal untuk 1 CPL
     * @param  array{easy: int, intermediate: int, advanced: int}  $distribution  Target distribusi
     * @return array{easy: Collection, intermediate: Collection, advanced: Collection}
     */
    private function balancePool($pool, array $distribution): array
    {
        $levels = ['easy', 'intermediate', 'advanced'];

        // 1. Kelompokkan pool asli berdasarkan kesulitan
        $grouped = [];
        foreach ($levels as $level) {
            $grouped[$level] = $pool->where('kesulitan', $level)->shuffle()->values();
        }

        // 2. Hitung surplus & defisit per level
        $surplus = [];
        $deficit = [];
        foreach ($levels as $level) {
            $have = $grouped[$level]->count();
            $need = $distribution[$level];
            if ($have > $need) {
                $surplus[$level] = $have - $need;
            } elseif ($have < $need) {
                $deficit[$level] = $need - $have;
            }
        }

        // 3. Urutan promosi: ambil dari level TERDEKAT dulu
        $promotionOrder = [
            'easy' => ['intermediate', 'advanced'],
            'intermediate' => ['easy', 'advanced'],
            'advanced' => ['intermediate', 'easy'],
        ];

        // 4. Promosikan soal surplus ke level defisit
        foreach ($deficit as $deficitLevel => $deficitCount) {
            $donors = $promotionOrder[$deficitLevel] ?? [];

            foreach ($donors as $donorLevel) {
                if ($deficitCount <= 0) {
                    break;
                }
                if (($surplus[$donorLevel] ?? 0) <= 0) {
                    continue;
                }

                // Soal yang bisa didonasikan = sisanya setelah slot asli terpenuhi
                $donorPool = $grouped[$donorLevel];
                $donorNeeded = $distribution[$donorLevel];
                $available = $donorPool->slice($donorNeeded)->values();
                $toMove = min($deficitCount, $available->count(), $surplus[$donorLevel]);

                if ($toMove > 0) {
                    // Pindahkan ke pool level defisit
                    $moved = $available->take($toMove);
                    $grouped[$deficitLevel] = $grouped[$deficitLevel]->merge($moved);

                    // Kurangi surplus dan defisit
                    $surplus[$donorLevel] -= $toMove;
                    $deficitCount -= $toMove;
                }
            }
        }

        return $grouped;
    }
}
