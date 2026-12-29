@php
$card=$trust->card($traveller);
$who=$card['check'];
$stars=$card['rating'];
$initials=collect(preg_split('/\s+/u',trim($traveller->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->implode('');
@endphp
<div class="rideIdentity row">
<a class="rideAvatar" href="{{ route('ra.person',$traveller) }}" aria-label="{{ $who?->photo ? '' : $initials.' · ' }}Профиль {{ $traveller->name }}">
@if($who?->photo)<img width="40" height="40" class="face" alt="" src="{{ route('ra.avatar',$traveller) }}" loading="lazy">@else<span class="avatar">{{ $initials }}</span>@endif
</a>
<div class="ridePersonText"><div class="row ridePersonName"><a href="{{ route('ra.person',$traveller) }}">{{ $traveller->name }}</a>
@if($who?->verified_at)
<svg width="17" height="17" viewBox="0 0 20 20" role="img" aria-label="Телефон подтверждён"><title>Телефон подтверждён</title><circle cx="10" cy="10" r="9" fill="#087e69"/><path d="M6 10l3 3 5-6" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
@endif
@if($stars)<a class="rideRating" href="{{ route('ra.person',$traveller) }}#feedback">★ {{ rtrim(rtrim(number_format($stars->score,1,'.',''),'0'),'.') }}</a>@endif</div>
<small>{{ $trip->vehicle }}</small></div>
</div>
