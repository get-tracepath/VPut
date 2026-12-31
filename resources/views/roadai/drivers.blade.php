@extends('roadai.layouts.app')
@section('title','Найти поездку')
@section('content')
@php
    $sort = $filters['sort'] ?? 'time';
    $modes = ['time'=>'По времени', 'price'=>'По цене', 'rating'=>'По рейтингу'];
    $filterCount = count($filters['depart']??[]) + count($filters['amenities']??[]) + (int)!empty($filters['max_price']) + (int)!empty($filters['verified']);
    $reset = route('ra.drivers', \Illuminate\Support\Arr::only($filters, ['from','to','date','seats','sort']));
@endphp
@include('roadai.parts.ride-search')
<header class="rideToolbar">
    <h1>Поездки <span>{{ $trips->total() }}</span></h1>
    <div class="rideTools">
        <button type="button" class="filterToggle" aria-expanded="false" aria-controls="filterOptions" hidden>
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 7h3m6 0h9M3 17h9m6 0h3"/><circle cx="9" cy="7" r="3"/><circle cx="15" cy="17" r="3"/></svg>
            Фильтры @if($filterCount)<span>{{ $filterCount }}</span>@endif
        </button>
        <nav class="rideSort" aria-label="Сортировка">
            @foreach($modes as $mode=>$text)
                <a href="{{ route('ra.drivers',array_merge($filters,['sort'=>$mode])) }}" data-sort="{{ $mode }}" @if($sort===$mode) aria-current="true" @endif>{{ $text }}</a>
            @endforeach
        </nav>
        <label class="rideSortSmall" hidden>
            <select aria-label="Сортировка поездок">
                @foreach($modes as $mode=>$text)<option value="{{ $mode }}" @selected($sort===$mode)>{{ $text }}</option>@endforeach
            </select>
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </label>
    </div>
</header>
<div class="rideSearchLayout">
    <aside class="card rideFilters" aria-label="Фильтры">
        <div id="filterOptions">
            <div class="row spread"><h2>Фильтры</h2><a href="{{ $reset }}">Сбросить</a></div>
            <fieldset class="priceFilter"><legend>Макс. цена за место</legend>
                <input id="ridePriceRange" type="range" min="100" step="50" max="{{ max(2500,(int)($filters['max_price']??0)) }}" value="{{ $filters['max_price']??2500 }}" aria-label="Максимальная цена за место">
                <div class="row spread">
                    <small>100 ₽</small>
                    <label class="priceInput">До <input form="rideFilters" id="ridePriceInput" name="max_price" type="number" min="100" max="1000000" placeholder="Любая" value="{{ $filters['max_price']??'' }}" aria-label="Максимальная цена, ₽"> ₽</label>
                </div>
            </fieldset>
            <fieldset><legend>Время выезда</legend>
                @foreach(['morning'=>['Утро','06:00–12:00'],'day'=>['День','12:00–18:00'],'evening'=>['Вечер и ночь','18:00–06:00']] as $key=>[$label,$time])
                    <label class="tick"><input form="rideFilters" type="checkbox" name="depart[]" value="{{ $key }}" @checked(in_array($key,$filters['depart']??[]))>{{ $label }} <small>{{ $time }}</small></label>
                @endforeach
            </fieldset>
            <fieldset><legend>Условия и доверие</legend>
                @foreach(['smoke'=>'Без курения','pets'=>'С животными','ac'=>'Кондиционер','luggage'=>'Большой багаж','seat'=>'Детское кресло'] as $key=>$label)
                    <label class="tick"><input form="rideFilters" type="checkbox" name="amenities[]" value="{{ $key }}" @checked(in_array($key,$filters['amenities']??[]))>{{ $label }}</label>
                @endforeach
                <label class="tick"><input form="rideFilters" type="checkbox" name="verified" value="1" @checked(!empty($filters['verified']))>Права проверены</label>
            </fieldset>
            <button form="rideFilters" type="submit">Применить фильтры</button>
            <small>Выбранные места можно забронировать одной заявкой.</small>
        </div>
    </aside>
    <div class="rideResults stack">
        @php($trust->load(collect($trips->items())->pluck('owner')))
        @forelse($trips as $trip)
            @include('roadai.parts.ride')
        @empty
            <section class="card rideEmpty">
                <img width="200" height="120" alt="" src="{{ asset('roadai-assets/meet.svg') }}">
                <h2>Нет доступных поездок</h2>
                <p>{{ $filterCount?'Снимите часть фильтров или измените дату.':'Измените дату, направление или число мест.' }}</p>
                <div class="row flow">
                    @if($filterCount)<a class="btn soft" href="{{ $reset }}">Сбросить фильтры</a>
                    @else<a class="btn soft" href="{{ route('ra.drivers') }}">Все поездки</a>@endif
                    <a class="btn" href="{{ route('ra.plan') }}">Создать поездку</a>
                </div>
            </section>
        @endforelse
        @if($trips->hasPages())@include('roadai.parts.pages',['list'=>$trips])@endif
    </div>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/ride-search.js?v=1') }}"></script>@endpush
