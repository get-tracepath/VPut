<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RoadDirectoryTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/roadai/directory';

    private const POINT = ['lat' => 57, 'lon' => 65, 'kind' => 'АЗС', 'source' => '2gis'];

    private function setupProvider()
    {
        $this->actingAs(User::factory()->create());
        config(['roadplaces.key' => 'test-directory-key', 'roadplaces.daily' => 1, 'roadplaces.contacts' => false]);
        Http::preventStrayRequests();
    }

    public function test_private_and_optional()
    {
        Http::fake();
        $this->postJson(self::URL, self::POINT)->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        config(['roadplaces.key' => null]);
        $this->postJson(self::URL, self::POINT)->assertUnprocessable();
        Http::assertNothingSent();
    }

    private function mockProvider()
    {
        $row = ['name' => 'АЗС', 'point' => ['lat' => 57.001, 'lon' => 65], 'address_name' => 'Лесная, 1', 'reviews' => ['general_rating' => 4.7, 'general_review_count' => 18], 'schedule' => ['Mon' => ['working_hours' => [['from' => '08:00', 'to' => '19:00']]]], 'contact_groups' => [['contacts' => [['type' => 'phone', 'value' => '+70000000000'], ['type' => 'site', 'value' => 'javascript:bad']]]], 'attribute_groups' => [['attributes' => [['name' => 'АИ-95'], ['name' => 'Кафе']]]]];
        Http::fake(['catalog.api.2gis.com/*' => Http::response(['meta' => ['code' => 200], 'result' => ['items' => [$row, ['name' => 'Ближе', 'point' => ['lat' => 57, 'lon' => 65]], ['name' => 'Далеко', 'point' => ['lat' => 58, 'lon' => 65]]]]])]);
    }

    public function test_compares_candidates_and_limits_calls()
    {
        $this->setupProvider();
        $this->mockProvider();
        $this->postJson(self::URL, self::POINT)->assertOk()->assertJsonCount(2, 'items')->assertJsonPath('items.0.name', 'Ближе')->assertJsonPath('items.1.hours.0', 'Пн · 08:00–19:00')->assertJsonPath('items.1.rating', 4.7)->assertJsonPath('items.1.fuels.0', 'АИ-95')->assertJsonPath('items.1.services.0', 'Кафе')->assertJsonPath('items.1.contacts', [])->assertDontSee('test-directory-key');
        Http::assertSent(fn ($req) => $req['point'] === '65,57' && $req['radius'] == 150 && ! str_contains($req['fields'], 'contact_groups'));
        $this->postJson(self::URL, self::POINT)->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_contacts_opt_in()
    {
        $this->setupProvider();
        config(['roadplaces.contacts' => true]);
        $this->mockProvider();
        $this->postJson(self::URL, self::POINT)->assertOk()->assertJsonCount(1, 'items.1.contacts')->assertJsonPath('items.1.contacts.0.type', 'phone');
    }

    public function test_denied_key_is_not_disclosed()
    {
        $this->setupProvider();
        Http::fake(['*' => Http::response(['error' => 'test-directory-key'], 403)]);
        $this->postJson(self::URL, self::POINT)->assertUnprocessable()->assertDontSee('test-directory-key');
    }

    public function test_osm_checks_id_and_distance()
    {
        $this->setupProvider();
        Http::fake(['*' => Http::response(['elements' => [['type' => 'node', 'id' => 321, 'lat' => 57, 'lon' => 65, 'tags' => ['name' => 'Сосед']], ['type' => 'node', 'id' => 123, 'lat' => 57, 'lon' => 65, 'tags' => ['name' => 'Лесная']]]])]);
        $p = ['source' => 'osm', 'ref' => 'https://www.openstreetmap.org/node/123'] + self::POINT;
        $this->postJson(self::URL, ['ref' => 'https://example.test/'] + $p)->assertUnprocessable();
        $this->postJson(self::URL, $p)->assertOk()->assertJsonPath('items.0.name', 'Лесная');
        $this->postJson(self::URL, ['lat' => 58] + $p)->assertOk()->assertJsonCount(0,'items');
    }
}
