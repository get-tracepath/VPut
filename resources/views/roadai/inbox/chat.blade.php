@extends('roadai.layouts.app')
@section('title','Чат поездки')
@section('content')
<section class="communicationShell">
@include('roadai.parts.chat-tabs')
<div class="threadDock requestDock activeThread">
<aside class="card stack">@include('roadai.parts.threads')</aside>
<section class="card mailbox conversation" id="thread" data-feed="{{ route('ra.feed',$chat->id) }}" data-seen="{{ route('ra.seen',$chat->id) }}">
<div class="threadTop row flow"><a class="chatMobileBack" href="{{ route('ra.chats') }}" aria-label="Все диалоги">←</a>
@include('roadai.parts.chat-avatar',['peer'=>$chat->peer()])
<div class="threadPeer">
    <h2>{{ $chat->peer()->name }}</h2>
    <small>{{ $chat->trip->title() }} · {{ \Carbon\Carbon::parse($chat->trip->departure)->format('d.m.Y') }}</small>
    @if($chat->writable() || $chat->status==='accepted' || $chat->trip->user_id==auth()->id())
        <a class="chatTrip" href="{{ route('ra.show',$chat->trip_id) }}">К поездке →</a>
    @endif
</div>
<details class="chatSafety"><summary aria-label="Безопасность">⋯</summary><a href="{{ route('ra.person',$chat->peer()) }}#safety">Пожаловаться или заблокировать</a></details>
</div>
<div id="threadScroll"><button class="soft" id="earlier" hidden>Предыдущие сообщения</button>
<div id="threadLog" role="log" aria-live="polite"></div><p id="blank">Загрузка переписки…</p></div>
<button id="jump" class="link" hidden>Новые сообщения ↓</button>
<div id="chatNote" role="status"></div>
<form id="writer" class="row" action="{{ route('ra.message',$chat->id) }}" method="post" @if(!$chat->writable()) hidden @endif>@csrf
<div class="chatQuickReplies" aria-label="Быстрые ответы">@foreach(['Во сколько выезд?','Есть место для багажа?','Буду вовремя!'] as $reply)<button type="button" class="soft" data-chat-reply="{{ $reply }}">{{ $reply }}</button>@endforeach</div>
<div class="chatCompose"><textarea required maxlength="2000" rows="2" name="body" aria-label="Текст сообщения" placeholder="Напишите сообщение…" autocomplete="off"></textarea>
<button type="submit" aria-label="Отправить"><svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20V4m-7 7 7-7 7 7"/></svg></button></div>
</form>
<p id="archive" @if($chat->writable()) hidden @endif>Диалог завершён. Сообщения доступны для чтения.</p>
<noscript>Для переписки включите JavaScript.</noscript>
</section>
</div>
</section>
@endsection
