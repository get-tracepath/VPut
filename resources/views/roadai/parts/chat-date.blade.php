@php($departure=\Illuminate\Support\Carbon::parse($trip->departure,$trip->departure_zone)->locale('ru'))
{{ $departure->isToday()?'Сегодня':($departure->isTomorrow()?'Завтра':$departure->isoFormat($departure->isCurrentYear()?'D MMMM':'D MMMM YYYY')) }}@if($trip->leave_time), {{ substr($trip->leave_time,0,5) }} UTC{{ $trip->localTime()->format('P') }}@endif
