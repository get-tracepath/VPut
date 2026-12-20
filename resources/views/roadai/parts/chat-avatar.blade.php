@php($check=\App\RoadAI\Models\Identity::find($peer->id))
@if($check?->photo)<img class="avatar chatAvatar" src="{{ route('ra.avatar',$peer) }}" alt="" loading="lazy">@else<span class="avatar chatAvatar">{{ collect(preg_split('/\s+/u',trim($peer->name)))->take(2)->map(fn($part)=>mb_strtoupper(mb_substr($part,0,1)))->implode('') }}</span>@endif
