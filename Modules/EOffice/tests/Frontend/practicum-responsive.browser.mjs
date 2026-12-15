// Offline component fixture, not a login or an end-to-end test against the shared database.
// Run: node Modules/EOffice/tests/Frontend/practicum-responsive.browser.mjs
import {readFileSync,existsSync,mkdtempSync,writeFileSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const styles=path=>[...read(path).matchAll(/<style>([\s\S]*?)<\/style>/g)].map(m=>m[1]).join('\n');
const css=[styles('Modules/EOffice/resources/views/manajemen-praktikum/partials/_styles.blade.php'),styles('Modules/EOffice/resources/views/manajemen-praktikum/partials/_shell-styles.blade.php'),read('public/css/mobile-navigation.css'),styles('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/pagination-styles.blade.php'),styles('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/select-menu-styles.blade.php'),styles('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/schedule-styles.blade.php'),styles('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/notification-bell.blade.php'),read('public/css/practicum-responsive.css')].join('\n');
const long='Praktikum Dengan Nama Sangat Panjang untuk Pengujian Fondasi Responsive';
// Use the actual export trigger/teleport markup, not a substitute button.
function csvPickerFixture() {
    const source=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/nilai-csv-picker.blade.php');
    const trigger=source.match(/<button type="button" class="mp-btn neutral md[^"]*"[\s\S]*?<\/button>/)?.[0];
    const overlay=source.match(/<template x-teleport="body"><div[^\n]+/)?.[0];
    const form=source.match(/<form class="mp-assessment-dialog"[^\n]+/)?.[0]?.replace('action="{{ $csvUrl }}"','action="#export"');
    assert.ok(trigger&&overlay&&form,'Export component markup must be extracted');
    return `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0}[x-cloak]{display:none!important}${css}</style></head><body class="mp-app"><main class="mp-assessment-page mp-box-body"><div class="mp-standard-grade-controls"><div class="mp-attendance-search-row"><input class="mp-input" placeholder="Cari nama / NIM..."></div><div class="mp-attendance-filter-row"><button class="ta-select"><span>Semua Kelompok</span></button><button class="ta-select"><span>Semua Shift</span></button></div><div class="mp-attendance-action-row"><button>Simpan</button><div x-data="{open:false}">${trigger}${overlay}${form}<p>Pilih rekap nilai yang ingin diekspor.</p><button type="button" @click="open=false">Batal</button></form></div></template></div></div></div></main><script src="/responsive.js"></script><script defer src="/alpine.js"></script></body></html>`;
}
function nativeFixture() {
    return `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0}${css}</style></head><body class="mp-app"><div class="mp-shell" x-data="{sidebarOpen:false}" :class="{'mp-sidebar-open':sidebarOpen}"><aside class="mp-sidebar"><button id="native-close" @click="sidebarOpen=false">Tutup</button><nav class="mp-sidebar-nav">Menu Praktikum</nav></aside><div class="mp-main"><header class="mp-topbar"><button class="mp-icon-button mp-mobile-menu" id="native-open" @click="sidebarOpen=true">☰</button><nav class="mp-breadcrumb"><a>E-Office</a><span>/</span><a>Praktikum</a><span>/</span><a>${long.repeat(2)}</a><strong>Absensi &amp; Nilai</strong></nav><div class="mp-topbar-actions"><button class="mp-icon-button">!</button><span class="mp-account-avatar">EN</span></div></header><div class="mp-mobile-list-pilot"><div class="mp-card"><p>Kartu praktikum</p><nav class="mp-pagination mp-pagination-compact"><div class="mp-pagination-info"><div class="mp-pagination-size">Per halaman<button class="mp-pagination-select">6</button></div><span class="mp-pagination-summary"><span class="mp-pagination-summary-full">Menampilkan 1 sampai 6 dari 18 data</span><span class="mp-pagination-summary-short">1–6 dari 18</span></span></div><div class="mp-pagination-pages"><button class="mp-page-button">‹</button><span class="mp-page-button is-current">1</span><button class="mp-page-button">›</button></div></nav></div></div></div></div><script src="/global.js"></script><script defer src="/alpine.js"></script></body></html>`;
}
function fixture(role,globalOnly=false) {
    return `<!doctype html><html lang="id"><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}button,input,select{font:inherit}[x-cloak]{display:none!important}${globalOnly?read('public/css/mobile-navigation.css'):css}</style></head>
<body class="${globalOnly?'other-module':'mp-app'}" x-data="{modal:false,confirmation:false,notices:false,submitted:0}">
<div class="mp-shell ${role==='Capstone'?'sitkom-shell-capstone':''}"><aside data-mobile-sidebar class="mp-sidebar" aria-label="Navigasi praktikum"><nav><a class="mp-nav-link is-active" href="#dashboard">Dashboard ${role}</a><a class="mp-nav-link" href="#praktikum">${long}</a><a class="mp-nav-link" href="#jadwal">Peminjaman Ruang</a><a class="is-disabled" aria-disabled="true" title="Tidak tersedia">Aksi tidak tersedia</a></nav></aside>
<div class="mp-main"><header class="mp-topbar"><nav class="mp-breadcrumb"><a class="mp-breadcrumb-root" href="#portal">E-Office</a><span>/</span><a href="#praktikum">Praktikum</a><span>/</span><a class="mp-breadcrumb-praktikum">${long}</a><strong>Detail Pengajuan</strong></nav><div class="mp-topbar-actions"><div style="position:relative"><button id="notice" class="mp-icon-button" @click="notices=!notices">!</button><section class="mp-notification-panel" x-show="notices" x-cloak><header><strong>Notifikasi</strong><button>Tandai semua dibaca</button></header><div style="max-height:min(420px,65vh);overflow:auto"><p class="mp-notification-state">Belum ada notifikasi terbaru.</p><a class="mp-notification-entry">${long.repeat(3)}</a></div></section></div><span>${role}</span></div></header>
<div class="mp-wrap"><div class="mp-box"><main class="mp-box-body"><div class="mp-page-header"><h1 class="mp-page-title">${long}</h1><div class="mp-page-actions"><button id="open-dialog" class="mp-btn primary" @click="modal=true">Buka dialog pengajuan</button><button id="open-confirmation" class="mp-btn secondary" @click="confirmation=true">Konfirmasi tindakan</button></div></div>
<div class="mp-stats-grid cols-4">${Array.from({length:4},()=>'<div class="mp-stat">Jumlah praktikan <strong>12345</strong></div>').join('')}</div>
<div class="mp-settings-tools" style="display:flex;gap:12px"><input class="mp-input" placeholder="Cari praktikum"><button class="mp-btn secondary">Terapkan filter</button></div>
<div class="mp-card"><table id="wide-table" style="min-width:1100px"><thead><tr><th>Mahasiswa</th>${'<th>Komponen Nilai</th>'.repeat(9)}</tr></thead><tbody><tr><td>Nama Mahasiswa Panjang</td>${'<td>100</td>'.repeat(9)}</tr></tbody></table><p id="outside-table">Informasi tetap di luar scroll tabel.</p></div>
<nav class="mp-pagination"><div class="mp-pagination-info"><div class="mp-pagination-dropdown" x-data="{open:false}"><button class="mp-pagination-select" @click="open=!open">10</button><div class="mp-pagination-options" x-show="open" x-cloak>${[5,10,20,30,50].map(n=>`<a class="mp-pagination-option" href="#size${n}" @click="open=false">${n}</a>`).join('')}</div></div><span class="mp-pagination-summary">Menampilkan 1 sampai 10 dari 100000 data</span></div><div class="mp-pagination-pages">${Array.from({length:7},(_,i)=>`<a class="mp-page-button" href="#page${i}">${i+1}</a>`).join('')}</div></nav>
<div id="dropdown" x-data="{open:false,value:'',search:''}" @click.outside="open=false" @keydown.escape.stop="open=false;$refs.trigger.focus()"><button class="ta-select" x-ref="trigger" @click="open=!open"><span x-text="value || 'Pilih praktikum aktif'"></span></button><div class="ta-options" x-show="open" x-cloak><div class="ta-option-search"><input aria-label="Cari" x-model="search"></div><template x-for="n in 20"><button class="ta-option" x-show="('Praktikum '+n).includes(search)" @click="value='Praktikum '+n;open=false" x-text="'Praktikum '+n"></button></template></div></div>
<section class="mp-assessment-page"><div data-mobile-layout-pilot="assessment"><div class="mp-absensi-toolbar-controls" style="display:flex;gap:10px"><div class="mp-attendance-search-row"><input class="mp-input" placeholder="Cari nama / NIM..."></div><div class="mp-attendance-filter-row"><div><button class="ta-select" style="min-width:140px">Semua Kelompok</button></div><div><button class="ta-select" style="min-width:140px">Semua Shift</button></div></div><div class="mp-attendance-action-row"><div><button>Ekspor CSV</button></div><button>Simpan</button></div></div></div></section>
<nav data-practicum-tabs style="display:flex;overflow-x:auto;max-width:100%"><a style="flex:0 0 180px" href="#announcements">Pengumuman</a><a style="flex:0 0 180px" href="#grades">Nilai</a><a style="flex:0 0 180px;border-bottom:2px solid blue" href="#participants">Daftar Praktikan</a></nav>
<form class="mp-participants-filters" style="display:flex"><div><input type="search" style="width:210px"></div><div><button class="ta-select">Semua Kelompok</button></div><div><button class="ta-select">Semua Shift</button></div></form>
<div class="mp-task-attachment-layout" style="display:flex;flex-wrap:wrap"><div class="mp-task-attachment-grid" style="display:flex;flex-wrap:wrap">${[1,2,3].map(n=>`<a href="#file${n}" style="width:140px;height:140px">File ${n}</a>`).join('')}</div><a class="mp-task-submission-link" href="#submissions">Lihat Pengumpulan</a></div>
<section class="mp-enrollment-page"><form class="mp-selection-toolbar" style="display:flex;gap:10px;align-items:center"><div class="mp-selection-search-row"><div class="mp-selection-search"><input class="mp-input" name="search" style="width:250px" placeholder="Cari nama mahasiswa..."></div><button type="button" class="mp-btn">Filter</button></div><div class="mp-selection-filter-row"><div class="mp-filter-select" style="min-width:160px"><button type="button" class="mp-filter-select-trigger">Terbaru</button></div><div class="mp-filter-select" style="min-width:160px"><button type="button" class="mp-filter-select-trigger">Semua Status</button></div></div></form></section>
<section class="mp-scheduling-page mp-mobile-booking-example"><div class="mp-calendar-toolbar"><a href="#previous" class="mp-btn">Minggu Lalu</a><form class="mp-calendar-date"><span>09 Nov 2026 – 15 Nov 2026</span><input type="date" class="mp-input" value="2026-11-09"><button type="button" class="mp-btn">Pergi</button></form><div class="mp-schedule-actions"><a class="mp-btn" href="#today">Hari Ini</a><a class="mp-btn" href="#next">Minggu Depan</a></div></div><form class="mp-schedule-list-tools"><label class="mp-schedule-search"><input class="mp-input" placeholder="Cari nama praktikum..."></label><div class="mp-filter-select" style="min-width:160px"><button type="button">Semua Status</button></div><button type="button">Cari</button></form></section>
</main></div></div></div></div>
<div class="mp-schedule-modal-mask" role="presentation" x-show="modal" x-cloak @keydown.escape.window="modal=false"><section role="dialog" aria-modal="true" class="mp-schedule-modal"><header class="mp-schedule-modal-header"><h2>${long}</h2></header><form id="fixture-form" @submit.prevent="submitted++"><div style="padding:16px"><label>Nama<input id="required-name" class="mp-input" required></label><p role="alert">Contoh pesan validasi tetap terlihat.</p><div style="height:340px">Isi panjang dan informasi penting.</div></div><footer class="mp-modal-footer"><button type="button" id="cancel-dialog" class="mp-btn secondary" @click="modal=false">Batalkan pengajuan ini</button><button type="submit" class="mp-btn primary">Simpan seluruh perubahan pengajuan</button></footer></form></section></div>
<div class="mp-confirm-overlay" x-show="confirmation" x-cloak><section role="dialog" aria-modal="true" class="mp-confirm-card"><h2>Konfirmasi Tindakan</h2><p>${long}</p><div class="mp-confirm-actions"><button class="mp-btn secondary" @click="confirmation=false">Kembali ke rancangan</button><button class="mp-btn primary" @click="confirmation=false">Ya, lanjutkan seluruh perubahan pengajuan ini</button></div></section></div>
<nav id="mobile-navigation" class="mobile-navigation"><span>${role}</span><button data-mobile-menu>Menu</button></nav><div class="mobile-navigation-backdrop" hidden></div><section id="mobile-account-menu" class="mobile-account-menu" hidden inert><div class="mobile-menu-scroll"><div data-mobile-module-section><div data-mobile-module-links></div></div><a href="#profile">Profil</a><form><button type="submit">Keluar</button></form></div></section>
${globalOnly?'':'<style>'+styles('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/action-feedback.blade.php')+'</style>'}<script src="/global.js"></script>${globalOnly?'':'<script src="/responsive.js"></script>'}<script defer src="/alpine.js"></script></body></html>`;
}
function remainingFixture() {
    const bulk=read('Modules/EOffice/resources/views/components/manajemen-praktikum/ui/submission-bulk-grades.blade.php');
    return `<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><style>*{box-sizing:border-box}body{margin:0;font-family:Arial}[x-cloak]{display:none!important}${css}
    .fixture-page{padding:16px;min-width:0}@media(min-width:768px){.fixture-page{margin-left:280px}}.mp-card{min-width:0}.mp-remaining-table-scroll table{width:100%;min-width:960px}.mp-reader-attachments>a{display:block;height:140px;background:#eee}.mp-stats-grid{display:grid}.mp-reader-announcements-page h3{margin:0}.fixture-score{padding:20px!important}.fixture-score input{width:64px}.fixture-cell-content{padding:20px}
    </style></head><body class="mp-app"><main class="fixture-page">
    <section class="mp-reader-announcements-page"><h3>${long.repeat(2)}</h3><div class="mp-reader-attachments" style="display:flex;gap:12px;flex-wrap:wrap">${[1,2,3].map(i=>`<a style="width:140px" href="#file">${i}</a>`).join('')}</div></section>
    <section class="mp-assistant-participants-page"><div class="mp-card-header"><span>Praktikan Terdaftar</span><form class="mp-participants-filters"><div><input type="search" style="width:210px"></div><div><button type="button" class="ta-select"><span>Semua Kelompok</span></button></div><div><button type="button" class="ta-select"><span>Semua Shift</span></button></div></form></div><div class="mp-remaining-table-scroll"><table><thead><tr><th>NO</th><th>NAMA MAHASISWA</th><th>NIM</th></tr></thead><tbody><tr><td>1</td><td>${long}</td><td>21120123140136</td></tr></tbody></table></div></section>
    <section id="bulk-root" x-data="submissionGradeSelection(true)" @mouseup.window="finish()"><div x-ref="submissionScoreTable" class="mp-remaining-table-scroll"><table><tbody>${['a','b','c'].map(id=>`<tr><td class="mp-submission-score-cell fixture-score" data-submission-grade-id="${id}" @mousedown="begin('${id}',$event)" @mouseenter="extend('${id}')"><div x-data="{score:''}" @submission-bulk-score.window="if($event.detail.ids.includes('${id}'))score=$event.detail.value"><input data-score="${id}" x-model="score" @mousedown.stop><span class="fixture-cell-content">Nilai</span></div></td></tr>`).join('')}</tbody></table></div>${bulk}</section>
    </main><script src="/submission-grades.js"></script><script defer src="/alpine.js"></script></body></html>`;
}
const routes={'/global.js':read('public/js/mobile-navigation.js'),'/responsive.js':read('public/js/practicum-responsive.js'),'/submission-grades.js':read('public/js/practicum-submission-grades.js'),'/alpine.js':read('node_modules/alpinejs/dist/cdn.min.js')};
const server=createServer((req,res)=>{
    res.setHeader('Content-Security-Policy',"default-src 'self' data:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'none'");
    const url=new URL(req.url,'http://localhost');
    res.setHeader('Content-Type',url.pathname.endsWith('.js')?'text/javascript':'text/html');
    if(url.pathname==='/remaining'){res.end(remainingFixture());return;}
    res.end(routes[url.pathname]??(url.pathname==='/csv'?csvPickerFixture():url.pathname==='/native'?nativeFixture().replace('class="mp-breadcrumb"','class="mp-breadcrumb mp-breadcrumb-long"').replace(`<a>${long.repeat(2)}</a>`,`<a class="mp-breadcrumb-praktikum">${long.repeat(2)}</a><span class="mp-breadcrumb-ellipsis">… /</span>`):fixture(url.searchParams.get('role')||'Admin Praktikum',url.pathname==='/global')));
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
const origin=`http://127.0.0.1:${server.address().port}`;
const executable=process.env.CHROME_PATH||['C:/Program Files/Google/Chrome/Application/chrome.exe','C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].find(existsSync);
assert.ok(executable,'No local Chromium browser available.');
const artifacts=mkdtempSync(join(tmpdir(),'practicum-responsive-'));
const browser=spawn(executable,['--headless=new','--disable-gpu','--disable-background-networking','--disable-component-update','--disable-sync','--disable-default-apps','--no-first-run','--no-proxy-server','--remote-debugging-port=0',`--user-data-dir=${join(artifacts,'profile')}`,'about:blank'],{stdio:['ignore','ignore','pipe'],windowsHide:true});
let endpoint='';
browser.stderr.on('data',chunk=>{endpoint+=chunk.toString()});
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
let ws,connection;
try {
    for(let i=0;i<100&&!endpoint.includes('DevTools listening on');i++)await pause(100);
    const browserUrl=endpoint.match(/ws:\/\/[^\s]+/)?.[0];assert.ok(browserUrl,'Browser did not start DevTools.');
    const api=new URL(browserUrl);const target=await(await fetch(`http://${api.host}/json/new?${origin}`,{method:'PUT'})).json();
    ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject});
    let id=0;const pending=new Map(),errors=[];
    ws.onmessage=event=>{const message=JSON.parse(event.data);if(message.id){const request=pending.get(message.id);pending.delete(message.id);message.error?request.reject(message.error):request.resolve(message.result)}else if(message.method==='Runtime.exceptionThrown')errors.push(message.params.exceptionDetails.text+': '+message.params.exceptionDetails.exception?.description)};
    connection=(method,params={})=>new Promise((resolve,reject)=>{const key=++id;pending.set(key,{resolve,reject});ws.send(JSON.stringify({id:key,method,params}))});
    const evaluate=async expression=>{const result=await connection('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(result.exceptionDetails)throw Error(result.exceptionDetails.exception?.description);return result.result.value};
    await connection('Page.enable');await connection('Runtime.enable');
    const navigate=async path=>{await connection('Page.navigate',{url:origin+path});for(let i=0;i<100;i++){if(await evaluate('document.readyState==="complete" && !!window.Alpine && !!window.MobileNavigation'))break;await pause(30)}await pause(80)};
    const viewports=[[320,568],[360,800],[375,667],[384,854],[390,844],[393,852],[412,915],[430,932],[768,1024],[810,1080],[1024,768],[1366,768],[1440,900],[767,800],[768,800],[769,800]];
    for(const [width,height] of viewports){
        await connection('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
        await navigate('/?role=Admin%20Praktikum');
        if(width===393){
            const booking=await evaluate(`(()=>{const root=document.querySelector('.mp-mobile-booking-example');return [...root.querySelectorAll('.mp-calendar-toolbar a')].map(el=>{const r=el.getBoundingClientRect();return {top:r.top,left:r.left,right:r.right}})})()`);
            assert.equal(new Set(booking.map(r=>r.top)).size,1,'Booking week navigation shares one row');
            assert.ok(booking.every(r=>r.left>=0&&r.right<=393),'Booking navigation fits the viewport');
            const selection=await evaluate(`(()=>{const form=document.querySelector('.mp-selection-toolbar');return [form.querySelector('input'),form.querySelector('.mp-selection-search-row > button'),...form.querySelectorAll('.mp-filter-select')].map(el=>{const r=el.getBoundingClientRect();return {top:r.top,bottom:r.bottom,left:r.left,right:r.right}})})()`);
            assert.ok(Math.abs(selection[0].top-selection[1].top)<5,'Search and Filter are on first row');
            assert.equal(selection[2].top,selection[3].top,'Sort and status are balanced on second row');
            assert.ok(selection[2].top>=selection[0].bottom,'Dropdowns follow search');
            assert.ok(selection.every(r=>r.left>=0&&r.right<=393),'Applicant filters stay within viewport');
            const attachments=await evaluate(`(()=>{const list=document.querySelector('.mp-task-attachment-grid');return [...list.children].map(el=>{const r=el.getBoundingClientRect();return {x:r.left,y:r.top}})})()`);
            assert.equal(attachments[0].y,attachments[1].y,'First two attachments share a row');
            assert.ok(attachments[2].y>attachments[0].y,'Third attachment is on second row');
            assert.equal(attachments[2].x,attachments[0].x,'Third attachment stays on left');
            assert.equal(await evaluate(`document.querySelector('[data-practicum-tabs] [aria-current="page"]').textContent`),'Daftar Praktikan');
            assert.ok(await evaluate(`(()=>{const nav=document.querySelector('[data-practicum-tabs]'),a=nav.querySelector('[aria-current="page"]').getBoundingClientRect(),r=nav.getBoundingClientRect();return a.left>=r.left-1&&a.right<=r.right+1})()`),'Active tab is visible, with scrolling only when needed');
            assert.ok(await evaluate(`(()=>{const form=document.querySelector('.mp-participants-filters'),input=form.querySelector('input');return Math.abs(form.clientWidth-input.getBoundingClientRect().width)<2})()`),'Participant search fills the first row');
            const exportTarget=await evaluate(`(()=>{const form=document.querySelector('.mp-participants-filters');form.classList.add('has-export');form.insertAdjacentHTML('beforeend','<a class="mp-btn mp-participants-export" href="#csv" onclick="event.preventDefault();window.__exportClicked=true">CSV</a>');const link=form.querySelector('.mp-participants-export');link.scrollIntoView({block:'center'});const r=link.getBoundingClientRect();return {x:r.left+r.width/2,y:r.top+r.height/2}})()`);
            assert.equal(await evaluate(`document.elementFromPoint(${exportTarget.x},${exportTarget.y}).closest('.mp-participants-export')!==null`),true,'Search must not intercept mobile export taps');
            await connection('Input.dispatchMouseEvent',{type:'mousePressed',x:exportTarget.x,y:exportTarget.y,button:'left',clickCount:1});
            await connection('Input.dispatchMouseEvent',{type:'mouseReleased',x:exportTarget.x,y:exportTarget.y,button:'left',clickCount:1});
            assert.equal(await evaluate('window.__exportClicked'),true,'Mobile export receives the pointer click');
            const pilot=await evaluate(`(()=>{const root=document.querySelector('[data-mobile-layout-pilot] .mp-absensi-toolbar-controls');return [root.children[0],...root.children[1].children,...root.children[2].children].map(el=>{const r=el.getBoundingClientRect();return {top:r.top,left:r.left,right:r.right}})})()`);
            assert.equal(new Set(pilot.map(r=>r.top)).size,3,'Assessment toolbar must have exactly three control rows');
            assert.equal(pilot[1].top,pilot[2].top,'Filters share row two');
            assert.equal(pilot[3].top,pilot[4].top,'Export and save share row three');
            assert.ok(pilot.every(r=>r.left>=0&&r.right<=width),'Pilot controls stay within viewport');
        }
        const dimensions=await evaluate(`({page:document.documentElement.scrollWidth,width:innerWidth,content:document.querySelector('.mp-box-body').scrollWidth,client:document.querySelector('.mp-box-body').clientWidth,table:document.querySelector('#wide-table').parentElement.scrollWidth,tableClient:document.querySelector('#wide-table').parentElement.clientWidth})`);
        assert.ok(dimensions.page<=width+1,`${width}: page overflow ${JSON.stringify(dimensions)}`);
        assert.ok(dimensions.content<=dimensions.client+1,`${width}: content overflow ${JSON.stringify(dimensions)}`);
        if(dimensions.tableClient<1100)assert.ok(dimensions.table>dimensions.tableClient,`${width}: wide table should scroll locally`);
        await evaluate(`document.querySelector('#notice').click()`);await pause(40);
        const notice=await evaluate(`(()=>{const r=document.querySelector('.mp-notification-panel').getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
        assert.ok(notice.left>=0&&notice.right<=width+1&&notice.top>=0&&notice.bottom<=height+1,`${width}: notifications clipped ${JSON.stringify(notice)}`);
        await evaluate(`document.querySelector('#notice').click();document.querySelector('.mp-pagination-select').scrollIntoView({block:'center'})`);await pause(40);
        await evaluate(`document.querySelector('.mp-pagination-select').click()`);await pause(40);
        const pagination=await evaluate(`(()=>{const r=document.querySelector('.mp-pagination-options').getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
        assert.ok(pagination.left>=0&&pagination.right<=width+1&&pagination.top>=0&&pagination.bottom<=height+1,`${width}: page-size options clipped`);
        await evaluate(`document.querySelector('.mp-pagination-options a').click()`);
        await evaluate(`document.querySelector('#dropdown .ta-select').scrollIntoView({block:'center'})`);await pause(40);
        await evaluate(`document.querySelector('#dropdown .ta-select').click()`);await pause(60);
        const panel=await evaluate(`(()=>{const r=document.querySelector('.ta-options').getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
        assert.ok(panel.left>=0&&panel.right<=width+1&&panel.top>=0&&panel.bottom<=height+1,`${width}: dropdown clipped ${JSON.stringify(panel)}`);
        await evaluate(`document.querySelector('.ta-options .ta-option').click()`);
        assert.equal(await evaluate(`Alpine.$data(document.querySelector('#dropdown')).value`),'Praktikum 1');
        await evaluate(`document.querySelector('#open-dialog').click()`);await pause(60);
        const dialog=await evaluate(`(()=>{const r=document.querySelector('[role=dialog]').getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,scroll:document.querySelector('[role=dialog]').scrollHeight,client:document.querySelector('[role=dialog]').clientHeight}})()`);
        assert.ok(dialog.left>=0&&dialog.right<=width+1&&dialog.top>=0&&dialog.bottom<=height+1,`${width}: dialog outside viewport`);
        assert.equal(await evaluate(`document.querySelector('[role=dialog]').contains(document.activeElement)`),true);
        await evaluate(`document.querySelector('#fixture-form button[type=submit]').focus()`);
        await connection('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
        await connection('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
        assert.equal(await evaluate('document.activeElement.id'),'required-name');
        assert.equal(await evaluate(`document.querySelector('#fixture-form').reportValidity()`),false);
        await evaluate(`document.querySelector('#required-name').value='Data uji';document.querySelector('#fixture-form').requestSubmit()`);
        assert.equal(await evaluate('Alpine.$data(document.body).submitted'),1);
        await evaluate(`document.querySelector('#cancel-dialog').click()`);
        await evaluate(`document.querySelector('#open-confirmation').click()`);await pause(40);
        const confirmation=await evaluate(`(()=>{const card=document.querySelector('.mp-confirm-card'),button=card.querySelector('button.primary');return {width:card.clientWidth,scroll:card.scrollWidth,height:button.clientHeight,content:button.scrollHeight}})()`);
        assert.ok(confirmation.scroll<=confirmation.width+1,`${width}: confirmation overflows`);
        assert.ok(confirmation.content<=confirmation.height+1,`${width}: confirmation button clips long label`);
        await evaluate(`document.querySelector('.mp-confirm-card button.secondary').click()`);
        await evaluate(`const table=document.createElement('table');table.id='dynamic-table';table.innerHTML='<tr><td>Data dinamis</td></tr>';document.querySelector('.mp-box-body').append(table)`);await pause(40);
        assert.equal(await evaluate(`document.querySelector('#dynamic-table').parentElement.hasAttribute('data-mp-table-scroll')`),true);
        assert.equal(await evaluate(`document.querySelector('#wide-table').closest('[data-mp-table-scroll]').parentElement.hasAttribute('data-mp-table-scroll')`),false);
        await evaluate(`document.querySelector('.mp-box-body').scrollTop=0`);await pause(40);
        if([320,810,1440].includes(width)){
            const screenshot=await connection('Page.captureScreenshot',{format:'png'});
            writeFileSync(join(artifacts,`foundation-${width}.png`),Buffer.from(screenshot.data,'base64'));
        }
        if(width<768){
            await evaluate('MobileNavigation.open()');
            assert.equal(await evaluate(`document.querySelector('#mobile-account-menu').hidden`),false);
            assert.equal(await evaluate(`document.querySelector('.mp-shell').inert`),true);
            await connection('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await connection('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            assert.equal(await evaluate(`document.querySelector('.mp-shell').inert`),false);
            await evaluate('MobileNavigation.open()');
            await connection('Emulation.setDeviceMetricsOverride',{width:768,height,deviceScaleFactor:1,mobile:false});await pause(60);
            assert.equal(await evaluate(`document.querySelector('#mobile-account-menu').hidden`),true);
        }
        console.log(`PASS component viewport ${width}x${height}`);
    }
    for(const width of [393,1366]) {
        await connection('Emulation.setDeviceMetricsOverride',{width,height:852,deviceScaleFactor:1,mobile:width<768});
        await connection('Page.navigate',{url:origin+'/csv'});await pause(500);
        const point=await evaluate(`(()=>{const r=document.querySelector('[x-data] > button').getBoundingClientRect();return {x:r.left+r.width/2,y:r.top+r.height/2}})()`);
        await connection('Input.dispatchMouseEvent',{type:'mousePressed',...point,button:'left',clickCount:1});
        await connection('Input.dispatchMouseEvent',{type:'mouseReleased',...point,button:'left',clickCount:1});await pause(300);
        assert.equal(await evaluate(`document.querySelector('form[role="dialog"][aria-label="Ekspor CSV"]').getBoundingClientRect().width>0`),true,'Actual export component opens');
        await evaluate(`document.querySelector('form[role="dialog"][aria-label="Ekspor CSV"] button').click()`);await pause(300);
        assert.equal(await evaluate(`document.querySelector('form[role="dialog"][aria-label="Ekspor CSV"]').getClientRects().length`),0,'Export dialog closes');
        console.log(`PASS actual CSV trigger/teleport markup ${width}`);
    }
    for(const width of [320,360,393,427,430,768,810,1024,1180,1366]) {
        const nativeHeight=width===360?800:width===427?952:width===768?1024:852;
        await connection('Emulation.setDeviceMetricsOverride',{width,height:nativeHeight,deviceScaleFactor:width===393?3:width===360?2.625:1,mobile:false});
        await connection('Page.navigate',{url:origin+'/native'});await pause(400);
        if(width<1200) {
            const coverage=await evaluate(`(()=>{const overlay=document.createElement('div');overlay.id='modalEdit';overlay.style.background='rgba(0,0,0,.5)';document.body.append(overlay);const r=overlay.getBoundingClientRect(),result={left:r.left,top:r.top,right:r.right,bottom:r.bottom,width:innerWidth,height:innerHeight};overlay.remove();return result})()`);
            assert.ok(coverage.left<=-1&&coverage.top<=-1&&coverage.right>=coverage.width+1&&coverage.bottom>=coverage.height+1,'Practicum backdrop bleeds beyond every viewport edge to prevent fractional-scale seams');
        }
        assert.equal(await evaluate('document.body.hasAttribute("data-mobile-shell")'),false,'Native drawer must not be replaced by global navigation');
        assert.ok(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Long breadcrumb stays within viewport');
        if(width>=768&&width<1200) {
            const tablet=await evaluate(`(()=>{const root=document.querySelector('.mp-pagination');root.parentElement.style.maxWidth='390px';root.querySelector('.mp-pagination-pages').innerHTML='<button class="mp-page-button">‹</button><span class="mp-pagination-desktop-numbers">1 2 3 4 5 6 7</span><span class="mp-pagination-mobile-numbers"><span class="mp-page-button is-current">1</span><span class="mp-page-gap">…</span><a class="mp-page-button mp-page-number" href="#last">12</a></span><button class="mp-page-button">›</button>';const rects=[...root.querySelectorAll('.mp-pagination-size,.mp-pagination-summary,.mp-pagination-pages')].map(el=>el.getBoundingClientRect());return {centers:rects.map(r=>r.top+r.height/2),fits:root.scrollWidth<=root.clientWidth+1}})()`);
            assert.ok(Math.max(...tablet.centers)-Math.min(...tablet.centers)<12,'Tablet pagination stays on one row with sidebar-sized content');
            assert.ok(tablet.fits,'Tablet pagination fits its card');
        }
        if(width<768) {
            assert.ok(await evaluate('document.querySelector(".mp-topbar").getBoundingClientRect().height<=76'),'Mobile header must remain compact with a long path');
            assert.notEqual(await evaluate('getComputedStyle(document.querySelector("#native-open")).display'),'none');
            await evaluate(`document.querySelector('.mp-pagination-pages').innerHTML='<button class="mp-page-button">‹</button><span class="mp-pagination-mobile-numbers"><span class="mp-page-button is-current">1</span><span class="mp-page-gap">…</span><a class="mp-page-button mp-page-number" href="#last">4</a></span><button class="mp-page-button">›</button>'`);
            const rows=await evaluate(`(()=>{const root=document.querySelector('.mp-pagination');return [...root.querySelectorAll('.mp-pagination-size,.mp-pagination-pages')].map(el=>{const r=el.getBoundingClientRect();return r.top+r.height/2})})()`);
            assert.ok(Math.abs(rows[0]-rows[1])<12,'Pagination stays on one row');
            assert.ok(await evaluate(`(()=>{const root=document.querySelector('.mp-pagination'),r=root.getBoundingClientRect();return root.scrollWidth<=root.clientWidth+1&&[...root.querySelectorAll('.mp-page-button')].every(el=>el.getBoundingClientRect().right<=r.right+1)})()`),'Multiple page buttons stay inside the one-row pagination');
            await evaluate('document.querySelector("#native-open").click()');await pause(300);
            assert.ok(await evaluate('document.querySelector(".mp-sidebar").getBoundingClientRect().left>=-1'),'Native side drawer opens');
            await evaluate('document.querySelector("#native-close").click()');
        }
        console.log(`PASS native header, drawer and pagination ${width}`);
    }
    for(const role of ['Superadmin','Admin Praktikum','Dosen','Koordinator','Asprak','Mahasiswa','CERC']){
        await connection('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:false});await navigate('/?role='+encodeURIComponent(role));
        await evaluate('MobileNavigation.open()');
        assert.ok(await evaluate(`document.querySelector('[data-mobile-module-links]').textContent.includes(${JSON.stringify(role)})`));
        await evaluate('MobileNavigation.close()');console.log('PASS fixture navigation '+role);
    }
    for(const module of ['Superadmin','Capstone','BankSoal','Manajemen Ruang','ManajemenMahasiswa']) {
        await navigate('/global?role='+encodeURIComponent(module));
        assert.equal(await evaluate(`document.body.hasAttribute('data-mp-responsive-ready')`),false);
        await connection('Emulation.setTouchEmulationEnabled',{enabled:true});
        const point=await evaluate(`(()=>{const r=document.querySelector('[data-mobile-menu]').getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()`);
        await connection('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[point]});
        await connection('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await pause(80);
        assert.equal(await evaluate(`document.querySelector('#mobile-account-menu').hidden`),false);
        assert.equal(await evaluate(`!!document.querySelector('[data-mobile-module-links] [aria-disabled=true]')`),true);
        await evaluate('MobileNavigation.close()');
        assert.equal(await evaluate(`document.querySelector('.mp-shell').inert`),false);
        assert.equal(await evaluate(`!!document.querySelector('[data-mobile-close]')`),module!=='Capstone');
        console.log('PASS global-only touch/open/close '+module);
    }
    for(const [width,height] of [[320,740],[360,800],[393,852],[412,968],[768,1024],[820,1180],[1024,1366],[1180,820],[1440,900]]) {
        await connection('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
        await navigate('/remaining');await pause(120);
        const layout=await evaluate(`(()=>{
            const area=document.querySelector('.mp-assistant-participants-page'),form=area.querySelector('form'),input=form.querySelector('input'),scroll=area.querySelector('.mp-remaining-table-scroll');
            const cards=[...document.querySelectorAll('.mp-reader-attachments>a')].map(e=>e.getBoundingClientRect());
            return {overflow:document.documentElement.scrollWidth>innerWidth+1,input:input.getBoundingClientRect().width,form:form.getBoundingClientRect().width,localScroll:scroll.scrollWidth>scroll.clientWidth,thirdBelow:cards[2].top>cards[0].top,thirdLeft:Math.abs(cards[2].left-cards[0].left)<2};
        })()`);
        assert.equal(layout.overflow,false,width+': remaining screen leaks outside viewport');
        if(width<1200)assert.ok(Math.abs(layout.input-layout.form)<2,width+': participant search should fill row');
        if(width<992)assert.ok(layout.thirdBelow&&layout.thirdLeft,width+': third attachment starts second row');
        await evaluate(`(()=>{
            const cells=document.querySelectorAll('[data-submission-grade-id]');
            cells[0].dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));
            cells[1].dispatchEvent(new MouseEvent('mouseenter',{bubbles:false}));
            window.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));
        })()`);
        await pause(40);
        assert.ok(await evaluate("document.querySelector('.mp-submission-bulk-dialog').getBoundingClientRect().width>0"),width+': range selection opens actual bulk dialog');
        await evaluate(`(()=>{
            const input=document.querySelector('#submission-bulk-value');input.value='85';input.dispatchEvent(new Event('input',{bubbles:true}));
            document.querySelector('.mp-submission-bulk-buttons button:last-child').click();
        })()`);await pause(40);
        assert.deepEqual(await evaluate("[...document.querySelectorAll('[data-score]')].map(i=>i.value)"),['85','85','']);
        console.log('PASS remaining screen layout and real Alpine bulk selection '+width);
    }
    assert.deepEqual(errors,[]);console.log('Artifacts: '+artifacts);
} finally {
    if(ws?.readyState===WebSocket.OPEN)ws.close();
    browser.kill();server.close();
}
