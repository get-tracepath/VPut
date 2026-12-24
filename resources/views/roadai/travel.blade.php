@extends('roadai.layouts.app')
@section('title','Мои путешествия')
@section('content')
<section class="card stack">
<div class="row spread flow"><h1>Мои путешествия</h1><a href="{{ route('ra.account') }}">В профиль →</a></div>
<div class="two"><div class="tile"><small>Завершено поездок</small><h2>{{ $totals->trips }}</h2></div>
<div class="tile"><small>Полные маршруты · по плану</small><h2>{{ number_format($totals->meters/1000,0,',',' ') }} км</h2><small>{{ intdiv((int)$totals->minutes,60) }} ч {{ $totals->minutes%60 }} мин</small></div></div>
@if($points->count())
<div class="stack" data-travel-map data-points="{{ json_encode($points) }}">
<h3>География поездок</h3>
<svg viewBox="0 0 640 300" role="group" aria-label="Схема точек завершённых маршрутов"></svg>
<label>Выберите точку<select>@foreach($points as $i=>$p)<option value="{{ $i }}">{{ $p->name }}</option>@endforeach</select></label>
<div class="row spread flow"><output aria-live="polite"></output><a data-url="{{ route('ra.drivers') }}">Найти поездку отсюда →</a></div>
</div>
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/travel-map.js') }}"></script>@endpush
<details><summary>Точки маршрутов · {{ $points->count() }}</summary>
<div class="row flow">@foreach($points as $p)<a class="pill" href="{{ route('ra.drivers',['from'=>$p->name]) }}">{{ $p->name }}</a>@endforeach</div></details>
@endif
</section>
<section class="card stack"><h2>Избранное и подписки</h2>
@forelse($saved as $item)
<div class="tile row spread flow"><div><small>{{ ['trip'=>'Поездка','person'=>'Путешественник','search'=>'Уведомлять о поездках','place'=>'На карте'][$item->kind] }}</small>
@if($item->url)<h3><a href="{{ $item->url }}">{{ $item->label }}</a></h3>@else<p>{{ $item->label }}</p>@endif</div>
<form action="{{ route('ra.saved.remove',$item->id) }}" method="post">@csrf @method('DELETE')<button class="soft">{{ $item->kind==='search'?'Отписаться':'Убрать' }}</button></form></div>
@empty<p>Здесь появятся сохранённые поездки, путешественники, места и подписки.</p><a href="{{ route('ra.drivers') }}">Найти поездку →</a>@endforelse
@include('roadai.parts.pages',['list'=>$saved])
</section>
@endsection
