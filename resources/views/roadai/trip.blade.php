@extends('roadai.layouts.app')
@section('title','Поездка')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/trip-lifecycle.css') }}">
@endpush
@section('content')
<a href="{{ route('ra.drivers', session('lastRideSearch', [])) }}">← Назад к списку поездок</a>
<div class="itinerary tripDetail"><div class="stack tripInfo">
@include('roadai.parts.trip-overview')
<section class="card tripDriverCard">
<div class="row spread flow"><h2>Водитель и авто</h2><strong>{{ $trip->vehicle }} · {{ $trip->fuel }} · мест с водителем: {{ $trip->capacity }}</strong></div>
@if($own)<a href="{{ route('ra.account') }}">Вы · {{ $trip->owner->name }}</a>
@else
@include('roadai.parts.person',['traveller'=>$trip->owner])
@if($me && in_array($me->status,['pending','accepted']))<a class="btn soft" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@endif
@if($trip->conditions || $trip->driver_note)
<h2>Условия поездки</h2>
@include('roadai.parts.rules')
@endif
</section>
@include('roadai.parts.estimate',['tripOverview'=>true])
</div>
<section class="card stack side tripBooking" id="crew">
<div class="row spread flow"><h2>{{ $own?'Управление поездкой':$trip->phaseLabel() }}</h2>
@if($own)<a href="{{ route('ra.plan',['copy'=>$trip->id]) }}">Открыть копию на карте →</a>@endif</div>
@if(!$own && !$trip->cancelled_at)
@php($fare=$trip->bookingPrice($requested,$me))
<div class="tripPrice"><div aria-live="polite" aria-atomic="true">
<small>Цена за место<span id="seatRounding">{{ $fare['rounded'] ? ' · максимум' : '' }}</span>@if(!$trip->tollKnown()) · плата за дороги не учтена@endif</small>
<strong id="seatPrice">{{ $fare['seat'] }}</strong>
<b id="groupPrice" class="groupFare">{{ $fare['group'] }}</b>
</div>
@if($trip->status==='open')<span class="chip green">{{ $trip->availableSeats() }} своб. мест</span>@endif</div>
@endif
@include('roadai.parts.lifecycle')
@include('roadai.parts.sos')
@if($trip->cancelled_at)<div class="notice">Поездка отменена</div>@endif
@if($own)
@if(!$trip->cancelled_at)
<form class="row flow" action="{{ route('ra.share',$trip) }}" method="post">@csrf
@if($trip->share)<button type="button" class="soft" data-copy="{{ route('ra.shared',$trip->share) }}">Скопировать ссылку</button><button>Отозвать ссылку</button>
@else<button name="enable" value="1">Открыть смету по ссылке</button>@endif
<small>Любой со ссылкой увидит маршрут, дату, автомобиль и смету.</small></form>
@if($trip->status==='private' && $trip->upcomingDeparture())@include('roadai.parts.publish')@endif
@endif
@foreach($trip->members as $member)
<div class="row spread flow requestRow" id="member-{{ $member->id }}">@include('roadai.parts.person',['traveller'=>$member->user])
<p>Мест в заявке: {{ $member->seats }}@if($member->passenger_note) · {{ $member->passenger_note }}@endif</p>
@if(!in_array($member->user_id,$excluded))
@if(in_array($member->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$member->id) }}">Написать пассажиру</a>@endif
@if($member->status==='pending' && $trip->status==='open' && $trip->upcomingDeparture())
<form class="row" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}"><button name="status" value="accepted" @disabled($trip->availableSeats($member->id)<$member->seats)>Принять</button><button name="status" value="declined" class="soft">Отклонить</button></form>
@else<span>{{ ['accepted'=>'В поездке','declined'=>'Отклонено','pending'=>'Ожидает'][$member->status] }}</span>@endif
@endif</div>
@endforeach
@elseif($me && !$me->withdrawn_at)
@include('roadai.parts.status')
<small>Мест в заявке: {{ $me->seats }}</small>
@if(in_array($me->status,['pending','accepted']) && in_array($trip->status,['open','closed']) && !$trip->cancelled_at && !$trip->completed_at && !$trip->started_at)
<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">{{ $me->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>
@endif
@elseif($trip->status==='open' && $trip->upcomingDeparture() && $trip->availableSeats()>0)
@include('roadai.parts.join')
@else<p>Набор завершён или мест нет.</p>@endif
@if(!$own && $trip->status==='open')<button class="soft" type="button" data-copy="{{ route('ra.show',$trip) }}">Поделиться маршрутом</button>@endif
@if($trip->status==='open' && auth()->user()->can('close', $trip))
<form data-confirm="Закрыть набор? Все ожидающие заявки будут отклонены. Подтверждённые места сохранятся." action="{{ route('ra.close',$trip) }}" method="post">@csrf<small>Все ожидающие заявки будут отклонены.</small><button class="soft" aria-label="Закрыть набор и отклонить ожидающие заявки">Закрыть набор</button></form>@endif
@if($own && in_array($trip->state(),['draft','active']) && !$trip->arrival_requested_at)
<details class="cancelTrip"><summary>Отмена поездки</summary>
<small>{{ $trip->state() === 'draft' ? 'Черновик нельзя будет опубликовать.' : 'Поездка будет отменена для всех участников.' }}</small>
<form class="confirmCancel" method="post" action="{{ route('ra.cancel',$trip) }}">@csrf<button class="danger">Отменить поездку</button></form></details>
@endif
@include('roadai.parts.trip-reviews')
</section>
</div>
@endsection

