@extends('roadai.layouts.app')
@section('content')
@php
$atlasCities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')),true);
@endphp
@php
$initial = $copy ? $copy->only(['vehicle','fuel','crew','minutes','car_id'])+['toll_known'=>$copy->tollKnown(),'km'=>$copy->meters/1000,'points'=>$copy->points->map->only(['name','lat','lon'])]+$copy->estimate->toArray() : null;
@endphp
<div class="row spread flow planHeading"><div><h1>Планировщик маршрута</h1><p>Маршрут, расходы и условия поездки за три шага</p></div><a class="btn soft" href="{{ route('ra.ai') }}">✦ Спросить ИИ</a></div>
<div id="planner"  data-cities="{{ json_encode($atlasCities) }}" data-copy="{{ json_encode($initial) }}" data-city="{{ $profile->city }}" data-limit="{{ $profile->preferences_saved || $profile->interests!==null?$profile->budget:0 }}" class="stack">
<div class="columns">
<div class="plannerPanel">
<form id="budget" class="stack">
<nav class="stepNav" aria-label="Шаги планирования">@foreach(['Маршрут','Авто и бюджет','Условия'] as $index=>$text)<button type="button" class="soft" data-step-to="{{ $index }}"><b>{{ $index+1 }}</b>{{ $text }}</button>@endforeach</nav>
<div data-stage="0" class="stack">
<section class="card stack">
<h2>Маршрут</h2>
<datalist id="cities">@foreach($atlasCities as $city=>$xy)<option value="{{ $city }}"></option>@endforeach</datalist>
<div id="points" class="stack"></div>
<small>Выберите город из <a href="https://www.geonames.org/">списка</a> или нажмите ◎ и укажите место на карте.</small>
<label class="tick"><input id="avoid" type="checkbox" @checked(config('navigation.tomtom') && ($copy?->navigation['avoid']??false)) @disabled(!config('navigation.tomtom'))> Избегать платных дорог</label>
@if(!config('navigation.tomtom'))<small>Объезд платных дорог и расчёт с пробками пока недоступны.</small>@endif
<div class="row flow"><button type="button" class="soft" id="add">＋ Остановка</button><button type="button" id="build">Построить</button></div>
<div id="variants" aria-label="Варианты пути"></div>
<div id="sections" aria-live="polite"></div>
<small id="routeState" role="status">Введите расстояние и время или постройте путь.</small>
<div class="two"><label>Дата выезда<input type="date" name="departure" min="{{ today()->toDateString() }}" required></label>
<label>Время выезда<input type="time" required name="leave_time" value="{{ $copy?->leave_time??'' }}"></label></div>
<details id="manual"><summary>Расстояние, время и стоимость дорог</summary><div class="two">
<label>Платные дороги, ₽<input type="number" step=".01" min="0" name="toll" placeholder="Неизвестно" max="1000000"></label>
<label>Путь, км<input type="number" name="km" min=".01" max="20000" step=".001" required></label>
<label>Время, мин<input type="number" name="minutes" min="1" max="60000" required></label>
</div><small>Если тариф неизвестен, оставьте поле пустым. Для трасс Автодора можно <a href="https://avtodor-tr.ru/" target="_blank" rel="noopener noreferrer">проверить стоимость проезда</a>.</small></details>
</section>
<button type="button" data-next>Далее · Авто и бюджет →</button></div>
<div data-stage="1" class="stack"><section class="card stack"><h2>Авто и бюджет</h2>
<label>Мои машины<select name="car_id" id="cars"><option value="">Ручной ввод</option>
@foreach($cars as $car)<option value="{{ $car->id }}" data-fuel="{{ $car->fuel }}" data-rate="{{ $car->consumption }}">{{ $car->model }}</option>@endforeach
</select></label>
@include('roadai.parts.catalog')
<label>Марка и модель<input name="vehicle" maxlength="100" placeholder="Марка и модель" required></label>
<div class="two">
<label>Топливо автомобиля<input name="fuel" list="fuelTypes" placeholder="Выберите марку" required maxlength="30"></label><datalist id="fuelTypes">@foreach(['АИ-92','АИ-95','АИ-98','АИ-100','Дизель','Газ','Электро'] as $fuel)<option value="{{ $fuel }}"></option>@endforeach</datalist>
@foreach(['price'=>['Цена литра, ₽',0.01,500],'consumption'=>['Литров на 100 км',0.1,60],'factor'=>['Коэффициент (обычно 1)',0.5,2]] as $key=>[$title,$min,$max])
<label>{{ $title }}<input type="number" name="{{ $key }}" step=".01" placeholder="{{ $key==='factor'?'1':'0' }}" min="{{ $min }}" max="{{ $max }}" @required($key!=='factor')></label>
@endforeach
</div>@include('roadai.parts.fuel-quote',['fuelField'=>'fuel','priceField'=>'price'])</section>
<section class="card stack"><h2>Проживание и участники</h2><small>Укажите дни и число участников. Пустые расходы считаются нулевыми.</small><div class="two">
@foreach(['days'=>['Дней',1,365],'nights'=>['Ночей',0,365],'rooms'=>['Номеров',1,20],'crew'=>['Всего человек (с водителем)',1,20],'night'=>['За номер в сутки, ₽',0,1000000],'food'=>['Еда в день на 1 чел., ₽',0,1000000],'extra'=>['Прочее, ₽',0,1000000]] as $key=>[$title,$min,$max])
<label>{{ $title }}<input type="number" name="{{ $key }}" placeholder="{{ $key==='factor'?'1':'0' }}" min="{{ $min }}" max="{{ $max }}" step="{{ $max>365?0.01:1 }}" @required(in_array($key,['days','crew']))></label>
@endforeach
</div></section><div class="row spread"><button type="button" class="soft" data-step-to="0">Назад</button><button type="button" data-next>Далее · Условия →</button></div></div>
<div data-stage="2" class="stack"><section class="card stack">@include('roadai.parts.terms')
<button type="button" class="soft" data-step-to="1">← Авто и бюджет</button>
<button id="save">Сохранить новую поездку</button>
<small id="error" role="alert"></small></section>
</div></form>
<section class="card hero">
<div class="row spread flow">
<div><h1 id="direction">Новая поездка</h1><strong id="summary"></strong></div>
<div class="row totals"><div class="tile"><small id="totalLabel">ВЕСЬ БЮДЖЕТ</small><strong id="total"></strong><small id="limit"></small></div>
<div class="tile blue"><small>С ЧЕЛОВЕКА</small><strong id="share"></strong><small id="crew"></small></div></div>
</div>
<details class="budgetBreakdown"><summary>Расходы по категориям</summary><div class="metrics">
@foreach(['gas'=>['Топливо','⛽'],'roads'=>['Платные трассы','🛣️'],'hotel'=>['Отель / Мотель','🛏️'],'meals'=>['Питание в пути','🍴']] as $id=>[$title,$emoji])
<div class="tile row spread"><div><small id="{{ $id }}Label">{{ $title }}</small><h3 id="{{ $id }}"></h3></div><span class="icon">{{ $emoji }}</span></div>
@endforeach
</div></details>
</section>
</div>
<aside class="stack plannerMap">
<section class="card mapcard">
<div class="stack pad"><div><h2>Остановки по пути</h2><p>Поиск в радиусе 1 км от линии маршрута. Ищем по всему маршруту; на длинных маршрутах данные загружаются по частям.</p></div>

