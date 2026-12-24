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
