@extends('roadai.layouts.app')
@push('head')
@if(filled(config('roadplaces.map_key')))
<link rel="preconnect" href="https://mapgl.2gis.com">
<link rel="preload" as="script" href="https://mapgl.2gis.com/api/js/v1">
@endif
@endpush
@section('content')
@php
$atlasCities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')),true);
@endphp
@php
$initial = $copy ? $copy->only(['vehicle','fuel','crew','minutes','car_id','departure_timezone','arrival_timezone'])+['toll_known'=>$copy->tollKnown(),'km'=>$copy->meters/1000,'points'=>$copy->points->map->only(['name','lat','lon'])]+$copy->estimate->toArray() : null;
@endphp
<div id="planner" data-place="{{ json_encode($savedPlace??null) }}"  data-cities="{{ json_encode($atlasCities) }}" data-copy="{{ json_encode($initial) }}" data-city="{{ $profile->city }}" data-limit="{{ $profile->preferences_saved || $profile->interests!==null?$profile->budget:0 }}" class="stack">
<div class="columns">
<div class="plannerPanel">
<form id="budget" class="stack">
<nav class="stepNav" aria-label="Шаги планирования">@foreach(['Маршрут','Авто и бюджет','Условия'] as $index=>$text)<button type="button" class="soft" data-step-to="{{ $index }}">{{ $index+1 }}. {{ $text }}</button>@endforeach</nav>
<div data-stage="0" class="stack">
<section class="card stack">
<div class="row spread"><h2>Маршрут</h2><button class="link swapRoute" id="swapRoute" type="button">⇄ Поменять</button></div>
<datalist id="cities">@foreach($atlasCities as $city=>$xy)<option value="{{ $city }}"></option>@endforeach</datalist>
<div id="points" class="stack"></div>
<small>Выберите город из списка, найдите место или укажите точку на карте.</small>
<label class="tick"><input id="avoid" type="checkbox" @checked((config('navigation.tomtom') || \App\RoadAI\Services\TwoGisRouting::configured()) && ($copy?->navigation['avoid']??false)) @disabled(!config('navigation.tomtom') && !\App\RoadAI\Services\TwoGisRouting::configured())> Избегать платных дорог</label>
@if(!config('navigation.tomtom') && !\App\RoadAI\Services\TwoGisRouting::configured())<small>Объезд платных дорог и расчёт с пробками пока недоступны.</small>@endif
<div class="row flow"><button type="button" class="soft" id="add">＋ Остановка</button><button type="button" id="build">Построить</button></div>
<details id="alongRoute" hidden><summary>Посадка попутчиков по пути</summary>
<label>От центра города до линии маршрута<select id="cityRadius"><option value="3">До 3 км</option><option value="8" selected>До 8 км</option><option value="15">До 15 км</option></select></label>
<small>Выберите города, где готовы остановиться. Расстояние указано по прямой. Нажмите «Добавить остановки», чтобы пересчитать реальный путь до центра города. Точку встречи можно уточнить на карте.</small>
<div class="row flow" id="townOptions"></div></details>
<div id="stopSelection"  class="stack" hidden><div id="picked" class="row flow"></div><button type="button" id="applyStops" hidden>Добавить остановки</button></div>
<div id="variants" aria-label="Варианты пути"></div>
<div id="sections" aria-live="polite"></div>
<small id="routeState" role="status">Введите расстояние и время или постройте путь.</small>
<div class="two"><label>Дата выезда<input type="date" name="departure" required></label>
<label>Время выезда<input type="time" required name="leave_time" value="{{ $copy?->leave_time??'' }}"></label></div>
<details><summary>Часовые пояса · {{ config('app.timezone') }}</summary>
@foreach(['departure_timezone'=>'Выезд','arrival_timezone'=>'Прибытие'] as $field=>$label)
<label>{{ $label }}<select name="{{ $field }}">
@foreach(DateTimeZone::listIdentifiers() as $zone)<option @selected(($copy?->{$field} ?? config('app.timezone'))===$zone)>{{ $zone }}</option>@endforeach
</select></label>
@endforeach</details>
<details id="manual"><summary>Расстояние, время и стоимость дорог</summary><div class="two">
<label>Платные дороги, ₽<input type="number" step=".01" min="0" name="toll" placeholder="Неизвестно" max="1000000"></label>
<label>Путь, км<input type="number" name="km" min=".01" max="20000" step=".001" required></label>
<label>Время, мин<input type="number" name="minutes" min="1" max="60000" required></label>
</div><small>Если тариф неизвестен, оставьте поле пустым. Для трасс Автодора можно <a href="https://avtodor-tr.ru/" target="_blank" rel="noopener noreferrer">проверить стоимость проезда</a>.</small></details>
</section>
<button type="button" data-next>Далее · Авто и бюджет →</button></div>
<div data-stage="1" class="stack"><section class="card stack"><h2>Авто и бюджет</h2>
<label>Мои машины<select name="car_id" id="cars"><option value="">Ручной ввод</option>
@foreach($cars as $car)<option value="{{ $car->id }}" data-tank="{{ $car->tank_capacity }}" data-reserve="{{ $car->fuel_reserve }}" data-capacity="{{ $car->passenger_capacity }}" data-fuel="{{ $car->fuel }}" data-rate="{{ $car->consumption }}">{{ $car->model }}</option>@endforeach
</select></label>
@include('roadai.parts.catalog')
<label>Марка и модель<input name="vehicle" maxlength="100" placeholder="Марка и модель" required></label>
<div class="two">
<label>Топливо автомобиля<input name="fuel" list="fuelTypes" placeholder="Выберите марку" required maxlength="30"></label><datalist id="fuelTypes">@foreach(['АИ-92','АИ-95','АИ-98','АИ-100','Дизель','Газ','Электро'] as $fuel)<option value="{{ $fuel }}"></option>@endforeach</datalist>
@foreach(['price'=>['Цена литра, ₽',0.01,500],'consumption'=>['Литров на 100 км',0.1,60],'factor'=>['Коэффициент (обычно 1)',0.5,2]] as $key=>[$title,$min,$max])
<label>{{ $title }}<input type="number" name="{{ $key }}" step=".01" placeholder="{{ $key==='factor'?'1':'0' }}" min="{{ $min }}" max="{{ $max }}" @required($key!=='factor')></label>
@endforeach
</div>@include('roadai.parts.fuel-quote',['fuelField'=>'fuel','priceField'=>'price'])</section>
<details class="card stack" id="stopOptions"><summary>Подобрать АЗС и ночёвки</summary>
<div class="two">
<label>Объём бака, л<input id="tankSize" type="number" step="any" placeholder="55"></label>
<label>Сейчас в баке, л<input id="tankLeft" type="number" step="any" placeholder="32"></label>
<label>Резерв, л<input id="tankReserve" type="number" step="any" value="8"></label>
<label>Часов за рулём в день<input id="driveHours" type="number" step="any" value="8"></label>
</div>
<div class="stack" id="carParameters" hidden>
<label>Пассажирских мест без водителя<input type="number" id="passengerLimit" min="1" max="12" placeholder="Не задано"></label>
<button type="button" class="soft" id="storeLimits">Сохранить бак, резерв и места для этой машины</button>
<small role="status" id="limitsState"></small></div>
<small>Ориентировочный план по средней скорости и расходу. После остановки предполагается полный бак. Проверьте подъезд, часы работы и наличие топлива. Открывайте места, чтобы добавить их в маршрут.</small>
<button type="button" class="soft" id="suggestStops">Подобрать по маршруту</button>
<div id="stopPlan" class="stack" aria-live="polite"></div></details>
<section class="card stack"><h2>Проживание и участники</h2><small>Укажите дни и число участников. Пустые расходы считаются нулевыми.</small><div class="two">
@foreach(['days'=>['Дней',1,365],'nights'=>['Ночей',0,365],'rooms'=>['Номеров',1,20],'crew'=>['Всего человек (с водителем)',1,20],'night'=>['За номер в сутки, ₽',0,1000000],'food'=>['Еда в день на 1 чел., ₽',0,1000000],'extra'=>['Прочее, ₽',0,1000000]] as $key=>[$title,$min,$max])
<label>{{ $title }}<input type="number" name="{{ $key }}" placeholder="{{ $key==='factor'?'1':'0' }}" min="{{ $min }}" max="{{ $max }}" step="{{ $max>365?0.01:1 }}" @required(in_array($key,['days','crew']))></label>
@endforeach
</div></section><div class="row spread"><button type="button" class="soft" data-step-to="0">Назад</button><button type="button" data-next>Далее · Условия →</button></div></div>
<div data-stage="2" class="stack"><section class="card stack">@include('roadai.parts.terms')
<div class="stageActions">
<button type="submit" class="soft" id="save">Сохранить для себя</button>
<button id="publishTrip" type="submit">Опубликовать</button>
</div>
<small>Личная поездка не появится в поиске. После сохранения можно отправить друзьям ссылку на смету.</small>
<button type="button" class="link" data-step-to="1">← Назад к смете</button>
<small id="error" role="alert"></small></section>
</div></form>
<section class="card hero">
<div class="row spread flow">
<div class="row totals"><div class="tile"><small id="totalLabel">ВЕСЬ БЮДЖЕТ</small><strong id="total"></strong><small id="limit"></small></div>
<div class="tile blue"><small>С ЧЕЛОВЕКА</small><strong id="share"></strong><small id="crew"></small></div></div>
</div>
<button type="button" class="budgetBreakdown budgetOpen" id="budgetOpen" aria-haspopup="dialog">Расходы по категориям ↗</button>
</section>
</div>
<aside class="stack plannerMap">
<section class="card mapcard">
<div class="mapToolbar"><div class="stack pad mapFilters">

