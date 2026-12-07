<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\MateriModul;
use Modules\EOffice\Models\Modul;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Models\TaPengumpulan;
use Modules\EOffice\Models\Tugas;
use Modules\EOffice\Models\TugasAkhir;

require_once __DIR__.'/PracticumAssessmentResponsiveTest.php';

/**
 * Actual Blade, synthetic data only. The inherited fixture creates SQLite :memory:
 * before any queries; this test never dispatches application routes or cloud storage.
 */
class PracticumLmsResponsiveTest extends PracticumAssessmentResponsiveTest
{
    public function test_lms_pages_render_using_isolated_fixture_data(): void
    {
        $this->test_assessment_pages_render_using_isolated_fixture_data();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        TugasAkhir::first()->update(['tahap' => [['id' => 'stage', 'nama' => 'Tahap Laporan Akhir', 'ketentuan' => 'Petunjuk fixture', 'deadline' => now()->addDays(5)->format('Y-m-d'), 'pengumpulan' => true, 'revisi_metode' => 'rata_rata']]]);
        $praktikum = Praktikum::first();
        $praktikum->forceFill(['matkul_id' => null, 'cover_path' => null, 'started_at' => null, 'deskripsi' => 'Fixture LMS', 'nama' => 'Praktikum Sistem Komputer dan Jaringan untuk Pengujian']);
        $praktikum->setRelation('dosens', collect([User::find(4)]))->setRelation('koordinator', User::find(1))->setRelation('matkul', null);
        $moduls = Modul::all();
        foreach ($moduls as $modul) {
            $modul->forceFill(['deskripsi' => 'Materi dengan nama panjang untuk memeriksa pembungkusan informasi.', 'jadwal_minggu' => 1, 'kode_modul' => 'M1', 'modul_sumber_id' => null, 'pengajuan_modul_id' => null, 'created_at' => now(), 'updated_at' => now()]);
            $modul->setRelation('praktikum', $praktikum)->setRelation('materi', collect())->setRelation('tugas', collect())->setRelation('asprak', collect())->setRelation('modulAsprak', collect())->setRelation('modulSumber', null)->setRelation('absensi', collect());
        }
        $task = new Tugas(['judul' => 'Laporan Praktikum Sistem Komputer', 'jenis_tugas' => 'laporan', 'deskripsi' => 'Petunjuk tugas fixture', 'deadline' => now()->addDays(3), 'deadline_acc' => now()->addDays(4), 'is_published' => true]);
        $task->forceFill(['id' => 91, 'modul_id' => $moduls->first()->id, 'file_path' => null, 'created_at' => now(), 'updated_at' => now()]);
        $task->setRelation('modul', $moduls->first())->setRelation('pengumpulan', collect());
        $moduls->first()->setRelation('tugas', collect([$task]));
        $material = new MateriModul(['judul' => 'Materi Praktikum dengan Nama Berkas Panjang', 'deskripsi' => 'Petunjuk materi fixture', 'file_path' => 'fixture/material.pdf']);
        $material->forceFill(['id' => 19, 'created_at' => now()]);
        $material->setRelation('modul', $moduls->first());
        $moduls->first()->setRelation('materi', collect([$material]));
        $participant = DaftarPraktikan::with('user.student')->first();
        $participant->setRelation('praktikum', $praktikum);
        $items = $moduls->map(fn ($modul) => ['modul' => $modul, 'tugas' => $modul->tugas, 'asprak' => collect(['Asisten Fixture'])]);
        $common = ['praktikum' => $praktikum, 'praktikumList' => collect([$praktikum]), 'praktikums' => collect([$praktikum]), 'moduls' => $moduls, 'modulList' => $items, 'modul' => $moduls->first(), 'modulsForSelect' => $moduls, 'materis' => collect(), 'assignedModulIds' => $moduls->pluck('id'), 'asprak' => null, 'isAssigned' => true, 'tugas' => $task, 'pengumpulan' => collect(), 'daftarPraktikan' => collect([$participant]), 'asistenList' => collect(), 'distribusiList' => collect(), 'pengajuanAktif' => null, 'riwayatPengajuan' => collect(), 'hambatanPengajuan' => [], 'ta' => TugasAkhir::first(), 'praktikan' => collect([$participant]), 'grades' => collect(), 'attendance' => collect(), 'submissions' => collect(), 'selectedStage' => 'stage', 'section' => 'tugas'];
        $cases = [
            ['asprak-modules', 'asprak', 'asprak.modul.index', 'asprak.modul', ['modulList' => $moduls]],
            ['asprak-module-detail', 'asprak', 'asprak.modul.show', 'asprak.modul-detail', []],
            ['asprak-materials', 'asprak', 'asprak.materi.index', 'asprak.materi', ['materis' => collect([$material])]],
            ['asprak-tasks', 'asprak', 'asprak.tugas.index', 'asprak.tugas', []],
            ['asprak-task-create', 'asprak', 'asprak.tugas.create', 'asprak.tugas-create', []],
            ['asprak-task-edit', 'asprak', 'asprak.tugas.edit', 'asprak.tugas-edit', []],
            ['koor-modules', 'koor_prak', 'koor.modul.index', 'koordinator.modul', ['moduls' => new LengthAwarePaginator($moduls, $moduls->count(), 10)]],
            ['koor-module-detail', 'koor_prak', 'koor.modul.show', 'koordinator.modul-detail', []],
            ['koor-distribution', 'koor_prak', 'koor.bagi-modul.index', 'koordinator.bagi-modul', ['modulList' => $moduls]],
            ['dosen-modules', 'dosen', 'dosen.modul.index', 'dosen.modul', []],
            ['dosen-tasks', 'dosen', 'dosen.tugas.index', 'dosen.tugas', []],
            ['mahasiswa-modules', 'mahasiswa', 'mahasiswa.modul.index', 'mahasiswa.modul', ['modulList' => $moduls, 'terdaftarDi' => $praktikum]],
            ['mahasiswa-tasks', 'mahasiswa', 'mahasiswa.tugas.index', 'mahasiswa.tugas', ['daftarPraktikan' => $participant]],
        ];
        foreach (['koor' => 'koor_prak', 'asprak' => 'asprak', 'dosen' => 'dosen', 'mahasiswa' => 'mahasiswa'] as $role => $accountRole) {
            $cases[] = [$role.'-ta-tasks', $accountRole, $role.'.tugas-akhir.index', 'tugas-akhir.index', ['role' => $role, 'section' => $role === 'koor' ? 'modul' : 'tugas']];
        }
        $cases[] = ['asprak-ta-collection', 'asprak', 'asprak.tugas-akhir.index', 'tugas-akhir.pengumpulan', ['role' => 'asprak']];
        $cases[] = ['dosen-ta-collection', 'dosen', 'dosen.tugas-akhir.index', 'tugas-akhir.pengumpulan', ['role' => 'dosen']];
        $cases[] = ['superadmin-modules', 'superadmin', 'koor.modul.index', 'koordinator.modul', ['moduls' => new LengthAwarePaginator($moduls, $moduls->count(), 10)]];
        $cases[] = ['asprak-submissions', 'asprak', 'asprak.tugas.pengumpulan', 'asprak.tugas-pengumpulan', ['praktikans' => collect([$participant])]];
        $cases[] = ['dosen-submissions', 'dosen', 'dosen.tugas.pengumpulan', 'dosen.tugas-pengumpulan', ['praktikans' => collect([$participant])]];
        $revisionTa = clone $common['ta'];
        $revisionTa->tahap = [['id' => 'stage', 'nama' => 'Revisi Laporan Akhir', 'ketentuan' => 'Petunjuk revisi fixture', 'deadline' => now()->addDays(1)->toDateTimeString(), 'pengumpulan' => true, 'revisi_aktif' => true, 'revisi_deadline' => now()->addDays(3)->toDateTimeString(), 'revisi_metode' => 'rata_rata', 'lampiran' => [['path' => 'fixture/instructions.pdf', 'nama' => str_repeat('Petunjuk-', 12).'.pdf']]]];
        $submission = new TaPengumpulan(['id' => 'fixture-submission', 'praktikan_id' => $participant->id, 'tahap_id' => 'stage', 'status' => 'perlu_perbaikan', 'riwayat' => [
            ['jenis' => 'pengumpulan', 'kategori' => 'awal', 'waktu' => now()->toDateTimeString(), 'oleh' => 'Mahasiswa Fixture', 'files' => [['path' => 'fixture/report.pdf', 'nama' => str_repeat('Laporan-', 12).'.pdf']]],
            ['jenis' => 'perbaikan', 'waktu' => now()->toDateTimeString(), 'oleh' => 'Asisten Fixture', 'catatan' => 'Perbaiki analisis dan sertakan lampiran.'],
        ]]);
        $cases[] = ['mahasiswa-ta-revision', 'mahasiswa', 'mahasiswa.tugas-akhir.index', 'tugas-akhir.index', ['role' => 'mahasiswa', 'ta' => $revisionTa, 'submissions' => collect([$submission])]];
        $cases[] = ['asprak-ta-revision', 'asprak', 'asprak.tugas-akhir.index', 'tugas-akhir.pengumpulan', ['role' => 'asprak', 'ta' => $revisionTa, 'submissions' => collect([$submission])]];
        $export = getenv('PRACTICUM_LMS_FIXTURES');
        if ($export && ! is_dir($export)) {
            mkdir($export, 0700, true);
        }
        $manifest = [];
        foreach ($cases as [$slug,$role,$name,$view,$extra]) {
            $actor = User::find($role === 'mahasiswa' ? 2 : 1);
            $actor->setRelation('roles', collect([new Role(['name' => $role, 'guard_name' => 'web'])]));
            $this->actingAs($actor);
            $original = Route::getRoutes()->getByName('eoffice.manprak.'.$name);
            $this->assertNotNull($original, $name);
            $route = clone $original;
            $request = Request::create('/fixture/'.$slug);
            $route->bind($request);
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => $actor);
            app()->instance('request', $request);
            $task->setRelation('pengumpulan', $role === 'mahasiswa' ? null : collect());
            $html = view('eoffice::manajemen-praktikum.'.$view, array_merge($common, $extra))->render();
            $this->assertStringContainsString('mp-lms-page', $html, $slug);
            if ($export) {
                file_put_contents($export.'/'.$slug.'.html', $html);
            }
            $manifest[] = ['slug' => $slug, 'role' => $role, 'path' => '/fixture/'.$slug];
        }
        $html = Blade::render('<x-eoffice::manajemen-praktikum.layout contentClass="mp-lms-page" pageTitle="Lampiran Fixture"><form><x-eoffice::manajemen-praktikum.ui.ta-upload name="lampiran[]" :stored="$stored" /></form></x-eoffice::manajemen-praktikum.layout>', ['stored' => [['path' => 'fixture/stored.pdf', 'nama' => str_repeat('Nama-panjang-', 12).'.pdf']]]);
        if ($export) {
            file_put_contents($export.'/attachments.html', $html);
            $manifest[] = ['slug' => 'attachments', 'role' => 'asprak', 'path' => '/fixture/attachments'];
            file_put_contents($export.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        }
    }
}
