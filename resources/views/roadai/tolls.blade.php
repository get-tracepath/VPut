@extends('roadai.layouts.app')
@section('title','Платные дороги')
@section('content')
<div class="stack tollDesk">
<a href="{{ route('staff.home') }}">← Управление</a>
<header><h1>Платные дороги</h1><p>Проверьте участки и цены оператора перед публикацией. Изменения применяются к новым расчётам.</p></header>
@php
$watch = Cache::get('toll:report');
$samples = \App\RoadAI\Services\RoadPriceWatch::data('samples')['prices'];
@endphp
<details class="card stack">
<summary>Сверка цен · {{ count($samples) }} контрольных расчётов</summary>
<p>М-роуд · {{ ['ok'=>'таблицы совпали','failed'=>'нет связи','changed'=>'изменения'][Cache::get('toll:mroad')] ?? 'ожидает сверки' }}</p>
@if($watch)
<p>{{ $watch['checked'] }} · Подтверждено {{ count($watch['verified']) }} · Изменено {{ count($watch['changed']) }} · Без ответа {{ count($watch['missing']) }}</p>
@else
<p>Нет свежей сверки. Запустите vput:check-road-prices.</p>
@endif
<p><a href="{{ \App\RoadAI\Services\RoadPriceWatch::MROAD }}" target="_blank" rel="noopener noreferrer">Таблицы М-роуд ↗</a> · <a href="{{ \App\RoadAI\Services\RoadPriceWatch::CALCULATOR }}" target="_blank" rel="noopener noreferrer">Калькулятор Автодора ↗</a></p>
<p>Ниже приведены справочные расчёты для легкового автомобиля. Они не заменяют опубликованные тарифы.</p>
@foreach($samples as $key=>$sample)
<p><b>{{ strtoupper(explode('--',substr($key,1))[0]) }}</b> · {{ $sample['from'] }} → {{ $sample['to'] }} · {{ $sample['rub'] }} ₽ · {{ substr($sample['at'],0,10) }}
@if(in_array($key,$watch['changed']??[])) · Новая сверка {{ $watch['observed'][$key] ?? '—' }} ₽ · проверьте цену и условия
@elseif(isset($watch['verified'][$key])) · Совпадает
@else · Не проверено
@endif</p>
@endforeach
</details>
<nav class="tollRoadNav" aria-label="Дороги">
@foreach($roads as $r)
<a class="btn {{ $road->id===$r->id?'':'soft' }}" href="{{ route('staff.tolls',['road'=>$r->id]) }}" @if($r->id===$road->id) aria-current="page" @endif>{{ $r->name }}</a>
@endforeach
</nav>
<section class="card stack">
<div class="row spread flow"><h2>{{ $road->name }}</h2><a href="{{ $road->source }}" target="_blank" rel="noopener noreferrer">{{ $road->operator }} ↗</a></div>
<p role="status">{{ ['manual'=>'Ручная проверка цен и координат.', 'seed'=>'Загружены документы СЗКК. Ожидается первая сверка.', 'changed'=>'Документы изменились. Автоподстановка приостановлена до сверки.', 'failed'=>'Источник недоступен. Автоподстановка приостановлена.', 'ok'=>'Документы проверены.'][$road->status] }} {{ $road->checked_at }}</p>
<details><summary>Участки · {{ count($sections) }}</summary>
@forelse($sections as $section)
<div class="row spread flow tollRow"><div><strong>{{ $section->origin }} ↔ {{ $section->destination }}</strong>
@foreach($points[$section->id] as $pt)<small>{{ $pt->lat }}, {{ $pt->lon }}</small>@endforeach</div>
@if($road->status==='manual')
<details><summary>Удалить участок</summary>
<form method="post" action="{{ route('staff.tolls.save') }}">@csrf
<input type="hidden" name="road" value="{{ $road->id }}"><input type="hidden" name="id" value="{{ $section->id }}">
<button name="action" value="remove">Подтвердить удаление</button></form></details>
@endif
</div>
@empty<p>Нет контрольных точек. Автоматический расчёт пока недоступен.</p>@endforelse
</details>
@if($road->status==='manual')
<details><summary>Добавить участок</summary>
<form class="stack" method="post" action="{{ route('staff.tolls.save') }}">@csrf
<input type="hidden" name="road" value="{{ $road->id }}">
<p>Для отдельного пункта оплаты или рамки Free Flow задайте две точки на трассе по ходу движения, за 300 м – 6 км друг от друга. Избегайте развязок и параллельных дорог.</p>
<div class="two">@foreach(['origin'=>'Откуда','destination'=>'Куда'] as $field=>$label)
<label>{{ $label }}<input required name="{{ $field }}" maxlength="70" value="{{ old($field) }}"></label>@endforeach</div>
@foreach([1,2] as $i)
<div class="two">@foreach(['lat'=>'Широта','lon'=>'Долгота'] as $field=>$label)
<label>{{ $label }} · {{ $i }}<input required type="number" step=".000001" name="{{ $field.$i }}" value="{{ old($field.$i) }}"></label>
@endforeach</div>@endforeach
<button name="action" value="section">Сохранить участок</button>
</form></details>
@endif
@if($nodes->count())
<details><summary>Опубликовать тариф</summary>
<form class="stack" method="post" action="{{ route('staff.tolls.save') }}">@csrf
<input type="hidden" name="road" value="{{ $road->id }}">
<p>Новая запись заменяет предыдущую для того же направления, категории, способа оплаты и пересекающихся дат. Для обратного пути добавьте отдельную запись.</p>
<div class="two">
@foreach(['origin'=>'Въезд','destination'=>'Выезд'] as $field=>$label)
<label>{{ $label }}<select required name="{{ $field }}"><option value="">Выберите пункт</option>@foreach($nodes as $node)<option @selected(old($field)===$node)>{{ $node }}</option>@endforeach</select></label>
@endforeach
@include('roadai.parts.toll-options')
@foreach(['starts'=>'Действует с','ends'=>'До включительно'] as $field=>$label)
<label>{{ $label }}<input type="date" name="{{ $field }}" required value="{{ old($field) }}"></label>
@endforeach
</div>
<p>Тарифные сутки начинаются в 01:00 по Москве. Для одинаковой цены заполните все поля одной суммой.</p>
<div class="two">
@foreach(['Ночь 01–06','Пн–Чт 06–01','Пт 06–01','Сб 06–01','Вс 06–01'] as $i=>$period)
<label>{{ $period }}, ₽<input type="number" required name="prices[]" min="0" max="1000000" value="{{ old('prices.'.$i) }}"></label>
@endforeach
</div>
<button name="action" value="rate">Опубликовать</button>
</form></details>
@endif
<details><summary>История изменений</summary>
@forelse($history as $update)<p>{{ $update->created_at }} · {{ $update->note }}</p>@empty<p>Изменений пока нет.</p>@endforelse</details>
</section>
<section class="card stack">
<h2>Тарифы · {{ $rates->total() }}</h2>
<form method="get" class="row flow"><input type="hidden" name="road" value="{{ $road->id }}"><label>Пункт въезда или выезда<input name="q" maxlength="60" value="{{ request('q') }}"></label><button>Найти</button></form>
@forelse($rates as $rate)
<article class="row spread flow tollRow">
<div><strong>{{ $rate->origin }} → {{ $rate->destination }}</strong>
<small>№{{ $rate->id }} · Категория {{ $rate->category }} · {{ config('navigation.toll_payments.'.$rate->payment) }} · {{ $rate->starts }} — {{ $rate->ends }}</small>
<p>Ночь / Пн–Чт / Пт / Сб / Вс · {{ implode(' / ',json_decode($rate->prices)) }} ₽</p>
<a target="_blank" rel="noopener noreferrer" href="{{ $rate->source }}">Источник ↗</a></div>
@if($rate->enabled)
<details><summary>Отключить</summary><form method="post" action="{{ route('staff.tolls.save') }}">@csrf
<input type="hidden" name="road" value="{{ $road->id }}"><input type="hidden" name="id" value="{{ $rate->id }}">
<button name="action" value="disable">Подтвердить</button></form></details>
@else<small>Отключён</small>@endif
</article>
@empty<p>Нет тарифов для выбранных условий.</p>@endforelse
<div class="row spread">@if($rates->previousPageUrl())<a href="{{ $rates->previousPageUrl() }}">← Назад</a>@endif @if($rates->nextPageUrl())<a href="{{ $rates->nextPageUrl() }}">Далее →</a>@endif</div>
</section>
</div>
@endsection