<details id="filters" class="mapCategory"><summary id="poiCategory">Места на карте</summary><div class="poiOptions" role="group" aria-label="Категории мест на маршруте">@foreach(['АЗС'=>'⛽','Еда'=>'🍴','Отели'=>'🏨','Магазины'=>'🛒','Курорты'=>'🏝️','Виды'=>'📸'] as $name=>$icon)<label><input type="checkbox" name="poiFilter" value="{{ $name }}"> {{ $icon }} {{ $name }}</label>@endforeach<button type="button" class="soft" id="poiClear">Сбросить</button></div></details>
<div id="gisSearch" class="gisSearch" hidden>
<div class="gisSearchField"><input id="gisQuery" type="search" maxlength="140" aria-label="Поиск на карте" placeholder="Поиск на карте…"><button type="button" class="soft" id="gisFind" aria-label="Найти" title="Найти"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></button></div>
<div id="gisResults" role="status" hidden></div>
</div></div>
<div id="pickMode" hidden><div class="row spread flow tile"><strong id="pickText"></strong><button type="button" class="soft" id="pickCancel">Отмена</button></div></div>
</div>
<button type="button" id="borderAlert" class="mapBorderAlert" aria-label="Маршрут пересекает границу — требования к документам" title="Пересечение границы" aria-haspopup="dialog" hidden>!</button>
<div id="map" data-mode="schematic" data-key="{{ config('roadai.maps') }}" data-gis-key="{{ config('roadplaces.map_key') }}"></div>
<div id="gisTools" class="gisTools" hidden aria-label="Инструменты карты"><button type="button" class="soft" id="gisLocate" aria-label="Моё местоположение" title="Моё местоположение"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21 3 3 10l7 3 3 8 8-18Z"/></svg></button><button id="gisEvents" type="button" class="soft" data-enabled="{{ filled(config('navigation.tomtom')) ? '1' : '0' }}" aria-pressed="false" title="Дорожные события" aria-label="Дорожные события">⚠</button><button type="button" class="soft" id="gisTilt" aria-label="Переключить 3D">3D</button><small id="gisEventStatus" role="status"></small></div>
<div id="mobileToolsDock"></div><div class="mapNotices"><div id="poiFeedback" hidden role="status"><small id="poiState"></small><small id="scan"></small><small id="snapshot"></small><button type="button" class="soft" id="retryPlaces" hidden>Повторить поиск мест</button></div><div id="mapStatus" class="mapStatus" role="status">Загрузка карты…</div></div>
<div class="mapA11yStatus" aria-live="polite"><span id="altLegend" hidden>Другие пути</span><span id="trafficLegend" hidden>Пробки</span><span id="paidLegend" hidden>Платные участки</span><small id="mapNote"></small></div>
<a class="mapAttribution" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">© OpenStreetMap contributors</a>
<dialog id="stopCard" aria-labelledby="stopTitle">
<div class="placeDialogShell">
<div class="row spread placeDialogTop"><strong class="chip" id="stopKind"></strong><button type="button" class="soft" aria-label="Закрыть" id="stopClose" autofocus>✕</button></div>
<div class="placeDialogScroll">
<h2 id="stopTitle" style="overflow-wrap:anywhere"></h2>
<div id="placeSummary" class="placeHeadline" hidden></div>
<p id="stopInfo" style="overflow-wrap:anywhere"></p>
<div class="row flow placeDirections"><button type="button" class="soft" id="stopFrom">Отсюда</button><button type="button" class="soft" id="stopTo">Сюда</button></div>
<button type="button" class="soft" id="savePlace">☆ В избранное</button>
<div id="mapObject" hidden></div>
<div id="neighbors"></div><details id="osmDetails" hidden><summary>Дополнительные данные OpenStreetMap</summary><div id="features"></div>
<section id="directory" data-gis="{{ filled(config('roadplaces.key'))?'1':'0' }}" hidden>
<div class="dirActions"></div><small role="status"></small><div class="dirList"></div>
</section></details><label id="customLabel">Название остановки<input id="customName" placeholder="Например, АЗС" maxlength="140"></label>
</div><div class="placeDialogFooter"><small role="status" id="stopError"></small>
<button type="button" id="stopNow">Добавить в маршрут</button>
<button type="button" class="soft" id="stopAdd"></button></div>
</div></dialog>
</section>
</aside>
</div></div>
<dialog id="borderDialog" aria-labelledby="borderTitle"><div class="stack"><div class="row spread"><h2 id="borderTitle">Пересечение границы</h2><button type="button" class="soft" data-close aria-label="Закрыть" autofocus>✕</button></div><p id="borderNote" class="borderWarning"></p><button type="button" data-close>Понятно</button></div></dialog>
<dialog id="roadEvent" aria-labelledby="roadEventTitle"><div class="stack"><div class="row spread"><h2 id="roadEventTitle"></h2><button type="button" class="soft" data-close aria-label="Закрыть">✕</button></div><p id="roadEventText"></p><small>Источник: TomTom Traffic</small></div></dialog>
<dialog id="budgetDetails" aria-labelledby="budgetTitle"><div class="stack"><div class="row spread"><h2 id="budgetTitle">Расходы по категориям</h2><button type="button" id="budgetClose" class="soft" aria-label="Закрыть" autofocus>✕</button></div><div><h1 id="direction">Новая поездка</h1><strong id="summary"></strong></div><div class="metrics">
@foreach(['gas'=>['Топливо','⛽'],'roads'=>['Платные трассы','🛣️'],'hotel'=>['Отель / Мотель','🛏️'],'meals'=>['Питание в пути','🍴']] as $id=>[$title,$emoji])
<div class="tile row spread"><div><small id="{{ $id }}Label">{{ $title }}</small><h3 id="{{ $id }}"></h3></div><span class="icon">{{ $emoji }}</span></div>
@endforeach
</div></div></dialog>

@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/planner.js?v=ui13') }}"></script>@endpush

