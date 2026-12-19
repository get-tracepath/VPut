@extends('roadai.layouts.app')
@section('title','Мои чаты')
@section('content')
<nav class="requestNav row flow" aria-label="Заявки и сообщения">
<a href="{{ route('ra.people') }}">Входящие заявки</a>
<a href="{{ route('ra.account',['side'=>'out']) }}#requests">Мои заявки</a>
<a href="{{ route('ra.chats') }}" aria-current="page">Чаты</a>
</nav>
<section class="card mailbox stack">
<div class="row spread flow"><div><b class="chip green">Личные сообщения</b><h1>Чаты</h1></div><a href="{{ route('ra.notifications') }}">Уведомления →</a></div>
<p>Каждая заявка открывает отдельный диалог с водителем или пассажиром.</p>
<a class="fresh" id="syncLink" hidden href="{{ route('ra.chats') }}">Появились новые сообщения. Обновить список →</a>
@include('roadai.parts.threads')
</section>
@endsection
