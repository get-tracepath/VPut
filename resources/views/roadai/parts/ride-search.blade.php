@php
    $cities = config('roadai.cities') + json_decode(file_get_contents(resource_path('roadai/cities.json')), true);
    $fromCity = $filters['from'] ?? 'Откуда угодно';
    $toCity = $filters['to'] ?? 'Любой город';
@endphp
<div class="rideDock">
    <form method="get" action="{{ route('ra.drivers') }}" id="rideFilters" role="search" aria-label="Маршрут, дата и места" tabindex="-1">
        <input type="hidden" name="sort" value="{{ $sort }}">
        <div class="rideCities">
            @foreach(['from'=>'Откуда','to'=>'Куда'] as $name=>$title)
                @if($name==='to')
                    <button class="rideSwap" type="button" aria-label="Поменять города местами" title="Поменять города местами" hidden>
                        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h16l-4-4M20 16H4l4 4"/></svg>
                    </button>
                @endif
                <div class="rideCity">
                    <label class="rideField">
                        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true">
                            @if($name==='from')
                                <circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="2" fill="currentColor"/>
                            @else
                                <path d="M20 10c0 5.2-8 12-8 12S4 15.2 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.7"/>
                            @endif
                        </svg>
                        <span>{{ $title }}</span>
                        <input type="text" name="{{ $name }}" value="{{ old($name,$filters[$name]??'') }}" list="rideTowns"
                               placeholder="Любой город" maxlength="100" autocomplete="off" spellcheck="false">
                    </label>
                    <ul id="suggest-{{ $name }}" class="rideSuggestions" role="listbox" aria-label="{{ $title }}" hidden></ul>
                </div>
            @endforeach
        </div>
        <div class="rideDateField">
            <label class="rideField">
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="4"/><path d="M7 3v4m10-4v4M3 10h18M8 15h2"/></svg>
                <span>Дата выезда</span>
                <input type="date" name="date" min="{{ today('Etc/GMT+12')->toDateString() }}" value="{{ old('date',$filters['date']??'') }}">
                <b aria-hidden="true" hidden></b>
            </label>
            <button type="button" class="rideClearDate" aria-label="Убрать дату" title="Любая дата" hidden>
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </div>
        <div class="rideSeats">
            <button type="button" data-step="-1" aria-label="Уменьшить число мест" hidden>
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>
            </button>
            <label><span>Мест</span><input name="seats" type="number" min="1" max="12" inputmode="numeric" placeholder="1" value="{{ old('seats',$filters['seats']??1) }}" aria-label="Свободных мест от"></label>
            <button type="button" data-step="1" aria-label="Увеличить число мест" hidden>
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14M12 5v14"/></svg>
            </button>
        </div>
        <button type="submit" class="rideGo" aria-label="Найти поездку">
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/></svg>
            <span>Найти<span> поездку</span></span>
        </button>
        <datalist id="rideTowns">@foreach($cities as $name=>$coords)<option value="{{ $name }}"></option>@endforeach</datalist>
    </form>
    <button class="rideCompact" aria-label="Изменить параметры поездки" aria-controls="rideFilters" type="button" hidden>
        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/></svg>
        <span><strong>{{ $fromCity }} → {{ $toCity }}</strong><small></small></span>
        <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6 3 3m-14 11 4-1L20 7a2.1 2.1 0 0 0-3-3L5 16Z"/></svg>
    </button>
</div>
