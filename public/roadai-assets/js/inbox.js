import { begin } from './activity.js';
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
function previewTime(node){
    const date=new Date(node.dateTime);
    if(!Number.isNaN(date.valueOf()))node.textContent=date.toDateString()===new Date().toDateString()
        ? date.toLocaleTimeString('ru-RU',{hour:'2-digit',minute:'2-digit'})
        : date.toLocaleDateString('ru-RU',{day:'2-digit',month:'2-digit'});
}
document.querySelectorAll('.msDialog time').forEach(previewTime);
const search=$('.msSearch');
let current=$('.msDialog[aria-current]');
if(search){
    const input=search.elements.q, reset=search.querySelector('a'), results=$('.msResults');
    let timer, controller;
    async function refresh(url,typing=false){
        controller?.abort();
        const job=new AbortController();
        controller=job;
        const timeout=setTimeout(()=>job.abort(),12000);
        const fallback=$('#syncLink');
        const done = typing ? begin('Ищем диалоги…') : null;
        results.setAttribute('aria-busy','true');
        try{
            const response=await fetch(url,{headers:{'X-VPut-Sidebar':'1'},cache:'no-store',signal:job.signal});
            if(!response.ok||response.redirected)throw new Error();
            const fragment=document.createElement('template');
            fragment.innerHTML=await response.text();
            if(controller!==job)return;
            const updated=fragment.content.querySelector('.msResults');
            if(!updated||updated.dataset.viewer!==results.dataset.viewer)throw new Error();
            if(thread){
                current=updated.querySelector('[data-dialog="'+thread.dataset.id+'"]');
                current?.setAttribute('aria-current','page');
                $('.msBack').href=url;
            }
            const top=typing?0:$('.msList').scrollTop;
            results.replaceChildren(...updated.childNodes);
            $('.msList').scrollTop=top;
            results.querySelectorAll('time').forEach(previewTime);
            fallback.href=url;
            fallback.hidden=true;
            if(typing)history.replaceState(history.state,'',location.pathname+url.search);
        }catch{
            if(controller!==job)return;
            fallback.href=url;
            fallback.hidden=false;
        }finally{
            done?.();
            clearTimeout(timeout);
            if(controller===job)results.removeAttribute('aria-busy');
        }
    }
    function runSearch(){
        clearTimeout(timer);
        const url=new URL(search.action);
        url.search=new URLSearchParams(new FormData(search));
        if(!input.value.trim())url.searchParams.delete('q');
        refresh(url,true);
    }
    input.oninput=()=>{
        reset.hidden=!input.value;
        controller?.abort();
        controller=null;
        results.setAttribute('aria-busy','true');
        clearTimeout(timer);
        timer=setTimeout(runSearch,300);
    };
    reset.onclick=e=>{
        e.preventDefault();
        input.value='';reset.hidden=true;input.focus();runSearch();
    };
    search.onsubmit=e=>{e.preventDefault();runSearch()};
    document.addEventListener('dialogs-changed',()=>{
        if(!results.hasAttribute('aria-busy'))refresh(new URL($('#syncLink').href));
    });
}
function counters(data){
    for(const key of ['alerts','messages']){
        document.querySelectorAll('[data-unread="'+key+'"]').forEach(node=>{
            node.hidden=!data[key];
            node.textContent=data[key]>99?'99+':String(data[key]);
        });
        document.querySelectorAll('[data-count="'+key+'"]').forEach(n=>n.textContent=data[key]);
    }
    const refresh=$('#syncLink');
    if(refresh&&bar&&data.last>Number(bar.dataset.last)){
        if(search){
            bar.dataset.last=data.last;
            document.dispatchEvent(new Event('dialogs-changed'));
        }else refresh.hidden=false;
    }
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
    const submit=form.querySelector('button[type=submit]');
    const key='vput.draft.'+thread.dataset.draft;
    const menu=thread.querySelector('.msMenu');
    document.addEventListener('click',event=>{if(!menu.contains(event.target))menu.open=false});
    document.addEventListener('keydown',event=>{
        if(event.key==='Escape'&&menu.open){menu.open=false;menu.querySelector('summary').focus()}
    });
    function updateComposer(){
        const follow=bottom();
        field.style.height='auto';
        field.style.height=field.scrollHeight+'px';
        submit.disabled=!field.value.trim()||sending||stopped;
        if(follow)box.scrollTop=box.scrollHeight;
    }
    function draft(){
        updateComposer();
        try{
            if(field.value)sessionStorage.setItem(key,field.value);
            else sessionStorage.removeItem(key);
        }catch{/* Storage is optional. */}
    }
    try{if(!form.hidden)field.value=sessionStorage.getItem(key)||''}catch{}
    field.addEventListener('input',draft);
    window.addEventListener('resize',updateComposer);
    // Keep the text field above the software keyboard on mobile Safari.
    function fitViewport(){
        if(!window.visualViewport||window.visualViewport.scale!==1)return;
        const follow=bottom();
        document.body.style.height=matchMedia('(max-width:800px)').matches
            ? window.visualViewport.height+'px' : '';
        if(follow)box.scrollTop=box.scrollHeight;
    }
    window.visualViewport?.addEventListener('resize',fitViewport);
    fitViewport();
    updateComposer();
    current?.scrollIntoView({block:'nearest'});
    function updatePreview(m){
        if(!current)return;
        current.querySelector('.msLast span').textContent=(m.mine?'Вы: ':'')+m.body;
        const time=current.querySelector('time');
        if(time){time.dateTime=m.time;previewTime(time)}
        if(!m.mine)current.classList.add('hasUnread');
        current.parentElement.prepend(current);
    }
    function receipt(time,read){
        time.title=read?'Прочитано':'Отправлено';
        time.querySelector('.receipt')?.remove();
        const icon=document.createElementNS('http://www.w3.org/2000/svg','svg');
        icon.setAttribute('class','receipt');
        icon.setAttribute('viewBox','0 0 22 16');
        icon.setAttribute('aria-label',time.title);
        icon.setAttribute('role','img');
        const path=document.createElementNS(icon.namespaceURI,'path');
        path.setAttribute('d',read?'M1 8l4 4L15 2M8 9l3 3L21 2':'M4 8l4 4L18 2');
        path.setAttribute('fill','none');
        path.setAttribute('stroke','currentColor');
        path.setAttribute('stroke-width','2');
        icon.append(path);time.append(icon);
    }
    let readThrough=0;
    function item(m){
        const el=document.createElement('div'), t=document.createElement('time');
        el.className='msg'+(m.mine?' own':'');
        el.textContent=m.body;
        t.dateTime=m.time;
        const date=new Date(m.time);
        t.textContent=date.toLocaleTimeString('ru-RU',{hour:'2-digit',minute:'2-digit'});
        el.dataset.day=date.toLocaleDateString('ru-RU');
        if(m.mine){
            el.dataset.id=m.id;
            receipt(t,m.id<=readThrough);
        }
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
        try{
            await request(thread.dataset.seen,{through});seen=through;
            if(through===last){
                current?.classList.remove('hasUnread');
                current?.querySelector('.msCount')?.remove();
            }
            document.dispatchEvent(new Event('inbox-read'));
        }
        catch(e){failure(e)}finally{reading=false}
    }
    function down(){box.scrollTop=box.scrollHeight;jump.hidden=true;read()}
    async function sync(older=false){
        if(stopped||document.hidden)return;
        if(busy){queued=true;return}
        busy=true;
        const initial=!initialized;
        const done = older || initial ? begin('Загружаем сообщения…') : null;
        try{
            const query=older?'?before='+first:initial?'':'?after='+last;
            const data=await request(thread.dataset.feed+query);
            if(stopped)return;
            if(data.readThrough>readThrough){
                for(const el of log.querySelectorAll('.own')){
                    if(+el.dataset.id>readThrough && +el.dataset.id<=data.readThrough)receipt(el.querySelector('time'),true);
                }
                readThrough=Number(data.readThrough);
            }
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
                if(data.messages.length){
                    log.append(frag);
                    groupDays();
                    if(!initial)updatePreview(data.messages.at(-1));
                }
                initialized=true;
                blank.textContent='Здесь пока нет сообщений. Напишите первым!';
                blank.hidden=last>0;
                if(initial||keep||data.messages.some(m=>m.mine))down();
                else if(data.messages.length)jump.hidden=false;
                if(!initial&&data.more)queued=true;
            }
        }catch(e){failure(e)}finally{
            done?.();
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
        if(!body||sending||stopped||form.hidden)return;
        sending=true;submit.disabled=true;
        const finishSend=begin('Отправляем сообщение…');
        note.textContent='';
        try{
            await request(form.action,{body});
            if(field.value.trim()===body){field.value='';draft()}
            await sync();
        }catch(e){failure(e,true)}
        finally{finishSend();sending=false;updateComposer();if(!form.hidden)field.focus({preventScroll:true})}
    };
    form.querySelectorAll('[data-chat-reply]').forEach(button=>button.onclick=()=>{
        const text=(field.value.trimEnd()+' '+button.dataset.chatReply).trim();
        if(text.length>field.maxLength){note.textContent='Не более 2000 символов.';return}
        field.value=text;field.dispatchEvent(new Event('input',{bubbles:true}));field.focus();
    });
    field.onkeydown=e=>{
        if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing&&!matchMedia('(pointer:coarse)').matches){e.preventDefault();if(!submit.disabled)form.requestSubmit()}
    };
    sync();
    setInterval(()=>sync(),4000);
}

const confirmation=$('.msConfirm');
document.addEventListener('submit',event=>{
    const button=event.submitter;
    if(confirmation && button?.dataset.question){
        if(button.dataset.confirmed){delete button.dataset.confirmed;return}
        event.preventDefault();
        confirmation.querySelector('h2').textContent=button.dataset.question;
        confirmation.querySelector('p').textContent=button.dataset.detail;
        confirmation.querySelector('[value=confirm]').textContent=button.textContent;
        confirmation.returnValue='';
        confirmation.addEventListener('close',()=>{
            if(confirmation.returnValue!=='confirm')return;
            button.dataset.confirmed='true';
            button.form.requestSubmit(button);
        },{once:true});
        confirmation.showModal();
        return;
    }
    if(event.target.matches('form[action$="/withdraw"]') &&
        !window.confirm('Отозвать заявку? История переписки сохранится.')) event.preventDefault();
});
