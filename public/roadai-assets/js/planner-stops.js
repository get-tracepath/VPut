export function stationPlan(km, rate, tank, left, reserve, places) {
    if (![km,rate,tank,left,reserve].every(Number.isFinite) || km<=0 || rate<=0 || tank<=0 ||
        left>tank || left<=reserve || reserve<0) return null;
    const stops=[];
    let at=0, reach=100*(left-reserve)/rate;
    const stations = places.filter(p=>p.kind==='АЗС').sort((a,b)=>a.progress-b.progress);
    while (reach<km && stops.length<10) {
        const station=stations.filter(p=>p.progress>at && p.progress+2*p.offset/1000<=reach).at(-1);
        if (!station) break;
        stops.push(station);
        at=station.progress;
        reach=at+100*(tank-reserve)/rate-2*station.offset/1000;
    }
    return {stops,reach,complete:reach>=km};
}
export function dailyPlan(km, minutes, hours, places) {
    if (!(km>0 && minutes>0 && hours>=1 && hours<=12)) return [];
    const count=Math.ceil(minutes/(60*hours));
    const hotels=places.filter(p=>p.kind==='Отели');
    const days=[];
    for (let i=1;i<=count;i++) {
        const end=km*i/count;
        const hotel=i===count ? null : hotels.filter(p=>Math.abs(p.progress-end)<Math.min(40,km/count/3))
            .sort((a,b)=>Math.abs(a.progress-end)-Math.abs(b.progress-end))[0];
        days.push({end,hotel});
    }
    return days;
}

// Bucket city centres by latitude, then project each candidate onto the road.
export function nearbyCities(line,cities,points,radius) {
    const buckets=new Map(),best=new Map(),skip=new Set(points.map(p=>p.name.toLowerCase()));
    for (const [name,[lat,lon]] of Object.entries(cities)) {
        if(skip.has(name.toLowerCase())) continue;
        const key=Math.floor(lat*10);
        if(!buckets.has(key)) buckets.set(key,[]);
        buckets.get(key).push({name,lat,lon});
    }
    const pad=radius/111;
    let length=0;
    for(let i=1;i<line.length;i++) {
        const [y,x]=line[i-1],[v,u]=line[i];
        const scale=Math.cos((y+v)*Math.PI/360);
        const dx=(u-x)*scale,dy=v-y,len=Math.hypot(dx,dy);
        if(!len) continue;
        const last=Math.floor((Math.max(y,v)+pad)*10);
        for(let k=Math.floor((Math.min(y,v)-pad)*10);k<=last;k++) {
            for(const p of buckets.get(k)||[]) {
                if(p.lon<Math.min(x,u)-pad/scale || p.lon>Math.max(x,u)+pad/scale) continue;
                const px=(p.lon-x)*scale,py=p.lat-y;
                const t=Math.max(0,Math.min(1,(px*dx+py*dy)/(len*len)));
                const offset=111*Math.hypot(px-t*dx,py-t*dy);
                if(offset>radius || offset>=(best.get(p.name)?.offset??Infinity)) continue;
                best.set(p.name,{...p,offset,progress:length+t*len*111});
            }
        }
        length+=111*len;
    }
    return [...best.values()].filter(p=>p.progress>1 && p.progress<length-1).sort((a,b)=>a.progress-b.progress);
}
