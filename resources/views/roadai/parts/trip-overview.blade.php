@php
$start=$trip->leave_time ? $trip->departureTime() : null;
$finish=$start?->copy()->addMinutes((int)$trip->minutes)?->setTimezone($trip->arrival_timezone ?: $start->timezone);
@endphp
<section class="card tripOverview stack">
<div class="row spread flow"><span class="chip green">{{ $trip->phaseLabel() }}</span><small>{{ \Carbon\Carbon::parse($trip->departure)->locale('ru')->translatedFormat('j F') }}@if($start) · {{ $start->format('H:i') }}@endif</small></div>
<h1>{{ $trip->title() }}</h1>
<div class="tripPoints">
<div><strong>{{ $start?->format('H:i')??'—' }} — {{ $trip->points->first()?->name??'Отправление' }}</strong><small>Отправление · {{ $start?->timezoneName }}</small></div>
@foreach($trip->points->slice(1,-1) as $point)<div class="tripIntermediate"><strong>{{ $point->name }}</strong><small>Остановка</small></div>@endforeach
<div><strong>{{ $finish?->format('H:i')??'—' }} — {{ $trip->points->last()?->name??'Прибытие' }}</strong><small>Ориентировочное прибытие · {{ $finish?->timezoneName }} @if($finish&&$finish->toDateString()!==$start->toDateString()) · {{ $finish->format('d.m') }} @endif</small></div>
</div>
<small>{{ round($trip->meters/1000,1) }} км · {{ intdiv($trip->minutes,60) }} ч {{ $trip->minutes%60 }} мин · {{ $trip->vehicle }}</small>
</section>

