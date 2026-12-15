import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';
import assert from 'node:assert/strict';

const source=readFileSync(new URL('../../resources/views/manajemen-praktikum/koordinator/daftar-praktikan.blade.php',import.meta.url),'utf8');
const logic=source.match(/matchesSearch\(p\) \{[\s\S]*?(?=\s*get memberPraktikans)/)[0];
const students=[
    {id:1,nama:'Ayu Satu',nim:'24001',kel:'2'},
    {id:2,nama:'Ayu Dua',nim:'24002',kel:null},
    {id:3,nama:'Budi',nim:'25003',kel:'3'},
    {id:4,nama:'Ayu Empat',nim:'24004',kel:''},
    {id:5,nama:'Citra',nim:'25005',kel:' '},
];
function search(query) {
    const data=vm.runInNewContext('({' + logic + '})');
    data.allPraktikans=students;data.searchQuery=query;
    return Array.from(data.availableSections[0]?.items||[],row=>row.id);
}
test('unassigned students precede assigned students in name searches',()=>{
    assert.deepEqual(search('AYU'),[2,4,1]);
});
test('unassigned priority also applies to NIM searches and empty searches',()=>{
    assert.deepEqual(search('2400'),[2,4,1]);
    assert.deepEqual(search(''),[2,4,5,1,3]);
});
test('search preserves source order and returns no unrelated students',()=>{
    assert.deepEqual(search('tidak ada'),[]);
    assert.deepEqual(students.map(row=>row.id),[1,2,3,4,5]);
});
