<header class="communicationHeader">
<nav class="communicationTabs" aria-label="Чаты и заявки">
<a href="{{ route('ra.chats') }}" @if(!request()->routeIs('ra.people')) aria-current="page" @endif>Чаты <span class="counter" data-unread="messages">{{ $inbox['messages'] }}</span></a>
<a href="{{ route('ra.people',['side'=>$side]) }}" @if(request()->routeIs('ra.people')) aria-current="page" @endif>Заявки @if($pending)<span class="requestCount">{{ $pending }}</span>@endif</a>
</nav>
<small class="communicationSafety">◈ Не передавайте банковские данные в чате</small>
</header>
