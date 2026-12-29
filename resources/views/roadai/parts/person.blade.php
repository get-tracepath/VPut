@php
$card=$trust->card($traveller);
$who=$card['check'];$stars=$card['rating'];$public=$card['profile'];
@endphp
<div class="byline {{ !empty($compactRide)?'compactPerson':'' }}">
@if(in_array($traveller->id,$excluded))
<strong>Контакт заблокирован</strong>
@else
<a class="row" href="{{ route('ra.person',$traveller) }}">
@if($who?->photo)<img width="40" height="40" class="face" alt="" src="{{ route('ra.avatar',$traveller) }}" loading="lazy">@else<span class="avatar">{{ mb_strtoupper(mb_substr($traveller->name,0,1)) }}</span>@endif
<div><strong>{{ $traveller->name }}</strong><br>
<small>{{ $who?->birthday?->age ? $who->birthday->age.' г. · ' : '' }}{{ $who?->gender ? $who->gender.' · ' : '' }}С {{ $traveller->created_at?->format('m.Y') }}</small></div>
</a>
@if(!empty($compactRide))<div class="compactRating"><a href="{{ route('ra.person',$traveller) }}#feedback">{{ $stars?'★ '.number_format($stars->score,1):'Пока без отзывов' }}</a>@if($who?->license==='approved') <small>Права проверены</small>@endif</div><details class="personMore"><summary>О водителе</summary>@endif
<div class="row flow"><a href="{{ route('ra.person',$traveller) }}#feedback">{{ $stars?'★ '.number_format($stars->score,1).' · отзывов '.$stars->votes:'Пока без отзывов' }}</a><small>Завершено · {{ $card['completed'] }}</small></div>
<div class="row flow">
@if($who?->verified_at)<b class="chip green">Телефон подтверждён</b>@else<small>Телефон не подтверждён</small>@endif
@if($who?->license==='approved')<b class="chip">Права проверены</b>@endif
@if($who?->verified_email && $who->verified_email===$traveller->email)<b class="chip">Почта подтверждена</b>@endif
</div>
@if($public?->bio)<p>{{ $public->bio }}</p>@endif
@if($public?->interests)<small>{{ implode(' · ',$public->interests) }}</small>@endif
@if(!empty($compactRide))</details>@endif
@endif
</div>
