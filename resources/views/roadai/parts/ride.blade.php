@php
$me=$trip->members->firstWhere('user_id',auth()->id());
$pickup=intdiv((int)$trip->matched_leg,100);
$dropoff=$trip->matched_leg ? $trip->matched_leg%100 : $trip->points->count()-1;
$start=$trip->leave_time ? $trip->departureTime() : null;
$finish=$start?->copy()->addMinutes((int)$trip->minutes)?->setTimezone($trip->arrival_timezone ?: $start->timezone);
$from=$trip->points->first()?->name;
$to=$trip->points->last()?->name;
$price=$trip->by_distance?$trip->legFare($pickup,$dropoff):$trip->seatQuote($me?->status==='accepted'?0:1);
@endphp
<article class="ride card stack">
<div class="rideMain" aria-label="{{ $trip->title() }}"><div class="rideTimeline">

<div><strong>{{ $start?->format('H:i')??'—' }}</strong> <b>{{ $from }}</b></div>
<small>{{ intdiv($trip->minutes,60) }}ч {{ $trip->minutes%60 }}м</small>
<div><strong>{{ $finish?->format('H:i')??'—' }}</strong> <b>{{ $to }}</b>@if($finish&&$finish->toDateString()!==$start->toDateString()) <small>{{ $finish->format('d.m') }}</small>@endif</div>
</div><div class="rideCost"><strong class="price">{{ number_format($price/100,$price%100===0?0:2,',',' ') }} ₽</strong><small>{{ $trip->freeSeats($pickup,$dropoff) }} своб. мест</small><small class="rideDate">{{ \Carbon\Carbon::parse($trip->departure)->format('d.m.Y') }}@if(!$trip->tollKnown()) · платные участки не учтены@endif</small></div></div>
@if($pickup || $dropoff!==$trip->points->count()-1)<p>Ваш участок · {{ $trip->points[$pickup]->name }} → {{ $trip->points[$dropoff]->name }}. Время указано для полного пути.</p>@endif
<small>{{ $trip->seat_price!==null?($trip->by_distance?'Цена участка':'Фиксированная цена'):'Оценка при добавлении одного места' }} · {{ $trip->departure_timezone ?: config('app.timezone') }} → {{ $trip->arrival_timezone ?: $trip->departure_timezone ?: config('app.timezone') }}</small>
@if($start && $start->isFuture() && $start->lte(now()->addMinutes(15)))<strong class="chip">Выезд в ближайшие 15 минут</strong>@endif
@if($trip->crosses)@include('roadai.parts.border')@endif
@include('roadai.parts.rules',['compactRide'=>true])
<div class="rideDriver">
@include('roadai.parts.ride-person',['traveller'=>$trip->owner])
<div class="rideActions"><a class="btn" @if((!$me || $me->withdrawn_at) && $trip->user_id!=auth()->id()) title="Подать заявку" @endif href="{{ route('ra.show',[$trip,'pickup'=>$pickup,'dropoff'=>$dropoff]) }}">Подробнее</a></div></div>
@if($trip->user_id==auth()->id())<a href="{{ route('ra.show',[$trip,'pickup'=>$pickup,'dropoff'=>$dropoff]) }}">Моя публикация →</a>
@elseif($me)
@include('roadai.parts.status')
@if(in_array($me->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@if(in_array($me->status,['pending','accepted'])&&!$trip->cancelled_at&&!$trip->completed_at&&$trip->isUpcoming())<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">{{ $me->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>@endif
@endif
</article>

