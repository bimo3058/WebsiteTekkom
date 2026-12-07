// Renders actual Blade pages exported from SQLite :memory:. Never connects to Laravel/Supabase.
import {readFileSync,existsSync,mkdtempSync,writeFileSync,readdirSync} from 'node:fs';
import {tmpdir} from 'node:os';
import {join} from 'node:path';
import {createServer} from 'node:http';
import {spawn} from 'node:child_process';
import assert from 'node:assert/strict';

const root=new URL('../../../../',import.meta.url);
const read=path=>readFileSync(new URL(path,root),'utf8');
const fixtures=process.env.PRACTICUM_SCHEDULING_FIXTURES||join(tmpdir(),'practicum-scheduling-fixtures-stage4');
const manifest=JSON.parse(readFileSync(join(fixtures,'manifest.json'),'utf8'));
const baseline=process.argv.includes('--baseline');
const retry=process.env.SCHEDULING_RETRY_RESULTS?JSON.parse(readFileSync(process.env.SCHEDULING_RETRY_RESULTS,'utf8')).results.filter(r=>r.issues.length):null;
const artifacts=mkdtempSync(join(tmpdir(),baseline?'practicum-scheduling-before-':'practicum-scheduling-after-'));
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
    for(const page of manifest.filter(p=>!process.env.SCHEDULING_PAGE||process.env.SCHEDULING_PAGE.split(',').includes(p.slug))){
        const pageSizes=sizes.filter(([width,height])=>!retry||retry.some(r=>r.page===page.slug&&r.width===width&&r.height===height));
        if(!pageSizes.length)continue;
        let passes=0;
        for(const [width,height] of pageSizes){
            current=page.slug;await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
            await send('Page.navigate',{url:origin+'/page/'+page.slug});
            for(let i=0;i<150;i++){if(await evaluate('location.pathname==='+JSON.stringify('/page/'+page.slug)+' && document.readyState==="complete" && !!window.Alpine && !!document.body.dataset.mpResponsiveReady'))break;await pause(20)}await pause(100);
            const issues=[];
            const state=await evaluate(`(()=>{const b=document.querySelector('.mp-box-body');return {page:document.documentElement.scrollWidth,content:b.scrollWidth,client:b.clientWidth,offenders:[...b.querySelectorAll('*')].filter(e=>e.getClientRects().length&&!e.closest('[data-mp-table-scroll],.mp-calendar-scroll,table,.ta-options,.mp-filter-select-options')&&getComputedStyle(e).position!=='fixed'&&e.getBoundingClientRect().right>innerWidth+1).slice(0,6).map(e=>({tag:e.tagName,cls:e.className,style:e.getAttribute('style')}))}})()`);
            if(state.page>width+1||state.content>state.client+1)issues.push({type:'overflow',state});
            const scroll=await evaluate(`[...document.querySelectorAll('.mp-calendar-scroll,[data-mp-table-scroll]')].filter(e=>e.getClientRects().length&&e.scrollWidth>e.clientWidth).map(e=>{e.scrollLeft=180;return {moved:e.scrollLeft>0,keyboard:e.tabIndex===0}})`);
            if(scroll.some(x=>!x.moved||!x.keyboard))issues.push({type:'local-scroll',scroll});
            const calendar=await evaluate(`(()=>{const e=document.querySelector('.mp-calendar-scroll');if(!e)return false;e.scrollLeft=0;e.focus();return true})()`);
            if(calendar){
                await pause(80);
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});
                await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await pause(160);
                for(let i=0;i<30&&!await evaluate('document.querySelector(".mp-calendar-scroll").scrollLeft>0');i++)await pause(50);
                const sticky=await evaluate(`(()=>{const e=document.querySelector('.mp-calendar-scroll'),keyboard=e.scrollLeft>0;e.scrollTop=180;const r=e.getBoundingClientRect(),day=e.querySelector('thead tr:first-child th:not([rowspan])').getBoundingClientRect(),room=e.querySelector('thead tr:nth-child(2) th').getBoundingClientRect();e.scrollTop=0;return {keyboard,dayTop:day.top-r.top,overlap:day.bottom-room.top}})()`);
                if(!sticky.keyboard||Math.abs(sticky.dayTop-1)>2||sticky.overlap>1)issues.push({type:'calendar-sticky-keyboard',sticky});
            }
            const filter=await evaluate(`(()=>{const b=[...document.querySelectorAll('.mp-filter-select-trigger')].find(e=>e.getClientRects().length);if(!b)return false;b.focus();b.click();return true})()`);
            if(filter){await pause(120);const p=await evaluate(`(()=>{const e=[...document.querySelectorAll('.mp-filter-select-options')].find(e=>e.getClientRects().length);if(!e)return null;const r=e.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);if(p&&(p.left<0||p.right>width+1||p.top<0||p.bottom>height+1))issues.push({type:'filter',p});await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(120)}
            const editor=page.slug.endsWith('-create')||page.slug.endsWith('-draft');
            if(editor){
                await evaluate(`(()=>{const b=[...document.querySelectorAll('button.mp-calendar-slot')].find(e=>!e.disabled);b?.focus();b?.click()})()`);await pause(180);
                const dialog=await evaluate(`(()=>{const d=[...document.querySelectorAll('.mp-schedule-modal[role="dialog"]')].find(e=>e.getClientRects().length);if(!d)return null;const r=d.getBoundingClientRect(),i=d.querySelector('#slot-shift');i.value='0';const invalid=!i.checkValidity();i.value='2';i.dispatchEvent(new Event('input',{bubbles:true}));return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,invalid,valid:i.checkValidity()}})()`);
                if(!dialog||dialog.left<0||dialog.right>width+1||dialog.top<0||dialog.bottom>height+1||!dialog.invalid||!dialog.valid)issues.push({type:'slot-dialog',dialog});
                if(dialog){
                    const n=await evaluate(`document.querySelector('[aria-labelledby="slot-dialog-title"]').querySelectorAll('.ta-select').length`);
                    for(let k=0;k<n;k++){
                        await evaluate(`(()=>{const d=document.querySelector('[aria-labelledby="slot-dialog-title"]'),b=d.querySelectorAll('.ta-select')[${k}];b.focus();b.click()})()`);await pause(100);
                        const p=await evaluate(`(()=>{const e=[...document.querySelectorAll('.ta-options')].find(e=>e.getClientRects().length);if(!e)return null;const r=e.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
                        if(p&&(p.left<0||p.right>width+1||p.top<0||p.bottom>height+1))issues.push({type:'slot-dropdown',k,p});
                        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(50);
                    }
                    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
                    if(!await evaluate(`!!document.activeElement.closest('[role="dialog"]')`))issues.push({type:'modal-keyboard'});
                    await evaluate(`[...document.querySelector('[aria-labelledby="slot-dialog-title"]').querySelectorAll('button')].find(e=>e.textContent.trim()==='Batal').click()`);await pause(180);
                }
            }
            if(page.slug.endsWith('-periods')){
                const valid=await evaluate(`(()=>{const i=document.querySelector('[name="tahun_ajaran"]'),old=i.value;i.value='bad';const invalid=!i.checkValidity();i.value=old;return invalid})()`);if(!valid)issues.push({type:'period-validation'});
            }
            if(page.slug.endsWith('-draft')){
                await evaluate(`document.querySelector('button.mp-calendar-draft-edit')?.click()`);await pause(160);
                const identity=await evaluate(`(()=>{const d=document.querySelector('[aria-labelledby="slot-dialog-title"]');return !!d.getClientRects().length && d.querySelector('fieldset').disabled})()`);
                if(!identity)issues.push({type:'edit-slot-identity'});
                if(identity){
                    await evaluate(`document.querySelector('[aria-labelledby="slot-dialog-title"] button[aria-label="Hapus"]').click()`);await pause(160);
                    if(!await evaluate(`!!document.querySelector('[aria-labelledby="delete-draft-title"]').getClientRects().length`))issues.push({type:'delete-confirmation'});
                    await evaluate(`[...document.querySelector('[aria-labelledby="delete-draft-title"]').querySelectorAll('button')].find(e=>e.textContent.trim()==='Batal').click()`);await pause(160);
                    await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(150);
                }
            }
            if(page.slug.endsWith('-pending')){
                await evaluate(`[...document.querySelectorAll('.mp-box-body button')].find(e=>e.textContent.trim()==='Tarik ke Rancangan')?.click()`);await pause(180);
                const confirm=await evaluate(`(()=>{const d=[...document.querySelectorAll('.mp-confirm-special [role="dialog"]')].find(e=>e.getClientRects().length);if(!d)return null;const r=d.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom}})()`);
                if(!confirm||confirm.left<0||confirm.right>width+1||confirm.top<0||confirm.bottom>height+1)issues.push({type:'withdraw-confirmation',confirm});
                await evaluate(`[...document.querySelectorAll('.mp-confirm-special button')].find(e=>e.getClientRects().length&&e.textContent.trim()==='Batal')?.click()`);await pause(150);
            }
            if(page.slug==='cerc-list-many'){
                await evaluate(`document.querySelector('.mp-schedule-more').click()`);await pause(180);
                const list=await evaluate(`(()=>{const d=document.querySelector('[aria-labelledby="practicum-list-title"]'),r=d.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom,count:d.querySelectorAll('li').length}})()`);
                if(list.left<0||list.right>width+1||list.top<0||list.bottom>height+1||list.count<3)issues.push({type:'practicum-list-dialog',list});
                await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});await pause(180);
            }
            results.push({page:page.slug,width,height,issues});if(!issues.length)passes++;
            writeFileSync(join(artifacts,'results.json'),JSON.stringify({results,errors},null,2));
            if([320,768,1440].includes(width)){const shot=await send('Page.captureScreenshot',{format:'png'});writeFileSync(join(artifacts,page.slug+'-'+width+'.png'),Buffer.from(shot.data,'base64'))}
        }
        console.log(page.slug+': '+passes+'/'+pageSizes.length+' viewport checks passed');
    }
    writeFileSync(join(artifacts,'results.json'),JSON.stringify({results,errors},null,2));
    console.log('Artifacts: '+artifacts);console.log('JS errors: '+errors.length);
    if(!baseline){assert.deepEqual(errors,[]);if(retry)assert.equal(results.length,retry.length,'Every previously failing case must be rerun');assert.equal(results.filter(r=>r.issues.length).length,0,JSON.stringify(results.filter(r=>r.issues.length).slice(0,5)))}
} finally {ws?.close();browser.kill();server.close();}
