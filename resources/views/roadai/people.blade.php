@extends('roadai.layouts.app')
@section('title','Заявки и чаты')
@section('content')
@include('roadai.parts.request-workspace')
<a class="fresh" id="syncLink" hidden href="{{ route('ra.people',['side'=>$side]) }}">Появились новые сообщения. Обновить список →</a>
<div class="threadDock requestDock"><aside class="card stack"><h2>Диалоги</h2>@include('roadai.parts.threads')</aside>
<section class="card mailbox conversation noThread"><h2>Выберите диалог</h2><p>Здесь появится переписка по вашей поездке.</p><a href="{{ route('ra.notifications') }}">Уведомления →</a></section>
</div>
<a href="{{ route('ra.plan') }}">＋ Создать поездку</a>
@endsection
