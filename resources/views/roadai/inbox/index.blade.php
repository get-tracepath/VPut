@extends('roadai.layouts.app')
@section('title','Уведомления')
@section('content')
<section class="card mailbox stack">
<div class="row spread flow"><div><b class="chip">Центр уведомлений</b><h1>Уведомления</h1></div>
<a class="btn soft" href="{{ route('ra.chats') }}">Чаты <span class="counter" data-unread="messages">{{ $inbox['messages'] }}</span></a></div>
<div class="row spread flow">
<div class="row">
<a class="pill {{ !$unread?'on':'' }}" href="{{ route('ra.notifications') }}">Все</a>
<a class="pill {{ $unread?'on':'' }}" href="{{ route('ra.notifications',['unread'=>1]) }}">Непрочитанные · <span data-count="alerts">{{ $inbox['alerts'] }}</span></a>
</div>
@if($inbox['alerts'])
<form method="post" action="{{ route('ra.read') }}">@csrf
<input type="hidden" name="through" value="{{ $inbox['last'] }}">
<button class="link">Прочитать все</button></form>
@endif
</div>
<a class="fresh" id="syncLink" hidden href="{{ route('ra.notifications') }}">Есть новые события. Обновить список →</a>
<div>
@forelse($items as $item)
<form method="post" action="{{ route('ra.open',$item->id) }}">@csrf
<button class="mailRow {{ $item->read_at?'':'isNew' }}">
<span class="avatar">{{ mb_strtoupper(mb_substr($item->sender->name,0,1)) }}</span>
<span class="mailText"><strong>{{ $item->headline() }}</strong>
<span>{{ in_array($item->kind,['trip_completed','arrival_reminder']) ? 'VPut' : $item->sender->name }} · {{ $item->trip->title() }}</span>
<small>{{ $item->trip->departure }} · {{ match($item->kind){'accepted'=>'Перейти в чат','declined','closed'=>'Найти поездку','review'=>'К отзывам',default=>'Открыть поездку'} }} →</small>
</span>
<time datetime="{{ $item->created_at?->toIso8601String() }}">{{ $item->created_at?->format('d.m H:i') }}</time>
</button></form>
@empty
<div class="mailEmpty"><h2>{{ $unread?'Всё прочитано':'Пока тихо' }}</h2><p>Здесь появятся заявки, решения водителей и отзывы.</p></div>
@endforelse
</div>
@include('roadai.parts.pages',['list'=>$items])
</section>
@endsection
