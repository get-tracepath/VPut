@extends('roadai.layouts.app')
@section('title','Попутчики')
@section('content')
<nav class="requestNav row flow" aria-label="Заявки и сообщения">
<a href="{{ route('ra.people') }}" aria-current="page">Входящие заявки</a>
<a href="{{ route('ra.account',['side'=>'out']) }}#requests">Мои заявки</a>
<a href="{{ route('ra.chats') }}">Чаты@if($inbox['messages']) · {{ $inbox['messages'] }}@endif</a>
</nav>
<section class="card sky row spread flow"><div><b class="chip green">Я за рулём</b><h1>Заявки и попутчики</h1>
<p>Откройте набор в поездку и выберите, с кем поедете. Заявок на рассмотрении · {{ $pending }}</p></div>
<a class="btn" href="{{ route('ra.plan') }}">＋ Создать поездку</a></section>
@forelse($mine as $trip)
<section class="card stack">
<div class="row flow spread"><div>
<b class="chip">{{ $trip->departure }} {{ $trip->leave_time }}</b>
<b class="chip green">{{ $trip->status==='private'?'Черновик':'Мест свободно · '.($trip->seats-$trip->accepted()->count()) }}</b>
<h2 class="rideTitle">{{ $trip->title() }}</h2><p>{{ $trip->vehicle }}</p></div>
<a href="{{ route('ra.show',$trip) }}">Открыть поездку →</a></div>
@if($trip->status==='private')
<details><summary>Опубликовать поездку</summary>@include('roadai.parts.publish')</details>
@else
@forelse($trip->members->whereIn('status',['pending','accepted']) as $member)
<div class="row spread flow tile">
@include('roadai.parts.person',['traveller'=>$member->user])
<p>{{ $member->passenger_note }}</p>
@if(!in_array($member->user_id,$excluded))
<a class="chatLink" href="{{ route('ra.chat',$member->id) }}">Написать пассажиру</a>
@if($member->status==='accepted')<b class="chip green">В экипаже</b>
@else
<form class="row flow" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}">
<button name="status" value="accepted" @disabled($trip->accepted()->count()>=$trip->seats)>Принять</button>
<button class="soft" name="status" value="declined">Отклонить</button>
</form>
@endif
@endif
</div>
@empty<p>Поездка видна пассажирам. Здесь появятся заявки.</p>@endforelse
@endif
</section>
@empty
<section class="card"><h2>Как найти попутчиков?</h2><p>Сохраните маршрут и укажите количество свободных мест. После публикации поездку увидят пассажиры во вкладке «Водители».</p></section>
@endforelse
@include('roadai.parts.pages',['list'=>$mine])
<a href="{{ route('ra.drivers') }}">Еду пассажиром · найти водителя →</a>
@endsection
