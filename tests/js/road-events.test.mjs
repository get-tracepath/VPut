import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source=await readFile(new URL('../../public/roadai-assets/js/road-events.js',import.meta.url),'utf8');
const {bindRoadEvents}=await import('data:text/javascript;base64,'+Buffer.from(source.replace('import { $, post } from "./app.js";','const $=s=>globalThis.nodes[s], post=(...args)=>globalThis.request(...args);')).toString('base64'));
test('events throttle viewport requests and honor 429 without clearing existing events',async()=>{
    const original={setTimeout:globalThis.setTimeout,clearTimeout:globalThis.clearTimeout,now:Date.now};
    const timers=new Map(), listeners={};let counter=0,now=100000,requests=0;
    globalThis.setTimeout=(fn,delay)=>{timers.set(++counter,{fn,at:now+delay});return counter;};
    globalThis.clearTimeout=id=>timers.delete(id);
    Date.now=()=>now;
    const run=async()=>{const [id,t]=[...timers].sort((a,b)=>a[1].at-b[1].at)[0];timers.delete(id);now=t.at;await t.fn();await Promise.resolve();};
    try {
        const status={textContent:''},toggle={dataset:{enabled:'1'},setAttribute(){},classList:{add(){},remove(){},toggle(){}}};
        globalThis.nodes={'#gisEvents':toggle,'#gisEventStatus':status};
        let west=65.5;
        const map={getBounds:()=>({southWest:[west,57.1],northEast:[west+.1,57.2]}),getZoom:()=>12,on:(n,fn)=>listeners[n]=fn,once:(n,fn)=>listeners[n]=fn};
        globalThis.request=async()=>{requests++;if(requests===2)throw Object.assign(Error('Too Many Attempts.'),{status:429,retryAfter:90});return {items:[]};};
        bindRoadEvents(map,{});
        listeners.styleload();await run();assert.equal(requests,1);
        for(let i=0;i<5;i++)listeners.moveend();
        await run();assert.equal(requests,1);
        west=65.8;listeners.moveend();await run();assert.equal(requests,2);
        assert.match(status.textContent,/Пауза/);
        const retry=[...timers.values()][0];assert.ok(retry.at-now>=90000);
        await run();assert.equal(requests,3);
    }finally{globalThis.setTimeout=original.setTimeout;globalThis.clearTimeout=original.clearTimeout;Date.now=original.now;delete globalThis.nodes;delete globalThis.request;}
});
