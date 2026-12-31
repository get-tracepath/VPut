<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoutePlacesTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        $this->actingAs(User::factory()->create());
        $key = (string) Str::uuid();
        Cache::put('ra:'.auth()->id().':'.$key, ['line' => [[50, 50], [50.1, 50.1]], 'meters' => 13200], 864000);
        config(['roadplaces.key' => 'testing', 'roadplaces.daily' => 10, 'roadai.overpass' => 'https://overpass-api.de/api/interpreter']);

        return ['key' => $key, 'category' => 'АЗС'];
    }

    public function test_primary_only_returns_branches_within_a_kilometre_of_route(): void
    {
        $data = $this->payload();
        Http::fake(['catalog.api.2gis.com/*' => Http::response(['meta' => ['code' => 200], 'result' => ['items' => [
            ['id' => '123_1', 'name' => 'Близко', 'point' => ['lat' => 50.05, 'lon' => 50.05]],
            ['id' => '456', 'name' => 'Далеко', 'point' => ['lat' => 50.01, 'lon' => 50.09]],
        ]]])]);
        $this->postJson('/roadai/places', $data)->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.gisId', '123')
            ->assertJsonPath('total_found', 1)->assertJsonPath('partial_update', false)
            ->assertJsonPath('stale_since', null)->assertJsonPath('items.0.progress', 6.6)->assertJsonPath('offline', false);
        Http::assertSentCount(1);
        config(['roadplaces.key' => null]);
        Http::fake(['overpass-api.de/*' => Http::response([], 503)]);
        $this->postJson('/roadai/places', $data)->assertStatus(503);
    }

    public function test_osm_is_refreshed_after_thirty_minutes_and_retained_during_outage(): void
    {
        $data = $this->payload();
        $this->freezeTime();
        $row = fn ($name) => ['elements' => [['id' => 12, 'lat' => 50.05, 'lon' => 50.05, 'tags' => ['name' => $name, 'amenity' => 'fuel']]]];
        Http::fake(['catalog.api.2gis.com/*' => Http::response([], 429),
            'overpass-api.de/*' => Http::sequence()->push($row('Первая'))->push([], 503)->push($row('Новая'))->push([], 503)]);
        $this->postJson('/roadai/places', $data)->assertJsonPath('items.0.name', 'Первая')->assertJsonPath('offline', false);
        config(['roadplaces.key' => null]);
        $this->postJson('/roadai/places', $data)->assertJsonPath('offline', false);
        Http::assertSentCount(2);
        $this->travel(31)->minutes();
        $this->postJson('/roadai/places', $data)->assertJsonPath('items.0.name', 'Первая')->assertJsonPath('offline', true)
            ->assertJsonPath('partial_update', true)->assertJsonPath('stale_since', gmdate('c', now()->subMinutes(31)->timestamp));
        $this->travel(21)->seconds();
        $this->postJson('/roadai/places', $data)->assertJsonPath('items.0.name', 'Новая')->assertJsonPath('offline', false);
        $this->travel(8)->days();
        $this->postJson('/roadai/places',$data)->assertStatus(503);
    }
}
