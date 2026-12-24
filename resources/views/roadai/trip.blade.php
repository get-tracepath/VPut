@extends('roadai.layouts.app')
@section('title','Поездка')
@push('head')
<link rel="stylesheet" href="{{ asset('roadai-assets/css/trip-lifecycle.css') }}">
@endpush
@section('content')
<a href="{{ route('ra.drivers') }}">← Назад к списку поездок</a>
<form method="post" action="{{ route('ra.saved.add') }}">@csrf<input type="hidden" name="kind" value="trip"><button class="soft" name="target" value="{{ $trip->id }}">☆ В избранное</button></form>
<div class="itinerary tripDetail"><div class="stack">
@include('roadai.parts.trip-overview')
@if(!$own)
<section class="card tripDriverCard">
@include('roadai.parts.person',['traveller'=>$trip->owner])
@if($me && in_array($me->status,['pending','accepted']))<a class="btn soft" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
</section>
@endif
@include('roadai.parts.estimate',['tripOverview'=>true])
@include('roadai.parts.rules')
</div>
<section class="card stack side tripBooking" id="crew">
<div class="row spread flow"><h2>{{ $own?'Управление поездкой':$trip->phaseLabel() }}</h2>
@if($own)<a href="{{ route('ra.plan',['copy'=>$trip->id]) }}">Открыть копию на карте →</a>@endif</div>
@if(!$own && !$trip->cancelled_at)
<div class="tripPrice"><div><small>Доля на человека @if(!$trip->tollKnown()) · платные участки не учтены@endif</small><strong data-seat-quote>{{ number_format($trip->seatQuote($me?->status==='accepted'?0:($me?->status==='pending'?$me->seats_count:1))/100,2,',',' ') }} ₽</strong></div>
@if($trip->status==='open')<span class="chip green">{{ $trip->freeSeats() }} своб. мест</span>@endif</div>
@endif
@if(($own || $me?->status==='accepted') && $trip->status!=='private')
<a class="btn soft" href="{{ route('ra.group',$trip) }}">Общий план и расходы →</a>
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
@if($trip->status==='private' && $trip->isUpcoming())@include('roadai.parts.publish')@endif
@endif
@foreach($trip->members as $member)
<div class="row spread flow requestRow" id="member-{{ $member->id }}">@include('roadai.parts.person',['traveller'=>$member->user])
<p>{{ $trip->legLabel($member) }} · мест {{ $member->seats_count }} · {{ $member->passenger_note }}</p>
@if(!in_array($member->user_id,$excluded))
@if(in_array($member->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$member->id) }}">Написать пассажиру</a>@endif
@if($member->status==='pending' && $trip->status==='open' && $trip->isUpcoming())
<form class="row" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}"><button name="status" value="accepted">Принять</button><button name="status" value="declined" class="soft">Отклонить</button></form>
@else<span>{{ ['accepted'=>'В поездке','declined'=>'Отклонено','pending'=>'Ожидает'][$member->status] }}</span>@endif
@endif</div>
@endforeach
@elseif($me && !$me->withdrawn_at)
@include('roadai.parts.status')
<p>{{ $trip->legLabel($me) }} · мест {{ $me->seats_count }} @if(in_array($me->status,['pending','accepted'])) · Доля группы ≈ {{ number_format($trip->groupShare($me)/100,2,',',' ') }} ₽ @endif</p>
@if(in_array($me->status,['pending','accepted']) && in_array($trip->status,['open','closed']) && !$trip->cancelled_at && !$trip->completed_at && !$trip->started_at && $trip->isUpcoming())
<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">{{ $me->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>
@endif
@elseif($trip->status==='open' && $trip->isUpcoming() && ($trip->freeSeats()>0 || $trip->points->count()>2))
@include('roadai.parts.join')
@else<p>Набор завершён или мест нет.</p>@endif
@if(!$own && $trip->status==='open')<button class="soft" type="button" data-copy="{{ route('ra.show',$trip) }}">Поделиться маршрутом</button>@endif
@if(($own||$profile->role==='admin')&&$trip->status==='open')
<form action="{{ route('ra.close',$trip) }}" method="post">@csrf<button class="soft">Закрыть набор и отклонить ожидающие заявки</button></form>@endif
@if($own && $trip->state()==='active' && !$trip->arrival_requested_at)
<form class="confirmCancel" method="post" action="{{ route('ra.cancel',$trip) }}">@csrf<button class="danger">Отменить поездку</button></form>
@endif
@include('roadai.parts.trip-reviews')
</section>
</div>
@endsection


