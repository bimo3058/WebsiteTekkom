<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\BankSoal\Http\Controllers\BS\DashboardController;
use Modules\BankSoal\Http\Controllers\BS\Admin\CplController;
use Modules\BankSoal\Http\Controllers\BS\Admin\MataKuliahController;
use Modules\BankSoal\Http\Controllers\BS\Admin\PemetaanController;
use Modules\BankSoal\Http\Controllers\RPS\Dosen\RpsController as DosenRpsController;
use Modules\BankSoal\Http\Controllers\RPS\Gpm\RpsController as GpmRpsController;
use Modules\BankSoal\Http\Controllers\RPS\Admin\RpsController as AdminRpsController;
use Modules\BankSoal\Http\Controllers\RPS\Gpm\TemplateRpsController;
use Modules\BankSoal\Http\Controllers\BS\BankSoalController;
use Modules\BankSoal\Http\Controllers\BS\Dosen\ArsipSoalController;
use Modules\BankSoal\Http\Controllers\BS\Dosen\BlindReviewController;
use Modules\BankSoal\Http\Controllers\BS\GPM\ValidasiBankSoalController;
use Modules\BankSoal\Http\Controllers\BS\GPM\RiwayatValidasiController;
use Modules\BankSoal\Http\Controllers\RPS\Gpm\PeriodeRpsController;
use Modules\BankSoal\Http\Controllers\Komprehensif\AdminCbtController;
use Modules\BankSoal\Http\Controllers\Komprehensif\AktivasiSesiController;
use Modules\BankSoal\Http\Controllers\Komprehensif\ImportController;
use Modules\BankSoal\Http\Controllers\Komprehensif\AlokasiSesiController;
use Modules\BankSoal\Http\Controllers\Komprehensif\CbtEngineController;
use Modules\BankSoal\Http\Controllers\Komprehensif\JadwalController;
use Modules\BankSoal\Http\Controllers\Komprehensif\MahasiswaController;
use Modules\BankSoal\Http\Controllers\Komprehensif\PendaftarAdminController;
use Modules\BankSoal\Http\Controllers\Komprehensif\PeriodeController;
use Modules\BankSoal\Http\Middleware\GpmSessionCheck;
use Modules\BankSoal\Http\Controllers\BS\GPM\ParameterController;

