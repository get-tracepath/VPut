<?php

namespace App\RoadAI\Services;

use App\Models\Member;
use App\Models\Trip;

final class RequestWorkspace
{
    public static function data(string $side): array
    {
        $side = $side === 'out' ? 'out' : 'in';
        $mine = $side === 'in' ? Trip::with(['points', 'members.user', 'estimate'])
            ->where('user_id', auth()->id())->whereNull('cancelled_at')->whereNull('completed_at')
            ->where(fn ($q) => $q->where(fn ($planned) => $planned->whereIn('status', ['private', 'open'])->whereDate('departure', '>=', today()))->orWhere('status', 'closed'))->orderBy('departure')->orderByDesc('id')
            ->paginate(10, ['*'], 'requests_page')->withQueryString() : null;
        $outgoing = $side === 'out' ? Member::with(['trip.points', 'trip.owner', 'trip.members', 'trip.estimate'])
            ->where('user_id', auth()->id())->whereHas('trip', fn ($query) => $query->whereNotIn('user_id', Trust::excluded()))
            ->latest('id')->paginate(10, ['*'], 'requests_page')->withQueryString() : null;

        return compact('side', 'mine', 'outgoing');
    }
}
