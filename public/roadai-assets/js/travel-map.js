const panel=document.querySelector('[data-travel-map]');
const places=JSON.parse(panel.dataset.points);
const svg=panel.querySelector('svg');
const caption=panel.querySelector('output');
const toScreen=p=>[+p.lon,Math.asinh(Math.tan(+p.lat*Math.PI/180))*180/Math.PI];
const coords=places.map(toScreen);
const extent=axis=>coords.reduce(([lo,hi],p)=>[Math.min(lo,p[axis]),Math.max(hi,p[axis])],[Infinity,-Infinity]);
const [west,east]=extent(0),[south,north]=extent(1);
const scale=Math.min(570/Math.max(.01,east-west),230/Math.max(.01,north-south));
function select(i) {
    panel.querySelector('select').selectedIndex=i;
    const p=places[i];
    caption.textContent=p.name+' · '+Number(p.lat).toFixed(3)+', '+Number(p.lon).toFixed(3);
    svg.querySelector('[aria-pressed=true]')?.setAttribute('aria-pressed','false');
    svg.children[i].setAttribute('aria-pressed','true');
    const link=panel.querySelector('a');
    link.href=link.dataset.url+'?'+new URLSearchParams({from:p.name});
}
coords.forEach(([x,y],i)=>{
    const dot=document.createElementNS(svg.namespaceURI,'circle');
    dot.setAttribute('cx',320+(x-(west+east)/2)*scale);
    dot.setAttribute('cy',150-(y-(south+north)/2)*scale);
    dot.setAttribute('r',10);
    dot.setAttribute('tabindex','0');
    dot.setAttribute('role','button');
    dot.setAttribute('aria-label',places[i].name);
    dot.addEventListener('click',()=>select(i));
    dot.addEventListener('keydown',e=>{
        if(e.key==='Enter'||e.key===' '){e.preventDefault();select(i);}
    });
    svg.append(dot);
});
panel.querySelector('select').onchange=e=>select(+e.target.value);
select(0);
