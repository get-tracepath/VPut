// Keep a rolling window across scans, including cancelled requests already sent.
const sent = [];
function sleep(ms, signal) {
    return new Promise(resolve => {
        function done() {
            clearTimeout(timer);
            signal.removeEventListener('abort', done);
            resolve();
        }
        const timer = setTimeout(done,ms);
        signal.addEventListener('abort',done,{once:true});
    });
}
export async function scanSections(parts, signal, request, update) {
    const pending = new Set(parts);
    let cursor = 0, retryAt = 0;
    async function worker() {
        while (!signal.aborted && !retryAt && cursor < parts.length) {
            const part = parts[cursor++];
            while (!signal.aborted && !retryAt) {
                while (sent.length && sent[0] <= Date.now()-60500) sent.shift();
                if (sent.length < 28) break;
                update({waiting:true});
                await sleep(Math.max(1,sent[0]+60500-Date.now()),signal);
            }
            if (signal.aborted || retryAt) return;
            sent.push(Date.now());
            let data;
            try {
                data = await request(...part);
            } catch (e) {
                if (signal.aborted) return;
                if (e.status === 429) retryAt = Date.now()+1000*(e.retryAfter || 60);
                update({part,error:e});
                continue;
            }
            if (signal.aborted) return;
            if (!data.offline) pending.delete(part);
            update({part,data});
        }
    }
    await Promise.all([worker(),worker()]);
    return {pending:[...pending],retryAt};
}

export function prioritize(parts,line,center,nearest) {
    if (!center || line.length < 2 || parts.length < 2) return parts;
    const target = nearest(line,{lat:center[0],lon:center[1]});
    let total=0, km=0;
    for (let i=1;i<line.length;i++) {
        const [lat,lon]=line[i], [y,x]=line[i-1];
        total += Math.hypot(lat-y,(lon-x)*Math.cos(lat*Math.PI/180));
        if (i===target) km=total;
    }
    if (!total) return parts;
    const section = km/total*parts.length-0.5;
    return parts.sort((a,b)=>Math.abs(a[0]/3-section)-Math.abs(b[0]/3-section));
}
