// Renders actual Blade pages exported from SQLite :memory:. Never connects to Laravel/Supabase.
import {readFileSync,existsSync,mkdtempSync,writeFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const fixtures=process.env.PRACTICUM_REMAINING_FIXTURES||join(tmpdir(),'practicum-remaining-fixtures-stage6');
const manifest=JSON.parse(readFileSync(join(fixtures,'manifest.json'),'utf8'));
const baseline=process.argv.includes('--baseline');
const artifacts=mkdtempSync(join(tmpdir(),baseline?'practicum-remaining-before-':'practicum-remaining-after-'));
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
    for(const page of manifest.filter(p=>!process.env.REMAINING_PAGE||process.env.REMAINING_PAGE.split(',').includes(p.slug))) {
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
            // Exercise keyboard on actual Blade toggles, then open nested accordions.
            const keyTarget=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-box-body [role="button"][aria-expanded]')].find(e=>e.getClientRects().length);if(!b)return null;b.focus();return b.getAttribute('aria-expanded')})()`);
            if(keyTarget!==null) {
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
                await pause(100);
                if(!await evaluate('document.activeElement.getAttribute("aria-expanded")!=='+JSON.stringify(keyTarget)))issues.push({type:'accordion-keyboard'});
            }
            for(let level=0;level<2;level++) {
                await evaluate(`document.querySelectorAll('.mp-box-body [aria-expanded="false"]').forEach(b=>{if(b.getClientRects().length&&!b.closest('[inert]')&&/^(?:modulOpen|open|expanded)\\s*=/.test(b.getAttribute('@click')||''))b.click()})`);
                await pause(100);
            }
            const state=await evaluate(`(()=>{const b=document.querySelector('.mp-box-body');return {page:document.documentElement.scrollWidth,content:b.scrollWidth,client:b.clientWidth,offenders:[...b.querySelectorAll('*')].filter(e=>e.getClientRects().length&&!e.closest('[data-mp-table-scroll],table,.ta-options')&&getComputedStyle(e).position!=='fixed'&&e.getBoundingClientRect().right>innerWidth+1).slice(0,8).map(e=>({tag:e.tagName,cls:e.className,style:e.getAttribute('style')}))}})()`);
            if(state.page>width+1||state.content>state.client+1)issues.push({type:'overflow',state});
            const scroll=await evaluate(`[...document.querySelectorAll('[data-mp-table-scroll]')].filter(e=>e.getClientRects().length&&e.scrollWidth>e.clientWidth).map(e=>{e.focus();e.scrollLeft=150;return {scrolled:e.scrollLeft>0,keyboard:e.tabIndex===0}})`);
            if(scroll.some(e=>!e.scrolled||!e.keyboard))issues.push({type:'table-scroll',scroll});
            const inputs=await evaluate(`(()=>{const input=[...document.querySelectorAll('.mp-box-body input:not([type=hidden]):not([type=file]),.mp-box-body textarea')].find(e=>!e.disabled&&!e.readOnly&&!e.closest('[inert]')&&e.getClientRects().length);if(!input)return null;input.focus();return {focused:document.activeElement===input,bounded:input.getBoundingClientRect().right<=innerWidth+1}})()`);
            if(inputs&&(!inputs.focused||!inputs.bounded))issues.push({type:'input',inputs});
            if(page.slug.endsWith('-dashboard')||page.slug==='cerc-notifications') {
                const notification=await evaluate(`(async()=>{const b=document.querySelector('[aria-label="Notifikasi"]'),host=b.closest('[x-data]');let resolveLoading;window.__notificationMode='loading';window.fetch=async(url,options={})=>{window.__fixtureWrites.push({url:String(url),method:options.method||'GET'});if(window.__notificationMode==='error')throw new Error('Fixture failure');if(window.__notificationMode==='loading')await new Promise(resolve=>resolveLoading=resolve);return new Response(JSON.stringify({notifications:window.__notificationMode==='items'?[{id:1,title:'Judul notifikasi panjang untuk pemeriksaan',message:'Informasi aktivitas Praktikum '.repeat(8),time:'12 Nov 2026, 09:00 WIB',unread:true,url:'/fixture/notification-target',read_url:'/fixture/read'}]:[]}),{headers:{'Content-Type':'application/json'}})};b.focus();b.click();await new Promise(r=>setTimeout(r,40));const loading=Alpine.$data(host).loading;window.__notificationMode='empty';resolveLoading();await new Promise(r=>setTimeout(r,40));const empty=!Alpine.$data(host).loading&&!Alpine.$data(host).items.length;b.click();window.__notificationMode='error';b.click();await new Promise(r=>setTimeout(r,40));const error=Alpine.$data(host).error;b.click();window.__notificationMode='items';b.click();await new Promise(r=>setTimeout(r,40));const panel=document.getElementById('mp-notification-panel'),rect=panel.getBoundingClientRect();return {loading,empty,error,entries:panel.querySelectorAll('a').length,left:rect.left,right:rect.right,top:rect.top,bottom:rect.bottom}})()`);
                if(!notification.loading||!notification.empty||!notification.error||notification.entries!==1||notification.left<0||notification.right>width+1||notification.top<0||notification.bottom>height+1)issues.push({type:'notification-states',notification});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                if(!await evaluate(`document.activeElement.getAttribute('aria-label')==='Notifikasi'`))issues.push({type:'notification-keyboard'});
            }
            if(['koor-announcements','asprak-announcements','admin-practicums','admin-courses'].includes(page.slug)) {
                const opened=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-box-body button')].find(e=>e.getClientRects().length&&/^(Buat Pengumuman|Tambah Praktikum|Tambah Mata Kuliah)$/.test(e.textContent.trim()));if(!b)return false;b.focus();b.click();return true})()`);
                await pause(250);
                const modal=await evaluate(`(()=>{const d=[...document.querySelectorAll('[role=dialog][aria-modal=true]')].find(e=>e.getClientRects().length);if(!d)return null;const r=d.getBoundingClientRect(),field=d.querySelector('input[required]:not([type=hidden]),textarea[required]');return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,invalid:field?!field.checkValidity():true}})()`);
                if(!opened||!modal||modal.left<0||modal.right>width+1||modal.top<0||modal.bottom>height+1||!modal.invalid)issues.push({type:'create-dialog',modal,opened});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
                if(!await evaluate(`!!document.activeElement.closest('[role=dialog][aria-modal=true]')`))issues.push({type:'dialog-keyboard'});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                await pause(250);
            }
            if(['asprak-announcements','admin-practicums','admin-courses'].includes(page.slug)) {
                for(let i=0;i<50;i++){if(await evaluate(`![...document.querySelectorAll('[role=dialog][aria-modal=true]')].some(e=>e.getClientRects().length)`))break;await pause(20)}
                await evaluate(`(()=>{const t=document.querySelector('.mp-box-body .mp-action-trigger');t.scrollIntoView({block:'center',inline:'nearest'});t.click()})()`);
                await pause(100);
                const editReady=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-action-panel button')].find(e=>e.getClientRects().length&&/^Edit (Pengumuman|Praktikum|Mata Kuliah)$/.test(e.textContent.trim()));if(!b)return false;b.focus();return true})()`);
                if(!editReady)issues.push({type:'edit-action-unavailable'});
                else {
                    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13,text:'\r',unmodifiedText:'\r'});
                    await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
                    await pause(250);
                    const edit=await evaluate(`(()=>{const d=[...document.querySelectorAll('[role=dialog][aria-modal=true]')].find(e=>e.getClientRects().length);if(!d)return null;const r=d.getBoundingClientRect();return {name:d.getAttribute('aria-label'),left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
                    if(!edit||!edit.name.startsWith('Edit')||edit.left<0||edit.right>width+1||edit.top<0||edit.bottom>height+1)issues.push({type:'edit-dialog',edit});
                    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
                    await pause(250);
                }
            }
            if(page.slug==='admin-staffing') {
                const actions=await evaluate(`[...document.querySelectorAll('.mp-staffing-actions button')].map(b=>({width:b.getBoundingClientRect().width,height:b.getBoundingClientRect().height}))`);
                if(width<1024&&actions.some(b=>b.width<120||b.height<44))issues.push({type:'staffing-action-size',actions});
                await evaluate(`[...document.querySelectorAll('.mp-box-body button')].find(b=>(b.getAttribute('@click')||'').includes('roleModalOpen = true')).click()`);
                await pause(120);
                const d=await evaluate(`(()=>{const d=document.querySelector('[aria-label="Kelola Role Praktikum"][role=dialog]'),r=d.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
                if(d.left<0||d.right>width+1||d.top<0||d.bottom>height+1)issues.push({type:'staffing-dialog',d});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
                if(!await evaluate(`!!document.activeElement.closest('[aria-label="Kelola Role Praktikum"][role=dialog]')`))issues.push({type:'staffing-focus'});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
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
