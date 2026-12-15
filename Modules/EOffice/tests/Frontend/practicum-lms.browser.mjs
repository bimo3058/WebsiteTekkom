// Renders actual Blade pages exported from SQLite :memory:. Never connects to Laravel/Supabase.
import {readFileSync,existsSync,mkdtempSync,writeFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const fixtures=process.env.PRACTICUM_LMS_FIXTURES||join(tmpdir(),'practicum-lms-fixtures-stage5');
const manifest=JSON.parse(readFileSync(join(fixtures,'manifest.json'),'utf8'));
const baseline=process.argv.includes('--baseline');
const artifacts=mkdtempSync(join(tmpdir(),baseline?'practicum-lms-before-':'practicum-lms-after-'));
const bootstrap=`window.NProgress={configure(){},start(){},done(){}};window.__fixtureWrites=[];
document.addEventListener('submit',e=>{e.preventDefault();window.__fixtureWrites.push({method:e.target.method,action:e.target.action,data:[...new FormData(e.target)]})},true);
HTMLFormElement.prototype.submit=function(){window.__fixtureWrites.push({method:this.method,action:this.action,data:[...new FormData(this)]})};
window.fetch=async(url,options={})=>{window.__fixtureWrites.push({method:options.method||'GET',url:String(url)});return new Response(JSON.stringify({success:true,notifications:[]}),{headers:{'Content-Type':'application/json'}})};`;
const server=createServer((req,res)=>{
    const path=new URL(req.url,'http://localhost').pathname;
    res.setHeader('Content-Security-Policy',"default-src 'self' data:; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; connect-src 'none'; form-action 'none'; font-src 'self' data:");
    if(req.method!=='GET'){res.writeHead(405);res.end('Writes forbidden');return;}
    if(path.startsWith('/npm/flatpickr')) {
        const css=path.endsWith('.css');
        res.setHeader('Content-Type',css?'text/css':'text/javascript');
        res.end(readFileSync(join(tmpdir(),'practicum-lms-assets-stage5',css?'flatpickr.css':'flatpickr.js')));
        return;
    }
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
    for(const page of manifest.filter(p=>!process.env.LMS_PAGE||process.env.LMS_PAGE.split(',').includes(p.slug))) {
        let passes=0;
        for(const [width,height] of sizes) {
            current=page.slug;
            await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
            await send('Page.navigate',{url:origin+'/page/'+page.slug});
            for(let i=0;i<500;i++) {
                if(await evaluate('location.pathname==='+JSON.stringify('/page/'+page.slug)+' && document.readyState==="complete" && !!document.querySelector(".mp-box-body") && !!window.Alpine && !!document.body.dataset.mpResponsiveReady'))break;
                await pause(20);
            }
            const issues=[];
            if(page.slug==='asprak-tasks') {
                await evaluate(`document.querySelectorAll('.mp-lms-page [aria-expanded="false"]').forEach(b=>{if((b.getAttribute('@click')||'').startsWith('modulOpen'))b.click()})`);
                await pause(100);
                const editing=await evaluate(`(()=>{const b=document.querySelector('button[title="Edit Tugas"]');if(!b)return false;b.click();return true})()`);
                await pause(100);
                if(!editing)issues.push({type:'missing-edit-action'});
                const picker=await evaluate(`(()=>{const i=[...document.querySelectorAll('.flatpickr-input-custom')].find(e=>e.getClientRects().length&&!e.closest('[inert]'));if(!i||!i._flatpickr)return null;i.focus();i._flatpickr.open();const r=i._flatpickr.calendarContainer.getBoundingClientRect();return {left:r.left,right:r.right}})()`);
                if(!picker||picker.left<0||picker.right>width+1)issues.push({type:'datepicker',picker});
                await evaluate(`document.querySelectorAll('.flatpickr-input-custom').forEach(i=>i._flatpickr?.close())`);
            }
            // Exercise keyboard on actual Blade toggles, then open nested accordions.
            const keyTarget=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-lms-page [role="button"][aria-expanded]')].find(e=>e.getClientRects().length);if(!b)return null;b.focus();return b.getAttribute('aria-expanded')})()`);
            if(keyTarget!==null) {
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
                await pause(100);
                if(!await evaluate('document.activeElement.getAttribute("aria-expanded")!=='+JSON.stringify(keyTarget)))issues.push({type:'accordion-keyboard'});
            }
            for(let level=0;level<2;level++) {
                await evaluate(`document.querySelectorAll('.mp-lms-page [aria-expanded="false"]').forEach(b=>{if(b.getClientRects().length&&!b.closest('[inert]')&&/^(?:modulOpen|open|expanded)\\s*=/.test(b.getAttribute('@click')||''))b.click()})`);
                await pause(100);
            }
            const state=await evaluate(`(()=>{const b=document.querySelector('.mp-box-body');return {page:document.documentElement.scrollWidth,content:b.scrollWidth,client:b.clientWidth,offenders:[...b.querySelectorAll('*')].filter(e=>e.getClientRects().length&&!e.closest('[data-mp-table-scroll],table,.ta-options')&&getComputedStyle(e).position!=='fixed'&&e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(e=>({tag:e.tagName,cls:e.className,style:e.getAttribute('style')}))}})()`);
            if(state.page>width+1||state.content>state.client+1)issues.push({type:'overflow',state});
            const scroll=await evaluate(`[...document.querySelectorAll('[data-mp-table-scroll]')].filter(e=>e.getClientRects().length&&e.scrollWidth>e.clientWidth).map(e=>{e.focus();e.scrollLeft=150;return {scrolled:e.scrollLeft>0,keyboard:e.tabIndex===0}})`);
            if(scroll.some(e=>!e.scrolled||!e.keyboard))issues.push({type:'table-scroll',scroll});
            const inputs=await evaluate(`(()=>{const input=[...document.querySelectorAll('.mp-lms-page input:not([type=hidden]):not([type=file]),.mp-lms-page textarea')].find(e=>!e.disabled&&!e.readOnly&&!e.closest('[inert]')&&e.getClientRects().length);if(!input)return null;input.focus();return {focused:document.activeElement===input,bounded:input.getBoundingClientRect().right<=innerWidth+1}})()`);
            if(inputs&&(!inputs.focused||!inputs.bounded))issues.push({type:'input',inputs});
            if(page.slug==='asprak-task-create') {
                const validation=await evaluate(`(()=>{const f=document.querySelector('.mp-lms-page form'),title=f.querySelector('[name=judul]');title.value='';return {required:title.required,invalid:!title.checkValidity(),formInvalid:!f.checkValidity()}})()`);
                if(!validation.required||!validation.invalid||!validation.formInvalid)issues.push({type:'required-validation',validation});
            }
            if(page.slug==='koor-ta-tasks') {
                await evaluate(`document.querySelector('.ta-card').dispatchEvent(new CustomEvent('ta-delete',{bubbles:true}))`);
                await pause(100);
                const dialog=await evaluate(`(()=>{const d=document.querySelector('[aria-label="Hapus Tugas Akhir"]');if(!d||!d.getClientRects().length)return null;const r=d.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
                if(!dialog||dialog.left<0||dialog.right>width+1||dialog.top<0||dialog.bottom>height+1)issues.push({type:'delete-dialog',dialog});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
                if(!await evaluate(`!!document.activeElement.closest('[aria-label="Hapus Tugas Akhir"]')`))issues.push({type:'delete-dialog-focus'});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                await pause(80);
            }
            if(page.slug==='attachments') {
                const initial=await evaluate(`(()=>{const i=document.querySelector('input[type=file]'),d=new DataTransfer();d.items.add(new File(['fixture'],'Selected-document.pdf',{type:'application/pdf'}));i.files=d.files;i.dispatchEvent(new Event('change',{bubbles:true}));return true})()`);
                await pause(80);
                const added=await evaluate(`document.querySelector('input[type=file]').files.length`);
                await evaluate(`document.querySelector('[aria-label="Hapus berkas tersimpan"]').click()`);
                await pause(80);
                const removed=await evaluate(`[...document.querySelectorAll('input[name="hapus_lampiran[]"]')].map(i=>i.value)`);
                await evaluate(`document.querySelector('[aria-label="Hapus berkas terpilih"]').click()`);
                await pause(80);
                const left=await evaluate(`document.querySelector('input[type=file]').files.length`);
                await evaluate(`(()=>{const i=document.querySelector('input[type=file]'),d=new DataTransfer();for(let n=0;n<4;n++)d.items.add(new File(['fixture'],'too-many-'+n+'.pdf'));i.files=d.files;i.dispatchEvent(new Event('change',{bubbles:true}))})()`);
                await pause(80);
                const validation=await evaluate(`({error:document.querySelector('[role=alert]').textContent.trim(),count:document.querySelector('input[type=file]').files.length,icons:[...document.querySelectorAll('.ta-file-remove svg path')].map(p=>p.getAttribute('d'))})`);
                if(!initial||added!==1||removed[0]!=='fixture/stored.pdf'||left!==0||!validation.error||validation.count!==0||validation.icons.some(d=>d!=='m6 6 12 12 M6 18 18 6'))issues.push({type:'attachment-contract',added,removed,left,validation});
                await evaluate(`(()=>{const i=document.querySelector('input[type=file]'),d=new DataTransfer();d.items.add(new File([new Uint8Array(6*1024*1024)],'oversized.pdf'));i.files=d.files;i.dispatchEvent(new Event('change',{bubbles:true}))})()`);
                await pause(80);
                if(!await evaluate(`document.querySelector('[role=alert]').textContent.includes('5 MB')&&document.querySelector('input[type=file]').files.length===0`))issues.push({type:'attachment-size-validation'});
            }
            results.push({page:page.slug,width,height,issues});if(!issues.length)passes++;
            if(width===320||width===1440) {
                const shot=await send('Page.captureScreenshot',{format:'png'});
                writeFileSync(join(artifacts,page.slug+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
            }
        }
        console.log(page.slug+': '+passes+'/'+sizes.length+' viewport checks passed');
    }
    writeFileSync(join(artifacts,'results.json'),JSON.stringify({results,errors},null,2));
    console.log('Artifacts: '+artifacts);
    console.log('JS errors: '+errors.length);
    if(!baseline){assert.deepEqual(errors,[]);assert.equal(results.filter(r=>r.issues.length).length,0,JSON.stringify(results.filter(r=>r.issues.length).slice(0,5)))}
} finally {ws?.close();browser.kill();server.close();}
