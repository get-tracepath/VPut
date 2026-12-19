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
            ->where('user_id', auth()->id())->whereIn('status', ['private', 'open'])
            ->whereDate('departure', '>=', today())->orderBy('departure')->orderByDesc('id')
            ->paginate(10, ['*'], 'requests_page')->withQueryString() : null;
        $outgoing = $side === 'out' ? Member::with(['trip.points', 'trip.owner', 'trip.members', 'trip.estimate'])
            ->where('user_id', auth()->id())->whereHas('trip', fn ($query) => $query->whereNotIn('user_id', Trust::excluded()))
            ->latest('id')->paginate(10, ['*'], 'requests_page')->withQueryString() : null;

        return compact('side', 'mine', 'outgoing');
    }
}
