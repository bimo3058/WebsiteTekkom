<?php

namespace Tests\Feature;

use App\Models\Student;
use App\Models\User;
use Modules\BankSoal\Enums\KompreSessionStatus;
use Modules\BankSoal\Enums\PendaftaranStatus;
use Modules\BankSoal\Models\Komprehensif\KompreSession;
use Modules\BankSoal\Models\Komprehensif\PendaftarUjian;
use Modules\BankSoal\Models\Komprehensif\PeriodeUjian;
use Modules\BankSoal\Support\SemesterCalculator;
use Tests\TestCase;

class KompreManualPendaftarTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->runMigration('database/migrations/2026_02_15_111353_create_users_table.php');
        $this->runMigration('database/migrations/2026_02_18_104631_add_auth_columns_to_users_table.php');
        $this->runMigration('database/migrations/2026_02_20_085615_add_password_to_users_table.php');
        $this->runMigration('database/migrations/2026_02_15_114337_create_students_tables.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092214_create_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_100030_add_tanggal_ujian_to_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_05_13_161224_add_kuota_and_target_options_to_bs_periode_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092217_create_bs_jadwal_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_03_27_092220_create_bs_pendaftar_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_04_26_120000_add_ditambahkan_oleh_to_bs_pendaftar_ujians_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_02_24_032833_create_bs_kompre_session_table.php');
        $this->runMigration('Modules/BankSoal/database/migrations/2026_11_10_000001_add_result_columns_to_bs_kompre_session_table.php');
    }

    public function test_admin_dapat_menambah_peserta_manual_dengan_data_kanonis_dan_langsung_approved(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create(['name' => 'Nama Akademik Mahasiswa']);
        $student = $this->createStudent($mahasiswa, '21120121129001', $this->eligibleCohortYear());
        $periode = $this->createPeriode();

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => 'Nama Hasil Manipulasi',
            'semester_aktif' => 12,
            'target_wisuda' => '2027',
            'catatan_admin' => 'Ditambahkan manual oleh admin.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $pendaftar = PendaftarUjian::where('periode_ujian_id', $periode->id)->firstOrFail();

        $this->assertSame($mahasiswa->id, $pendaftar->mahasiswa_id);
        $this->assertSame('Nama Akademik Mahasiswa', $pendaftar->nama_lengkap);
        $this->assertSame(
            SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7),
            $pendaftar->semester_aktif
        );
        $this->assertSame(PendaftaranStatus::Approved, $pendaftar->status_pendaftaran);
        $this->assertSame($admin->id, $pendaftar->ditambahkan_oleh);
        $this->assertSame('Ditambahkan manual oleh admin.', $pendaftar->catatan_admin);
    }

    public function test_tambah_peserta_manual_menyimpan_error_duplikat_di_bag_pendaftar(): void
    {
        $admin = User::factory()->create();
        $periode = $this->createPeriode();
        $existingUser = User::factory()->create();

        PendaftarUjian::create([
            'periode_ujian_id' => $periode->id,
            'mahasiswa_id' => $existingUser->id,
            'nim' => '21120121129002',
            'nama_lengkap' => $existingUser->name,
            'semester_aktif' => 9,
            'status_pendaftaran' => PendaftaranStatus::Pending->value,
        ]);

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => '21120121129002',
            'nama_lengkap' => 'Nama Lain',
            'semester_aktif' => 9,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(
            ['nim' => 'Mahasiswa dengan NIM ini sudah terdaftar pada periode ujian tersebut.'],
            null,
            'pendaftar'
        );

        $this->assertSame(1, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_tambah_peserta_manual_ditolak_jika_mahasiswa_sudah_lulus(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create();
        $student = $this->createStudent($mahasiswa, '21120121129003', $this->eligibleCohortYear());
        $periode = $this->createPeriode();

        KompreSession::create([
            'user_id' => $mahasiswa->id,
            'title' => 'Ujian Komprehensif Lulus',
            'status' => KompreSessionStatus::Finished,
            'lulus' => true,
            'score' => 80,
            'cpl_scores' => [],
        ]);

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => $mahasiswa->name,
            'semester_aktif' => 9,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(
            ['nim' => 'Mahasiswa ini sudah dinyatakan lulus ujian komprehensif.'],
            null,
            'pendaftar'
        );

        $this->assertSame(0, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_lookup_nim_mengembalikan_data_kanonis_dan_status_duplikat(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create(['name' => 'Nama Lookup']);
        $student = $this->createStudent($mahasiswa, '21120121129004', $this->eligibleCohortYear());
        $periode = $this->createPeriode();

        PendaftarUjian::create([
            'periode_ujian_id' => $periode->id,
            'mahasiswa_id' => $mahasiswa->id,
            'nim' => $student->student_number,
            'nama_lengkap' => $mahasiswa->name,
            'semester_aktif' => 9,
            'status_pendaftaran' => PendaftaranStatus::Pending->value,
        ]);

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->getJson(
            route('banksoal.pendaftaran.lookupNIM', [
                'nim' => $student->student_number,
                'periode_id' => $periode->id,
            ])
        );

        $response->assertOk()
            ->assertJson([
                'found' => true,
                'can_add' => false,
                'already_registered' => true,
                'has_passed' => false,
                'nama' => 'Nama Lookup',
                'nim' => '21120121129004',
            ]);

        $this->assertSame(
            SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7),
            $response->json('semester')
        );
    }

    public function test_lookup_nim_mahasiswa_baru_boleh_ditambahkan(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create(['name' => 'Nama Mahasiswa Baru']);
        $student = $this->createStudent($mahasiswa, '21120121129007', $this->eligibleCohortYear());
        $periode = $this->createPeriode();

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->getJson(
            route('banksoal.pendaftaran.lookupNIM', [
                'nim' => $student->student_number,
                'periode_id' => $periode->id,
            ])
        );

        $response->assertOk()
            ->assertJson([
                'found' => true,
                'can_add' => true,
                'already_registered' => false,
                'has_passed' => false,
                'nama' => 'Nama Mahasiswa Baru',
                'nim' => '21120121129007',
            ]);
    }

    public function test_lookup_nim_menandai_semester_kurang_dari_7_tidak_eligible(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create(['name' => 'Mahasiswa Semester Rendah']);
        $student = $this->createStudent($mahasiswa, '21120121129008', now()->year);
        $periode = $this->createPeriode();
        $semester = SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7);

        $this->assertLessThan(7, $semester);

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->getJson(
            route('banksoal.pendaftaran.lookupNIM', [
                'nim' => $student->student_number,
                'periode_id' => $periode->id,
            ])
        );

        $response->assertOk()
            ->assertJson([
                'found' => true,
                'can_add' => false,
                'already_registered' => false,
                'has_passed' => false,
                'semester_eligible' => false,
                'semester' => $semester,
                'nim' => '21120121129008',
            ])
            ->assertJsonPath(
                'message',
                "Mahasiswa belum memenuhi syarat minimal Semester 7 (semester saat ini: {$semester})."
            );
    }

    public function test_tambah_peserta_manual_ditolak_jika_semester_kanonis_kurang_dari_7(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create();
        $student = $this->createStudent($mahasiswa, '21120121129009', now()->year);
        $periode = $this->createPeriode();
        $semester = SemesterCalculator::fromCohortYear((int) $student->cohort_year, 7);

        $this->assertLessThan(7, $semester);

        $this->withoutMiddleware();

        // Nilai form sengaja 7 untuk membuktikan guard memakai semester kanonis.
        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => $mahasiswa->name,
            'semester_aktif' => 7,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(
            ['nim' => "Mahasiswa belum memenuhi syarat minimal Semester 7 (semester saat ini: {$semester})."],
            null,
            'pendaftar'
        );

        $this->assertSame(0, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_tambah_peserta_manual_validasi_semester_form_minimal_7(): void
    {
        $admin = User::factory()->create();
        $mahasiswa = User::factory()->create();
        $student = $this->createStudent($mahasiswa, '21120121129010', $this->eligibleCohortYear());
        $periode = $this->createPeriode();

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => $mahasiswa->name,
            'semester_aktif' => 6,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(
            ['semester_aktif' => 'Semester aktif minimal 7.'],
            null,
            'pendaftar'
        );

        $this->assertSame(0, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
    }

    public function test_tambah_peserta_manual_tetap_diizinkan_saat_periode_ditutup_dan_kuota_penuh(): void
    {
        $admin = User::factory()->create();
        $pesertaLama = User::factory()->create();
        $mahasiswa = User::factory()->create(['name' => 'Peserta Tambahan']);
        $student = $this->createStudent($mahasiswa, '21120121129005', $this->eligibleCohortYear());

        $periode = PeriodeUjian::create([
            'nama_periode' => 'Periode Ditutup',
            'slug' => 'periode-ditutup-'.uniqid(),
            'tanggal_mulai' => now()->subMonth()->toDateString(),
            'tanggal_selesai' => now()->subWeek()->toDateString(),
            'status' => 'selesai',
            'kuota_peserta' => 1,
        ]);

        PendaftarUjian::create([
            'periode_ujian_id' => $periode->id,
            'mahasiswa_id' => $pesertaLama->id,
            'nim' => '21120121129006',
            'nama_lengkap' => $pesertaLama->name,
            'semester_aktif' => 9,
            'status_pendaftaran' => PendaftaranStatus::Pending->value,
        ]);

        $this->withoutMiddleware();

        $response = $this->actingAs($admin)->post(route('banksoal.pendaftaran.store'), [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => 'Nama Input',
            'semester_aktif' => 9,
        ]);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();

        $this->assertSame(2, PendaftarUjian::where('periode_ujian_id', $periode->id)->count());
        $this->assertDatabaseHas('bs_pendaftar_ujians', [
            'periode_ujian_id' => $periode->id,
            'nim' => $student->student_number,
            'nama_lengkap' => 'Peserta Tambahan',
            'status_pendaftaran' => PendaftaranStatus::Approved->value,
        ]);
    }

    private function createStudent(User $user, string $nim, int $cohortYear): Student
    {
        return Student::create([
            'user_id' => $user->id,
            'student_number' => $nim,
            'cohort_year' => $cohortYear,
        ]);
    }

    /**
     * Cohort yang selalu menghasilkan semester >= 7 (8-9 pada tahun berjalan).
     */
    private function eligibleCohortYear(): int
    {
        return now()->year - 4;
    }

    private function createPeriode(): PeriodeUjian
    {
        return PeriodeUjian::create([
            'nama_periode' => 'Periode Test Manual',
            'slug' => 'periode-test-manual-'.uniqid(),
            'tanggal_mulai' => now()->subDay()->toDateString(),
            'tanggal_selesai' => now()->addMonth()->toDateString(),
            'status' => 'aktif',
        ]);
    }

    private function runMigration(string $relativePath): void
    {
        $migration = require base_path($relativePath);
        $migration->up();
    }
}
