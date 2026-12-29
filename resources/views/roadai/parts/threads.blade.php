<form class="msSearch" role="search" action="{{ route('ra.chats') }}" method="get">
    @if($filter!=='all')<input type="hidden" name="filter" value="{{ $filter }}">@endif
    <button aria-label="Найти диалог"><x-chat-icon name="search"/></button>
    <input type="search" name="q" maxlength="100" placeholder="Поиск по имени или городу" aria-label="Поиск по диалогам" value="{{ $dialogQuery }}" autocomplete="off">
    <a @if($dialogQuery==='') hidden @endif href="{{ route('ra.chats', ['filter'=>$filter]) }}" aria-label="Сбросить поиск"><x-chat-icon name="close"/></a>
</form>
<a class="msNew" id="syncLink" hidden href="{{ route('ra.chats',$params) }}">Обновить список диалогов</a>
<div class="msResults" data-viewer="{{ auth()->id() }}">
<nav class="msFilters" aria-label="Фильтр диалогов">
    @foreach(['all'=>'Все','unread'=>'Непрочитанные','archive'=>'Архив'] as $value=>$label)
        <a href="{{ route('ra.chats',array_filter(['filter'=>$value==='all'?null:$value,'q'=>$dialogQuery],fn($v)=>$v!==null && $v!=='')) }}" @if($filter===$value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
<div class="msList" aria-label="Диалоги" role="region">
    @forelse($threads as $thread)
        @php($message=$thread->latestMessage)
        @php($time=$message?->created_at ?? $thread->created_at)
        <a data-dialog="{{ $thread->id }}" @if(isset($chat) && $thread->id===$chat->id) aria-current="page" @endif
           @class(['msDialog','hasUnread'=>$thread->unread]) href="{{ route('ra.chat',['thread'=>$thread->id]+$params) }}">
            @include('roadai.parts.chat-avatar',['peer'=>$thread->peer()])
            <span class="msText">
                <span class="msName"><strong>{{ $thread->peer()->name }}</strong>
                    @if($time)<time datetime="{{ $time->toIso8601String() }}">{{ $time->isToday()?$time->format('H:i'):$time->format('d.m') }}</time>@endif
                </span>
                <span class="msRouteLabel">{{ $thread->trip->title() }}</span>
                <span class="msLast">
                    <span>@if($message?->sender_id==auth()->id())Вы: @endif{{ $message?->body ?? ($thread->status==='pending'?'Заявка на рассмотрении':'Начните диалог') }}</span>
                    @if(!$thread->writable())<span title="Архив" aria-label="Архив"><x-chat-icon name="archive"/></span>@endif
                    @if($thread->unread)<b class="msCount">{{ $thread->unread }}</b>@endif
                </span>
            </span>
        </a>
    @empty
        <div class="msEmpty">
            @if($dialogQuery!=='' || $filter!=='all' || $threads->currentPage()>1)
                <x-chat-icon :name="$dialogQuery!==''?'search':($filter==='archive'?'archive':'check')"/>
                <h2>{{ $dialogQuery!==''?'Диалоги не найдены':match($filter){'unread'=>'Всё прочитано','archive'=>'Архив пуст',default=>'Нет диалогов'} }}</h2>
                <a class="msBtn secondary" href="{{ route('ra.chats') }}">Все чаты</a>
            @else
                <img width="200" height="120" src="{{ asset('roadai-assets/meet.svg') }}" alt="">
                <h2>Пока нет диалогов</h2>
                <p>Подайте заявку на поездку или опубликуйте свой маршрут.</p>
                <a class="msBtn primary" href="{{ route('ra.drivers') }}">Найти поездку</a>
                <a href="{{ route('ra.plan') }}">Создать поездку</a>
            @endif
        </div>
    @endforelse
    @if($threads->hasPages())@include('roadai.parts.pages',['list'=>$threads])@endif
</div>
</div>
