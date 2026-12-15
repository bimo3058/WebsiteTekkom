import {readFileSync} from 'node:fs';
import assert from 'node:assert/strict';
import test from 'node:test';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const source=read('Modules/EOffice/routes/web.php');
test('legacy lecturer participant page is retired while Anggota remains available',()=>{
    assert.doesNotMatch(source,/DosenDaftarPraktikanController/);
    assert.ok(source.includes("DosenAsprakController::class, 'index'"));
    const header=read('Modules/EOffice/resources/views/components/manajemen-praktikum/dosen-header.blade.php');
    assert.ok(header.includes("route('eoffice.manprak.dosen.asprak.index'"));
    assert.ok(header.includes('>Anggota</a>'));
});
test('coordinator group import and template are retired without removing admin enrollment',()=>{
    assert.doesNotMatch(source,/KoorManprakDashboard::class, '(?:importPraktikan|downloadTemplatePraktikan)'/);
    assert.ok(source.includes("KoorManprakDashboard::class, 'exportPraktikan'"));
    assert.ok(source.includes("name('praktikum.import-complete')"));
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Koordinator/DashboardController.php');
    assert.doesNotMatch(controller,/secara manual atau impor file/);
});
test('coordinator announcement endpoints are retired while assistant endpoints remain',()=>{
    assert.doesNotMatch(source,/KoorPengumumanController/);
    assert.doesNotMatch(source,/defaults\('announcementRole','koor'\)/);
    for(const action of ['index','store','update','destroy']) {
        assert.ok(source.includes("AsprakPengumumanController::class, '"+action+"'"));
    }
    assert.ok(source.includes("defaults('announcementRole','asprak')"));
});
const adminStart=source.indexOf("->prefix('admin')->name('admin.')");
const cercStart=source.indexOf("->prefix('cerc')->name('cerc.')",adminStart);
const dosenStart=source.indexOf("->prefix('dosen')->name('dosen.')",cercStart);

test('legacy admin assistant list is retired while practicum detail retains assistant data',()=>{
    const admin=source.slice(adminStart,cercStart);
    assert.doesNotMatch(admin,/AdminAsprakController::class/);
    assert.doesNotMatch(admin,/name\('asprak\.index'\)/);
    assert.match(admin,/name\('praktikum\.detail'\)/);
    const detail=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Admin/PraktikumDetailController.php');
    assert.match(detail,/\$aspraks = AsprakPraktikum::with/);
    assert.match(detail,/where\('role', 'asprak'\)/);
    assert.match(detail,/whereNull\('deleted_at'\)/);
});

test('student registration period routes are retired without removing manual or CSV enrollment',()=>{
    const admin=source.slice(adminStart,cercStart);
    assert.doesNotMatch(admin,/Route::(?:get|post|delete)\('periode-praktikan/);
    assert.match(admin,/AdminDaftarPraktikanController::class, 'store'/);
    assert.match(admin,/name\('praktikum\.import-complete'\)/);
    assert.match(admin,/name\('schedule-periods\.index'\)/);
});

test('standalone practicum edit remains retired while popup uses the retained update endpoint',()=>{
    assert.match(source,/Route::resource\('praktikum', PraktikumController::class\)\s*->except\(\['create', 'edit'\]\)/);
    assert.doesNotMatch(source,/Route::get\(['"]praktikum\/[^\n]*\/edit/);
    const popup=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum.blade.php');
    const legacy=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum-edit.blade.php');
    for(const field of ['nama','matkul_id','tahun_ajaran','semester','status']) {
        assert.ok(popup.includes('name="'+field+'"'),field+' missing in popup');
        assert.ok(legacy.includes('name="'+field+'"'),field+' missing in legacy form');
    }
    for(const form of [popup,legacy]) {
        assert.ok(form.includes('dosen_ids['));
        assert.ok(form.includes("@method('PUT')"));
    }
    assert.match(popup,/name="previous_status"/);
    assert.match(popup,/name="status_confirmed"/);
    assert.match(popup,/updateActionUrl = '\{\{ route\('eoffice\.manprak\.admin\.praktikum\.index'\) \}\}\/' \+ editData\.id/);
});

test('retired Admin role page and mutation routes are no longer registered',()=>{
    assert.ok(adminStart>=0&&cercStart>adminStart);
    const admin=source.slice(adminStart,cercStart);
    assert.doesNotMatch(admin,/Route::(?:get|post|put|patch|delete|any|match)\([^\n]*kelola-role/);
    assert.doesNotMatch(admin,/KelolRoleController::class/);
    assert.match(admin,/Route::resource\('praktikum', PraktikumController::class\)/);
    assert.match(admin,/PraktikumController::class, 'toggleActive'/);
});

test('replacement CERC staff routes remain registered',()=>{
    assert.ok(dosenStart>cercStart);
    const cerc=source.slice(cercStart,dosenStart);
    for(const name of ['index','assign','revoke','restore','revokeAll']) {
        assert.ok(cerc.includes("name('kelola-role."+name+"')"),name+' must remain available');
    }
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/cerc/staffing-detail.blade.php'),/cerc\.kelola-role\.assign/);
});

test('replacement practicum update and lifecycle continue to own lecturer and status changes',()=>{
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Admin/PraktikumController.php');
    assert.match(controller,/function update\(UpdatePraktikumRequest/);
    assert.match(controller,/dosen_ids/);
    assert.match(controller,/PracticumLifecycle::class/);
});
