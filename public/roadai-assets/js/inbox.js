const $ = s=>document.querySelector(s);
const bar=$('.mailButtons');
const thread=$('#thread');
const headers={'Accept':'application/json','X-Requested-With':'XMLHttpRequest'};
async function request(url,body){
    const options={cache:'no-store',headers,signal:AbortSignal.timeout(15000)};
    if(body)Object.assign(options,{method:'POST',headers:{...headers,'Content-Type':'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').content},body:JSON.stringify(body)});
    const result=await fetch(url,options);
    if(!result.ok)throw Object.assign(new Error(),{status:result.status});
    return result.status===204?null:result.json();
}
function localTime(node){
    const date=new Date(node.dateTime);
    if(!Number.isNaN(date.valueOf()))node.textContent=date.toLocaleString('ru-RU',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});
}
document.querySelectorAll('.mailRow time').forEach(localTime);
function counters(data){
    for(const key of ['alerts','messages']){
        document.querySelectorAll('[data-unread="'+key+'"]').forEach(node=>{
            node.hidden=!data[key];
            node.textContent=data[key]>99?'99+':String(data[key]);
        });
        document.querySelectorAll('[data-count="'+key+'"]').forEach(n=>n.textContent=data[key]);
    }
    const refresh=$('#syncLink');
    if(refresh&&bar&&data.last>Number(bar.dataset.last))refresh.hidden=false;
}
if(bar){
    let loading=false;
    const update=async()=>{
        if(loading||document.hidden)return;
        loading=true;
        try{counters(await request(bar.dataset.counts))}catch{}finally{loading=false}
    };
    document.querySelectorAll('[data-unread]').forEach(n=>n.hidden=Number(n.textContent)===0);
    setInterval(update,12000);
    window.addEventListener('focus',update);
    document.addEventListener('visibilitychange',update);
    document.addEventListener('inbox-read',update);
}
if(thread){
    const box=$('#threadScroll'),log=$('#threadLog'),form=$('#writer'),field=form.querySelector('textarea'),
        earlier=$('#earlier'),jump=$('#jump'),note=$('#chatNote'),blank=$('#blank');
    let first=0,last=0,seen=0,busy=false,initialized=false,queued=false,stopped=false,reading=false,sending=false;
    const bottom=()=>box.scrollHeight-box.scrollTop-box.clientHeight<48;
    function item(m){
        const el=document.createElement('div'), t=document.createElement('time');
        el.className='msg'+(m.mine?' own':'');
        el.textContent=m.body;
        t.dateTime=m.time;
        const date=new Date(m.time);
        t.textContent=date.toLocaleTimeString('ru-RU',{hour:'2-digit',minute:'2-digit'});
        el.dataset.day=date.toLocaleDateString('ru-RU');
        el.append(t);return el;
    }
    function groupDays(){
        log.querySelectorAll('.chatDay').forEach(n=>n.remove());
        let previous='';
        for(const m of [...log.children]){
            if(m.dataset.day===previous) continue;
            previous=m.dataset.day;
            const label=document.createElement('div');label.className='chatDay';
            label.textContent=previous===new Date().toLocaleDateString('ru-RU')?'Сегодня':previous;
            m.before(label);
        }
    }
    function failure(e,send=false){
        const messages={401:'Войдите заново.',419:'Сессия истекла. Обновите страницу.',403:'Нет доступа к переписке.',404:'Чат больше недоступен.',409:'Диалог закрыт.',422:'Введите от 1 до 2000 символов.',429:'Слишком часто. Подождите минуту.'};
        note.textContent=messages[e.status]||(send?'Не удалось подтвердить отправку. Проверьте переписку перед повтором.':'Связь прервана. Пробуем подключиться…');
        if([401,403,404,419].includes(e.status)){stopped=true;form.hidden=true;log.replaceChildren();blank.hidden=true;}
    }
    async function read(){
        if(stopped||document.hidden||!document.hasFocus()||!bottom()||reading||last<=seen)return;
        const through=last;reading=true;
        try{await request(thread.dataset.seen,{through});seen=through;document.dispatchEvent(new Event('inbox-read'))}
        catch(e){failure(e)}finally{reading=false}
    }
    function down(){box.scrollTop=box.scrollHeight;jump.hidden=true;read()}
    async function sync(older=false){
        if(stopped||document.hidden)return;
        if(busy){queued=true;return}
        busy=true;
        const initial=!initialized;
        try{
            const query=older?'?before='+first:initial?'':'?after='+last;
            const data=await request(thread.dataset.feed+query);
            if(note.textContent.startsWith('Связь'))note.textContent='';
            form.hidden=!data.write;$('#archive').hidden=data.write;
            const frag=document.createDocumentFragment(), keep=bottom(), height=box.scrollHeight;
            for(const m of data.messages){
                if(!first||m.id<first)first=m.id;
                if(m.id>last)last=m.id;
                frag.append(item(m));
            }
            if(initial||older)earlier.hidden=!data.more;
            if(older){log.prepend(frag);groupDays();box.scrollTop+=box.scrollHeight-height;}
            else{
                log.append(frag);groupDays();initialized=true;
                blank.textContent='Здесь пока нет сообщений. Напишите первым!';
                blank.hidden=last>0;
                if(initial||keep||data.messages.some(m=>m.mine))down();
                else if(data.messages.length)jump.hidden=false;
                if(!initial&&data.more)queued=true;
            }
        }catch(e){failure(e)}finally{
            busy=false;
            if(queued){queued=false;sync()}
        }
    }
    earlier.onclick=()=>sync(true);
    jump.onclick=down;
    box.addEventListener('scroll',()=>{if(bottom()){jump.hidden=true;read()}});
    window.addEventListener('focus',()=>sync());
    document.addEventListener('visibilitychange',()=>sync());
    form.onsubmit=async e=>{
        e.preventDefault();
        const body=field.value.trim();
        if(!body||sending||stopped)return;
        sending=true;form.querySelector('button[type=submit]').disabled=true;
        note.textContent='';
        try{
            await request(form.action,{body});
            if(field.value.trim()===body)field.value='';
            await sync();
        }catch(e){failure(e,true)}
        finally{sending=false;form.querySelector('button[type=submit]').disabled=false;field.focus()}
    };
    form.querySelectorAll('[data-chat-reply]').forEach(button=>button.onclick=()=>{
        field.value=button.dataset.chatReply;field.focus();
    });
    field.onkeydown=e=>{
        if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&!matchMedia('(pointer:coarse)').matches){e.preventDefault();form.requestSubmit()}
    };
    sync();
    setInterval(()=>sync(),4000);
}

document.addEventListener('submit',event=>{
    if(event.target.matches('form[action$="/withdraw"]') &&
        !window.confirm('Отозвать заявку? История переписки сохранится.')) event.preventDefault();
});
