import test from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';

const source = await readFile(new URL('../../public/roadai-assets/js/route-places.js', import.meta.url));
const {routeResults,placeCount} = await import('data:text/javascript;base64,' + source.toString('base64'));

test('refresh only incomplete sections and replace stale places without losing adjacent results', () => {
    const first = [0,3], last = [3,3];
    const results = routeResults([first,last]);
    const fuel = {lat:50,lon:50,progress:149,kind:'АЗС',offset:100};
    const old = {...fuel,lat:51,progress:160};
    results.receive(last,{offline:true,items:[old]});
    assert.deepEqual(results.receive(first,{items:[fuel]}),[fuel,old]);
    assert.deepEqual([...results.pending],[last]);
    assert.deepEqual(results.receive(last,{items:[{...fuel,offset:200}]}),[fuel]);
    assert.equal(results.pending.size,0);
});

test('place counter uses Russian plurals', () => {
    assert.equal(placeCount(21),'Найдено 21 место');
    assert.equal(placeCount(22),'Найдено 22 места');
    assert.equal(placeCount(112),'Найдено 112 мест');
    assert.equal(placeCount(139),'Найдено 139 мест');
});

test('partial retries retain old markers and clear the date only after full recovery', () => {
    const part = [0,3], r = routeResults([part]);
    const a = {lat:50, lon:50, progress:1, kind:'АЗС'};
    const b = {...a,lat:51,progress:2};
    r.receive(part, {partial_update:true, stale_since:'2026-12-17', items:[a]});
    assert.deepEqual(r.receive(part,{partial_update:true,items:[b]}),[a,b]);
    assert.equal(r.staleSince,'2026-12-17');
    assert.deepEqual(r.receive(part,{partial_update:false,items:[b]}),[b]);
    assert.equal(r.staleSince,undefined);
    assert.equal(r.pending.size,0);
});
