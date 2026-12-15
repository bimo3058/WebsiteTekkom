// Renders actual Blade pages exported from SQLite :memory:. Never connects to Laravel/Supabase.
import {readFileSync,existsSync,mkdtempSync,writeFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const fixtures=process.env.PRACTICUM_ASSESSMENT_FIXTURES||join(tmpdir(),'practicum-assessment-fixtures-stage3');
const manifest=JSON.parse(readFileSync(join(fixtures,'manifest.json'),'utf8'));
const baseline=process.argv.includes('--baseline');
const artifacts=mkdtempSync(join(tmpdir(),baseline?'practicum-assessment-before-':'practicum-assessment-after-'));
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
    for(const page of manifest.filter(p=>!process.env.ASSESSMENT_PAGE||process.env.ASSESSMENT_PAGE.split(',').includes(p.slug))){
        let passes=0;
        for(const [width,height] of sizes){
            current=page.slug;
            await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
            await send('Page.navigate',{url:origin+'/page/'+page.slug});
            for(let i=0;i<500;i++){if(await evaluate('location.pathname==='+JSON.stringify('/page/'+page.slug)+' && document.readyState==="complete" && !!document.querySelector(".mp-box-body") && !!window.Alpine && !!document.body.dataset.mpResponsiveReady'))break;await pause(20)}
            await pause(150);
            // Expand real Blade accordions, not replacement HTML.
            await evaluate(`document.querySelectorAll('.mp-box-body [aria-expanded="false"]').forEach(b=>{const a=(b.getAttribute('@click')||'').replaceAll(' ','');if(['expanded=!expanded','open=!open'].includes(a)&&!b.matches('.ta-select,.mp-pagination-select')&&!b.closest('table'))b.click()})`);
            await pause(250);
            const state=await evaluate(`(()=>{const b=document.querySelector('.mp-box-body');return {width:innerWidth,page:document.documentElement.scrollWidth,content:b.scrollWidth,client:b.clientWidth,offenders:[...b.querySelectorAll('*')].filter(e=>e.getClientRects().length&&!e.closest('[data-mp-table-scroll],table,.ta-options')&&getComputedStyle(e).position!=='fixed'&&e.getBoundingClientRect().right>innerWidth+1).slice(0,6).map(e=>({tag:e.tagName,cls:e.className,style:e.getAttribute('style')}))}})()`);
            const issues=[];
            if(state.page>width+1||state.content>state.client+1)issues.push({type:'overflow',state});
            const scroll=await evaluate(`(()=>{const a=[...document.querySelectorAll('[data-mp-table-scroll]')].filter(e=>e.getClientRects().length&&e.scrollWidth>e.clientWidth);return a.map(e=>{e.focus();e.scrollLeft=200;return {scrolled:e.scrollLeft>0,keyboard:e.tabIndex===0,role:e.getAttribute('role')}})})()`);
            if(scroll.some(x=>!x.scrolled||!x.keyboard||x.role!=='region'))issues.push({type:'scroll',scroll});
            const input=await evaluate(`(()=>{const e=[...document.querySelectorAll('.mp-grade-score')].find(e=>!e.disabled&&!e.closest('[inert]')&&e.getClientRects().length);if(!e)return null;e.focus();e.value='85';e.dispatchEvent(new Event('input',{bubbles:true}));return {value:e.value,valid:e.checkValidity(),height:e.getBoundingClientRect().height,focused:document.activeElement===e}})()`);
            if(input&&(!input.valid||!input.focused||(width<768&&input.height<44)))issues.push({type:'grade-input',input});
            const filter=await evaluate(`(()=>{const b=[...document.querySelectorAll('.ta-select')].find(e=>!e.closest('[inert]')&&e.getClientRects().length);if(b){b.focus();b.click();return true}return false})()`);
            if(filter){await pause(180);const p=await evaluate(`(()=>{const e=[...document.querySelectorAll('.ta-options')].find(e=>e.getClientRects().length);if(!e)return null;const r=e.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);if(p&&(p.left<0||p.right>width+1||p.top<0||p.bottom>height+1))issues.push({type:'filter',p});await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(160)}
            const csv=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-box-body button')].find(e=>e.textContent.trim()==='Ekspor CSV');if(!b)return false;b.click();return true})()`);
            if(csv){
                await pause(250);
                const dialog=await evaluate(`(()=>{const d=document.querySelector('[aria-label="Ekspor CSV"][role="dialog"]'),r=d.getBoundingClientRect(),all=d.querySelector('[aria-label="Pilih Semua"]');all.click();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,disabled:d.querySelector('button[type="submit"]').disabled}})()`);
                await pause(30);
                const disabled=await evaluate(`document.querySelector('[aria-label="Ekspor CSV"][role="dialog"] button[type="submit"]').disabled`);
                if(dialog.left<0||dialog.right>width+1||dialog.top<0||dialog.bottom>height+1||!disabled)issues.push({type:'csv-dialog',dialog,disabled});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
                if(!await evaluate(`!!document.activeElement.closest('[aria-label="Ekspor CSV"][role="dialog"]')`))issues.push({type:'dialog-focus'});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(250);
            }
            if(page.slug==='asprak-attendance'){
                await evaluate(`(()=>{const cells=[...document.querySelectorAll('.mp-bulk-grade-cell')].filter(e=>!e.closest('[inert]'));if(cells.length>1){cells[0].dispatchEvent(new MouseEvent('mousedown',{bubbles:true,button:0}));cells[1].dispatchEvent(new MouseEvent('mouseenter',{bubbles:false}));window.dispatchEvent(new MouseEvent('mouseup'))}})()`);
                await pause(250);
                const bulk=await evaluate(`(()=>{const d=[...document.querySelectorAll('.mp-assessment-dialog')].find(e=>e.getClientRects().length&&e.getAttribute('aria-label')==='Isi Nilai Terpilih');if(!d)return null;const r=d.getBoundingClientRect(),i=d.querySelector('input[type="number"]');i.value='101';const invalid=!i.checkValidity();i.value='85';return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,invalid,valid:i.checkValidity(),scroll:d.scrollHeight>d.clientHeight}})()`);
                if(!bulk||bulk.left<0||bulk.right>width+1||bulk.top<0||bulk.bottom>height+1||!bulk.invalid||!bulk.valid)issues.push({type:'bulk-dialog',bulk});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(180);
            }
            if(page.slug==='asprak-attendance-detail'){
                await evaluate(`document.querySelector('.mp-card-header [role="button"][aria-expanded]').focus()`);
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});await pause(120);
                if(!await evaluate(`document.querySelector('.mp-card-header [role="button"][aria-expanded]').getAttribute('aria-expanded')==='true'`))issues.push({type:'legacy-filter-keyboard'});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(120);
                if(!await evaluate(`document.activeElement===document.querySelector('.mp-card-header [role="button"][aria-expanded]')`))issues.push({type:'legacy-filter-return-focus'});
            }
            if(page.slug==='koor-components'){
                const weights=await evaluate(`(()=>{const i=document.querySelector('.mp-column-weight');i.focus();i.value='101';const invalid=!i.checkValidity();i.value='10';i.dispatchEvent(new Event('input',{bubbles:true}));const add=[...document.querySelectorAll('.mp-column-footer button')].find(b=>b.textContent.trim()==='Tambah Kolom');add.click();return {invalid,valid:i.checkValidity()}})()`);await pause(100);
                for(let i=0;i<30&&!await evaluate(`document.activeElement.getAttribute('aria-label')==='Nama kolom tambahan 1'`);i++)await pause(50);
                const focus=await evaluate(`({label:document.activeElement.getAttribute('aria-label'),tag:document.activeElement.tagName})`);
                if(!weights.invalid||!weights.valid||focus.label!=='Nama kolom tambahan 1')issues.push({type:'component-weights',weights,focus});
            }
            results.push({page:page.slug,width,height,issues});if(!issues.length)passes++;
            writeFileSync(join(artifacts,'results.json'),JSON.stringify({results,errors},null,2));
            if(width===320){
                const shot=await send('Page.captureScreenshot',{format:'png'});writeFileSync(join(artifacts,page.slug+'-320.png'),Buffer.from(shot.data,'base64'));
                await evaluate(`(()=>{const t=[...document.querySelectorAll('[data-mp-table-scroll]')].find(e=>!e.closest('[inert]')&&e.getClientRects().length);if(t){t.scrollLeft=0;t.scrollIntoView({block:'start'})}})()`);await pause(80);
                const tableShot=await send('Page.captureScreenshot',{format:'png'});writeFileSync(join(artifacts,page.slug+'-table-320.png'),Buffer.from(tableShot.data,'base64'));
            }
        }
        console.log(page.slug+': '+passes+'/'+sizes.length+' viewport checks passed');
    }
    writeFileSync(join(artifacts,'results.json'),JSON.stringify({results,errors},null,2));
    console.log('Artifacts: '+artifacts);
    console.log('JS errors: '+errors.length);
    if(!baseline){assert.deepEqual(errors,[]);assert.equal(results.filter(r=>r.issues.length).length,0,JSON.stringify(results.filter(r=>r.issues.length).slice(0,5)))}
} finally {ws?.close();browser.kill();server.close();}
