import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
const source = await readFile(new URL('../../public/roadai-assets/js/mapgl.js', import.meta.url), 'utf8');
const {lngLat, objectId, createMapGL, groupPlaces, markerArt, categoryOf} = await import('data:text/javascript;base64,'+Buffer.from(source).toString('base64'));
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

test('MapGL uses traffic and preserves markers between incremental results', () => {
    const made=[], events={};
    class StubMap {
        constructor(_box,options){assert.equal(options.trafficOn,true);}
        on(name,cb){events[name]=cb;}
        once(name,cb){events[name]=cb;}
        setControlsLayoutPadding(){}
        destroy(){}
    }
    class StubMarker {
        constructor(_map, options){this.node=options.html;made.push(this);}
        on(_name,cb){this.cb=cb;}
        destroy(){this.destroyed=true;}
    }
    globalThis.window={mapgl:{Map:StubMap,Marker:StubMarker,HtmlMarker:StubMarker}};
    globalThis.document={createElement:()=>({style:{},setAttribute(){},addEventListener(_name,cb){this.cb=cb;}})};
    globalThis.ResizeObserver=class {observe(){} disconnect(){}};
    const box={parentElement:{querySelector:()=>({offsetHeight:20})}};
    const gis=createMapGL(box,'demo',()=>{},()=>{},()=>{});
    events.styleload();
    const base={coords:[],points:[],line:[],others:[],stretches:[],crossings:[],fit:false};
    const a={lat:57.1,lon:65.5,kind:'АЗС'},b={lat:57.2,lon:65.6,kind:'Отели'};
    let selected;
    gis.render({...base,items:[a],select:i=>selected=i});
    gis.render({...base,items:[b,a],select:i=>selected=i});
    assert.equal(made.length,2);
    assert.equal(made[0].node.title,"АЗС · 1");
    assert.equal(made[1].node.title,"Отели · 1");
    assert.notEqual(made[0].node.innerHTML, made[1].node.innerHTML);
    made[0].node.cb({stopPropagation(){}});
    assert.equal(selected,1);
    gis.render({...base,items:[b],select:()=>{}});
    assert.equal(made[0].destroyed,true);
});

test('custom tools are registered after native controls in the right stack', () => {
    const events = {}, calls = [];
    class StubMap {
        constructor(_box, options){calls.push('native'); assert.equal(options.trafficControl,'topRight');}
        on(name,cb){events[name]=cb;}
        once(name,cb){events[name]=cb;}
        setControlsLayoutPadding(){}
    }
    const group={hidden:true};
    class StubControl {
        constructor(_map,_html,options){calls.push('custom');assert.equal(options.position,'topRight');}
        getContainer(){return {append(node){assert.equal(node,group);}};}
    }
    globalThis.window={mapgl:{Map:StubMap,Control:StubControl}};
    globalThis.ResizeObserver=class {observe(){} disconnect(){}};
    const box={parentElement:{querySelector:s=>s==='#gisTools'?group:{offsetHeight:20},append(){}}};
    createMapGL(box,'demo',()=>{},()=>{},()=>{});
    events.styleload();
    assert.deepEqual(calls,['native','custom']);
    assert.equal(group.hidden,false);
});

test('small map docks the custom controls without hiding native controls', () => {
    const events={}, group={hidden:true}, native={style:{},append(node){node.parentElement=this;}}, dock={append(node){node.parentElement=this;}};
    let resize;
    class StubMap {
        constructor(_box,options){assert.equal(options.zoomControl,'topRight');assert.equal(options.trafficControl,'topRight');}
        on(name,cb){events[name]=cb;}
        once(name,cb){events[name]=cb;}
        setControlsLayoutPadding(){}
    }
    class StubControl { getContainer(){return native;} }
    globalThis.window={mapgl:{Map:StubMap,Control:StubControl}};
    globalThis.ResizeObserver=class {constructor(fn){resize=fn;} observe(){} disconnect(){}};
    const box={clientWidth:360,clientHeight:420,parentElement:{querySelector:s=>s==='#gisTools'?group:s==='#mobileToolsDock'?dock:{offsetHeight:48},append(){}}};
    createMapGL(box,'demo',()=>{},()=>{},()=>{});
    events.styleload();
    assert.equal(group.parentElement,dock);
    assert.equal(native.style.display,'none');
    box.clientWidth=1000;box.clientHeight=700;resize();
    assert.equal(group.parentElement,native);
    assert.equal(native.style.display,'');
});

test('city and route markers cluster by zoom, keep their indexes and omit offscreen places', () => {
    const bounds = {southWest:[65,57], northEast:[66,58]};
    const places = [{lon:40,lat:57}, ...Array.from({length:1000}, (_,i)=>({lon:65.53+i/100000,lat:57.15}))];
    const distant = groupPlaces(places, 9, bounds);
    assert.ok(distant.length <= 2);
    assert.equal(distant.reduce((n,g)=>n+g.count,0),1000);
    const near = groupPlaces(places, 18, bounds);
    assert.equal(near.length,1000);
    assert.equal(near[0].index,1);
    assert.equal(near[999].index,1000);
});

test('clusters expose category artwork, a small count and every category in their label', () => {
    const places = Array.from({length:200}, (_,i) => ({category:'Автозаправочные станции',lat:57.15,lon:65.53+i/100000}));
    assert.equal(categoryOf({category:'Гостиницы'}), 'Отели');
    assert.equal(categoryOf({query:'кафе'}), 'Еда');
    assert.equal(categoryOf({category:'АЗС',query:'магазины'}), 'АЗС');
    const [g] = groupPlaces(places, 6);
    assert.equal(g.counts.АЗС,200);
    const art = markerArt(g.counts, g.count);
    assert.match(art.html, /<svg/);
    assert.match(art.html, /<b [^>]+>200<\/b>/);
    const mixed = markerArt({АЗС:4,Еда:3,Отели:1},8);
    assert.equal(mixed.html.match(/<svg/g).length,2);
    assert.equal(mixed.label,'АЗС · 4, Еда · 3, Отели · 1');
    let previous = 1;
    for (let z=7;z<=18;z++) {
        const groups = groupPlaces(places,z);
        assert.ok(groups.length>=previous);
        previous = groups.length;
    }
    assert.equal(previous,places.length);
});
