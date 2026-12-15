<?php

namespace Modules\EOffice\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\StorePraktikumRequest;
use Modules\EOffice\Http\Requests\ManajemenPraktikum\Admin\UpdatePraktikumRequest;
use Tests\TestCase;

class PracticumNameUniquenessTest extends TestCase
{
    private string $period;
    private string $existing;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.name_test'=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'']]);
        DB::setDefaultConnection('name_test');
        Schema::create('users',fn(Blueprint $t)=>$t->id());DB::table('users')->insert(['id'=>1]);
        Schema::create('eo_prak_matkul_praktikum',fn(Blueprint $t)=>$t->id());DB::table('eo_prak_matkul_praktikum')->insert(['id'=>1]);
        Schema::create('eo_prak_schedule_periods',function(Blueprint $t) {
            $t->uuid('id')->primary();$t->string('tahun_ajaran');$t->string('semester');$t->date('ends_on');
        });
        Schema::create('eo_prak_praktikum',function(Blueprint $t) {
            $t->uuid('id')->primary();$t->integer('matkul_id');$t->string('nama');
            $t->string('tahun_ajaran');$t->string('semester');$t->softDeletes();
        });
        $this->period=(string)Str::uuid();$this->existing=(string)Str::uuid();
        DB::table('eo_prak_schedule_periods')->insert(['id'=>$this->period,'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','ends_on'=>today()->addYear()->toDateString()]);
        DB::table('eo_prak_praktikum')->insert(['id'=>$this->existing,'matkul_id'=>1,'nama'=>'Praktikum   Pemrograman Dasar','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil']);
    }

    private function validateName(string $name,bool $update=false,array $extra=[]): array
    {
        $class=$update?UpdatePraktikumRequest::class:StorePraktikumRequest::class;
        $path=$update?'/praktikum/'.$this->existing:'/praktikum';
        $request=$class::create($path,$update?'PUT':'POST',array_replace([
            'nama'=>$name,'matkul_id'=>1,'execution_period_id'=>$this->period,
            'tahun_ajaran'=>'2026/2027','semester'=>'Ganjil','dosen_ids'=>[1],'status'=>'aktif',
        ],$extra));
        $request->setContainer(app());$request->setRedirector(app('redirect'));
        $route=new Route($update?'PUT':'POST',$update?'praktikum/{praktikum}':'praktikum',fn()=>null);
        $route->bind($request);$request->setRouteResolver(fn()=>$route);
        $request->validateResolved();
        return $request->validated();
    }

    public function test_repair_class_is_allowed_for_same_course_and_semester(): void
    {
        $data=$this->validateName('  [PERBAIKAN]   Praktikum Pemrograman Dasar  ');
        $this->assertSame('[PERBAIKAN] Praktikum Pemrograman Dasar',$data['nama']);
    }

    public function test_case_and_whitespace_differences_do_not_create_a_new_name(): void
    {
        $this->expectException(ValidationException::class);
        $this->validateName(" praktikum\t PEMROGRAMAN   DASAR ");
    }

    public function test_unchanged_name_is_allowed_when_editing_itself(): void
    {
        $this->assertSame('Praktikum Pemrograman Dasar',$this->validateName('Praktikum Pemrograman Dasar',true)['nama']);
    }

    public function test_edit_cannot_duplicate_another_practicum(): void
    {
        DB::table('eo_prak_praktikum')->insert(['id'=>(string)Str::uuid(),'matkul_id'=>1,'nama'=>'[PERBAIKAN] Praktikum Pemrograman Dasar','tahun_ajaran'=>'2026/2027','semester'=>'Ganjil']);
        $this->expectException(ValidationException::class);
        $this->validateName('[perbaikan] praktikum pemrograman dasar',true);
    }

    public function test_same_name_is_allowed_in_another_semester(): void
    {
        DB::table('eo_prak_schedule_periods')->where('id',$this->period)->update(['semester'=>'Genap']);
        $this->assertSame('Genap',$this->validateName('Praktikum Pemrograman Dasar')['semester']);
    }

    public function test_soft_deleted_practicum_does_not_reserve_its_name(): void
    {
        DB::table('eo_prak_praktikum')->where('id',$this->existing)->update(['deleted_at'=>now()]);
        $this->assertSame('Praktikum Pemrograman Dasar',$this->validateName('Praktikum Pemrograman Dasar')['nama']);
    }
}
