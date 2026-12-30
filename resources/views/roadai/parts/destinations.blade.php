<section class="journeys" aria-labelledby="destTitle" aria-roledescription="карусель">
    <div class="journeyHead">
        <div><h2 id="destTitle">Популярные направления</h2><p class="blockPreview">Выберите маршрут, чтобы посмотреть поездки.</p></div>
        <div class="journeyNav" hidden>
            <button type="button" data-play aria-label="Остановить прокрутку"><svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" fill="currentColor"><path d="M3 2h3v12H3zm7 0h3v12h-3z"/></svg></button>
            <button type="button" data-step="-1" aria-label="Предыдущие направления">←</button>
            <button type="button" data-step="1" aria-label="Следующие направления">→</button>
        </div>
    </div>
    <div class="journeyTrack">
        @foreach($destinations as $to=>$from)
            @php($example=$popular[$to]??null)
            <a class="journey" href="{{ route('ra.drivers',compact('from','to')) }}">
                <span class="cityPhoto city{{ $loop->index }}" aria-hidden="true"></span>
                <span class="cityDetails">
                    <span class="cityStart">{{ $from }} →</span>
                    <strong>{{ $to }}</strong>
                    @if($example)
                        <span>от {{ number_format($example->fare/100, $example->fare%100 ? 2 : 0, ',', ' ') }} ₽ · {{ round($example->meters/1000) }} км · Сегодня: {{ $example->today_count }}</span>
                        @if(!$example->tollKnown())<span>Плата за дороги не учтена</span>@endif
                    @else
                        <span>Найти поездки →</span>
                    @endif
                </span>
            </a>
        @endforeach
    </div>
</section>
