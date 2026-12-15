<?php

namespace Modules\EOffice\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Route, Schema};
use Modules\EOffice\Http\Middleware\PracticumAdministrationBoundary;
use Modules\EOffice\Models\{PendaftaranAsprak, PendaftaranKoordinator};
use Tests\TestCase;

class CercRegistrationAccessTest extends TestCase
{
    public function test_admin_registration_urls_are_blocked_before_controller_queries(): void
    {
        foreach (['pendaftaran-koor.index', 'pendaftaran-asprak.index', 'pendaftaran.show', 'pendaftaran.document'] as $name) {
            $route = Route::getRoutes()->getByName('eoffice.manprak.admin.'.$name);
            $uri = str_replace(['{type}', '{id}', '{document}'], ['koor', '1', 'transkrip_path'], $route->uri());
            $request = Request::create('/'.$uri);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            try {
                (new PracticumAdministrationBoundary)->handle($request, function () { $this->fail('Admin registration controller reached'); });
                $this->fail('Expected forbidden endpoint');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        $layout = file_get_contents(base_path('Modules/EOffice/resources/views/components/manajemen-praktikum/layout.blade.php'));
        $this->assertStringNotContainsString("route('eoffice.manprak.admin.pendaftaran-koor.index')", $layout);
        $this->assertStringContainsString("route('eoffice.manprak.cerc.pendaftaran-koor.index')", $layout);
        $this->assertTrue(Route::has('eoffice.manprak.admin.daftar-praktikan.store'));
    }

    public function test_cerc_tables_only_include_active_nonarchived_nondeleted_practicums(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('eo_prak_praktikum', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('status'); $t->boolean('is_active');
            $t->integer('matkul_id')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        foreach ([new PendaftaranKoordinator, new PendaftaranAsprak] as $model) {
            Schema::create($model->getTable(), function (Blueprint $t) use ($model) {
                $t->id();
                foreach ($model->getFillable() as $field) $t->string($field)->nullable();
                $t->timestamps();
            });
        }
        foreach (['active'=>['aktif',true,null], 'inactive'=>['nonaktif',true,null], 'archived'=>['aktif',false,null], 'deleted'=>['aktif',true,now()]] as $id => [$status,$active,$deleted]) {
            DB::table('eo_prak_praktikum')->insert(['id'=>$id,'status'=>$status,'is_active'=>$active,'deleted_at'=>$deleted]);
            foreach ([new PendaftaranKoordinator, new PendaftaranAsprak] as $model) DB::table($model->getTable())->insert(['praktikum_id'=>$id]);
        }
        foreach (['koor'=>\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PendaftaranKoorController::class, 'asprak'=>\Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PendaftaranAsprakController::class] as $kind=>$controller) {
            $request = Request::create('/eoffice/manprak/cerc/pendaftaran-'.$kind);
            $route = Route::getRoutes()->getByName('eoffice.manprak.cerc.pendaftaran-'.$kind.'.index');
            $route->bind($request); $request->setRouteResolver(fn () => $route);
            $data = app($controller)->index($request)->getData();
            $this->assertSame(['active'], $data['pendaftaran']->pluck('praktikum_id')->all());
            $this->assertSame(['active'], $data['praktikumList']->modelKeys());
        }
        Schema::create('eo_prak_periode_pendaftaran', function (Blueprint $t) {
            $t->id(); $t->string('praktikum_id'); $t->string('jenis'); $t->dateTime('dibuka_pada')->nullable();
        });
        foreach (['koor', 'asprak'] as $kind) {
            foreach (['active', 'inactive', 'archived', 'deleted'] as $id) {
                DB::table('eo_prak_periode_pendaftaran')->insert(['praktikum_id'=>$id,'jenis'=>$kind,'dibuka_pada'=>now()->subDay()]);
            }
            $this->assertSame(['active'], \Modules\EOffice\Models\PeriodePendaftaran::latestOpenedForActivePracticums($kind)->pluck('praktikum_id')->all());
        }
    }
}
