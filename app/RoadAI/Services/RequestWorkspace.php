<?php

namespace App\RoadAI\Services;

use App\Models\Member;
use App\Models\Trip;

final class RequestWorkspace
{
    public static function data(string $side, bool $waiting = false): array
    {
        $excluded = Trust::excluded();
        $waitingMembers = fn ($q) => $q->where('status', 'pending')->whereNotIn('user_id', $excluded);
        $mine = $side === 'in' ? Trip::with(['points', 'members.user'])
            ->where('user_id', auth()->id())->whereNull('cancelled_at')->whereNull('completed_at')
            ->where(fn ($q) => $q->where(fn ($planned) => $planned->whereIn('status', ['private', 'open'])->where('departure_day_end_utc', '>', now('UTC')->toDateTimeString()))->orWhere('status', 'closed'))
            ->withExists(['members as needs_reply' => $waitingMembers])
            ->when($waiting, fn ($q) => $q->where('status', 'open')->upcoming()->whereHas('members', $waitingMembers))
            ->orderByDesc('needs_reply')->orderBy('departure_utc')->orderByDesc('id')
            ->paginate(10, ['*'], 'requests_page')->withQueryString() : null;
        $outgoing = $side === 'out' ? Member::with(['trip.points', 'trip.owner', 'trip.members'])
            ->where('user_id', auth()->id())->whereHas('trip', fn ($query) => $query->whereNotIn('user_id', $excluded))
            ->when($waiting, fn ($q) => $q->where('status', 'pending')->whereHas('trip',
                fn ($t) => $t->where('status', 'open')->upcoming()->whereNull('completed_at')->whereNull('cancelled_at')))
            ->latest('id')->paginate(10, ['*'], 'requests_page')->withQueryString() : null;

        return compact('side', 'mine', 'outgoing', 'waiting');
    }
}
