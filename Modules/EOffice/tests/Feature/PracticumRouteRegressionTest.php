<?php

namespace Modules\EOffice\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Admin\PraktikumController;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Asprak\AbsensiController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/** Route inspection and direct detail-controller checks; fixture writes use SQLite in-memory only. */
class PracticumRouteRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_unused_route_names_are_not_registered(): void
    {
        foreach (['admin.praktikum.create', 'admin.praktikum.edit', 'asprak.absensi.nilai'] as $name) {
            $this->assertFalse(Route::has('eoffice.manprak.'.$name), $name);
        }
    }

    public function test_active_practicum_resource_contracts_are_preserved(): void
    {
        $base = 'eoffice/manprak/admin/praktikum';
        foreach ([
            ['index', $base, ['GET', 'HEAD']],
            ['store', $base, ['POST']],
            ['show', $base.'/{praktikum}', ['GET', 'HEAD']],
            ['update', $base.'/{praktikum}', ['PUT', 'PATCH']],
            ['destroy', $base.'/{praktikum}', ['DELETE']],
        ] as [$method, $uri, $verbs]) {
            $route = Route::getRoutes()->getByName('eoffice.manprak.admin.praktikum.'.$method);
            $this->assertNotNull($route);
            $this->assertSame($uri, $route->uri());
            $this->assertSame($verbs, $route->methods());
            $this->assertSame(PraktikumController::class.'@'.$method, $route->getActionName());
            $this->assertTrue(method_exists(PraktikumController::class, $method));
            $this->assertContains('role:superadmin|admin_praktikum', $route->gatherMiddleware());
        }
        $this->assertTrue(Route::has('eoffice.manprak.admin.praktikum.detail'));
    }

    public function test_attendance_and_grades_keep_the_combined_store_endpoint(): void
    {
        $route = Route::getRoutes()->getByName('eoffice.manprak.asprak.absensi.store');
        $this->assertSame('eoffice/manprak/asprak/absensi/{modulId}', $route->uri());
        $this->assertSame(['POST'], $route->methods());
        $this->assertSame(AbsensiController::class.'@store', $route->getActionName());
        $this->assertTrue(method_exists(AbsensiController::class, 'store'));
        $this->assertContains('asprak.owns', $route->gatherMiddleware());
        $matched = Route::getRoutes()->match(Request::create('/eoffice/manprak/asprak/absensi/12', 'POST'));
        $this->assertSame($route->getName(), $matched->getName());
        $blade = file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/asprak/absensi-show.blade.php'));
        $this->assertStringContainsString("route('eoffice.manprak.asprak.absensi.store',", $blade);
        $dashboard = file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/asprak/absensi.blade.php'));
        $this->assertStringContainsString("url('/eoffice/manprak/asprak/absensi')", $dashboard);
        $this->assertStringContainsString("method:'POST'", $dashboard);
    }

    public function test_legacy_edit_and_grade_urls_have_no_route(): void
    {
        foreach ([
            ['/eoffice/manprak/admin/praktikum/0199f101-0000-7000-8000-000000000001/edit', 'GET'],
            ['/eoffice/manprak/asprak/absensi/12/nilai', 'POST'],
        ] as [$url, $verb]) {
            try {
                Route::getRoutes()->match(Request::create($url, $verb));
                $this->fail('Legacy endpoint unexpectedly matched: '.$url);
            } catch (NotFoundHttpException $exception) {
                $this->assertSame(404, $exception->getStatusCode());
            }
        }
        // /create still matches the generic show route; its ID is rejected by show().
        $route = Route::getRoutes()->match(Request::create('/eoffice/manprak/admin/praktikum/create', 'GET'));
        $this->assertSame('eoffice.manprak.admin.praktikum.show', $route->getName());
        $this->assertNotSame(PraktikumController::class.'@create', $route->getActionName());
    }

    public function test_invalid_detail_ids_return_the_existing_json_404_without_queries(): void
    {
        $controller = app(PraktikumController::class);
        DB::connection()->enableQueryLog();
        DB::connection()->flushQueryLog();

        foreach (['create', 'not-a-uuid', '123', '0199f101-0000-7000-8000-invalid', ''] as $id) {
            if ($id !== '') {
                $request = Request::create('/eoffice/manprak/admin/praktikum/'.$id, 'GET');
                $route = Route::getRoutes()->match($request);
                $route->bind($request);
                $this->assertSame('eoffice.manprak.admin.praktikum.show', $route->getName());
                $this->assertSame($id, $route->parameter('praktikum'));
            }

            // Direct invocation isolates the detail contract, not authentication/middleware.
            $response = $controller->show($id);
            $this->assertSame(404, $response->getStatusCode());
            $this->assertSame([
                'success' => false,
                'message' => 'Praktikum tidak ditemukan.',
            ], $response->getData(true));
        }

        $this->assertSame([], DB::connection()->getQueryLog());
    }

    public function test_valid_uuid_details_keep_missing_and_existing_record_responses(): void
    {
        Schema::create('eo_prak_praktikum', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama');
            $table->string('kode')->nullable();
            $table->text('deskripsi')->nullable();
            $table->integer('tahun_ajaran');
            $table->string('semester');
            $table->string('status');
            $table->unsignedBigInteger('koor_id');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email');
            $table->softDeletes();
        });
        Schema::create('eo_prak_praktikum_dosen', function (Blueprint $table) {
            $table->uuid('praktikum_id');
            $table->unsignedBigInteger('dosen_id');
        });

        $id = '0199f101-0000-7000-8000-000000000001';
        $controller = app(PraktikumController::class);
        $missing = $controller->show($id);
        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame(['success' => false, 'message' => 'Praktikum tidak ditemukan.'], $missing->getData(true));

        DB::table('users')->insert(['id' => 1, 'name' => 'Fixture Coordinator', 'email' => 'fixture@example.test']);
        DB::table('eo_prak_praktikum')->insert([
            'id' => $id, 'nama' => 'Fixture Praktikum', 'tahun_ajaran' => 2026,
            'semester' => 'ganjil', 'status' => 'aktif', 'koor_id' => 1,
        ]);
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => $id, 'dosen_id' => 1]);

        $response = $controller->show($id);
        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertTrue($payload['success']);
        $this->assertSame($id, $payload['data']['id']);
        $this->assertSame('Fixture Praktikum', $payload['data']['nama']);
        $this->assertSame(1, $payload['data']['koordinator']['id']);
        $this->assertSame(1, $payload['data']['dosens'][0]['id']);
    }
}
