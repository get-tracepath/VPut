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
export function renderPlace(root,item,{select,alternatives,route,building,valid}) {
    root.replaceChildren();
    const profile=/^\d{1,24}$/.test(item.id||"")?"https://2gis.ru/"+(item.type==="building"?"geo/":"firm/")+item.id:null;
    const headline=node("div","","placeHeadline");
    if(item.rating)headline.append(node("strong","★ "+item.rating.toLocaleString("ru-RU"),"placeRating"));
    if(item.rating_count!=null)headline.append(node("span","Оценок: "+item.rating_count));
    if(item.count!=null)headline.append(node("span","Отзывов: "+item.count));
    if(route && item.distance!=null)headline.append(node("span",item.distance+" м от отметки маршрута"));
    if(headline.childElementCount)root.append(headline);
    const tabs=node("div","","placeTabs"),body=node("div","","placeBody");
    if(profile && item.photo_available===true){
        const photos=link("Фото организации в 2ГИС ↗",profile);
        photos.classList.add("placePhotoLink");
        root.append(photos);
    }
    root.append(tabs,body);
    function contacts() {
        fact(body,"Адрес",item.address);
        fact(body,"Часы работы",(item.hours||[]).join("\n"));
        for(const c of item.contacts||[]) {
            if(c.type==="phone"){
                const digits=c.value.replace(/[ ()-]/g,"");
                if(/^\+?\d{6,16}$/.test(digits))fact(body,"Телефон",link(c.value,"tel:"+digits));
            }else if(c.type==="site" && /^https?:\/\//i.test(c.value))fact(body,"Сайт",link("Открыть сайт ↗",c.value));
        }
        if(!body.childElementCount)body.append(node("p","Контактные данные не предоставлены каталогом."));
        if(profile)body.append(link("Открыть карточку в 2ГИС ↗",profile));
    }
    function info() {
        fact(body,"Описание",item.description);
        if(item.fuels?.length)fact(body,"Виды топлива",item.fuels.join(" · "));
        if(item.services?.length){const list=node("div","","facilities");for(const v of item.services)list.append(node("span",v));fact(body,"Услуги и удобства",list);}
        if(!body.childElementCount)body.append(node("p","Дополнительные сведения не предоставлены каталогом."));
    }
    function reviews() {
        if(item.rating){
            const rating=node("div","","placeReviewScore");
            rating.append(node("strong",item.rating.toLocaleString("ru-RU")),node("span","★".repeat(Math.round(item.rating))+"☆".repeat(5-Math.round(item.rating)),"placeStars"));
            body.append(rating);
        }
        if(item.rating_count!=null)fact(body,"Всего оценок",String(item.rating_count));
        if(item.count!=null)fact(body,"Отзывы",String(item.count));
        if(!item.rating && item.count==null)body.append(node("p","Статистика отзывов недоступна."));
        if(profile)body.append(link("Читать отзывы в 2ГИС ↗",profile));
    }
    function photos() {
        body.append(node("p",item.photo_available===true?"У организации есть фотографии в каталоге.":item.photo_available===false?"В каталоге нет фотографий.":"Наличие фотографий не передано каталогом."));
        if(profile)body.append(link("Открыть фотографии в 2ГИС ↗",profile));
    }
    let tabVersion=0;
    function tab(label,fn) {
        const b=node("button",label,"soft");b.type="button";b.setAttribute("aria-pressed","false");
        b.onclick=()=>{const v=++tabVersion;for(const t of tabs.children)t.setAttribute("aria-pressed",String(t===b));body.replaceChildren();fn(v);};
        tabs.append(b);return b;
    }
    const first=tab("Контакты",contacts);tab("Инфо",info);
    if(item.type==="building" && item.id)tab("В здании",async v=>{
        body.textContent="Загрузка…";
        try{const items=await building();if(!valid()||v!==tabVersion||!body.isConnected)return;body.replaceChildren();
            for(const place of items){const b=node("button","","placeCompany");b.type="button";b.append(node("strong",place.name),node("small",[place.category,place.rating?"★ "+place.rating:"",place.address].filter(Boolean).join(" · ")));b.onclick=()=>select(place);body.append(b);}
            if(!items.length)body.textContent="Нет данных об организациях в здании.";
        }catch(e){if(valid()&&v===tabVersion&&body.isConnected)body.textContent=e.message;}
    });
    if(item.type==="branch"){tab("Отзывы",reviews);tab("Фото",photos);}else if(profile && item.photo_available===true)tab("Фото",photos);
    first.click();
    if(alternatives?.length>1){
        const more=node("details","","placeAlternatives");more.append(node("summary","Другие места рядом"));
        for(const place of alternatives.filter(x=>x!==item)){
            const b=node("button",place.name+(place.distance!=null?" · "+place.distance+" м":""),"soft");b.type="button";b.onclick=()=>select(place);more.append(b);
        }root.append(more);
    }
    root.append(node("small","Данные 2ГИС","placeSource"));
}
