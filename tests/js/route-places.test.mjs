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
