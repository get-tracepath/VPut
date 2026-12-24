const node = (tag, text="", cls="") => {
    const el=document.createElement(tag); el.textContent=text; el.className=cls; return el;
};
function link(title,url) {
    const a=node("a",title,"placeLink");a.href=url;
    if(/^https?:/.test(url)){a.target="_blank";a.rel="noopener noreferrer";}
    return a;
}
function fact(root,label,value) {
    if(!value)return;
    const row=node("div","","placeFact");
    row.append(node("small",label),typeof value==="string"?node("div",value):value);
    root.append(row);
}
export function renderPlace(root,item,{select,alternatives,route,building,valid,summary,back}) {
    const body=node("div","","placeBody");
    root.replaceChildren(body);
    const isBuilding=item.type==="building";
    const profile=/^\d{1,24}$/.test(item.id||"")?"https://2gis.ru/"+(isBuilding?"geo/":"firm/")+item.id:null;
    summary.replaceChildren();
    if(item.rating)summary.append(node("strong","★ "+item.rating.toLocaleString("ru-RU"),"placeRating"));
    if(item.count>0)summary.append(node("span","Отзывов · "+item.count));
    else if(item.rating_count>0)summary.append(node("span","Оценок · "+item.rating_count));
    if(route && item.distance!=null)summary.append(node("span",item.distance+" м от отметки"));
    summary.hidden=!summary.childElementCount;

    if(back){
        const button=node("button","← К списку организаций","soft");
        button.type="button";
        button.onclick=back;
        body.append(button);
    }
    const address=[!isBuilding && item.address!==item.name && item.address,item.location_hint].filter(Boolean).join(" · ");
    if(address)body.append(node("div",address));
    if(isBuilding && item.address && item.name!==item.address)body.append(node("div",item.name));
    fact(body,"График",item.hours?.join("\n"));
    for(const c of item.contacts||[]){
        if(c.type==="phone"){
            const digits=c.value.replace(/[ ()-]/g,"");
            if(/^\+?\d{6,16}$/.test(digits))body.append(link(c.value,"tel:"+digits));
        }else if(c.type==="site" && /^https?:\/\//i.test(c.value))body.append(link("Сайт ↗",c.value));
    }
    if(item.fuels?.length)fact(body,"Топливо",item.fuels.join(" · "));
    if(item.services?.length || item.description){
        const details=node("details");
        details.append(node("summary","Подробнее"));
        if(item.description)details.append(node("p",item.description));
        if(item.services?.length)details.append(node("p",item.services.join(" · ")));
        body.append(details);
    }
    if(isBuilding && item.id){
        const list=node("div","Загружаем организации…","tenantList");
        body.append(list);
        building().then(items=>{
            if(!valid() || !list.isConnected)return;
            list.replaceChildren();
            if(!items.length){list.textContent="В справочнике нет организаций по этому адресу.";return;}
            list.append(node("small","В здании"));
            for(const place of items){
                const b=node("button","","placeCompany");
                b.type="button";
                b.append(node("strong",place.name));
                const caption=[place.category,place.location_hint,place.rating?"★ "+place.rating:""].filter(Boolean).join(" · ");
                if(caption)b.append(node("small",caption));
                b.onclick=()=>select(place);
                list.append(b);
            }
        }).catch(()=>{if(valid() && list.isConnected)list.textContent="Не удалось загрузить организации.";});
    }
    if(profile)body.append(link("Открыть в 2ГИС ↗",profile));
    if(alternatives?.length>1){
        const more=node("details","","placeAlternatives");more.append(node("summary","Другие места рядом"));
        for(const place of alternatives.filter(x=>x!==item)){
            const b=node("button",place.name+(place.distance!=null?" · "+place.distance+" м":""),"soft");b.type="button";b.onclick=()=>select(place);more.append(b);
        }root.append(more);
    }
    if(!profile)body.append(node("small","Данные 2ГИС","placeSource"));
}

