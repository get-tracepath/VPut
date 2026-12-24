import {$} from './app.js';
import {stationPlan,dailyPlan,nearbyCities} from './planner-stops.js?v=2';

export function bindSuggestions({fields,n,text,cities,filters,current,reserve,showStop,changeCategories,calculate}) {
    const stopPanel = $('#stopPlan');
    function renderTowns() {
        const {line,points}=current();
        const panel=$('#townOptions');
        panel.replaceChildren();
        if (!line.length || !$('#alongRoute').open) return;
        for (const p of nearbyCities(line,cities,points,+$('#cityRadius').value)) {
            const button=document.createElement('button');
            button.type='button';
            button.className='soft';
            button.textContent=p.name+' · '+p.offset.toFixed(1)+' км';
            button.onclick=()=>{
                if(reserve(p)) button.textContent='Выбрано · '+p.name;
                else text('routeState','До 12 точек в маршруте.');
            };
            panel.append(button);
        }
        if(!panel.childElementCount) panel.textContent='В этом радиусе других городов из справочника нет.';
    }
    $('#cityRadius').onchange=renderTowns;
    $('#alongRoute').ontoggle=renderTowns;
    function planStops() {
        const {key,found}=current();
        stopPanel.replaceChildren();
        const km=n('km'), minutes=n('minutes');
        const add=(label,place)=>{
            const el=document.createElement(place?'button':'p');
            el.textContent=label;
            if(place) {
                el.type='button';
                el.className='soft';
                el.onclick=()=>showStop(place);
            }
            stopPanel.append(el);
        };
        if (!key) {add('Сначала постройте маршрут на карте.');return;}
        const tank=Number($('#tankSize').value),left=Number($('#tankLeft').value),reserve=Number($('#tankReserve').value);
        const rate=n('consumption')*(n('factor')||1);
        const fuel=stationPlan(km,rate,tank,left,reserve,found);
        if(fuel) {
            add('Расчётный запас хода до резерва · '+Math.floor((left-reserve)*100/rate)+' км');
            for (const p of fuel.stops) add('АЗС · '+p.progress+' км · '+p.name,p);
            if(!fuel.complete) add('После '+Math.floor(fuel.reach)+' км запас не подтверждён. Уточните заправки по пути.');
        } else add('Для расчёта АЗС проверьте расход, бак, остаток и резерв.');
        const days=dailyPlan(km,minutes,+$('#driveHours').value,found);
        if(!days.length) add('Укажите от 1 до 12 часов в день.');
        for(const [i,{end,hotel}] of days.entries()) {
            add('День '+(i+1)+' · до '+Math.round(end)+' км · '+(i===days.length-1?'Прибытие':hotel?.name||'Подберите ночлег'),hotel);
        }
        if(days.length>1 && days.length<=365) {
            const btn=document.createElement('button');
            btn.type='button';
            btn.textContent='В бюджет · дней '+days.length+', ночей '+(days.length-1);
            btn.onclick=()=>{
                fields.days.value=days.length;
                fields.nights.value=days.length-1;
                fields.nights.dispatchEvent(new Event('input',{bubbles:true}));
                calculate();
            };
            stopPanel.append(btn);
        }
    }
    $('#suggestStops').onclick=()=>{
        if(!current().key) {planStops();return;}
        let changed=false;
        for(const f of filters) if(['АЗС','Отели'].includes(f.value)&&!f.checked) {f.checked=true;changed=true;}
        if(changed) changeCategories();
        planStops();
    };
    return {planStops,renderTowns};
}
