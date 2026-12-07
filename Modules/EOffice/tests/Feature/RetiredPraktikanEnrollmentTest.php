<?php

namespace Modules\EOffice\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\EOffice\Http\Middleware\PracticumAdministrationBoundary;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class RetiredPraktikanEnrollmentTest extends TestCase
{
    public function test_all_retired_enrollment_endpoints_are_gone_before_any_database_query(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->enableQueryLog();
        DB::connection()->flushQueryLog();
        $count = 0;
        foreach (Route::getRoutes() as $route) {
            $name = $route->getName() ?? '';
            $retired = preg_match('/^eoffice\.manprak\.(mahasiswa|koor|admin)\.pendaftaran-praktikan\./', $name)
                || str_starts_with($name, 'eoffice.manprak.admin.periode-praktikan.')
                || str_starts_with($name, 'eoffice.manprak.admin.pendaftaran.');
            if (!$retired) continue;
            $count++;
            $uri = preg_replace_callback('/\{([^}]+)\}/', fn ($match) => $match[1] === 'type' ? 'praktikan' : '1', $route->uri());
            $request = Request::create('/'.$uri, $route->methods()[0]);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $this->assertContains(PracticumAdministrationBoundary::class, $route->gatherMiddleware());
            try {
                (new PracticumAdministrationBoundary)->handle($request, function () {
                    $this->fail('Retired endpoint reached its controller.');
                });
                $this->fail('Expected HTTP 410: '.$name);
            } catch (HttpException $exception) {
                $this->assertSame(410, $exception->getStatusCode(), $name);
            }
        }
        $this->assertGreaterThanOrEqual(10, $count);
        $this->assertSame([], DB::connection()->getQueryLog());
    }

    public function test_current_admin_membership_and_staff_registration_routes_remain_available(): void
    {
        foreach (['admin.daftar-praktikan.store', 'koor.praktikan.import', 'mahasiswa.daftar-asprak.store', 'mahasiswa.daftar-koor.store', 'cerc.pendaftaran-koor.approve', 'cerc.pendaftaran-asprak.approve'] as $name) {
            $this->assertTrue(Route::has('eoffice.manprak.'.$name), $name);
        }
        $this->assertFalse(method_exists(\Modules\EOffice\Models\Praktikum::class, 'generateKode'));
        $view = file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/admin/daftar-praktikan.blade.php'));
        $this->assertStringNotContainsString('admin.pendaftaran-praktikan.index', $view);
    }

    public function test_old_enrollment_notifications_open_dashboard_instead_of_retired_form(): void
    {
        $notification = new \Modules\EOffice\Models\Notifikasi;
        $notification->judul = 'Pendaftaran praktikan';
        $notification->practicum_target = ['section' => 'pendaftaran-praktikan'];
        foreach (['admin', 'koor', 'mahasiswa'] as $role) {
            $this->assertSame(
                route('eoffice.manprak.'.$role.'.dashboard'),
                \Modules\EOffice\Services\ManajemenPraktikum\NotificationDestination::url($notification, $role)
            );
        }
    }
}