<div class="row flow" id="filters">@foreach(['Все'=>'','Еда'=>'🍴','АЗС'=>'⛽','Отели'=>'🏨','Магазины'=>'🛒','Курорты'=>'🏝️','Виды'=>'📸'] as $name=>$icon)<button class="{{ $name==='Все'?'dark':'soft' }}" data-kind="{{ $name }}">{{ $icon }} {{ $name }}</button>@endforeach</div></div>
<div id="pickMode" hidden><div class="row spread flow tile"><strong id="pickText"></strong><button type="button" class="soft" id="pickCancel">Отмена</button></div></div>
<div id="borderNote" class="borderWarning" role="alert" hidden></div>
<div id="map" data-key="{{ config('roadai.maps') }}"></div>
<div class="stack pad">
<div class="lineKey"><span>Выбранный путь</span><span id="altLegend" hidden>Другие пути</span><span id="trafficLegend" hidden>Пробки</span><span id="paidLegend" hidden>Платные участки</span></div>
<small id="snapshot"></small><small id="mapNote"></small><strong id="poiState" role="status">Сначала постройте маршрут.</strong>
<button type="button" class="soft" id="retryPlaces" hidden>Повторить поиск</button>
<input id="placeQuery" hidden type="search" aria-label="Поиск среди найденных мест" placeholder="Название, категория или улица">
<div class="row spread flow"><label>Порядок<select id="order"><option value="spread">По всей дороге</option><option value="km">От старта к финишу</option></select></label>
<button type="button" id="applyStops" hidden>Добавить остановки</button></div>
<div id="picked" class="row flow"></div>
<div id="results"></div>
<small id="scan" role="status"></small>
<small>Маршрут рассчитывается через {{ config('navigation.tomtom')?'TomTom или OSRM':'OSRM' }}. Поиск мест через Overpass · <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a>. Расстояние до дороги по прямой. Данные могут быть неполными.</small>
</div></section>
<section class="card stack"><h2>Хотите разделить расходы?</h2><p>Сохраните поездку, чтобы опубликовать её или поделиться сметой.</p><div class="row flow"><a class="btn dark" href="{{ route('ra.people') }}">Найти попутчиков</a><a href="{{ route('ra.account') }}">Мои поездки →</a></div></section>
</aside>
</div></div>
<dialog id="stopCard" aria-labelledby="stopTitle">
<div class="stack">
<div class="row spread"><strong class="chip" id="stopKind"></strong><button type="button" class="soft" aria-label="Закрыть" id="stopClose" autofocus>✕</button></div>
<h2 id="stopTitle" style="overflow-wrap:anywhere"></h2>
<p id="stopInfo" style="overflow-wrap:anywhere"></p>
<div id="neighbors"></div><div id="features"></div>
<section id="directory" data-gis="{{ filled(config('roadplaces.key'))?'1':'0' }}" hidden>
<div class="dirActions"></div><small role="status"></small><div class="dirList"></div>
</section><label id="customLabel">Название остановки<input id="customName" placeholder="Например, АЗС" maxlength="140"></label>
<small role="status" id="stopError"></small>
<button type="button" id="stopNow">Добавить в маршрут</button>
<button type="button" class="soft" id="stopAdd"></button>
</div></dialog>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/planner.js?v=responsive1') }}"></script>@endpush

