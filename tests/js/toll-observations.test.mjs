import test from 'node:test';
import assert from 'node:assert/strict';
import {extract} from '../../scripts/toll-observations.mjs';

const barrier = tariff => ({
    date: '2026-12-31T12:00:00Z', timeZone: 'Europe/Moscow',
    tariff: [{vehicleClass:1, tariff, orderId:1, periodDayId:1}]
});
const data = (isTrip, highwayAlias = 'm12') => {
    const legs = ['a','b','c'].map(tollwayAlias => ({isToll:true, highwayAlias, tollwayAlias}));
    const edges = legs.map((leg,i) => ({...leg, barriers:isTrip && i < 2 ? [] : [barrier(isTrip ? 150 : 50)]}));
    return {route:{legs},tariffs:[{edges,isTrip,highwayAlias,direction:'backwards',total:150}]};
};

test('a through fare does not become an individual section price', () => {
    const prices = extract(data(true));
    assert.deepEqual(Object.keys(prices), ['-a|b|c']);
    assert.equal(prices['-a|b|c'].rub,150);
});

test('open system requires a matching sum, passenger class and supported operator', () => {
    const d = data(false,'m4');
    assert.deepEqual(Object.keys(extract(d)),['-a','-b','-c']);
    d.tariffs[0].edges[0].barriers[0].tariff[0].vehicleClass = 2;
    assert.equal(extract(d)['-a'], undefined);
    d.tariffs[0].total++;
    assert.deepEqual(extract(d),{});
    assert.deepEqual(extract(data(false,'m1-sdkp')),{});
});
