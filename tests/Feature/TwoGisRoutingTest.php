<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TwoGisRoutingTest extends TestCase
{
    use RefreshDatabase;

    private function setupProvider(): void
    {
        $this->actingAs(User::factory()->create());
        config(['navigation.gis_enabled' => true, 'navigation.gis_key' => 'fake-gis', 'navigation.gis_max_km' => 50, 'navigation.gis_daily_limit' => 25, 'navigation.tomtom' => null]);
    }

    private function points(bool $long = false): array
    {
        return [['name' => 'Тюмень', 'lat' => 57.15, 'lon' => 65.53], ['name' => 'Финиш', 'lat' => $long ? 56.838 : 57.16, 'lon' => $long ? 60.605 : 65.55]];
    }

    private function gisResult(string $line = 'LINESTRING(65.53 57.15 300, 65.54 57.155 310, 65.55 57.16 320)'): array
    {
        return ['status' => 'OK', 'result' => [['total_distance' => 2300, 'total_duration' => 420, 'maneuvers' => [
            ['outcoming_path' => ['geometry' => [['selection' => $line]]]],
            ['type' => 'end'],
        ]]]];
    }

    private function fallback(): array
    {
        return ['routes' => [['distance' => 2300, 'duration' => 420, 'geometry' => ['coordinates' => [[65.53,57.15],[65.55,57.16]]]]]];
    }

    public function test_gis_is_primary_and_uses_strict_toll_exclusion(): void
    {
        $this->setupProvider();
        Http::fake(['https://routing.api.2gis.com/*' => Http::response($this->gisResult())]);
        $this->postJson('/roadai/path', ['points' => $this->points(), 'avoid' => true])
            ->assertOk()->assertJsonPath('provider', '2ГИС')->assertJsonPath('avoid', true)
            ->assertJsonPath('line.1.0', 57.155)->assertJsonPath('line.1.1', 65.54)
            ->assertJsonPath('meters', 2300)->assertJsonPath('minutes', 7);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['hard_filters'] === ['toll_road'] && $r['points'][0]['lat'] === 57.15);
        Http::assertSentCount(1);
        $this->assertDatabaseHas('ra_api_usage', ['service' => '2gis_routing', 'requests' => 1]);
    }

    public function test_gis_preserves_intermediate_stops_and_limits_point_count(): void
    {
        $this->setupProvider();
        $points = $this->points();
        array_splice($points, 1, 0, [['name' => 'Остановка', 'lat' => 57.155, 'lon' => 65.54]]);
        Http::fake(['https://routing.api.2gis.com/*' => Http::response($this->gisResult())]);
        $this->postJson('/roadai/path', ['points' => $points])->assertOk()->assertJsonPath('provider', '2ГИС');
        Http::assertSent(fn ($r) => $r['points'][0]['start'] === true && $r['points'][1]['type'] === 'pref' && $r['points'][2]['type'] === 'stop');
        $this->assertFalse(\App\RoadAI\Services\TwoGisRouting::eligible(array_fill(0, 11, $points[0])));
    }

    public function test_demo_long_routes_skip_gis_without_spending_quota(): void
    {
        $this->setupProvider();
        Http::fake(['*' => Http::response($this->fallback())]);
        $this->postJson('/roadai/path', ['points' => $this->points(true)])
            ->assertOk()->assertJsonPath('provider', 'OSRM');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'routing.api.2gis.com'));
        $this->assertDatabaseMissing('ra_api_usage', ['service' => '2gis_routing']);
    }

    public function test_malformed_gis_geometry_falls_back_but_never_ignores_avoid_filter(): void
    {
        $this->setupProvider();
        Http::fake(['https://routing.api.2gis.com/*' => Http::response($this->gisResult('LINESTRING(65.53 999, 65.55 57.16)')), '*' => Http::response($this->fallback())]);
        $this->postJson('/roadai/path', ['points' => $this->points()])
            ->assertOk()->assertJsonPath('provider', 'OSRM')->assertJsonPath('fallback', true);
        $this->postJson('/roadai/path', ['points' => $this->points(), 'avoid' => true])->assertUnprocessable();
    }

    public function test_gis_quota_exhaustion_uses_reserve_without_another_request(): void
    {
        $this->setupProvider();
        config(['navigation.gis_daily_limit' => 1]);
        \App\RoadAI\Services\ApiQuota::reserve('2gis_routing', 1);
        Http::fake(['*' => Http::response($this->fallback())]);
        $this->postJson('/roadai/path', ['points' => $this->points()])->assertOk()->assertJsonPath('provider', 'OSRM');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'routing.api.2gis.com'));
    }
}
