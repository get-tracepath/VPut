@extends('roadai.layouts.app')
@section('title','Найти поездку')
@section('content')
<section class="card searchHeading row spread flow"><div><h1>Поиск попутчиков</h1>@if(!empty($filters['from']) || !empty($filters['to']))<strong>{{ $filters['from'] ?? 'Откуда угодно' }} → {{ $filters['to'] ?? 'Любой город' }}</strong>@endif
<p>Найдено предложений: <strong>{{ $trips->total() }}</strong></p></div>
<nav class="row sortRides flow" aria-label="Сортировка">
@foreach(['price'=>'По цене','time'=>'По времени','rating'=>'По рейтингу'] as $mode=>$text)
<a class="btn {{ ($filters['sort']??'time')===$mode?'':'soft' }}" @if(($filters['sort']??'time')===$mode) aria-current="true" @endif href="{{ route('ra.drivers',array_merge($filters,['sort'=>$mode])) }}">{{ $text }}</a>
@endforeach
</nav></section>
<div class="rideSearchLayout">
<aside class="card rideFilters stack">
@php($filterCount=count(array_filter(\Illuminate\Support\Arr::except($filters,['sort']))))
<button class="filterToggle soft" type="button" aria-expanded="false" aria-controls="filterOptions" hidden>Фильтры и маршрут @if($filterCount)· {{ $filterCount }}@endif</button>
<div id="filterOptions" class="stack">
<div class="row spread"><h2>Фильтры</h2><a href="{{ route('ra.drivers') }}">Сбросить</a></div>
<form method="get" class="stack" id="rideFilters">
<input type="hidden" name="sort" value="{{ $filters['sort']??'time' }}">
<details class="routeSearch" @if(!empty($filters['from'])||!empty($filters['to'])||!empty($filters['date'])||!empty($filters['seats'])) open @endif><summary>Маршрут, дата и места</summary><div class="stack"><label>Откуда<input name="from" maxlength="100" placeholder="Город отправления" value="{{ old('from',$filters['from']??'') }}"></label>
<label>Куда<input name="to" maxlength="100" placeholder="Город назначения" value="{{ old('to',$filters['to']??'') }}"></label>
<label>Дата выезда<input type="date" name="date" min="{{ today()->toDateString() }}" value="{{ old('date',$filters['date']??'') }}"></label>
<label>Свободных мест от<input name="seats" type="number" min="1" max="12" placeholder="1" value="{{ old('seats',$filters['seats']??'') }}"></label>
</div></details>
<fieldset class="priceFilter"><legend>Макс. цена за место</legend>
<input id="ridePriceRange" type="range" min="1" max="{{ max(2500,(int)($filters['max_price']??0)) }}" value="{{ $filters['max_price']??2500 }}" aria-label="Максимальная цена за место">
<div class="row spread"><small>1 ₽</small><label class="priceInput">До <input id="ridePriceInput" name="max_price" type="number" min="1" max="1000000" placeholder="Любая" value="{{ $filters['max_price']??'' }}" aria-label="Максимальная цена, ₽"> ₽</label></div>
</fieldset>
<hr>
<fieldset><legend>Время выезда</legend>
@foreach(['morning'=>'Утро (06:00–12:00)','day'=>'День (12:00–18:00)','evening'=>'Вечер и ночь (18:00–06:00)'] as $key=>$label)
<label class="tick"><input type="checkbox" name="depart[]" value="{{ $key }}" @checked(in_array($key,$filters['depart']??[]))> {{ $label }}</label>
@endforeach
</fieldset>
<hr>
<fieldset><legend>Условия и доверие</legend>
@foreach(['smoke'=>'Без курения','pets'=>'С животными','ac'=>'Кондиционер','luggage'=>'Большой багаж','seat'=>'Детское кресло'] as $key=>$label)
<label class="tick"><input type="checkbox" name="amenities[]" value="{{ $key }}" @checked(in_array($key,$filters['amenities']??[]))> {{ $label }}</label>
@endforeach
<label class="tick"><input type="checkbox" name="verified" value="1" @checked(!empty($filters['verified']))> Права проверены</label>
</fieldset>

<button>Найти</button>
<small>Одна заявка бронирует одно место.</small>
</form>
</div>
</aside>
<div class="rideResults stack">
@php($trust->load(collect($trips->items())->pluck('owner')))
@forelse($trips as $trip)
@include('roadai.parts.ride')
@empty<section class="card stack"><h2>Нет доступных поездок</h2><p>Измените дату или направление.</p><div class="row flow"><a class="btn soft" href="{{ route('ra.drivers') }}">Сбросить фильтры</a><a href="{{ route('ra.plan') }}">Создать поездку →</a></div></section>
@endforelse
@include('roadai.parts.pages',['list'=>$trips])
</div>
</div>
@endsection
