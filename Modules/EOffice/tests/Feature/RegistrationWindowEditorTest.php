<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Services\ManajemenPraktikum\RegistrationWindowEditor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RegistrationWindowEditorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.window_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('window_test');
        Schema::create('eo_prak_praktikum', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->integer('koor_id');
            $t->string('status')->default('aktif');
            $t->string('nama')->default('Praktikum Uji');
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('eo_prak_periode_pendaftaran', function (Blueprint $t) {
            $t->id();
            $t->uuid('praktikum_id');
            $t->string('jenis');
            $t->boolean('is_aktif');
            foreach (['nama', 'judul', 'deskripsi', 'nama_berkas_tambahan', 'jenis_berkas_tambahan', 'keterangan_berkas_tambahan'] as $field) {
                $t->string($field)->nullable();
            }
            $t->dateTime('dibuka_pada')->nullable();
            $t->dateTime('ditutup_pada');
            $t->timestamps();
        });
        foreach (['eo_prak_pendaftaran_asprak', 'eo_prak_pendaftaran_koordinator'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->uuid('praktikum_id');
                $t->string('status')->default('pending');
            });
        }
        Schema::create('eo_prak_pengumuman_praktikum', function (Blueprint $t) {
            $t->id();
            $t->integer('periode_id');
            $t->uuid('praktikum_id')->nullable();
            $t->integer('user_id')->nullable();
            $t->string('judul')->nullable();
            $t->text('konten')->nullable();
            $t->string('tipe_sistem')->nullable();
            $t->boolean('is_published')->default(false);
            $t->softDeletes();
            $t->timestamps();
        });
        $user = new User;
        $user->id = 7;
        $this->actingAs($user);
        DB::table('eo_prak_praktikum')->insert(['id' => '0199f001-0000-7000-8000-000000000001', 'koor_id' => 7]);
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->softDeletes();
        });
        DB::table('users')->insert(['id' => 7]);
        Schema::create('eo_prak_praktikum_dosen', function (Blueprint $t) {
            $t->uuid('praktikum_id');
            $t->integer('dosen_id');
        });
    }

    private function window(bool $active = true): PeriodePendaftaran
    {
        return PeriodePendaftaran::create(['praktikum_id' => '0199f001-0000-7000-8000-000000000001', 'jenis' => 'asprak', 'is_aktif' => $active,
            'nama' => 'Seleksi', 'nama_berkas_tambahan' => 'Portfolio', 'dibuka_pada' => now()->subDay(), 'ditutup_pada' => now()->addDay()]);
    }

    public function test_saving_previously_extended_inactive_window_repairs_status(): void
    {
        $this->mock(\Modules\EOffice\Services\NotifikasiService::class, function ($mock) {
            $mock->shouldReceive('kirimKeSemuaUser')->once()->andReturn(1);
        });
        $window = $this->window(false);
        app(RegistrationWindowEditor::class)->edit(Request::create('/', 'POST', ['nama' => 'Diperbarui', 'ditutup_pada' => now()->addDays(2)->toDateTimeString(), 'is_aktif' => true]), $window->id, 'asprak');
        $this->assertSame(1, PeriodePendaftaran::count());
        $this->assertSame('Diperbarui', $window->fresh()->nama);
        $this->assertTrue($window->fresh()->isSedangBuka());
        $this->assertSame(1, \Modules\EOffice\Models\Pengumuman::where('periode_id', $window->id)->where('tipe_sistem', 'buka')->count());
    }

    public function test_applicants_lock_requirements_and_prevent_deletion(): void
    {
        $window = $this->window();
        DB::table('eo_prak_pendaftaran_asprak')->insert(['praktikum_id' => $window->praktikum_id]);
        foreach (['edit', 'delete'] as $action) {
            try {
                $service = app(RegistrationWindowEditor::class);
                if ($action === 'edit') {
                    $service->edit(Request::create('/', 'POST', ['nama_berkas_tambahan' => 'New', 'ditutup_pada' => now()->addDays(2)->toDateTimeString()]), $window->id, 'asprak');
                } else {
                    $service->delete($window->id, 'asprak');
                }
                $this->fail('Protected operation accepted');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
        $this->assertSame('Portfolio', $window->fresh()->nama_berkas_tambahan);
        $this->assertSame(1, DB::table('eo_prak_pendaftaran_asprak')->count());
    }

    public function test_deadline_can_extend_but_not_shorten_with_applicants(): void
    {
        $window = $this->window();
        DB::table('eo_prak_pendaftaran_asprak')->insert(['praktikum_id' => $window->praktikum_id]);
        app(RegistrationWindowEditor::class)->edit(Request::create('/', 'POST', ['ditutup_pada' => now()->addDays(2)->toDateTimeString()]), $window->id, 'asprak');
        $this->assertTrue($window->fresh()->ditutup_pada->gt(now()->addDay()));
        $this->expectException(ValidationException::class);
        app(RegistrationWindowEditor::class)->edit(Request::create('/', 'POST', ['ditutup_pada' => now()->addHour()->toDateTimeString()]), $window->id, 'asprak');
    }

    public function test_expired_windows_reopen_and_announce_once_for_both_roles(): void
    {
        $this->mock(\Modules\EOffice\Services\NotifikasiService::class, function ($mock) {
            $mock->shouldReceive('kirimKeSemuaUser')->twice()->andReturn(1);
        });
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => '0199f001-0000-7000-8000-000000000001', 'dosen_id' => 7]);
        foreach (['asprak', 'koor'] as $type) {
            $window = $this->window();
            $window->update(['jenis' => $type, 'is_aktif' => false, 'ditutup_pada' => now()->subHour()]);
            DB::table('eo_prak_pengumuman_praktikum')->insert(['periode_id' => $window->id, 'tipe_sistem' => 'tutup']);
            $request = Request::create('/', 'POST', ['ditutup_pada' => now()->addDays(2)->toDateTimeString()]);
            $service = app(RegistrationWindowEditor::class);
            $service->edit($request, $window->id, $type);
            $this->assertTrue($window->fresh()->isSedangBuka());
            $this->assertSame(1, \Modules\EOffice\Models\Pengumuman::where('periode_id', $window->id)->where('tipe_sistem', 'buka')->count());
            $this->assertSame(0, \Modules\EOffice\Models\Pengumuman::where('periode_id', $window->id)->where('tipe_sistem', 'tutup')->count());
            $service->edit($request, $window->id, $type);
            $this->assertSame(1, \Modules\EOffice\Models\Pengumuman::where('periode_id', $window->id)->count());
        }
    }

    public function test_empty_window_can_be_deleted(): void
    {
        $window = $this->window();
        app(RegistrationWindowEditor::class)->delete($window->id, 'asprak');
        $this->assertSame(0, PeriodePendaftaran::count());
    }

    public function test_other_coordinator_cannot_edit_window(): void
    {
        $window = $this->window();
        DB::table('eo_prak_praktikum')->update(['koor_id' => 8]);
        $this->expectException(HttpException::class);
        app(RegistrationWindowEditor::class)->edit(Request::create('/', 'POST', ['ditutup_pada' => now()->addDays(2)->toDateTimeString()]), $window->id, 'asprak');
    }

    public function test_lecturer_edit_and_applicant_guard_use_coordinator_registrations(): void
    {
        $window = $this->window();
        $window->update(['jenis' => 'koor']);
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => $window->praktikum_id, 'dosen_id' => 7]);
        DB::table('eo_prak_pendaftaran_koordinator')->insert(['praktikum_id' => $window->praktikum_id]);
        $service = app(RegistrationWindowEditor::class);
        $service->edit(Request::create('/', 'POST', ['deskripsi' => 'Petunjuk terkini', 'ditutup_pada' => now()->addDays(2)->toDateTimeString()]), $window->id, 'koor');
        $this->assertSame('Petunjuk terkini', $window->fresh()->deskripsi);
        $this->expectException(ValidationException::class);
        $service->delete($window->id, 'koor');
    }

    public function test_modified_blade_templates_compile_without_php_syntax_errors(): void
    {
        foreach (['dosen/pendaftaran-koor', 'koordinator/pendaftaran-asprak', 'dosen/periode-pendaftaran', 'koordinator/periode-pendaftaran'] as $template) {
            $source = file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/'.$template.'.blade.php'));
            $compiled = app('blade.compiler')->compileString($source);
            $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE));
        }
    }
}
