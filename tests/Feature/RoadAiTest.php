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

    public function test_road_quotes_follow_their_own_geometry_and_currency(): void
    {
        config(['navigation.gis_enabled' => true, 'navigation.gis_key' => 'fake', 'navigation.gis_daily_limit' => 20]);
        $row = fn ($lon, $currency) => [
            'total_distance' => 1200, 'total_duration' => 180,
            'total_payments' => [['currency' => $currency, 'cost' => 125.75]],
            'maneuvers' => [['outcoming_path' => ['geometry' => [['selection' => "LINESTRING(65.53 57.15,$lon 57.16)"]]]]],
        ];
        Http::fake(['routing.api.2gis.com/*' => Http::response(['status' => 'OK', 'result' => [
            $row(65.54, 'RUB'), $row(65.55, 'KZT'),
        ]])]);
        $routes = app(\App\RoadAI\Services\RoadNetwork::class)->options([
            ['lat'=>57.15, 'lon'=>65.53, 'name'=>'А'], ['lat'=>57.16, 'lon'=>65.54, 'name'=>'Б'],
        ]);
        $this->assertSame(125.75, $routes[0]['toll_rub']);
        $this->assertNull($routes[1]['toll_rub']);
        Http::assertSent(fn ($request) => $request['need_payment_info'] === true);
    }

    public function test_building_keeps_hours_and_floor_when_optional_fields_are_denied(): void
    {
        config(['roadplaces.key' => 'test', 'roadplaces.daily' => 100]);
        Http::fakeSequence()->push([], 403)->push(['meta'=>['code'=>200], 'result'=>['items'=>[[
            'id'=>'123', 'name'=>'Кафе', 'type'=>'branch', 'address_comment'=>'2 этаж',
            'schedule'=>['Mon'=>['working_hours'=>[['from'=>'09:00','to'=>'18:00']]]],
        ]]]]);
        $items = app(\App\RoadAI\Services\TwoGis::class)->mapItems(['action'=>'building','id'=>'1234','lat'=>57.15,'lon'=>65.53]);
        $this->assertSame('2 этаж', $items[0]['location_hint']);
        $this->assertSame(['Пн · 09:00–18:00'], $items[0]['hours']);
        Http::assertSent(fn ($r) => str_contains($r['fields'], 'items.schedule') && !str_contains($r['fields'], 'items.description'));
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
        $this->actingAs($third)->post($url.'/join')->assertRedirect();
        $decision = ['member' => Member::where('user_id', $guest->id)->first()->id, 'status' => 'accepted'];
        $this->post($url.'/decide', $decision)->assertForbidden();
        $this->actingAs($owner)->get($url)->assertOk();
        $this->post($url.'/decide', $decision)->assertRedirect();
        $decision['member'] = Member::where('user_id', $third->id)->first()->id;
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
        $this->assertDatabaseHas('ra_staff_audit', ['action' => 'arrival_resolved']);
        $this->assertNull($member->fresh()->arrival_confirmed_at);
        $this->actingAs($guest)->post($url.'/review', ['target_id' => $owner->id, 'rating' => 1])->assertForbidden();
    }

    public function test_chat_search_filters_live_rides_and_remembers_corrections(): void
    {
        [$driver,$passenger]=User::factory()->count(2)->create();
        PhoneCode::bind($driver->id,'+79991112244');
        $data=array_replace($this->data(),['crew'=>1,'night'=>0,'food'=>0,'toll'=>0,'publish_seats'=>3]);
        $this->actingAs($driver)->postJson('/roadai/trips',$data)->assertCreated();
        $trip=Trip::firstOrFail();
        $this->actingAs($passenger);
        $ask=fn($prompt)=>$this->postJson('/roadai/ai',compact('prompt'))->assertOk();
        $ask('Хочу завтра утром из Тюмени в Екатеринбург, нас трое, с нами собака, не дороже 500 рублей с человека и чтобы водитель не курил')
            ->assertJsonPath('filters.seats',3)->assertJsonPath('filters.max_price',500)
            ->assertJsonPath('filters.amenities',['pets','smoke'])->assertJsonPath('filters.depart.0','morning')
            ->assertJsonCount(1,'rides')->assertJsonPath('rides.0.total',$trip->prospectiveGroup(3));
        $ask('А подешевле?')->assertJsonPath('filters.sort','price')->assertJsonPath('filters.seats',3);
        $ask('А если нас теперь четверо?')->assertJsonPath('filters.seats',4)->assertJsonCount(0,'rides');
        $ask('Нас двое, без лимита')->assertJsonCount(1,'rides')->assertJsonMissingPath('filters.max_price');
        $trip->update(['status'=>'private']);
        $ask('Повтори поиск')->assertJsonCount(0,'rides');
        $this->post('/roadai/ai/clear')->assertRedirect();
        $ask('Найди поездку')->assertJsonMissingPath('filters')->assertJsonMissingPath('rides');
        Http::assertNothingSent();
    }

    public function test_chat_route_edits_use_own_car_real_distance_and_split(): void
    {
        $user=User::factory()->create();
        $this->actingAs($user);
        $car=Car::create(['user_id'=>$user->id,'model'=>'Rio','fuel'=>'АИ-95','consumption'=>8]);
        Car::create(['user_id'=>User::factory()->create()->id,'model'=>'PrivateCar','fuel'=>'АИ-95','consumption'=>8]);
        \Illuminate\Support\Facades\Cache::put('vput:fuel:v1:tyumen',['date'=>today()->toDateString(),'prices'=>['95'=>60]],600);
        $network=$this->mock(\App\RoadAI\Services\RoadNetwork::class);
        $network->shouldReceive('options')->twice()->andReturn([['meters'=>300000]],[['meters'=>450000]]);
        $this->postJson('/roadai/ai',['prompt'=>'Посчитай бензин из Тюмени в Екатеринбург на троих'])
            ->assertOk()->assertJsonPath('settings.vehicle',$car->id)->assertJsonPath('settings.crew',3)
            ->assertJsonPath('answer',fn($s)=>str_contains($s,'480,00 ₽') && !str_contains($s,'PrivateCar'));
        // Opening the same route from the chat must not consume another provider request.
        $this->postJson('/roadai/path',['points'=>$this->data()['points']])->assertOk()->assertJsonPath('meters',300000);
        $this->postJson('/roadai/ai',['prompt'=>'А если нас четверо?'])->assertOk()
            ->assertJsonPath('answer',fn($s)=>str_contains($s,'360,00 ₽'));
        $this->postJson('/roadai/ai',['prompt'=>'Давай через Тобольск без платных дорог'])->assertOk()
            ->assertJsonPath('points.1.name','Тобольск')->assertJsonPath('points.2.name','Екатеринбург')
            ->assertJsonPath('settings.avoid',true)->assertJsonPath('settings.crew',4);
        $this->get('/roadai/ai')->assertOk()->assertSee('data-settings',false);
    }

    public function test_chat_can_fill_missing_destination_and_clear_previous_constraints(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key'=>null]);
        $ask=fn($prompt)=>$this->postJson('/roadai/ai',compact('prompt'))->assertOk();
        $ask('Найди поездку из Тюмени в пятницу утром, с собакой')->assertJsonMissingPath('rides');
        $ask('Екатеринбург')->assertJsonPath('filters.to','Екатеринбург')->assertJsonPath('filters.amenities.0','pets')
            ->assertJsonPath('filters.date',today(config('roadclub.zone'))->next('Friday')->toDateString());
        $ask('В любое время, без собаки, любая дата')->assertJsonMissingPath('filters.amenities')
            ->assertJsonMissingPath('filters.depart')->assertJsonMissingPath('filters.date');
        $ask('Нас двое, до 1500 рублей за всех')->assertJsonMissingPath('rides');
        $ask('До 750 рублей с человека')->assertJsonPath('filters.max_price',750)->assertJsonPath('filters.seats',2);
        Http::assertNothingSent();
    }

    public function test_model_suggests_only_filters_and_never_ride_cards(): void
    {
        $this->actingAs(User::factory()->create());
        config(['roadai.yandex_ai_key'=>'fake','roadai.yandex_ai_folder'=>'fake']);
        $result=['answer'=>'Выдуманная поездка','points'=>[],'ride_search'=>['enabled'=>true,'from'=>'Тюмень','to'=>'Екатеринбург',
            'seats'=>2,'amenities'=>['ac','unknown'],'url'=>'https://example.test','driver_id'=>99]];
        Http::fake(['ai.api.cloud.yandex.net/*'=>Http::response(['result'=>['alternatives'=>[['message'=>['text'=>json_encode($result)]]]]])]);
        $this->postJson('/roadai/ai',['prompt'=>'Кто захватит меня с другом до соседнего города?'])->assertOk()
            ->assertJsonPath('filters.seats',2)->assertJsonPath('filters.amenities',['ac'])->assertJsonMissingPath('filters.url')
            ->assertJsonMissingPath('filters.driver_id')->assertJsonCount(0,'rides')->assertDontSee('Выдуманная поездка');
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
        $this->postJson('/roadai/ai', ['prompt' => 'Построй маршрут из Тюмени в Екатеринбург'])->assertOk()->assertJsonPath('source', 'Alice AI');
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
        $this->postJson('/roadai/ai', ['prompt' => 'Построй маршрут из Тюмени в Екатеринбург'])->assertOk()->assertJsonPath('source', 'Alice AI')->assertJsonCount(2, 'points');
        $this->postJson('/roadai/ai', ['prompt' => 'Расскажи о себе'])->assertOk()->assertJsonPath('source', 'Alice AI')->assertJsonPath('answer', 'Обсудим')->assertJsonCount(0, 'points');
        Http::assertSent(fn ($request) => isset($request['modelUri']) &&
            data_get(json_decode($request['messages'][1]['text'], true), 'requested_route.1.name') === 'Екатеринбург');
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
        $context = json_decode($requests[1][0]['messages'][1]['text'], true);
        $this->assertSame('Предлагаю Екатеринбург', $context['history'][0]['answer']);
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
        $this->postJson('/roadai/trips', $this->data())->assertCreated();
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
    public function test_group_capacity_respects_direction_and_reuses_vacated_seats(): void
    {
        [$driver,$a,$b] = User::factory()->count(3)->afterCreating(fn ($u) => PhoneCode::bind($u->id, '+79990000'.str_pad($u->id, 3, '0', STR_PAD_LEFT)))->create();
        $data = $this->data();
        array_splice($data['points'],1,0,[['name'=>'Камышлов','lat'=>56.85,'lon'=>62.71]]);
        $url = $this->actingAs($driver)->postJson('/roadai/trips',$data+['publish_seats'=>2])->assertCreated()->json('url');
        $trip = Trip::firstOrFail();
        $this->actingAs($a)->get($url)->assertOk()->assertSee('Количество мест');
        $this->post($url.'/join',['seats_count'=>2,'dropoff'=>1])->assertRedirect();
        $m = Member::firstOrFail();
        $this->assertNull($m->agreed_price);
        $this->actingAs($driver)->post($url.'/decide',['member'=>$m->id,'status'=>'accepted'])->assertRedirect();
        $this->actingAs($b)->postJson($url.'/join')->assertStatus(409);
        $this->postJson($url.'/join',['pickup'=>1,'dropoff'=>1])->assertStatus(422);
        $this->assertSame(0,$trip->freeSeats());
        $this->assertSame(2,$trip->freeSeats(1,2));
        $filters = ['from'=>'Камышлов','to'=>'Екатеринбург','seats'=>2,'max_price'=>10000];
        $this->get('/roadai/drivers?'.http_build_query($filters))->assertOk()->assertSee('Ваш участок');
        $this->assertFalse(\App\RoadAI\Services\RideSearch::query(['from'=>'Екатеринбург','to'=>'Камышлов'],$b->id)->exists());
        $this->post($url.'/join',['seats_count'=>2,'pickup'=>1])->assertRedirect();
    }

    public function test_departure_is_local_and_closing_recruitment_does_not_finish_trip(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-24 08:00:00','Asia/Yekaterinburg'));
        $driver=User::factory()->create();
        PhoneCode::bind($driver->id,'+79991112233');
        $data=array_replace($this->data(),['departure'=>'2026-12-24','leave_time'=>'07:00','publish_seats'=>2,'departure_timezone'=>'Asia/Yekaterinburg']);
        $this->actingAs($driver)->postJson('/roadai/trips',$data)->assertUnprocessable();
        $data['departure_timezone']='Europe/Moscow';
        $this->postJson('/roadai/trips',$data)->assertCreated();
        $this->assertTrue(Trip::upcoming()->exists());
        $this->travel(61)->minutes();
        $this->assertFalse(Trip::upcoming()->exists());
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertDatabaseHas('ra_trips',['status'=>'closed','completed_at'=>null]);
        $this->assertSame(1,\App\RoadAI\Models\InboxItem::where('kind','depart_due')->count());
    }

    public function test_saved_search_private_places_and_group_decisions(): void
    {
        [$driver,$passenger,$other]=User::factory()->count(3)->afterCreating(fn ($u)=>PhoneCode::bind($u->id,'+79990000'.str_pad($u->id,3,'0',STR_PAD_LEFT)))->create();
        $this->actingAs($passenger)->post('/roadai/subscriptions',['from'=>'Тюмень','seats'=>2])->assertRedirect();
        $this->postJson('/roadai/saved',['kind'=>'place','name'=>'Привал','lat'=>57,'lon'=>65])->assertOk();
        $place=\DB::table('ra_saved')->where('kind','place')->value('id');
        $this->get('/roadai/saved')->assertOk()->assertSee('Привал');
        $this->get('/roadai?place='.$place)->assertOk();
        $this->actingAs($other)->delete('/roadai/saved/'.$place)->assertNotFound();
        $this->get('/roadai?place='.$place)->assertNotFound();
        $this->actingAs($driver)->postJson('/roadai/trips',$this->data()+['publish_seats'=>2])->assertCreated();
        $url='/roadai/trips/'.Trip::firstOrFail()->id;
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->artisan('vput:finalize-trips')->assertExitCode(0);
        $this->assertSame(1,\DB::table('ra_inbox')->where(['user_id'=>$passenger->id,'kind'=>'match'])->count());
        $this->actingAs($driver)->get('/roadai/traveller/'.$passenger->id)->assertOk()->assertSee('Пригласить в поездку');
        $this->post($url.'/invite',['person'=>$passenger->id])->assertRedirect();
        $this->post($url.'/invite',['person'=>$passenger->id])->assertRedirect();
        $this->assertSame(1,\DB::table('ra_inbox')->where('kind','invitation')->count());
        $this->assertDatabaseCount('ra_members',0);
        $this->actingAs($passenger)->get('/roadai/traveller/'.$driver->id)->assertOk();
        $this->post($url.'/join')->assertRedirect();
        $this->get($url.'/group')->assertForbidden();
        $this->actingAs($driver)->post($url.'/decide',['member'=>Member::firstOrFail()->id,'status'=>'accepted'])->assertRedirect();
        $this->actingAs($passenger)->post($url.'/group',['kind'=>'expense','body'=>'Парковка','amount'=>200])->assertRedirect();
        $decision=$url.'/group/'.\DB::table('ra_proposals')->value('id');
        $this->post($decision,['action'=>'vote'])->assertRedirect();
        $this->post($decision,['action'=>'approved'])->assertForbidden();
        $this->actingAs($other)->get($url.'/group')->assertForbidden();
        $this->actingAs($driver)->post($decision,['action'=>'approved'])->assertRedirect();
        $this->get($url.'/group')->assertOk()->assertSee('Парковка')->assertSee('200 ₽');
    }
    public function test_only_equal_shares_including_driver_are_allowed(): void
    {
        [$driver,$passenger]=User::factory()->count(2)->afterCreating(fn ($u)=>PhoneCode::bind($u->id,'+79990000'.str_pad($u->id,3,'0',STR_PAD_LEFT)))->create();
        $data = $this->data();
        $forbidden = ['fixed_rubles'=>1000,'seat_price'=>100000,'by_distance'=>1,'agreed_price'=>100000];
        $this->actingAs($driver)->postJson('/roadai/trips',$data+$forbidden)->assertJsonValidationErrors(array_keys($forbidden));
        $url = $this->postJson('/roadai/trips',$data)->assertCreated()->json('url');
        $trip = Trip::firstOrFail();
        $this->postJson(route('ra.publish',$trip),['seats'=>2]+$forbidden)->assertJsonValidationErrors(array_keys($forbidden));
        $this->post(route('ra.publish',$trip),['seats'=>2])->assertRedirect();
        $trip->forceFill(['seat_price'=>99999999,'by_distance'=>true])->save();
        $quote = $trip->prospectiveGroup(2);
        $this->actingAs($passenger)->post($url.'/join',['seats_count'=>2])->assertRedirect();
        $m = Member::firstOrFail();
        $this->actingAs($driver)->post($url.'/decide',['member'=>$m->id,'status'=>'accepted'])->assertRedirect();
        $trip->refresh();
        $cost = $trip->cost();
        $this->assertSame($quote, $trip->groupShare($m->refresh()));
        $this->assertSame($cost['total'], array_sum(array_slice($cost['shares'],0,$trip->crew)) + $quote);
        $this->assertLessThanOrEqual(1, max($cost['shares'])-min($cost['shares']));
    }

    public function test_car_limits_apply_to_publishing_only_owned_car(): void
    {
        [$driver,$other]=User::factory()->count(2)->create();
        PhoneCode::bind($driver->id,'+79991112244');
        $car=Car::create(['user_id'=>$driver->id,'model'=>'Rio','fuel'=>'АИ-95','consumption'=>7]);
        $path=route('ra.car.limits',$car);
        $limits=['tank_capacity'=>45,'fuel_reserve'=>8,'passenger_capacity'=>4];
        $this->actingAs($other)->postJson($path,$limits)->assertForbidden();
        $this->actingAs($driver)->postJson($path,['fuel_reserve'=>45]+$limits)->assertUnprocessable();
        $this->postJson($path,$limits)->assertOk();
        $this->get(route('ra.plan',['vehicle'=>$car->id]))->assertOk()->assertSee('data-capacity="4"',false);
        $data=$this->data()+['car_id'=>$car->id];
        $this->postJson('/roadai/trips',$data+['publish_seats'=>4])->assertUnprocessable();
        $this->postJson('/roadai/trips',$data)->assertCreated();
        $this->postJson(route('ra.publish',Trip::firstOrFail()),['seats'=>4])->assertUnprocessable();
        $this->post(route('ra.publish',Trip::firstOrFail()),['seats'=>3])->assertRedirect();
    }
}
