// Only public fare fields. Never persist widget sessions, directions or user routes.
export function extract(data) {
    const prices = {};
    const legs = data.route.legs.filter(l => l.isToll);
    const add = (aliases, trip, barrier, rub, from, to) => {
        if (!barrier?.date || !Number.isInteger(rub) || rub <= 0 || !aliases.length) return;
        if (!Number.isFinite(Date.parse(barrier.date)) || !['Europe/Moscow','Europe/Samara','Asia/Yekaterinburg'].includes(barrier.timeZone)) return;
        const rate = barrier.tariff.find(t => t.vehicleClass === 1 && t.tariff === rub);
        if (!rate || !['backwards', 'forwards'].includes(trip.direction)) return;
        const key = (trip.direction === 'backwards' ? '-' : '+') + aliases.join('|');
        prices[key] = {from, to, rub, at:barrier.date, zone:barrier.timeZone, order:rate.orderId, period:rate.periodDayId};
    };
    for (const t of data.tariffs) {
        if (['m11-szkk','msd-n','msd-s','m1-sdkp','m1-nkd'].includes(t.highwayAlias)) continue;
        if (t.isTrip) {
            const path = [...new Set(legs.filter(l => l.highwayAlias === t.highwayAlias).map(l => l.tollwayAlias))];
            const aliases = path.slice(path.indexOf(t.edges[0].tollwayAlias),path.indexOf(t.edges.at(-1).tollwayAlias)+1);
            if (aliases[0] !== t.edges[0].tollwayAlias || aliases.at(-1) !== t.edges.at(-1).tollwayAlias) continue;
            const paid = t.edges.flatMap(e => e.barriers).filter(b => b.tariff?.length);
            if (paid.length === 1) add(aliases,t,paid[0],t.total,t.fromTitle,t.toTitle);
        } else {
            const paid = t.edges.flatMap(e => e.barriers.filter(b => b.tariff?.length));
            if (paid.reduce((sum,b) => sum + b.tariff[0].tariff,0) !== t.total) continue;
            for (const e of t.edges) {
                const barriers = e.barriers.filter(b => b.tariff?.length);
                if (barriers.length === 1) add([e.tollwayAlias],t,barriers[0],barriers[0].tariff[0].tariff,e.fromTitle,e.toTitle);
            }
        }
    }
    return prices;
}
