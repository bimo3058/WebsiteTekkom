<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\EoAuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\SupabaseStorage;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PendaftaranKoorController;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\RegistrationReviewController;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen\PendaftaranKoorController as DosenController;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\KoorPraktikumService;
use Modules\EOffice\Services\NotifikasiService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AdminRegistrationReviewTest extends TestCase
{
    private const PRAKTIKUM = '0198dc18-8888-7000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.registration_test' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array', 'session.driver' => 'array']);
        DB::setDefaultConnection('registration_test');
        foreach ([
            'users' => ['name', 'email', 'external_id', 'deleted_at', 'suspended_at'],
            'students' => ['user_id', 'student_number'],
            'roles' => ['name', 'module', 'guard_name'],
            'permissions' => ['name', 'guard_name'],
            'model_has_roles' => ['model_id', 'model_type', 'role_id'],
            'model_has_permissions' => ['model_id', 'model_type', 'permission_id'],
            'role_has_permissions' => ['role_id', 'permission_id'],
            'eo_prak_asprak_praktikum' => ['user_id', 'praktikum_id', 'role', 'deleted_at'],
            'eo_prak_praktikum_dosen' => ['praktikum_id', 'dosen_id'],
            'eo_notifikasi' => ['user_id', 'judul', 'pesan', 'peminjaman_id', 'is_read'],
            'eo_prak_pendaftaran_koordinator' => ['user_id', 'praktikum_id', 'ipk', 'motivasi', 'status', 'status_dosen', 'catatan_dosen', 'alasan_penolakan', 'transkrip_path', 'berkas_cerc_path', 'direview_oleh', 'direview_pada'],
            'eo_prak_pendaftaran_asprak' => ['user_id', 'praktikum_id', 'ipk', 'motivasi', 'jadwal', 'status', 'status_koor', 'catatan_koor', 'alasan_penolakan', 'transkrip_path', 'berkas_cerc_path', 'cv_path', 'direview_oleh', 'direview_pada'],
            'eo_prak_pendaftaran_praktikan' => ['user_id', 'praktikum_id', 'periode_id', 'irs_path', 'status', 'alasan_penolakan', 'catatan_koor', 'direview_oleh', 'direview_pada'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $column) {
                    $t->string($column)->nullable();
                }
                $t->timestamps();
            });
        }
        Schema::create('eo_prak_praktikum', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('nama');
            $t->unsignedBigInteger('koor_id')->nullable();
            $t->unsignedBigInteger('matkul_id')->nullable();
            $t->string('status')->default('aktif');
            $t->boolean('is_active')->default(true);
            $t->softDeletes();
            $t->timestamps();
        });
        foreach (['audit_logs', 'eo_audit_logs'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('action');
                $t->string('subject_type')->nullable();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->string('description');
                if ($table === 'audit_logs') {
                    $t->string('module');
                } else {
                    $t->json('old_data')->nullable();
                    $t->json('new_data')->nullable();
                    $t->timestamp('cerc_deleted_at')->nullable();
                }
                $t->timestamp('created_at')->nullable();
            });
        }
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Admin Uji', 'email' => 'admin@example.test'],
            ['id' => 2, 'name' => 'Mahasiswa Uji', 'email' => 'mahasiswa@example.test'],
            ['id' => 3, 'name' => 'Dosen Uji', 'email' => 'dosen@example.test'],
        ]);
        foreach (['admin_eoffice', 'koor_prak', 'asprak', 'mahasiswa', 'dosen', 'superadmin', 'admin_praktikum', 'koordinator_cerc'] as $i => $role) {
            DB::table('roles')->insert(['id' => $i + 1, 'name' => $role, 'module' => 'eoffice', 'guard_name' => 'web']);
        }
        DB::table('model_has_roles')->insert(['model_id' => 2, 'model_type' => User::class, 'role_id' => 4]);
        DB::table('students')->insert(['user_id' => 2, 'student_number' => '21120123410136']);
        DB::table('eo_prak_praktikum')->insert(['id' => self::PRAKTIKUM, 'nama' => 'Sistem Digital']);
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => self::PRAKTIKUM, 'dosen_id' => 3]);
        DB::table('eo_prak_pendaftaran_koordinator')->insert([
            'id' => 1, 'user_id' => 2, 'praktikum_id' => self::PRAKTIKUM,
            'status' => 'pending', 'status_dosen' => 'menunggu',
            'transkrip_path' => 'koor-transkrip/2/transkrip.pdf', 'created_at' => now(),
        ]);
        view()->share('errors', new ViewErrorBag);
        Schema::create('eo_prak_periode_pendaftaran', function (Blueprint $t) {
            $t->id(); $t->uuid('praktikum_id'); $t->string('jenis'); $t->string('nama')->nullable();
            $t->dateTime('dibuka_pada')->nullable(); $t->dateTime('ditutup_pada')->nullable(); $t->boolean('is_aktif')->default(true);
            $t->unsignedBigInteger('dibuka_oleh')->nullable(); $t->string('nama_berkas_tambahan')->nullable(); $t->timestamps();
        });
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        DB::purge('registration_test');
        parent::tearDown();
    }

    private function requestAs(string $role = 'admin_praktikum', array $input = []): Request
    {
        $user = User::findOrFail($role === 'dosen' ? 3 : ($role === 'mahasiswa' ? 2 : 1));
        $user->setRelation('roles', Role::where('name', $role)->get());
        $this->actingAs($user);
        $request = Request::create('/eoffice/manajemen-praktikum/admin/pendaftaran/koor/1', 'POST', $input);
        $request->setUserResolver(fn () => $user);
        $route = app('router')->getRoutes()->getByName('eoffice.manprak.'.($role === 'koordinator_cerc' ? 'cerc' : 'admin').'.pendaftaran.show');
        $request->setRouteResolver(fn () => $route);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);

        return $request;
    }

    public function test_candidate_ipk_uses_existing_alpine_select_in_both_roles(): void
    {
        foreach (['dosen/pendaftaran-koor', 'koordinator/pendaftaran-asprak'] as $view) {
            $source = file_get_contents(module_path('EOffice', 'resources/views/manajemen-praktikum/'.$view.'.blade.php'));
            $this->assertStringContainsString('ui.select name="sort"', $source);
            $this->assertStringContainsString('IPK Tertinggi', $source);
            $this->assertStringContainsString('IPK Terendah', $source);
            $this->assertStringNotContainsString('name="ipk_min"', $source);
        }
    }

    public function test_lecturer_candidate_ipk_filter_and_sort_use_student_nim_relation(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['ipk' => 3.5]);
        DB::table('eo_prak_pendaftaran_koordinator')->insert([
            'id' => 2, 'user_id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'ipk' => 2.5,
            'status' => 'pending', 'status_dosen' => 'menunggu', 'created_at' => now(),
        ]);
        $controller = new DosenController(new NotifikasiService);
        $data = $controller->index($this->requestAs('dosen', ['per_page' => 10, 'sort' => 'ipk_tertinggi']))->getData();
        $this->assertSame('21120123410136', $data['pendaftaran']->first()->user->student->student_number);
        $data = $controller->index($this->requestAs('dosen', ['per_page' => 10, 'sort' => 'ipk_tertinggi']))->getData();
        $this->assertSame([1, 2], $data['pendaftaran']->pluck('id')->all());
        $data = $controller->index($this->requestAs('dosen', ['per_page' => 10, 'sort' => 'ipk_terendah']))->getData();
        $this->assertSame([2, 1], $data['pendaftaran']->pluck('id')->all());
    }

    private function registrationWindow(string $type = 'koor', bool $open = false): \Modules\EOffice\Models\PeriodePendaftaran
    {
        return \Modules\EOffice\Models\PeriodePendaftaran::create([
            'praktikum_id' => self::PRAKTIKUM, 'jenis' => $type,
            'dibuka_pada' => now()->subDays(2), 'ditutup_pada' => $open ? now()->addDay() : now()->subMinute(),
            'is_aktif' => true, 'dibuka_oleh' => 3,
        ]);
    }

    public function test_registration_result_waits_for_final_decision_and_has_clock(): void
    {
        $window = $this->registrationWindow();
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status_dosen' => 'disetujui']);
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
        $this->assertFalse($service->ready($window));
        $this->assertSame('tutup', $service->announcements(2)->first()->tipe_sistem);
        $this->requestAs('mahasiswa');
        $html = view('eoffice::components.manajemen-praktikum.ui.registration-result', ['window' => $window, 'registration' => PendaftaranKoordinator::find(1)])->render();
        $this->assertStringContainsString('Tunggu informasi selanjutnya', $html);
        $this->assertStringContainsString('<svg', $html);
    }

    public function test_registration_results_are_private_and_contain_only_final_accepted_students(): void
    {
        $window = $this->registrationWindow('asprak');
        DB::table('eo_prak_pendaftaran_asprak')->insert([
            ['id' => 1, 'praktikum_id' => self::PRAKTIKUM, 'user_id' => 2, 'status' => 'approved'],
            ['id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'user_id' => 3, 'status' => 'rejected'],
        ]);
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
        $this->assertTrue($service->ready($window));
        $this->assertSame([2], $service->accepted($window, 2)->pluck('id')->all());
        $this->assertCount(0, $service->accepted($window, 1));
        $this->assertSame('tutup', $service->announcements(1)->first()->tipe_sistem);
        $this->assertCount(1, $service->announcements(2));
        $this->assertStringContainsString('hasil=asprak', $service->announcements(2)->first()->url);
        $this->requestAs('mahasiswa');
        $html = view('eoffice::components.manajemen-praktikum.ui.registration-result', ['window' => $window, 'registration' => \Modules\EOffice\Models\PendaftaranAsprak::find(1)])->render();
        $this->assertStringContainsString('Mahasiswa Uji', $html);
        $this->assertStringNotContainsString('Dosen Uji', $html);
        DB::table('eo_prak_praktikum')->where('id', self::PRAKTIKUM)->update(['status' => 'nonaktif', 'is_active' => false]);
        $this->assertCount(0, $service->announcements(2));
    }

    public function test_lecturer_early_selection_closes_coordinator_window_without_publishing_final_result(): void
    {
        $window = $this->registrationWindow('koor', true);
        (new DosenController(new NotifikasiService))->approve($this->requestAs('dosen'), 1);
        $this->assertFalse($window->fresh()->is_aktif);
        $this->assertTrue($window->fresh()->ditutup_pada->lte(now()));
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
        $this->assertFalse($service->isOpen($window->fresh()));
        $this->assertFalse($service->ready($window->fresh()));
    }

    public function test_cerc_early_selection_closes_window_and_exposes_accepted_coordinator(): void
    {
        $window = $this->registrationWindow('koor', true);
        $request = $this->requestAs('koordinator_cerc');
        app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('koor', 1, true, $request->user());
        $this->assertFalse($window->fresh()->is_aktif);
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
        $this->assertTrue($service->ready($window->fresh()));
        $this->assertSame([2], $service->accepted($window->fresh(), 2)->pluck('id')->all());
    }

    public function test_closed_registration_card_keeps_disabled_action_and_result_deep_link(): void
    {
        $window = $this->registrationWindow();
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status' => 'approved']);
        $this->requestAs('mahasiswa', ['hasil' => 'koor', 'praktikum_id' => self::PRAKTIKUM]);
        $html = view('eoffice::components.manajemen-praktikum.ui.registration-card-action', ['window' => $window, 'registration' => PendaftaranKoordinator::find(1)])->render();
        $this->assertStringContainsString('disabled', $html);
        $this->assertStringContainsString('Pendaftaran ditutup', $html);
        $this->assertStringContainsString('Lihat Pengumuman', $html);
        $this->assertStringContainsString('x-init="open=true"', $html);
        $this->assertStringContainsString('background:#0B266E', $html);
    }

    public function test_student_registration_retains_closed_cards_until_practicum_is_inactive(): void
    {
        $window = $this->registrationWindow();
        $request = $this->requestAs('mahasiswa');
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Mahasiswa\DaftarAsprakController($this->mock(SupabaseStorage::class));
        $data = $controller->index($request)->getData();
        $this->assertSame([self::PRAKTIKUM], $data['praktikumDenganPeriode']->modelKeys());
        $this->assertSame($window->id, $data['periodeAktif'][self::PRAKTIKUM]['koor']->id);
        DB::table('eo_prak_praktikum')->where('id', self::PRAKTIKUM)->update(['status' => 'nonaktif', 'is_active' => false]);
        $this->assertCount(0, $controller->index($request)->getData()['praktikumDenganPeriode']);
    }

    public function test_legacy_approved_candidate_closes_window_badges_and_announces_closure_without_database_write(): void
    {
        $window = $this->registrationWindow('koor', true);
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status_dosen' => 'disetujui']);
        $this->assertTrue($window->is_aktif);
        $this->assertFalse($window->isSedangBuka());
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationResults::class);
        $this->assertSame('tutup', $service->announcements(2)->first()->tipe_sistem);
        $this->assertStringContainsString('Ditutup', $service->announcements(2)->first()->judul);
    }

    public function test_cerc_can_reject_both_registration_types_without_reason_or_prior_review(): void
    {
        DB::table('eo_prak_pendaftaran_asprak')->insert([
            'id' => 1, 'praktikum_id' => self::PRAKTIKUM, 'user_id' => 2, 'status' => 'pending', 'status_koor' => 'menunggu',
        ]);
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Cerc\RegistrationDecisionController;
        foreach (['koor' => PendaftaranKoordinator::class, 'asprak' => \Modules\EOffice\Models\PendaftaranAsprak::class] as $type => $model) {
            $controller->reject($this->requestAs('koordinator_cerc'), 1, $type, app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class));
            $this->assertSame('rejected', $model::find(1)->status);
            $this->assertNull($model::find(1)->alasan_penolakan);
        }
    }

    public function test_cerc_can_approve_assistant_without_coordinator_review(): void
    {
        DB::table('eo_prak_pendaftaran_asprak')->insert([
            'id' => 1, 'praktikum_id' => self::PRAKTIKUM, 'user_id' => 2, 'status' => 'pending', 'status_koor' => 'menunggu',
        ]);
        $request = $this->requestAs('koordinator_cerc');
        app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('asprak', 1, true, $request->user());
        $row = DB::table('eo_prak_pendaftaran_asprak')->first();
        $this->assertSame('approved', $row->status);
        $this->assertSame('menunggu', $row->status_koor);
        $this->assertSame(1, DB::table('eo_prak_asprak_praktikum')->where('user_id', 2)->count());
    }

    public function test_student_registration_rejects_non_pdf_cerc_documents_in_both_forms(): void
    {
        $storage = $this->mock(SupabaseStorage::class);
        $storage->shouldNotReceive('upload');
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Mahasiswa\DaftarAsprakController($storage);
        foreach (['store', 'daftarKoor'] as $method) {
            foreach (['bukti.csv', 'bukti.jpg', 'bukti.pdf'] as $filename) {
                $request = $this->requestAs('mahasiswa', ['praktikum_id' => self::PRAKTIKUM, 'ipk' => 3.5]);
                $request->files->set('transkrip', \Illuminate\Http\UploadedFile::fake()->createWithContent('transkrip.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF"));
                $request->files->set('berkas_cerc', \Illuminate\Http\UploadedFile::fake()->createWithContent($filename, 'bukan dokumen PDF')->mimeType('text/plain'));
                $this->invalid(fn () => $controller->$method($request), 'berkas_cerc');
            }
        }
    }

    public function test_cerc_registration_decisions_appear_once_in_admin_activity_history(): void
    {
        $request = $this->requestAs('koordinator_cerc');
        app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('koor', 1, false, $request->user());
        $history = \Modules\EOffice\Models\CercCoordinatorHistory::activities()->get();
        $this->assertCount(1, $history);
        $this->assertSame('REJECT', $history->first()->action);
        $this->assertSame('Sistem Digital', $history->first()->new_data['context']);
        $this->assertSame(['Mahasiswa Uji — Ditolak'], $history->first()->new_data['summary']);
        EoAuditLog::create([
            'user_id' => 1, 'action' => 'APPROVE', 'subject_type' => 'PendaftaranAsprak', 'subject_id' => 99,
            'description' => 'Keputusan akhir pendaftaran oleh Koordinator CERC.', 'new_data' => ['user_id' => 2, 'status' => 'approved'],
        ]);
        $this->assertCount(2, \Modules\EOffice\Models\CercCoordinatorHistory::activities()->get());
    }

    public function test_candidate_search_ignores_case_for_lecturer_and_coordinator(): void
    {
        DB::table('eo_prak_praktikum')->where('id', self::PRAKTIKUM)->update(['koor_id' => 1]);
        DB::table('eo_prak_pendaftaran_asprak')->insert(['id' => 1, 'praktikum_id' => self::PRAKTIKUM, 'user_id' => 2, 'status' => 'pending']);
        foreach (['MAHASISWA', 'mahasiswa', 'mAhAsIsWa'] as $term) {
            $dosen = (new DosenController(new NotifikasiService))->index($this->requestAs('dosen', ['search' => $term, 'per_page' => 10]));
            $this->assertSame([1], $dosen->getData()['pendaftaran']->pluck('id')->all());
            $koor = (new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Koordinator\PendaftaranAsprakController(new NotifikasiService))->index($this->requestAs('koor_prak', ['search' => $term, 'per_page' => 10]));
            $this->assertSame([1], $koor->getData()['pendaftaran']->pluck('id')->all());
        }
        $connection = DB::connection();
        $original = $connection->getQueryGrammar();
        try {
            $connection->setQueryGrammar(new \Illuminate\Database\Query\Grammars\PostgresGrammar($connection));
            $this->assertStringContainsString('ilike', User::whereLike('name', '%MaHaSiSwA%')->toSql());
        } finally {
            $connection->setQueryGrammar($original);
        }
    }

    private function controller(?KoorPraktikumService $service = null): object
    {
        if ($service) app()->instance(KoorPraktikumService::class, $service);
        return new class {
            public function approve(Request $request, int $id) {
                app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('koor', $id, true, $request->user());
                return back();
            }
            public function reject(Request $request, int $id) {
                app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('koor', $id, false, $request->user(), $request->input('alasan_penolakan'));
                return back();
            }
        };
    }

    private function invalid(callable $callback, string $field): void
    {
        try {
            $callback();
            $this->fail('Expected validation failure.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    private function httpError(callable $callback, int $status): void
    {
        try {
            $callback();
            $this->fail('Expected HTTP error.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_cerc_can_decide_before_lecturer_review_without_fabricating_review(): void
    {
        $this->controller()->approve($this->requestAs('koordinator_cerc'), 1);
        $row = PendaftaranKoordinator::findOrFail(1);
        $this->assertSame('approved', $row->status);
        $this->assertSame('menunggu', $row->status_dosen);
        $this->assertNull($row->direview_oleh);
        $this->assertSame(2, DB::table('eo_prak_asprak_praktikum')->count());
        $this->invalid(fn () => $this->controller()->approve($this->requestAs('koordinator_cerc'), 1), 'approval');
    }

    public function test_cerc_final_decision_preserves_original_lecturer_review(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update([
            'status_dosen' => 'disetujui', 'catatan_dosen' => 'Catatan asli dosen',
            'direview_oleh' => 3, 'direview_pada' => '2026-09-10 09:00:00',
        ]);
        $this->controller()->approve($this->requestAs('koordinator_cerc'), 1);
        $row = PendaftaranKoordinator::findOrFail(1);
        $this->assertSame('approved', $row->status);
        $this->assertSame('disetujui', $row->status_dosen);
        $this->assertSame('Catatan asli dosen', $row->catatan_dosen);
        $this->assertSame(3, (int) $row->direview_oleh);
        $this->assertSame('2026-09-10 09:00:00', $row->direview_pada->format('Y-m-d H:i:s'));
        $this->assertEqualsCanonicalizing(['mahasiswa', 'koor_prak', 'asprak'], User::find(2)->roles->pluck('name')->all());
        $audit = EoAuditLog::where('action', 'APPROVE')->firstOrFail();
        $this->assertSame('pending', $audit->old_data['status']);
        $this->assertSame('approved', $audit->new_data['status']);
        $this->assertSame(1, (int) $audit->user_id);
        $this->assertSame(1, DB::table('eo_notifikasi')->count());
    }

    public function test_superadmin_can_override_pending_lecturer_review(): void
    {
        $this->controller()->approve($this->requestAs('superadmin', ['override_dosen' => true, 'override_reason' => 'Kebutuhan praktikum telah diverifikasi.']), 1);
        $this->assertSame('approved', PendaftaranKoordinator::find(1)->status);
        $this->assertSame('menunggu', PendaftaranKoordinator::find(1)->status_dosen);
    }

    public function test_normal_final_approval_still_works_after_lecturer_accepts(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status_dosen' => 'disetujui']);
        $this->controller()->approve($this->requestAs('koordinator_cerc'), 1);
        $this->assertSame('approved', PendaftaranKoordinator::find(1)->status);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'APPROVE')->count());
    }

    public function test_override_does_not_replace_an_existing_coordinator(): void
    {
        DB::table('eo_prak_praktikum')->update(['koor_id' => 3]);
        $this->invalid(fn () => $this->controller()->approve($this->requestAs('koordinator_cerc', input: ['override_dosen' => 1, 'override_reason' => 'Data telah diperiksa kembali.']), 1), 'approval');
        $this->assertSame('pending', PendaftaranKoordinator::find(1)->status);
        $this->assertSame(3, (int) DB::table('eo_prak_praktikum')->value('koor_id'));
        $this->assertSame(0, DB::table('audit_logs')->count());
    }

    public function test_assignment_failure_rolls_back_approval_and_assignment(): void
    {
        $service = \Mockery::mock(KoorPraktikumService::class);
        $service->shouldReceive('assign')->once()->andReturnUsing(function ($praktikum) {
            $praktikum->update(['koor_id' => 2]);
            throw new \RuntimeException('Simulated assignment failure');
        });
        try {
            $this->controller($service)->approve($this->requestAs('koordinator_cerc', input: ['override_dosen' => 1, 'override_reason' => 'Data sudah diverifikasi.']), 1);
            $this->fail('Expected assignment failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated assignment failure', $e->getMessage());
        }
        $this->assertSame('pending', PendaftaranKoordinator::find(1)->status);
        $this->assertNull(DB::table('eo_prak_praktikum')->value('koor_id'));
        $this->assertSame(0, DB::table('eo_audit_logs')->count());
    }

    public function test_non_admin_cannot_override_or_access_registration_documents(): void
    {
        foreach (['dosen', 'mahasiswa', 'admin_eoffice'] as $role) {
            $request = $this->requestAs($role, ['override_dosen' => 1, 'override_reason' => 'Mencoba mengubah persetujuan.']);
            $this->httpError(fn () => $this->controller()->approve($request, 1), 403);
            $controller = new RegistrationReviewController;
            $this->httpError(fn () => $controller->index($request), 403);
            $this->httpError(fn () => $controller->show($request, 'koor', 1), 403);
            $this->httpError(fn () => $controller->document($request, 'koor', 1, 'transkrip_path', \Mockery::mock(SupabaseStorage::class)), 403);
        }
    }

    public function test_admin_cannot_make_final_registration_decisions_even_via_legacy_endpoint(): void
    {
        $request = $this->requestAs('admin_praktikum');
        $this->httpError(fn () => $this->controller()->approve($request, 1), 403);
        $legacy = new PendaftaranKoorController(new NotifikasiService, new KoorPraktikumService);
        $this->httpError(fn () => $legacy->approve($request, 1), 403);
        $this->httpError(fn () => $legacy->reject($request, 1), 403);
        $this->assertSame('pending', PendaftaranKoordinator::find(1)->status);
    }

    public function test_reviewer_rejected_candidate_remains_pending_business_decision(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status' => 'rejected', 'status_dosen' => 'ditolak']);
        $this->invalid(fn () => $this->controller()->approve($this->requestAs('koordinator_cerc'), 1), 'approval');
        $this->assertSame('rejected', PendaftaranKoordinator::find(1)->status);
    }

    public function test_documents_are_served_for_each_registration_type_through_fixed_fields(): void
    {
        DB::table('eo_prak_pendaftaran_asprak')->insert(['id' => 1, 'transkrip_path' => 'asprak/2/transkrip.pdf', 'berkas_cerc_path' => 'asprak/2/cerc.pdf', 'cv_path' => 'asprak/2/cv.pdf']);
        DB::table('eo_prak_pendaftaran_praktikan')->insert(['id' => 1, 'irs_path' => 'praktikan-irs/2/irs.pdf']);
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['berkas_cerc_path' => 'koor/2/cerc.pdf']);
        $cases = [
            ['koor', 'transkrip_path', 'koor-transkrip/2/transkrip.pdf'],
            ['koor', 'berkas_cerc_path', 'koor/2/cerc.pdf'],
            ['asprak', 'transkrip_path', 'asprak/2/transkrip.pdf'],
            ['asprak', 'berkas_cerc_path', 'asprak/2/cerc.pdf'],
            ['asprak', 'cv_path', 'asprak/2/cv.pdf'],
            ['praktikan', 'irs_path', 'praktikan-irs/2/irs.pdf'],
        ];
        foreach ($cases as [$type, $field, $path]) {
            $storage = \Mockery::mock(SupabaseStorage::class);
            $storage->shouldReceive('download')->once()->with($path, 'eoffice')->andReturn(['content' => "%PDF-1.4\n%%EOF", 'mime_type' => 'application/pdf']);
            $response = (new RegistrationReviewController)->document($this->requestAs(), $type, 1, $field, $storage);
            $this->assertSame(200, $response->getStatusCode());
            $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
            $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }
    }

    public function test_missing_and_unsafe_document_paths_are_rejected_without_storage_access(): void
    {
        $storage = \Mockery::mock(SupabaseStorage::class);
        $storage->shouldNotReceive('download');
        $controller = new RegistrationReviewController;
        $request = $this->requestAs();
        $this->httpError(fn () => $controller->document($request, 'unknown', 1, 'transkrip_path', $storage), 404);
        $this->httpError(fn () => $controller->document($request, 'koor', 1, 'irs_path', $storage), 404);
        foreach ([null, '', '../secret', 'folder/../secret', '/etc/passwd', 'C:\\secret.pdf', 'https://example.test/file.pdf'] as $path) {
            DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['transkrip_path' => $path]);
            $this->httpError(fn () => $controller->document($request, 'koor', 1, 'transkrip_path', $storage), 404);
        }
    }

    public function test_non_previewable_content_downloads_instead_of_executing(): void
    {
        $storage = \Mockery::mock(SupabaseStorage::class);
        $storage->shouldReceive('download')->once()->andReturn(['content' => '<html><script>alert(1)</script></html>', 'mime_type' => 'text/html']);
        $response = (new RegistrationReviewController)->document($this->requestAs(), 'koor', 1, 'transkrip_path', $storage);
        $this->assertSame('application/octet-stream', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function test_lecturer_cannot_change_or_delete_an_admin_approved_registration(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status' => 'approved']);
        $request = $this->requestAs('dosen');
        $controller = new DosenController(new NotifikasiService);
        $controller->approve($request, 1);
        $controller->reject($request, 1);
        $controller->destroy(1);
        $this->assertSame('approved', PendaftaranKoordinator::findOrFail(1)->status);
        $this->assertSame('menunggu', PendaftaranKoordinator::find(1)->status_dosen);
        $this->assertSame(0, DB::table('eo_notifikasi')->count());
    }

    public function test_lecturer_bulk_rejection_skips_registration_approved_by_admin(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->insert([
            'id' => 2, 'user_id' => 1, 'praktikum_id' => self::PRAKTIKUM,
            'status' => 'approved', 'status_dosen' => 'menunggu',
        ]);
        (new DosenController(new NotifikasiService))->approve($this->requestAs('dosen'), 1);
        $this->assertSame('approved', PendaftaranKoordinator::find(2)->status);
        $this->assertSame('menunggu', PendaftaranKoordinator::find(2)->status_dosen);
        $this->assertSame('menunggu', PendaftaranKoordinator::find(1)->status_dosen);
    }

    public function test_detail_hides_admin_decision_before_review_and_keeps_audit_reason_escaped(): void
    {
        $controller = new RegistrationReviewController;
        $request = $this->requestAs();
        $html = $controller->show($request, 'koor', 1)->render();
        $this->assertStringNotContainsString('Keputusan admin', $html);
        $this->assertStringNotContainsString('name="override_reason"', $html);
        $this->assertStringNotContainsString('Motivasi', $html);
        $this->assertStringNotContainsString('Catatan reviewer', $html);
        $this->assertStringNotContainsString('Riwayat alasan penolakan', $html);
        $this->assertStringNotContainsString('aria-label="Jenis pendaftaran"', $html);
        $this->assertStringContainsString('/dokumen/transkrip_path', $html);
        $this->assertStringContainsString('Tidak diunggah', $html);
        $this->controller()->approve($this->requestAs('koordinator_cerc'), 1);
        $html = $controller->show($this->requestAs(), 'koor', 1)->render();
        $this->assertStringNotContainsString('name="override_reason"', $html);
    }

    public function test_praktikan_list_filters_registrations_and_renders_irs_links(): void
    {
        foreach (['pending', 'approved', 'rejected'] as $i => $status) {
            DB::table('eo_prak_pendaftaran_praktikan')->insert(['id' => $i + 1, 'user_id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'status' => $status, 'irs_path' => 'irs/file.pdf']);
        }
        $controller = new RegistrationReviewController;
        $view = $controller->index($this->requestAs('admin_praktikum', input: ['status' => 'pending', 'search' => 'Mahasiswa']));
        $this->assertSame(1, $view->getData()['pendaftaran']->total());
        $this->assertStringContainsString('Lihat IRS', $view->render());
        $html = $controller->show($this->requestAs(), 'praktikan', 1)->render();
        $this->assertStringContainsString('Cetak IRS', $html);
        $this->assertStringNotContainsString('Override &amp; Setujui', $html);
    }

    public function test_document_and_detail_routes_require_admin_role(): void
    {
        foreach (['pendaftaran.show', 'pendaftaran.document', 'pendaftaran-praktikan.index'] as $name) {
            $route = app('router')->getRoutes()->getByName('eoffice.manprak.admin.'.$name);
            $this->assertNotNull($route);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:superadmin|admin_praktikum', $route->gatherMiddleware());
        }
    }

    public function test_audit_failure_rolls_back_status_roles_and_notification(): void
    {
        Schema::drop('audit_logs');
        try {
            $this->controller()->approve($this->requestAs('koordinator_cerc', input: ['override_dosen' => 1, 'override_reason' => 'Data telah diverifikasi ulang.']), 1);
            $this->fail('Expected audit failure.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('audit_logs', $e->getMessage());
        }
        $this->assertSame('pending', PendaftaranKoordinator::find(1)->status);
        $this->assertNull(DB::table('eo_prak_praktikum')->value('koor_id'));
        $this->assertSame(0, DB::table('eo_prak_asprak_praktikum')->count());
        $this->assertSame(['mahasiswa'], User::find(2)->roles->pluck('name')->all());
        $this->assertSame(0, DB::table('eo_notifikasi')->count());
    }

    public function test_asprak_detail_hides_legacy_fields_and_shows_admin_decision_after_coordinator_review(): void
    {
        DB::table('eo_prak_pendaftaran_asprak')->insert([
            'id' => 1, 'user_id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'status' => 'pending',
            'status_koor' => 'disetujui', 'cv_path' => 'asprak/2/cv.pdf', 'jadwal' => json_encode(['Senin 08:00']),
        ]);
        $html = (new RegistrationReviewController)->show($this->requestAs('koordinator_cerc'), 'asprak', 1)->render();
        $this->assertStringNotContainsString('/dokumen/cv_path', $html);
        $this->assertStringNotContainsString('Senin 08:00', $html);
        $this->assertStringNotContainsString('Motivasi', $html);
        $this->assertStringContainsString('Catatan reviewer', $html);
        $this->assertStringContainsString('Setujui pendaftaran', $html);
        $this->assertStringNotContainsString('name="override_dosen"', $html);
    }

    public function test_unavailable_storage_document_returns_not_found(): void
    {
        $storage = \Mockery::mock(SupabaseStorage::class);
        $storage->shouldReceive('download')->once()->andReturnNull();
        $this->httpError(fn () => (new RegistrationReviewController)->document($this->requestAs(), 'koor', 1, 'transkrip_path', $storage), 404);
    }

    public function test_coordinator_assignment_restores_revoked_memberships_without_duplicates(): void
    {
        foreach (['koor', 'asprak'] as $role) {
            DB::table('eo_prak_asprak_praktikum')->insert([
                'user_id' => 2,
                'praktikum_id' => self::PRAKTIKUM,
                'role' => $role,
                'deleted_at' => now(),
            ]);
        }

        (new KoorPraktikumService)->assign(
            Praktikum::findOrFail(self::PRAKTIKUM),
            User::findOrFail(2),
        );

        $this->assertSame(2, DB::table('eo_prak_asprak_praktikum')->count());
        $this->assertSame(0, DB::table('eo_prak_asprak_praktikum')->whereNotNull('deleted_at')->count());
        $this->assertSame(2, (int) DB::table('eo_prak_praktikum')->value('koor_id'));
    }

    public function test_cerc_asprak_approval_before_review_restores_membership_and_preserves_review_fields(): void
    {
        DB::table('eo_prak_pendaftaran_asprak')->insert(['id' => 7, 'user_id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'status' => 'pending', 'status_koor' => 'menunggu']);
        DB::table('eo_prak_asprak_praktikum')->insert(['user_id' => 2, 'praktikum_id' => self::PRAKTIKUM, 'role' => 'asprak', 'deleted_at' => now()]);
        $service = app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class);
        $actor = $this->requestAs('koordinator_cerc')->user();
        $service->decide('asprak', 7, true, $actor);
        $row = \Modules\EOffice\Models\PendaftaranAsprak::findOrFail(7);
        $this->assertSame('approved', $row->status);
        $this->assertSame('menunggu', $row->status_koor);
        $this->assertNull($row->direview_oleh);
        $this->assertSame(1, DB::table('eo_prak_asprak_praktikum')->whereNull('deleted_at')->count());
        $this->invalid(fn () => $service->decide('asprak', 7, true, $actor), 'approval');
        $this->assertSame(1, DB::table('eo_prak_asprak_praktikum')->count());
    }

    public function test_cerc_rejection_does_not_assign_roles_or_replace_reviewer_history(): void
    {
        DB::table('eo_prak_pendaftaran_koordinator')->where('id', 1)->update(['status_dosen' => 'disetujui', 'catatan_dosen' => 'Rekomendasi dosen', 'direview_oleh' => 3]);
        app(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class)->decide('koor', 1, false, $this->requestAs('koordinator_cerc')->user(), 'Dokumen tidak sesuai');
        $row = PendaftaranKoordinator::findOrFail(1);
        $this->assertSame('rejected', $row->status);
        $this->assertSame('disetujui', $row->status_dosen);
        $this->assertSame('Rekomendasi dosen', $row->catatan_dosen);
        $this->assertSame(0, DB::table('eo_prak_asprak_praktikum')->count());
        $this->assertSame(1, EoAuditLog::where('action', 'REJECT')->count());
    }

    public function test_cerc_decision_routes_dispatch_defaults_in_the_correct_order(): void
    {
        $service = \Mockery::mock(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class);
        app()->instance(\Modules\EOffice\Services\ManajemenPraktikum\RegistrationDecisionService::class, $service);
        foreach (['koor', 'asprak'] as $type) {
            $request = $this->requestAs('koordinator_cerc');
            $route = clone app('router')->getRoutes()->getByName('eoffice.manprak.cerc.pendaftaran-'.$type.'.approve');
            $route->bind(Request::create(route($route->getName(), 1), 'POST'));
            $request->setRouteResolver(fn () => $route);
            $service->shouldReceive('decide')->once()->with($type, 1, true, $request->user());
            $response = app(\Illuminate\Routing\ControllerDispatcher::class)->dispatch($route, $route->getController(), 'approve');
            $this->assertSame(302, $response->getStatusCode());
        }
    }


    public function test_cerc_can_read_all_existing_registration_windows_including_closed_and_archived_practicums(): void
    {
        $archive = '0198dc18-8888-7000-8000-000000000002';
        DB::table('eo_prak_praktikum')->insert(['id' => $archive, 'nama' => 'Praktikum Arsip', 'is_active' => false, 'status' => 'nonaktif']);
        foreach ([self::PRAKTIKUM, $archive] as $index => $id) {
            DB::table('eo_prak_periode_pendaftaran')->insert([
                'praktikum_id' => $id, 'jenis' => 'koor', 'dibuka_pada' => now()->subDays(2),
                'ditutup_pada' => $index ? now()->subDay() : now()->addDay(), 'is_aktif' => !$index, 'dibuka_oleh' => 3,
            ]);
        }
        $view = (new PendaftaranKoorController(new NotifikasiService, new KoorPraktikumService))->index($this->requestAs('koordinator_cerc'));
        $windows = $view->getData()['registrationWindows'];
        $this->assertSame(2, $windows->total());
        $html = view('eoffice::manajemen-praktikum.admin.partials.registration-windows', ['registrationWindows' => $windows])->render();
        foreach (['Masa Pendaftaran', 'Praktikum Arsip', 'Tidak dibuka', 'Dosen Uji'] as $text) $this->assertStringContainsString($text, $html);
    }

}
