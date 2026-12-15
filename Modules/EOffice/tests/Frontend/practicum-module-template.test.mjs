import {readFileSync} from 'node:fs';
import test from 'node:test';
import assert from 'node:assert/strict';
import {createRequire} from 'node:module';
// Resolve the root project's declared test dependency, not leftover module node_modules.
const postcss = createRequire(new URL('../../../../package.json', import.meta.url))('postcss');

const source=readFileSync(new URL('../../resources/views/manajemen-praktikum/koordinator/modul.blade.php',import.meta.url),'utf8');
test('module CSS and inline styles parse without Blade interpolation or empty rules',()=>{
    const styles=[...source.matchAll(/<style>([\s\S]*?)<\/style>/g)].map(match=>match[1]);
    for(const match of source.matchAll(/\bstyle="([^"]*)"/g)) {
        assert.ok(!match[1].includes('{{'),'Blade should not be embedded in CSS');
        styles.push('element {'+match[1]+'}');
    }
    assert.ok(styles.length>0);
    for(const css of styles) {
        const root=postcss.parse(css);
        root.walkRules(rule=>assert.ok(rule.nodes.length>0,'Empty CSS rule'));
    }
});
test('native confirmation handlers contain valid JavaScript without Blade expressions',()=>{
    const handlers=[...source.matchAll(/\bon(?:submit|click)="([^"]+)"/g)];
    assert.ok(handlers.length>=3);
    for(const [,code]of handlers) {
        assert.ok(!code.includes('{{'));
        assert.doesNotThrow(()=>new Function('event',code));
    }
    assert.ok(source.includes("return confirm('Tarik pengajuan dari dosen?')"));
    assert.ok(source.includes("return confirm('Batalkan draft ini?')"));
});
test('responsive breakpoints and existing badge colors remain unchanged',()=>{
    assert.ok(source.includes('@media (width <= 768px)'));
    assert.ok(!source.includes('@media (max-width:'));
    assert.ok(!source.includes('@media (max-inline-size:'));
    assert.match(source,/\.proposal-state-ready\s*\{\s*color:#047857;background:#ECFDF5;border-color:#A7F3D0;/);
    assert.match(source,/\.proposal-state-running\s*\{\s*color:#1D4ED8;background:#EFF6FF;border-color:#BFDBFE;/);
    assert.match(source,/\.proposal-item-removed\s*\{\s*color:#DC2626;background:#FEF2F2;/);
});