Route::middleware(['auth', 'module.active:bank_soal'])->prefix('api/v1/bank-soal')->group(function () {

    // -------------------------------------------------------------------------
    // PERMISSION: VIEW (Dashboard & List)
    // -------------------------------------------------------------------------
    Route::middleware(['permission:banksoal.view'])->group(function () {

        # Dashboard Utama
        Route::get('/dashboard', [DashboardController::class, 'index'])
            ->middleware('role:admin_banksoal|superadmin|dosen|gpm')
            ->name('banksoal.dashboard');

        Route::get('/gpm/notifications', [DashboardController::class, 'gpmNotifications'])
            ->middleware(['role:gpm', GpmSessionCheck::class])
            ->name('banksoal.gpm.notifications');

        Route::get('/dosen/notifications', [DashboardController::class, 'dosenNotifications'])
            ->middleware('role:dosen')
            ->name('banksoal.dosen.notifications');

        # Role Switcher
        Route::get('/switch-role/{role}', [DashboardController::class, 'switchRole'])
            ->name('banksoal.switch-role')
            ->middleware('role:dosen|gpm');

        # Admin Routes - Kontrol Umum
        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/kontrol-umum')->name('banksoal.admin.kontrol-umum.')->group(function () {
            Route::get('/mata-kuliah', [MataKuliahController::class, 'index'])->name('mata-kuliah');
            Route::get('/mata-kuliah/create', [MataKuliahController::class, 'create'])->name('mata-kuliah.create');
            Route::get('/mata-kuliah/{id}/edit', [MataKuliahController::class, 'edit'])->name('mata-kuliah.edit');
            Route::get('/cpl/create', [CplController::class, 'createCpl'])->name('cpl.create');
            Route::get('/cpl/{id}/edit', [CplController::class, 'editCpl'])->name('cpl.edit');
            Route::get('/pemetaan', [PemetaanController::class, 'index'])->name('pemetaan');
            Route::get('/pemetaan/mk-cpl/create', [PemetaanController::class, 'createMkCpl'])->name('pemetaan.mk-cpl.create');
            Route::get('/pemetaan/mk-dosen/create', [PemetaanController::class, 'createMkDosen'])->name('pemetaan.mk-dosen.create');
            Route::get('/pemetaan/mk-cpl/{mk_id}/edit', [PemetaanController::class, 'editMkCpl'])->name('pemetaan.mk-cpl.edit');
            Route::get('/pemetaan/mk-dosen/{mk_id}/edit', [PemetaanController::class, 'editMkDosen'])->name('pemetaan.mk-dosen.edit');
        });

        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin')->name('banksoal.api.v1.admin.')->group(function () {
            Route::get('/cpl', [CplController::class, 'listCpl'])->name('cpl.index');
            Route::get('/cpl/next-code', [CplController::class, 'nextCplCode'])->name('cpl.next-code');
            Route::get('/cpl/export-template', [CplController::class, 'exportCplTemplate'])->name('cpl.export-template');
            Route::post('/cpl/import', [CplController::class, 'importCpl'])->name('cpl.import');
            Route::get('/cpl/{id}', [CplController::class, 'showCpl'])->name('cpl.show');

            Route::get('/rps/approved', [AdminRpsController::class, 'listApproved'])->name('rps.approved.index');

            Route::post('/mata-kuliah/import', [MataKuliahController::class, 'import'])->name('mata-kuliah.import');
            Route::get('/mata-kuliah/export-template', [MataKuliahController::class, 'exportTemplate'])->name('mata-kuliah.export-template');
            Route::get('/pemetaan/options', [PemetaanController::class, 'options'])->name('pemetaan.options');
            Route::get('/pemetaan/mk-cpl', [PemetaanController::class, 'listMkCpl'])->name('pemetaan.mk-cpl.index');
            Route::get('/pemetaan/cpl-mk', [PemetaanController::class, 'listCplMk'])->name('pemetaan.cpl-mk.index');
            Route::get('/pemetaan/dosen-mk', [PemetaanController::class, 'listDosenMk'])->name('pemetaan.dosen-mk.index');
            Route::get('/pemetaan/dosen-by-dosen', [PemetaanController::class, 'listDosenByDosen'])->name('pemetaan.dosen-by-dosen.index');
            Route::get('/pemetaan/existing', [PemetaanController::class, 'getExistingMappings'])->name('pemetaan.existing');
        });

        # Admin Routes - Kontrol BankSoal
        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/kontrol-banksoal')->name('banksoal.admin.kontrol-banksoal.')->group(function () {
            Route::get('/rps', [AdminRpsController::class, 'index'])->name('rps');
            Route::get('/rps/{rpsId}/preview', [AdminRpsController::class, 'previewDokumen'])->name('rps.preview');
            Route::get('/rps/{rpsId}/download', [AdminRpsController::class, 'downloadDokumen'])->name('rps.download');
            Route::get('/soal', [\Modules\BankSoal\Http\Controllers\BS\Admin\ManajemenSoalController::class, 'index'])->name('soal');
            Route::get('/soal/{id}/cetak', [\Modules\BankSoal\Http\Controllers\BS\Admin\ManajemenSoalController::class, 'cetakDokumen'])->name('soal.cetak');
            Route::post('/soal/{id}/tandai-selesai', [\Modules\BankSoal\Http\Controllers\BS\Admin\ManajemenSoalController::class, 'tandaiSelesai'])->name('soal.tandai-selesai');
        });

        # RPS Routes - View Mode
        Route::prefix('rps')->name('banksoal.rps.')->group(function () {
            // RPS - Dosen
            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::get('/', [DosenRpsController::class, 'index'])->name('index');
                Route::get('/create', [DosenRpsController::class, 'create'])->name('create');
                Route::get('/preview/{rpsId}', [DosenRpsController::class, 'previewDokumen'])->name('preview');
                Route::get('/download/{rpsId}', [DosenRpsController::class, 'downloadDokumen'])->name('download');
                Route::get('/{rpsId}/edit', [DosenRpsController::class, 'edit'])->name('edit');
                Route::get('/{rpsId}/edit-modal', [DosenRpsController::class, 'editModal'])->name('edit-modal');
                Route::get('/mk', [DosenRpsController::class, 'getMkByDosen'])->name('mk');
                Route::get('/cpl/{mkId?}', [DosenRpsController::class, 'getCplByMk'])->name('cpl');
                Route::get('/cpmk', [DosenRpsController::class, 'getCpmkByCpl'])->name('cpmk');
                Route::get('/cpmk-by-rps/{rpsId}', [DosenRpsController::class, 'getCpmkByRps'])->name('cpmk-by-rps');
                Route::get('/dosen', [DosenRpsController::class, 'getDosenByMk'])->name('dosen');
                Route::get('/wizard-cache/{mkId}', [DosenRpsController::class, 'getWizardCache'])->name('get-wizard-cache');
                Route::get('/draft/{mkId}', [DosenRpsController::class, 'getDraft'])->name('get-draft');

                });
            // RPS - GPM
            Route::middleware(['role:gpm', GpmSessionCheck::class])->prefix('gpm')->name('gpm.')->group(function () {
                Route::get('/', [RiwayatValidasiController::class, 'index'])->name('index');
                Route::get('/validasi-rps', [GpmRpsController::class, 'validasiRps'])->name('validasi-rps');
                Route::get('/validasi-rps/review/{rpsId}', [GpmRpsController::class, 'validasiRpsReview'])->name('validasi-rps.review');
                Route::get('/validasi-rps/revisi/{rpsId}', [GpmRpsController::class, 'revisiRps'])->name('validasi-rps.revisi');
                Route::get('/validasi-rps/setuju/{rpsId}', [GpmRpsController::class, 'setujuRps'])->name('validasi-rps.setuju');
                Route::get('/validasi-rps/preview/{rpsId}', [GpmRpsController::class, 'previewDokumen'])->name('validasi-rps.preview');
                Route::get('/riwayat-validasi/rps', [RiwayatValidasiController::class, 'rps'])->name('riwayat-validasi.rps');
                Route::get('/periode-rps', [PeriodeRpsController::class, 'index'])->name('periode-rps.index');
                Route::get('/periode-rps/create', [PeriodeRpsController::class, 'create'])->name('periode-rps.create');

                // Delete routes for GPM
                Route::middleware('permission:banksoal.delete')->group(function () {
                    Route::delete('/periode-rps/{id}', [PeriodeRpsController::class, 'destroy'])->name('periode-rps.destroy');
                    Route::delete('/template-inactive', [TemplateRpsController::class, 'deleteInactive'])->name('template.delete-inactive');
                });
            });
            // RPS - Admin
            Route::middleware('role:admin_banksoal|superadmin')->prefix('admin')->name('admin.')->group(function () {
                Route::get('/', [AdminRpsController::class, 'index'])->name('index');
            });
        });

        # Bank Soal Pages - View Mode
        Route::prefix('soal')->name('banksoal.soal.')->group(function () {
            // Banksoal - Dosen
            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::post('/tarik-soal', [BankSoalController::class, 'ekstrak'])->name('ekstrak');
                Route::post('/cetak-ujian', [BankSoalController::class, 'cetakUjian'])->name('cetak-ujian');
                Route::post('/cetak-ujian-approved', [BankSoalController::class, 'cetakUjianApproved'])->name('cetak-ujian-approved');
                Route::get('/blind-review', [BlindReviewController::class, 'index'])->name('blind-review.index');
                Route::post('/blind-review/approve-all', [BlindReviewController::class, 'approveAll'])->name('blind-review.approve-all');
                Route::get('/get-by-mk/{mk_id}', [BankSoalController::class, 'getAvailableSoals'])->name('get-available-soals');
                Route::get('/export-csv', [BankSoalController::class, 'exportCsv'])->name('export-csv');
                Route::post('/import-csv', [BankSoalController::class, 'importCsv'])->name('import-csv');
                Route::post('/ajukan-semua', [BankSoalController::class, 'ajukanSemuaDraf'])->name('ajukan-semua');
                Route::get('/', [BankSoalController::class, 'index'])->name('index');
                Route::get('/create', [BankSoalController::class, 'create'])->name('create');
                Route::post('/store', [BankSoalController::class, 'store'])->name('store');
                Route::get('/{id}', [BankSoalController::class, 'show'])->name('show');
                Route::get('/{id}/edit', [BankSoalController::class, 'edit'])->name('edit');
                Route::put('/{id}', [BankSoalController::class, 'update'])->name('update');
            });

            // Banksoal - GPM
            Route::middleware(['role:gpm', GpmSessionCheck::class])->prefix('gpm')->name('gpm.')->group(function () {
                Route::get('/riwayat-validasi', [RiwayatValidasiController::class, 'index'])->name('riwayat-validasi');
                Route::get('/validasi-bank-soal', [ValidasiBankSoalController::class, 'index'])->name('validasi-bank-soal');
                Route::get('/validasi-bank-soal/review', [ValidasiBankSoalController::class, 'review'])->name('validasi-bank-soal.review');
                Route::get('/riwayat-validasi/bank-soal', [RiwayatValidasiController::class, 'bankSoal'])->name('riwayat-validasi.bank-soal');
                Route::get('/riwayat-validasi/bank-soal/{id}/detail', [RiwayatValidasiController::class, 'detailBankSoal'])->name('riwayat-validasi.bank-soal.detail');

                // Parameter Management - Moved to block below for consolidation

            });

            // Banksoal - Admin
            Route::get('/admin', fn() => view('banksoal::pages.bank-soal.Admin.index'))->name('admin.index')->middleware('role:admin_banksoal|superadmin');
        });

        # Arsip Routes - View Mode
        Route::prefix('arsip')->name('banksoal.arsip.')->group(function () {
            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::get('/', [ArsipSoalController::class, 'index'])->name('index');
                Route::get('/create', [ArsipSoalController::class, 'create'])->name('create');
                Route::get('/create-pdf', [ArsipSoalController::class, 'createPdf'])->name('create-pdf');
                Route::get('/create-csv', [ArsipSoalController::class, 'createCsv'])->name('create-csv');
                Route::get('/{id}', [ArsipSoalController::class, 'show'])->name('show');
                Route::get('/penarikan/{id}', [ArsipSoalController::class, 'showPenarikan'])->name('penarikan.show');
                Route::get('/penarikan/{id}/edit', [ArsipSoalController::class, 'editPenarikan'])->name('penarikan.edit');
                Route::put('/penarikan/{id}', [ArsipSoalController::class, 'convertPenarikan'])->name('penarikan.update');
                Route::delete('/penarikan/{id}', [ArsipSoalController::class, 'destroyPenarikan'])->name('penarikan.destroy');
                Route::delete('/{id}', [ArsipSoalController::class, 'destroy'])->name('destroy');
                Route::post('/upload/pdf', [ArsipSoalController::class, 'uploadPdf'])->name('upload-pdf');
                Route::post('/upload/csv', [ArsipSoalController::class, 'uploadCsv'])->name('upload-csv');
            });
            Route::get('/gpm', fn() => view('banksoal::pages.arsip.Gpm.index'))->name('gpm.index')->middleware('role:gpm');
            Route::get('/admin', fn() => view('banksoal::pages.arsip.Admin.index'))->name('admin.index')->middleware('role:admin_banksoal|superadmin');
        });
    });

    // -------------------------------------------------------------------------
    // PERMISSION: EDIT (Store, Update, Submit)
    // -------------------------------------------------------------------------
    Route::middleware(['permission:banksoal.edit'])->group(function () {

        // 0. Admin Mata Kuliah CRUD Routes
        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/api/mata-kuliah')->name('banksoal.api.v1.admin.mata-kuliah.')->group(function () {
            Route::get('/', [MataKuliahController::class, 'index'])->name('index');
            Route::post('/', [MataKuliahController::class, 'store'])->name('store');
            Route::get('/{id}', [MataKuliahController::class, 'show'])->name('show');
            Route::put('/{id}', [MataKuliahController::class, 'update'])->name('update');
            Route::patch('/{id}/toggle-active', [MataKuliahController::class, 'toggleActive'])->name('toggle-active');
            Route::post('/sync-semester', [MataKuliahController::class, 'syncSemester'])->name('sync-semester');
        });

        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/api')->name('banksoal.api.v1.admin.')->group(function () {
            Route::post('/cpl', [CplController::class, 'storeCpl'])->name('cpl.store');
            Route::put('/cpl/{id}', [CplController::class, 'updateCpl'])->name('cpl.update');
            Route::delete('/cpl/{id}', [CplController::class, 'destroyCpl'])->name('cpl.destroy');

            Route::post('/pemetaan/mk-cpl', [PemetaanController::class, 'storeMkCpl'])->name('pemetaan.mk-cpl.store');
            Route::post('/pemetaan/mk-cpl/sync', [PemetaanController::class, 'syncMkCpl'])->name('pemetaan.mk-cpl.sync');
            Route::post('/pemetaan/cpl-mk', [PemetaanController::class, 'storeCplMk'])->name('pemetaan.cpl-mk.store');
            Route::post('/pemetaan/cpl-mk/sync', [PemetaanController::class, 'syncCplMk'])->name('pemetaan.cpl-mk.sync');
            Route::post('/pemetaan/dosen-mk', [PemetaanController::class, 'storeDosenMk'])->name('pemetaan.dosen-mk.store');
            Route::post('/pemetaan/dosen-mk/sync', [PemetaanController::class, 'syncMkDosen'])->name('pemetaan.dosen-mk.sync');
            Route::post('/pemetaan/dosen-mk-by-dosen', [PemetaanController::class, 'storeDosenMkByDosen'])->name('pemetaan.dosen-mk-by-dosen.store');
            Route::post('/pemetaan/dosen-mk-by-dosen/sync', [PemetaanController::class, 'syncDosenMkByDosen'])->name('pemetaan.dosen-mk-by-dosen.sync');
        });

        // 1. Blok RPS
        Route::prefix('rps')->name('banksoal.rps.')->group(function () {
            // RPS - Dosen
            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::post('/submit',          [DosenRpsController::class, 'store'])->name('store');
                Route::post('/store-upload',    [DosenRpsController::class, 'storeUpload'])->name('store-upload');
                Route::post('/store-generator', [DosenRpsController::class, 'storeGenerator'])->name('store-generator');
                Route::post('/save-draft',      [DosenRpsController::class, 'saveDraft'])->name('save-draft');
                Route::put('/{rpsId}',          [DosenRpsController::class, 'update'])->name('update');
                Route::post('/wizard-cache', [DosenRpsController::class, 'saveWizardCache'])->name('wizard-cache');
                Route::post('/clear-wizard-cache', [DosenRpsController::class, 'clearWizardCache'])->name('clear-wizard-cache');
            });
            // RPS - GPM
            Route::middleware(['role:gpm', GpmSessionCheck::class])->prefix('gpm')->name('gpm.')->group(function () {
                Route::post('/validasi-rps/store', [GpmRpsController::class, 'storeValidasi'])->name('validasi-rps.store');
                Route::post('/periode-rps', [PeriodeRpsController::class, 'store'])->name('periode-rps.store');
                Route::put('/periode-rps/{id}', [PeriodeRpsController::class, 'update'])->name('periode-rps.update');
                Route::post('/periode-rps/open-session', [PeriodeRpsController::class, 'openSession'])->name('periode-rps.open-session');
                Route::post('/periode-rps/close-session', [PeriodeRpsController::class, 'closeSession'])->name('periode-rps.close-session');
                Route::post('/template', [TemplateRpsController::class, 'store'])->name('template.store');
            });
        });

        // 2. Blok Bank Soal
        Route::prefix('soal')->name('banksoal.soal.')->group(function () {
            // Bank Soal - GPM
            Route::middleware(['role:gpm', GpmSessionCheck::class])->prefix('gpm')->name('gpm.')->group(function () {
                Route::post('/validasi-bank-soal/store', [ValidasiBankSoalController::class, 'store'])->name('validasi-bank-soal.store');
                Route::put('/validasi-bank-soal/update/{id}', [ValidasiBankSoalController::class, 'update'])->name('validasi-bank-soal.update');

                // Parameter Management (Full CRUD)
                Route::prefix('parameter')->name('parameter.')->group(function () {
                    Route::get('/', [ParameterController::class, 'index'])->name('index');
                    Route::get('/create', [ParameterController::class, 'create'])->name('create');
                    Route::post('/', [ParameterController::class, 'store'])->name('store');
                    Route::get('/{id}', [ParameterController::class, 'show'])->name('show');
                    Route::get('/{id}/edit', [ParameterController::class, 'edit'])->name('edit');
                    Route::put('/{id}', [ParameterController::class, 'update'])->name('update');
                    Route::delete('/{id}', [ParameterController::class, 'destroy'])->name('destroy');
                    Route::post('/skor', [ParameterController::class, 'updateSkor'])->name('skor.update');
                });
            });

            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::post('/arsip-soal', [ArsipSoalController::class, 'storeFromEkstraksi'])->name('arsip-soal.store');
                Route::post('/blind-review/{item}/submit', [BlindReviewController::class, 'submit'])->name('blind-review.submit');
            });
        });
    });
    // -------------------------------------------------------------------------
    // PERMISSION: DELETE
    // -------------------------------------------------------------------------
    Route::middleware(['permission:banksoal.delete'])->group(function () {
        Route::delete('/destroy/{id}', [BankSoalController::class, 'destroy'])->name('banksoal.destroy');

        // Admin Mata Kuliah Delete Routes
        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/api/mata-kuliah')->name('banksoal.api.v1.admin.mata-kuliah.')->group(function () {
            Route::delete('/{id}', [MataKuliahController::class, 'destroy'])->name('destroy');
            Route::post('/bulk-delete', [MataKuliahController::class, 'bulkDelete'])->name('bulk-delete');
        });

        Route::middleware('role:admin_banksoal|superadmin')->prefix('admin/api')->name('banksoal.api.v1.admin.')->group(function () {
            Route::delete('/cpl/{id}', [CplController::class, 'destroyCpl'])->name('cpl.destroy');
            Route::delete('/pemetaan/mk-cpl', [PemetaanController::class, 'destroyMkCpl'])->name('pemetaan.mk-cpl.destroy');
            Route::delete('/pemetaan/mk-cpl/{mk_id}/all', [PemetaanController::class, 'destroyAllCplByMk'])->name('pemetaan.mk-cpl.destroy-all');
            Route::delete('/pemetaan/mk-cpl/bulk', [PemetaanController::class, 'bulkDestroyMkCpl'])->name('pemetaan.mk-cpl.bulk-destroy');

            Route::delete('/pemetaan/dosen-mk/{id}', [PemetaanController::class, 'destroyDosenMk'])->name('pemetaan.dosen-mk.destroy');
            Route::delete('/pemetaan/dosen-mk/{mk_id}/all', [PemetaanController::class, 'destroyAllDosenByMk'])->name('pemetaan.dosen-mk.destroy-all');
            Route::delete('/draft/{draftId}', [DosenRpsController::class, 'deleteDraft'])->name('delete-draft');
            Route::delete('/pemetaan/dosen-mk/bulk', [PemetaanController::class, 'bulkDestroyDosenMk'])->name('pemetaan.dosen-mk.bulk-destroy');
        });

        // RPS Dosen Delete
        // Catatan: route penghapusan RPS yang sudah diajukan sudah dihilangkan.
        // Hanya draft (belum diajukan) yang masih dapat dihapus.
        Route::prefix('rps')->name('banksoal.rps.')->group(function () {
            Route::middleware('role:dosen')->prefix('dosen')->name('dosen.')->group(function () {
                Route::delete('/draft/{draftId}', [DosenRpsController::class, 'deleteDraft'])->name('delete-draft');
            });
        });

        // GPM Delete - Parameter already handled in consolidated block above

    });

    // -------------------------------------------------------------------------
    // PUBLIC ROUTES (No permission check)
    // -------------------------------------------------------------------------
    // Download template RPS (untuk Dosen dan umum)
    Route::get('/rps/template/download', [TemplateRpsController::class, 'download'])
        ->middleware('role:dosen')
        ->name('rps.template.download');



    # Periode Ujian Routes
    Route::prefix('admin/periode')->name('banksoal.periode.')->group(function () {
        Route::middleware('role:admin_banksoal|admin|superadmin')->group(function () {
            Route::get('/setup', [PeriodeController::class, 'index'])->name('setup');
            Route::post('/setup', [PeriodeController::class, 'store'])->name('store');
            Route::put('/setup/{id}', [PeriodeController::class, 'update'])->name('update');
            Route::delete('/setup/{id}', [PeriodeController::class, 'destroy'])->name('destroy');
            Route::patch('/setup/{id}/close-pendaftaran', [PeriodeController::class, 'closePendaftaran'])->name('close-pendaftaran');
            Route::patch('/setup/{id}/open-pendaftaran', [PeriodeController::class, 'openPendaftaran'])->name('open-pendaftaran');

            Route::get('/jadwal', [JadwalController::class, 'index'])->name('jadwal');
            Route::post('/jadwal', [JadwalController::class, 'store'])->name('jadwal.store');
            Route::delete('/jadwal/{id}', [JadwalController::class, 'destroy'])->name('jadwal.destroy');
        });
    });

    # Manajemen Peserta Routes
    Route::prefix('admin/pendaftar')->name('banksoal.pendaftaran.')->group(function () {
        Route::middleware('role:admin_banksoal|admin|superadmin')->group(function () {
            Route::get('/', [PendaftarAdminController::class, 'index'])->name('index');
            Route::get('/lookup-nim', [PendaftarAdminController::class, 'lookupNIM'])->name('lookupNIM');
            Route::post('/', [PendaftarAdminController::class, 'store'])->name('store');
            Route::patch('/{id}/status', [PendaftarAdminController::class, 'updateStatus'])->name('updateStatus');
            Route::post('/bulk-approve', [PendaftarAdminController::class, 'bulkApprove'])->name('bulkApprove');
            Route::post('/bulk-reject', [PendaftarAdminController::class, 'bulkReject'])->name('bulkReject');
            Route::delete('/{id}', [PendaftarAdminController::class, 'destroy'])->name('destroy');
        });
    });

    # Alokasi Sesi Routes
    Route::prefix('admin/alokasi-sesi')->name('banksoal.pendaftaran.alokasi-sesi.')->group(function () {
        Route::middleware('role:admin_banksoal|admin|superadmin')->group(function () {
            Route::get('/', [AlokasiSesiController::class, 'index'])->name('index');
            Route::post('/', [AlokasiSesiController::class, 'store'])->name('store');
            Route::post('/remove', [AlokasiSesiController::class, 'remove'])->name('remove');
        });
    });


    # Aktivasi Sesi Routes
    Route::prefix('admin/aktivasi-sesi')->name('banksoal.aktivasi.')->group(function () {
        Route::middleware('role:admin_banksoal|admin|superadmin')->group(function () {
            Route::get('/', [AktivasiSesiController::class, 'index'])->name('index');
            Route::get('/violation-status', [AktivasiSesiController::class, 'violationStatus'])->name('violation-status');
            Route::patch('/{id}/toggle', [AktivasiSesiController::class, 'toggle'])->name('toggle');
        });
    });

    # Manajemen Ujian (Riwayat, Analitik; live-proctoring dialihkan ke Monitoring Ujian)
    Route::prefix('admin/cbt')->name('banksoal.admin.cbt.')->group(function () {
        Route::middleware('role:admin_banksoal|admin|superadmin')->group(function () {
            Route::get('/live-proctoring', [AdminCbtController::class, 'liveProctoring'])->name('live-proctoring');
            Route::post('/live-proctoring/{id}/force-submit', [AdminCbtController::class, 'forceSubmit'])->name('force-submit');
            Route::get('/riwayat', [AdminCbtController::class, 'riwayat'])->name('riwayat');
            Route::get('/analitik', [AdminCbtController::class, 'analytics'])->name('analitik');
            Route::get('/riwayat/{id}', [AdminCbtController::class, 'detailHasil'])->name('detail');
            Route::post('/reset-semua', [AdminCbtController::class, 'resetSemua'])->name('reset-semua');
            Route::post('/syarat-kelulusan', [AdminCbtController::class, 'updatePassingRule'])->name('passing-rule.update');

            Route::get('/import/template-kosong', [ImportController::class, 'templateKosong'])->name('import.template-kosong');
            Route::get('/import/template/{periode}', [ImportController::class, 'template'])->name('import.template');
            Route::post('/import/preview', [ImportController::class, 'preview'])->name('import.preview');
            Route::post('/import/execute/{token}', [ImportController::class, 'execute'])->name('import.execute');
        });
    });

});

