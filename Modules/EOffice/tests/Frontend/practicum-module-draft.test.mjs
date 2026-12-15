import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

function setup(fetch) {
    const context = {window:{},setTimeout,clearTimeout,fetch,FormData:class{constructor(form){this.value=form.value;}}};
    vm.runInNewContext(readFileSync(new URL('../../../../public/js/practicum-module-draft.js',import.meta.url),'utf8'),context);
    const editor=context.window.moduleDraftEditor();
    const label={textContent:'',style:{}};
    const form={dataset:{},value:'A',action:'/draft',checkValidity:()=>true,querySelector:()=>label,reportValidity(){}};
    editor.$el={querySelectorAll:()=>[form]};
    return {editor,form,label};
}

test('autosave serializes edits and retains the latest typed value',async()=>{
    let release;const calls=[];
    const {editor,form,label}=setup(async(url,options)=>{
        calls.push(options.body.value);
        if(calls.length===1)await new Promise(resolve=>release=resolve);
        return {ok:true,json:async()=>({})};
    });
    editor.mark(form);const saving=editor.save(form);
    form.value='B';editor.mark(form);release();await saving;
    assert.deepEqual(calls,['A','B']);
    assert.equal(form.dataset.dirty,'0');
    assert.equal(label.textContent,'Tersimpan');
});

test('proposal submission waits until autosave finishes',async()=>{
    let release;const {editor,form}=setup(async()=>{await new Promise(resolve=>release=resolve);return {ok:true,json:async()=>({})};});
    let sent=0,blocked=false;
    const proposal={matches:()=>false,requestSubmit(){sent++;}};
    editor.mark(form);
    const submitting=editor.submit({target:proposal,preventDefault(){blocked=true;}});
    assert.equal(blocked,true);assert.equal(sent,0);
    release();await submitting;assert.equal(sent,1);
});

test('failed save keeps changes dirty and blocks proposal submission',async()=>{
    const {editor,form,label}=setup(async()=>({ok:false,json:async()=>({errors:{nama:['Tidak dapat disimpan']}})}));
    let sent=0;
    editor.mark(form);
    await editor.submit({target:{matches:()=>false,requestSubmit(){sent++;}},preventDefault(){}});
    assert.equal(sent,0);assert.equal(form.dataset.dirty,'1');
    assert.equal(label.textContent,'Tidak dapat disimpan');
});
