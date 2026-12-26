@php
$card=$trust->card($traveller);
$who=$card['check'];
$stars=$card['rating'];
$initials=collect(preg_split('/\s+/u',trim($traveller->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->implode('');
@endphp
<div class="rideIdentity row">
<a class="rideAvatar" href="{{ route('ra.person',$traveller) }}" aria-label="{{ $who?->photo ? '' : $initials.' · ' }}Профиль {{ $traveller->name }}">
@if($who?->photo)<img class="face" alt="" src="{{ route('ra.avatar',$traveller) }}" loading="lazy">@else<span class="avatar">{{ $initials }}</span>@endif
</a>
<div class="ridePersonText"><div class="row ridePersonName"><a href="{{ route('ra.person',$traveller) }}">{{ $traveller->name }}</a>
@if($stars)<a class="rideRating" href="{{ route('ra.person',$traveller) }}#feedback">★ {{ rtrim(rtrim(number_format($stars->score,1,'.',''),'0'),'.') }}</a>@endif</div>
<small>{{ $trip->vehicle }}</small></div>
</div>