// -------------------------------------------------------------------------
// MAHASISWA SECTION (Komprehensif)
// -------------------------------------------------------------------------
Route::middleware(['auth', 'role:mahasiswa', 'module.active:bank_soal'])
    ->prefix('ujian-komprehensif')
    ->name('komprehensif.mahasiswa.')
    ->group(function () {
        Route::get('/dashboard', [MahasiswaController::class, 'dashboard'])->name('dashboard');

        // Route lama di-redirect langsung ke form (landing page tidak diperlukan)
        Route::get('/pengajuan-pendaftaran', function () {
            return redirect()->route('komprehensif.mahasiswa.pendaftaran.form');
        })->name('pendaftaran');

        Route::get('/pengajuan-pendaftaran/form', [MahasiswaController::class, 'createPendaftaran'])->name('pendaftaran.form');
        Route::post('/pengajuan-pendaftaran/form', [MahasiswaController::class, 'storePendaftaran'])->name('pendaftaran.store');

        Route::get('/riwayat-ujian', [MahasiswaController::class, 'riwayat'])->name('riwayat');
        Route::get('/riwayat-ujian/{id}', [MahasiswaController::class, 'detailRiwayat'])->name('riwayat.detail');

        // CBT Engine Routes
        // Flow: validate-token (generate soal + start sesi) -> engine/run
        // Kedua endpoint berbagi kuota rate limit yang sama per user.
        Route::post('/engine/check-token', [CbtEngineController::class, 'checkToken'])
            ->middleware('throttle:cbt-token-validation')
            ->name('engine.check-token');
        Route::post('/engine/validate-token', [CbtEngineController::class, 'validateToken'])
            ->middleware('throttle:cbt-token-validation')
            ->name('engine.validate');
        Route::get('/engine/run', [CbtEngineController::class, 'run'])->name('engine.run');

        // CBT Engine API Routes
        Route::get('/engine/status', [CbtEngineController::class, 'status'])->name('engine.status');
        Route::post('/engine/save-answer', [CbtEngineController::class, 'saveAnswer'])->name('engine.save-answer');
        Route::post('/engine/toggle-ragu', [CbtEngineController::class, 'toggleRagu'])->name('engine.toggle-ragu');
        Route::post('/engine/log-violation', [CbtEngineController::class, 'logViolation'])->name('engine.log-violation');
        Route::get('/engine/finish', [CbtEngineController::class, 'finish'])->name('engine.finish');
        Route::post('/engine/finish', [CbtEngineController::class, 'finishBulk'])->name('engine.finish-bulk');
    });

