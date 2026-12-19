@extends('roadai.layouts.app')
@section('title','Мои чаты')
@section('content')
<section class="card mailbox stack">
<div class="row spread flow"><div><b class="chip green">Личные сообщения</b><h1>Чаты</h1></div><a href="{{ route('ra.notifications') }}">Уведомления →</a></div>
<p>Каждая заявка открывает отдельный диалог с водителем или пассажиром.</p>
<a class="fresh" id="syncLink" hidden href="{{ route('ra.chats') }}">Появились новые сообщения. Обновить список →</a>
<div>
@forelse($threads as $thread)
<a class="mailRow {{ $thread->unread?'isNew':'' }}" href="{{ route('ra.chat',$thread->id) }}">
<span class="avatar">{{ mb_strtoupper(mb_substr($thread->peer()->name,0,1)) }}</span>
<span class="mailText"><strong>{{ $thread->peer()->name }}</strong>
<span>{{ $thread->trip->title() }}</span>
<small>{{ $thread->user_id==auth()->id()?'Водитель':'Пассажир' }} · {{ $thread->trip->departure }} · {{ $thread->writable()?($thread->status==='accepted'?'В поездке':'Заявка на рассмотрении'):'Архив' }}</small></span>
@if($thread->unread)<b class="chip">{{ $thread->unread }}</b>@else<span>→</span>@endif
</a>
@empty
<div class="mailEmpty"><h2>С кем поедем?</h2><p>Подайте заявку пассажиром или опубликуйте поездку и дождитесь отклика.</p>
<a class="btn" href="{{ route('ra.drivers') }}">Найти водителя</a></div>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$threads])
</section>
@endsection
