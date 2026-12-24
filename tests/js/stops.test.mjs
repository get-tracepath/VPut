import {test} from 'node:test';
import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
async function load(name) {
    const source=await readFile(new URL('../../public/roadai-assets/js/'+name+'.js',import.meta.url));
    return import('data:text/javascript;base64,'+source.toString('base64'));
}
const {dailyPlan,stationPlan}=await load('planner-stops');
const {scanSections}=await load('planner-places');
test('fuel stops respect reserve and do not bridge unknown sections',()=>{
    const stations=[190,580].map(progress=>({progress,kind:'АЗС',offset:100}));
    assert.equal(stationPlan(900,10,50,30,10,stations).complete,true);
    assert.equal(stationPlan(900,10,50,30,10,stations.slice(1)).complete,false);
    assert.equal(stationPlan(900,10,50,60,10,stations),null);
});
test('overnights use actual nearby hotels only',()=>{
    const hotel={kind:'Отели',progress:495};
    const days=dailyPlan(1500,1200,8,[hotel]);
    assert.equal(days.length,3);
    assert.equal(days[0].hotel,hotel);
    assert.ok(!days[1].hotel);
});
test('only failed and offline sections are retried',async()=>{
    const signal=new AbortController().signal;
    const result=await scanSections([[0],[3],[6]],signal,async start=>{
        if(start===3)throw new Error();
        return {offline:start===6};
    },()=>{});
    assert.deepEqual(result.pending,[[3],[6]]);
});
test('rate limit keeps unsent sections and respects retry after',async()=>{
    const result=await scanSections([[0],[3],[6],[9]],new AbortController().signal,async()=>{
        throw {status:429,retryAfter:30};
    },()=>{});
    assert.equal(result.pending.length,4);
    assert.ok(result.retryAt>Date.now());
});
test('city suggestions project onto segments and follow driving direction',async()=>{
    const {nearbyCities}=await load('planner-stops');
    const line=[[57,61],[57,63],[57,65]];
    const towns={East:[57,64],West:[57.01,62],Far:[57.3,62],Start:[57,61],Stop:[57,62.2]};
    const names=()=>nearbyCities(line,towns,[{name:'Stop'}],5).map(p=>p.name);
    assert.deepEqual(names(),['West','East']);
    line.reverse();
    assert.deepEqual(names(),['East','West']);
});
