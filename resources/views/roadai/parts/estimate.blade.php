@php
$c=$trip->cost();
$e=$trip->estimate;
$tollKnown=$trip->tollKnown();
$rub=fn($v)=>number_format($v/100,2,',',' ').' ₽';
@endphp
@include('roadai.parts.border')
@if($trip->navigation && ($trip->navigation['provider']??null)==='TomTom')
<small>На момент расчёта · {{ \Carbon\Carbon::parse($trip->navigation['asof'])->format('d.m.Y H:i T') }} · задержка {{ isset($trip->navigation['delay'])?$trip->navigation['delay'].' мин':'неизвестна' }}</small>
@if(collect($trip->navigation['segments'])->contains(fn($piece)=>$piece['type']!=='traffic'))
<small>На маршруте есть платные участки.</small>
@endif
@endif
<section class="card stack estimate" data-print-title="{{ $trip->title() }}">
<div><b class="chip">Смета · {{ $trip->source }}</b>@if(!empty($tripOverview))<h2>Расходы по категориям</h2>@else<h1>{{ $trip->title() }}</h1>@endif
@if($trip->points->count()>2)<p>Остановки · {{ $trip->points->slice(1,-1)->pluck('name')->implode(' → ') }}</p>@endif
<p>{{ $trip->departure }} {{ $trip->leave_time }} · {{ $trip->meters/1000 }} км · {{ intdiv($trip->minutes,60) }} ч {{ $trip->minutes%60 }} мин · {{ $trip->vehicle }} · {{ $trip->fuel }}</p></div>
<div class="two"><div class="tile"><small>{{ $tollKnown ? "Бюджет поездки" : "Бюджет без платных дорог" }}</small><h2>{{ $rub($c['total']) }}</h2></div>
<div class="tile blue"><small>На человека · {{ $c['people'] }} чел.</small><h2>{{ $rub(min($c['shares'])) }}@if(max($c['shares'])!==min($c['shares'])) – {{ $rub(max($c['shares'])) }}@endif</h2></div></div>
@foreach(['Топливо ('.round($c['litres'],2).' л)'=>$c['fuel'],'Проживание'=>$c['hotel'],'Питание'=>$c['meals'],'Платные трассы'=>$e->toll,'Прочее'=>$e->extra] as $k=>$v)
<div class="row spread"><span>{{ $k }}</span><strong>{{ $k==="Платные трассы" && !$tollKnown ? "Не учтены" : $rub($v) }}</strong></div>
@endforeach
<small>Ночей · {{ $e->nights }}, номеров · {{ $e->rooms }}, дней · {{ $e->days }}. Питание на человека в день — {{ $rub($e->food) }}. Расход — {{ $e->consumption }} л/100 км, коэффициент {{ $e->factor }}, литр — {{ $rub($e->price) }}.</small>
@if($trip->seat_price!==null)<p>Смета показывает расходы поездки. Для заявок действует отдельная цена водителя.</p>@endif
<details><summary>Доли участников</summary>@foreach($c['shares'] as $i=>$amount)<p>Участник {{ $i+1 }} · {{ $rub($amount) }}</p>@endforeach</details>
<button type="button" class="soft" data-print>Печать / Сохранить PDF</button>
</section>

