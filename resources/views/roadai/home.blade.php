@extends('roadai.layouts.app')
@section('title','Планировщик поездок')
@push('head')<link rel="stylesheet" href="{{ asset('roadai-assets/css/front.css') }}?v=2">@endpush
@section('content')
@php
$atlasCities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')),true);
@endphp
<div class="front">
<section class="opening">
<div class="origin">
<span class="overline">✦ &nbsp; Умный планировщик</span><h1>Куда едем?</h1>
<p>Проложите маршрут, выберите остановки и разделите расходы на дорогу с попутчиками.</p>
<form id="departure" action="{{ route('ra.drivers') }}" data-plan="{{ route('ra.plan') }}">
<div class="stations">
@foreach(['from'=>'Откуда','to'=>'Куда'] as $id=>$selected)
<label>{{ $id==='from'?'Откуда':'Куда' }}
<input required list="towns" id="{{ $id }}" name="{{ $id }}" placeholder="{{ $id==='from'?'Например, Тюмень':'Например, Екатеринбург' }}" autocomplete="off"></label>
@endforeach
<datalist id="towns">@foreach($atlasCities as $city=>$xy)<option value="{{ $city }}"></option>@endforeach</datalist>
<button type="button" id="reverse" aria-label="Поменять города местами">⇅</button>
</div>
<label class="dateField">Дата выезда<input type="date" id="startDate" name="date" min="{{ today()->toDateString() }}"></label>
<button>Найти поездку <span>→</span></button>
</form>
<div class="row spread flow originActions"><a href="{{ route('ra.plan') }}" data-own>＋ Создать свой маршрут</a><a href="{{ route('ra.ai') }}">✦ Спросить ИИ</a></div>
</div>
<figure id="routeDemo" data-router="{{ rtrim(config('roadai.osrm'),'/') }}" data-towns="{{ json_encode($atlasCities) }}">
<svg viewBox="0 0 690 520" id="routeArt" role="img" aria-label="Схема выбранного направления" class="routePreview">
<defs><pattern id="routeGrid" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M32 0H0V32" fill="none" stroke="#fff" stroke-opacity=".09"/></pattern></defs>
<rect width="690" height="520" rx="21" fill="url(#routeGrid)"/>
<g fill="white" font-size="21"><text x="34" y="46" letter-spacing="3">VPut · Карта маршрута</text><text x="654" y="46" text-anchor="end">С ↑</text>
<text x="34" y="466" id="previewStatus" aria-live="polite"></text></g>
<g id="demoLine"></g><g id="demoEmpty" fill="#d2f6dd" text-anchor="middle"><path d="M92 310C200 120 260 400 555 180" stroke="#baf995" stroke-width="6" stroke-dasharray="9 12" fill="none"/><circle cx="92" cy="310" r="13"/><circle cx="555" cy="180" r="13"/><text x="345" y="375" font-size="26">Выберите направление</text></g>
</svg>
<figcaption><a href="{{ route('ra.plan') }}" data-own>Открыть карту ↗</a> · Схема OSRM · <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap</a></figcaption></figure>
</section>
@isset($rides)
@include('roadai.parts.rail')
@endisset
<section class="fuelDemo" id="split">
<div><h2>Калькулятор топлива</h2><p>Разделите стоимость топлива на всех участников, включая водителя.</p></div>
@foreach(['distance'=>'Км','rate'=>'Л/100 км','cost'=>'₽/л','pax'=>'Человек'] as $id=>$title)
<label>{{ $title }}<input type="number" step="{{ $id==='pax'?1:'any' }}" min="{{ $id==='pax'?1:0.01 }}" max="{{ ['pax'=>20,'rate'=>60,'cost'=>500][$id]??20000 }}" id="{{ $id }}" name="{{ $id }}" placeholder="0" required></label>
@endforeach
<div><output id="part"></output><small>с человека</small></div>
</section>
<section class="contents" id="features">
<h2>Дорога начинается<br>с плана</h2>
<div>
@foreach(['ai'=>['Обсудить поездку','Спросите, где остановиться на выходные.'],'plan'=>['Посмотреть карту','Найдите заправки, кафе и ночлег у трассы.'],'people'=>['Найти попутчиков','Опубликуйте поездку и договоритесь о встрече в чате.']] as $page=>[$label,$detail])
<a href="{{ route('ra.'.$page) }}"><div><h3>{{ $label }}</h3><p>{{ $detail }}</p></div><span>→</span></a>
@endforeach
</div>
</section>
<section id="faq" class="card questions">
<h2>Перед выездом</h2>
<details><summary>Можно ли планировать поездку без машины?</summary><p>Да. Зарегистрируйтесь, откройте «Найти поездку» и выберите поездку по направлению и дате. Место появится в кабинете после подтверждения водителем.</p></details>
<details><summary>Кто увидит мою поездку?</summary><p>Черновик доступен вам. После публикации зарегистрированные пользователи увидят ваше имя, описание, маршрут, машину и смету. Отдельная ссылка открывает смету всем, у кого она есть. Ссылку можно отозвать.</p></details>
<details><summary>Как проверить расходы?</summary><p>Укажите расход автомобиля, цену топлива, жильё и еду. Итог зависит от ваших данных. Фактическая стоимость и время в пути могут отличаться.</p></details>
</section>
<footer class="row spread"><a href="https://www.geonames.org/">© GeoNames</a><strong>V<em>Put</em></strong><a href="{{ route('ra.plan') }}">Открыть планировщик →</a></footer>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/front.js?v=design2') }}"></script>@endpush
