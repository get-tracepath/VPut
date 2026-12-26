<nav class="msTabs" aria-label="Чаты и заявки">
    <a href="{{ route('ra.chats') }}" @if(!$requests) aria-current="page" @endif>
        <x-chat-icon name="chat"/>Чаты
        <span class="msCount" data-unread="messages" @if(!$inbox['messages']) hidden @endif>{{ $inbox['messages'] }}</span>
    </a>
    <a href="{{ route('ra.people',['side'=>$pending ? 'in' : $side]) }}" @if($requests) aria-current="page" @endif>
        <x-chat-icon name="people"/>Заявки
        @if($pending)<span class="msCount">{{ $pending }}</span>@endif
    </a>
</nav>
