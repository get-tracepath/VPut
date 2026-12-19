@php($me=$trip->members->firstWhere('user_id',auth()->id()))
<article class="ride card stack">
<div class="row spread flow"><b class="chip">{{ \Carbon\Carbon::parse($trip->departure)->format('d.m.Y') }} · {{ $trip->leave_time?:'Время уточнить' }}</b><small>{{ $trip->seats-$trip->accepted()->count() }} своб. мест</small></div>
<h2><a href="{{ route('ra.show',$trip) }}">{{ $trip->title() }}</a></h2>
<div class="row spread flow"><span>{{ $trip->vehicle }}</span><strong class="price">≈ {{ number_format($trip->cost($me?->status==='accepted'?0:1)['shares'][0]/100,2,',',' ') }} ₽</strong></div>
<small>С человека при вашем участии · {{ round($trip->meters/1000) }} км</small>
@include('roadai.parts.border')
@include('roadai.parts.person',['traveller'=>$trip->owner])
@include('roadai.parts.rules')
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
