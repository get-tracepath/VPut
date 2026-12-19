@extends('roadai.layouts.app')
@section('title','Мои чаты')
@section('content')
<section class="card mailbox stack">
<div class="row spread flow"><div><b class="chip green">Личные сообщения</b><h1>Чаты</h1></div><a href="{{ route('ra.notifications') }}">Уведомления →</a></div>
<p>Каждая заявка открывает отдельный диалог с водителем или пассажиром.</p>
<a class="fresh" id="syncLink" hidden href="{{ route('ra.chats') }}">Появились новые сообщения. Обновить список →</a>
@include('roadai.parts.threads')
</section>
@endsection
