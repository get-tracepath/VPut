@extends('roadai.layouts.app')
@section('title','Поездка')
@section('content')
<a href="{{ route('ra.drivers') }}">← Назад к списку поездок</a>
<div class="itinerary"><div class="stack">
@include('roadai.parts.estimate')
@include('roadai.parts.rules')
</div>
<section class="card stack side" id="crew">
<div class="row spread flow"><h2>{{ $trip->owner->name }} · {{ $trip->completed_at ? 'Поездка завершена' : ['open'=>'Опубликовано','private'=>'Личная поездка','closed'=>'Набор закрыт'][$trip->status] }}</h2>
@if($own)<a href="{{ route('ra.plan',['copy'=>$trip->id]) }}">Открыть копию на карте →</a>@endif</div>
@if(!$own && $trip->status==='open' && (!$me || $me->withdrawn_at))
<div class="bookingCost"><small>С человека при вашем участии@if(!$trip->tollKnown()) · без платных дорог@endif</small><h2>{{ number_format($trip->cost(1)['shares'][0]/100,2,',',' ') }} ₽</h2>Свободных мест · {{ $trip->seats-$trip->accepted()->count() }}</div>
@endif
@include('roadai.parts.sos')
@if(!$own)
@include('roadai.parts.person',['traveller'=>$trip->owner])
@endif
@if($trip->cancelled_at)<div class="notice">Поездка отменена</div>@endif
@if($own)
@if(!$trip->cancelled_at)
<form class="row flow" action="{{ route('ra.share',$trip) }}" method="post">@csrf
@if($trip->share)<button type="button" class="soft" data-copy="{{ route('ra.shared',$trip->share) }}">Скопировать ссылку</button><button>Отозвать ссылку</button>
@else<button name="enable" value="1">Открыть смету по ссылке</button>@endif
<small>Любой со ссылкой увидит маршрут, дату, автомобиль и смету.</small></form>
@if($trip->status==='private' && $trip->departure>=today()->toDateString())@include('roadai.parts.publish')@endif
@endif
@foreach($trip->members as $member)
<div class="row spread flow requestRow" id="member-{{ $member->id }}">@include('roadai.parts.person',['traveller'=>$member->user])
<p>{{ $member->passenger_note }}</p>
@if(!in_array($member->user_id,$excluded))
@if(in_array($member->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$member->id) }}">Написать пассажиру</a>@endif
@if($member->status==='pending' && $trip->status==='open' && $trip->departure>=today()->toDateString())
<form class="row" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}"><button name="status" value="accepted">Принять</button><button name="status" value="declined" class="soft">Отклонить</button></form>
@else<span>{{ ['accepted'=>'В поездке','declined'=>'Отклонено','pending'=>'Ожидает'][$member->status] }}</span>@endif
@endif</div>
@endforeach
@elseif($me)
@include('roadai.parts.status')
@if(in_array($me->status,['pending','accepted']))<a class="chatLink" href="{{ route('ra.chat',$me->id) }}">Написать водителю</a>@endif
@if(in_array($me->status,['pending','accepted']) && in_array($trip->status,['open','closed']) && !$trip->cancelled_at && !$trip->completed_at && $trip->departure>=today()->toDateString())
<form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf<button class="soft">{{ $me->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>
@endif
@elseif($trip->status==='open' && $trip->departure>=today()->toDateString() && $trip->accepted()->count()<$trip->seats)
@include('roadai.parts.join')
@else<p>Набор завершён или мест нет.</p>@endif
@if(($own||$profile->role==='admin')&&$trip->status==='open')
<form action="{{ route('ra.close',$trip) }}" method="post">@csrf<button class="soft">Закрыть набор и отклонить ожидающие заявки</button></form>@endif
@if($own && $trip->state()==='active' && $trip->departure<=today()->toDateString())
<form method="post" action="{{ route('ra.complete',$trip) }}">@csrf<button>Подтвердить завершение поездки</button><small>Подтверждайте только после фактического завершения.</small></form>
@endif
@if($own&&$trip->state()==='active')
<form class="confirmCancel" method="post" action="{{ route('ra.cancel',$trip) }}">@csrf<button class="danger">Отменить поездку</button></form>
@endif
@if(!$trip->cancelled_at && ($own || $me?->status==='accepted') && $trip->completed_at)
@foreach($trip->accepted()->map->user->push($trip->owner) as $person)
@if($person->id!=auth()->id() && !$reviewed->contains($person->id))
<form method="post" class="stack" action="{{ route('ra.review',$trip) }}">@csrf
<input type="hidden" name="target_id" value="{{ $person->id }}">
<label>Отзыв · {{ $person->name }}<textarea name="comment" required maxlength="500"></textarea></label>
<div class="row"><select name="rating" required><option value="">Оценка</option>@foreach([5,4,3,2,1] as $i)<option value="{{ $i }}">{{ $i }} ★</option>@endforeach</select><button>Оценить</button></div>
</form>
@endif
@endforeach
@endif
</section>
</div>
@endsection

