<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoadEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_search_survives_login(): void
    {
        $user = \App\Models\User::factory()->create();
        $filters = ['from' => 'Тюмень', 'to' => 'Екатеринбург', 'seats' => 2, 'date' => today()->toDateString()];
        ksort($filters);
        $url = route('ra.drivers', $filters);
        $this->get($url)->assertRedirect(route('ra.login'));
        $this->post('/roadai/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect($url);
        $this->get($url)->assertOk()->assertSee('Тюмень → Екатеринбург');
    }

    public function test_ride_search_keeps_route_when_resetting_additional_filters(): void
    {
        $this->actingAs(\App\Models\User::factory()->create());
        $route = ['from' => 'Тюмень', 'to' => 'Екатеринбург', 'date' => today()->toDateString(), 'seats' => 2, 'sort' => 'price'];
        $criteria = $route + ['max_price' => 900, 'depart' => ['morning'], 'amenities' => ['ac']];
        $this->get(route('ra.drivers', $criteria))->assertOk()
            ->assertSeeInOrder(['id="rideFilters"', 'name="from"', 'name="to"', 'name="date"', 'name="seats"', 'id="filterOptions"'], false)
            ->assertSee('form="rideFilters" id="ridePriceInput"', false)
            ->assertSee('Фильтры <span>3</span>', false)
            ->assertSee('href="'.e(route('ra.drivers', $route)).'">Сбросить', false);

        $this->get(route('ra.drivers', $route))->assertOk()
            ->assertDontSee('Фильтры <span>', false)
            ->assertSee('name="sort" value="price"', false)
            ->assertSee('Тюмень → Екатеринбург');
    }

    public function test_separate_screens(): void
    {
        $this->get('/roadai/login')->assertOk()->assertSee('current-password')->assertDontSee('name="otp"', false)->assertSee('Забыли пароль');
        foreach (['/roadai/register', '/roadai/login?signup=1'] as $url) {
            $this->get($url)->assertOk()->assertSee('name="otp"', false)->assertSee('password_confirmation')->assertDontSee('current-password');
        }
    }

    public function test_registration_stays_on_registration(): void
    {
        $this->post('/roadai/register', ['name' => 'Анна'])->assertRedirect(route('ra.signup'));
        $this->get('/roadai/register')->assertSee('Анна')->assertSee('Введите почту')->assertDontSee('current-password');
    }
}
