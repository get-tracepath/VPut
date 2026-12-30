<section class="card stack" id="rides">
<div class="row spread flow"><h2>Мои поездки</h2><a href="{{ route('ra.plan') }}">＋ Создать</a></div>
<div class="row flow"><a class="btn soft" href="{{ route('ra.people') }}">Чаты и заявки</a></div>
<div class="row flow">
@foreach(['driver'=>'Я водитель','passenger'=>'Я пассажир'] as $role=>$label)
<a class="btn {{ $role===$group?'':'soft' }}" href="{{ route('ra.account',['as'=>$role]) }}#rides">{{ $label }}</a>
@endforeach
</div>
<div class="row flow">
@foreach(['active'=>'Активные','done'=>'Завершённые','cancelled'=>'Отменённые','draft'=>'Черновики'] as $s=>$label)
@if($group==='driver'||$s!=='draft')<a class="pill {{ $s===$state?'on':'' }}" href="{{ route('ra.account',['as'=>$group,'state'=>$s]) }}#rides">{{ $label }}</a>@endif
@endforeach
</div>
@forelse($trips as $trip)
<a class="tile" href="{{ route('ra.show',$trip) }}"><small>{{ $trip->departure }} · {{ $trip->leave_time }}@if($trip->leave_time) UTC{{ $trip->localTime()->format('P') }}@endif · {{ $trip->vehicle }}</small><h3>{{ $trip->title() }}</h3><small>{{ $trip->phaseLabel() }}</small><p>{{ round($trip->meters/1000,1) }} км @if($trip->estimate)· {{ number_format($trip->cost()['total']/100,2,',',' ') }} ₽@endif</p></a>
@empty<p class="vacant">В этом разделе пока нет поездок.</p>@endforelse
@include('roadai.parts.pages',['list'=>$trips])
@include('roadai.parts.requests')
</section>
