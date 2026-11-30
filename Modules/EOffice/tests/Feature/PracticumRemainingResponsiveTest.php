<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\Lecturer;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\MatkulPraktikum;
use Modules\EOffice\Models\Pengumuman;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Models\Praktikum;

require_once __DIR__.'/PracticumEnrollmentResponsiveTest.php';

/** Actual Blade only; routes are inspected, never dispatched. SQLite :memory:. */
class PracticumRemainingResponsiveTest extends PracticumEnrollmentResponsiveTest
{
    public function test_remaining_pages_render_using_isolated_fixture_data(): void
    {
        $this->test_enrollment_pages_render_using_isolated_fixture_data();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $user = User::where('email', 'mahasiswa.panjang@example.test')->firstOrFail();
        $user->load('student');
        $p = Praktikum::findOrFail('active');
        $p->forceFill(array_merge(array_fill_keys($p->getFillable(), null), $p->getAttributes(), ['nama' => 'Praktikum Sistem Komputer dengan Nama Panjang', 'cover_path' => null, 'deskripsi' => 'Informasi fixture untuk pemeriksaan responsive.', 'semester' => 1, 'tahun_ajaran' => '2026', 'status' => 'aktif', 'is_active' => true, 'jumlah_shift' => 2, 'jumlah_kelompok' => 2, 'created_at' => now(), 'updated_at' => now(), 'modul_count' => 0, 'praktikans_count' => 1, 'aspraks_count' => 1]));
        foreach (['dosens', 'modul', 'asprak', 'praktikans', 'daftarPraktikan', 'pengumuman'] as $relation) {
            $p->setRelation($relation, collect());
        }
        $p->setRelation('koordinator', $user)->setRelation('matkul', null);
        $user->setRelation('praktikums', collect([$p]))->setRelation('praktikumDosen', collect([$p]));
        $assistant = new AsprakPraktikum(['praktikum_id' => $p->id, 'user_id' => $user->id, 'role' => 'asprak']);
        $assistant->id = 'assistant';
        $assistant->setRelation('user', $user)->setRelation('praktikum', $p)->setRelation('modulAsprak', collect());
        $participant = new DaftarPraktikan(['praktikum_id' => $p->id, 'user_id' => $user->id, 'shift' => '1', 'kelompok' => '1']);
        $participant->id = 'fixture-participant';
        $participant->setRelation('user', $user)->setRelation('praktikum', $p);
        $post = new Pengumuman(['praktikum_id' => $p->id, 'user_id' => $user->id, 'judul' => 'Pengumuman Praktikum dengan Judul Panjang', 'konten' => str_repeat('Informasi kegiatan dan petunjuk praktikum. ', 12), 'is_published' => true, 'tipe_sistem' => null, 'lampiran' => [['path' => 'fixture/instructions.pdf', 'name' => 'Petunjuk Praktikum.pdf']], 'pinned_until' => null]);
        $post->forceFill(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $post->setRelation('user', $user)->setRelation('praktikum', $p);
        $period = new PeriodePendaftaran(['praktikum_id' => $p->id, 'jenis' => 'praktikan', 'judul' => 'Periode Pendaftaran', 'nama' => 'Semester Ganjil', 'deskripsi' => 'Petunjuk periode fixture', 'dibuka_pada' => now()->subDay(), 'ditutup_pada' => now()->addWeek(), 'is_aktif' => true]);
        $period->forceFill(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $period->setRelation('praktikum', $p)->setRelation('dibukaOleh', $user);
        $page = fn ($items) => new LengthAwarePaginator(collect($items), count($items), 10, ['path' => '/fixture']);
        $common = ['praktikum' => $p, 'praktikums' => $page([$p]), 'praktikumList' => collect([$p]), 'allPraktikum' => collect([$p]), 'selectedPraktikum' => $p, 'praktikumId' => $p->id, 'praktikumDipilih' => $p, 'semesterLabel' => 'Semester Ganjil 2026/2027', 'terdaftarDi' => $p, 'asprak' => $assistant, 'allAsprak' => collect([$assistant]), 'anggota' => collect([$assistant]), 'asistenSaatIni' => collect([$assistant]), 'asistenList' => collect([$assistant]), 'mahasiswaOptions' => collect(), 'dosenOptions' => collect(), 'praktikumOptions' => [], 'dosenList' => collect([$user]), 'matkulList' => $page([]), 'dosens' => $page([$user]), 'matkulTerbaru' => collect(), 'dosenTerbaru' => collect(), 'dosenPaginator' => $page([]), 'pengumumanTerbaru' => collect([$post]), 'pengumumans' => $page([$post]), 'pengumuman' => collect([$post]), 'pengumumanPraktikum' => collect([$post]), 'pengumumanRekrutmen' => collect(), 'daftarPraktikan' => collect([$participant]), 'praktikans' => $page([$participant]), 'aspraks' => $page([$assistant]), 'moduls' => collect(), 'modulDiampu' => collect(), 'totalModul' => 0, 'totalMateri' => 0, 'totalAsprak' => 1, 'totalPraktikan' => 1, 'asprakTerdistribusi' => 0, 'totalMahasiswa' => 1, 'totalDosen' => 1, 'totalPraktikumAktif' => 1, 'tugasPendingNilai' => 0, 'pengumpulanPending' => collect(), 'tugasMendatang' => collect(), 'tugasTerlambat' => collect(), 'nilaiList' => collect(), 'absensiStat' => ['total' => 0, 'hadir' => 0], 'statusAsprak' => null, 'pendaftaranKoorPending' => collect(), 'nilaiMenungguApproval' => 0, 'pendaftarAsprakList' => collect(), 'pendingAsprak' => 0, 'periodeBuka' => collect(), 'listPendaftaran' => collect(), 'periodeAktif' => $period, 'periodeList' => collect([$period]), 'riwayatPengumuman' => collect([$post]), 'coordinator' => $user, 'candidates' => collect([$user]), 'history' => collect(), 'historyUsers' => collect(), 'historyLatestId' => null, 'canAddParticipants' => false, 'studentOptions' => [], 'search' => ''];
        $common += ['tugasPaginator' => $page([]), 'pengumumanPaginator' => $page([$post]), 'pendaftaranSaya' => collect(), 'totalAsprakPending' => 0, 'totalKoorPending' => 0, 'belumTerdaftar' => false];
        $common['history'] = $page([]);
        $course = new MatkulPraktikum(['kode' => 'TK001', 'nama' => 'Praktikum Sistem Komputer', 'semester' => 1, 'sks' => 1]);
        $course->id = 1;
        $common['matkulList'] = $page([$course]);
        $common['asistenOptions'] = collect();
        $lecturer = new Lecturer(['user_id' => $user->id, 'employee_number' => '000000000000000001']);
        $lecturer->setRelation('user', $user);
        $user->setRelation('praktikumsDiampu', collect([$p]));
        $cases = [];
        foreach (['admin' => 'admin_praktikum', 'dosen' => 'dosen', 'koordinator' => 'koor_prak', 'asprak' => 'asprak', 'mahasiswa' => 'mahasiswa'] as $folder => $role) {
            $prefix = $folder === 'koordinator' ? 'koor' : $folder;
            $cases[] = [$prefix.'-dashboard', $role, $prefix.'.dashboard', $folder.'.dashboard', []];
            $cases[] = [$prefix.'-practicums', $role, $prefix.'.praktikum.index', $folder.'.praktikum', []];
            if (in_array($folder, ['dosen', 'koordinator', 'asprak', 'mahasiswa'])) {
                $cases[] = [$prefix.'-announcements', $role, $prefix.'.pengumuman.index', $folder.'.pengumuman', []];
            }
        }
        $cases[] = ['admin-practicum-detail', 'admin_praktikum', 'admin.praktikum.detail', 'admin.praktikum-detail', []];
        $cases[] = ['dosen-practicum-detail', 'dosen', 'dosen.praktikum.show', 'dosen.praktikum-detail', []];
        $cases[] = ['admin-lecturers', 'admin_praktikum', 'admin.dosen.index', 'admin.dosen', []];
        $cases[] = ['admin-courses', 'admin_praktikum', 'admin.matkul-praktikum.index', 'admin.matkul-praktikum', []];
        $cases[] = ['admin-student-periods', 'admin_praktikum', 'admin.periode-praktikan.index', 'admin.periode-praktikan', []];
        $cases[] = ['dosen-periods', 'dosen', 'dosen.periode-pendaftaran.index', 'dosen.periode-pendaftaran', []];
        $cases[] = ['koor-periods', 'koor_prak', 'koor.periode-pendaftaran.index', 'koordinator.periode-pendaftaran', []];
        $cases[] = ['admin-cerc-settings', 'admin_praktikum', 'admin.cerc.index', 'admin.koordinator-cerc', []];
        $cases[] = ['admin-staffing', 'admin_praktikum', 'admin.kelola-role.index', 'admin.kelola-role', []];
        $cases[] = ['superadmin-dashboard', 'superadmin', 'admin.dashboard', 'admin.dashboard', []];
        $cases[] = ['superadmin-cerc-settings', 'superadmin', 'admin.cerc.index', 'admin.koordinator-cerc', []];
        $cases[] = ['cerc-notifications', 'koordinator_cerc', 'cerc.dashboard', 'component', []];
        $cases[] = ['admin-cerc-empty', 'admin_praktikum', 'admin.cerc.index', 'admin.koordinator-cerc', ['coordinator' => null]];
        foreach (['admin', 'dosen', 'koor', 'asprak', 'mahasiswa'] as $prefix) {
            $original = collect($cases)->first(fn ($c) => $c[0] === $prefix.'-practicums');
            $original[0] .= '-empty';
            $original[4] = ['praktikums' => $page([]), 'daftarPraktikan' => collect()];
            $cases[] = $original;
        }
        foreach (['dosen', 'koor', 'asprak', 'mahasiswa'] as $prefix) {
            $original = collect($cases)->first(fn ($c) => $c[0] === $prefix.'-announcements');
            $original[0] .= '-empty';
            $original[4] = ['pengumuman' => collect(), 'pengumumans' => $page([])];
            $cases[] = $original;
        }
        $export = getenv('PRACTICUM_REMAINING_FIXTURES');
        if ($export && ! is_dir($export)) {
            mkdir($export, 0700, true);
        }
        $manifest = [];
        foreach ($cases as [$slug,$role,$name,$view,$extra]) {
            $actor = clone $user;
            $actor->setRelation('roles', collect([new Role(['name' => $role, 'guard_name' => 'web'])]));
            $post->setRelation('user', $actor);
            $this->actingAs($actor);
            $original = Route::getRoutes()->getByName('eoffice.manprak.'.$name);
            $this->assertNotNull($original, $name);
            $route = clone $original;
            $request = Request::create('/fixture/'.$slug);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $actor);
            app()->instance('request', $request);
            $data = array_merge($common, $extra);
            if ($view === 'admin.dosen') {
                $data['dosens'] = $page([$lecturer]);
            }
            $html = $view === 'component'
                ? Blade::render('<x-eoffice::manajemen-praktikum.layout pageTitle="Notifikasi CERC"><p>Fixture komponen notifikasi CERC.</p></x-eoffice::manajemen-praktikum.layout>')
                : view('eoffice::manajemen-praktikum.'.$view, $data)->render();
            $this->assertStringContainsString('mp-box-body', $html, $slug);
            if ($export) {
                file_put_contents($export.'/'.$slug.'.html', $html);
            }
            $manifest[] = ['slug' => $slug, 'role' => $role, 'view' => $view, 'route' => 'eoffice.manprak.'.$name, 'path' => '/fixture/'.$slug];
        }
        if ($export) {
            file_put_contents($export.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            $routes = [];
            foreach (Route::getRoutes() as $route) {
                if (str_starts_with($route->getName() ?? '', 'eoffice.manprak.')) {
                    [$class,$method] = array_pad(explode('@', $route->getActionName(), 2), 2, '__invoke');
                    $exists = $class !== 'Closure' && class_exists($class) && method_exists($class, $method);
                    $views = [];
                    if ($exists) {
                        $reflection = new \ReflectionMethod($class, $method);
                        $source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
                        preg_match_all('/eoffice::manajemen-praktikum\.([a-z0-9_.-]+)/', $source, $matches);
                        $views = array_values(array_unique($matches[1]));
                    }
                    $routes[] = ['name' => $route->getName(), 'uri' => $route->uri(), 'methods' => $route->methods(), 'action' => $route->getActionName(), 'middleware' => $route->gatherMiddleware(), 'methodExists' => $exists, 'literalViews' => $views];
                }
            }
            file_put_contents($export.'/routes.json', json_encode($routes, JSON_PRETTY_PRINT));
        }
    }
}
