<form class="dialogSearch" action="{{ route('ra.chats') }}" method="get">
<input type="search" name="q" maxlength="100" placeholder="Поиск по диалогам…" aria-label="Поиск по диалогам" value="{{ $dialogQuery??'' }}"><button class="soft" aria-label="Найти диалог">Найти</button>
</form>
<div class="dialogList">
@forelse($threads as $thread)
<a @if(isset($chat) && $thread->id===$chat->id) aria-current="page" @endif class="mailRow {{ $thread->unread?'isNew':'' }}" href="{{ route('ra.chat',$thread->id) }}">
@include('roadai.parts.chat-avatar',['peer'=>$thread->peer()])
<span class="mailText"><strong>{{ $thread->peer()->name }}</strong>
<span class="dialogPreview">{{ $thread->latestMessage?->body ?? $thread->trip->title() }}</span>
<small>{{ $thread->user_id==auth()->id()?'Водитель':'Пассажир' }} · {{ $thread->trip->departure }} · {{ $thread->writable()?($thread->status==='accepted'?'В поездке':'Заявка на рассмотрении'):'Архив' }}</small></span>
@if($thread->unread)<b class="chip">{{ $thread->unread }}</b>@endif
</a>
@empty
<div class="mailEmpty"><h2>{{ !empty($dialogQuery)?'Диалоги не найдены':'С кем поедем?' }}</h2><p>Подайте заявку пассажиром или опубликуйте поездку и дождитесь отклика.</p>
<a class="btn" href="{{ route('ra.drivers') }}">Найти водителя</a></div>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$threads])
