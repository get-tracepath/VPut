<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\User;
use App\RoadAI\Http\MapController;
use App\RoadAI\Services\PlaceInfo;
use App\RoadAI\Services\RoadNetwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoadNavigationTest extends TestCase
{
    use RefreshDatabase;

    private array $points = [['name' => 'А', 'lat' => 57, 'lon' => 65], ['name' => 'Б', 'lat' => 56, 'lon' => 60]];

    private function tom($paid = true)
    {
        $sections = [['sectionType' => 'TRAFFIC', 'startPointIndex' => 1, 'endPointIndex' => 2, 'delayInSeconds' => 180]];
        if ($paid) {
            $sections[] = ['sectionType' => 'TOLL', 'startPointIndex' => 0, 'endPointIndex' => 1];
        }

        return ['summary' => ['lengthInMeters' => 320000, 'travelTimeInSeconds' => 14400, 'trafficDelayInSeconds' => 180], 'legs' => [['points' => [['latitude' => 57, 'longitude' => 65], ['latitude' => 57, 'longitude' => 63], ['latitude' => 56, 'longitude' => 60]]]], 'sections' => $sections];
    }

    public function test_alternate_route_is_independent_and_duplicates_removed()
    {
        config(['navigation.tomtom' => null]);
        $a = ['distance' => 300000, 'duration' => 17000, 'geometry' => ['coordinates' => [[65, 57], [63, 56], [60, 56]]]];
        $b = ['distance' => 320000, 'duration' => 14400, 'geometry' => ['coordinates' => [[65, 57], [63, 57], [60, 56]]]];
        Http::fake(['*' => Http::response(['routes' => [$a, $b, $a]])]);
        $this->actingAs(User::factory()->create());
        $data = $this->postJson('/roadai/path', ['points' => $this->points])->assertOk()->assertJsonCount(1, 'alternatives')->assertJsonPath('minutes', 240)->assertJsonPath('delay', null)->json();
        $other = $data['alternatives'][0]['key'];
        $this->assertNotSame($data['key'], $other);
        $this->assertEquals(300000, MapController::cached($other)['meters']);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'alternatives=true'));
    }

    public function test_full_precision_and_reuse_are_scoped_to_user_and_direction(): void
    {
        config(['navigation.tomtom'=>null,'navigation.gis_enabled'=>false]);
        Http::fake(['*'=>Http::response(['routes'=>[[
            'distance'=>325000, 'duration'=>14400, 'geometry'=>'_c_vkB_ch~zB~bpF`c`|@~~nt@|ncsF',
        ]]])]);
        $this->actingAs(User::factory()->create());
        $path = fn ($points) => $this->postJson('/roadai/path',compact('points'))->assertOk();
        $first = $path($this->points)->assertHeader('Server-Timing')
            ->assertJsonPath('line.1',[56.876544,63.999999])->json();
        $path($this->points)->assertJsonPath('key',$first['key']);
        Http::assertSentCount(1);
        Http::assertSent(fn($request)=>str_contains($request->url(),'geometries=polyline6'));
        $path(array_reverse($this->points));
        Http::assertSentCount(2);
        $this->actingAs(User::factory()->create());
        $this->assertNotSame($first['key'],$path($this->points)->json('key'));
        Http::assertSentCount(3);
    }

    public function test_large_route_compression_respects_browser_preferences(): void
    {
        $route=['points'=>$this->points,'line'=>array_fill(0,4000,[56.123456,60.123456]),'meters'=>325000];
        $this->mock(RoadNetwork::class)->shouldReceive('options')->once()->andReturn([$route]);
        $this->actingAs(User::factory()->create());
        $send=fn($encoding)=>$this->postJson('/roadai/path',['points'=>$this->points],['Accept-Encoding'=>$encoding])->assertOk();
        $raw=$send('gzip;q=0')->assertHeaderMissing('Content-Encoding')->getContent();
        $body=$send('gzip')->assertHeader('Content-Encoding','gzip')->getContent();
        $this->assertLessThan(strlen($raw),strlen($body));
        $this->assertEquals($route['line'],json_decode(gzdecode($body),true)['line']);
    }

    public function test_traffic_sections_and_avoid()
    {
        config(['navigation.tomtom' => 'example']);
        Http::fake(fn ($r) => Http::response(['routes' => [$this->tom(! str_contains($r->url(), 'avoid=tollRoads'))]]));
        $this->actingAs(User::factory()->create());
        $this->postJson('/roadai/path', ['points' => $this->points])->assertOk()->assertJsonPath('delay', 3)->assertJsonPath('segments.1.type', 'toll')->assertJsonPath('provider', 'TomTom')->assertJsonPath('minutes', 240)->assertDontSee('example');
        $this->postJson('/roadai/path', ['points' => $this->points, 'avoid' => true])->assertJsonCount(1, 'segments')->assertJsonPath('avoid', true);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sectionType=traffic&sectionType=toll&sectionType=tollVignette'));
    }

    public function test_dont_label_paid_route_as_free()
    {
        config(['navigation.tomtom' => 'fake']);
        Http::fake(['*' => Http::response(['routes' => [$this->tom()]])]);
        $this->actingAs(User::factory()->create())->postJson('/roadai/path', ['points' => $this->points, 'avoid' => true])->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_live_provider_error_shows_fallback()
    {
        config(['navigation.tomtom' => 'fake']);
        Http::fake(['api.tomtom.com/*' => Http::response([], 503), '*' => Http::response(['routes' => [['distance' => 320000, 'duration' => 14400, 'geometry' => ['coordinates' => [[65, 57], [60, 56]]]]]])]);
        $data = (new RoadNetwork)->route($this->points);
        $this->assertTrue($data['fallback']);
        $this->assertNull($data['delay']);
    }

    public function test_safe_place_details()
    {
        $p = PlaceInfo::read(['fuel:octane_95' => 'yes', 'fuel:diesel' => 'no', 'website' => 'javascript:bad', 'toilets' => 'yes', 'opening_hours' => '24/7', 'contact:phone' => '+7 900'], []);
        $this->assertSame(['АИ-95'], $p['fuels']);
        $this->assertNull($p['site']);
        $this->assertSame(['Туалет'], $p['amenities']);
        $this->assertSame('+7 900', $p['phone']);
    }

    public function test_nearby()
    {
        Http::fake(['*' => Http::response(['elements' => [['type' => 'way', 'id' => 20, 'center' => ['lat' => 57, 'lon' => 65], 'tags' => ['name' => 'Отель', 'tourism' => 'hotel', 'stars' => '3', 'addr:city' => 'Город']]]])]);
        $this->actingAs(User::factory()->create())->postJson('/roadai/nearby', ['lat' => 57, 'lon' => 65])->assertOk()->assertJsonPath('items.0.stars', '3')->assertJsonPath('items.0.address', 'Город');
        $this->postJson('/roadai/nearby', ['lat' => 91, 'lon' => 65])->assertUnprocessable();
    }

    public function test_private_vehicle_image()
    {
        Storage::fake('local');
        [$a,$b] = User::factory()->count(2)->create();
        $file = UploadedFile::fake()->image('car.png', 20, 20);
        $this->actingAs($a)->post('/roadai/cars', ['model' => 'Rio', 'fuel' => 'АИ-95', 'consumption' => 7, 'body_type' => 'van', 'image' => $file])->assertSessionHasNoErrors();
        $car = Car::firstOrFail();
        $this->assertSame('van', $car->body_type);
        $this->assertStringEndsWith('.png', $car->image_path);
        Storage::disk('local')->assertExists($car->image_path);
        $url = '/roadai/cars/'.$car->id;
        $this->get($url.'/image')->assertOk();
        $this->actingAs($b)->get($url.'/image')->assertNotFound();
        $this->post($url.'/style', ['body_type' => 'suv'])->assertForbidden();
        $this->delete($url)->assertForbidden();
        $this->post($url.'/style', ['body_type' => 'sedan'])->assertForbidden();
        $this->actingAs($a)->post($url.'/style', ['body_type' => 'bad'])->assertSessionHasErrors('body_type');
        $this->post($url.'/style', ['body_type' => 'suv', 'remove_image' => 1])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($car->image_path);
        $this->assertSame('suv',$car->fresh()->body_type);
    }
    public function test_osrm_recovers_once_after_temporary_failure(): void
    {
        config(['navigation.tomtom' => null]);
        Http::fake(['*' => Http::sequence()->pushStatus(503)->push(['routes' => [[
            'distance' => 320000, 'duration' => 14400,
            'geometry' => ['coordinates' => [[65, 57], [60, 56]]],
        ]]])]);
        $this->actingAs(User::factory()->create())->postJson('/roadai/path', ['points' => [
            ['name' => 'А', 'lat' => 57, 'lon' => 65],
            ['name' => 'Б', 'lat' => 56, 'lon' => 60],
        ]])->assertOk()->assertJsonPath('provider', 'OSRM');
        Http::assertSentCount(2);
    }

}

