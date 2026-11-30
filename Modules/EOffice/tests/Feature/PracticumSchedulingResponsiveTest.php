<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\Cerc\DashboardController;
use Modules\EOffice\Http\Controllers\ManajemenPraktikum\PracticumScheduleController;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Modul;
use Modules\EOffice\Models\Peminjaman;
use Modules\EOffice\Models\PracticumSchedulePeriod;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\ManajemenPraktikum\PracticumBookingStatus;
use Modules\EOffice\Services\ManajemenPraktikum\PracticumBookingWorkflow;
use Modules\EOffice\Tests\Unit\PracticumSchedulingTest;

require_once __DIR__.'/../Unit/PracticumSchedulingTest.php';

class PracticumSchedulingResponsiveTest extends PracticumSchedulingTest
{
    public function test_scheduling_pages_render_with_isolated_data(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['session.driver' => 'array', 'cache.default' => 'array']);
        $this->withoutVite();
        view()->share('errors', new ViewErrorBag);
        Schema::create('eo_notifikasi', function (Blueprint $t) {
            $t->id();
            $t->integer('user_id');
            $t->boolean('is_read')->default(false);
            $t->string('practicum_role')->nullable();
            $t->string('practicum_target')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        $actor = User::first();
        $practicum = Praktikum::first();
        $practicum->update(['nama' => 'Praktikum Jaringan Komputer dan Sistem Digital dengan Nama Panjang']);
        DB::table('eo_mr_ruangans')->where('id', 1)->update(['nama' => 'Laboratorium Jaringan Komputer Gedung Teknik Lantai Tiga']);
        DB::table('eo_prak_asprak_praktikum')->insert(['praktikum_id' => $practicum->id, 'user_id' => $actor->id, 'role' => 'asprak']);
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => $practicum->id, 'dosen_id' => $actor->id]);
        DB::table('eo_mr_tanggal_libur')->insert(['tanggal' => '2026-11-19', 'keterangan' => 'Hari libur fixture']);
        $workflow = app(PracticumBookingWorkflow::class);
        $make = function ($room, $start, $end) use ($workflow, $practicum) {
            $copy = $practicum->replicate();
            $copy->id = (string) Str::uuid();
            $copy->save();
            $modules = [];
            foreach (range(1, 3) as $number) {
                $modules[] = (string) Modul::create(['praktikum_id' => $copy->id, 'nama' => 'Modul '.$number, 'urutan' => $number])->getRawOriginal('id');
            }
            foreach (range(1, 4) as $number) {
                DaftarPraktikan::create(['praktikum_id' => $copy->id, 'user_id' => $number, 'kelompok' => (string) ceil($number / 2), 'shift' => $number < 3 ? '1' : '2']);
            }

            return $workflow->saveDraft((string) Str::uuid(), 0, [
                'period_id' => PracticumSchedulePeriod::first()->id,
                'plans' => [['praktikum_id' => $copy->id, 'week_start' => '2026-11-16', 'modules' => $modules, 'slots' => [
                    ['shift' => '1', 'weekday' => 1, 'room_id' => $room, 'starts_at' => $start, 'ends_at' => $end],
                    ['shift' => '2', 'weekday' => 3, 'room_id' => $room, 'starts_at' => $start, 'ends_at' => $end],
                ]]],
            ]);
        };
        $approved = $make(1, '08:00', '10:00');
        $this->assertNotEmpty($approved->meetings, json_encode($approved->plan));
        $approved = $workflow->submit($approved->id, $approved->version);
        Peminjaman::whereIn('id', $approved->meetings()->pluck('booking_id'))->update(['status' => 'disetujui']);
        app(PracticumBookingStatus::class)->sync($approved);
        $pending = $make(2, '08:00', '10:00');
        $pending = $workflow->submit($pending->id, $pending->version);
        $draft = $make(1, '12:00', '14:00');
        $this->travelTo(Carbon::parse('2026-11-16 07:00:00'));
        $practicum = $approved->meetings()->first()->praktikum;
        DB::table('eo_prak_asprak_praktikum')->where('user_id', $actor->id)->update(['praktikum_id' => $practicum->id]);
        DB::table('eo_prak_praktikum_dosen')->where('dosen_id', $actor->id)->update(['praktikum_id' => $practicum->id]);
        Schema::create('eo_prak_modul_asprak', function (Blueprint $t) {
            $t->id();
            $t->integer('asprak_id');
            $t->integer('modul_id');
        });
        foreach (Modul::where('praktikum_id', $practicum->id)->get() as $module) {
            DB::table('eo_prak_modul_asprak')->insert(['asprak_id' => 1, 'modul_id' => $module->getRawOriginal('id')]);
        }
        $cases = [];
        foreach (['koordinator_cerc', 'superadmin'] as $role) {
            foreach (['drafts', 'requests', 'schedules'] as $tab) {
                $cases[] = [$role.'-'.$tab, $role, 'cerc.scheduling.index', 'index', ['tab' => $tab], null];
            }
            foreach (['create' => null, 'draft' => $draft->id, 'pending' => $pending->id, 'approved' => $approved->id] as $state => $id) {
                $cases[] = [$role.'-'.$state, $role, 'cerc.scheduling.'.($id ? 'show' : 'create'), $id ? 'show' : 'create', [], $id];
            }
        }
        foreach (['admin_praktikum', 'superadmin'] as $role) {
            $cases[] = [$role.'-periods', $role, 'admin.schedule-periods.index', 'periods', [], null];
        }
        foreach (['koordinator_cerc', 'superadmin'] as $role) {
            $cases[] = [$role.'-dashboard', $role, 'cerc.dashboard', 'dashboard', [], null];
        }
        foreach (['koor' => 'koor_prak', 'dosen' => 'dosen', 'asprak' => 'asprak', 'mahasiswa' => 'mahasiswa', 'superadmin' => 'superadmin'] as $display => $role) {
            $cases[] = [$display.'-official-schedule', $role, 'cerc.scheduling.index', 'widget', ['display' => $display === 'superadmin' ? 'koor' : $display], null];
        }
        $cases[] = ['cerc-empty-search', 'koordinator_cerc', 'cerc.scheduling.index', 'index', ['q' => 'tidak-ditemukan-fixture'], null];
        $cases[] = ['cerc-list-many', 'koordinator_cerc', 'cerc.scheduling.index', 'many', [], null];
        $export = getenv('PRACTICUM_SCHEDULING_FIXTURES');
        if ($export && ! is_dir($export)) {
            mkdir($export, 0700, true);
        }
        $manifest = [];
        foreach ($cases as [$slug, $role, $name, $action, $query, $id]) {
            $actor->setRelation('roles', collect([new Role(['name' => $role, 'guard_name' => 'web'])]));
            $this->actingAs($actor);
            $route = clone Route::getRoutes()->getByName('eoffice.manprak.'.$name);
            $request = Request::create('/fixture/'.$slug, 'GET', array_merge(['week' => '2026-11-16'], $query));
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $actor);
            app()->instance('request', $request);
            $controller = app(PracticumScheduleController::class);
            if ($action === 'dashboard') {
                $html = app(DashboardController::class)->index($request)->render();
            } elseif ($action === 'many') {
                $view = $controller->index($request);
                $package = $view->getData()['packages']->first();
                $summary = $package->schedule_summary;
                // Exercise the real list dialog with additional isolated fixture identities.
                foreach (Praktikum::whereNotIn('id', array_column($summary['practicums'], 'id'))->take(2)->get() as $extra) {
                    $summary['practicums'][] = ['id' => $extra->id, 'name' => $extra->nama, 'shifts' => 2, 'sessions' => 6, 'period' => 'Ganjil 2026/2027'];
                }
                $summary['count'] = count($summary['practicums']);
                $package->setAttribute('schedule_summary', $summary);
                $html = $view->render();
            } else {
                $html = $action === 'widget'
                    ? Blade::render('<x-eoffice::manajemen-praktikum.layout pageTitle="Jadwal Praktikum"><x-eoffice::manajemen-praktikum.ui.practicum-schedule :praktikum="$praktikum" :role="$role" /></x-eoffice::manajemen-praktikum.layout>', ['praktikum' => $practicum, 'role' => $query['display']])
                    : ($action === 'show' ? $controller->show($request, $id) : ($action === 'periods' ? $controller->periods() : $controller->$action($request)))->render();
            }
            $this->assertStringContainsString('practicum-responsive.css', $html, $slug);
            if ($export) {
                file_put_contents($export.'/'.$slug.'.html', $html);
            }
            $manifest[] = ['slug' => $slug, 'role' => $role, 'path' => '/fixture/'.$slug];
        }
        if ($export) {
            file_put_contents($export.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        }
    }
}
