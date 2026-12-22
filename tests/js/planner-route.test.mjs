import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const source = await readFile(new URL('../../public/roadai-assets/js/planner-route.js', import.meta.url), 'utf8');
const { sameEnds, nearestPointIndex, scanParts } = await import('data:text/javascript;base64,' + Buffer.from(source).toString('base64'));

test('route endpoints recognise duplicate names and coordinates', () => {
    assert.ok(sameEnds([{name: ' Тюмень ', lat: 57, lon: 65}, {name: 'тюмень', lat: 58, lon: 66}]));
    assert.ok(sameEnds([{name: 'А', lat: 57, lon: 65}, {name: 'Б', lat: 57, lon: 65}]));
    assert.equal(sameEnds([{name: 'А', lat: 57, lon: 65}, {name: 'Б', lat: 58, lon: 66}]), false);
});

test('nearest point uses actual route order', () => {
    assert.equal(nearestPointIndex([[57,65], [57,66], [57,67]], {lat: 57, lon: 66.1}), 1);
});

test('long scans cover every fifty-kilometre section', () => {
    assert.deepEqual(scanParts(150, ''), [[null,1]]);
    assert.deepEqual(scanParts(3200, '24'), [[24,1]]);
    const parts = scanParts(3200, '').sort((a,b) => a[0]-b[0]);
    assert.deepEqual(parts.map(p => p[0]), Array.from({length:22}, (_,i)=>i*3));
    assert.ok(parts.every(p=>p[1]===3));
    assert.ok(parts.at(-1)[0]*50 < 3200 && (parts.at(-1)[0]+3)*50>=3200);
});
