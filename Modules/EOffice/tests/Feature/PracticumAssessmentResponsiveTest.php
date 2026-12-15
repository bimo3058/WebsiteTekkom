<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\Modul;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Models\Tugas;
use Modules\EOffice\Models\TugasAkhir;
use Modules\EOffice\Services\ManajemenPraktikum\GradePolicyManager;
use Modules\EOffice\Tests\Unit\FinalGradeBookTest;

require_once __DIR__.'/../Unit/FinalGradeBookTest.php';

class PracticumAssessmentResponsiveTest extends FinalGradeBookTest
{
    public function test_assessment_pages_render_using_isolated_fixture_data(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['session.driver' => 'array', 'cache.default' => 'array']);
        $this->withoutVite();
        view()->share('errors', new ViewErrorBag);
        Schema::table('users', fn (Blueprint $t) => $t->string('email')->nullable());
        DB::table('users')->update(['email' => 'fixture@example.test']);
        Schema::table('eo_prak_absensi_praktikum', function (Blueprint $t) {
            $t->integer('modul_id')->nullable();
            $t->string('status')->nullable();
            $t->date('tanggal')->nullable();
        });
        Schema::create('eo_prak_asprak_praktikum', function (Blueprint $t) {
            $t->id();
            $t->string('praktikum_id');
            $t->integer('user_id');
            $t->string('role');
            $t->softDeletes();
        });
        Schema::create('eo_prak_tugas_praktikum', function (Blueprint $t) {
            $t->id();
            $t->integer('modul_id');
            $t->boolean('is_published')->default(false);
        });
        Schema::create('eo_prak_pengumpulan_tugas', function (Blueprint $t) {
            $t->id();
            $t->integer('tugas_id');
        });
        $practicum = Praktikum::first();
        $practicum->forceFill(['nama' => 'Praktikum Jaringan Komputer dengan Nama Panjang', 'cover_path' => null, 'deskripsi' => null, 'started_at' => null]);
        $practicum->setRelation('dosens', collect([User::find(4)]))->setRelation('koordinator', User::find(1))->setRelation('matkul', null);
        $participants = DaftarPraktikan::with(['user.student', 'nilai', 'absensi'])->get();
        $participants->first()->user->name = 'Mahasiswa dengan Nama Panjang untuk Pengujian Tampilan';
        $modules = Modul::all();
        foreach ($modules as $module) {
            $module->setRelation('praktikum', $practicum)->setRelation('tugas', collect())->setRelation('asprak', collect())->setRelation('modulAsprak', collect());
        }
        $common = ['praktikum' => $practicum, 'praktikumList' => collect([$practicum]), 'praktikums' => collect([$practicum]), 'moduls' => $modules, 'allModuls' => $modules, 'modulDiampu' => $modules, 'daftarPraktikan' => $participants, 'praktikans' => $participants, 'modulFilter' => null, 'nilaiJenisMap' => [], 'nilaiJenis' => collect(), 'absensi' => collect(), 'modul' => $modules->first(), 'isPublished' => true];
        $policy = app(GradePolicyManager::class)->active();
        $task = new Tugas(['modul_id' => 1, 'jenis_tugas' => 'laporan', 'judul' => 'Laporan Praktikum untuk Penilaian']);
        $task->id = 1;
        $task->setRelation('modul', $modules->first());
        $cases = [
            ['admin-policy', 'admin_praktikum', 'admin.grade-policies.index', 'admin.grade-policies', ['policy' => $policy, 'history' => collect([$policy])]],
            ['superadmin-policy', 'superadmin', 'admin.grade-policies.index', 'admin.grade-policies', ['policy' => $policy, 'history' => collect([$policy])]],
            ['asprak-attendance', 'asprak', 'asprak.absensi.index', 'asprak.absensi', []],
            ['asprak-attendance-detail', 'asprak', 'asprak.absensi.show', 'asprak.absensi-show', []],
            ['koor-grades', 'koor_prak', 'koor.nilai.index', 'koordinator.nilai', []],
            ['dosen-grades', 'dosen', 'dosen.nilai.index', 'dosen.nilai', []],
            ['mahasiswa-grades', 'mahasiswa', 'mahasiswa.nilai.index', 'mahasiswa.nilai', []],
            ['mahasiswa-unpublished', 'mahasiswa', 'mahasiswa.nilai.index', 'mahasiswa.nilai', ['isPublished' => false]],
            ['asprak-submissions', 'asprak', 'asprak.tugas.pengumpulan', 'asprak.tugas-pengumpulan', ['tugas' => $task, 'pengumpulan' => collect()]],
            ['dosen-submissions', 'dosen', 'dosen.tugas.pengumpulan', 'dosen.tugas-pengumpulan', ['tugas' => $task, 'pengumpulan' => collect()]],
            ['koor-components', 'koor_prak', 'koor.modul.index', 'component', []],
        ];
        foreach (['koor' => 'koor_prak', 'dosen' => 'dosen', 'asprak' => 'asprak', 'mahasiswa' => 'mahasiswa'] as $role => $accountRole) {
            $cases[] = [$role.'-ta-grades', $accountRole, $role.'.tugas-akhir.nilai', 'tugas-akhir.index', ['role' => $role, 'section' => 'nilai', 'ta' => TugasAkhir::first(), 'praktikan' => $participants, 'grades' => collect(), 'attendance' => collect(), 'submissions' => collect()]];
        }
        $export = getenv('PRACTICUM_ASSESSMENT_FIXTURES');
        if ($export && ! is_dir($export)) {
            mkdir($export, 0700, true);
        }
        $manifest = [];
        foreach ($cases as [$slug, $role, $name, $view, $extra]) {
            $actor = User::find($role === 'mahasiswa' ? 2 : 1);
            $actor->setRelation('roles', collect([new Role(['name' => $role, 'guard_name' => 'web'])]));
            $this->actingAs($actor);
            $route = clone Route::getRoutes()->getByName('eoffice.manprak.'.$name);
            $request = Request::create('/fixture/'.$slug);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $actor);
            app()->instance('request', $request);
            $data = array_merge($common, $extra);
            $html = $view === 'component'
                ? Blade::render('<x-eoffice::manajemen-praktikum.layout contentClass="mp-assessment-page" pageTitle="Kolom Penilaian Modul"><x-eoffice::manajemen-praktikum.ui.module-components :praktikum="$praktikum" /></x-eoffice::manajemen-praktikum.layout>', $data)
                : view('eoffice::manajemen-praktikum.'.$view, $data)->render();
            $this->assertStringContainsString('mp-assessment-page', $html, $slug);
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
