<?php

namespace Tests\Feature;

use App\Models\User;
use App\RoadAI\Services\Budget;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoadAtlasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['roadai.yandex_ai_key' => 'test-only', 'roadai.yandex_ai_folder' => 'fake-folder', 'roadai.overpass' => 'https://primary.test/api']);
    }

    private function loginUser()
    {
        $this->actingAs(User::factory()->create());
    }

    public function test_catalog_login_search_and_fuel_math(): void
    {
        $this->getJson('/roadai/vehicles?q=camry')->assertUnauthorized();
        $this->loginUser();
        $this->getJson('/roadai/vehicles?q=x')->assertUnprocessable();
        $row = $this->getJson('/roadai/vehicles?'.http_build_query(['q' => 'Тойота Камри 2022']))->assertOk()->json('items.0');
        $this->assertStringContainsString('Camry', $row['model']);
        $this->assertNotEmpty($row['fuel']);
        $this->assertGreaterThan(0, $row['highway']);
        $b = Budget::calculate(['consumption' => 7.4, 'factor' => 1, 'price' => 6000, 'days' => 1, 'food' => 0, 'night' => 0, 'nights' => 0, 'rooms' => 1, 'toll' => 0, 'extra' => 0], 10000, 2);
        $this->assertEquals(0.74, $b['litres']);
        $this->assertEquals(4440, $b['fuel']);
        $this->assertEquals([2220, 2220], $b['shares']);
        Http::assertNothingSent();
    }

    public function test_alice_does_not_retry_failed_completion_automatically(): void
    {
        $this->loginUser();
        Http::fake(['*' => Http::sequence()->pushStatus(503)->push(['result' => ['alternatives' => [['message' => ['text' => '{"answer":"Ответ","points":[]}']]]]])]);
        $this->postJson('/roadai/ai', ['prompt' => 'Как собраться?'])->assertOk()->assertJsonPath('failure', 'http_503');
        Http::assertSentCount(1);
        $this->postJson('/roadai/ai', ['prompt' => 'Как собраться?'])->assertOk()->assertJsonPath('answer', 'Ответ');
        Http::assertSentCount(2);
        $this->assertDatabaseHas('ra_api_usage', ['service' => 'ai', 'requests' => 2]);
    }

    public function test_quota_is_explicit_and_does_not_pollute_history(): void
    {
        $this->loginUser();
        Http::fake(['*' => Http::response([], 429)]);
        $this->postJson('/roadai/ai', ['prompt' => 'Маршрут до Казани'])->assertJsonPath('failure', 'http_429')->assertJsonCount(0, 'points');
        $this->get('/roadai/ai')->assertDontSee('Маршрут до Казани');
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), config('roadclub.weather')));
        Http::assertSent(fn ($request) => isset($request['modelUri']));
    }

    public function test_bad_coordinates_preserve_the_text_only(): void
    {
        $this->loginUser();
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => '{"answer":"Посмотрите Урал","points":[{"lat":99}]}']]]]])]);
        $r = $this->postJson('/roadai/ai', ['prompt' => 'Спланируй поездку'])->assertJsonCount(0, 'points');
        $this->assertStringContainsString('Посмотрите Урал', $r->json('answer'));
    }

    public function test_places_back_up_filters_segment_distance_and_cache(): void
    {
        $this->loginUser();
        $key = (string) Str::uuid();
        Cache::put('ra:'.auth()->id().':'.$key, ['line' => [[55, 60], [55, 61]], 'meters' => 64000], 600);
        Http::fake(['primary.test/*' => Http::response([], 504), 'overpass-api.de/*' => Http::response(['elements' => [
            ['id' => 1, 'lat' => 55, 'lon' => 60.5, 'tags' => ['amenity' => 'fuel']],
            ['id' => 2, 'center' => ['lat' => 55.002, 'lon' => 60.3], 'tags' => ['tourism' => 'hotel']],
            ['id' => 3, 'lat' => 55.1, 'lon' => 60.1, 'tags' => ['shop' => 'general']],
        ]])]);
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все'])->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.0.kind', 'Отели')->assertJsonPath('offline', false);
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'АЗС'])->assertJsonCount(1, 'items')->assertJsonPath('items.0.offset', 0);
        Http::assertSentCount(2);
    }

    public function test_snapshot_is_marked_and_does_not_fake_other_routes(): void
    {
        $this->loginUser();
        Http::fake(['*' => Http::response([], 503)]);
        foreach ([[[57.153, 65.534], [57.149, 65.48]], [[50, 50], [50, 51]]] as $i => $line) {
            $key = (string) Str::uuid();
            Cache::put('ra:'.auth()->id().':'.$key, ['line' => $line, 'meters' => 5000], 600);
            $result = $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все']);
            if (! $i) {
                $result->assertOk()->assertJsonPath('offline', true);
            } else {
                $result->assertStatus(503);
            }
        }
    }

    public function test_home_map_and_garage_are_wired(): void
    {
        $this->get('/')->assertSee('Куда едем?')->assertSee('front.js');
        $this->loginUser();
        $this->get('/roadai')->assertSee('id="poiCategory"', false)->assertSee('<summary id="poiCategory">Места на карте</summary>', false)->assertSee('type="checkbox" name="poiFilter" value="АЗС"', false)->assertDontSee('name="poiFilter" checked', false)->assertDontSee('data-kind="Все"', false)->assertSee('catalog.js');
        $this->get('/roadai/account')->assertSee('catalog.js');
    }

    public function test_local_city_pair_only_on_explicit_request(): void
    {
        $this->loginUser();
        config(['roadai.yandex_ai_key' => null]);
        $this->postJson('/roadai/ai', ['prompt' => 'Построй маршрут из Тюмени в Екатеринбург'])->assertJsonPath('source', 'RoadAI')->assertJsonPath('points.0.name', 'Тюмень')->assertJsonPath('points.1.name', 'Екатеринбург');
        $this->postJson('/roadai/ai', ['prompt' => 'Как дела в Екатеринбурге?'])->assertJsonCount(0, 'points');
    }

    public function test_bad_road_provider_and_cross_account_cache(): void
    {
        $this->loginUser();
        Http::fake(['*' => Http::response(['routes' => []])]);
        $this->postJson('/roadai/path', ['points' => [['name' => 'А', 'lat' => 55, 'lon' => 60], ['name' => 'Б', 'lat' => 55.1, 'lon' => 61]]])->assertStatus(503);
        $this->postJson('/roadai/places', ['key' => (string) Str::uuid(), 'category' => 'АЗС'])->assertStatus(422);
    }
    public function test_yandex_ai_timeout_does_not_retry_an_ambiguous_request(): void
    {
        $this->loginUser();
        config(['roadai.yandex_ai_timeout' => 17]);
        $calls = 0;
        Http::fake(function ($request, $options) use (&$calls) {
            $calls++;
            $this->assertSame(17, $options['timeout']);
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: timed out');
        });
        $this->postJson('/roadai/ai', ['prompt' => 'Как собраться?'])->assertOk()
            ->assertJsonPath('failure', 'network')->assertJsonCount(0, 'points');
        $this->assertSame(1, $calls);
    }

}
