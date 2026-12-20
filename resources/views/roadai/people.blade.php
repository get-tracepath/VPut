@extends('roadai.layouts.app')
@section('title','Чаты и заявки')
@section('content')
<section class="communicationShell">
@include('roadai.parts.chat-tabs')
@if(request()->routeIs('ra.people'))
@include('roadai.parts.request-workspace')
@else
<a class="fresh" id="syncLink" hidden href="{{ route('ra.chats',request()->only('q')) }}">Появились новые сообщения. Обновить список →</a>
<div class="threadDock requestDock"><aside class="card stack">@include('roadai.parts.threads')</aside>
<section class="card mailbox conversation noThread"><h2>Выберите диалог</h2><p>Здесь появится переписка по вашей поездке.</p><a href="{{ route('ra.notifications') }}">Уведомления →</a></section>
</div>
@endif
</section>
@endsection
