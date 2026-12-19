@php($me=$trip->members->firstWhere('user_id',auth()->id()))
<article class="ride card stack">
@php
$start=$trip->leave_time ? \Carbon\Carbon::parse($trip->departure.' '.$trip->leave_time) : null;
$finish=$start?->copy()->addMinutes($trip->minutes);
$from=$trip->points->first()?->name;
$to=$trip->points->last()?->name;
@endphp
<div class="rideMain" aria-label="{{ $trip->title() }}"><div class="rideTimeline">
<small>{{ \Carbon\Carbon::parse($trip->departure)->format('d.m.Y') }}</small>
<div><strong>{{ $start?->format('H:i')??'—' }}</strong> <b>{{ $from }}</b></div>
<small>{{ intdiv($trip->minutes,60) }} ч {{ $trip->minutes%60 }} мин · {{ round($trip->meters/1000) }} км</small>
<div><strong>{{ $finish?->format('H:i')??'—' }}</strong> <b>{{ $to }}</b>@if($finish&&$finish->toDateString()!==$start->toDateString()) <small>{{ $finish->format('d.m') }}</small>@endif</div>
</div><div class="rideCost"><strong class="price">≈ {{ number_format($trip->cost($me?->status==='accepted'?0:1)['shares'][0]/100,2,',',' ') }} ₽</strong><small>{{ $trip->seats-$trip->accepted()->count() }} своб. мест</small><small>За место@if(!$trip->tollKnown()) · без платных дорог@endif</small></div></div>
@include('roadai.parts.border')
@include('roadai.parts.rules')
<div class="rideDriver">
@include('roadai.parts.person',['traveller'=>$trip->owner,'compactRide'=>true])
<div class="rideActions"><small>{{ $trip->vehicle }}</small>
<a class="btn" href="{{ route('ra.show',$trip) }}">Подробнее</a></div></div>
@if($trip->user_id==auth()->id())<a href="{{ route('ra.show',$trip) }}">Моя публикация →</a>
@elseif($me)
@include('roadai.parts.status')
@if(in_array($me->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@if($me->status==='pending')<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">Отозвать заявку и удалить чат</button></form>@endif
@else
<details class="book"><summary>Подать заявку</summary>
@include('roadai.parts.join')
</details>
@endif
</article>
