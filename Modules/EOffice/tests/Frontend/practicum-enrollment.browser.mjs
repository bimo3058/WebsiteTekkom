// Renders actual Blade pages exported from SQLite :memory:. Never connects to Laravel/Supabase.
import {readFileSync,existsSync,mkdtempSync,writeFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const fixtures=process.env.PRACTICUM_ENROLLMENT_FIXTURES||join(tmpdir(),'practicum-enrollment-fixtures-stage2');
const manifest=JSON.parse(readFileSync(join(fixtures,'manifest.json'),'utf8'));
const baseline=process.argv.includes('--baseline');
const artifacts=mkdtempSync(join(tmpdir(),baseline?'practicum-enrollment-before-':'practicum-enrollment-after-'));
const bootstrap=`window.NProgress={configure(){},start(){},done(){}};window.__fixtureWrites=[];
document.addEventListener('submit',e=>{e.preventDefault();window.__fixtureWrites.push({method:e.target.method,action:e.target.action,data:[...new FormData(e.target)]})},true);
HTMLFormElement.prototype.submit=function(){window.__fixtureWrites.push({method:this.method,action:this.action,data:[...new FormData(this)]})};
window.fetch=async(url,options={})=>{window.__fixtureWrites.push({method:options.method||'GET',url:String(url)});return new Response(JSON.stringify({success:true,notifications:[]}),{headers:{'Content-Type':'application/json'}})};`;
const server=createServer((req,res)=>{
    const path=new URL(req.url,'http://localhost').pathname;
    res.setHeader('Content-Security-Policy',"default-src 'self' data:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'none'; form-action 'none'; font-src 'self' data:");
    if(req.method!=='GET'){res.writeHead(405);res.end('Writes forbidden');return;}
    if(path==='/alpine.js'){res.setHeader('Content-Type','text/javascript');res.end(read('node_modules/alpinejs/dist/cdn.min.js'));return;}
    if(path==='/app.css'){res.setHeader('Content-Type','text/css');res.end(read('public/build/assets/'+readdirSync(new URL('public/build/assets',root)).find(x=>/^app-.*\.css$/.test(x))));return;}
    if(/^\/(?:js|css)\/[a-z0-9-]+\.(?:js|css)$/.test(path)&&existsSync(new URL('public'+path,root))){res.setHeader('Content-Type',path.endsWith('css')?'text/css':'text/javascript');res.end(read('public'+path));return;}
    const slug=path.split('/').at(-1),entry=manifest.find(x=>x.slug===slug)||manifest.find(x=>x.path===path&&x.role==='admin_praktikum'&&!x.slug.endsWith('-empty'))||manifest.find(x=>x.path===path);
    if(!entry){res.writeHead(404);res.end('Fixture only');return;}
    let html=readFileSync(join(fixtures,entry.slug+'.html'),'utf8');
    html=html.replace(/(?:src|href)="https?:\/\/[^"/]+([^" ]*)"/g,(match,path)=>match.startsWith('src')?`src="${path}"`:`href="${path}"`);
    html=html.replace(/<script[^>]*src="[^"\n]*nprogress[^"\n]*"[^>]*><\/script>/g,'');
    html=html.replace('</head>',`<link rel="stylesheet" href="/app.css"><script>${bootstrap}</script><script defer src="/alpine.js"></script></head>`);
    res.setHeader('Content-Type','text/html; charset=utf-8');res.end(html);
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
const origin=`http://127.0.0.1:${server.address().port}`;
const executable=process.env.CHROME_PATH||['C:/Program Files/Google/Chrome/Application/chrome.exe','C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].find(existsSync);
assert.ok(executable,'Local Chromium required');
const browser=spawn(executable,['--headless=new','--disable-gpu','--disable-background-networking','--disable-component-update','--disable-sync','--no-first-run','--no-proxy-server','--remote-debugging-port=0',`--user-data-dir=${join(artifacts,'profile')}`,'about:blank'],{stdio:['ignore','ignore','pipe'],windowsHide:true});
let endpoint='',ws;browser.stderr.on('data',chunk=>endpoint+=chunk.toString());
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
const results=[],errors=[];
try {
    for(let i=0;i<100&&!endpoint.includes('DevTools listening on');i++)await pause(100);
    const address=endpoint.match(/ws:\/\/[^\s]+/)?.[0];assert.ok(address,'Chrome failed to start');
    const target=await(await fetch(`http://${new URL(address).host}/json/new?${origin}`,{method:'PUT'})).json();
    ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.onopen=resolve;ws.onerror=reject});
    let id=0,current='';const pending=new Map();
    ws.onmessage=e=>{const m=JSON.parse(e.data);if(m.id){const p=pending.get(m.id);pending.delete(m.id);m.error?p.reject(m.error):p.resolve(m.result)}else if(m.method==='Runtime.exceptionThrown')errors.push({page:current,message:m.params.exceptionDetails.exception?.description||m.params.exceptionDetails.text});else if(m.method==='Runtime.consoleAPICalled'&&m.params.type==='warn')errors.push({page:current,message:m.params.args.map(x=>x.value||x.description).join(' ')})};
    const send=(method,params={})=>new Promise((resolve,reject)=>{const key=++id;pending.set(key,{resolve,reject});ws.send(JSON.stringify({id:key,method,params}))});
    const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw Error(r.exceptionDetails.exception?.description);return r.result.value};
    await send('Page.enable');await send('Runtime.enable');
    const sizes=baseline?[[320,568],[768,1024],[1440,900]]:[[320,568],[360,800],[375,667],[384,854],[390,844],[412,915],[430,932],[768,1024],[810,1080],[1024,768],[1366,768],[1440,900],[767,800],[768,800],[769,800]];
    for(const page of manifest.filter(p=>!process.env.ENROLLMENT_PAGE||p.slug===process.env.ENROLLMENT_PAGE)){
        let passes=0;
        for(const [width,height] of sizes){
            current=page.slug;await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
            await send('Page.navigate',{url:origin+'/page/'+page.slug});
            for(let i=0;i<100;i++){if(await evaluate('document.readyState==="complete" && !!window.Alpine && !!document.body.dataset.mpResponsiveReady'))break;await pause(20)}await pause(60);
            const state=await evaluate(`(()=>{const b=document.querySelector('.mp-box-body'),r=b.getBoundingClientRect();return {width:innerWidth,page:document.documentElement.scrollWidth,content:b.scrollWidth,client:b.clientWidth,offenders:[...b.querySelectorAll('*')].filter(e=>e.getClientRects().length&&!e.closest('[data-mp-table-scroll],table,.ta-options,.mp-filter-select-options')&&getComputedStyle(e).position!=='fixed'&&e.getBoundingClientRect().right>r.right+2).slice(0,8).map(e=>({tag:e.tagName,class:e.className,style:e.getAttribute('style')}))}})()`);
            const issues=[];if(state.page>width+1||state.content>state.client+1)issues.push({type:'overflow',...state});
            const dropdown=await evaluate(`(()=>{const b=document.querySelector('.mp-filter-select-trigger');if(!b)return false;b.scrollIntoView({block:'center'});b.click();return true})()`);
            if(dropdown){await pause(50);const bounds=await evaluate(`(()=>{const e=[...document.querySelectorAll('.mp-filter-select-options')].find(e=>e.getClientRects().length),r=e.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);if(bounds.left<0||bounds.right>width+1||bounds.top<0||bounds.bottom>height+1)issues.push({type:'filter-dropdown',bounds});await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(100)}
            const label=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-box-body button')].find(b=>!b.disabled&&b.getClientRects().length&&(/Lihat Pendaftaran|Lihat Pengumuman|Tambah Role/.test(b.textContent)||b.title.startsWith('Edit Anggota Kelompok')));if(!b)return null;b.focus();b.click();return b.textContent.trim()||b.title})()`);if(label)await pause(350);
            if(page.slug==='mahasiswa-register-result') {
                assert.equal(await evaluate(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].find(e=>e.getClientRects().length);return !!d&&d.textContent.includes('Hasil Pengumuman')&&!!d.querySelector('table')})()`),true);
            }
            if(page.slug==='mahasiswa-register-wait') {
                assert.equal(await evaluate(`(()=>{const d=[...document.querySelectorAll('[role=dialog]')].find(e=>e.getClientRects().length);return !!d&&d.textContent.includes('Tunggu informasi selanjutnya')&&!!d.querySelector('svg')&&!d.querySelector('form')})()`),true);
            }
            if(label?.includes('Tambah Role')){await evaluate(`for(let i=0;i<4;i++){const b=[...document.querySelectorAll('.mp-staffing-modal button')].find(b=>b.textContent.includes('Tambah Asisten'));b.click()}`);await pause(50)}
            if(page.slug==='koor-groups'){
                const before=await evaluate(`Alpine.$data(document.querySelector('[x-data="manajemenKelompok()"]')).selectedMembers.length`);
                await evaluate(`document.querySelector('.mp-group-member').focus()`);
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:' ',code:'Space',windowsVirtualKeyCode:32});await send('Input.dispatchKeyEvent',{type:'keyUp',key:' ',code:'Space',windowsVirtualKeyCode:32});await pause(30);
                const after=await evaluate(`Alpine.$data(document.querySelector('[x-data="manajemenKelompok()"]')).selectedMembers.length`);
                assert.notEqual(before,after,'Group member selection must work using keyboard');
            }
            if(label){const dialog=await evaluate(`(()=>{const all=[...document.querySelectorAll('[role=dialog],.fixed[x-show]')].filter(e=>e.getClientRects().length&&getComputedStyle(e).display!=='none');const overlay=all.at(-1);if(!overlay)return null;const e=overlay.matches('[role=dialog]')&&!overlay.classList.contains('fixed')?overlay:[...overlay.children].find(c=>getComputedStyle(c).position!=='absolute')||overlay;const r=e.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,scroll:e.scrollWidth,client:e.clientWidth}})()`);if(dialog&&(dialog.left<0||dialog.right>width+1||dialog.top<0||dialog.bottom>height+1||dialog.scroll>dialog.client+1))issues.push({type:'dialog',dialog})}
            results.push({page:page.slug,width,height,issues});if(!issues.length)passes++;
            if(width===320&&['admin-koor','koor-groups','mahasiswa-register','mahasiswa-praktikan','dosen-koor'].includes(page.slug)){
                const shot=await send('Page.captureScreenshot',{format:'png'});writeFileSync(join(artifacts,page.slug+'-320.png'),Buffer.from(shot.data,'base64'));
            }
        }
        console.log(`${page.slug}: ${passes}/${sizes.length} viewport checks passed`);
    }
    if(!baseline && !process.env.ENROLLMENT_PAGE){
        await send('Page.navigate',{url:origin+'/page/mahasiswa-praktikan'});await pause(200);
        const invalid=await evaluate(`(()=>{const f=[...document.forms].find(f=>f.method==='post'&&f.querySelector('[name=irs]'));const b=f.querySelector('[type=submit]');b.click();return {valid:f.checkValidity(),disabled:b.disabled}})()`);
        assert.equal(invalid.valid,false);assert.equal(invalid.disabled,false,'Invalid IRS form must not disable the submit button');
        const valid=await evaluate(`(()=>{const f=[...document.forms].find(f=>f.method==='post'&&f.querySelector('[name=irs]'));const data=new DataTransfer();data.items.add(new File(['%PDF-1.4\\n%%EOF'],'irs-fixture.pdf',{type:'application/pdf'}));f.querySelector('[name=irs]').files=data.files;f.querySelector('[type=submit]').click();return {disabled:f.querySelector('[type=submit]').disabled,sent:window.__fixtureWrites.some(r=>r.method==='post'&&r.data?.some(([name])=>name==='irs'))}})()`);
        assert.equal(valid.disabled,true);assert.equal(valid.sent,true);console.log('PASS isolated IRS invalid/valid submit (request intercepted, no backend)');
        for(const width of [320,810,1440]) {
            await send('Emulation.setDeviceMetricsOverride',{width,height:900,deviceScaleFactor:1,mobile:false});
            await send('Page.navigate',{url:origin+'/page/admin-koor'});
            for(let i=0;i<100;i++){if(await evaluate(`document.readyState==='complete' && !!document.querySelector('#table_and_pagination')`))break;await pause(30)}
            await evaluate(`const trigger=document.querySelector('.mp-action-trigger');trigger.scrollIntoView({block:'center',inline:'center'});trigger.click()`);await pause(200);
            assert.equal(await evaluate(`(()=>{const link=[...document.querySelectorAll('.mp-action-panel a')].find(a=>a.href.includes('/pendaftaran/koor/1'));if(!link)return false;link.click();return true})()`),true);
            for(let i=0;i<100;i++){if(await evaluate(`!!document.querySelector('.mp-review-grid') && document.readyState==='complete'`))break;await pause(30)}
            assert.equal(await evaluate(`!!document.querySelector('.mp-review-grid')`),true,await evaluate(`location.pathname+' '+document.body.innerText.slice(0,80)`));
            await evaluate(`document.querySelector('[aria-label="Tolak pendaftaran"]').click()`);await pause(250);
            assert.equal(await evaluate(`(()=>{const form=[...document.forms].find(f=>f.action.includes('/reject'));return form.checkValidity()})()`),false);
            await evaluate(`(()=>{const form=[...document.forms].find(f=>f.action.includes('/reject'));form.querySelector('textarea').value='Alasan penolakan dari fixture pengujian';form.requestSubmit()})()`);
            assert.equal(await evaluate(`window.__fixtureWrites.some(r=>r.method==='post'&&r.action.includes('/reject'))`),true);
            console.log('PASS isolated list-detail-rejection-validation-confirmation '+width);
        }
    }
    writeFileSync(join(artifacts,'results.json'),JSON.stringify({baseline,results,errors},null,2));
    console.log('Artifacts: '+artifacts);console.log('JS exceptions: '+errors.length);
    const failures=results.filter(x=>x.issues.length);console.log('Viewport failures: '+failures.length);
    if(!baseline){assert.deepEqual(errors,[]);assert.equal(failures.length,0,'Review results.json for page issues')}
} finally {if(ws?.readyState===WebSocket.OPEN)ws.close();browser.kill();server.close()}
