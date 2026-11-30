import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import test from 'node:test';

const root = new URL('../../../../',import.meta.url);
const read = path => readFileSync(new URL(path,root),'utf8');

test('lecturer archive retains read access and blocks mutations including shared final grade routes',()=>{
    const guard=read('Modules/EOffice/app/Http/Middleware/LecturerPracticumArchive.php');
    assert.ok(guard.includes('$request->isMethodSafe()'));
    assert.ok(guard.includes("$practicum->is_active && $practicum->status === 'aktif'"));
    for(const field of ['praktikumId','praktikum','praktikum_id','pengajuan','.pendaftaran-koor.','.periode-pendaftaran.']) assert.ok(guard.includes(field));
    assert.ok(guard.includes('lockForUpdate()'));
    const boundary=read('Modules/EOffice/app/Http/Middleware/PracticumAdministrationBoundary.php');
    assert.ok(boundary.includes('app(LecturerPracticumArchive::class)->handle'));
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Dosen/DashboardController.php');
    assert.ok(controller.includes("$praktikum->is_active && $praktikum->status === 'aktif'"));
    const listing=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Dosen/PraktikumController.php');
    assert.ok(!listing.includes("->where('is_active', true)"));
});

test('registration review uses equal height cards and no reviewer note UI or writes',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/pendaftaran-detail.blade.php');
    assert.ok(view.includes('align-items:stretch'));
    assert.ok(view.includes('mp-cerc-registration-page'));
    assert.ok(!view.includes('Catatan reviewer'));
    for(const [controller,field] of [['Dosen/PendaftaranKoorController','catatan_dosen'],['Koordinator/PendaftaranAsprakController','catatan_koor']]) {
        const source=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/'+controller+'.php');
        assert.ok(!source.includes("$request->input('"+field+"')"));
    }
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-cerc-registration-page \.mp-badge\.success \{ background:#F0FDF9;color:#0D9488;border-color:#99F6E4/);
});

test('CERC dashboard and registration have scoped tablet/mobile layouts and accurate badges',()=>{
    const base='Modules/EOffice/resources/views/manajemen-praktikum/';
    assert.match(read(base+'cerc/dashboard.blade.php'),/contentClass="mp-cerc-dashboard-page"/);
    for(const [view,condition] of [['koor',"$p->status_dosen === 'disetujui'"],['asprak',"$pend->status_koor === 'disetujui'"]]) {
        const source=read(base+'admin/pendaftaran-'+view+'.blade.php');
        assert.ok(source.includes('mp-cerc-registration-page'));
        assert.ok(source.includes(condition));
        assert.ok(source.includes('Status CERC'));
        assert.ok(!source.includes('>Status Admin<'));
        for(const tone of ['success','warning','error']) assert.ok(source.includes('mp-badge '+tone+' sm'));
    }
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-cerc-registration-page form[id^="filter_pendaftaran_"]'));
    assert.ok(css.includes('.mp-cerc-dashboard-page .mp-stats-grid.cols-4'));
    const boundary=read('Modules/EOffice/app/Http/Middleware/PracticumAdministrationBoundary.php');
    assert.ok(boundary.includes('admin\\.pendaftaran'));
});

