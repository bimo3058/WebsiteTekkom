<?php

namespace Modules\EOffice\Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\EOffice\Models\PengajuanModul;
use Modules\EOffice\Models\Praktikum;
use Modules\EOffice\Services\PengajuanModulService;
use Tests\TestCase;

class PengajuanModulServiceTest extends TestCase
{
    private const PRAKTIKUM_ID = '0199f101-0000-7000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.modul_test' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::setDefaultConnection('modul_test');
        Schema::create('eo_prak_booking_meetings', function (Blueprint $table) {
            $table->id(); $table->uuid('praktikum_id'); $table->unsignedBigInteger('booking_id')->nullable(); $table->string('state');
        });
        Schema::create('eo_mr_peminjamans', function (Blueprint $table) {
            $table->id(); $table->string('status');
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('eo_prak_praktikum', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('nama');
            $table->unsignedBigInteger('matkul_id')->nullable();
            $table->unsignedBigInteger('koor_id')->nullable();
            $table->string('tahun_ajaran');
            $table->string('semester');
            $table->string('status')->default('aktif');
            $table->boolean('is_active')->default(true);
            $table->string('status_pelaksanaan')->default('persiapan');
            $table->timestamp('started_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('eo_prak_pengajuan_modul', function (Blueprint $table) {
            $table->id();
            $table->uuid('praktikum_id');
            $table->uuid('praktikum_sumber_id')->nullable();
            $table->unsignedInteger('versi');
            $table->string('status');
            $table->unsignedBigInteger('diajukan_oleh');
            $table->unsignedBigInteger('direview_oleh')->nullable();
            $table->text('catatan_pengajuan')->nullable();
            $table->text('catatan_reviewer')->nullable();
            $table->timestamp('diajukan_at')->nullable();
            $table->timestamp('direview_at')->nullable();
            $table->timestamps();
        });
        Schema::create('eo_prak_modul_praktikum', function (Blueprint $table) {
            $table->id();
            $table->uuid('praktikum_id');
            $table->unsignedBigInteger('modul_sumber_id')->nullable();
            $table->unsignedBigInteger('pengajuan_modul_id')->nullable();
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->unsignedInteger('urutan');
            $table->string('kode_modul')->nullable();
            $table->string('jadwal_minggu')->nullable();
            $table->timestamps();
        });
        Schema::create('eo_prak_pengajuan_modul_item', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('pengajuan_modul_id');
            $table->unsignedBigInteger('modul_sumber_id')->nullable();
            $table->string('aksi');
            $table->json('file_snapshot')->nullable();
            $table->string('nama_lama')->nullable();
            $table->unsignedInteger('urutan_lama')->nullable();
            $table->string('nama_baru')->nullable();
            $table->unsignedInteger('urutan_baru')->nullable();
            $table->timestamps();
        });

        Schema::create('eo_prak_materi_modul', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('modul_id'); $table->unsignedBigInteger('materi_sumber_id')->nullable();
            $table->unsignedBigInteger('user_id'); $table->string('judul'); $table->text('deskripsi')->nullable();
            $table->string('file_path')->nullable(); $table->string('tipe_file')->nullable(); $table->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Koordinator'],
            ['id' => 2, 'name' => 'Dosen'],
        ]);
        DB::table('eo_prak_praktikum')->insert([
            'id' => self::PRAKTIKUM_ID,
            'nama' => 'Praktikum Test',
            'matkul_id' => 10,
            'koor_id' => 1,
            'tahun_ajaran' => '2026/2027',
            'semester' => 'Ganjil',
        ]);
    }

    private function unchangedPreviousDraft(): PengajuanModul
    {
        $old=Praktikum::create(['nama'=>'Periode Lama','matkul_id'=>10,'tahun_ajaran'=>'2025/2026','semester'=>'Genap']);
        $old->modul()->create(['nama'=>'Modul Lama','urutan'=>1]);
        return (new PengajuanModulService)->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID),1);
    }

    public function test_unchanged_previous_modules_still_require_lecturer_review(): void
    {
        $draft = $this->unchangedPreviousDraft();
        try { (new PengajuanModulService)->pakaiModulTetap($draft, 1); $this->fail('Bypass accepted'); }
        catch (ValidationException) {
            $this->assertSame('draft', $draft->fresh()->status);
            $this->assertSame(0, Praktikum::findOrFail(self::PRAKTIKUM_ID)->modul()->count());
        }
    }

    public function test_previous_modules_cannot_bypass_review_after_modification(): void
    {
        $draft=$this->unchangedPreviousDraft();
        $draft->items()->first()->update(['nama_baru'=>'Diubah','aksi'=>'ubah']);
        try{(new PengajuanModulService)->pakaiModulTetap($draft,1);$this->fail('Modified draft accepted');}
        catch(ValidationException){$this->assertSame(0,Praktikum::findOrFail(self::PRAKTIKUM_ID)->modul()->count());}
    }

    public function test_previous_modules_are_locked_after_practicum_starts(): void
    {
        $draft=$this->unchangedPreviousDraft();
        Praktikum::whereKey(self::PRAKTIKUM_ID)->update(['started_at'=>now()]);
        $this->expectException(ValidationException::class);
        (new PengajuanModulService)->pakaiModulTetap($draft,1);
    }

    public function test_previous_modules_cannot_be_activated_by_another_coordinator(): void
    {
        $draft=$this->unchangedPreviousDraft();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        (new PengajuanModulService)->pakaiModulTetap($draft,2);
    }

    public function test_previous_modules_cannot_bypass_a_pending_lecturer_review(): void
    {
        $draft=$this->unchangedPreviousDraft();$draft->update(['status'=>'diajukan']);
        $this->expectException(ValidationException::class);
        (new PengajuanModulService)->pakaiModulTetap($draft,1);
    }

    public function test_previous_module_button_and_cerc_dashboard_templates_compile(): void
    {
        $source=file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/koordinator/modul.blade.php'));
        $this->assertStringNotContainsString('external_approval_confirmed',$source);
        $this->assertNotEmpty(token_get_all(app('blade.compiler')->compileString($source),TOKEN_PARSE));
        $dashboard=file_get_contents(base_path('Modules/EOffice/resources/views/manajemen-praktikum/cerc/dashboard.blade.php'));
        $this->assertStringNotContainsString('booking dibatalkan untuk jadwal hari ini',$dashboard);
    }

    public function test_memindahkan_modul_menggeser_urutan_lain_dan_merapikan_penghapusan(): void
    {
        $service = new PengajuanModulService;
        $pengajuan = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $a = $pengajuan->items()->create(['aksi' => 'tambah', 'file_snapshot' => [], 'nama_baru' => 'A', 'urutan_baru' => 1]);
        $b = $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'B', 'urutan_baru' => 2]);
        $c = $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'C', 'urutan_baru' => 3]);
        $service->susunUrutan($pengajuan, $c, 1);
        $this->assertSame(['C', 'A', 'B'], $pengajuan->items()->pluck('nama_baru')->all());
        $this->assertSame([1, 2, 3], $pengajuan->items()->pluck('urutan_baru')->map(fn ($n) => (int) $n)->all());
        $service->susunUrutan($pengajuan, $c, 3);
        $this->assertSame(['A', 'B', 'C'], $pengajuan->items()->pluck('nama_baru')->all());
        $b->delete();
        $service->susunUrutan($pengajuan);
        $this->assertSame([1, 2], $pengajuan->items()->pluck('urutan_baru')->map(fn ($n) => (int) $n)->all());
        $inserted = $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'Baru', 'urutan_baru' => 1]);
        $service->susunUrutan($pengajuan, $inserted, 1);
        $this->assertSame(['Baru', 'A', 'C'], $pengajuan->items()->pluck('nama_baru')->all());
    }

    public function test_penghapusan_modul_dengan_asisten_ditolak_dengan_petunjuk_dan_tanpa_perubahan(): void
    {
        Schema::create('eo_prak_modul_asprak', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('modul_id');
            $table->unsignedBigInteger('asprak_id');
        });
        $modul = \Modules\EOffice\Models\Modul::create(['praktikum_id' => self::PRAKTIKUM_ID, 'nama' => 'Modul lama', 'urutan' => 1]);
        DB::table('eo_prak_modul_asprak')->insert(['modul_id' => $modul->id, 'asprak_id' => 1]);
        $service = new PengajuanModulService;
        $pengajuan = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $pengajuan->items()->first()->update(['aksi' => 'hapus', 'nama_baru' => null, 'urutan_baru' => null]);
        $pengajuan->update(['status' => 'diajukan']);
        $this->assertStringContainsString('Hapus atau pindahkan penugasan', $service->hambatanPenghapusan($pengajuan)[0]);
        try {
            $service->setujui($pengajuan, 2, null);
            $this->fail('Persetujuan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Pembagian Modul ke Asisten', $exception->errors()['pengajuan'][0]);
        }
        $this->assertSame('diajukan', $pengajuan->fresh()->status);
        $this->assertDatabaseHas('eo_prak_modul_praktikum', ['id' => $modul->id]);
        $this->assertDatabaseHas('eo_prak_modul_asprak', ['modul_id' => $modul->id, 'asprak_id' => 1]);
        $pengajuan->update(['status' => 'dibatalkan']);
        $this->assertSame([], $service->hambatanPenghapusan($pengajuan));
    }

    public function test_existing_module_metadata_can_change_but_reordering_requires_cancellation(): void
    {
        $module = \Modules\EOffice\Models\Modul::create(['praktikum_id' => self::PRAKTIKUM_ID, 'nama' => 'Lama', 'urutan' => 1]);
        $other = \Modules\EOffice\Models\Modul::create(['praktikum_id' => self::PRAKTIKUM_ID, 'nama' => 'Kedua', 'urutan' => 2]);
        DB::table('eo_mr_peminjamans')->insert(['id' => 1, 'status' => 'disetujui']);
        DB::table('eo_prak_booking_meetings')->insert(['praktikum_id' => self::PRAKTIKUM_ID, 'booking_id' => 1, 'state' => 'approved']);
        $service = new PengajuanModulService;
        $pengajuan = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $pengajuan->items()->where('modul_sumber_id', $module->id)->update(['nama_baru' => 'Nama Baru']);
        $service->ajukan($pengajuan->fresh(), null);
        $service->setujui($pengajuan->fresh(), 2, null);
        $this->assertSame('Nama Baru', $module->fresh()->nama);
        $pengajuan = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $pengajuan->items()->where('modul_sumber_id', $module->id)->update(['urutan_baru' => 2]);
        $pengajuan->items()->where('modul_sumber_id', $other->id)->update(['urutan_baru' => 1]);
        $service->ajukan($pengajuan->fresh(), null);
        $this->expectException(ValidationException::class);
        $service->setujui($pengajuan->fresh(), 2, null);
    }

    public function test_module_structure_requires_cancelled_booking_before_approval(): void
    {
        $service = new PengajuanModulService;
        $pengajuan = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'Modul Baru', 'urutan_baru' => 1]);
        $service->ajukan($pengajuan->fresh(), null);
        DB::table('eo_mr_peminjamans')->insert(['id' => 1, 'status' => 'menunggu']);
        DB::table('eo_prak_booking_meetings')->insert(['praktikum_id' => self::PRAKTIKUM_ID, 'booking_id' => 1, 'state' => 'pending']);
        try {
            $service->setujui($pengajuan->fresh(), 2, null);
            $this->fail('Pending booking must block module structure changes.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('pengajuan', $exception->errors());
        }
        $this->assertDatabaseCount('eo_prak_modul_praktikum', 0);
        $this->assertSame('diajukan', $pengajuan->fresh()->status);
        DB::table('eo_mr_peminjamans')->where('id', 1)->update(['status' => 'dibatalkan']);
        $service->setujui($pengajuan->fresh(), 2, null);
        $this->assertDatabaseHas('eo_prak_modul_praktikum', ['nama' => 'Modul Baru']);
    }

    public function test_pengajuan_baru_tidak_mengubah_modul_sebelum_disetujui(): void
    {
        $service = new PengajuanModulService;
        $praktikum = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $pengajuan = $service->buatDraft($praktikum, 1);
        $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'Pengenalan', 'urutan_baru' => 1]);

        $service->ajukan($pengajuan->fresh(), 'Pengajuan awal');
        $this->assertDatabaseCount('eo_prak_modul_praktikum', 0);

        $service->setujui($pengajuan->fresh(), 2, null);

        $this->assertDatabaseHas('eo_prak_modul_praktikum', [
            'praktikum_id' => self::PRAKTIKUM_ID,
            'nama' => 'Pengenalan',
            'urutan' => 1,
        ]);
        $this->assertSame('siap_berjalan', Praktikum::findOrFail(self::PRAKTIKUM_ID)->status_pelaksanaan);
    }

    public function test_ready_practicum_can_draft_revision_before_first_attendance(): void
    {
        $praktikum = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $praktikum->update(['status_pelaksanaan' => 'siap_berjalan', 'started_at' => null]);
        $module = $praktikum->modul()->create(['nama' => 'Modul Aktif', 'urutan' => 1]);
        $draft = (new PengajuanModulService)->buatDraft($praktikum->fresh(), 1);
        $this->assertSame('draft', $draft->status);
        $this->assertSame($module->id, $draft->items->first()->modul_sumber_id);
        $this->assertSame([], $draft->items->first()->file_snapshot);
        $this->assertSame('Modul Aktif', $module->fresh()->nama);
        $this->assertSame('siap_berjalan', $praktikum->fresh()->status_pelaksanaan);
    }

    public function test_struktur_tidak_dapat_diajukan_setelah_praktikum_berjalan(): void
    {
        $service = new PengajuanModulService;
        $praktikum = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $pengajuan = $service->buatDraft($praktikum, 1);
        $pengajuan->items()->create(['aksi' => 'tambah', 'nama_baru' => 'Pengenalan', 'urutan_baru' => 1]);
        $praktikum->update(['status_pelaksanaan' => 'berjalan', 'started_at' => now()]);

        $this->expectException(ValidationException::class);
        $service->ajukan(PengajuanModul::findOrFail($pengajuan->id), null);
    }

    public function test_modul_periode_sebelumnya_menjadi_dasar_dan_satu_keputusan_bersifat_final(): void
    {
        $praktikumLamaId = '0199f101-0000-7000-8000-000000000099';
        DB::table('eo_prak_praktikum')->insert([
            'id' => $praktikumLamaId,
            'nama' => 'Praktikum Lama',
            'matkul_id' => 10,
            'koor_id' => 1,
            'tahun_ajaran' => '2025/2026',
            'semester' => 'Genap',
        ]);
        $modulLamaId = DB::table('eo_prak_modul_praktikum')->insertGetId([
            'praktikum_id' => $praktikumLamaId,
            'nama' => 'Routing Dasar',
            'urutan' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = new PengajuanModulService;
        $praktikum = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $pengajuan = $service->buatDraft($praktikum, 1);
        $item = $pengajuan->items()->firstOrFail();

        $this->assertSame($modulLamaId, $item->modul_sumber_id);
        $item->update(['aksi' => 'ubah', 'nama_baru' => 'Routing Statis']);
        $service->ajukan($pengajuan->fresh(), null);
        $service->setujui($pengajuan->fresh(), 2, 'Disetujui');

        $this->assertDatabaseHas('eo_prak_modul_praktikum', [
            'praktikum_id' => self::PRAKTIKUM_ID,
            'modul_sumber_id' => $modulLamaId,
            'nama' => 'Routing Statis',
        ]);

        $this->expectException(ValidationException::class);
        $service->setujui($pengajuan->fresh(), 1, null);
    }

    private function draftWithPreviousFile(bool $legacySnapshot = false): PengajuanModul
    {
        $old = Praktikum::create(['nama' => 'Arsip', 'matkul_id' => 10, 'koor_id' => 99, 'tahun_ajaran' => '2025/2026', 'semester' => 'Genap']);
        $module = $old->modul()->create(['nama' => 'Modul Arsip', 'urutan' => 1]);
        $module->materi()->create(['user_id' => 2, 'judul' => 'PDF Arsip', 'file_path' => 'materi-modul/old.pdf', 'tipe_file' => 'application/pdf']);
        $draft = (new PengajuanModulService)->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        if ($legacySnapshot) {
            $material = $module->materi()->firstOrFail();
            $draft->items()->firstOrFail()->update(['file_snapshot' => [['materi_sumber_id' => $material->id, 'user_id' => 2, 'judul' => 'PDF Arsip', 'file_path' => 'materi-modul/old.pdf', 'tipe_file' => 'application/pdf', 'removed' => false]]]);
        }
        return $draft->fresh('items');
    }

    public function test_title_only_proposal_does_not_copy_previous_materials(): void
    {
        $draft = $this->draftWithPreviousFile();
        $this->assertSame([], $draft->items->first()->file_snapshot);
        $service = new PengajuanModulService;
        $service->ajukan($draft, null);
        $service->setujui($draft->fresh(), 2, null);
        $module = Praktikum::find(self::PRAKTIKUM_ID)->modul()->firstOrFail();
        $this->assertSame('Modul Arsip', $module->nama);
        $this->assertCount(0, $module->materi);
        $this->assertSame(1, \Modules\EOffice\Models\MateriModul::count());
    }

    public function test_autosave_preserves_typed_order_and_submission_rejects_gaps(): void
    {
        $service = new PengajuanModulService;
        $draft = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $item = $draft->items()->create(['aksi' => 'tambah', 'nama_baru' => 'Awal', 'urutan_baru' => 1]);
        $request = $this->fileRequest(['nama' => 'Judul otomatis', 'urutan' => 3]);
        $request->headers->set('Accept', 'application/json');
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Koordinator\PengajuanModulController($service, new \Modules\EOffice\Services\NotifikasiService);
        $response = $controller->updateItem($request, $item);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Judul otomatis', $item->fresh()->nama_baru);
        $this->assertSame(3, (int) $item->fresh()->urutan_baru);
        try {
            $service->ajukan($draft->fresh(), null);
            $this->fail('Urutan berlompatan diterima.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pengajuan', $e->errors());
            $this->assertSame('draft', $draft->fresh()->status);
        }
        $request = $this->fileRequest(['nama' => 'Judul otomatis', 'urutan' => 1]);
        $request->headers->set('Accept', 'application/json');
        $controller->updateItem($request, $item->fresh());
        $service->ajukan($draft->fresh(), null);
        $this->assertSame('diajukan', $draft->fresh()->status);
    }

    public function test_proposal_rejects_duplicate_orders(): void
    {
        $service = new PengajuanModulService;
        $draft = $service->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        foreach (['A', 'B'] as $name) $draft->items()->create(['aksi' => 'tambah', 'nama_baru' => $name, 'urutan_baru' => 1]);
        $this->expectException(ValidationException::class);
        $service->ajukan($draft->fresh(), null);
    }

    public function test_draft_delete_action_has_visible_label_and_external_form(): void
    {
        $draft = $this->draftWithPreviousFile();
        $this->fileRequest();
        $source = file_get_contents(module_path('EOffice', 'resources/views/manajemen-praktikum/koordinator/modul.blade.php'));
        preg_match('~<form id="delete-item-form-.*?</x-eoffice::manajemen-praktikum.ui.action-menu>~s', $source, $match);
        $this->assertNotEmpty($match);
        $html = \Illuminate\Support\Facades\Blade::render($match[0], ['item' => $draft->items->first()]);
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $button = $xpath->query('//button[@title="Hapus Modul"]')->item(0);
        $this->assertNotNull($button);
        $this->assertSame('Hapus Modul', trim($button->textContent));
        $this->assertFalse($button->hasAttribute('disabled'));
        $formId = $button->getAttribute('form');
        $this->assertSame(1, $xpath->query('//form[@id="'.$formId.'"]//input[@name="_method" and @value="DELETE"]')->length);
        $this->assertSame(0, $xpath->query('//template//form[@id="'.$formId.'"]')->length);
    }

    public function test_coordinator_can_delete_new_draft_module_and_remaining_order_is_reindexed(): void
    {
        $draft = (new PengajuanModulService)->buatDraft(Praktikum::findOrFail(self::PRAKTIKUM_ID), 1);
        $first = $draft->items()->create(['aksi' => 'tambah', 'nama_baru' => 'A', 'urutan_baru' => 1]);
        $draft->items()->create(['aksi' => 'tambah', 'nama_baru' => 'B', 'urutan_baru' => 2]);
        $this->fileRequest();
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Koordinator\PengajuanModulController(new PengajuanModulService, new \Modules\EOffice\Services\NotifikasiService);
        $controller->destroyItem($first);
        $this->assertNull($first->fresh());
        $this->assertSame(['B'], $draft->items()->pluck('nama_baru')->all());
        $this->assertSame(1, (int) $draft->items()->first()->urutan_baru);
    }

    public function test_deleting_existing_module_from_draft_does_not_delete_source_module(): void
    {
        $draft = $this->draftWithPreviousFile();
        $item = $draft->items->first();
        $sourceId = $item->modul_sumber_id;
        $this->fileRequest();
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\Koordinator\PengajuanModulController(new PengajuanModulService, new \Modules\EOffice\Services\NotifikasiService);
        $controller->destroyItem($item);
        $this->assertSame('hapus', $item->fresh()->aksi);
        $this->assertNotNull(\Modules\EOffice\Models\Modul::find($sourceId));
    }

    public function test_title_only_approval_ignores_legacy_file_changes_and_preserves_active_material(): void
    {
        $practicum = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $module = $practicum->modul()->create(['nama' => 'Lama', 'urutan' => 1]);
        $material = $module->materi()->create(['user_id' => 2, 'judul' => 'Materi Aktif', 'file_path' => 'materi-modul/active.pdf', 'tipe_file' => 'application/pdf']);
        $service = new PengajuanModulService;
        $draft = $service->buatDraft($practicum, 1);
        $draft->items->first()->update(['nama_baru' => 'Judul Baru', 'file_snapshot' => [
            ['materi_sumber_id' => $material->id, 'removed' => true],
            ['user_id' => 1, 'judul' => 'Berkas Draft Lama', 'file_path' => 'materi-modul/legacy.pdf'],
        ]]);
        $service->ajukan($draft->fresh(), null);
        $service->setujui($draft->fresh(), 2, null);
        $this->assertSame('Judul Baru', $module->fresh()->nama);
        $this->assertSame('materi-modul/active.pdf', $material->fresh()->file_path);
        $this->assertSame(1, $module->materi()->count());
    }

    public function test_proposal_upload_routes_are_retired_and_controller_cannot_upload(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('eoffice.manprak.module-draft-files.store'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('eoffice.manprak.module-draft-files.destroy'));
        foreach (['koordinator', 'dosen'] as $role) {
            $source = file_get_contents(module_path('EOffice', 'resources/views/manajemen-praktikum/'.$role.'/modul.blade.php'));
            $this->assertStringNotContainsString('ui.module-draft-files', $source);
        }
        $storage = $this->mock(\App\Services\SupabaseStorage::class);
        $storage->shouldNotReceive('upload');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->expectExceptionCode(0);
        try {
            (new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\ModuleDraftFileController)->store(\Illuminate\Http\Request::create('/', 'POST'), new \Modules\EOffice\Models\PengajuanModulItem, $storage);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(410, $e->getStatusCode());
            throw $e;
        }
    }

    private function fileRequest(array $data = []): \Illuminate\Http\Request
    {
        $user = (new \App\Models\User)->forceFill(['id' => 1, 'name' => 'Koor baru']);
        $user->setRelation('roles', collect());
        $this->actingAs($user);
        $request = \Illuminate\Http\Request::create('/module-draft-files', 'POST', $data);
        $request->setUserResolver(fn () => $user);
        $request->setLaravelSession(app('session.store'));
        app()->instance('request', $request);
        return $request;
    }




    public function test_new_coordinator_can_access_prior_course_history_but_not_another_course(): void
    {
        $draft = $this->draftWithPreviousFile();
        $request = $this->fileRequest();
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\ModuleHistoryController;
        $target = Praktikum::findOrFail(self::PRAKTIKUM_ID);
        $source = $draft->praktikumSumber;
        $view = $controller->show($request, $target, $source);
        $this->assertSame($source->id, $view->getData()['source']->id);
        $source->update(['matkul_id' => 999]);
        try { $controller->show($request, $target, $source); $this->fail('Cross-course history exposed'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
    }

    public function test_draft_download_checks_authority_and_rejects_unsafe_paths_without_storage_access(): void
    {
        $draft = $this->draftWithPreviousFile(true); $item = $draft->items()->firstOrFail();
        $request = $this->fileRequest();
        $storage = \Mockery::mock(\App\Services\SupabaseStorage::class);
        $storage->shouldReceive('download')->once()->with('materi-modul/old.pdf', 'eoffice')->andReturn(['content' => '%PDF-1.4 fixture']);
        $controller = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\ModuleDraftFileController;
        $this->assertSame(200, $controller->show($request, $item, 0, $storage)->getStatusCode());
        $files = $item->file_snapshot; $files[0]['file_path'] = '../secret'; $item->update(['file_snapshot' => $files]);
        try { $controller->show($request, $item->fresh(), 0, $storage); $this->fail('Unsafe path accepted'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(404, $e->getStatusCode()); }
    }

    public function test_title_only_legacy_draft_can_be_submitted_without_file_snapshot(): void
    {
        $draft = $this->draftWithPreviousFile();
        $draft->items()->firstOrFail()->update(['file_snapshot' => null]);
        (new PengajuanModulService)->ajukan($draft->fresh(), null);
        $this->assertSame('diajukan', $draft->fresh()->status);
    }





    public function test_new_lecturer_reads_previous_files_and_history_without_old_assignment_but_cannot_edit_draft(): void
    {
        $draft = $this->draftWithPreviousFile(true);
        Schema::create('eo_prak_praktikum_dosen', function (Blueprint $t) { $t->uuid('praktikum_id'); $t->integer('dosen_id'); });
        DB::table('users')->insert(['id' => 3, 'name' => 'Dosen Baru']);
        DB::table('eo_prak_praktikum_dosen')->insert(['praktikum_id' => self::PRAKTIKUM_ID, 'dosen_id' => 3]);
        $source = $draft->praktikumSumber;
        $source->pengajuanModul()->create(['versi' => 1, 'status' => 'disetujui', 'diajukan_oleh' => 2, 'direview_oleh' => 2]);
        $request = $this->fileRequest();
        $lecturer = (new \App\Models\User)->forceFill(['id' => 3, 'name' => 'Dosen Baru']);
        $lecturer->setRelation('roles', collect());
        $request->setUserResolver(fn () => $lecturer);
        $view = (new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\ModuleHistoryController)->show($request, Praktikum::find(self::PRAKTIKUM_ID), $source);
        $this->assertSame(2, (int) $view->getData()['source']->pengajuanModul->first()->direview_oleh);
        $this->assertSame(2, (int) $view->getData()['source']->modul->first()->materi->first()->user_id);
        $storage = \Mockery::mock(\App\Services\SupabaseStorage::class);
        $storage->shouldReceive('download')->once()->andReturn(['content' => '%PDF-1.4 fixture']);
        $files = new \Modules\EOffice\Http\Controllers\ManajemenPraktikum\ModuleDraftFileController;
        $this->assertSame(200, $files->show($request, $draft->items->first(), 0, $storage)->getStatusCode());
        try { $files->destroy($request, $draft->items->first(), 0); $this->fail('Lecturer edited coordinator draft'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) { $this->assertSame(410, $e->getStatusCode()); }
    }


    public function test_title_only_submitted_draft_without_snapshot_can_be_approved(): void
    {
        $draft = $this->draftWithPreviousFile();
        $draft->items()->firstOrFail()->update(['file_snapshot' => null]);
        $draft->update(['status' => 'diajukan']);
        (new PengajuanModulService)->setujui($draft->fresh(), 2, null);
        $this->assertSame('disetujui', $draft->fresh()->status);
        $this->assertSame(1, Praktikum::find(self::PRAKTIKUM_ID)->modul()->count());
        $this->assertSame(0, Praktikum::find(self::PRAKTIKUM_ID)->modul()->first()->materi()->count());
    }


    public function test_missing_snapshot_attribute_renders_notice_in_strict_mode_without_file_actions(): void
    {
        $draft = $this->draftWithPreviousFile();
        $item = $draft->items()->firstOrFail();
        $attributes = $item->getAttributes();
        unset($attributes['file_snapshot']);
        $item->setRawAttributes($attributes, true);
        $previous = \Illuminate\Database\Eloquent\Model::preventsAccessingMissingAttributes();
        \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes(true);
        try {
            $html = \Illuminate\Support\Facades\Blade::render(
                '<x-eoffice::manajemen-praktikum.ui.module-draft-files :item="$item" :editable="true" />',
                ['item' => $item]
            );
            $this->assertStringContainsString(\Modules\EOffice\Models\PengajuanModulItem::SNAPSHOT_UNAVAILABLE, $html);
            $this->assertStringNotContainsString('Tambah file modul', $html);
            $this->assertStringNotContainsString('multipart/form-data', $html);
        } finally {
            \Illuminate\Database\Eloquent\Model::preventAccessingMissingAttributes($previous);
        }
    }

    public function test_null_snapshot_is_distinguished_from_a_missing_attribute(): void
    {
        $draft = $this->draftWithPreviousFile();
        $item = $draft->items()->firstOrFail();
        $item->file_snapshot = null;
        $this->assertTrue($item->hasFileSnapshotAttribute());
        $html = \Illuminate\Support\Facades\Blade::render(
            '<x-eoffice::manajemen-praktikum.ui.module-draft-files :item="$item" :editable="true" />',
            ['item' => $item]
        );
        $this->assertStringContainsString('Draft lama belum memiliki snapshot file', $html);
        $this->assertStringNotContainsString(\Modules\EOffice\Models\PengajuanModulItem::SNAPSHOT_UNAVAILABLE, $html);
    }

    public function test_missing_snapshot_schema_blocks_draft_operations_without_partial_changes(): void
    {
        $draft = $this->draftWithPreviousFile();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::table('eo_prak_pengajuan_modul_item', fn (Blueprint $table) => $table->dropColumn('file_snapshot'));
        $service = new PengajuanModulService;
        $before = [PengajuanModul::count(), $draft->items()->count(), \Modules\EOffice\Models\Modul::count()];
        foreach ([
            fn () => $service->buatDraft(Praktikum::find(self::PRAKTIKUM_ID), 1),
            fn () => $service->susunUrutan($draft),
            fn () => $service->ajukan($draft, null),
            fn () => $service->setujui($draft, 2, null),
        ] as $operation) {
            try { $operation(); $this->fail('Missing schema accepted'); }
            catch (ValidationException $e) {
                $this->assertSame(\Modules\EOffice\Models\PengajuanModulItem::SNAPSHOT_UNAVAILABLE, $e->errors()['pengajuan'][0]);
            }
        }
        $this->assertSame($before, [PengajuanModul::count(), $draft->items()->count(), \Modules\EOffice\Models\Modul::count()]);
        $this->assertSame('draft', $draft->fresh()->status);
    }

}
