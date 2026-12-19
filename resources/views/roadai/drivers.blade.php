@extends('roadai.layouts.app')
@section('title','Водители')
@section('content')
<section class="card sky stack">
<div class="row spread flow filtersHead"><div><b class="chip">Я пассажир</b><h1>Найти водителя</h1><p>Заявка на одно место. Водитель подтвердит её в разделе «Заявки».</p></div><a href="{{ route('ra.drivers') }}">Сбросить фильтры</a></div>
<form method="get" class="finder">
<label>Откуда<input name="from" maxlength="100" placeholder="Откуда" value="{{ old('from',$filters['from']??'') }}"></label>
<label>Куда<input name="to" maxlength="100" placeholder="Куда" value="{{ old('to',$filters['to']??'') }}"></label>
<label>Дата выезда<input type="date" name="date" min="{{ today()->toDateString() }}" value="{{ old('date',$filters['date']??'') }}"></label>
<label>Свободных мест от<input name="seats" type="number" min="1" max="12" placeholder="Мест" value="{{ old('seats',$filters['seats']??'') }}"></label>
<label>Сортировка<select name="sort">
@foreach(['time'=>'По времени','price'=>'Сначала дешевле','rating'=>'По рейтингу'] as $mode=>$text)<option value="{{ $mode }}" @selected(($filters['sort']??'time')===$mode)>{{ $text }}</option>@endforeach
</select></label><button>Найти</button>
</form>
</section>

@include('roadai.parts.rail',['rides'=>$trips])
@endsection