test('remaining active screens use isolated responsive hooks without changing completed screens',()=>{
    const cases=[
        ['dosen/tugas-pengumpulan','mp-lecturer-submissions-page'],
        ['asprak/daftar-praktikan','mp-assistant-participants-page'],
        ['dosen/pengumuman','mp-reader-announcements-page'],
        ['mahasiswa/pengumuman','mp-reader-announcements-page'],
        ['dosen/praktikum-detail','mp-reader-announcements-page'],
        ['mahasiswa/modul','mp-student-modules-page'],
    ];
    for(const [view,scope] of cases) {
        const source=read('Modules/EOffice/resources/views/manajemen-praktikum/'+view+'.blade.php');
        assert.ok(source.includes(scope),view+' has a page-specific scope');
    }
    for(const role of ['dosen','mahasiswa']) {
        const source=read('Modules/EOffice/resources/views/manajemen-praktikum/'+role+'/pengumuman.blade.php');
        assert.ok(source.includes('class="mp-reader-attachments"'));
    }
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-assistant-participants-page .mp-participants-filters { display:grid!important;'));
    assert.ok(css.includes('.mp-lecturer-submissions-page .mp-stats-grid.cols-4 { grid-template-columns:repeat(2,minmax(0,1fr));'));
});

test('assistant create and edit task forms share compact responsive actions',()=>{
    for(const file of ['tugas-create','tugas-edit']) {
        const view=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/'+file+'.blade.php');
        assert.ok(view.includes('mp-lms-page mp-assistant-task-form-page'));
        assert.ok(view.includes('mp-card mp-assistant-task-form-card'));
        assert.ok(view.includes('class="mp-assistant-task-form-actions"'));
    }
});

test('shared module history keeps long document links readable on mobile and tablet',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/module-history.blade.php');
    assert.ok(view.includes('contentClass="mp-module-history-page"'));
    assert.ok(view.includes('class="mp-module-history-material"'));
    assert.ok(view.includes("route('eoffice.manprak.module-history.document'"));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-module-history-page .mp-module-history-material { display:flex;flex-direction:column;'));
    assert.ok(css.includes('white-space:normal;overflow-wrap:anywhere;text-align:left;'));
});

test('active assistant and coordinator module detail pages share scoped responsive layout',()=>{
    for(const role of ['asprak','koordinator']) {
        const view=read('Modules/EOffice/resources/views/manajemen-praktikum/'+role+'/modul-detail.blade.php');
        assert.ok(view.includes('mp-lms-page mp-module-detail-page'));
    }
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-module-detail-page .mp-lms-detail-grid { grid-template-columns:minmax(0,1fr)!important; }'));
    assert.ok(css.includes('.mp-module-detail-page .mp-page-actions > .mp-btn { width:auto!important;flex:none!important;'));
});

test('compact tablets share the approved mobile task accordions across lecturer student and assistant roles',()=>{
    const css=read('public/css/practicum-responsive.css');
    const start=css.indexOf('/* Task accordions share the mobile composition');
    const end=css.indexOf('\n}',start);
    const block=css.slice(start,end);
    assert.ok(block.includes('@media(min-width:768px) and (max-width:991px)'));
    for(const selector of ['.mp-task-summary-header','.mp-task-summary-deadlines','.mp-task-attachment-grid','.mp-lecturer-deadlines']) assert.ok(block.includes(selector));
    for(const role of ['dosen','mahasiswa','asprak']) {
        const view=read('Modules/EOffice/resources/views/manajemen-praktikum/'+role+'/tugas.blade.php');
        assert.ok(view.includes('mp-task-summary-header'));
        assert.ok(view.includes('mp-task-attachment-grid'));
    }
});

test('final project editor stacks date fields without changing role actions',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/tugas-akhir/index.blade.php');
    assert.ok(view.includes('mp-assessment-page mp-lms-page mp-final-project-page'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-final-project-page .ta-editor .ta-date-range { display:grid;grid-template-columns:repeat(2,minmax(0,1fr))'));
    assert.ok(css.includes('.mp-final-project-page .ta-editor .ta-date-range { grid-template-columns:minmax(0,1fr); }'));
});

test('student assessment keeps readable identities and tablet controls within its own panel',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/mahasiswa/nilai.blade.php');
    assert.ok(view.includes('mp-assessment-page mp-student-assessment-page'));
    assert.ok(view.includes('class="mp-student-assessment-scroll"'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-student-assessment-page .mp-attendance-filter-row { display:grid;grid-template-columns:repeat(2,minmax(0,1fr))'));
});

test('practicum submenus keep mobile scrolling behavior on tablets including lecturer Anggota',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('[data-practicum-tabs] { display:flex;flex-wrap:nowrap;min-width:0;max-width:100%;overflow-x:auto!important;'));
    const script=read('public/js/practicum-responsive.js');
    assert.match(script,/if \(window.innerWidth < 1200\) \{\s*const container = nav.getBoundingClientRect/);
    for(const role of ['mhs','dosen']) assert.ok(read('Modules/EOffice/resources/views/components/manajemen-praktikum/'+role+'-header.blade.php').includes('data-practicum-tabs'));
    assert.ok(read('Modules/EOffice/resources/views/manajemen-praktikum/dosen/asprak.blade.php').includes('data-practicum-tabs class="mp-enrollment-tabs"'));
});

test('schedule scope preserves all member shifts and filters assistant/student dashboards by assignment',()=>{
    const summary=read('Modules/EOffice/app/Services/ManajemenPraktikum/PracticumShiftSummary.php');
    assert.ok(summary.includes("where('praktikum_id', $praktikum->id)->official()"));
    assert.doesNotMatch(summary,/where\('user_id'.*->where\('shift'/);
    const schedule=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/practicum-schedule.blade.php');
    assert.ok(schedule.includes("whereColumn('schedule_enrollment.shift','eo_prak_booking_meetings.shift')"));
    assert.ok(schedule.includes("$scheduleQuery->whereIn('module_id'"));
    assert.doesNotMatch(schedule,/eoffice\.manprak\.dosen\.daftar-praktikan\.index/);
});

test('lecturer Anggota uses shared responsive cover and local scrolling identity tables',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/dosen/asprak.blade.php');
    assert.ok(view.includes('mp-enrollment-page mp-lecturer-members-page'));
    assert.ok(view.includes('data-practicum-cover'));
    assert.ok(view.includes('mp-cover-title'));
    assert.equal((view.match(/class="mp-members-table-scroll/g)||[]).length,2);
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-lecturer-members-page .mp-members-table-scroll :is(th,td):nth-child(2) { min-width:340px;white-space:nowrap; }'));
});

test('lecturer and student practicum lists retain identical layout and filter settings',()=>{
    for(const role of ['dosen','mahasiswa']) {
        const view=read('Modules/EOffice/resources/views/manajemen-praktikum/'+role+'/praktikum.blade.php');
        assert.ok(view.includes('contentClass="mp-mobile-list-pilot mp-single-row-practicum-filters"'));
        assert.ok(view.includes('ui.practicum-list-filters :status-filter="true"'));
        assert.ok(view.includes('grid-template-columns:repeat(auto-fill, minmax(min(100%,280px), 1fr)); gap:24px;align-items:stretch;'));
        assert.ok(view.includes(':options="[6, 12, 18]" compact'));
    }
});

test('submission selection opens only a dialog without inline hint or selection toolbar',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/tugas-pengumpulan.blade.php');
    const dialog=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/submission-bulk-grades.blade.php');
    assert.doesNotMatch(view,/mp-submission-selection-hint/);
    assert.doesNotMatch(dialog,/mp-submission-bulk-actions/);
    assert.ok(dialog.includes('x-show="bulkOpen"'));
    assert.ok(view.includes('@mouseup.window="finish()"'));
});

test('submission bulk grades select ranges, validate integers and dispatch only selected visible IDs',()=>{
    const context={window:{}};
    vm.runInNewContext(read('public/js/practicum-submission-grades.js'),context);
    const manager=context.window.submissionGradeSelection(true);
    manager.$el={querySelectorAll:()=>[]}; // Alpine $el can be the event's cell rather than the root.
    manager.$nextTick=callback=>callback();
    manager.$refs={submissionScoreTable:{querySelectorAll:()=>['a','b','c'].map(id=>({dataset:{submissionGradeId:id}}))}};
    let result;
    manager.$dispatch=(name,detail)=>result={name,detail};
    const event={target:{closest:()=>false},preventDefault(){},shiftKey:false};
    manager.begin('a',event);manager.extend('c');manager.finish();
    assert.equal(manager.selected.length,3);
    assert.equal(manager.bulkOpen,true);
    for(const value of ['', '-1', '101', '2.5', 'abc']) {
        manager.bulkValue=value;manager.applyBulk();
        assert.equal(result,undefined);
        assert.ok(manager.bulkError);
    }
    manager.bulkValue='0';manager.applyBulk();
    assert.equal(result.name,'submission-bulk-score');
    assert.deepEqual(Array.from(result.detail.ids),['a','b','c']);
    assert.equal(result.detail.value,'0');
    assert.equal(manager.bulkOpen,false);
    assert.equal(manager.selected.length,0);
    manager.editable=false;manager.toggle('a');
    assert.equal(manager.selected.length,0);
    manager.changed.a=true;
    assert.equal(manager.hasChanges,true);
});

test('submission actions keep compact back and full-width save with single-line group filters',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/tugas-pengumpulan.blade.php');
    assert.ok(view.includes('mp-page-header mp-submission-page-header'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-submission-page-header > .mp-btn { flex:none!important;width:auto!important;'));
    assert.ok(css.includes('.mp-submissions-page #moduleSubmissionGrades > .mp-btn { width:100%;'));
    assert.ok(css.includes('.mp-submissions-page .mp-submission-filters .ta-select > span { white-space:nowrap;'));
});

test('assistant dashboard adapts its practicum selector and module progress without removing content',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/dashboard.blade.php');
    assert.ok(view.includes('contentClass="mp-assistant-dashboard-page"'));
    assert.ok(view.includes('class="mp-assistant-dashboard-header"'));
    assert.ok(view.includes('class="mp-assistant-module-progress"'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-assistant-dashboard-page .mp-stats-grid.cols-4 { grid-template-columns:repeat(2,minmax(0,1fr))'));
    assert.ok(css.includes('.mp-assistant-dashboard-page .mp-assistant-module-progress { grid-template-columns:minmax(0,1fr)!important; }'));
});

test('coordinator participant tables isolate scrolling and preserve single-line identities',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/koordinator/daftar-praktikan.blade.php');
    assert.ok(view.includes('mp-enrollment-page mp-koor-participants-page'));
    assert.ok(view.includes('class="mp-koor-participants-scroll"'));
    assert.ok(view.includes('mp-koor-participant-person flex'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-koor-participants-page .mp-koor-participant-person { white-space:nowrap; }'));
});

test('module assignment dropdowns search and grouped rows show each module only once',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/koordinator/bagi-modul.blade.php');
    assert.equal((view.match(/:searchable="true"/g)||[]).length,2);
    assert.ok(view.includes("->groupBy('modul_id')"));
    assert.ok(view.includes('$item->modul?->urutan'));
    assert.ok(view.includes('$assignments->first()->modul?->nama'));
    assert.ok(view.includes('class="mp-distribution-stack"'));
    assert.doesNotMatch(view,/rowspan=/);
    assert.ok(read('public/css/practicum-responsive.css').includes('.mp-distribution-person > span { white-space:nowrap;overflow-wrap:normal;word-break:normal; }'));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-filter-select-options > .overflow-y-auto { max-height:85px!important; }'));
});

test('coordinator module distribution isolates table scroll and stacks narrow assignment fields',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/koordinator/bagi-modul.blade.php');
    assert.ok(view.includes('mp-lms-page mp-module-distribution-page'));
    assert.ok(view.includes('class="mp-distribution-table-scroll"'));
    assert.ok(view.includes("route('eoffice.manprak.koor.bagi-modul.store')"));
    assert.ok(view.includes("route('eoffice.manprak.koor.bagi-modul.destroy', $d->id)"));
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-module-distribution-page .mp-distribution-fields { grid-template-columns:minmax(0,1fr); }'));
    assert.ok(css.includes('.mp-module-distribution-page .mp-distribution-table-scroll table { min-width:680px; }'));
});

test('admin lecturer directory preserves readable tablet columns and full-width search',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dosen.blade.php');
    assert.ok(view.includes('mp-directory-page mp-admin-lecturer-directory'));
    assert.match(view,/:paginator="\$dosens" :options="\[5, 10, 20\]"/);
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.includes('.mp-admin-lecturer-directory #filter-dosen-form > .relative { min-width:0;max-width:none;flex:1; }'));
    assert.ok(css.includes('.mp-admin-lecturer-directory .mp-data-scroll > .grid > div { white-space:nowrap; }'));
});

test('grade policy history paginates with approved sizes and a stable fragment',()=>{
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Admin/GradePolicyController.php');
    assert.ok(controller.includes("'per_page' => 'nullable|integer|in:5,10,20'"));
    assert.ok(controller.includes("paginate($filters['per_page'] ?? 5)->withQueryString()"));
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/grade-policies.blade.php');
    assert.match(view,/:paginator="\$history" :options="\[5,10,20\]" fragment="riwayat-skema-predikat"/);
});

test('new grade policies start at cohort 2008 and do not duplicate global validation alerts',()=>{
    const manager=read('Modules/EOffice/app/Services/ManajemenPraktikum/GradePolicyManager.php');
    assert.ok(manager.includes('$next = 2008;'));
    assert.ok(manager.includes('Rentang angkatan harus berurutan mulai 2008'));
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Admin/GradePolicyController.php');
    assert.equal((controller.match(/min:2008/g)||[]).length,2);
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/grade-policies.blade.php');
    assert.ok(view.includes('Rentang angkatan harus berurutan dari 2008'));
    assert.doesNotMatch(view,/mp-alert warning/);
    assert.equal((view.match(/min="2008"/g)||[]).length,2);
});

test('grade policy form scopes tablet ranges and mobile actions without removing fields',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/grade-policies.blade.php');
    assert.match(view,/contentClass="mp-assessment-page mp-grade-policy-page"/);
    for(const field of ['rule.from','rule.to','band.minimum','band.letter','band.points']) assert.ok(view.includes('x-model="'+field+'"'));
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-grade-policy-page \.mp-settings-range-head \{ display:grid;grid-template-columns:repeat\(2,minmax\(0,1fr\)\) auto/);
    assert.match(css,/mp-grade-policy-page \.mp-settings-range-head > \.mp-settings-field \{ min-width:0;max-width:none/);
    assert.match(css,/mp-grade-policy-page \.mp-data-scroll \{ max-width:100%;overflow-x:auto/);
});

test('execution period controls adapt to panel width and preserve mobile action alignment',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/container-name:execution-periods/);
    assert.match(css,/@container execution-periods \(max-width:700px\)/);
    assert.match(css,/mp-period-filters > \.mp-input \{ grid-column:1 \/ -1;grid-row:2/);
    assert.match(css,/mp-period-save-actions \{ width:100%;/);
    const form=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/period-form.blade.php');
    assert.equal((form.match(/class="mp-period-calendar-button"/g)||[]).length,2);
    assert.ok(form.includes("DD/MM/YY"));
});

test('saved periods are rounded searchable accordions with delete beside save and no nested forms',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/periods.blade.php');
    assert.match(view,/id="periode-tersimpan" class="mp-card mp-period-list"/);
    assert.match(view,/name="year"[^>]*placeholder="Tahun ajaran" title="Tahun ajaran, contoh: 2025\/2026"/);
    const form=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/period-form.blade.php');
    assert.match(form,/x-data="\{expanded:@js\(!\$period\)\}"/);
    assert.match(form,/:aria-expanded="expanded"/);
    assert.match(form,/class="mp-period-save-actions"[\s\S]*form="delete-period-/);
    assert.match(form,/id="delete-period-\{\{ \$period->id \}\}"/);
    let depth=0;
    for(const tag of form.matchAll(/<\/?form\b[^>]*>/g)) {
        depth+=tag[0].startsWith('</')?-1:1;
        assert.ok(depth>=0&&depth<=1,'Forms must be siblings, never nested');
    }
    assert.equal(depth,0);
});

test('period archive is a query filter, pagination defaults to five and dates must fit academic year',()=>{
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/PracticumScheduleController.php');
    assert.match(controller,/\$status=\$filters\['status'\]\?\?'active'/);
    assert.match(controller,/if\(\$status==='archive'\)\$query->whereDate\('ends_on','<',today\(\)\)/);
    assert.match(controller,/paginate\(\$filters\['per_page'\]\?\?5\)/);
    assert.match(controller,/parse\(\$data\['starts_on'\]\)->year<\$firstYear/);
    assert.match(controller,/parse\(\$data\['ends_on'\]\)->year>\$lastYear/);
});

test('period deletion protects primary and multi-practicum draft usage and checks version under lock',()=>{
    const model=read('Modules/EOffice/app/Models/PracticumSchedulePeriod.php');
    assert.match(model,/where\('period_id',\$this->id\)/);
    assert.match(model,/orWhereHas\('meetings'/);
    assert.match(model,/orWhereJsonContains\('plan->plans'/);
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/PracticumScheduleController.php');
    const deletion=controller.slice(controller.indexOf('public function deletePeriod'),controller.indexOf('public function calendar'));
    assert.ok(deletion.indexOf('lockForUpdate')<deletion.indexOf('hasBookingUsage'));
    assert.ok(deletion.indexOf('hasBookingUsage')<deletion.indexOf('$period->delete()'));
    assert.match(deletion,/\$period->version!==\(int\)\$data\['version'\]/);
    assert.doesNotMatch(deletion,/ends_on.*delete/);
});

test('execution periods show creation first, reuse system calendar and disable unchanged saved forms',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/periods.blade.php')+read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/period-form.blade.php');
    assert.match(view,/period-form',\['period'=>null\]/);
    assert.match(view,/class="mp-period-divider"/);
    assert.equal((view.match(/mpCreateDateTimePicker/g)||[]).length,2);
    assert.doesNotMatch(view,/type="date"/);
    assert.match(view,/:disabled="submitting\|\|\(existing&amp;&amp;!changed\)"/);
    assert.match(view,/@change="check\(\)"/);
});

test('active execution-period settings use balanced tablet fields and full-width mobile dates',()=>{
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/periods.blade.php')+read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/period-form.blade.php');
    assert.match(view,/mp-scheduling-page mp-execution-period-page/);
    for(const field of ['tahun_ajaran','semester','starts_on','ends_on','version']) assert.ok(view.includes('name="'+field+'"'));
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-execution-period-page \.mp-schedule-controls \{ display:grid;grid-template-columns:repeat\(2,minmax\(0,1fr\)\)/);
    assert.match(css,/mp-execution-period-page \.mp-schedule-controls > div:nth-child\(n\+3\) \{ grid-column:1 \/ -1/);
    assert.match(css,/mp-execution-period-page \.mp-settings-footer > \.mp-btn \{ margin-left:auto;flex:none/);
});

test('admin dashboard practicum pagination is independent and lecturer search stays beside heading',()=>{
    const controller=read('Modules/EOffice/app/Http/Controllers/ManajemenPraktikum/Admin/DashboardController.php');
    assert.match(controller,/paginate\(\$practicumPerPage, \['\*'\], 'dashboard_practicum_page'\)/);
    const view=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dashboard.blade.php');
    assert.match(view,/per-page-name="dashboard_practicum_per_page"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/#daftar-dosen > \.mp-dashboard-panel-heading \{ display:grid!important;grid-template-columns:auto minmax\(0,1fr\)/);
});

test('admin dashboard role badge and internal sidebar match practicum administrator context',()=>{
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dashboard.blade.php'),/hasRole\('admin_praktikum'\) \? 'Admin Praktikum'/);
    const sidebar=read('Modules/EOffice/resources/views/manajemen-praktikum/partials/_sidebar.blade.php');
    assert.match(sidebar,/@unless\(\$user->hasRole\('admin_praktikum'\) && !\$user->hasRole\('superadmin'\)\)/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-admin-dashboard-page \.mp-stat > div:first-child \{ display:grid!important;grid-template-columns:auto minmax\(0,1fr\);align-items:center;min-height:44px/);
});

test('admin dashboard places lecturer directory in former registration panel and drawer animates both ways',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dashboard.blade.php');
    assert.doesNotMatch(page,/Panel Pendaftaran|mp-registration-record|\$listPendaftaran/);
    assert.ok(page.indexOf('id="daftar-dosen"')<page.indexOf('/mp-content-grid: Praktikum and Dosen'));
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/visibility 0s linear 280ms;pointer-events:none/);
    assert.match(css,/visibility 0s linear 0s;pointer-events:auto/);
});

test('admin dashboard uses compact summary and local lecturer-table scroll on mobile and tablet',()=>{
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dashboard.blade.php'),/contentClass="mp-admin-dashboard-page"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-admin-dashboard-page \.mp-stats-grid.cols-3 \{ grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/);
    assert.match(css,/mp-admin-dashboard-page #daftar-dosen \.mp-data-scroll > \.grid \{ min-width:860px/);
});

test('detail search inner field stretches, assistant export centres and mobile year spans both columns',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/#filter_praktikan_form > \.relative \{ flex:1 1 0%!important;min-width:0;width:100%!important/);
    assert.match(css,/#filter_praktikum_form \.praktikum-filter-year \{ grid-column:1 \/ -1!important;flex:1 1 100%!important;width:100%!important/);
    assert.match(css,/mp-detail-assistants-toolbar > \.mp-detail-assistants-export \{ display:grid!important;grid-template-columns:minmax\(0,1fr\)!important;place-items:center!important;gap:0!important/);
    assert.doesNotMatch(css,/\.mp-detail-toolbar > \.flex \{ display:grid/);
    assert.match(css,/#filter_praktikan_form \{ display:flex!important;grid-template-columns:none/);
});

test('mobile detail search occupies its own row and assistant icon export has square dimensions',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-detail-toolbar\.mp-detail-participants-toolbar \{ display:flex!important;flex-direction:column/);
    assert.match(css,/mp-detail-toolbar\.mp-detail-participants-toolbar > \.flex \{ display:grid!important;grid-template-columns:repeat\(2,minmax\(0,1fr\)\)/);
    assert.match(css,/mp-detail-assistants-toolbar > \.mp-detail-assistants-export \{ width:44px!important;min-width:44px!important;max-width:44px;height:44px!important/);
});

test('active admin practicum list and detail adapt to mobile and tablet',()=>{
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum.blade.php'),/contentClass="mp-admin-practicum-list-page"/);
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum-detail.blade.php'),/contentClass="mp-admin-practicum-detail-page"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-admin-practicum-detail-page \.mp-detail-summary \{ grid-template-columns:repeat\(2,minmax\(0,1fr\)\)/);
    assert.match(css,/mp-admin-practicum-detail-page \.mp-detail-tabs \{ overflow-x:auto;flex-wrap:nowrap/);
});

test('practicum form overlays teleport outside clipping containers and clip rounded bottom corners',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum.blade.php');
    assert.match(page,/Modal Create --\}\}\s+<template x-teleport="body">/);
    assert.match(page,/Modal Edit --\}\}\s+<template x-teleport="body">/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/:is\(#modalCreate,#modalEdit\) \{ position:fixed;inset:-2px auto auto -2px;width:calc\(100vw \+ 4px\);width:calc\(100dvw \+ 4px\)/);
    assert.match(css,/mp-practicum-form-dialog \{[^}]*border-radius:16px;overflow:hidden/);
});

test('active practicum create and edit dialogs share phone and tablet layout without changing endpoints',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/praktikum.blade.php');
    assert.equal((page.match(/class="mp-practicum-form-dialog /g)||[]).length,2);
    assert.match(page,/name="status_confirmed"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-practicum-form-dialog > \.overflow-y-auto \{ min-height:0/);
    assert.match(css,/@media\(max-width:1199px\) \{\s+body.mp-app \.mp-practicum-form-dialog/);
    assert.match(css,/mp-practicum-form-dialog \.mp-modal-footer \{ display:flex;flex-wrap:nowrap/);
});

test('mobile and tablet column headers never wrap without changing the room calendar grid',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/@media\(max-width:1199px\) \{\s+body.mp-app table:not\(\.mp-calendar-table\) > thead > tr > th/);
    assert.match(css,/th :is\(span,div\) \{ white-space:nowrap!important;overflow-wrap:normal!important;word-break:normal!important/);
});

test('lecturer and coordinator period pages adapt through tablet widths without changing form behavior',()=>{
    for(const role of ['dosen','koordinator']) {
        const page=read('Modules/EOffice/resources/views/manajemen-praktikum/'+role+'/periode-pendaftaran.blade.php');
        assert.match(page,/contentClass="mp-period-management-page"/);
        assert.match(page,/mp-period-practicum-summary/);
        assert.match(page,/name="ditutup_pada"/);
    }
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/@media\(max-width:1199px\) \{\s+body.mp-app \.mp-period-management-page/);
    assert.match(css,/mp-period-management-page \.mp-period-form-grid \{ grid-template-columns:minmax\(0,1fr\)!important/);
});

test('tablet and mobile pagination summaries align immediately after the page-size dropdown',()=>{
    const css=read('public/css/practicum-responsive.css');
    const rules=[...css.matchAll(/mp-pagination-compact \.mp-pagination-summary \{([^}]+)\}/g)].map(match=>match[1]);
    assert.equal(rules.filter(rule=>rule.includes('text-align:left')).length,2);
    assert.ok(rules.every(rule=>!rule.includes('text-align:right')));
});

test('CERC assignment history exposes only assignment revocation and restoration badges',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/koordinator-cerc.blade.php');
    const classification=page.split('\n').find(line=>line.includes('$activity='));
    for(const label of ['Penunjukan','Pencabutan','Pengembalian'])assert.ok(classification.includes(label));
    assert.doesNotMatch(classification,/Pembaruan|Pergantian/);
    assert.match(page,/'Pencabutan'=>'error','Pengembalian'=>'warning'/);
});

test('tablet compact pagination stays one row with abbreviated summary and bounded page window',()=>{
    const css=read('public/css/practicum-responsive.css');
    const tablet=css.slice(css.indexOf('/* Tablet content is narrower'),css.indexOf('/* Final mobile typography'));
    assert.match(tablet,/@media\(min-width:768px\) and \(max-width:1199px\)/);
    assert.match(tablet,/grid-template-columns:auto minmax\(0,1fr\) auto/);
    assert.match(tablet,/mp-pagination-summary-short \{ display:inline/);
    assert.match(tablet,/mp-pagination-mobile-numbers \{ display:contents/);
});

test('course deletion action is a labelled red menu item without icon-only width constraints',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/matkul-praktikum.blade.php');
    assert.match(page,/class="destructive"\s+title="Hapus Mata Kuliah"/);
    assert.match(page,/name="trash" :size="14" \/><span>Hapus Mata Kuliah<\/span>/);
    assert.doesNotMatch(page,/mp-delete-button/);
});

test('CERC administration keeps save on the right and history headers unwrapped on mobile',()=>{
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/admin/koordinator-cerc.blade.php'),/contentClass="mp-cerc-management-page"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-cerc-management-page \.mp-cerc-save \{ justify-content:flex-end/);
    assert.match(css,/mp-cerc-management-page \.mp-data-scroll th \{ white-space:nowrap/);
});

test('client and announcement paginators share compact mobile navigation without replacing desktop links',()=>{
    const client=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/client-pagination.blade.php');
    assert.match(client,/class="mp-pagination mp-pagination-compact"/);
    assert.match(client,/mp-pagination-summary-short/);
    const legacy=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/announcement-pagination.blade.php');
    assert.match(legacy,/mp-pagination-desktop-view.*\$paginator->links\(\)/);
    assert.match(legacy,/ui.pagination :paginator="\$paginator"/);
    for(const page of ['mahasiswa/pengumuman','dosen/pengumuman','dosen/praktikum-detail','koordinator/praktikum-detail']) {
        assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/'+page+'.blade.php'),/ui.announcement-pagination/);
    }
});

test('course directory mobile toolbar has full search row and an isolated grid table',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/matkul-praktikum.blade.php');
    assert.match(page,/contentClass="mp-course-directory-page"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-course-search \{ grid-column:1 \/ -1;min-width:0/);
    assert.match(css,/mp-course-directory-page \.mp-data-scroll > \.grid \{ min-width:640px/);
});

test('compact mobile pagination keeps size summary and multiple pages in one grid row',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-pagination-compact \{ display:grid;grid-template-columns:auto minmax\(0,1fr\) auto/);
    assert.match(css,/mp-pagination-compact \.mp-pagination-size \{ flex-wrap:nowrap/);
    assert.match(css,/mp-pagination-compact \.mp-pagination-info \{ display:contents/);
});

test('directory pilot isolates legacy grids and final mobile field rules override older font sizes',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/admin/dosen.blade.php');
    assert.match(page,/contentClass="mp-directory-page mp-admin-lecturer-directory"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-directory-page \.mp-data-scroll > \.grid \{ min-width:960px/);
    assert.match(css,/input,textarea\)::placeholder \{ font-size:13px!important/);
    assert.ok(css.lastIndexOf('Final mobile typography contract')>css.lastIndexOf('font-size:16px'));
});

test('booking detail action never wraps and approved schedule explains cancellation and reapplication',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-schedule-packages td:last-child \.mp-btn \{ white-space:nowrap;overflow-wrap:normal;word-break:normal/);
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/index.blade.php');
    assert.match(page,/Untuk mengubah jadwal yang sudah disetujui, lakukan pembatalan dan ajukan ulang jadwalnya/);
    assert.doesNotMatch(page,/Reschedule sementara belum tersedia/);
});

test('booking readiness and saving use the same normalized semester period',()=>{
    const context={window:{}};
    vm.runInNewContext(read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/schedule-editor-script.blade.php').replace('@once','').replace('@endonce','').replace('<script>','').replace('</script>',''),context);
    const editor=context.window.practicumScheduleEditor({catalog:[{id:'a',year:'2026/2027',semester:'ganjil',grouping_ready:true,shifts:[{shift:'1',participants:2}],modules:[{id:'m'}]}],periods:[{id:'period',year:'2026/2027',semester:' Ganjil '}],plans:[],rows:[],saved:{}});
    assert.equal(editor.periodFor(editor.catalog[0]).id,'period');
    assert.equal(editor.practicumReadiness.a.ready,true);
    editor.plans=[{...editor.catalog[0],selected:true,modules:['m'],slots:[],week_start:'2026-11-16'}];
    assert.equal(editor.payload.period_id,'period');
    editor.periods[0].year='2025/2026';
    assert.equal(editor.practicumReadiness.a.ready,false);
    assert.match(editor.practicumReadiness.a.description,/Periode ganjil 2026\/2027 belum tersedia/);
});

test('empty saved booking drafts inspect regenerated meetings and explain occupied module shifts',()=>{
    const workflow=read('Modules/EOffice/app/Services/ManajemenPraktikum/PracticumBookingWorkflow.php');
    assert.match(workflow,/\$preview=\$this->planner->inspect\(\$package->period,\$generated\['meetings'\]/);
    assert.match(workflow,/array_merge\(\$errors,\$generated\['errors'\]\)/);
    const planner=read('Modules/EOffice/app/Services/ManajemenPraktikum/PracticumSchedulePlanner.php');
    assert.match(planner,/jadwal tersebut sudah terlewat, tetapi booking lama tetap tercatat/);
    assert.match(planner,/Tidak ada pertemuan baru yang dapat dibuat untuk modul dan shift yang sama/);
});

test('room calendar and staffing detail follow requested date and mobile rules',()=>{
    const calendar=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/calendar.blade.php');
    assert.match(calendar,/mp-calendar-range-button/);
    assert.match(calendar,/enableTime:false,dateFormat:'Y-m-d',clickOpens:false/);
    assert.match(calendar,/positionElement:\$refs.rangeButton/);
    assert.match(calendar,/name="calendar" size="18"/);
    assert.match(calendar,/mpCreateDateTimePicker/);
    const status=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/schedule-status.blade.php');
    assert.match(status,/class="mp-badge /);
    assert.doesNotMatch(status,/mp-schedule-status/);
    const staffing=read('Modules/EOffice/resources/views/manajemen-praktikum/cerc/staffing-detail.blade.php');
    assert.match(staffing,/translatedFormat\('d F Y'\)/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-calendar-legend \{ display:grid;grid-template-columns:repeat\(3,minmax\(0,1fr\)\)/);
    assert.match(css,/mp-staffing-detail-page \.mp-staffing-table td:last-child \.mp-btn \{ white-space:nowrap/);
});

test('booking mobile layout covers practicum index and editor without changing reviewer layout',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/index.blade.php');
    assert.match(page,/\$reviewer \? '' : 'mp-scheduling-page mp-mobile-booking-example'/);
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/scheduling/editor.blade.php'),/\$reviewer \? '' : 'mp-scheduling-page mp-mobile-booking-example mp-schedule-editor-page'/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-mobile-booking-example \.mp-calendar-toolbar \{ display:grid/);
    assert.match(css,/mp-mobile-booking-example \.mp-calendar-date \{ grid-column:1 \/ -1;grid-row:2/);
});

test('registration date activation and compact dialog styles remain scoped',()=>{
    const assets=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/datetime-picker-assets.blade.php');
    assert.match(assets,/input\.matches\(':disabled'\)/);
    assert.match(assets,/window\.mpInitRegistrationDates\(input.form\)/);
    assert.match(assets,/input\._flatpickr\?\.open\(\)/);
    for(const path of ['dosen/pendaftaran-koor','koordinator/pendaftaran-asprak']) {
        const source=read(`Modules/EOffice/resources/views/manajemen-praktikum/${path}.blade.php`);
        assert.match(source,/class="mp-registration-heading"/);
        assert.match(source,/mp-registration-requirement-dialog/);
        assert.equal((source.match(/M16 3v4M8 3v4M3 11h18/g)||[]).length,2);
    }
    assert.doesNotMatch(read('public/css/practicum-responsive.css'),/\.mp-card-header > div:has\(> \.mp-card-title\)/);
});

test('coordinator calendars initialize after edit unlocks fields without unlocking applicant guard',()=>{
    const source=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/datetime-picker-assets.blade.php');
    const helper=source.slice(source.indexOf('window.mpInitRegistrationDates ='),source.indexOf('function openRegistrationDate'));
    const start={disabled:true,matches(){return this.disabled}},end={disabled:true,matches(){return this.disabled}};
    const initialized=[];
    const context={window:{mpCreateDateTimePicker:(input,options)=>{initialized.push(input);return {set:(key,value)=>{assert.equal(key,'clickOpens');assert.equal(value,true)}}}},document:{body:{}}};
    vm.runInNewContext(helper,context);
    const form={querySelectorAll:()=>[start,end]};
    context.window.mpInitRegistrationDates(form);
    assert.equal(initialized.length,0);
    end.disabled=false;
    context.window.mpInitRegistrationDates(form);
    assert.deepEqual(initialized,[end]);
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/koordinator/pendaftaran-asprak.blade.php');
    assert.match(page,/\$watch\('editing', value => \{ if \(value\) initDates\(\)/);
    assert.match(page,/@disabled\(\$persyaratanDikunci\)/);
});

test('registration revision preserves guards and keeps dialogs inside layout',()=>{
    for(const path of ['dosen/pendaftaran-koor','koordinator/pendaftaran-asprak']) {
        const source=read(`Modules/EOffice/resources/views/manajemen-praktikum/${path}.blade.php`);
        assert.doesNotMatch(source,/>Judul<\/label>|Sudah ada pelamar\. Waktu/);
        assert.match(source,/type="hidden" name="nama"/);
        assert.match(source,/@disabled\(\$persyaratanDikunci\)/);
        assert.match(source,/:disabled="!editing"/);
        assert.match(source,/this\.\$store\.modal\.open\(\)/);
        assert.ok(source.lastIndexOf('</x-eoffice::manajemen-praktikum.layout>')>source.lastIndexOf('x-teleport="body"'));
        assert.doesNotMatch(source,/>Filter<\/button>/);
        assert.match(source,/@input\.debounce\.450ms="\$el.form.requestSubmit\(\)"/);
        assert.match(source,/mp-add-requirement-mobile">Tambah pengumpulan\.\.\./);
    }
});

test('lecturer/coordinator applicant filters reuse balanced two-row pattern',()=>{
    for(const path of ['dosen/pendaftaran-koor','koordinator/pendaftaran-asprak']) {
        const source=read(`Modules/EOffice/resources/views/manajemen-praktikum/${path}.blade.php`);
        assert.match(source,/mp-selection-toolbar/);
        assert.match(source,/mp-selection-search-row/);
        assert.match(source,/mp-selection-filter-row/);
        assert.match(source,/name="search"/);
        assert.match(source,/name="sort"/);
    }
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/mp-selection-search-row > button \{ order:1/);
    assert.match(css,/mp-selection-filter-row \{ display:grid;grid-template-columns:repeat\(2,minmax\(0,1fr\)\)/);
});

test('student task mobile summary matches assistant layout and tabs never wrap',()=>{
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/mahasiswa/tugas.blade.php');
    assert.match(page,/mp-task-summary-header mp-student-task-header/);
    assert.match(page,/class="mp-task-summary-deadlines"/);
    assert.equal((page.match(/class="mp-submission-heading"/g)||[]).length,3);
    const css=read('public/css/practicum-responsive.css');
    const mobile=css.slice(css.indexOf('@media (max-width:767px)'));
    assert.match(mobile,/\[data-practicum-tabs\] > a \{ flex:0 0 auto!important;white-space:nowrap!important/);
    assert.match(mobile,/\.mp-cover-title \{ font-size:24px!important/);
    assert.match(mobile,/mp-task-summary-details > svg[^\n]+width:20px;height:20px/);
});

test('all role covers shrink only on mobile and lecturer task summary shares the approved pattern',()=>{
    for(const role of ['asprak','koor','dosen','mhs']) {
        const header=read(`Modules/EOffice/resources/views/components/manajemen-praktikum/${role}-header.blade.php`);
        assert.match(header,/data-practicum-cover/);
        assert.match(header,/height: 240px/);
    }
    const page=read('Modules/EOffice/resources/views/manajemen-praktikum/dosen/tugas.blade.php');
    assert.match(page,/mp-task-summary-header mp-student-task-header/);
    assert.match(page,/mp-task-summary-details/);
    assert.match(page,/mp-deadline-desktop/);
    assert.match(page,/mp-deadline-mobile/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css.slice(css.indexOf('@media (max-width:767px)')),/\[data-practicum-cover\] \{ height:215px!important/);
});

test('task attachment and active tab patterns cover lecturer and student pages',()=>{
    for(const role of ['dosen','mahasiswa']) assert.match(read(`Modules/EOffice/resources/views/manajemen-praktikum/${role}/tugas.blade.php`),/class="mp-task-attachment-grid"/);
    const lecturer=read('Modules/EOffice/resources/views/manajemen-praktikum/dosen/tugas.blade.php');
    assert.match(lecturer,/mp-task-submission-link/);
    assert.match(lecturer,/data-practicum-tabs/);
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/dosen/modul.blade.php'),/data-practicum-tabs/);
});

test('grade export uses outward arrow and does not bubble into accordion controls',()=>{
    const picker=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/nilai-csv-picker.blade.php');
    assert.match(picker,/@click\.stop="open=true"/);
    assert.match(picker,/points="7 8 12 3 17 8"/);
    assert.match(picker,/x-teleport="body"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/grid-row:1 \/ 3;align-self:center/);
    assert.match(css,/mp-attendance-filter-row \.ta-select > span \{ white-space:nowrap/);
});

test('approved pagination and grade toolbar patterns extend across roles without new actions',()=>{
    const pagination=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/pagination.blade.php');
    assert.match(pagination,/'compact' => true/);
    for(const role of ['dosen','koordinator','mahasiswa']) {
        const page=read(`Modules/EOffice/resources/views/manajemen-praktikum/${role}/nilai.blade.php`);
        for(const marker of ['mp-standard-grade-controls','mp-attendance-search-row','mp-attendance-filter-row','mp-attendance-action-row']) assert.ok(page.includes(marker),`${role}: ${marker}`);
        assert.match(page,/x-model="globalSearch"/);
        assert.match(page,/model="globalKelompok"/);
        assert.match(page,/model="globalShift"/);
        assert.match(page,/ui.nilai-csv-picker/);
    }
    const css=read('public/css/practicum-responsive.css');
    assert.ok(css.lastIndexOf('.mp-standard-grade-controls')>css.indexOf('@media (max-width:767px)'));
});

test('mobile bell list fits two full notifications and half the third without changing desktop',()=>{
    const source=read('public/js/practicum-responsive.js');
    const helper=source.slice(source.indexOf('function notificationHeight()'),source.indexOf('function refresh()'));
    let value='';
    const list={style:{getPropertyValue:()=>value,setProperty:(key,next)=>{value=next},removeProperty:()=>{value=''}},querySelectorAll:()=>[100,120,80,200].map(height=>({getClientRects:()=>[{}],getBoundingClientRect:()=>({height})}))};
    const context={window:{innerWidth:393},document:{querySelectorAll:()=>[list]}};
    vm.runInNewContext(helper+';notificationHeight();',context);
    assert.equal(value,'260px');
    context.window.innerWidth=1366;
    vm.runInNewContext(helper+';notificationHeight();',context);
    assert.equal(value,'');
});

test('schedule widget uses compact mobile pagination and consistent empty text',()=>{
    const source=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/practicum-schedule.blade.php');
    assert.match(source,/fragment="jadwal-praktikum" compact/);
    assert.match(source,/class="mp-settings-empty">Jadwal belum tersedia<\/td>/);
    assert.doesNotMatch(source,/Belum ada jadwal/);
});

test('student dashboard task list uses natural mobile height and compact pagination',()=>{
    const dashboard=read('Modules/EOffice/resources/views/manajemen-praktikum/mahasiswa/dashboard.blade.php');
    assert.match(dashboard,/:paginator="\$tugasPaginator" fragment="daftar-tugas" compact/);
    const css=read('public/css/practicum-responsive.css');
    const mobile=css.slice(css.indexOf('@media (max-width:767px)'));
    assert.match(mobile,/#daftar-tugas \{ height:auto!important;min-height:0;flex:0 0 auto/);
    assert.match(mobile,/#daftar-tugas > \.overflow-y-auto \{ flex:0 0 auto!important/);
});

test('student summary and task field sizes are mobile-only without replacing content',()=>{
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/mahasiswa/dashboard.blade.php'),/mp-stats-grid cols-3 mp-student-summary/);
    assert.match(read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/tugas.blade.php'),/form class="mp-task-edit-form"/);
    const css=read('public/css/practicum-responsive.css');
    const mobile=css.slice(css.indexOf('@media (max-width:767px)'));
    assert.match(mobile,/mp-task-edit-form[^\n]+font-size:13px!important/);
    assert.match(mobile,/mp-stats-grid\.mp-student-summary[^\n]+repeat\(3,minmax\(0,1fr\)\)!important/);
});

test('task date picker initializes once and never creates a native mobile duplicate',()=>{
    const source=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/tugas.blade.php');
    const start=source.indexOf('function initializeCustomFlatpickr(selector)');
    const end=source.indexOf("document.addEventListener('alpine:init'",start);
    const input={classList:{contains:()=>false}}, mobile={classList:{contains:name=>name==='flatpickr-mobile'}};
    const calls=[];
    const context={document:{querySelectorAll:()=>[input,mobile]},flatpickr:(element,options)=>{calls.push(options);element._flatpickr={};}};
    vm.runInNewContext(source.slice(start,end)+';initializeCustomFlatpickr(".test");initializeCustomFlatpickr(".test");',context);
    assert.equal(calls.length,1);
    assert.equal(calls[0].disableMobile,true);
    assert.equal(calls[0].dateFormat,'Y-m-d H:i');
    assert.equal(calls[0].time_24hr,true);
    assert.match(source,/input\._flatpickr\?\.open\(\)/);
    assert.match(source,/document\.addEventListener\('focusin'/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/input\.mp-pin-date-display/);
    assert.match(css,/input\.cur-year[^\n]+font-size:13px!important/);
});

test('participant search, announcement label, task summary and active tab follow mobile requirements',()=>{
    const css=read('public/css/practicum-responsive.css');
    assert.match(read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/participants-header.blade.php'),/class="mp-participants-filters /);
    assert.match(css,/mp-participants-filters input\[type="search"\] \{ width:100%!important/);
    const announcements=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/pengumuman.blade.php');
    assert.match(announcements,/class="destructive"[^\n]+\/>Hapus Pengumuman<\/button>/);
    assert.match(announcements,/data-announcement-create/);
    assert.match(css,/mp-task-summary-deadlines\.mp-task-not-open \{ display:none!important/);
    for(const role of ['asprak','koor','dosen','mhs']) assert.match(read(`Modules/EOffice/resources/views/components/manajemen-praktikum/${role}-header.blade.php`),/data-practicum-tabs/);
    const script=read('public/js/practicum-responsive.js');
    assert.match(script,/nav\.scrollLeft \+=/);
    assert.match(script,/aria-current','page'/);
});

test('mobile reference pilot preserves role content and uses three assessment control rows',()=>{
    for (const role of ['dosen','koordinator','asprak','mahasiswa']) {
        assert.match(read(`Modules/EOffice/resources/views/manajemen-praktikum/${role}/praktikum.blade.php`),/contentClass="mp-mobile-list-pilot(?: mp-single-row-practicum-filters)?"/);
    }
    const toolbar=read('Modules/EOffice/resources/views/manajemen-praktikum/asprak/absensi-toolbar.blade.php');
    assert.match(toolbar,/data-mobile-layout-pilot="assessment"/);
    assert.match(toolbar,/@click="simpanSemua"/);
    assert.match(toolbar,/nilai-csv-picker/);
    const css=read('public/css/practicum-responsive.css');
    const pilot=css.slice(css.indexOf('/* Mobile reference pilot:'));
    assert.match(pilot,/@media \(max-width:767px\)/);
    assert.match(toolbar,/mp-attendance-search-row/);
    assert.match(toolbar,/mp-attendance-filter-row/);
    assert.match(toolbar,/mp-attendance-action-row/);
    assert.match(pilot,/flex-direction:column!important/);
    assert.match(pilot,/mp-attendance-filter-row,.mp-attendance-action-row/);
    assert.doesNotMatch(pilot,/font-family|color:|background:/);
});

test('practicum uses native topbar drawer and embeds compact pagination inside list cards',()=>{
    const layout=read('Modules/EOffice/resources/views/components/manajemen-praktikum/layout.blade.php');
    assert.doesNotMatch(layout,/<x-mobile-navigation\s*\/>/);
    const topbar=read('Modules/EOffice/resources/views/manajemen-praktikum/partials/_topbar.blade.php');
    assert.ok(topbar.indexOf('x-ref="mpMenuButton"') < topbar.indexOf('<nav class="mp-breadcrumb '));
    assert.match(topbar,/@if\(\$breadcrumbPraktikum \|\| \$breadcrumbParentHref\)\s*<span class="mp-breadcrumb-ellipsis"/);
    const css=read('public/css/practicum-responsive.css');
    assert.match(css,/body\.mp-app \.mp-breadcrumb \.mp-breadcrumb-ellipsis \{ display:none!important; \}/);
    assert.match(css,/\.mp-breadcrumb-long \.mp-breadcrumb-ellipsis \{ display:inline!important/);
    for(const role of ['dosen','koordinator','asprak','mahasiswa']) {
        const source=read(`Modules/EOffice/resources/views/manajemen-praktikum/${role}/praktikum.blade.php`);
        assert.match(source,/:options="\[6, 12, 18\]" compact/);
        assert.match(source,/<\/x-eoffice::manajemen-praktikum.ui.pagination>|compact \/>\s*@endif\s*<\/div>\s*<\/x-eoffice::manajemen-praktikum.layout>/);
    }
});

test('global mobile menu preserves and restores original inert state across repeated open/close',()=>{
    const source = read('public/js/mobile-navigation.js');
    const functions = source.slice(source.indexOf('function openMenu('),source.indexOf('// Reserve height'));
    const declaration = source.match(/const backgroundStates = new Map\(\);/)?.[0];
    assert.ok(declaration,'The map must exist in the same lexical scope as the menu functions.');
    let focus = 0;
    const child = {inert:false}, alreadyInert = {inert:true};
    const menu = {hidden:true,inert:true,querySelector:()=>({scrollTop:0}),classList:{remove(){}}};
    const button = {isConnected:true,setAttribute(){},focus(){focus++}};
    const context = {mobile:{matches:true},menu,button,backdrop:{hidden:true},body:{children:[child,alreadyInert,menu],classList:{add(){},remove(){}}},buildModuleMenu(){},closeFocusTarget:button,window:{},requestAnimationFrame:fn=>fn()};
    vm.runInNewContext('let opened=false,returnFocus=button;'+declaration+functions+';this.open=openMenu;this.close=closeMenu;',context);
    for(let index=0;index<2;index++) {
        context.open();assert.equal(child.inert,true);assert.equal(menu.hidden,false);
        context.close();assert.equal(child.inert,false);assert.equal(alreadyInert.inert,true);assert.equal(menu.hidden,true);
    }
    assert.ok(focus>=4);
});

test('responsive enhancements are scoped, do not perform requests, and observe dynamic content',()=>{
    const source = read('public/js/practicum-responsive.js');
    new vm.Script(source);
    assert.match(source,/document\.body\.matches\('\.mp-app'\)/);
    assert.match(source,/MutationObserver/);
    assert.match(source,/visualViewport/);
    assert.doesNotMatch(source,/\b(fetch|XMLHttpRequest|localStorage|sessionStorage)\b/);
    const css=read('public/css/practicum-responsive.css');
    assert.doesNotMatch(css,/overflow-x\s*:\s*hidden/);
    assert.match(css,/body\.mp-app \[data-mp-floating-options\]/);
    assert.match(css,/min-block-size:44px/);
});

test('new assets are included only by the practicum layout',()=>{
    const source=read('Modules/EOffice/resources/views/components/manajemen-praktikum/layout.blade.php');
    assert.match(source,/css\/practicum-responsive\.css/);
    assert.match(source,/js\/practicum-responsive\.js/);
    assert.match(source,/hasAnyRole\(\['superadmin','admin_praktikum'\]\)/);
});

test('shared dropdown preserves boolean and string values with custom option content',()=>{
    const source=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/ta-select.blade.php');
    const action=source.match(/@click="(value = entry\[0\][^"]+)"/)[1];
    for(const [key,expected] of [['true',true],['false',false],['practicum-id','practicum-id']]) {
        const state={entry:[key,'Label'],value:null,open:true};
        vm.runInNewContext(action,state);
        assert.equal(state.value,expected);assert.equal(state.open,false);
    }
    assert.match(source,/!isset\(\$slot\) \|\| \$slot->isEmpty\(\)/);
});
