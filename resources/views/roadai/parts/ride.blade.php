@php($me=$trip->members->firstWhere('user_id',auth()->id()))
<article class="ride card stack">
<div class="flightTop"><time datetime="{{ $trip->departure }}">{{ \Carbon\Carbon::parse($trip->departure)->format('d.m.Y') }} · {{ $trip->leave_time?:'Время уточнить' }}</time><span class="chip">Мест · {{ $trip->seats-$trip->accepted()->count() }}</span></div>
<h2><a href="{{ route('ra.show',$trip) }}">{{ $trip->title() }}</a></h2>
<div class="vehicleLine">{{ $trip->vehicle }} · {{ round($trip->meters/1000) }} км</div>
@include('roadai.parts.border')
@include('roadai.parts.person',['traveller'=>$trip->owner])
@include('roadai.parts.rules')
<div class="rideCost"><small>С человека при вашем участии@if(!$trip->tollKnown()) · без платных дорог@endif</small><strong class="price">≈ {{ number_format($trip->cost($me?->status==='accepted'?0:1)['shares'][0]/100,2,',',' ') }} ₽</strong></div>
@if($trip->user_id==auth()->id())<a href="{{ route('ra.show',$trip) }}">Моя публикация →</a>
@elseif($me)
@include('roadai.parts.status')
@if(in_array($me->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@if($me->status==='pending')<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">Отозвать заявку и удалить чат</button></form>@endif
@else
<a class="tripLink" href="{{ route('ra.show',$trip) }}">Подробнее о поездке →</a><details class="book"><summary>Подать заявку</summary>
@include('roadai.parts.join')
</details>
@endif
</article>
