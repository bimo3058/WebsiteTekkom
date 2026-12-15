<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\EOffice\Services\ManajemenPraktikum\PracticumListQuery;
use Tests\TestCase;

class PracticumListRevisionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['database.connections.list_revision_test' => ['driver' => 'sqlite', 'database' => ':memory:'], 'cache.default' => 'array']);
        DB::setDefaultConnection('list_revision_test');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('eo_prak_praktikum', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('nama'); $t->integer('koor_id'); $t->integer('matkul_id')->nullable();
            $t->boolean('is_active')->default(true); $t->string('status')->default('aktif'); $t->string('tahun_ajaran')->default('2026/2027');
            $t->string('semester')->default('Ganjil'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('eo_prak_praktikum_dosen', function (Blueprint $t) { $t->uuid('praktikum_id'); $t->integer('dosen_id'); });
        Schema::create('eo_prak_asprak_praktikum', function (Blueprint $t) { $t->id(); $t->uuid('praktikum_id'); $t->integer('user_id'); $t->string('role'); $t->softDeletes(); $t->timestamps(); });
        Schema::create('eo_prak_daftar_praktikan', function (Blueprint $t) { $t->uuid('id')->primary(); $t->uuid('praktikum_id'); $t->integer('user_id'); $t->timestamps(); });
        Schema::create('eo_prak_modul_praktikum', function (Blueprint $t) { $t->id(); $t->uuid('praktikum_id'); $t->string('nama'); $t->integer('urutan'); $t->timestamps(); });
        Schema::create('eo_prak_matkul_praktikum', function (Blueprint $t) { $t->id(); $t->string('nama'); });
        DB::table('users')->insert(['id' => 1, 'name' => 'Synthetic', 'email' => 'synthetic@example.test']);
        $this->actingAs(User::findOrFail(1));
        foreach (range(1, 14) as $i) {
            $id = sprintf('0199f101-0000-7000-8000-%012d', $i);
            DB::table('eo_prak_praktikum')->insert(['id' => $id, 'nama' => 'Jaringan '.str_pad($i, 2, '0', STR_PAD_LEFT), 'koor_id' => $i <= 12 ? 1 : 99, 'is_active' => $i % 2 === 0, 'created_at' => '2026-11-01 08:00:00']);
            DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => $id, 'dosen_id' => $i <= 12 ? 1 : 99]);
            DB::table('eo_prak_asprak_praktikum')->insert(['praktikum_id' => $id, 'user_id' => $i <= 12 ? 1 : 99, 'role' => 'asprak']);
            DB::table('eo_prak_daftar_praktikan')->insert(['id' => $id, 'praktikum_id' => $id, 'user_id' => $i <= 12 ? 1 : 99]);
        }
    }

    public function test_all_four_controllers_paginate_only_their_authorized_scope_and_preserve_query(): void
    {
        foreach (['Koordinator', 'Asprak', 'Mahasiswa', 'Dosen'] as $role) {
            $class = 'Modules\\EOffice\\Http\\Controllers\\ManajemenPraktikum\\'.$role.'\\PraktikumController';
            $request = Request::create('/praktikum', 'GET', ['search' => 'Jaringan', 'per_page' => 6, 'page' => 2]);
            app()->instance('request', $request);
            \Illuminate\Pagination\Paginator::currentPageResolver(fn () => 2);
            $view = (new $class)->index($request)->getData();
            $rows = $view[$role === 'Mahasiswa' ? 'daftarPraktikan' : 'praktikums'];
            $this->assertSame(12, $rows->total(), $role);
            $this->assertCount(6, $rows);
            $this->assertStringContainsString('search=Jaringan', $rows->url(3));
            $this->assertStringContainsString('per_page=6', $rows->url(3));
        }
    }

    public function test_lecturer_and_student_filter_active_status_before_pagination(): void
    {
        foreach (['Mahasiswa', 'Dosen'] as $role) {
            $class = 'Modules\\EOffice\\Http\\Controllers\\ManajemenPraktikum\\'.$role.'\\PraktikumController';
            $request = Request::create('/praktikum', 'GET', ['status' => 'nonaktif', 'search' => 'Jaringan', 'per_page' => 6]);
            app()->instance('request', $request);
            $view = (new $class)->index($request)->getData();
            $rows = $view[$role === 'Mahasiswa' ? 'daftarPraktikan' : 'praktikums'];
            $this->assertSame(6, $rows->total());
            $this->assertStringContainsString('status=nonaktif', $rows->url(2));
        }
    }

    public function test_search_does_not_escape_ownership_or_return_other_users_practicums(): void
    {
        $query = \Modules\EOffice\Models\Praktikum::where('koor_id', 1);
        $request = Request::create('/praktikum', 'GET', ['search' => 'Jaringan 14']);
        $this->assertSame(0, PracticumListQuery::apply($query, $request)->count());
    }

    public function test_lecturer_members_merge_coordinator_and_assistant_before_pagination_without_losing_modules(): void
    {
        $id = '0199f101-0000-7000-8000-000000000001';
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->integer('user_id'); $t->string('student_number')->nullable(); });
        Schema::create('eo_prak_modul_asprak', function (Blueprint $t) { $t->id(); $t->integer('modul_id'); $t->integer('asprak_id'); });
        Schema::table('eo_prak_daftar_praktikan', function (Blueprint $t) { $t->string('shift')->nullable(); $t->string('kelompok')->nullable(); });
        $assistantId = DB::table('eo_prak_asprak_praktikum')->where('praktikum_id', $id)->value('id');
        $coordinatorId = DB::table('eo_prak_asprak_praktikum')->insertGetId(['praktikum_id'=>$id,'user_id'=>1,'role'=>'koor']);
        DB::table('users')->insert(['id'=>2,'name'=>'Second member','email'=>'second@example.test']);
        DB::table('eo_prak_asprak_praktikum')->insert(['praktikum_id'=>$id,'user_id'=>2,'role'=>'asprak']);
        foreach ([$coordinatorId, $assistantId] as $index=>$assignment) {
            $module = DB::table('eo_prak_modul_praktikum')->insertGetId(['praktikum_id'=>$id,'nama'=>'Module '.$index,'urutan'=>$index+1]);
            DB::table('eo_prak_modul_asprak')->insert(['asprak_id'=>$assignment,'modul_id'=>$module]);
        }
        $request = Request::create('/', 'GET', ['praktikum_id'=>$id,'per_page_asisten'=>1]);
        app()->instance('request', $request);
        \Illuminate\Pagination\Paginator::currentPageResolver(fn () => 1);
        $rows = app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen\AsprakController::class)->index($request)->getData()['aspraks'];
        $this->assertSame(2, $rows->total());
        $this->assertCount(1, $rows);
        $this->assertSame('koor', $rows->first()->role);
        $this->assertSame(1, $rows->first()->user_id);
        $this->assertCount(2, $rows->first()->merged_modul_asprak);
        $this->assertSame(3, DB::table('eo_prak_asprak_praktikum')->where('praktikum_id', $id)->count());
        foreach ([10 => 10, 20 => 20, 30 => 30, 5 => 10] as $requested => $expected) {
            $request = Request::create('/', 'GET', ['praktikum_id'=>$id,'per_page_praktikan'=>$requested]);
            app()->instance('request', $request);
            $data = app(\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Dosen\AsprakController::class)->index($request)->getData();
            $this->assertSame($expected, $data['praktikans']->perPage());
            $this->assertSame(10, $data['aspraks']->perPage());
        }
    }

    public function test_unbounded_page_size_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        PracticumListQuery::apply(\Modules\EOffice\Models\Praktikum::query(), Request::create('/', 'GET', ['per_page' => 100000]));
    }

    public function test_card_page_sizes_and_toolbar_contracts(): void
    {
        $this->assertSame(6, PracticumListQuery::perPage(Request::create('/')));
        foreach ([6, 12, 18] as $size) {
            $request = Request::create('/', 'GET', ['per_page' => $size]);
            PracticumListQuery::apply(\Modules\EOffice\Models\Praktikum::query(), $request);
            $this->assertSame($size, PracticumListQuery::perPage($request));
        }
        foreach (['koordinator', 'asprak', 'mahasiswa', 'dosen'] as $role) {
            $source = file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/'.$role.'/praktikum.blade.php'));
            $this->assertStringContainsString(':options="[6, 12, 18]"', $source);
            $this->assertTrue(strpos($source, 'class="mp-card"') < strpos($source, 'ui.practicum-list-filters'));
            $flag = in_array($role, ['koordinator', 'asprak']) ? 'false' : 'true';
            $this->assertStringContainsString(':status-filter="'.$flag.'"', $source);
            $this->assertNotEmpty(token_get_all(app('blade.compiler')->compileString($source), TOKEN_PARSE));
        }
        $toolbar = file_get_contents(base_path('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/practicum-list-filters.blade.php'));
        $this->assertStringNotContainsString('label="Status"', $toolbar);
        $this->assertStringContainsString('border-bottom:', $toolbar);
    }
}
