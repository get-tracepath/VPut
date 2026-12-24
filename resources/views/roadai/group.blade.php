@extends('roadai.layouts.app')
@section('title','Общий план')
@section('content')
@php($active=$trip->state()==='active')
@php($kinds=['stop'=>'Остановка','hotel'=>'Ночлег','expense'=>'Расход','note'=>'Сообщение'])
<section class="card stack">
<a href="{{ route('ra.show',$trip) }}">← {{ $trip->title() }}</a>
<h1>Общий план</h1>
<p>Здесь водитель и принятые пассажиры обсуждают остановки и отмечают расходы. Решения водителя остаются в плане. Подтверждённые расходы делим поровну, включая водителя. Не прибавляйте их повторно к смете.</p>
@php($actual = \App\RoadAI\Services\Budget::split($total, $trip->crew + $trip->accepted()->sum('seats_count')))
<div class="tile"><small>Подтверждённые расходы</small><h2>{{ number_format($total/100,0,',',' ') }} ₽</h2>
<small>На человека · {{ number_format(min($actual)/100,2,',',' ') }}@if(max($actual)!==min($actual))–{{ number_format(max($actual)/100,2,',',' ') }}@endif ₽</small></div>
@if($active)
<form class="stack" method="post" action="{{ route('ra.group.add',$trip) }}">@csrf
<div class="two"><label>Предложение<select name="kind">@foreach($kinds as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
<label>Сумма расхода, ₽<input name="amount" type="number" min="1" max="1000000" placeholder="Только для расходов"></label></div>
<label>Описание<textarea name="body" required maxlength="400" placeholder="Где остановимся?"></textarea></label>
<button>Добавить</button></form>
@endif
</section>
@forelse($items as $item)
<article class="card stack"><small>{{ $item->name }} · {{ $kinds[$item->kind] }} · {{ $item->created_at }}</small>
<strong>{{ decrypt($item->body) }} @if($item->amount) · {{ $item->amount/100 }} ₽ @endif</strong>
@if($item->state!=='posted')
<div class="row flow"><span class="chip">{{ ['approved'=>'Принято','declined'=>'Отклонено','pending'=>'На обсуждении'][$item->state] }}</span><span>За · {{ $item->votes }}</span></div>
@if($active && $item->state==='pending')
<form class="row flow" method="post" action="{{ route('ra.group.decide',[$trip,$item->id]) }}">@csrf
<button class="soft" name="action" value="vote">Поддержать / снять голос</button>
@if($trip->user_id==auth()->id())<button name="action" value="approved">Принять</button><button class="soft" name="action" value="declined">Отклонить</button>@endif
</form>@endif
@endif</article>
@empty<p class="vacant">Пока нет предложений.</p>@endforelse
@include('roadai.parts.pages',['list'=>$items])
@endsection
