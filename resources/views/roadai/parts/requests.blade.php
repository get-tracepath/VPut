<section class="card stack" id="requests">
<h2>Заявки · {{ $requests->total() }}</h2>
<div class="row flow">
@foreach(['all'=>'Все','in'=>'Входящие','out'=>'Исходящие'] as $side=>$label)
<a class="pill {{ request('side','all')===$side?'on':'' }}" href="{{ route('ra.account',['side'=>$side]) }}#requests">{{ $label }}</a>
@endforeach
</div>
@forelse($requests as $entry)
@php
$trip=$entry->trip;
$me=$entry;
$out=$entry->user_id==auth()->id();
$peer=$out?$trip->owner:$entry->user;
@endphp
<article class="tile stack">
<div class="row flow spread"><small>{{ $out?'Исходящая':'Входящая' }} · {{ $trip->departure }} {{ $trip->leave_time }}@if($trip->leave_time) UTC{{ $trip->localTime()->format('P') }}@endif</small>@include('roadai.parts.status')</div>
<h3>{{ $trip->title() }}</h3>
<small>Мест в заявке: {{ $entry->seats }}</small>
@include('roadai.parts.person',['traveller'=>$peer])
@if($entry->passenger_note)<p>Пассажир · {{ $entry->passenger_note }}</p>@endif
@if($trip->driver_note)<p>Водитель · {{ $trip->driver_note }}</p>@endif
@if(!in_array($peer->id,$excluded)&&(!$out||$entry->status==='accepted'||($trip->status==='open'&&$trip->departure>=today($trip->departure_zone)->toDateString())))
<a href="{{ route('ra.show',$trip) }}#crew">{{ $out?'К поездке':'Рассмотреть заявку' }} →</a>@endif
</article>
@empty<p class="vacant">Заявок пока нет.</p>@endforelse
@include('roadai.parts.pages',['list'=>$requests])
</section>
