<?php

namespace Tests\Feature;

use App\Models\Car;
use App\Models\Member;
use App\Models\Profile;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Models\Identity;
use App\RoadAI\Services\Budget;
use App\RoadAI\Services\PhoneCode;
use App\RoadAI\Services\Places;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RoadAiTest extends TestCase
{
    use RefreshDatabase;

    private function data(): array
    {
        return [
            'points' => [['name' => 'Тюмень', 'lat' => 57.153, 'lon' => 65.534], ['name' => 'Екатеринбург', 'lat' => 56.838, 'lon' => 60.605]],
            'leave_time' => '11:23', 'pets' => 'Можно с животными', 'smoke' => 'Не курить', 'luggage' => 'Средний багаж', 'talk' => 'По настроению', 'music' => 'С музыкой', 'ac' => 'Есть кондиционер', 'seat' => 'Нет детского кресла', 'company' => 'Без предпочтений',
            'vehicle' => 'Lexus', 'fuel' => 'АИ-95', 'km' => 325, 'minutes' => 255, 'price' => 60.2, 'crew' => 2, 'days' => 2,
            'factor' => 1, 'consumption' => 9.8, 'nights' => 1, 'rooms' => 1, 'night' => 4500, 'food' => 700, 'toll' => 450, 'extra' => 0,
            'departure' => today()->addDay()->toDateString(),
        ];
    }

    private function travellers(int $count)
    {
        return User::factory()->count($count)->afterCreating(fn ($user) =>
            PhoneCode::bind($user->id, '+79990000'.str_pad($user->id, 3, '0', STR_PAD_LEFT)))->create();
    }

    public function test_manual_total_is_counted_once_and_unknown_is_not_free(): void
    {
        $this->actingAs(User::factory()->create());
        $input = ['toll_known' => false, 'toll' => 0] + $this->data();
        $base = $this->postJson('/roadai/budget-quote', $input)->assertOk()
            ->assertJsonPath('fuel_type', 'ice')->assertJsonPath('energy_unit', 'l')
            ->assertJsonPath('toll', null)->assertJsonPath('toll_known', false)->json('total');
        $this->postJson('/roadai/budget-quote', ['toll_known' => true] + $input)
            ->assertJsonPath('toll', 0)->assertJsonPath('total', $base);
        $this->postJson('/roadai/budget-quote', ['toll' => 1750, 'toll_known' => true] + $input)
            ->assertJsonPath('toll', 175000)->assertJsonPath('total', $base + 175000);
    }

    public function test_group_price_sums_actual_kopeck_shares(): void
    {
        [$driver, $guest] = $this->travellers(2);
        $url = $this->actingAs($driver)->postJson('/roadai/trips', [
            'crew' => 1, 'publish_seats' => 3, 'fuel' => 'Электро', 'price' => 0,
            'night' => 0, 'food' => 0, 'toll' => 0, 'extra' => 10000.02,
        ] + $this->data())->assertCreated()->json('url');
        $this->get($url)->assertSee('data-confirm="Закрыть набор?', false)->assertSee('Отмена поездки');
        $this->actingAs($guest)->get($url.'?seats=3')->assertOk()
            ->assertSee('2 500,01 ₽')->assertSee('7 500,01 ₽ за 3 места');
    }

    public function test_group_booking_holds_all_seats_and_releases_them_on_withdrawal_or_decline(): void
    {
        [$driver, $guest, $other] = $this->travellers(3);
        $url = $this->actingAs($driver)->postJson('/roadai/trips', ['publish_seats' => 3] + $this->data())
            ->assertCreated()->json('url');
        $t = Trip::sole();
        $this->actingAs($guest)->get('/roadai/drivers?seats=3&sort=price')->assertOk()->assertSee($url.'?seats=3')
            ->assertSee('за 3 места')->assertDontSee('Одна заявка бронирует одно место');
        $this->get($url.'?seats=3')->assertOk()->assertSee('value="3" data-price="', false)->assertSee('selected>3</option>', false);
        foreach ([0, -1, 1.5, 4, 13] as $qty) {
            $this->postJson($url.'/join', ['seats' => $qty])->assertUnprocessable()->assertJsonValidationErrors('seats');
        }
        $this->post($url.'/join', ['seats' => 3])->assertSessionHasNoErrors();
        $this->post($url.'/join', ['seats' => 3])->assertSessionHasNoErrors();
        $m = Member::sole();
        $this->assertSame(3, $m->seats);
        $this->assertSame(0, $t->availableSeats());
        $this->actingAs($other)->get('/roadai/drivers')->assertOk()->assertDontSee($url);
        $this->postJson($url.'/join')->assertUnprocessable()->assertJsonValidationErrors('seats');
        $decision = ['member' => $m->id, 'status' => 'accepted'];
        $t->update(['seats' => 2]);
        $this->actingAs($driver)->postJson($url.'/decide', $decision)->assertUnprocessable()->assertJsonValidationErrors('member');
        $t->update(['seats' => 3]);
        $this->post($url.'/decide', $decision)->assertSessionHasNoErrors();
        $this->assertSame(5, $t->refresh()->cost()['people']);
        $this->assertSame(0, $t->availableSeats());
        $this->actingAs($guest)->post($url.'/withdraw')->assertSessionHasNoErrors();
        $this->assertSame(3, $t->refresh()->availableSeats());
        $this->post($url.'/join', ['seats' => 2])->assertSessionHasNoErrors();
        $this->assertSame(1, $t->refresh()->availableSeats());
        $this->actingAs($driver)->post($url.'/decide', ['status' => 'declined'] + $decision)->assertSessionHasNoErrors();
        $this->assertSame(3, $t->refresh()->availableSeats());
    }

    public function test_capacity_is_enforced_for_saving_and_later_publication(): void
    {
        [$driver] = $this->travellers(1);
        $this->actingAs($driver);
        foreach ([['capacity' => 1], ['publish_seats' => 4], ['capacity' => 4, 'publish_seats' => 3], ['capacity' => 0]] as $input) {
            $this->postJson('/roadai/trips', $input + $this->data())->assertUnprocessable()->assertJsonValidationErrors('capacity');
        }
        $this->assertDatabaseCount('ra_trips', 0);
        $url = $this->postJson('/roadai/trips', ['capacity' => 7] + $this->data())->assertCreated()->json('url');
        $this->postJson($url.'/publish', ['seats' => 6, 'capacity' => 9])->assertUnprocessable()->assertJsonValidationErrors('seats');
        $this->post($url.'/publish', ['seats' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, Trip::sole()->availableSeats());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        Trip::sole()->update(['capacity' => 6]);
    }

    public function test_schedule_is_utc_and_blocks_overlaps_across_roles_and_midnight_but_allows_adjacent_trips(): void
    {
        [$driver, $guest, $other] = $this->travellers(3);
        $day = today()->addDays(2);
        $a = ['departure' => $day->toDateString(), 'departure_zone' => 'Europe/Moscow', 'leave_time' => '23:30',
            'minutes' => 90, 'publish_seats' => 2] + $this->data();
        $b = ['departure' => $day->copy()->addDay()->toDateString(), 'departure_zone' => 'Asia/Yekaterinburg', 'leave_time' => '02:59'] + $a;
        $first = $this->actingAs($driver)->postJson('/roadai/trips', $a)->assertCreated()->json('url');
        $this->assertSame($day->toDateString().' 20:30:00', Trip::sole()->departure_utc);
        $this->assertSame($day->toDateString().' 22:00:00', Trip::sole()->arrival_utc);
        $this->postJson('/roadai/trips', $b)->assertUnprocessable()->assertJsonValidationErrors('leave_time');
        $this->postJson('/roadai/trips', ['leave_time' => '03:00'] + $b)->assertCreated();
        $second = $this->actingAs($other)->postJson('/roadai/trips', $b)->assertCreated()->json('url');
        $this->postJson($first.'/join')->assertUnprocessable()->assertJsonValidationErrors('trip');
        $this->actingAs($guest)->post($first.'/join')->assertSessionHasNoErrors();
        $this->postJson($second.'/join')->assertUnprocessable()->assertJsonValidationErrors('trip');
        $this->postJson('/roadai/trips', $b)->assertUnprocessable()->assertJsonValidationErrors('leave_time');
        $this->actingAs($driver)->post($first.'/decide', ['member' => Member::sole()->id, 'status' => 'accepted'])->assertSessionHasNoErrors();
        $this->actingAs($guest)->postJson($second.'/join')->assertUnprocessable()->assertJsonValidationErrors('trip');
        $this->actingAs($other)->post($second.'/cancel')->assertSessionHasNoErrors();
        $this->post($first.'/join')->assertSessionHasNoErrors();
    }

    public function test_acceptance_rechecks_the_passenger_schedule_and_cancelling_a_private_trip_frees_time(): void
    {
        [$driver, $guest] = $this->travellers(2);
        $url = $this->actingAs($driver)->postJson('/roadai/trips', ['publish_seats' => 2] + $this->data())->assertCreated()->json('url');
        $this->actingAs($guest)->post($url.'/join')->assertSessionHasNoErrors();
        $private = $this->postJson('/roadai/trips', ['departure' => today()->addDays(3)->toDateString()] + $this->data())->assertCreated()->json('url');
        Trip::where('user_id', $guest->id)->sole()->update(['departure' => $this->data()['departure']]);
        $decision = ['member' => Member::sole()->id, 'status' => 'accepted'];
        $this->actingAs($driver)->postJson($url.'/decide', $decision)->assertUnprocessable()->assertJsonValidationErrors('member');
        $this->actingAs($guest)->post($private.'/cancel')->assertSessionHasNoErrors();
        $this->actingAs($driver)->post($url.'/decide', $decision)->assertSessionHasNoErrors();
        $this->assertSame('accepted', Member::sole()->status);
    }

    public function test_search_and_booking_use_the_departure_zone_across_a_local_day_boundary(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-03 00:45', 'Asia/Yekaterinburg'));
        [$driver, $guest] = $this->travellers(2);
        $input = ['departure' => '2027-01-02', 'leave_time' => '23:00', 'departure_zone' => 'Europe/Moscow', 'publish_seats' => 1] + $this->data();
        $url = $this->actingAs($driver)->postJson('/roadai/trips', $input)->assertCreated()->json('url');
        $this->actingAs($guest)->get('/roadai/drivers?date=2027-01-02')->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertSee('UTC+03:00');
        $this->travel(16)->minutes();
        $this->get('/roadai/drivers')->assertOk()->assertDontSee($url);
        $this->postJson($url.'/join')->assertUnprocessable()->assertJsonValidationErrors('trip');
    }

    public function test_private_objects_are_scoped_and_identifiers_are_unambiguous(): void
    {
        [$owner, $other] = User::factory()->count(2)->create();
        $car = Car::create(['user_id' => $owner->id, 'model' => 'Rio', 'fuel' => 'АИ-95', 'consumption' => 7]);
        $this->actingAs($owner)->postJson('/roadai/trips', [
            'user_id' => $other->id, 'role' => 'admin', 'status' => 'open', 'car_id' => $car->id,
        ] + $this->data())->assertCreated();
        $trip = Trip::sole();
        $this->assertEquals($owner->id, $trip->user_id);
        $this->assertSame('private', $trip->status);
        $this->assertNotSame('admin', Profile::findOrFail($owner->id)->role);
        $this->get('/roadai?vehicle='.$car->id)->assertOk();
        foreach (['0', '-1', '0'.$trip->id, $trip->id.'abc', '999999999999999999999'] as $invalid) {
            $this->get('/roadai/trips/'.$invalid)->assertNotFound();
            $this->getJson('/roadai?copy='.$invalid)->assertUnprocessable()->assertJsonValidationErrors('copy');
        }

        $trip->update(['share' => str_repeat('aB', 24)]);
        $this->get('/roadai/shared/'.strtolower($trip->share))->assertNotFound();
        $this->actingAs($other)->get('/roadai?copy='.$trip->id)->assertNotFound();
        $this->get('/roadai?vehicle='.$car->id)->assertNotFound();
        $this->get('/roadai?vehicle=1&vehicle=2')->assertUnprocessable();
        $this->get('/roadai/account?user_id='.$owner->id)->assertUnprocessable();
        $this->post('/roadai/admin/'.$owner->id, ['role' => 'admin'])->assertForbidden();
        $this->post('/roadai/trips/'.$trip->id.'/share')->assertForbidden();
        $this->assertNotNull($trip->refresh()->share);
    }

    public function test_missing_and_invalid_fields_cannot_save_a_trip(): void
    {
        $this->actingAs(User::factory()->create());
        $incomplete = $this->data();
        unset($incomplete['days'], $incomplete['ac'], $incomplete['points'][0]['lat']);
        $this->postJson('/roadai/trips', $incomplete)->assertUnprocessable()
            ->assertJsonValidationErrors(['days', 'ac', 'points.0.lat'])
            ->assertJsonPath('errors.days.0', 'Заполните поле «Дни».')
            ->assertJsonPath('errors.ac.0', 'Заполните поле «Кондиционер».');
        $this->postJson('/roadai/trips?crew=2', array_diff_key($this->data(), ['crew' => 1]))
            ->assertUnprocessable()->assertJsonValidationErrors('query');
        $bad = ['km' => 0, 'minutes' => -5, 'toll' => -1, 'price' => '1.999', 'crew' => 0,
            'car_id' => 0, 'publish_seats' => -1, 'nights' => 3, 'food' => -100, 'days' => 2];
        $this->postJson('/roadai/trips', $bad + $this->data())->assertUnprocessable()
            ->assertJsonValidationErrors(array_keys(array_diff_key($bad, ['days' => 1])))
            ->assertJsonPath('errors.price.0', 'В поле «Цена топлива» укажите не более двух знаков после запятой.');
        foreach ([true, ['2'], 1.5] as $crew) {
            $this->postJson('/roadai/trips', compact('crew') + $this->data())->assertUnprocessable()->assertJsonValidationErrors('crew');
        }
        $this->assertDatabaseCount('ra_trips', 0);
    }

    public function test_malformed_filters_fail_without_redirects_or_flashing_arrays(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/roadai/drivers?seats=-1')->assertUnprocessable()->assertSee('Укажите от 1 до 12 мест.');
        foreach (['max_price=-50' => 'max_price', 'from[]=1' => 'from', 'page=0' => 'page',
            'amenities[bad]=pets' => 'amenities', 'depart[0][0]=day' => 'depart'] as $query => $field) {
            $this->getJson('/roadai/drivers?'.$query)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->post('/roadai/account/edit', ['name' => ['Иван']])->assertUnprocessable()->assertSessionMissing('_old_input');
        $this->postJson('/roadai/account/edit', ['bio' => 'Тест'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'surname']);
        $this->get('/roadai/drivers?amenities[]=pets&depart[]=day')->assertOk();
        $this->withHeader('Referer', 'https://other.invalid/')
            ->post('/roadai/cars', [])->assertSessionHasErrors(['model', 'fuel', 'consumption'])
            ->assertRedirect('/roadai/drivers?amenities%5B0%5D=pets&depart%5B0%5D=day');
    }

    public function test_map_catalog_resolves_clicked_building_and_search(): void
    {
        config(['roadplaces.key' => 'fake-gis-key', 'roadplaces.daily' => 100]);
        Http::fake(['https://catalog.api.2gis.com/*' => Http::response([
            'meta' => ['code' => 200],
            'result' => ['items' => [[
                'id' => '70030076195691401', 'type' => 'building', 'name' => 'Дом',
                'flags' => ['photos' => true], 'description' => 'Описание объекта',
                'reviews' => ['general_rating' => 4.5, 'general_review_count' => 20, 'general_review_count_with_stars' => 35],
                'full_address_name' => 'Тюмень, улица Ленина, 1', 'point' => ['lat' => 57.15, 'lon' => 65.53],
            ]]],
        ])]);
        $this->actingAs(User::factory()->create());
        $point = ['lat' => 57.15, 'lon' => 65.53];
        $this->postJson('/roadai/map-catalog', $point + ['action' => 'inspect', 'id' => '70030076195691401'])
            ->assertOk()->assertJsonPath('items.0.id', '70030076195691401')
            ->assertJsonPath('items.0.address', 'Тюмень, улица Ленина, 1')
            ->assertJsonPath('items.0.photo_available', true)->assertJsonPath('items.0.rating_count', 35)
            ->assertJsonPath('items.0.count', 20)->assertJsonPath('items.0.description', 'Описание объекта');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/items/byid') && $request['id'] === '70030076195691401');
        $this->postJson('/roadai/map-catalog', $point + ['action' => 'search', 'q' => 'Тюмень'])
            ->assertOk()->assertJsonPath('items.0.lat', 57.15);
        $bounds = ['west' => 65, 'east' => 66, 'south' => 57, 'north' => 58];
        $search = $point + ['action' => 'search', 'q' => 'заправки', 'page' => 2];
        $this->postJson('/roadai/map-catalog', $search + compact('bounds'))
            ->assertOk()->assertJsonCount(1, 'items');
        Http::assertSent(fn ($request) => ($request['q'] ?? null) === 'АЗС' && $request['type'] === 'branch'
            && $request['point1'] === '65,58' && $request['point2'] === '66,57' && $request['page'] == 2);
        $bounds['west'] = 65.6;
        $this->postJson('/roadai/map-catalog', $search + compact('bounds'))->assertOk()->assertJsonCount(0, 'items');
        $bounds['east'] = 60;
        $this->postJson('/roadai/map-catalog', $search + compact('bounds'))->assertUnprocessable();
        $this->postJson('/roadai/map-catalog', $point + ['action' => 'inspect', 'id' => 'bad'])
            ->assertUnprocessable();
    }

    public function test_route_stop_catalog_preserves_business_identity(): void
    {
        config(['roadplaces.key' => 'fake-gis-key', 'roadplaces.daily' => 100]);
        Http::fake(['https://catalog.api.2gis.com/*' => Http::response([
            'meta' => ['code' => 200],
            'result' => ['items' => [[
                'id' => '70000001012345678', 'type' => 'branch', 'name' => 'АЗС',
                'full_address_name' => 'Тюмень, улица Ленина, 1', 'point' => ['lat' => 57.15, 'lon' => 65.53],
            ]]],
        ])]);
        $this->actingAs(User::factory()->create());
        $this->postJson('/roadai/directory', ['source' => '2gis', 'kind' => 'АЗС', 'lat' => 57.15, 'lon' => 65.53])
            ->assertOk()->assertJsonPath('items.0.id', '70000001012345678')
            ->assertJsonPath('items.0.address', 'Тюмень, улица Ленина, 1');
    }

    public function test_traffic_events_are_bounded_and_normalized(): void
    {
        config(['navigation.tomtom' => 'test-key']);
        Http::fake(['https://api.tomtom.com/traffic/*' => Http::response(['incidents' => [[
            'geometry' => ['type' => 'LineString', 'coordinates' => [[65.53, 57.15], [65.54, 57.16]]],
            'properties' => ['iconCategory' => 1, 'events' => [['description' => 'ДТП']], 'delay' => 125],
        ]]])]);
        $this->actingAs(User::factory()->create());
        $this->postJson('/roadai/incidents', ['west' => 65.5, 'south' => 57.1, 'east' => 65.6, 'north' => 57.2])
            ->assertOk()->assertJsonPath('items.0.title', 'ДТП')->assertJsonPath('items.0.delay', 3)
            ->assertJsonPath('items.0.lat', 57.15);
        $this->postJson('/roadai/incidents', ['west' => 60, 'south' => 57.1, 'east' => 65.6, 'north' => 57.2])->assertUnprocessable();
        Http::assertSentCount(1);
    }

    public function test_budget_and_split(): void
    {
        $e = $this->data();
        foreach (['price', 'night', 'food', 'toll', 'extra'] as $k) {
            $e[$k] = (int) round($e[$k] * 100);
        }
        $c = Budget::calculate($e, 325000, 2);
        $this->assertSame(191737, $c['fuel']);
        $this->assertSame(966737, $c['total']);
        $this->assertSame([483369, 483368], $c['shares']);
        for ($i = 1; $i <= 32; $i++) {
            $c = Budget::calculate($e, 344319, $i);
            $this->assertSame($c['total'], array_sum($c['shares']));
        }
    }

    public function test_pages_and_roles(): void
    {
        $this->get('/roadai')->assertRedirect();
        $user = User::factory()->create();
        $this->actingAs($user);
        foreach (['', '/ai', '/people', '/account'] as $page) {
            $this->get('/roadai'.$page)->assertOk();
        }
        $this->post('/roadai/profile', ['role' => 'admin', 'city' => 'Пермь', 'budget' => 8000, 'lodging' => 'Отель', 'pace' => 'Активный'])->assertSessionHasNoErrors();
        $this->get('/roadai/admin')->assertForbidden();
        Profile::whereKey($user->id)->update(['role' => 'admin']);
        $secret = \App\RoadAI\Services\StaffTotp::enroll($user->id, false);
        $version = \App\RoadAI\Services\StaffTotp::verify($user->id, \App\RoadAI\Services\StaffTotp::code($secret, intdiv(now()->timestamp, 30)));
        $this->assertNotNull($version);
        $this->withSession(['staff_id' => $user->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp])->get('/roadai/admin')->assertOk();
    }

    public function test_old_models_and_electric_budgets(): void
    {
        $catalog = app(\App\RoadAI\Services\VehicleCatalog::class);
        $this->assertStringContainsString('1989', $catalog->search('Камри 1989')[0]['model']);
        $this->assertSame('Электро', $catalog->search('Ниссан Лиф 2018')[0]['fuel']);
        $this->actingAs(User::factory()->create());
        $payload = ['price' => 0, 'fuel' => 'Электро', 'km' => 200, 'consumption' => 18, 'factor' => 1] + $this->data();
        $this->postJson('/roadai/budget-quote', ['fuel' => 'Бензин'] + $payload)->assertUnprocessable();
        $this->postJson('/roadai/budget-quote', ['price' => 10] + $payload)->assertOk()->assertJsonPath('fuel', 36000)
            ->assertJsonPath('fuel_type', 'ev')->assertJsonPath('energy_unit', 'kwh');
        $this->postJson('/roadai/trips', $payload)->assertCreated()->assertJsonPath('budget.fuel', 0);
    }

    public function test_tolls_use_only_own_cached_route_without_external_requests(): void
    {
        $this->actingAs($owner = User::factory()->create());
        $key = (string) \Illuminate\Support\Str::uuid();
        $cache = 'ra:'.$owner->id.':'.$key;
        $line = [[38.5, -120.2], [40.7, -120.95], [43.252, -126.453]];
        cache()->put($cache, ['provider' => 'OSRM', 'line' => $line], 60);
        Http::fake();
        $this->postJson('/roadai/toll-quote', compact('key'))->assertOk()
            ->assertJsonPath('rub', null)->assertJsonPath('source', 'VPut')
            ->assertJsonPath('tariff_status', 'unknown')->assertJsonPath('known_rub', null);
        Http::assertNothingSent();
        $this->actingAs(User::factory()->create())->postJson('/roadai/toll-quote', compact('key'))->assertUnprocessable();
    }

    public function test_local_quote_is_recalculated_before_saving_breakdown(): void
    {
        $this->actingAs($user=User::factory()->create());
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 10:00'));
        $key=(string) \Illuminate\Support\Str::uuid();
        $points=[['name'=>'Москва','lat'=>55.928788,'lon'=>37.453271],['name'=>'Шереметьево-2','lat'=>55.937257,'lon'=>37.450376]];
        $line=array_map(fn($p)=>[$p['lat'],$p['lon']],$points);
        cache()->put('ra:'.$user->id.':'.$key,compact('points','line')+['provider'=>'OSRM','minutes'=>10,'meters'=>1000],60);
        $when=['departure'=>'2026-12-29','leave_time'=>'12:00','key'=>$key];
        $this->postJson('/roadai/toll-quote',$when)->assertOk()->assertJsonPath('rub',500)
            ->assertJsonPath('tariff_status','confirmed')->assertJsonPath('items.0.source_name','СЗКК')
            ->assertJsonPath('items.0.tariff_status','confirmed');
        $night = ['leave_time' => '07:30', 'departure_zone' => 'Asia/Yekaterinburg'] + $when;
        $this->postJson('/roadai/toll-quote', $night)->assertOk()->assertJsonPath('rub', 110)->assertJsonPath('items.0.time', '29.12 05:30');
        $this->postJson('/roadai/toll-quote', ['departure_zone' => 'Europe/Moscow'] + $night)->assertOk()->assertJsonPath('rub', 500);
        $this->postJson('/roadai/toll-quote', ['departure_zone' => 'Invalid/Area'] + $night)->assertUnprocessable();
        $payload=$when+['points'=>$points,'toll_category'=>1,'toll_payment'=>'cash','toll'=>500,'toll_known'=>true]+$this->data();
        $this->postJson('/roadai/trips',['toll'=>99]+$payload)->assertUnprocessable()->assertJsonValidationErrors('toll');
        $this->postJson('/roadai/trips',$payload)->assertCreated();
        $this->get(route('ra.show',Trip::sole()))->assertOk()->assertSee('Проезд по участкам');
        $this->postJson('/roadai/trips', ['toll' => 110] + $night + $payload)->assertCreated();
        $this->assertDatabaseHas('ra_trips', ['departure_utc' => '2026-12-29 02:30:00', 'arrival_utc' => '2026-12-29 02:40:00']);
    }

    public function test_quote_matches_saved_budget(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = $this->data();
        $quote = $this->postJson('/roadai/budget-quote', $payload)->assertOk()->json();
        $this->postJson('/roadai/trips', $payload)->assertCreated()->assertJsonPath('budget.total', $quote['total'])->assertJsonPath('budget.shares', $quote['shares']);
    }

    public function test_idempotent_trip_save(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = $this->data() + ['request_id' => (string) \Illuminate\Support\Str::uuid()];
        $url = $this->postJson('/roadai/trips', $payload)->assertCreated()->json('url');
        $this->postJson('/roadai/trips', $payload)->assertCreated()->assertJsonPath('url', $url);
        $this->assertDatabaseCount('ra_trips', 1);
        $payload['km']++;
        $this->postJson('/roadai/trips', $payload)->assertStatus(409);
    }

    public function test_departed_trip_is_hidden_and_unstarted_passenger_can_leave(): void
    {
        $this->travelTo(today()->setTime(12, 0));
        [$owner, $guest, $other] = User::factory()->count(3)->create();
        foreach ([$owner, $guest, $other] as $user) {
            PhoneCode::bind($user->id, '+79990000'.str_pad($user->id, 3, '0', STR_PAD_LEFT));
        }
        $payload = ['publish_seats' => 3, 'departure' => today()->toDateString()] + $this->data();
        $this->actingAs($owner)->postJson('/roadai/trips', $payload)->assertUnprocessable();
        $payload['leave_time'] = '12:30';
        $url = $this->postJson('/roadai/trips', $payload)->assertCreated()->json('url');
        $this->actingAs($guest)->post($url.'/join')->assertRedirect();
        $this->actingAs($owner)->post($url.'/decide', [
            'member' => Member::firstOrFail()->id, 'status' => 'accepted',
        ])->assertRedirect();
        $this->travel(31)->minutes();
        $this->actingAs($other)->get('/roadai/drivers')->assertOk()->assertDontSee('Lexus');
        $this->postJson($url.'/join')->assertUnprocessable();
        $this->travel(1)->day();
        $this->actingAs($guest)->get($url)->assertOk()->assertSee('Отказаться от поездки');
        $this->post($url.'/withdraw')->assertRedirect();
        $this->assertNotNull(Member::firstOrFail()->withdrawn_at);
    }

    public function test_trip_lifecycle(): void
    {
        [$owner,$guest,$third] = User::factory()->count(3)->afterCreating(fn ($user) => PhoneCode::bind($user->id, '+79990000'.str_pad($user->id, 3, '0', STR_PAD_LEFT)))->create();
        $this->actingAs($owner)->postJson('/roadai/trips', $this->data())->assertCreated()->assertJsonPath('budget.total', 966737);
        $t = Trip::firstOrFail();
        $url = '/roadai/trips/'.$t->id;
        $this->assertSame('private', $t->status);
        $this->assertNull($t->share);
        $this->get($url)->assertOk()->assertSee('data-print-title', false);
        $this->get('/roadai?copy='.$t->id)->assertOk();
        $this->get('/roadai/people')->assertOk();
        $this->actingAs($guest)->get($url)->assertForbidden();
        $this->post($url.'/share', ['enable' => 1])->assertForbidden();
        $this->actingAs($owner)->post($url.'/share', ['enable' => 1])->assertRedirect();
        $share = route('ra.shared', $t->refresh()->share);
        $this->get($share)->assertOk()->assertSee('data-print-title', false)->assertDontSee('data-location-user', false);
        $this->post($url.'/share')->assertRedirect();
        $this->get($share)->assertNotFound();
        $this->post($url.'/publish', ['seats' => 1])->assertRedirect();
        $this->actingAs($guest)->get('/roadai/people')->assertOk();
        $this->post($url.'/join')->assertRedirect();
        $this->actingAs($third)->postJson($url.'/join')->assertUnprocessable()->assertJsonValidationErrors('seats');
        $decision = ['member' => Member::where('user_id', $guest->id)->first()->id, 'status' => 'accepted'];
        $this->post($url.'/decide', $decision)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk();
        $this->post($url.'/decide', $decision)->assertRedirect();
        // A legacy pending request must not overbook an already filled trip.
        $decision['member'] = $t->members()->create(['user_id' => $third->id, 'status' => 'pending'])->id;
        $this->postJson($url.'/decide', $decision)->assertUnprocessable();
        $this->assertSame(3, $t->refresh()->cost()['people']);
        $this->get('/roadai/account')->assertOk();
        $this->post($url.'/sos')->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Сигнал зарегистрирован');
        $this->actingAs($guest)->get($url)->assertOk()->assertDontSee('Сигнал зарегистрирован');
        $this->actingAs($third)->post($url.'/sos')->assertForbidden();
        $this->actingAs($owner)->post($url.'/close')->assertRedirect();
        $t->update(['departure' => today()->subDay()->toDateString()]);
        $this->actingAs($guest)->get($url)->assertOk();
        $review = ['target_id' => $owner->id, 'rating' => 5, 'comment' => 'Спасибо'];
        $this->post($url.'/review', $review)->assertForbidden();
        $this->post($url.'/complete')->assertForbidden();
        $this->actingAs($owner)->post($url.'/complete')->assertStatus(409);
        $this->post($url.'/start')->assertRedirect();
        $this->assertSame('in_progress', $t->fresh()->phase());
        $this->assertEqualsWithDelta(now()->timestamp, $t->fresh()->started_at->timestamp, 2);
        $this->assertSame($t->fresh()->started_at->utc()->toDateTimeString(), $t->fresh()->getRawOriginal('started_at'));
        $this->post($url.'/start')->assertStatus(409);
        $this->actingAs($guest)->post($url.'/withdraw')->assertStatus(409);
        $this->actingAs($owner)->post($url.'/complete')->assertRedirect();
        $this->assertNull($t->fresh()->completed_at);
        $this->assertSame('awaiting_confirmation', $t->fresh()->phase());
        $this->actingAs($guest)->get($url)->assertOk()->assertSee('Да, поездка состоялась');
        $this->post($url.'/review', $review)->assertForbidden();
        $this->actingAs($third)->post($url.'/arrival', ['decision' => 'confirmed'])->assertForbidden();
        $this->actingAs($guest)->post($url.'/arrival', ['decision' => 'confirmed'])->assertRedirect();
        $this->assertNotNull($t->fresh()->completed_at);
        $this->assertSame('confirmed', $t->fresh()->completion_method);
        $this->get($url)->assertOk()->assertSee('Оцените поездку');
        $this->actingAs($owner);
        $this->post($url.'/complete')->assertStatus(409);
        $this->actingAs($guest)->post($url.'/review', $review)->assertRedirect();
        $this->assertDatabaseCount('ra_reviews', 1);
    }

    private function lifecycleFixture(): array
    {
        [$owner, $guest, $other] = User::factory()->count(3)->afterCreating(fn ($u) => PhoneCode::bind($u->id, '+79990000'.str_pad($u->id, 3, '0', STR_PAD_LEFT)))->create();
        $this->actingAs($owner)->postJson('/roadai/trips', $this->data())->assertCreated();
        $trip = Trip::firstOrFail();
        $url = '/roadai/trips/'.$trip->id;
        $this->post($url.'/publish', ['seats' => 3])->assertRedirect();
        $this->post($url.'/start')->assertStatus(409);
        $trip->update(['departure' => today()->toDateString()]);
        foreach ([$guest, $other] as $user) {
            Member::create(['trip_id' => $trip->id, 'user_id' => $user->id, 'status' => 'accepted']);
        }
        $this->actingAs($owner)->post($url.'/start')->assertRedirect();
        $this->post($url.'/complete')->assertRedirect();

        return [$trip, $url, $owner, $guest, $other];
    }

    public function test_arrival_timeout_reminds_and_never_grants_unconfirmed_reviews(): void
    {
        [$trip, $url, $owner, $guest, $other] = $this->lifecycleFixture();
        $this->actingAs($guest)->post($url.'/arrival', ['decision' => 'confirmed'])->assertRedirect();
        $this->post($url.'/arrival', ['decision' => 'confirmed'])->assertStatus(409);
        $this->travel(25)->hours();
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertDatabaseCount('ra_trip_events', 3);
        $this->assertDatabaseHas('ra_inbox', ['user_id' => $other->id, 'kind' => 'arrival_reminder']);
        $this->assertSame(1, \App\RoadAI\Models\InboxItem::where('kind', 'arrival_reminder')->count());
        $this->assertNull($trip->fresh()->completed_at);
        $this->travel(24)->hours();
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertSame('timeout', $trip->fresh()->completion_method);
        $this->actingAs($other)->post($url.'/review', ['target_id' => $owner->id, 'rating' => 5])->assertForbidden();
        $this->actingAs($owner)->post($url.'/review', ['target_id' => $other->id, 'rating' => 5])->assertForbidden();
        $this->actingAs($guest)->post($url.'/review', ['target_id' => $owner->id, 'rating' => 5, 'tags' => ['Пунктуальность']])->assertRedirect();
        $this->assertSame(['Пунктуальность'], \App\Models\Review::firstOrFail()->tags);
    }

    public function test_open_sos_prevents_timeout_completion(): void
    {
        [$trip, $url, $owner, $guest] = $this->lifecycleFixture();
        $this->actingAs($guest)->post($url.'/sos')->assertRedirect();
        $this->travel(49)->hours();
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertNull($trip->fresh()->completed_at);
        $this->assertTrue(\App\RoadAI\Models\Conversation::where('user_id', $guest->id)->firstOrFail()->writable());
    }

    public function test_solo_trip_finishes_without_passenger_confirmation(): void
    {
        $owner = User::factory()->create();
        PhoneCode::bind($owner->id, '+79990000001');
        $this->actingAs($owner)->postJson('/roadai/trips', $this->data())->assertCreated();
        $trip = Trip::firstOrFail();
        $url = '/roadai/trips/'.$trip->id;
        $this->post($url.'/publish', ['seats' => 1])->assertRedirect();
        $trip->update(['departure' => today()->toDateString()]);
        $this->post($url.'/start')->assertRedirect();
        $this->post($url.'/complete')->assertRedirect();
        $this->assertSame('solo', $trip->fresh()->completion_method);
        $this->assertNotNull($trip->fresh()->completed_at);
        $this->assertDatabaseCount('ra_reviews', 0);
    }

    public function test_arrival_dispute_requires_moderation_and_preserves_privacy(): void
    {
        [$trip, $url, $owner, $guest, $other] = $this->lifecycleFixture();
        $this->actingAs($guest)->postJson($url.'/arrival', ['decision' => 'disputed'])->assertUnprocessable();
        $this->post($url.'/arrival', ['decision' => 'disputed', 'reason' => 'Не состоялась'])->assertRedirect();
        $member = Member::where('user_id', $guest->id)->firstOrFail();
        $this->assertNotSame('Не состоялась', $member->getRawOriginal('arrival_dispute_reason'));
        $this->assertSame('disputed', $trip->fresh()->phase());
        $this->actingAs($other)->post($url.'/arrival', ['decision' => 'confirmed'])->assertRedirect();
        $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('Не состоялась');
        $this->post($url.'/cancel')->assertStatus(409);
        $this->post('/admin/trips/'.$trip->id.'/arrival-resolution', ['member' => $member->id, 'decision' => 'confirmed'])->assertForbidden();
        $this->travel(49)->hours();
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertNull($trip->fresh()->completed_at);
        $staff = User::factory()->create();
        $this->actingAs($staff)->get('/roadai')->assertOk();
        Profile::whereKey($staff->id)->firstOrFail()->forceFill(['role' => 'admin'])->save();
        $secret = \App\RoadAI\Services\StaffTotp::enroll($staff->id, false);
        $version = \App\RoadAI\Services\StaffTotp::verify($staff->id, \App\RoadAI\Services\StaffTotp::code($secret, intdiv(now()->timestamp, 30)));
        $this->withSession(['staff_id' => $staff->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp])
            ->get('/admin')->assertOk()->assertSee('Не состоялась');
        $this->post('/admin/trips/'.$trip->id.'/arrival-resolution', ['member' => $member->id, 'decision' => 'not_travelled'])->assertRedirect();
        $this->assertSame('moderated', $trip->fresh()->completion_method);
        $trust = new \App\RoadAI\Services\Trust;
        $this->assertSame(0, $trust->card($guest)['completed']);
        $this->assertSame(1, $trust->card($other)['completed']);
        $this->assertDatabaseHas('ra_staff_audit', ['action' => 'arrival_resolved']);
        $this->assertNull($member->fresh()->arrival_confirmed_at);
        $this->actingAs($guest)->post($url.'/review', ['target_id' => $owner->id, 'rating' => 1])->assertForbidden();
    }

    public function test_ai_and_route_contracts(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        $points = $this->data()['points'];
        $payload = json_encode(['answer' => 'Поехали', 'points' => $points]);
        Http::fake([
            'ai.api.cloud.yandex.net/*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => $payload]]]]]),
            '*route/v1/*' => Http::response(['routes' => [['distance' => 344319, 'duration' => 17995, 'geometry' => ['coordinates' => [[65.534, 57.153], [60.605, 56.838]]]]]]),
            '*' => Http::response(['elements' => [['lat' => 57.153, 'lon' => 65.534, 'tags' => ['amenity' => 'fuel']]]]),
        ]);
        $this->postJson('/roadai/ai', ['prompt' => 'Урал'])->assertOk()->assertJsonPath('source', 'Alice AI');
        config(['roadai.yandex_ai_key' => null]);
        $this->postJson('/roadai/ai', ['prompt' => 'Выходные'])->assertOk()->assertJsonCount(0, 'points');
        $key = $this->postJson('/roadai/path', compact('points'))->assertOk()->json('key');
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'АЗС', 'section' => 0])->assertOk()->assertJsonPath('items.0.kind', 'АЗС');
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все', 'categories' => ['АЗС', 'Отели'], 'section' => 0])->assertOk()->assertJsonPath('items.0.kind', 'АЗС');
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все', 'categories' => ['Отели'], 'section' => 0])->assertOk()->assertJsonCount(0, 'items');
        $this->postJson('/roadai/places', ['key' => $key, 'category' => 'Все', 'categories' => ['invalid']])->assertUnprocessable();
        $this->postJson('/roadai/trips', ['key' => $key] + $this->data())->assertCreated();
        $this->assertDatabaseHas('ra_trips', ['meters' => 344319]);
        $this->actingAs(User::factory()->create())->postJson('/roadai/places', ['key' => $key, 'category' => 'АЗС', 'section' => 0])->assertUnprocessable();
    }

    public function test_yandex_assistant_returns_routes_and_conversation(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        $points = $this->data()['points'];
        $response = fn ($answer, $points) => ['result' => ['alternatives' => [['message' => ['text' => json_encode(compact('answer', 'points'))]]]]];
        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71]]),
            'ai.api.cloud.yandex.net/*' => Http::sequence()->push($response('Поехали', $points))->push($response('Обсудим, points: []', []))]);
        $this->postJson('/roadai/ai', ['prompt' => 'Урал'])->assertOk()->assertJsonPath('source', 'Alice AI')->assertJsonCount(2, 'points');
        $this->postJson('/roadai/ai', ['prompt' => 'Расскажи о себе'])->assertOk()->assertJsonPath('source', 'Alice AI')->assertJsonPath('answer', 'Обсудим')->assertJsonCount(0, 'points');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Api-Key fake-key') && $request['modelUri'] === 'gpt://fake-folder/aliceai-llm' && isset($request['jsonSchema']['schema']['properties']['points']));
    }

    public function test_assistant_preserves_route_for_confirmation_and_history(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        $points = $this->data()['points'];
        $response = fn ($answer, $points) => ['result' => ['alternatives' => [['message' => ['text' => json_encode(compact('answer', 'points'))]]]]];
        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71]]),
            'ai.api.cloud.yandex.net/*' => Http::sequence()->push($response('Предлагаю Екатеринбург', []))->push($response('Готово', $points))]);
        $this->postJson('/roadai/ai', ['prompt' => 'Куда на выходные?', 'weather' => false, 'lat' => 57.15, 'lon' => 65.53])->assertOk()->assertJsonCount(0, 'points');
        $this->postJson('/roadai/ai', ['prompt' => 'давай'])->assertOk()->assertJsonCount(2, 'points');
        $this->postJson('/roadai/ai', ['prompt' => 'давай'])->assertOk()->assertJsonCount(2, 'points');
        $requests = Http::recorded(fn ($request) => isset($request['modelUri']))->values();
        $this->assertCount(2, $requests);
        $context = json_decode($requests[0][0]['messages'][1]['text'], true);
        $this->assertEquals(57.15, $context['origin']['lat']);
        $this->assertEquals(-5, $context['weather']['Моё местоположение']['temp']);
        $messages = $requests[1][0]['messages'];
        $this->assertSame(['system', 'user', 'assistant', 'user'], array_column($messages, 'role'));
        $this->assertSame('Предлагаю Екатеринбург', $messages[2]['text']);
        $this->assertSame('давай', json_decode($messages[3]['text'], true)['prompt']);
        $this->postJson('/roadai/ai', ['prompt' => 'спасибо'])->assertOk();
        $this->postJson('/roadai/ai', ['prompt' => 'а обратно?', 'includeForecast' => false])
            ->assertOk()->assertJsonPath('points.0.name', $points[1]['name']);
        $this->get('/roadai/ai')->assertSee('data-ai-points', false)->assertSee('data-location-user', false)->assertDontSee('useWeather')->assertDontSee('skipLocation')->assertDontSee('id="locate"', false);
    }

    public function test_alice_receives_personal_context_and_verifies_destinations(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/roadai/ai')->assertOk();
        Profile::whereKey($user->id)->update(['city' => 'Тюмень', 'pace' => 'Спокойный', 'budget' => 15000, 'lodging' => 'Кемпинг', 'preferences_saved' => true, 'accessible' => true]);
        Car::create(['user_id' => $user->id, 'model' => 'Rio', 'fuel' => 'АИ-95', 'consumption' => 7]);
        \Illuminate\Support\Facades\Cache::put('vput:fuel:v1:tyumen', ['date' => today()->toDateString(), 'prices' => ['95' => 60.2]], 600);
        config(['roadai.ai_provider' => 'gemini', 'roadai.key' => 'obsolete', 'roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder', 'roadplaces.key' => null]);
        $result = ['answer' => 'Предлагаю поездку', 'destination' => 'Екатеринбург', 'points' => [['name' => 'Тюмень', 'lat' => 1, 'lon' => 2], ['name' => 'Екатеринбург', 'lat' => 3, 'lon' => 4]], 'alternatives' => [['destination' => 'Тобольск', 'reason' => 'Ближе']]];
        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71]]),
            'ai.api.cloud.yandex.net/*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => json_encode($result, JSON_UNESCAPED_UNICODE)]]]]])]);
        $this->postJson('/roadai/ai', ['prompt' => 'Маршрут на выходные', 'weather' => false])->assertOk()
            ->assertJsonPath('source', 'Alice AI')->assertJsonPath('points.0.lat', 57.153)
            ->assertJsonPath('points.1.lat', 56.838)->assertJsonPath('alternatives.0.destination', 'Тобольск');
        $requests = Http::recorded(fn ($request) => isset($request['modelUri']))->values();
        $this->assertCount(1, $requests);
        $ctx = json_decode($requests[0][0]['messages'][1]['text'], true);
        $this->assertSame('Спокойный', $ctx['profile']['pace']);
        $this->assertEquals(15000, $ctx['profile']['budget']);
        $this->assertTrue($ctx['profile']['preferences_saved']);
        $this->assertSame('Rio', $ctx['cars'][0]['model']);
        $this->assertEquals(60.2, $ctx['fuel_quote']['prices']['95']);
        $this->assertEquals(-5, $ctx['weather']['Тюмень']['temp']);
        $this->assertNotEmpty($ctx['season']);
        $this->get('/roadai/ai')->assertSee('Тобольск')->assertSee('data-ai-alternative', false);
    }

    public function test_assistant_only_accepts_valid_routes(): void
    {
        $decode = fn ($raw) => \App\RoadAI\Services\AssistantResponse::decode($raw, allowPlain: true);
        $this->assertSame(['answer' => 'Здравствуйте!', 'points' => []], $decode('Здравствуйте! points: []'));
        $this->assertSame(['answer' => 'Привет!', 'points' => []], $decode('{"answer":"Привет!","points":[]}'));
        $invalid = $this->data()['points'];
        $invalid[0]['lat'] = 91;
        $this->assertSame([], $decode(json_encode(['answer' => 'Маршрут', 'points' => $invalid]))['points']);
    }

    public function test_assistant_resolves_named_destination_and_offers_draft_when_missing(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder', 'roadplaces.key' => null]);
        $answer = fn ($destination) => ['result' => ['alternatives' => [['message' => ['text' => json_encode(['answer' => 'Предлагаю поездку', 'destination' => $destination, 'points' => []])]]]]];
        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71]]),
            'ai.api.cloud.yandex.net/*' => Http::sequence()->push($answer('Екатеринбург'))->push($answer('Неизвестный объект'))]);
        $payload = ['prompt' => 'Куда поехать на выходные?', 'weather' => false, 'lat' => 57.15, 'lon' => 65.53];
        $this->postJson('/roadai/ai', $payload)->assertOk()->assertJsonCount(2, 'points')->assertJsonPath('points.1.name', 'Екатеринбург');
        $this->postJson('/roadai/ai', $payload)->assertOk()->assertJsonCount(0, 'points')->assertJsonPath('routeDraft.1.name', 'Неизвестный объект')->assertJsonPath('routeDraft.1.lat', '');
        $this->get('/roadai/ai')->assertSee('уточнить точку');
    }

    public function test_assistant_verifies_natural_feature_with_reversed_catalog_name(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder', 'roadplaces.key' => 'fake-gis-key', 'roadplaces.daily' => 100]);
        Http::fake([
            'api.open-meteo.com/*' => Http::response([], 503),
            'ai.api.cloud.yandex.net/*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => '{"answer":"Поездка к озеру","destination":"Озеро Андреевское","points":[]}']]]]]),
            'https://catalog.api.2gis.com/*' => Http::response(['meta' => ['code' => 200], 'result' => ['items' => [
                ['name' => 'Андреевское озеро', 'id' => '123', 'type' => 'geo', 'point' => ['lat' => 57.02, 'lon' => 65.79]],
                ['name' => 'Андреевское', 'id' => '124', 'type' => 'adm_div', 'point' => ['lat' => 57.1, 'lon' => 65.7]],
            ]]]),
        ]);
        $this->postJson('/roadai/ai', ['prompt' => 'Куда поехать?', 'weather' => false, 'lat' => 57.15, 'lon' => 65.53])
            ->assertOk()->assertJsonCount(2, 'points')->assertJsonPath('points.1.name', 'Андреевское озеро')->assertJsonPath('points.1.lat', 57.02);
    }

    public function test_assistant_rejects_concurrent_requests_before_external_calls(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Http::fake();
        $lock = \Illuminate\Support\Facades\Cache::lock('vput:ai:request:'.$user->id, 180);
        $this->assertTrue($lock->get());
        try {
            $this->postJson('/roadai/ai', ['prompt' => 'Куда поехать?', 'weather' => true])->assertOk()->assertJsonPath('failure', 'busy');
            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_assistant_daily_limit_blocks_external_requests(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.ai_daily_limit' => 1, 'roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        Http::fake([
            'api.open-meteo.com/*' => Http::response(['current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71]]),
            'ai.api.cloud.yandex.net/*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => '{"answer":"Ответ","points":[]}']]]]])]);
        $this->postJson('/roadai/ai', ['prompt' => 'Расскажи о себе'])->assertOk();
        $before = Http::recorded()->count();
        $this->postJson('/roadai/ai', ['prompt' => 'Куда поехать на выходные?', 'weather' => true, 'lat' => 57.15, 'lon' => 65.53])->assertOk()->assertJsonPath('failure', 'daily_limit');
        Http::assertSentCount($before);
    }

    public function test_bad_ai_data_falls_back_and_invalid_coordinates_are_rejected(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => '{}']]]]])]);
        $this->postJson('/roadai/ai', ['prompt' => 'План'])->assertOk()->assertJsonCount(0, 'points')->assertJsonMissing(['source' => 'Alice AI']);
        $data = $this->data();
        $data['points'][0]['lat'] = 91;
        $this->postJson('/roadai/trips', $data)->assertUnprocessable();
        $this->assertDatabaseCount('ra_trips', 0);
    }

    public function test_road_section_and_ownership(): void
    {
        $line = array_map(fn ($i) => [0, $i / 10], range(0, 20));
        $segment = (new Places)->section(['line' => $line, 'meters' => 222400], 1);
        $this->assertEqualsWithDelta(50 / 111.2, $segment[0][1], 0.00001);
        $this->assertEqualsWithDelta(100 / 111.2, end($segment)[1], 0.00001);
        [$a,$b] = User::factory()->count(2)->create();
        $this->actingAs($a)->post('/roadai/cars', ['model' => 'Rio', 'fuel' => 'АИ-95', 'consumption' => 7])->assertRedirect();
        $car = Car::firstOrFail();
        $this->actingAs($b)->delete('/roadai/cars/'.$car->id)->assertForbidden();
        $this->postJson('/roadai/trips', ['car_id' => $car->id] + $this->data())->assertNotFound();
        $this->assertDatabaseCount('ra_trips', 0);
    }

    public function test_planner_publish_requires_phone_and_keeps_draft_option(): void
    {
        $driver = User::factory()->create();
        $this->actingAs($driver)->get('/roadai')->assertOk()
            ->assertDontSee('Места по пути')->assertDontSee('От старта к финишу')->assertSee('id="gisTools"', false)->assertSeeInOrder(['Сохранить для себя', 'Опубликовать'])
            ->assertSee('id="publishTrip"', false)->assertDontSee('Остановки по пути')
            ->assertSee('id="borderDialog"', false)->assertSee('id="borderAlert"', false)->assertSee('id="budgetDetails"', false)->assertSee('type="radio" name="ac"', false)
            ->assertDontSee('<select name="ac"', false);
        $this->postJson('/roadai/trips', ['publish_seats' => 3] + $this->data())->assertUnprocessable();
        $this->assertDatabaseCount('ra_trips', 0);
        PhoneCode::bind($driver->id, '+79990000123');
        $this->postJson('/roadai/trips', ['publish_seats' => 0] + $this->data())->assertUnprocessable();
        $this->postJson('/roadai/trips', ['publish_seats' => 3] + $this->data())->assertCreated();
        $this->assertDatabaseHas('ra_trips', ['user_id' => $driver->id, 'status' => 'open', 'seats' => 3]);
        $this->postJson('/roadai/trips', ['departure' => today()->addDays(2)->toDateString()] + $this->data())->assertCreated();
        $this->assertDatabaseHas('ra_trips', ['user_id' => $driver->id, 'status' => 'private', 'seats' => 0]);
    }

    public function test_driver_and_passenger_views(): void
    {
        [$driver,$passenger,$other] = User::factory()->count(3)->afterCreating(fn ($user) => PhoneCode::bind($user->id, '+79990000'.str_pad($user->id, 3, '0', STR_PAD_LEFT)))->create();
        $this->get('/')->assertOk()->assertSee('Планируйте маршруты, делите бензин и находите попутчиков')->assertHeader('X-Frame-Options', 'DENY');
        $this->actingAs($driver)->postJson('/roadai/trips', $this->data())->assertCreated();
        $trip = Trip::firstOrFail();
        $url = '/roadai/trips/'.$trip->id;
        $this->actingAs($passenger)->get('/roadai/drivers')->assertDontSee('Подать заявку');
        $this->actingAs($driver)->post($url.'/publish', ['seats' => 1])->assertRedirect();
        $this->get('/roadai/drivers')->assertDontSee('Подать заявку');
        $this->actingAs($passenger)->get('/roadai/drivers?'.http_build_query(['from' => 'Тюмень', 'to' => 'Екатеринбург', 'date' => $trip->departure]))->assertOk()->assertSee('Подать заявку')->assertDontSee($driver->email);
        $this->get('/roadai/drivers?seats=2')->assertDontSee('Подать заявку');
        $this->get('/roadai/drivers?'.http_build_query(['from' => 'Екатеринбург']))->assertDontSee('Подать заявку');
        $this->post($url.'/join')->assertRedirect();
        $this->get('/roadai/drivers')->assertSee('Отозвать заявку');
        $this->actingAs($other)->post($url.'/withdraw')->assertForbidden();
        $this->actingAs($passenger)->post($url.'/withdraw')->assertRedirect();
        $this->post($url.'/join')->assertRedirect();
        $this->actingAs($driver)->get('/roadai/people')->assertSee('Принять')->assertSee($passenger->name);
        $this->post($url.'/decide', ['member' => Member::firstOrFail()->id, 'status' => 'accepted'])->assertRedirect();
        $this->actingAs($other)->get('/roadai/drivers')->assertDontSee('Подать заявку');
        $this->actingAs($passenger)->get('/roadai/account')->assertSee('Вы в поездке');
        $member = Member::firstOrFail();
        $this->post($url.'/withdraw')->assertRedirect();
        $this->assertNotNull($member->fresh()->withdrawn_at);
        $this->assertSame('declined', $member->fresh()->status);
        $this->assertCount(0, $trip->fresh()->accepted());
    }

    public function test_chat_and_permissions(): void
    {
        [$user,$other] = User::factory()->count(2)->create();
        $this->actingAs($user);
        config(['roadai.yandex_ai_key' => 'fake-key', 'roadai.yandex_ai_folder' => 'fake-folder']);
        Http::fake(['*' => Http::response(['result' => ['alternatives' => [['message' => ['text' => json_encode(['answer' => 'Обычный ответ', 'points' => []])]]]]])]);
        $this->postJson('/roadai/ai', ['prompt' => 'Привет, как дела?'])->assertOk()->assertJsonCount(0, 'points')->assertJsonMissing(['source' => 'Alice AI']);
        Http::assertNothingSent();
        $this->postJson('/roadai/ai', ['prompt' => 'Как выбрать отель?'])->assertJsonPath('answer', 'Обычный ответ')->assertJsonCount(0, 'points');
        $this->get('/roadai/ai')->assertSee('Как выбрать отель');
        $this->actingAs($other)->get('/roadai/ai')->assertDontSee('Как выбрать отель');
        $this->actingAs($user)->post('/roadai/ai/clear')->assertRedirect();
        $this->get('/roadai/ai')->assertDontSee('Как выбрать отель');
        $this->post('/roadai/account/name', ['name' => 'Олег', 'surname' => 'Лесков', 'role' => 'admin'])->assertRedirect();
        $this->assertSame('Олег Лесков', $user->fresh()->name);
        $this->get('/roadai/admin')->assertForbidden();
        $this->postJson('/roadai/account/password', ['current_password' => 'wrong', 'password' => 'newpassword5', 'password_confirmation' => 'newpassword5'])->assertUnprocessable();
        $this->postJson('/roadai/trips', $this->data())->assertCreated();
        Profile::whereKey($other->id)->update(['role' => 'admin']);
        $this->actingAs($other)->get('/roadai/trips/'.Trip::firstOrFail()->id)->assertForbidden();
        $secret = \App\RoadAI\Services\StaffTotp::enroll($other->id, false);
        $version = \App\RoadAI\Services\StaffTotp::verify($other->id, \App\RoadAI\Services\StaffTotp::code($secret, intdiv(now()->timestamp, 30)));
        $this->assertNotNull($version);
        $this->withSession(['staff_id' => $other->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp])->postJson('/roadai/admin/'.$user->id, ['role' => 'admin'])->assertUnprocessable();
    }

    public function test_club_lifecycle()
    {
        [$a,$b] = User::factory()->count(2)->create();
        $this->actingAs($a)->postJson('/roadai/trips', $this->data() + ['pets' => 'Можно с животными', 'leave_time' => '11:23', 'driver_note' => 'У вокзала'])->assertCreated();
        $t = Trip::firstOrFail();
        $url = '/roadai/trips/'.$t->id;
        $this->postJson($url.'/publish', ['seats' => 2])->assertUnprocessable();
        foreach ([$a, $b] as $u) {
            Identity::create(['user_id' => $u->id])->forceFill(['verified_at' => now()])->save();
        }
        $this->post($url.'/publish', ['seats' => 2])->assertRedirect();
        $this->actingAs($b)->get('/')->assertOk()->assertSee('Можно с животными')->assertSee('11:23')->assertSee('У вокзала');
        $person = '/roadai/traveller/'.$a->id;
        $this->post($person, ['action' => 'report', 'reason' => 'Проверить'])->assertRedirect();
        $this->assertDatabaseCount('ra_reports', 1);
        $this->post($person, ['action' => 'block'])->assertRedirect();
        $this->post($url.'/join')->assertForbidden();
        $this->get('/roadai/drivers')->assertDontSee('У вокзала');
        $this->post($person, ['action' => 'unblock'])->assertRedirect();
        $this->post($url.'/join', ['passenger_note' => 'С рюкзаком'])->assertRedirect();
        $this->post($url.'/cancel')->assertForbidden();
        $this->actingAs($a)->get('/roadai/account?side=in')->assertOk()->assertSee('С рюкзаком');
        $this->post($url.'/decide', ['member' => Member::firstOrFail()->id, 'status' => 'accepted'])->assertRedirect();
        $this->post($url.'/cancel')->assertRedirect();
        $this->assertDatabaseHas('ra_inbox', ['user_id' => $b->id, 'kind' => 'cancelled']);
        $this->actingAs($b)->get('/roadai/account?as=passenger&state=cancelled')->assertOk()->assertSee('Отменена');
    }
}
