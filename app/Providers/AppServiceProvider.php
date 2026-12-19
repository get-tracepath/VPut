<?php

namespace App\Providers;

use App\Models\Trip;
use App\Models\Car;
use App\Models\User;
use App\Policies\CarPolicy;
use App\Policies\ConversationPolicy;
use App\Policies\TravellerPolicy;
use App\RoadAI\Models\Conversation;
use App\Policies\TripPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(Trip::class, TripPolicy::class);
        Gate::policy(Car::class, CarPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(User::class, TravellerPolicy::class);
    }
}
