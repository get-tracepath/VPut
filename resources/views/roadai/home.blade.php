@extends('roadai.layouts.app')
@section('title','Планировщик поездок')
@push('head')<link rel="stylesheet" href="{{ asset('roadai-assets/css/front.css') }}?v=2">@endpush
@section('content')
@php
$atlasCities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')),true);
@endphp
<div class="front">
<section class="landingHero">
<div><span class="heroTag">Новое поколение автопутешествий</span><h1>Планируйте маршруты, делите бензин и находите попутчиков</h1>
<p>VPut объединяет умный планировщик трасс, прозрачную смету поездки, ИИ-ассистента и сообщество водителей.</p></div>
</section>
<section class="landingSearch card" aria-label="Куда едем?">

<form id="departure" action="{{ route('ra.drivers') }}" data-plan="{{ route('ra.plan') }}">
<label><span class="searchLabel">Откуда</span><span class="searchIcon" aria-hidden="true">○</span><input required list="towns" id="from" name="from" placeholder="Откуда" autocomplete="off"></label>
<button type="button" id="reverse" aria-label="Поменять города местами">⇄</button>
<label><span class="searchLabel">Куда</span><span class="searchIcon" aria-hidden="true">⌖</span><input required list="towns" id="to" name="to" placeholder="Куда" autocomplete="off"></label>
<label><span class="searchLabel">Дата выезда</span><input type="date" id="startDate" name="date" min="{{ today()->toDateString() }}"></label>
<label><span class="searchLabel">Мест</span><span class="searchIcon" aria-hidden="true">♙</span><input type="number" id="heroSeats" name="seats" min="1" max="12" value="1"></label>
<button type="submit">Найти поездку</button>
<datalist id="towns">@foreach($atlasCities as $city=>$xy)<option value="{{ $city }}"></option>@endforeach</datalist>
</form>
</section>
<div class="row spread flow originActions landingShortcuts"><a href="{{ route('ra.plan') }}" data-own>Создать свой маршрут →</a><a href="{{ route('ra.ai') }}">Спросить ИИ →</a></div>
<section class="card howItWorks" id="how-it-works"><h2>Как работает VPut</h2><div class="howGrid">
@foreach([['Проложите маршрут','Выберите города, остановки и подходящий вариант дороги.'],['Рассчитайте расходы','Укажите автомобиль и стоимость топлива.'],['Найдите попутчиков','Опубликуйте поездку или подайте заявку водителю.']] as [$title,$detail])
<div><h3>{{ $title }}</h3><p>{{ $detail }}</p></div>
@endforeach
</div></section>
<section class="featureGrid" id="features">
@foreach([['⛽','Бензин и смета','Расход топлива, жильё, питание и стоимость на человека.','ra.plan'],['✦','ИИ-помощник','Подбор маршрута с учётом бюджета и погоды.','ra.ai'],['✓','Проверка водителей','Подтверждение телефона, отзывы и проверка прав.','ra.drivers'],['⊕','SOS и безопасность','Сигнал модератору и связь с доверенным контактом.','ra.account']] as [$symbol,$title,$detail,$route])
<a class="card featureCard" href="{{ route($route) }}"><span aria-hidden="true">{{ $symbol }}</span><h3>{{ $title }}</h3><p>{{ $detail }}</p></a>
@endforeach
</section>
<section class="fuelDemo" id="split">
<div><h2>Сколько на бензин?</h2><p>Расходы на топливо для всего экипажа.</p></div>
<label>Топливо<select name="fuelGrade" id="fuelGrade">@foreach(['92'=>'АИ-92','95'=>'АИ-95','98'=>'АИ-98','100'=>'АИ-100','diesel'=>'Дизель','other'=>'Другое'] as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
@foreach(['distance'=>'Км','rate'=>'Л/100 км','cost'=>'₽/л','pax'=>'Человек'] as $id=>$title)
<label>{{ $title }}<input type="number" step="{{ $id==='pax'?1:'any' }}" min="{{ $id==='pax'?1:0.01 }}" max="{{ ['pax'=>20,'rate'=>60,'cost'=>500][$id]??20000 }}" id="{{ $id }}" name="{{ $id }}" placeholder="0" @if($id==='pax') value="1" @endif required></label>
@endforeach
<div><output id="part"></output><small>с человека · <span id="fuelTotal">—</span> всего</small></div>
@include('roadai.parts.fuel-quote',['fuelField'=>'fuelGrade','priceField'=>'cost'])
</section>
<section class="landingDestinations stack">
<div class="row spread flow"><div><h2>Популярные направления</h2><p>Выбирайте готовые маршруты или создавайте свои</p></div><a href="{{ route('ra.drivers') }}">Все поездки →</a></div>
<div class="destinationGrid popularGrid">
@foreach(['Екатеринбург'=>'Тюмень','Санкт-Петербург'=>'Москва','Уфа'=>'Казань'] as $to=>$from)
@php($direction=$popular[$to]??null)
@php($example=$direction['trip']??null)
<a class="card destination popularDestination" href="{{ route('ra.drivers',compact('from','to')) }}">
<div class="row spread flow"><strong>{{ $from }} → {{ $to }}</strong>
@if($example)<span class="chip green">от {{ number_format($example->cost(1)['shares'][0]/100,0,',',' ') }} ₽</span>@endif</div>
<small>@if($example){{ round($example->meters/1000) }} км · ~{{ intdiv($example->minutes,60) }} ч {{ $example->minutes%60 }} мин · Сегодня: {{ $direction['today'] }}@if(!$example->tollKnown()) · без платных дорог@endif @else Найти поездки → @endif</small>
</a>
@endforeach
</div>
</section>
@isset($rides)
@include('roadai.parts.rail')
@else
<section class="stack"><div class="row spread flow"><h2>Опубликованные поездки</h2><a href="{{ route('ra.drivers') }}">Все поездки →</a></div><div class="card"><p>Войдите, чтобы просматривать доступные поездки и подать заявку.</p><a href="{{ route('ra.drivers') }}">Найти поездку →</a></div></section>
@endisset
<section class="reviewSection stack"><h2>Отзывы путешественников</h2>
<div class="reviewGrid">
@forelse($feedback??[] as $review)
<article class="card stack"><span class="ratingStars" aria-label="Оценка {{ $review->rating }} из 5">{{ str_repeat('★', max(0,min(5,(int)$review->rating))) }}</span><p>{{ $review->comment }}</p><small>Участник поездки</small></article>
@empty<div class="card"><p>{{ auth()->check()?'Пока нет опубликованных отзывов.':'Войдите, чтобы просматривать отзывы участников.' }}</p></div>@endforelse
</div></section>
<section id="faq" class="card questions">
<h2>Частые вопросы</h2>
<details><summary>Можно ли планировать поездку без машины?</summary><p>Да. Зарегистрируйтесь, откройте «Найти поездку» и выберите поездку по направлению и дате. Место появится в кабинете после подтверждения водителем.</p></details>
<details><summary>Как проверяются водители?</summary><p>В профиле отображается подтверждение телефона, водительских прав и отзывы участников. Проверка не гарантирует безопасность поездки.</p></details>
<details><summary>Как работает SOS?</summary><p>Сигнал передаётся модератору; также можно отправить SMS доверенному контакту. Это не вызов экстренных служб.</p></details>
<details><summary>Кто увидит мою поездку?</summary><p>Черновик доступен вам. После публикации зарегистрированные пользователи увидят ваше имя, описание, маршрут, машину и смету. Отдельная ссылка открывает смету всем, у кого она есть. Ссылку можно отозвать.</p></details>
<details><summary>Как проверить расходы?</summary><p>Укажите расход автомобиля, цену топлива, жильё и еду. Итог зависит от ваших данных. Фактическая стоимость и время в пути могут отличаться.</p></details>
</section>
<details class="card landingPreview"><summary>Предпросмотр маршрута</summary><div class="opening previewInner">
<div class="origin"><h2>Подготовьте маршрут заранее</h2><p>Проверьте дорогу, посмотрите остановки, рассчитайте расходы и сохраните поездку.</p><a class="btn" href="{{ route('ra.plan') }}" data-own>Открыть планировщик →</a></div>
<figure id="routeDemo" data-router="{{ rtrim(config('roadai.osrm'),'/') }}" data-towns="{{ json_encode($atlasCities) }}">
<svg viewBox="0 0 690 520" id="routeArt" role="img" aria-label="Схема выбранного направления" class="routePreview">
<defs><pattern id="routeGrid" width="32" height="32" patternUnits="userSpaceOnUse"><path d="M32 0H0V32" fill="none" stroke="#fff" stroke-opacity=".09"/></pattern></defs>
<rect width="690" height="520" rx="21" fill="url(#routeGrid)"/>
<g fill="white" font-size="21"><text x="34" y="46" letter-spacing="3">VPut · Карта маршрута</text><text x="654" y="46" text-anchor="end">С ↑</text>
<text x="34" y="466" id="previewStatus" aria-live="polite"></text></g>
<g id="demoLine"></g><g id="demoEmpty" fill="#d2f6dd" text-anchor="middle"><path d="M92 310C200 120 260 400 555 180" stroke="#baf995" stroke-width="6" stroke-dasharray="9 12" fill="none"/><circle cx="92" cy="310" r="13"/><circle cx="555" cy="180" r="13"/><text x="345" y="375" font-size="26">Выберите направление</text></g>
</svg>
<figcaption><a href="{{ route('ra.plan') }}" data-own>Открыть карту ↗</a> · Схема OSRM · <a href="https://www.openstreetmap.org/copyright">© OpenStreetMap</a></figcaption></figure>
</div></details>
<footer class="landingFooter"><div><strong>V<em>Put</em></strong><p>Планирование автопутешествий, смета и поиск попутчиков.</p></div><div><h3>Сервис</h3><a href="{{ route('ra.plan') }}">Планировщик</a><a href="{{ route('ra.drivers') }}">Поиск поездок</a><a href="{{ route('ra.ai') }}">ИИ-помощник</a></div><div><h3>Аккаунт</h3><a href="{{ route('ra.account') }}">Личный кабинет</a><a href="{{ route('ra.people') }}">Заявки и чаты</a>@guest<a href="{{ config('roadai.auth')?route('ra.login'):config('roadai.login') }}">Войти / Регистрация</a>@endguest</div><div><h3>Источники</h3><a href="https://www.geonames.org/">GeoNames</a><a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a><small>© {{ now()->year }} VPut</small></div></footer>
</div>
@endsection
@push('scripts')<script type="module" src="{{ asset('roadai-assets/js/front.js?v=mockup1') }}"></script>@endpush
