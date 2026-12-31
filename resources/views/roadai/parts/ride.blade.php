@php
$me=$trip->members->firstWhere('user_id',auth()->id());
$start=$trip->localTime();
$finish=$trip->localTime('arrival_utc');
$from=$trip->points->first()?->name;
$to=$trip->points->last()?->name;
$requested=(int)($filters['seats']??1);
$fare=$trip->bookingPrice($requested,$me);
$availableSeats=$trip->availableSeats();
$departureDate=\Carbon\Carbon::parse($trip->departure,$trip->departure_zone)->locale('ru');
@endphp
<article class="ride card stack ticket">
<div class="ticketHead">
    <span>{{ $departureDate->isToday()?'Сегодня':($departureDate->isTomorrow()?'Завтра':$departureDate->isoFormat('dd')) }}, {{ $departureDate->isoFormat('D MMMM') }}</span>
    <span>{{ $availableSeats }} {{ $availableSeats===1?'место':($availableSeats>=2 && $availableSeats<=4?'места':'мест') }}</span>
</div>
<div class="ticketMain">
    <div class="ticketRoute">
        <div><time>{{ $start?->format('H:i')??'—' }}</time><i></i><b>{{ $from }}</b></div>
        <small>{{ intdiv($trip->minutes,60) }} ч {{ $trip->minutes%60 }} мин @if($start) · UTC{{ $start->format('P') }}@endif</small>
        <div><time>{{ $finish?->format('H:i')??'—' }}</time><i></i><b>{{ $to }}@if($finish&&$finish->toDateString()!==$start->toDateString()) <small>{{ $finish->format('d.m') }}</small>@endif</b></div>
    </div>
    <div class="ticketPrice">
        <strong>{{ $fare['seat'] }}</strong>
        <small>{{ $fare['rounded'] ? 'максимум за место' : 'за место' }}</small>
        @if($fare['group'])<b class="groupFare">{{ $fare['group'] }}</b>@endif
    </div>
</div>
@if(!$trip->tollKnown())<small class="ticketNote">Плата за дороги не учтена</small>@endif
@if($trip->crosses)@include('roadai.parts.border')@endif
@include('roadai.parts.rules',['compactRide'=>true])
<div class="rideDriver">
@include('roadai.parts.ride-person',['traveller'=>$trip->owner])
<div class="rideActions"><a class="btn" @if((!$me || $me->withdrawn_at) && $trip->user_id!=auth()->id()) title="Подать заявку" @endif href="{{ route('ra.show',$requested>1?[$trip,'seats'=>$requested]:$trip) }}">Подробнее</a></div></div>
@if($trip->user_id==auth()->id())<a href="{{ route('ra.show',$trip) }}">Моя публикация →</a>
@elseif($me)
@include('roadai.parts.status')
@if(in_array($me->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@if(in_array($me->status,['pending','accepted'])&&!$trip->cancelled_at&&!$trip->completed_at&&!$trip->started_at)<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">{{ $me->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>@endif
@endif
</article>
