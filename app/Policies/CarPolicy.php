<?php

namespace App\Policies;

use App\Models\Car;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class CarPolicy
{
    public function manage(User $user, Car $car): bool
    {
        return (int) $car->user_id === (int) $user->id;
    }

    public function image(User $user, Car $car): Response
    {
        return $this->manage($user, $car) && $car->image_path
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
