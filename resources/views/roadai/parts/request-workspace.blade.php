<div class="requestContent">
<nav class="requestNav row flow" aria-label="Направление заявок">
@foreach(['in'=>'Входящие (я водитель)','out'=>'Исходящие (я пассажир)'] as $key=>$label)
<a href="{{ route('ra.people',['side'=>$key]) }}" @if($side===$key) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<div class="requestsBoard requestCards">
@if($side==='in')
@forelse($mine as $trip)
<section class="requestGroup">
<div class="requestGroupHead row spread flow"><div><strong>{{ $trip->title() }}</strong> <b class="chip green">{{ $trip->phaseLabel() }}</b><small>{{ $trip->departure }} · {{ $trip->leave_time }} · {{ $trip->vehicle }}</small></div><a href="{{ route('ra.show',$trip) }}">К поездке →</a></div>
@if($trip->status==='private')
<div class="card"><details><summary>Опубликовать поездку</summary>@include('roadai.parts.publish')</details></div>
@else
@forelse($trip->members->whereIn('status',['pending','accepted']) as $member)
<article class="card requestFlat">
<div class="requestFlatContent">
<span @class(['requestStatus','waiting'=>$member->status==='pending','accepted'=>$member->status==='accepted'])>{{ $member->status==='pending'?'Ожидает ответа':($trip->started_at?$trip->phaseLabel():'Подтверждено') }}</span>
@if(in_array($member->user_id,$excluded))<h3>Контакт заблокирован</h3>@else
<h3><a href="{{ route('ra.person',$member->user) }}">{{ $member->user->name }}</a> · мест {{ $member->seats_count }} · {{ $trip->legLabel($member) }}</h3>
@endif
<small>{{ $trip->title() }} · {{ $trip->departure }} · {{ $trip->leave_time }}</small>
@if($member->passenger_note && !in_array($member->user_id,$excluded))<p>{{ $member->passenger_note }}</p>@endif
</div>
@if(!in_array($member->user_id,$excluded))
<div class="requestFlatActions">
@if($member->status==='pending' && $trip->status==='open' && $trip->isUpcoming())
<form class="row flow requestActions" method="post" action="{{ route('ra.decide',$trip) }}">@csrf
<input type="hidden" name="member" value="{{ $member->id }}">
<button name="status" value="accepted" @disabled($trip->freeSeats($member->pickup,min($member->dropoff,$trip->points->count()-1))<$member->seats_count)>Принять</button><button class="soft" name="status" value="declined">Отклонить</button>
</form>
@endif
<a class="btn soft" href="{{ route('ra.chat',$member->id) }}">Открыть чат</a>
</div>
@endif
</article>
@empty<div class="card"><p>Заявок пока нет.</p></div>@endforelse
@endif
</section>
@empty
<section class="card"><h2>Пока нет поездок</h2><p>Создайте маршрут и опубликуйте поездку, чтобы принимать заявки.</p><a class="btn" href="{{ route('ra.plan') }}">Создать поездку</a></section>
@endforelse
@include('roadai.parts.pages',['list'=>$mine])
@else
@forelse($outgoing as $entry)
@php($me=$entry)
@php($trip=$entry->trip)
<article class="card requestFlat">
<div class="requestFlatContent">@include('roadai.parts.status')
<h3><a href="{{ route('ra.person',$trip->owner) }}">{{ $trip->owner->name }}</a> · мест {{ $entry->seats_count }} · {{ $trip->legLabel($entry) }}</h3>
<small>{{ $trip->title() }} · {{ $trip->departure }} · {{ $trip->leave_time }}</small>
@if($entry->passenger_note)<p>{{ $entry->passenger_note }}</p>@endif</div>
<div class="requestFlatActions">
<a class="btn soft" href="{{ route('ra.chat',$entry->id) }}">Открыть чат</a>
@if($entry->status==='accepted'||$trip->status==='open')<a href="{{ route('ra.show',$trip) }}">К поездке →</a>@endif
@if(in_array($entry->status,['pending','accepted'])&&in_array($trip->status,['open','closed'])&&!$trip->cancelled_at&&!$trip->completed_at&&!$trip->started_at&&$trip->isUpcoming())<form action="{{ route('ra.withdraw',$trip) }}" method="post">@csrf<button class="soft">{{ $entry->status==='accepted'?'Отказаться от поездки':'Отозвать заявку' }}</button></form>@endif
</div></article>
@empty<section class="card"><h2>Исходящих заявок нет</h2><a href="{{ route('ra.drivers') }}">Найти поездку →</a></section>@endforelse
@include('roadai.parts.pages',['list'=>$outgoing])
@endif
</div>
</div>

