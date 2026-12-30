@php
    $incoming = $side==='in';
    $list = $incoming ? $mine : $outgoing;
    $peers = $incoming
        ? $mine->getCollection()->flatMap(fn ($trip) => $trip->members->whereNotIn('user_id',$excluded)->pluck('user'))
        : $outgoing->getCollection()->map(fn ($entry) => $entry->trip->owner);
    $trust->load($peers);
    $photos = $peers->mapWithKeys(fn ($peer) => [$peer->id => $trust->card($peer)['check']?->photo]);
@endphp
<div class="msBoard">
    <h1>{{ $incoming?'Заявки пассажиров':'Мои заявки' }}</h1>
    <div class="rqFilters">
        <nav aria-label="Направление заявок">
            @foreach(['in'=>['Входящие','Я водитель'], 'out'=>['Исходящие','Я пассажир']] as $key=>[$label,$role])
                <a href="{{ route('ra.people',['side'=>$key]) }}" @if($side===$key) aria-current="page" @endif aria-label="{{ $label }} ({{ mb_strtolower($role) }})">{{ $label }}<small>{{ $role }}</small></a>
            @endforeach
        </nav>
        <a class="msToggle" href="{{ route('ra.people',$waiting?['side'=>$side]:['side'=>$side,'waiting'=>1]) }}" @if($waiting) aria-current="true" @endif>
            <x-chat-icon :name="$waiting?'check':'clock'"/>Ждут ответа
        </a>
    </div>
    @forelse($list as $item)
        @php
            $trip = $incoming ? $item : $item->trip;
            $members = $incoming ? $trip->members->whereIn('status',$waiting?['pending']:['pending','accepted'])->sortBy(fn ($m) => $m->status!=='pending') : [$item];
            $viewTrip = $incoming || $item->status==='accepted' || $trip->status==='open';
            $free = $trip->availableSeats();
        @endphp
        <section class="msGroup">
            <a class="msRide" @if($viewTrip) href="{{ route('ra.show',$trip) }}" @endif>
                <span class="rqDate" aria-hidden="true"><b>{{ substr($trip->departure,8,2) }}</b>{{ \Carbon\Carbon::parse($trip->departure)->locale('ru')->isoFormat('MMM') }}</span>
                <span>
                    <strong>{{ $trip->title() }}</strong>
                    <small>@include('roadai.parts.chat-date') · {{ $trip->vehicle }}
                        @if($incoming) · {{ $trip->status==='open' ? 'Свободно мест: '.$free : $trip->phaseLabel() }}@endif
                    </small>
                </span>
                @if($viewTrip)<x-chat-icon name="next"/>@endif
            </a>
            @if($trip->status==='private' && $incoming)
                <details class="msPublish"><summary>Опубликовать поездку</summary>@include('roadai.parts.publish')</details>
            @else
                @forelse($members as $member)
                    @php
                        $peer = $incoming ? $member->user : $trip->owner;
                        $blocked = in_array($peer->id, $excluded);
                        $pendingNow = $member->status==='pending' && $trip->status==='open' && $trip->upcomingDeparture() && !$trip->cancelled_at && !$trip->completed_at;
                        $fits = $member->seats <= $trip->availableSeats($member->id);
                        $accepted = $member->status==='accepted';
                        $status = match(true) {
                            (bool)$trip->cancelled_at => 'Поездка отменена',
                            (bool)$member->withdrawn_at => 'Заявка отозвана',
                            $accepted && ($trip->started_at || $trip->completed_at) => $trip->phaseLabel(),
                            $accepted => $incoming?'Принято':'Вы в поездке',
                            $pendingNow => $incoming?'Ждёт ответа':'На рассмотрении',
                            $member->status==='declined' => 'Заявка отклонена',
                            default => 'Набор завершён',
                        };
                    @endphp
                    <article class="msRequest">
                        @if($blocked)
                            <p>Контакт заблокирован</p>
                        @else
                            @php($card=$trust->card($peer))
                            <div class="msWho">
                                <a class="msPerson" href="{{ route('ra.person',$peer) }}">
                                    @include('roadai.parts.chat-avatar')
                                    <span>
                                        <strong>{{ $peer->name }}</strong>
                                        <small>
                                            @if($card['rating'])<x-chat-icon name="star"/>{{ number_format($card['rating']->score,1,',','') }} · @endif
                                            {{ $incoming?'Пассажир':'Водитель' }} · Мест: {{ $member->seats }}
                                        </small>
                                    </span>
                                </a>
                                <span @class(['msBadge','wait'=>$pendingNow,'accepted'=>$accepted && !$trip->cancelled_at])>{{ $status }}</span>
                            </div>
                            @if($member->passenger_note)<p class="msComment">{{ $member->passenger_note }}</p>@endif
                            <div class="msActions">
                                <a class="msBtn secondary" href="{{ route('ra.chat',['thread'=>$member->id,'side'=>$side]) }}"><x-chat-icon name="chat"/>В чат</a>
                                @if($incoming && $pendingNow)
                                    <form method="post" action="{{ route('ra.decide',$trip) }}">@csrf
                                        <input type="hidden" name="member" value="{{ $member->id }}">
                                        <input type="hidden" name="return_to" value="requests">
                                        <input type="hidden" name="waiting" value="{{ (int)$waiting }}">
                                        <button class="msBtn danger" name="status" value="declined" data-question="Отклонить заявку?" data-detail="{{ $peer->name }} · {{ $trip->title() }}">Отклонить</button>
                                        <button class="msBtn primary" name="status" value="accepted" @disabled(!$fits)>{{ $fits?'Принять':'Мест нет' }}</button>
                                    </form>
                                @elseif(!$incoming && in_array($member->status,['pending','accepted']) && in_array($trip->status,['open','closed']) && !$trip->cancelled_at && !$trip->completed_at && !$trip->started_at)
                                    <form method="post" action="{{ route('ra.withdraw',$trip) }}">@csrf
                                        <input type="hidden" name="return_to" value="requests">
                                        <button class="msBtn danger" data-question="{{ $accepted?'Отказаться от поездки?':'Отозвать заявку?' }}" data-detail="Переписка сохранится в архиве.">{{ $accepted?'Отказаться от поездки':'Отозвать заявку' }}</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </article>
                @empty
                    <p class="msQuiet">Пока никто не подал заявку.</p>
                @endforelse
            @endif
        </section>
    @empty
        <div class="msEmpty">
            <img width="200" height="120" src="{{ asset('roadai-assets/meet.svg') }}" alt="">
            @if($waiting)
                <h2>Нет заявок без ответа</h2>
                <a class="msBtn secondary" href="{{ route('ra.people',['side'=>$side]) }}">Все заявки</a>
            @elseif($incoming)
                <h2>Пока нет поездок</h2>
                <p>Опубликуйте маршрут, чтобы пассажиры могли присоединиться.</p>
                <a class="msBtn primary" href="{{ route('ra.plan') }}">Создать поездку</a>
            @else
                <h2>Исходящих заявок нет</h2>
                <p>Выберите водителя и отправьте заявку на поездку.</p>
                <a class="msBtn primary" href="{{ route('ra.drivers') }}">Найти поездку</a>
            @endif
        </div>
    @endforelse
    @if($list->hasPages())@include('roadai.parts.pages',['list'=>$list])@endif
    <dialog class="msConfirm" aria-labelledby="confirmTitle">
        <h2 id="confirmTitle"></h2><p></p>
        <form method="dialog">
            <button type="button" class="msBtn secondary" data-close autofocus>Отмена</button>
            <button class="msBtn danger" value="confirm"></button>
        </form>
    </dialog>
</div>
