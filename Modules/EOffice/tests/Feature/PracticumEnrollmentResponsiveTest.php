<?php

namespace Modules\EOffice\Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Modules\EOffice\Models\AsprakPraktikum;
use Modules\EOffice\Models\DaftarPraktikan;
use Modules\EOffice\Models\PendaftaranAsprak;
use Modules\EOffice\Models\PendaftaranKoordinator;
use Modules\EOffice\Models\PendaftaranPraktikan;
use Modules\EOffice\Models\PeriodePendaftaran;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Tests\Unit\PracticumAdministrationTest;

require_once __DIR__.'/../Unit/PracticumAdministrationTest.php';

class PracticumEnrollmentResponsiveTest extends PracticumAdministrationTest
{
    public function test_enrollment_pages_render_using_isolated_fixture_data(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->withoutVite();
        view()->share('errors', new ViewErrorBag);
        // Rendering the current form checks whether requirements/deletion must be locked.
        foreach (['eo_prak_pendaftaran_koordinator', 'eo_prak_pendaftaran_asprak'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('praktikum_id');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('status')->nullable();
                $t->string('status_dosen')->nullable();
            });
        }
        Schema::create('eo_prak_periode_pendaftaran', function (Blueprint $t) {
            $t->id();
            $t->string('praktikum_id');
            $t->string('jenis');
            $t->boolean('is_aktif');
            $t->timestamps();
        });
        $student = User::factory()->create(['name' => 'Mahasiswa Uji Dengan Nama Panjang untuk Tampilan Mobile', 'email' => 'mahasiswa.panjang@example.test']);
        DB::table('students')->insert(['user_id' => $student->id, 'student_number' => '21120124000001', 'cohort_year' => 2024]);
        $student->load('student');
        $lecturer = User::factory()->create(['name' => 'Dosen Pengampu Dengan Nama Panjang', 'email' => 'dosen@example.test']);
        $practicum = Praktikum::findOrFail('active');
        $practicum->forceFill(['nama' => 'Praktikum Jaringan Komputer dan Sistem Digital dengan Nama Panjang', 'jumlah_kelompok' => 2, 'jumlah_shift' => 2, 'metode_pembagian' => 'manual', 'draft_pembagian' => null, 'cover_path' => null, 'deskripsi' => 'Informasi praktikum untuk pengujian tampilan.', 'status_pelaksanaan' => 'persiapan', 'started_at' => null]);
        $practicum->setRelation('dosens', collect([$lecturer]));
        $practicum->setRelation('dosen', $lecturer);
        $practicum->setRelation('koordinator', $student);
        $practicum->setRelation('matkul', null);
        $periods = collect(['koor', 'asprak', 'praktikan'])->mapWithKeys(function ($kind, $index) use ($practicum, $lecturer) {
            $period = new PeriodePendaftaran(['praktikum_id' => $practicum->id, 'jenis' => $kind, 'judul' => 'Pendaftaran '.$kind.' dengan judul yang panjang', 'nama' => 'Periode Semester Ganjil', 'deskripsi' => str_repeat('Informasi pendaftaran dan persyaratan tetap dapat dibaca. ', 4), 'dibuka_pada' => now()->subDay(), 'ditutup_pada' => now()->addWeek(), 'is_aktif' => true]);
            $period->id = $index + 1;
            $period->setRelation('dibukaOleh', $lecturer);
            DB::table('eo_prak_periode_pendaftaran')->insert(['id' => $period->id, 'praktikum_id' => $practicum->id, 'jenis' => $kind, 'is_aktif' => true]);

            return [$kind => $period];
        });
        $registrations = [];
        foreach (['koor' => PendaftaranKoordinator::class, 'asprak' => PendaftaranAsprak::class, 'praktikan' => PendaftaranPraktikan::class] as $kind => $class) {
            $registration = new $class;
            $registration->forceFill(['id' => 1, 'praktikum_id' => $practicum->id, 'user_id' => $student->id, 'status' => 'pending', 'status_dosen' => 'disetujui', 'status_koor' => 'disetujui', 'ipk' => 3.75, 'motivasi' => str_repeat('Motivasi mahasiswa dengan informasi yang lengkap. ', 6), 'jadwal' => 'Senin dan Selasa', 'created_at' => now(), 'jawaban_kuis' => []]);
            $registration->setRelation('user', $student)->setRelation('praktikum', $practicum)->setRelation('direviewOleh', null)->setRelation('periode', $periods[$kind]);
            $registrations[$kind] = $registration;
        }
        $participants = collect([1, 2])->map(function ($number) use ($student, $practicum) {
            $participant = new DaftarPraktikan(['praktikum_id' => $practicum->id, 'user_id' => $student->id, 'kelompok' => (string) $number, 'shift' => (string) $number]);
            $participant->id = '0199f002-0000-7000-8000-00000000000'.$number;
            $participant->setRelation('user', $student)->setRelation('praktikum', $practicum);

            return $participant;
        });
        $assistant = new AsprakPraktikum(['praktikum_id' => $practicum->id, 'user_id' => $student->id, 'role' => 'asprak']);
        $assistant->id = 1;
        $assistant->setRelation('user', $student)->setRelation('praktikum', $practicum)->setRelation('modulAsprak', collect());
        $page = fn ($items) => new LengthAwarePaginator($items, 91, 10, 1, ['path' => '/fixture', 'pageName' => 'page']);
        $common = [
            'praktikum' => $practicum, 'praktikumList' => collect([$practicum]), 'praktikumId' => $practicum->id,
            'praktikans' => $page($participants), 'praktikansSemua' => $participants,
            'praktikanList' => $page($participants),
            'praktikansSemuaJSON' => $participants->map(fn ($p) => ['id' => $p->id, 'nama' => $student->name, 'nim' => '21120124000001', 'inisial' => 'MU', 'kel' => $p->kelompok, 'shift' => $p->shift]),
            'draftGroups' => collect([['name' => '1', 'shift' => '1'], ['name' => '2', 'shift' => '2']]),
            'draftErrors' => [], 'hasDraft' => false, 'groupingLocked' => false, 'search' => '',
            'asprak' => $assistant, 'aspraks' => $page(collect([$assistant])), 'terdaftarDi' => $practicum,
            'mahasiswas' => collect([$student]), 'mahasiswaList' => collect([$student]), 'koordinator' => $student,
            'periodeAktif' => $periods['koor'], 'periodeTabel' => $periods['koor'], 'periodeList' => collect([$periods['koor']]),
            'praktikumDenganPeriode' => collect([$practicum]), 'praktikumBuka' => collect([$practicum]),
            'pendaftaranAsprakByPraktikum' => collect(), 'pendaftaranKoorByPraktikum' => collect(), 'rolesByPraktikum' => collect(),
            'pendaftaranByPraktikum' => collect(), 'pendaftaranTerakhirByPraktikum' => collect(), 'pendaftaranSaya' => collect(),
            'namaBerkasTambahan' => collect(), 'koorPendaftaran' => null, 'periode' => $periods['koor'],
            'riwayat' => collect(), 'periodeByPraktikum' => collect([$practicum->id => $periods['praktikan']]), 'activePraktikum' => $practicum, 'classmates' => $participants,
            'sudahJadiAsprak' => false, 'sudahJadiKoor' => false, 'selectedPraktikumId' => $practicum->id, 'selectedPraktikum' => $practicum,
            'existingAsprak' => null, 'existingKoor' => null,
            'praktikums' => $page(collect([$practicum])), 'anggota' => collect([$assistant]),
            'mahasiswaOptions' => collect([['value' => (string) $student->id, 'label' => $student->name.' - 21120124000001']]), 'staffingAssignments' => collect(),
        ];
        $cases = [
            ['admin-koor', 'admin_praktikum', 'admin.pendaftaran-koor.index', 'admin.pendaftaran-koor', 'koor'],
            ['admin-asprak', 'admin_praktikum', 'admin.pendaftaran-asprak.index', 'admin.pendaftaran-asprak', 'asprak'],
            ['admin-praktikan-review', 'admin_praktikum', 'admin.pendaftaran-praktikan.index', 'admin.pendaftaran-praktikan', 'praktikan'],
            ['admin-participants', 'admin_praktikum', 'admin.daftar-praktikan.index', 'admin.daftar-praktikan', null],
            ['admin-assistants', 'admin_praktikum', 'admin.asprak.index', 'admin.asprak', null],
            ['dosen-koor', 'dosen', 'dosen.pendaftaran-koor.index', 'dosen.pendaftaran-koor', 'koor'],
            ['dosen-participants', 'dosen', 'dosen.daftar-praktikan.index', 'dosen.daftar-praktikan', null],
            ['dosen-assistants', 'dosen', 'dosen.asprak.index', 'dosen.asprak', null],
            ['koor-asprak', 'koor_prak', 'koor.pendaftaran-asprak.index', 'koordinator.pendaftaran-asprak', 'asprak'],
            ['koor-praktikan', 'koor_prak', 'koor.pendaftaran-praktikan.index', 'koordinator.pendaftaran-praktikan', 'praktikan'],
            ['koor-groups', 'koor_prak', 'koor.praktikan.index', 'koordinator.daftar-praktikan', null],
            ['asprak-participants', 'asprak', 'asprak.daftar-praktikan.index', 'asprak.daftar-praktikan', null],
            ['mahasiswa-participants', 'mahasiswa', 'mahasiswa.daftar-praktikan.index', 'mahasiswa.daftar-praktikan', null],
            ['mahasiswa-register', 'mahasiswa', 'mahasiswa.daftar-asprak.index', 'mahasiswa.daftar-asprak', null],
            ['mahasiswa-praktikan', 'mahasiswa', 'mahasiswa.pendaftaran-praktikan.index', 'mahasiswa.pendaftaran-praktikan', null],
            ['cerc-staffing', 'koordinator_cerc', 'cerc.kelola-role.index', 'cerc.staffing-index', null],
            ['cerc-staffing-detail', 'koordinator_cerc', 'cerc.kelola-role.index', 'cerc.staffing-detail', null],
            ['admin-koor-empty', 'admin_praktikum', 'admin.pendaftaran-koor.index', 'admin.pendaftaran-koor', 'koor'],
            ['mahasiswa-register-empty', 'mahasiswa', 'mahasiswa.daftar-asprak.index', 'mahasiswa.daftar-asprak', null],
        ];
        foreach (['superadmin', 'admin_praktikum'] as $role) {
            foreach (['koor', 'asprak', 'praktikan'] as $kind) {
                $cases[] = [$role.'-detail-'.$kind, $role, 'admin.pendaftaran.show', 'admin.pendaftaran-detail', $kind];
            }
        }
        foreach (['wait', 'result'] as $state) {
            $cases[] = ['mahasiswa-register-'.$state, 'mahasiswa', 'mahasiswa.daftar-asprak.index', 'mahasiswa.daftar-asprak', null];
        }
        $export = getenv('PRACTICUM_ENROLLMENT_FIXTURES');
        if ($export && ! is_dir($export)) {
            mkdir($export, 0700, true);
        }
        $manifest = [];
        if ($selectedCases = getenv('PRACTICUM_ENROLLMENT_CASES')) {
            $cases = array_values(array_filter($cases, fn ($case) => in_array($case[0], explode(',', $selectedCases), true)));
        }
        $actors = [];
        foreach ($cases as [$slug,$role,$route,$view,$kind]) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
            if (! isset($actors[$role])) {
                $actors[$role] = User::factory()->create(['name' => 'Pengguna Uji '.$role, 'email' => 'ui-'.$role.'@example.test']);
                $actors[$role]->assignRole($role);
            }
            $actor = $actors[$role];
            $this->actingAs($actor);
            $route = Route::getRoutes()->getByName('eoffice.manprak.'.$route);
            $this->assertNotNull($route, $slug);
            $request = Request::create('/fixture/'.$slug);
            $route = clone $route;
            $route->bind($request);
            $request->setUserResolver(fn () => $actor);
            $request->setRouteResolver(fn () => $route);
            app()->instance('request', $request);
            $data = $common;
            $data['pendaftaran'] = $page(collect([$registrations[$kind ?? 'koor']]));
            if (str_starts_with($slug, 'mahasiswa-register')) {
                $data['periodeAktif'] = [$practicum->id => ['koor' => $periods['koor'], 'asprak' => $periods['asprak']]];
            }
            if ($slug === 'mahasiswa-praktikan') {
                $data['periodeAktif'] = collect([$practicum->id => $periods['praktikan']]);
            }
            if (in_array($slug, ['mahasiswa-register-wait', 'mahasiswa-register-result'], true)) {
                $accepted = $slug === 'mahasiswa-register-result';
                DB::table('eo_prak_pendaftaran_koordinator')->delete();
                DB::table('eo_prak_pendaftaran_koordinator')->insert([
                    'id' => 1, 'praktikum_id' => $practicum->id, 'user_id' => $actor->id,
                    'status' => $accepted ? 'approved' : 'pending', 'status_dosen' => 'menunggu',
                ]);
                $window = clone $periods['koor'];
                if ($accepted) {
                    $window->is_aktif = false;
                    $window->ditutup_pada = now()->subMinute();
                }
                $data['periodeAktif'] = [$practicum->id => ['koor' => $window, 'asprak' => null]];
                $data['pendaftaranKoorByPraktikum'] = collect([$practicum->id => PendaftaranKoordinator::find(1)]);
            }
            if (str_ends_with($slug, '-empty')) {
                $data['pendaftaran'] = new LengthAwarePaginator([], 0, 10);
                $data['praktikumDenganPeriode'] = collect();
            }
            if (str_contains($slug, 'detail-')) {
                $data = array_merge($data, ['registration' => $registrations[$kind], 'type' => $kind, 'label' => ucfirst($kind), 'documents' => $kind === 'praktikan' ? ['irs_path' => 'Cetak IRS'] : ['transkrip_path' => 'Transkrip Nilai'], 'overrideAudit' => null, 'decisionAudit' => null, 'additionalDocumentRequired' => false]);
            }
            $html = view('eoffice::manajemen-praktikum.'.str_replace('.', '/', $view), $data)->render();
            $this->assertStringContainsString('practicum-responsive.css', $html, $slug);
            if (in_array($view, ['dosen.pendaftaran-koor', 'koordinator.pendaftaran-asprak'], true)) {
                $this->assertStringContainsString('Submit', $html);
                $this->assertStringContainsString($registrations[$kind]->created_at->format('d M Y, H:i'), $html);
                $this->assertStringContainsString('Hasil pengumuman anggota CERC (lengkap dengan bidangnya)', $html);
                $this->assertStringContainsString('name="periode_id"', $html);
                $this->assertStringContainsString('Edit Pendaftaran', $html);
                $this->assertStringContainsString('Simpan Perubahan', $html);
                $this->assertStringNotContainsString('Konfigurasi terkini', $html);
                $this->assertStringContainsString('Pendaftaran Dibuka', $html);
                $this->assertStringContainsString('mp-badge success sm', $html);
                $dom = new \DOMDocument;
                @$dom->loadHTML($html);
                $xpath = new \DOMXPath($dom);
                $forms = $xpath->query('//form[.//input[@name="periode_id"]]');
                $this->assertSame(1, $forms->length, $slug);
                $this->assertSame(1, $xpath->query('.//input[@name="ditutup_pada"]', $forms->item(0))->length, $slug);
                $this->assertSame(1, $xpath->query('./fieldset', $forms->item(0))->length, $slug);
                $this->assertSame(1, $xpath->query('./fieldset//textarea[@name="deskripsi"]', $forms->item(0))->length, $slug);
                $deleteId = $view === 'dosen.pendaftaran-koor' ? 'hapus-pendaftaran-koor' : 'hapus-pendaftaran-asprak';
                $this->assertSame(1, $xpath->query('.//button[@form="'.$deleteId.'"]', $forms->item(0))->length, $slug);
                $this->assertSame(1, $xpath->query('//form[@id="'.$deleteId.'"]')->length, $slug);
            }
            if ($export) {
                file_put_contents($export.'/'.$slug.'.html', $html);
            }
            $path = '/'.preg_replace('/\{[^}]+\}/', '1', str_replace('{type}', $kind ?? 'koor', $route->uri()));
            $manifest[] = ['slug' => $slug, 'role' => $role, 'view' => $view, 'route' => $route->getName(), 'path' => $path];
        }
        if ($export) {
            file_put_contents($export.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        }
    }
}
