<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Modules\BankSoal\Enums\KompreSessionStatus;
use Modules\BankSoal\Http\Controllers\Komprehensif\CbtEngineController;
use Modules\BankSoal\Http\Requests\Komprehensif\SaveAnswerRequest;
use Modules\BankSoal\Jobs\AutoFinishExamJob;
use Modules\BankSoal\Models\Cpl;
use Modules\BankSoal\Models\Jawaban;
use Modules\BankSoal\Models\Komprehensif\JadwalUjian;
use Modules\BankSoal\Models\Komprehensif\KompreJawaban;
use Modules\BankSoal\Models\Komprehensif\KompreSession;
use Modules\BankSoal\Models\Komprehensif\PendaftarUjian;
use Modules\BankSoal\Models\Komprehensif\PeriodeUjian;
use Modules\BankSoal\Models\Pertanyaan;
use Modules\BankSoal\Services\CbtSessionService;
use Modules\BankSoal\Services\Komprehensif\PendaftaranService;
use Tests\TestCase;

class KompreSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->runMigration('database/migrations/2026_02_15_111353_create_users_table.php');
        $this->runMigration('database/migrations/2026_02_18_104631_add_auth_columns_to_users_table.php');
        $this->runMigration('database/migrations/2026_02_20_085615_add_password_to_users_table.php');
        $this->runMigration('database/migrations/2026_08_08_000002_add_presence_columns_to_users_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092214_create_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_100030_add_tanggal_ujian_to_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_05_13_161224_add_kuota_and_target_options_to_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092217_create_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_102724_add_tanggal_ujian_to_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_04_23_231013_add_status_and_token_to_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092220_create_bs_pendaftar_ujians_table.php');
        $this->runMigration('database/migrations/2026_04_16_173454_add_kontak_wa_to_bs_pendaftar_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_24_032833_create_bs_kompre_session_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_04_23_225401_add_jadwal_id_to_bs_kompre_session_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_11_10_000001_add_result_columns_to_bs_kompre_session_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_11_11_000004_add_passing_rule_to_bs_kompre_session_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_20_013401_create_bs_cpl_table.php');
        Schema::table('bs_cpl', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable();
        });
        $this->runMigration('database/migrations/2026_09_17_023723_add_last_seen_at_to_users_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_20_013516_create_bs_pertanyaan_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_20_013547_create_bs_jawaban_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_24_032857_create_bs_kompre_jawaban_table.php');
        $this->runMigration('database/migrations/2026_04_23_202643_alter_bs_kompre_jawaban_make_nullable_add_urutan_opsi.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_04_26_130000_add_is_ragu_to_bs_kompre_jawaban_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_05_15_000005_create_bs_pengaturan_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_11_11_000003_add_kompre_passing_rule_settings.php');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_kuota_pendaftaran_penuh_menolak_pendaftar_kedua(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Kuota',
            'slug' => 'periode-kuota-'.uniqid(),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
            'kuota_peserta' => 1,
        ]);

        PendaftarUjian::create([
            'periode_ujian_id' => $periode->id,
            'mahasiswa_id' => $userA->id,
            'nim' => '21120121120001',
            'nama_lengkap' => $userA->name,
            'kontak_wa' => '+6281234500001',
            'semester_aktif' => 9,
            'target_wisuda' => '2027',
            'status_pendaftaran' => 'pending',
        ]);

        $payload = [
            'nim' => '21120121120002',
            'nama' => $userB->name,
            'kontak_wa' => '+6281234500002',
            'semester' => 9,
            'target_wisuda' => '2027',
            'dosen_pembimbing_1_id' => null,
            'dosen_pembimbing_2_id' => null,
        ];

        try {
            app(PendaftaranService::class)->daftar($periode, $userB->id, $payload);
            $this->fail('Pendaftaran seharusnya ditolak karena kuota penuh.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('kuota', $exception->getMessage());
        }

        $this->assertSame(1, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_pendaftaran_ganda_ditolak(): void
    {
        $user = User::factory()->create();

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Pendaftaran Ganda',
            'slug' => 'periode-ganda-'.uniqid(),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
        ]);

        $payload = [
            'nim' => '21120121120011',
            'nama' => $user->name,
            'kontak_wa' => '+6281234500011',
            'semester' => 9,
            'target_wisuda' => '2027',
            'dosen_pembimbing_1_id' => null,
            'dosen_pembimbing_2_id' => null,
        ];

        $service = app(PendaftaranService::class);
        $service->daftar($periode, $user->id, $payload);

        try {
            $service->daftar($periode, $user->id, $payload);
            $this->fail('Pendaftaran ganda seharusnya ditolak.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('sudah terdaftar', $exception->getMessage());
        }

        $this->assertSame(1, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_verifikasi_ganda_tetap_konsisten(): void
    {
        $user = User::factory()->create();

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Verifikasi',
            'slug' => 'periode-verifikasi-'.uniqid(),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
        ]);

        $pendaftar = PendaftarUjian::create([
            'periode_ujian_id' => $periode->id,
            'mahasiswa_id' => $user->id,
            'nim' => '21120121120012',
            'nama_lengkap' => $user->name,
            'kontak_wa' => '+6281234500012',
            'semester_aktif' => 9,
            'target_wisuda' => '2027',
            'status_pendaftaran' => 'pending',
        ]);

        $url = route('banksoal.pendaftaran.updateStatus', $pendaftar->id);
        $payload = [
            'status_pendaftaran' => 'approved',
            'catatan_admin' => 'Verifikasi safety',
        ];

        $this->withoutMiddleware();
        $this->actingAs($user)->patch($url, $payload)->assertRedirect();
        $this->assertSame('approved', $pendaftar->refresh()->status_pendaftaran->value);

        $this->actingAs($user)->patch($url, $payload)->assertRedirect();
        $this->assertSame('approved', $pendaftar->refresh()->status_pendaftaran->value);
        $this->assertSame(1, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_token_salah_atau_kedaluwarsa_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-16 10:00:00'));

        $user = User::factory()->create();

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Token',
            'slug' => 'periode-token-'.uniqid(),
            'tanggal_mulai' => '2026-11-15',
            'tanggal_selesai' => '2026-11-17',
            'tanggal_mulai_ujian' => '2026-11-15',
            'tanggal_selesai_ujian' => '2026-11-17',
            'status' => 'aktif',
        ]);

        $schedules = [
            JadwalUjian::create([
                'periode_ujian_id' => $periode->id,
                'nama_sesi' => 'Sesi Token Valid',
                'tanggal_ujian' => '2026-11-16',
                'kuota' => 10,
                'waktu_mulai' => '07:00:00',
                'waktu_selesai' => '12:00:00',
                'status' => 'aktif',
                'token' => 'ABC123',
            ]),
            JadwalUjian::create([
                'periode_ujian_id' => $periode->id,
                'nama_sesi' => 'Sesi Tanggal Lewat',
                'tanggal_ujian' => '2026-11-15',
                'kuota' => 10,
                'waktu_mulai' => '07:00:00',
                'waktu_selesai' => '12:00:00',
                'status' => 'aktif',
                'token' => 'XYZ789',
            ]),
            JadwalUjian::create([
                'periode_ujian_id' => $periode->id,
                'nama_sesi' => 'Sesi Waktu Habis',
                'tanggal_ujian' => '2026-11-16',
                'kuota' => 10,
                'waktu_mulai' => '07:00:00',
                'waktu_selesai' => '09:00:00',
                'status' => 'aktif',
                'token' => 'END123',
            ]),
        ];

        foreach ($schedules as $index => $schedule) {
            PendaftarUjian::create([
                'periode_ujian_id' => $periode->id,
                'mahasiswa_id' => $user->id,
                'nim' => '21120121120013',
                'nama_lengkap' => $user->name,
                'kontak_wa' => '+6281234500013',
                'semester_aktif' => 9,
                'target_wisuda' => '2027',
                'status_pendaftaran' => 'approved',
                'jadwal_ujian_id' => $schedule->id,
            ]);
        }

        $this->withoutMiddleware();
        $this->actingAs($user);

        $url = route('komprehensif.mahasiswa.engine.check-token');

        $this->postJson($url, ['token' => 'ABC123'])->assertOk()->assertJson(['valid' => true]);
        $this->postJson($url, ['token' => 'WRONG1'])->assertOk()->assertJson(['valid' => false]);
        $this->postJson($url, ['token' => 'XYZ789'])->assertOk()->assertJson(['valid' => false]);
        $this->postJson($url, ['token' => 'END123'])->assertOk()->assertJson(['valid' => false]);
    }

    public function test_simpan_jawaban_berulang_tidak_menggandakan_data(): void
    {
        $user = User::factory()->create();
        Auth::login($user);

        $session = KompreSession::create([
            'user_id' => $user->id,
            'title' => 'Ujian Komprehensif Idempotensi',
            'started_at' => now(),
            'status' => KompreSessionStatus::Ongoing,
        ]);

        $cpl = Cpl::create([
            'kode' => 'CPL-003',
            'deskripsi' => 'CPL Idempotensi',
        ]);

        $pertanyaan = Pertanyaan::create([
            'soal' => 'Soal Idempotensi',
            'bobot' => 1,
            'cpl_id' => $cpl->id,
            'mk_id' => 1,
            'kesulitan' => 'easy',
            'status' => Pertanyaan::STATUS_DISETUJUI,
        ]);

        $opsi = Jawaban::create([
            'soal_id' => $pertanyaan->id,
            'opsi' => 'A',
            'deskripsi' => 'Opsi Idempotensi',
            'is_benar' => true,
        ]);

        $jawaban = KompreJawaban::create([
            'kompre_session_id' => $session->id,
            'pertanyaan_id' => $pertanyaan->id,
            'jawaban_dipilih' => null,
            'urutan_soal' => 1,
            'urutan_opsi' => [$opsi->id],
            'kesulitan_now' => 'easy',
            'is_benar_now' => false,
            'is_ragu' => false,
        ]);

        $request = new SaveAnswerRequest();
        $request->merge([
            'jawaban_id' => $jawaban->id,
            'opsi_terpilih' => $opsi->id,
        ]);

        $first = app(CbtEngineController::class)->saveAnswer($request);
        $second = app(CbtEngineController::class)->saveAnswer($request);

        $this->assertSame(200, $first->getStatusCode());
        $this->assertSame(200, $second->getStatusCode());
        $this->assertSame(1, KompreJawaban::where('kompre_session_id', $session->id)->count());
        $this->assertSame($opsi->id, KompreJawaban::find($jawaban->id)->jawaban_dipilih);
    }

    public function test_masukan_jawaban_tidak_valid_ditolak(): void
    {
        $user = User::factory()->create();
        Auth::login($user);

        $session = KompreSession::create([
            'user_id' => $user->id,
            'title' => 'Ujian Komprehensif Safety',
            'started_at' => now(),
            'status' => KompreSessionStatus::Ongoing,
        ]);

        $cpl = Cpl::create([
            'kode' => 'CPL-001',
            'deskripsi' => 'CPL Safety',
        ]);

        $pertanyaanA = Pertanyaan::create([
            'soal' => 'Soal A',
            'bobot' => 1,
            'cpl_id' => $cpl->id,
            'mk_id' => 1,
            'kesulitan' => 'easy',
            'status' => Pertanyaan::STATUS_DISETUJUI,
        ]);

        $pertanyaanB = Pertanyaan::create([
            'soal' => 'Soal B',
            'bobot' => 1,
            'cpl_id' => $cpl->id,
            'mk_id' => 1,
            'kesulitan' => 'easy',
            'status' => Pertanyaan::STATUS_DISETUJUI,
        ]);

        $opsiA = Jawaban::create([
            'soal_id' => $pertanyaanA->id,
            'opsi' => 'A',
            'deskripsi' => 'Opsi A',
            'is_benar' => true,
        ]);

        $opsiB = Jawaban::create([
            'soal_id' => $pertanyaanB->id,
            'opsi' => 'A',
            'deskripsi' => 'Opsi B',
            'is_benar' => true,
        ]);

        $jawaban = KompreJawaban::create([
            'kompre_session_id' => $session->id,
            'pertanyaan_id' => $pertanyaanA->id,
            'jawaban_dipilih' => $opsiA->id,
            'urutan_soal' => 1,
            'urutan_opsi' => [$opsiA->id],
            'kesulitan_now' => 'easy',
            'is_benar_now' => true,
            'is_ragu' => false,
        ]);

        $validator = Validator::make([], (new SaveAnswerRequest)->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('jawaban_id', $validator->errors()->toArray());
        $this->assertArrayHasKey('opsi_terpilih', $validator->errors()->toArray());

        $request = new SaveAnswerRequest();
        $request->merge([
            'jawaban_id' => $jawaban->id,
            'opsi_terpilih' => $opsiB->id,
        ]);

        $response = app(CbtEngineController::class)->saveAnswer($request);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('Opsi jawaban tidak valid.', $response->getData(true)['message']);
        $this->assertSame($opsiA->id, KompreJawaban::find($jawaban->id)->jawaban_dipilih);
    }

    public function test_sesi_kedaluwarsa_dihentikan_dan_jawaban_ditolak(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-16 10:00:00'));

        $user = User::factory()->create();

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Waktu',
            'slug' => 'periode-waktu-'.uniqid(),
            'tanggal_mulai' => '2026-11-16',
            'tanggal_selesai' => '2026-11-16',
            'tanggal_mulai_ujian' => '2026-11-16',
            'tanggal_selesai_ujian' => '2026-11-16',
            'status' => 'aktif',
        ]);

        $jadwal = JadwalUjian::create([
            'periode_ujian_id' => $periode->id,
            'nama_sesi' => 'Sesi Waktu',
            'tanggal_ujian' => '2026-11-16',
            'kuota' => 10,
            'waktu_mulai' => '07:00:00',
            'waktu_selesai' => '09:00:00',
            'status' => 'aktif',
        ]);

        $sessionA = KompreSession::create([
            'user_id' => $user->id,
            'jadwal_id' => $jadwal->id,
            'title' => 'Ujian Komprehensif Waktu',
            'started_at' => '2026-11-16 08:00:00',
            'status' => KompreSessionStatus::Ongoing,
        ]);

        $sessionA->load('jadwal');

        $endTime = app(CbtSessionService::class)->getEndTime($sessionA);

        $this->assertTrue($endTime->equalTo(Carbon::parse('2026-11-16 09:00:00')));
        $this->assertTrue($endTime->lt(now()));

        (new AutoFinishExamJob($sessionA->id))->handle(app(CbtSessionService::class));

        $this->assertSame(KompreSessionStatus::Finished, $sessionA->refresh()->status);

        $sessionB = KompreSession::create([
            'user_id' => $user->id,
            'jadwal_id' => $jadwal->id,
            'title' => 'Ujian Komprehensif Waktu 2',
            'started_at' => '2026-11-16 08:00:00',
            'status' => KompreSessionStatus::Ongoing,
        ]);

        $cpl = Cpl::create([
            'kode' => 'CPL-002',
            'deskripsi' => 'CPL Waktu',
        ]);

        $pertanyaan = Pertanyaan::create([
            'soal' => 'Soal Waktu',
            'bobot' => 1,
            'cpl_id' => $cpl->id,
            'mk_id' => 1,
            'kesulitan' => 'easy',
            'status' => Pertanyaan::STATUS_DISETUJUI,
        ]);

        $opsi = Jawaban::create([
            'soal_id' => $pertanyaan->id,
            'opsi' => 'A',
            'deskripsi' => 'Opsi Waktu',
            'is_benar' => true,
        ]);

        $jawaban = KompreJawaban::create([
            'kompre_session_id' => $sessionB->id,
            'pertanyaan_id' => $pertanyaan->id,
            'jawaban_dipilih' => $opsi->id,
            'urutan_soal' => 1,
            'urutan_opsi' => [$opsi->id],
            'kesulitan_now' => 'easy',
            'is_benar_now' => true,
            'is_ragu' => false,
        ]);

        Auth::login($user);

        $request = new SaveAnswerRequest();
        $request->merge([
            'jawaban_id' => $jawaban->id,
            'opsi_terpilih' => $opsi->id,
        ]);

        $response = app(CbtEngineController::class)->saveAnswer($request);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertTrue((bool) $response->getData(true)['expired']);
        $this->assertSame(KompreSessionStatus::Finished, $sessionB->refresh()->status);
    }

    private function runMigration(string $relativePath): void
    {
        $migration = require base_path($relativePath);
        $migration->up();
    }
}
