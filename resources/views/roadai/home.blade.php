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
<h1>Куда едем?</h1>
<p>Проложите путь, выберите остановки и узнайте, во сколько обойдётся дорога каждому.</p>
<form id="departure" action="{{ route('ra.plan') }}">
<div class="stations">
@foreach(['from'=>'Тюмень','to'=>'Екатеринбург'] as $id=>$selected)
<label>{{ $id==='from'?'Откуда':'Куда' }}
<input required list="towns" id="{{ $id }}" value="{{ $selected }}" autocomplete="off"></label>
@endforeach
<datalist id="towns">@foreach($atlasCities as $city=>$xy)<option value="{{ $city }}"></option>@endforeach</datalist>
<button type="button" id="reverse" aria-label="Поменять города местами">⇅</button>
</div>
<button>Построить маршрут <span>→</span></button>
</form>
<a href="{{ route('ra.drivers') }}">Еду пассажиром · найти водителя →</a>
</div>
<figure id="routeDemo" data-router="{{ rtrim(config('roadai.osrm'),'/') }}" data-towns="{{ json_encode($atlasCities) }}">
<svg viewBox="0 0 690 520" id="routeArt" role="img" aria-label="Схема выбранного направления" style="display:block;width:100%;border-radius:21px;background:#104ac7">
<image href="{{ asset('roadai-assets/contours.svg') }}?v=guide1" width="690" height="520"/>
<g fill="white" font-size="21"><text x="34" y="46" letter-spacing="3">ROAD AI</text><text x="654" y="46" text-anchor="end">С ↑</text>
<text x="34" y="466" id="previewStatus" aria-live="polite"></text></g>
<g id="demoLine"></g>
</svg>
<figcaption>Схема · OSRM · <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap</a></figcaption></figure>
</section>
@isset($rides)
@include('roadai.parts.rail')
@endisset
<section class="fuelDemo" id="split">
<div><h2>Сколько на бензин?</h2><p>Разделите стоимость топлива поровну.</p></div>
@foreach(['distance'=>['Км',344],'rate'=>['Л/100 км',8],'cost'=>['₽/л',60],'pax'=>['Человек',2]] as $id=>[$title,$value])
<label>{{ $title }}<input type="number" step="{{ $id==='pax'?1:'any' }}" min="{{ $id==='pax'?1:0 }}" max="20000" id="{{ $id }}" value="{{ $value }}" required></label>
@endforeach
<div><output id="part"></output><small>с человека</small></div>
</section>
<section class="contents" id="features">
<h2>Дорога начинается<br>с плана</h2>
<div>
@foreach(['ai'=>['Обсудить поездку','Спросите, где остановиться на выходные.'],'plan'=>['Посмотреть карту','Найдите заправки, кафе и ночлег у трассы.'],'people'=>['Найти попутчиков','Опубликуйте поездку и договоритесь о встрече в чате.']] as $page=>[$label,$detail])
<a href="{{ route('ra.'.$page) }}"><b>0{{ $loop->iteration }}</b><div><h3>{{ $label }}</h3><p>{{ $detail }}</p></div><span>→</span></a>
@endforeach
</div>
</section>
<section id="faq" class="card questions">
<h2>Перед выездом</h2>
<details><summary>Можно ли планировать поездку без машины?</summary><p>Да. Зарегистрируйтесь, откройте «Найти поездку» и выберите поездку по направлению и дате. Место появится в кабинете после подтверждения водителем.</p></details>
<details><summary>Кто увидит мою поездку?</summary><p>Черновик доступен вам. После публикации зарегистрированные пользователи увидят ваше имя, описание, маршрут, машину и смету. Отдельная ссылка открывает смету всем, у кого она есть. Ссылку можно отозвать.</p></details>
<details><summary>Как проверить расходы?</summary><p>Укажите расход автомобиля, цену топлива, жильё и еду. Итог зависит от ваших данных. Фактическая стоимость и время в пути могут отличаться.</p></details>
</section>
<footer class="row spread"><a href="https://www.geonames.org/">© GeoNames</a><strong>Road<em>AI</em></strong><a href="{{ route('ra.plan') }}">Открыть планировщик →</a></footer>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/front.js?v=guide1') }}"></script>@endpush
