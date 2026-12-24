@if(($own || $me?->status==='accepted') && $trip->status!=='private')
<section class="lifecycle stack" id="lifecycle">
<div class="row spread flow"><h3>Статус поездки</h3><span class="chip green">{{ $trip->phaseLabel() }}</span></div>
@php($steps=['started_at'=>'Начало поездки','arrival_requested_at'=>'Прибытие','completed_at'=>'Завершение'])
@if($trip->state()==='active' && $trip->started_at && !$trip->arrival_requested_at)
@if($trip->passenger_notice_at)<p>Пассажир сообщил о прибытии. Ждём отметки водителя.</p>
@elseif(!$own)<form method="post" action="{{ route('ra.notifyDriver',$trip) }}">@csrf<button class="soft">Я приехал · напомнить водителю</button></form>@endif
@endif
<ol class="lifecycleSteps">
@foreach($steps as $field=>$label)
<li @class(['reached'=>(bool)$trip->$field])><span>{{ $label }}</span><small>{{ $trip->$field?->format('d.m H:i') ?? '—' }}</small></li>
@endforeach
</ol>
@if($trip->state()==='active')
@if($own && !$trip->started_at)
@if(!$trip->departureTime()->isAfter($trip->departureTime()->nowWithSameTz()->endOfDay()))
<form method="post" action="{{ route('ra.start',$trip) }}">@csrf<button class="lifecycleAction">Начать поездку</button><small>Набор закроется, ожидающие заявки будут отклонены.</small></form>
@else<p>Начать поездку можно в день выезда.</p>@endif
@elseif($own && !$trip->arrival_requested_at)
<form method="post" action="{{ route('ra.complete',$trip) }}">@csrf<button class="lifecycleAction">Мы приехали</button><small>Пассажиры получат запрос на подтверждение прибытия.</small></form>
@elseif($trip->arrival_requested_at)
@php($confirmed=$trip->accepted()->whereNotNull('arrival_confirmed_at')->count())
<p>{{ $confirmed }} из {{ $trip->accepted()->count() }} заявок подтверждено после прибытия.</p>
<small>Срок ответа: {{ $trip->confirmation_deadline_at?->format('d.m.Y H:i') }}. Без ответа поездка завершится только после истечения срока и при отсутствии открытых споров или SOS.</small>
@if($trip->phase()==='disputed')<div class="notice" role="status">Есть обращение к модератору. Автоматическое завершение приостановлено.</div>@endif
@if(!$own && $me->arrivalPending())
<form method="post" action="{{ route('ra.arrival',$trip) }}">@csrf<button class="lifecycleAction" name="decision" value="confirmed">Да, поездка состоялась</button></form>
<details class="arrivalProblem"><summary>Возникла проблема</summary>
<form method="post" class="stack" action="{{ route('ra.arrival',$trip) }}">@csrf
<label>Опишите проблему<textarea name="reason" maxlength="500" required placeholder="Что произошло?"></textarea></label>
<small>Описание увидит только модератор и вы, не другие участники.</small>
<button class="soft" name="decision" value="disputed">Передать модератору</button>
</form></details>
@elseif(!$own && $me->arrival_confirmed_at)<p>Вы подтвердили прибытие. Отзыв станет доступен после завершения поездки.</p>
@elseif(!$own && $me->arrival_resolved_at)<p>Модератор рассмотрел обращение.</p>
@elseif(!$own && $me->arrival_disputed_at)<p>Ваше обращение передано модератору.</p><p>{{ $me->arrival_dispute_reason }}</p>@endif
@elseif(!$own)<p>{{ $trip->started_at?'Поездка началась. Дождитесь отметки водителя о прибытии.':'Ожидайте начала поездки.' }}</p>
@endif
@elseif($trip->completed_at && !$trip->cancelled_at)
<p>{{ match($trip->completion_method){'timeout'=>'Завершена по истечении срока ожидания. Отзывы доступны только подтвердившим участие.','moderated'=>'Завершена после решения модератора.','solo'=>'Личная поездка завершена.','confirmed'=>'Прибытие подтверждено участниками.',default=>'Поездка завершена.'} }}</p>
@endif
</section>
@endif

