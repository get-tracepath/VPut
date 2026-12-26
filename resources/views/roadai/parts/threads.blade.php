<form class="dialogSearch" action="{{ route('ra.chats') }}" method="get">
<input type="search" name="q" maxlength="100" placeholder="Поиск по диалогам…" aria-label="Поиск по диалогам" value="{{ $dialogQuery??'' }}"><button class="soft" aria-label="Найти диалог">Найти</button>
</form>
<div class="dialogList">
@php
$avatarIds = \App\RoadAI\Models\Identity::whereIn('user_id', $threads->getCollection()->map(fn($thread) => $thread->peer()->id))
    ->whereNotNull('photo')->pluck('user_id')->flip();
@endphp
@forelse($threads as $thread)
<a @if(isset($chat) && $thread->id===$chat->id) aria-current="page" @endif class="mailRow {{ $thread->unread?'isNew':'' }}" href="{{ route('ra.chat',$thread->id) }}">
@include('roadai.parts.chat-avatar',['peer'=>$thread->peer()])
<span class="mailText"><strong>{{ $thread->peer()->name }}</strong>
<span class="dialogPreview">{{ $thread->latestMessage?->body ?? $thread->trip->title() }}</span>
<small>{{ $thread->user_id==auth()->id()?'Водитель':'Пассажир' }} · {{ $thread->trip->departure }} · {{ $thread->writable()?($thread->status==='accepted'?'В поездке':'Заявка на рассмотрении'):'Архив' }}</small></span>
@if($thread->unread)<b class="chip">{{ $thread->unread }}</b>@endif
</a>
@empty
<div class="mailEmpty"><h2>{{ !empty($dialogQuery)?'Диалоги не найдены':'С кем поедем?' }}</h2>@if(!empty($dialogQuery))
<p>Попробуйте другое имя или название города.</p><a class="btn" href="{{ route('ra.chats') }}">Все диалоги</a>
@else
<p>Переписка откроется после заявки на поездку.</p>
<a class="btn" href="{{ route('ra.drivers') }}">Найти водителя</a>
@endif</div>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$threads])
