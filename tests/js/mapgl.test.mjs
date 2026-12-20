import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../../public/roadai-assets/js/mapgl.js', import.meta.url), 'utf8');
const {lngLat, objectId} = await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
test('MapGL coordinate order is explicitly converted', ()=>{
    assert.deepEqual(lngLat([57.153,65.534]),[65.534,57.153]);
    assert.deepEqual(lngLat(lngLat([57.153,65.534])),[57.153,65.534]);
});
test('click selection preserves long catalog IDs without numeric conversion', ()=>{
    assert.equal(objectId({target:{id:'70030076195691401'}}),'70030076195691401');
    assert.equal(objectId({targetData:{id:'4504235299048514'},target:{id:'x'}}),'4504235299048514');
    assert.equal(objectId({target:{id:'bad?key=x'}}),null);
    assert.equal(objectId({}),null);
});
