<?php

namespace App\Policies;

use App\Models\User;
use App\RoadAI\Services\Trust;
use Illuminate\Auth\Access\Response;

final class TravellerPolicy
{
    public function view(User $user, User $person): Response
    {
        return Trust::blocked($person->id, $user->id) ? Response::denyAsNotFound() : Response::allow();
    }

    public function safety(User $user, User $person): bool
    {
        return (int) $user->id !== (int) $person->id;
    }
}
