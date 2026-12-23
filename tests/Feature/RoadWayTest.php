<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoadWayTest extends TestCase
{
    use RefreshDatabase;

    public function test_long_route_reaches_the_last_section_and_preserves_kilometres(): void
    {
        $this->actingAs(User::factory()->create());
        $key = (string) Str::uuid();
        Cache::put('ra:'.auth()->id().':'.$key, ['line' => [[0, 0], [0, 9]], 'meters' => 1000800], 600);
        Http::fake(['*' => Http::response(['elements' => [
            ['id' => 1, 'lat' => 0, 'lon' => 0.1, 'tags' => ['amenity' => 'fuel']],
            ['id' => 2, 'lat' => 0, 'lon' => 8.8, 'tags' => ['tourism' => 'hotel']],
        ]])]);
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все', 'section' => 18, 'span' => 6])
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.kind', 'Отели')->assertJsonPath('items.0.progress', 978.6);
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все', 'section' => 0, 'span' => 7])->assertUnprocessable();
    }

    public function test_simple_city_pair_uses_weather_without_calling_alice(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'mock', 'roadai.yandex_ai_folder' => 'folder']);
        Http::fake(['api.open-meteo.com/*' => Http::response([
            'current' => ['time' => time(), 'temperature_2m' => 6, 'weather_code' => 0],
        ])]);
        $this->postJson('/roadai/ai', ['prompt' => 'Сочи → Москва'])->assertJsonPath('points.0.name', 'Сочи')->assertJsonPath('points.1.name', 'Москва');
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => ! str_starts_with($request->url(), config('roadclub.weather')));
        $this->get('/')->assertSee('id="demoLine"', false);
        $this->get('/roadai')->assertSee('id="applyStops"',false);
    }
}
