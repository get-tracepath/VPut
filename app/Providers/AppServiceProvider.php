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
        foreach (['vput-login', 'vput-staff-login'] as $name) {
            \Illuminate\Support\Facades\RateLimiter::for($name, function (\Illuminate\Http\Request $request) use ($name) {
                $email = $request->input('email');
                $account = hash('sha256', is_string($email) ? mb_strtolower(trim($email)) : '');
                return [
                    \Illuminate\Cache\RateLimiting\Limit::perMinute(6)->by($name.':ip:'.$request->ip()),
                    \Illuminate\Cache\RateLimiting\Limit::perHour(20)->by($name.':account:'.$account),
                ];
            });
        }
        Gate::policy(Trip::class, TripPolicy::class);
        Gate::policy(Car::class, CarPolicy::class);
        Gate::policy(Conversation::class, ConversationPolicy::class);
        Gate::policy(User::class, TravellerPolicy::class);
    }
}
