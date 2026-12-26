@php($peer=$chat->peer())
@php($trip=$chat->trip)
@php($passenger=$chat->user_id==auth()->id())
@php($canView=$chat->writable() || $chat->status==='accepted' || !$passenger)
<section class="msChat" id="thread" data-id="{{ $chat->id }}" data-feed="{{ route('ra.feed',$chat->id) }}" data-seen="{{ route('ra.seen',$chat->id) }}" data-draft="{{ auth()->id() }}.{{ $chat->id }}">
    <header class="msTop">
        <a class="msBack" href="{{ route('ra.chats',$params) }}" aria-label="Все диалоги"><x-chat-icon name="back"/></a>
        <a class="msPerson" href="{{ route('ra.person',$peer) }}">
            @include('roadai.parts.chat-avatar')
            <span><strong>{{ $peer->name }}</strong><small>{{ $passenger?'Водитель':'Пассажир' }}</small></span>
        </a>
        @if($canView)<a class="msBtn secondary rideLink" href="{{ route('ra.show',$trip) }}">К поездке<x-chat-icon name="next"/></a>@endif
        <details class="msMenu">
            <summary aria-label="Действия с диалогом"><x-chat-icon name="more"/></summary>
            <div>
                <a href="{{ route('ra.person',$peer) }}">Профиль</a>
                <a href="{{ route('ra.people',['side'=>$passenger?'out':'in']) }}">Мои заявки</a>
                <a href="{{ route('ra.person',$peer) }}#safety">Пожаловаться или заблокировать</a>
            </div>
        </details>
    </header>
    <a class="msRide" @if($canView) href="{{ route('ra.show',$trip) }}" @endif>
        <span class="msTile"><x-chat-icon name="route"/></span>
        <span><strong>{{ $trip->title() }}</strong><small>@include('roadai.parts.chat-date') · {{ $trip->vehicle }}</small></span>
        @if($canView)<x-chat-icon name="next"/>@endif
    </a>
    <div id="threadScroll" tabindex="0" aria-label="История диалога">
        <button id="earlier" class="msBtn secondary" hidden>Предыдущие сообщения</button>
        <div id="threadLog" role="log" aria-live="polite"></div><p id="blank">Загрузка переписки…</p>
    </div>
    <button id="jump" class="msBtn primary" hidden>Новые сообщения ↓</button>
    <div id="chatNote" role="status"></div>
    <form id="writer" action="{{ route('ra.message',$chat->id) }}" method="post" @if(!$chat->writable()) hidden @endif>@csrf
        <div class="msReplies" role="group" aria-label="Быстрые ответы">
            @foreach($passenger ? ['Где встречаемся?', 'Есть место для багажа?', 'Буду вовремя!'] : ['Выезд по плану', 'Вы уже на месте?', 'Я на месте!'] as $reply)
                <button type="button" data-chat-reply="{{ $reply }}">{{ $reply }}</button>
            @endforeach
        </div>
        <div class="msCompose">
            <textarea required maxlength="2000" rows="1" name="body" aria-label="Текст сообщения" placeholder="Напишите сообщение…" autocomplete="off"></textarea>
            <button type="submit" aria-label="Отправить" disabled><x-chat-icon name="send"/></button>
        </div>
    </form>
    <p id="archive" @if($chat->writable()) hidden @endif><x-chat-icon name="archive"/>Диалог завершён. Сообщения доступны для чтения.</p>
    <noscript>Для переписки включите JavaScript.</noscript>
</section>
