<?php

namespace Modules\EOffice\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\PracticumScheduleController;
use Modules\EOffice\Models\PracticumSchedulePeriod;
use Modules\EOffice\Tests\Unit\PracticumSchedulingTest;

require_once __DIR__.'/../Unit/PracticumSchedulingTest.php';

class ExecutionPeriodSettingsTest extends PracticumSchedulingTest
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Schema::create('audit_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->id(); $table->integer('user_id')->nullable(); $table->string('module');
            $table->string('action'); $table->string('subject_type')->nullable();
            $table->string('subject_id')->nullable(); $table->text('description'); $table->timestamp('created_at')->nullable();
        });
        \Illuminate\Support\Facades\Schema::table('eo_audit_logs', function (\Illuminate\Database\Schema\Blueprint $table) {
            $table->string('subject_type')->nullable(); $table->string('subject_id')->nullable();
        });
    }
    private function payload(array $overrides = []): array
    {
        return array_replace(['tahun_ajaran'=>'2026/2027','semester'=>'Genap',
            'starts_on'=>null,'ends_on'=>'2027-01-01','version'=>0], $overrides);
    }

    public function test_blank_start_defaults_to_today(): void
    {
        app(PracticumScheduleController::class)->savePeriod(Request::create('/', 'POST', $this->payload()));
        $period=PracticumSchedulePeriod::where('semester','Genap')->firstOrFail();
        $this->assertSame(today()->toDateString(), $period->starts_on->toDateString());
    }

    public function test_invalid_year_and_past_dates_are_rejected(): void
    {
        foreach ([['tahun_ajaran'=>'abcd/2027'], ['starts_on'=>'2026-11-08'],
            ['ends_on'=>'2026-11-08'], ['ends_on'=>'2026-11-09']] as $invalid) {
            try {
                app(PracticumScheduleController::class)->savePeriod(Request::create('/', 'POST', $this->payload($invalid)));
                $this->fail('Invalid period accepted');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_unchanged_historical_dates_can_be_saved_without_rewriting_history(): void
    {
        $period=PracticumSchedulePeriod::where('semester','Ganjil')->firstOrFail();
        $period->update(['starts_on'=>'2026-10-01']);
        app(PracticumScheduleController::class)->savePeriod(Request::create('/', 'POST', $this->payload([
            'semester'=>'Ganjil','starts_on'=>'2026-10-01','ends_on'=>'2027-01-31',
        ])), $period->id);
        $this->assertSame('2026-10-01', $period->fresh()->starts_on->toDateString());
    }

    public function test_changed_templates_compile(): void
    {
        foreach (['scheduling/period-form','admin/dashboard','admin/praktikum','admin/praktikum-detail','admin/pendaftaran-koor','dosen/dashboard','mahasiswa/praktikum'] as $template) {
            $compiled=app('blade.compiler')->compileString(file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/'.$template.'.blade.php')));
            try {
                $this->assertNotEmpty(token_get_all($compiled,TOKEN_PARSE));
            } catch (\ParseError $error) {
                $this->fail($template.': '.$error->getMessage());
            }
        }
    }

    public function test_practicum_identity_is_derived_from_selected_period(): void
    {
        $period=PracticumSchedulePeriod::firstOrFail();
        $request=\Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\StorePraktikumRequest::create('/', 'POST', [
            'execution_period_id'=>$period->id,'tahun_ajaran'=>'2099/2100','semester'=>'Genap',
        ]);
        $prepare=new \ReflectionMethod($request,'prepareForValidation');
        $prepare->invoke($request);
        $this->assertSame($period->tahun_ajaran,$request->input('tahun_ajaran'));
        $this->assertSame($period->semester,$request->input('semester'));
        $this->assertContains('required',$request->rules()['execution_period_id']);
        $this->assertSame('aktif',$request->input('status'));
    }

    public function test_period_form_renders_optional_start_and_numeric_year_mask(): void
    {
        $html=view('eoffice::manajemen-praktikum.scheduling.period-form',['period'=>null])->render();
        $this->assertStringContainsString('placeholder="YYYY/YYYY"',$html);
        $this->assertStringContainsString('inputmode="numeric"',$html);
        $this->assertStringContainsString('Kosongkan untuk langsung dimulai hari ini.',$html);
        $this->assertStringContainsString('disable:[date=&gt;',htmlspecialchars($html,ENT_QUOTES));
    }

    public function test_period_maximum_is_185_days(): void
    {
        $start=today();
        $request=Request::create('/', 'POST', $this->payload(['ends_on'=>$start->copy()->addDays(185)->toDateString()]));
        app(PracticumScheduleController::class)->savePeriod($request);
        $this->assertSame(185,(int)PracticumSchedulePeriod::where('semester','Genap')->firstOrFail()->starts_on
            ->diffInDays(PracticumSchedulePeriod::where('semester','Genap')->firstOrFail()->ends_on));
        $this->expectException(ValidationException::class);
        app(PracticumScheduleController::class)->savePeriod(Request::create('/', 'POST', $this->payload([
            'ends_on'=>$start->copy()->addDays(186)->toDateString(),
        ])));
    }

    public function test_delete_all_is_scoped_and_requires_confirmation(): void
    {
        $admin=\App\Models\User::firstOrFail();
        $admin->assignRole('admin_praktikum');
        $this->actingAs($admin);
        $practicum=\Modules\EOffice\Models\Praktikum::firstOrFail();
        $other=$practicum->replicate();$other->id=(string)\Illuminate\Support\Str::uuid();$other->save();
        \Modules\EOffice\Models\DaftarPraktikan::create(['praktikum_id'=>$other->id,'user_id'=>$admin->id]);
        $controller=app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\DaftarPraktikanController::class);
        $count=$practicum->daftarPraktikan()->count();
        foreach ([['expected_count'=>$count],['confirmed'=>'1','expected_count'=>$count+1]] as $invalid) {
            try {
                $controller->destroyAll(Request::create('/','DELETE',$invalid),$practicum->id);
                $this->fail('Unconfirmed or stale deletion accepted');
            } catch (ValidationException $e) {
                $this->assertSame($count,$practicum->daftarPraktikan()->count());
            }
        }
        $users=\App\Models\User::count();
        $controller->destroyAll(Request::create('/','DELETE',['confirmed'=>'1','expected_count'=>$count]),$practicum->id);
        $this->assertSame(0,$practicum->daftarPraktikan()->count());
        $this->assertSame(1,$other->daftarPraktikan()->count());
        $this->assertSame($users,\App\Models\User::count());
    }

    public function test_delete_all_rejects_non_admin(): void
    {
        $this->actingAs(\App\Models\User::firstOrFail());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\DaftarPraktikanController::class)->destroyAll(
            Request::create('/','DELETE',['confirmed'=>'1','expected_count'=>4]),
            \Modules\EOffice\Models\Praktikum::firstOrFail()->id);
    }

    public function test_bulk_delete_foreign_key_failure_rolls_back_all_changes(): void
    {
        \Illuminate\Support\Facades\Schema::enableForeignKeyConstraints();
        $admin=\App\Models\User::firstOrFail();$admin->assignRole('admin_praktikum');$this->actingAs($admin);
        $practicum=\Modules\EOffice\Models\Praktikum::firstOrFail();
        $ids=$practicum->daftarPraktikan()->orderBy('id')->pluck('id');
        \Illuminate\Support\Facades\Schema::create('protected_academic_records',function(\Illuminate\Database\Schema\Blueprint $table) {
            $table->id();$table->uuid('participant_id');
            $table->foreign('participant_id')->references('id')->on('eo_prak_daftar_praktikan')->restrictOnDelete();
        });
        \Illuminate\Support\Facades\DB::table('protected_academic_records')->insert(['participant_id'=>$ids->last()]);
        try {
            app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\DaftarPraktikanController::class)->destroyAll(
                Request::create('/','DELETE',['confirmed'=>'1','expected_count'=>$ids->count()]),$practicum->id);
            $this->fail('Protected academic data deleted');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('praktikan',$exception->errors());
            $this->assertSame($ids->count(),$practicum->daftarPraktikan()->count());
        }
    }

    public function test_detail_rejects_invalid_pagination_before_querying(): void
    {
        $this->expectException(ValidationException::class);
        app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PraktikumDetailController::class)->show(
            Request::create('/','GET',['per_page'=>['invalid']]),PracticumSchedulePeriod::firstOrFail()->id);
    }

    private function unusedPracticum(): \Modules\EOffice\Models\Praktikum
    {
        $practicum=\Modules\EOffice\Models\Praktikum::firstOrFail()->replicate();
        $practicum->id=(string)\Illuminate\Support\Str::uuid();
        $practicum->koor_id=null;$practicum->draft_pembagian=null;$practicum->save();
        return $practicum;
    }

    public function test_unused_practicum_can_be_soft_deleted(): void
    {
        $practicum=$this->unusedPracticum();
        $request=Request::create('/','DELETE',[],[],[],['HTTP_ACCEPT'=>'application/json']);
        $response=app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PraktikumController::class)->destroy($request,$practicum->id);
        $this->assertSame(200,$response->getStatusCode());
        $this->assertTrue(\Modules\EOffice\Models\Praktikum::withTrashed()->findOrFail($practicum->id)->trashed());
    }

    public function test_used_practicum_cannot_be_deleted_regardless_of_status(): void
    {
        $practicum=\Modules\EOffice\Models\Praktikum::firstOrFail();
        $count=$practicum->daftarPraktikan()->count();
        foreach ([true,false] as $active) {
            $practicum->update(['is_active'=>$active]);
            $response=app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PraktikumController::class)->destroy(
                Request::create('/','DELETE',[],[],[],['HTTP_ACCEPT'=>'application/json']),$practicum->id);
            $this->assertSame(409,$response->getStatusCode());
            $this->assertNotNull($practicum->fresh());
            $this->assertSame($count,$practicum->daftarPraktikan()->count());
        }
        $this->expectException(ValidationException::class);
        $practicum->delete(); // Direct model deletion must not bypass the rule.
    }

    public function test_usage_survives_removal_of_all_participants(): void
    {
        $admin=\App\Models\User::firstOrFail();$admin->assignRole('admin_praktikum');$this->actingAs($admin);
        $practicum=$this->unusedPracticum();
        $participant=\Modules\EOffice\Models\DaftarPraktikan::create(['praktikum_id'=>$practicum->id,'user_id'=>$admin->id]);
        app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\DaftarPraktikanController::class)->destroy($participant->id);
        $this->assertSame(0,$practicum->daftarPraktikan()->count());
        $this->assertTrue(app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumDeletionPolicy::class)->hasUsage($practicum->fresh()));
        $this->expectException(ValidationException::class);
        $practicum->fresh()->delete();
    }

    public function test_deleted_staff_assignment_still_blocks_practicum_deletion(): void
    {
        $practicum=$this->unusedPracticum();
        \Illuminate\Support\Facades\DB::table('eo_prak_asprak_praktikum')->insert([
            'praktikum_id'=>$practicum->id,'user_id'=>\App\Models\User::firstOrFail()->id,
            'role'=>'asprak','deleted_at'=>now(),
        ]);
        $this->expectException(ValidationException::class);
        $practicum->delete();
    }

    public function test_practicum_in_booking_draft_cannot_be_deleted(): void
    {
        $practicum=$this->unusedPracticum();
        \Illuminate\Support\Facades\DB::table('eo_prak_booking_requests')->insert([
            'id'=>(string)\Illuminate\Support\Str::uuid(),'code'=>'DELETE-GUARD-TEST',
            'period_id'=>PracticumSchedulePeriod::firstOrFail()->id,
            'requested_by'=>\App\Models\User::firstOrFail()->id,
            'plan'=>json_encode(['plans'=>[['praktikum_id'=>$practicum->id]]]),
        ]);
        $this->assertTrue(app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumDeletionPolicy::class)->hasUsage($practicum));
        $this->expectException(ValidationException::class);
        $practicum->delete();
    }

    public function test_grade_usage_respects_settings_and_results_schema(): void
    {
        \Illuminate\Support\Facades\Schema::create('eo_prak_grade_settings',function(\Illuminate\Database\Schema\Blueprint $table) {
            $table->unsignedInteger('id')->primary();$table->uuid('active_policy_id');
        });
        \Illuminate\Support\Facades\Schema::create('eo_prak_grade_batches',function(\Illuminate\Database\Schema\Blueprint $table) {
            $table->uuid('id')->primary();$table->uuid('praktikum_id');
        });
        \Illuminate\Support\Facades\Schema::create('eo_prak_final_results',function(\Illuminate\Database\Schema\Blueprint $table) {
            $table->uuid('id')->primary();$table->uuid('batch_id');$table->uuid('praktikan_id');
        });
        \Illuminate\Support\Facades\DB::table('eo_prak_grade_settings')->insert(['id'=>1,'active_policy_id'=>(string)\Illuminate\Support\Str::uuid()]);
        $empty=$this->unusedPracticum();$graded=$this->unusedPracticum();
        $batch=(string)\Illuminate\Support\Str::uuid();
        \Illuminate\Support\Facades\DB::table('eo_prak_grade_batches')->insert(['id'=>$batch,'praktikum_id'=>$graded->id]);
        \Illuminate\Support\Facades\DB::table('eo_prak_final_results')->insert([
            'id'=>(string)\Illuminate\Support\Str::uuid(),'batch_id'=>$batch,'praktikan_id'=>(string)\Illuminate\Support\Str::uuid(),
        ]);
        $policy=app(\Modules\EOffice\Services\ManajemenPraktikum\PracticumDeletionPolicy::class);
        $this->assertFalse($policy->hasUsage($empty));
        $this->assertTrue($policy->hasUsage($graded));
        $this->assertSame([(string)$graded->id],$policy->usedIds(collect([$empty,$graded])));
    }
}
