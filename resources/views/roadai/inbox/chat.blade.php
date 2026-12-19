@extends('roadai.layouts.app')
@section('title','Чат поездки')
@section('content')
<div class="threadDock">
<aside class="card stack"><h2>Диалоги</h2>@include('roadai.parts.threads')</aside>
<section class="card mailbox conversation" id="thread" data-feed="{{ route('ra.feed',$chat->id) }}" data-seen="{{ route('ra.seen',$chat->id) }}">
<div class="threadTop row flow"><a href="{{ route('ra.chats') }}">← Чаты</a>
<span class="avatar">{{ mb_strtoupper(mb_substr($chat->peer()->name,0,1)) }}</span>
<div><h2>{{ $chat->peer()->name }}</h2><small>{{ $chat->user_id==auth()->id()?'Водитель':'Пассажир' }} · {{ $chat->trip->departure }}</small></div>
@if($chat->writable() || $chat->status==='accepted' || $chat->trip->user_id==auth()->id())
<a class="rideBack" href="{{ route('ra.show',$chat->trip_id) }}">К поездке →</a>
@endif
<a class="chatSafety" href="{{ route('ra.person',$chat->peer()) }}#safety">Пожаловаться или заблокировать</a>
</div>
<div class="context"><strong>{{ $chat->trip->title() }}</strong><small>Договоритесь о встрече в общественном месте. Не отправляйте коды, документы и банковские данные.</small></div>
<div id="threadScroll"><button class="soft" id="earlier" hidden>Предыдущие сообщения</button>
<div id="threadLog" role="log" aria-live="polite"></div><p id="blank">Загрузка переписки…</p></div>
<button id="jump" class="link" hidden>Новые сообщения ↓</button>
<div id="chatNote" role="status"></div>
<form id="writer" class="row" action="{{ route('ra.message',$chat->id) }}" method="post" @if(!$chat->writable()) hidden @endif>@csrf
<textarea required maxlength="2000" rows="2" name="body" aria-label="Текст сообщения" placeholder="Где встретимся?" autocomplete="off"></textarea>
<button aria-label="Отправить">Отправить</button>
</form>
<p id="archive" @if($chat->writable()) hidden @endif>Диалог завершён. Сообщения доступны для чтения.</p>
<noscript>Для переписки включите JavaScript.</noscript>
</section>
</div>
@endsection
