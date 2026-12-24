<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Profile;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Models\Identity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoadWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        $a = User::factory()->create(['password' => Hash::make('sample-password')]);
        Profile::create(['user_id' => $a->id])->forceFill(['role' => 'admin'])->save();

        return $a;
    }

    private function otp(User $user): string
    {
        $secret = \App\RoadAI\Services\StaffTotp::enroll($user->id, false);
        return \App\RoadAI\Services\StaffTotp::code($secret, intdiv(now()->timestamp, 30));
    }

    private function staffSession(User $user): array
    {
        $version = \App\RoadAI\Services\StaffTotp::verify($user->id, $this->otp($user));
        return ['staff_id' => $user->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp];
    }

    private function ride($user)
    {
        $t = Trip::create(['user_id' => $user->id, 'status' => 'open', 'vehicle' => 'Rio', 'fuel' => 'АИ-95', 'meters' => 10000, 'minutes' => 25, 'source' => 'OSRM', 'crew' => 2, 'seats' => 1, 'departure' => today()->addDay()->toDateString()]);

        return $t;
    }

    public function test_admin_gate_and_role_revocation()
    {
        $this->get('/admin/login')->assertOk()->assertDontSee('name="otp"', false);
        $this->get('/admin')->assertRedirect(route('staff.login'));
        $u = User::factory()->create(['password' => Hash::make('sample-password')]);
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'sample-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($u)->get('/admin')->assertForbidden();
        $a = $this->admin();
        $this->actingAs($a)->get('/admin')->assertRedirect(route('staff.login'));
        $this->otp($a); // A previously enrolled administrator can also sign in by password.
        $this->post('/admin/login', ['email' => $a->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->get('/admin')->assertRedirect(route('staff.login'));
        $this->post('/admin/login', ['email' => $a->email, 'password' => 'sample-password'])->assertRedirect(route('staff.home'));
        $this->get('/admin?q='.urlencode($u->email))->assertOk()->assertSee($u->email)->assertSee('Регистрации');
        $this->post('/admin/users/'.$a->id.'/block', ['blocked' => 1])->assertForbidden();
        $this->post('/admin/users/'.$u->id.'/block', ['blocked' => 1])->assertRedirect();
        Profile::whereKey($a->id)->update(['role' => 'user']);
        $this->get('/admin')->assertForbidden();
        $this->actingAs($u)->get('/roadai')->assertForbidden();
        $this->assertGuest();
        $this->post('/roadai/login', ['email' => $u->email, 'password' => 'sample-password'])->assertSessionHasErrorsIn('login', 'email');
    }

    public function test_password_session_expires_and_cannot_replace_required_totp(): void
    {
        $admin = $this->admin();
        $credentials = ['email' => $admin->email, 'password' => 'sample-password'];
        $this->post('/admin/login', $credentials)->assertRedirect(route('staff.home'));
        $this->get('/admin')->assertOk();
        config(['roadai.staff_totp' => true]);
        $this->get('/admin')->assertRedirect(route('staff.login'));
        $this->get('/admin/login')->assertSee('name="otp"', false);
        $this->post('/admin/login', $credentials)->assertSessionHasErrors('otp');
        config(['roadai.staff_totp' => false]);
        $this->travel(9)->hours();
        $this->get('/admin')->assertRedirect(route('staff.login'));
    }

    public function test_console_admin_grant_preserves_separate_login(): void
    {
        $user = User::factory()->create(['password' => Hash::make('sample-password')]);
        config(['roadai.staff_totp' => true]);
        $this->artisan('vput:admin', ['user_id' => $user->id])
            ->expectsConfirmation('Назначить пользователю №'.$user->id.' права администратора?', 'yes')
            ->assertExitCode(0);
        $this->assertDatabaseHas('ra_profiles', ['user_id' => $user->id, 'role' => 'admin']);
        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('aria-label="Администрирование"', false);
        $this->get('/admin')->assertRedirect(route('staff.login'));
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'sample-password', 'otp' => $this->otp($user)])->assertRedirect(route('staff.home'));
        $this->get('/admin')->assertOk();
    }

    public function test_staff_filters_and_private_navigation(): void
    {
        $admin = $this->admin();
        $driver = User::factory()->create(['name' => 'Маршрутный Водитель']);
        $passenger = User::factory()->create(['name' => 'Пассажир Проверка']);
        $trip = $this->ride($driver);
        Member::create(['trip_id' => $trip->id, 'user_id' => $passenger->id, 'status' => 'pending']);
        $this->actingAs($admin)->withSession($this->staffSession($admin))
            ->get('/admin?trip_q='.urlencode('Маршрутный').'&request_state=pending&role_filter=user')
            ->assertOk()->assertSee('Заявки пассажиров')->assertSee('Пассажир Проверка')->assertSee('Маршрутный Водитель');
        $this->get('/admin?request_state=accepted')->assertOk()->assertSee('Нет заявок');
        $this->get('/roadai')->assertOk()->assertDontSee('Участок для поиска')->assertDontSee('Места по пути')->assertDontSee('По всей дороге')->assertSee('placeDialogScroll')->assertSee('placeDialogFooter');
        $this->get('/roadai/account')->assertOk()->assertDontSee('Админ-панель →');
    }

    public function test_fuel_quotes_use_dated_source_and_cache(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-19 12:00:00'));
        Cache::forget('vput:fuel:v1:tyumen');
        Cache::forget('vput:fuel:v1:tyumen:checked');
        Http::fake(['https://wherefuel.ru/city/*' => Http::response('', 404), 'https://wherefuel.ru/news/ceny/tyumen' => Http::response('<html><body><p>Данные проверены 19 декабря 2026.</p><table><tr><th>Марка</th><th>Средняя</th></tr><tr><td>АИ-92</td><td>61,23 ₽</td></tr><tr><td>АИ-95</td><td>65,40 ₽</td></tr></table></body></html>')]);
        $this->getJson('/fuel-prices?region=tyumen')->assertOk()->assertJsonPath('date', '2026-12-19')->assertJsonPath('prices.92', 61.23)->assertJsonMissingPath('prices.98');
        $this->getJson('/fuel-prices?region=tyumen')->assertOk()->assertJsonPath('prices.95', 65.4);
        Http::assertSentCount(2);
        $this->getJson('/fuel-prices?region=../../invalid')->assertUnprocessable();
        $this->travelBack();
    }

    public function test_city_fuel_uses_per_litre_average_and_ignores_minimum(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-25 12:00:00'));
        Http::fake(['https://wherefuel.ru/city/*' => Http::response('<html><body><p>Последняя проверка цен — 24 декабря 2026.</p>
            <table><tr><th>Топливо</th><th>Мин.</th><th>Средняя, ₽/л</th></tr>
            <tr><th><a>АИ-100</a></th><td>57.40</td><td>90.79</td></tr></table></body></html>')]);
        $this->getJson('/fuel-prices?region=moskva')->assertOk()->assertJsonPath('prices.100', 90.79);
        Http::assertSentCount(1);
        $this->travelBack();
    }

    public function test_fuel_unavailable_never_uses_invented_price(): void
    {
        Cache::forget('vput:fuel:v1:perm');
        Cache::forget('vput:fuel:v1:perm:checked');
        Http::fake(['https://wherefuel.ru/city/*' => Http::response('', 503), 'https://wherefuel.ru/news/ceny/perm' => Http::response('unavailable', 503)]);
        $this->getJson('/fuel-prices?region=perm')->assertOk()->assertJsonPath('date', null)->assertJsonCount(0, 'prices');
    }

    public function test_mockup_search_filters_and_requests_are_backed_by_real_data(): void
    {
        $driver = User::factory()->create(['name' => 'Водитель Проверка']);
        $passenger = User::factory()->create();
        $trip = $this->ride($driver);
        $trip->update(['leave_time' => '09:00', 'conditions' => ['smoke' => 'Не курить', 'ac' => 'Есть кондиционер']]);
        $trip->points()->create(['name' => 'Тюмень', 'lat' => 57, 'lon' => 65, 'position' => 0]);
        $trip->points()->create(['name' => 'Казань', 'lat' => 55, 'lon' => 49, 'position' => 1]);
        $trip->estimate()->create(['consumption' => 7, 'factor' => 1, 'price' => 6000, 'days' => 1, 'rooms' => 1, 'nights' => 0, 'night' => 0, 'food' => 0, 'extra' => 0, 'toll' => 0]);
        $this->actingAs($passenger);
        $this->get('/roadai/drivers?'.http_build_query(['depart' => ['morning'], 'amenities' => ['smoke'], 'max_price' => 100]))->assertOk()->assertSee('Водитель Проверка');
        $this->get('/roadai/drivers?'.http_build_query(['depart' => ['day']]))->assertOk()->assertDontSee('Водитель Проверка');
        $this->get('/roadai/drivers?max_price=1')->assertOk()->assertDontSee('Водитель Проверка');
        $this->get('/roadai/drivers?verified=1')->assertOk()->assertDontSee('Водитель Проверка');
        $this->getJson('/roadai/drivers?amenities[]=invalid')->assertUnprocessable();
        $member = Member::create(['trip_id' => $trip->id, 'user_id' => $passenger->id, 'status' => 'pending']);
        $this->get('/roadai/people?side=out')->assertOk()->assertSee('Водитель Проверка')->assertSee('Исходящие (я пассажир)');
        $this->get('/roadai/chats/'.$member->id)->assertOk()->assertSee('Напишите сообщение…');
        $this->actingAs($driver)->get('/roadai/people')->assertOk()->assertSee('Принять')->assertSee('Отклонить');
    }

    public function test_unknown_toll_is_not_displayed_as_zero_and_survives_copy(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $payload = [
            'points' => [['name' => 'Тюмень', 'lat' => 57, 'lon' => 65], ['name' => 'Казань', 'lat' => 55, 'lon' => 49]],
            'departure' => today()->addDay()->toDateString(), 'leave_time' => '09:00',
            'km' => 1000, 'minutes' => 600, 'vehicle' => 'Rio', 'fuel' => 'АИ-95',
            'crew' => 2, 'consumption' => 7, 'factor' => 1, 'price' => 60,
            'days' => 1, 'rooms' => 1, 'nights' => 0, 'night' => 0, 'food' => 0, 'extra' => 0,
            'toll' => 0, 'toll_known' => false,
        ];
        foreach (config('roadclub.options') as $key => $option) {
            $payload[$key] = $option[1][0];
        }
        $url = $this->postJson('/roadai/trips', $payload)->assertCreated()->json('url');
        $trip = Trip::where('user_id', $user->id)->latest('id')->firstOrFail();
        $this->assertFalse($trip->tollKnown());
        $this->get($url)->assertOk()->assertSee('Бюджет без платных дорог')->assertSee('Не учтены')->assertDontSee('Платный участок ·');
        $this->get('/roadai?copy='.$trip->id)->assertOk()->assertSee('toll_known&quot;:false', false);
        $trip->update(['navigation' => [
            'provider' => 'TomTom', 'asof' => now()->toIso8601String(), 'delay' => 3,
            'segments' => [['type' => 'toll', 'from' => 298, 'to' => 419.8]],
            'toll_known' => false,
        ]]);
        $this->get($url)->assertOk()->assertSee('На маршруте есть платные участки')->assertDontSee('298–419.8');

        $payload['toll_known'] = true;
        $url = $this->postJson('/roadai/trips', $payload)->assertCreated()->json('url');
        $this->get($url)->assertOk()->assertSee('Бюджет поездки')->assertDontSee('Не учтены');
    }

    public function test_moderation_and_sos()
    {
        $a = $this->admin();
        $u = User::factory()->create();
        $trip = $this->ride($u);
        $url = '/roadai/trips/'.$trip->id.'/sos';
        $this->actingAs(User::factory()->create())->post($url)->assertForbidden();
        $this->actingAs($u)->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();
        $this->assertDatabaseCount('ra_distress', 1);
        $path = '/admin/trips/'.$trip->id;
        $this->post($path.'/hide')->assertForbidden();
        $this->actingAs($a)->withSession($this->staffSession($a))->post($path.'/hide')->assertRedirect();
        $this->assertSame('closed', $trip->fresh()->status);
        $this->deleteJson($path, ['current_password' => 'sample-password'])->assertStatus(409);
        $this->post('/admin/alerts/'.DB::table('ra_distress')->value('id'))->assertRedirect();
        $this->deleteJson($path, ['current_password' => 'wrong'])->assertUnprocessable();
        $this->delete($path, ['current_password' => 'sample-password'])->assertRedirect();
        $this->assertDatabaseMissing('ra_trips', ['id' => $trip->id]);
    }

    public function test_repeat_city_is_rejected_before_provider()
    {
        Http::fake();
        $user = User::factory()->create();
        $this->actingAs($user);
        $points = [['name' => 'Тюмень', 'lat' => 57, 'lon' => 65], ['name' => ' тЮМЕНЬ ', 'lat' => 58, 'lon' => 66]];
        foreach (['path', 'trips'] as $url) {
            $this->postJson('/roadai/'.$url, compact('points'))->assertJsonValidationErrors('points');
        }
        $points[1] = ['name' => 'Дубль', 'lat' => 57, 'lon' => 65];
        $this->postJson('/roadai/path', compact('points'))->assertJsonValidationErrors('points');
        $this->getJson('/roadai/drivers?'.http_build_query(['from' => 'Тюмень', 'to' => 'тюмень']))->assertJsonValidationErrors('to');
        Http::assertNothingSent();
        $this->assertDatabaseCount('ra_trips', 0);
        $trip = $this->ride($user);
        foreach ($points as $i => $point) {
            $trip->points()->create($point + ['position' => $i]);
        }
        $this->assertSame('Маршрут требует уточнения', $trip->title());
    }

    public function test_registration_fields_and_budget_errors()
    {
        $this->post('/roadai/register', ['name' => '123', 'surname' => '!!'])->assertSessionHasErrorsIn('register', ['name', 'surname']);
        $this->actingAs(User::factory()->create())->postJson('/roadai/trips', ['price' => -1, 'days' => 0, 'departure' => '2026-99-99', 'ac' => 'x'])->assertJsonValidationErrors(['price', 'days', 'departure', 'ac', 'leave_time']);
        $this->postJson('/roadai/profile', ['budget' => -1])->assertJsonValidationErrors(['budget', 'city']);
        $this->get('/roadai')->assertDontSee('Lexus IS 250')->assertSee('Авто и бюджет');
    }

    public function test_avatar_mime_size_and_removal()
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $url = '/roadai/account/edit';
        $this->post($url, ['picture' => UploadedFile::fake()->createWithContent('wrong.jpg', 'no')])->assertSessionHasErrors('picture');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');
        $this->post($url, ['picture' => UploadedFile::fake()->createWithContent('big.png', $png)->size(3073)])->assertSessionHasErrors('picture');
        $this->post($url, ['picture' => UploadedFile::fake()->createWithContent('image.png', $png)->size(3072)])->assertRedirect();
        $path = Identity::mine()->photo;
        $this->assertNotNull($path);
        $this->assertStringEndsWith('.png', $path);
        Storage::disk('local')->assertExists($path);
        $avatar = route('ra.avatar', auth()->user());
        $this->get('/')->assertOk()->assertSee('class="headerAvatar"', false)->assertSee($avatar);
        $this->get($avatar)->assertOk();
        $this->post($url, ['remove_photo' => 1])->assertRedirect();
        Storage::disk('local')->assertMissing($path);
        $this->get('/')->assertOk()->assertDontSee('class="headerAvatar"', false);
    }

    public function test_branded_errors()
    {
        config(['app.debug' => false]);
        $this->get('/missing-ux')->assertNotFound()->assertSee('Здесь нет страницы');
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden()->assertSee('Доступ ограничен');
        $this->view('errors.500')->assertSee('Сервис временно недоступен');
    }
    public function test_report_assignment_and_resolution_are_audited(): void
    {
        $staff=$this->admin();
        [$author,$target]=User::factory()->count(2)->create();
        $this->actingAs($author)->post(route('ra.safety',$target),['action'=>'report','reason'=>'Рекламная рассылка'])->assertRedirect();
        $id=DB::table('ra_reports')->value('id');
        $this->actingAs($staff)->withSession($this->staffSession($staff))->post(route('staff.assign',$id),['urgent'=>1])->assertRedirect();
        $this->get(route('staff.home'))->assertOk()->assertSee('Рекламная рассылка')->assertSee('Срочно');
        $this->post(route('ra.moderate'),['id'=>$id,'kind'=>'report','decision'=>'resolved','outcome'=>'confirmed'])->assertRedirect();
        $this->assertDatabaseHas('ra_reports',['id'=>$id,'assigned_to'=>$staff->id,'urgent'=>1,'outcome'=>'confirmed']);
        $this->assertDatabaseHas('ra_staff_audit',['action'=>'report_assigned','target_id'=>$id]);
    }
    public function test_overdue_cancellation_needs_staff_password_and_no_open_sos(): void
    {
        $staff=$this->admin();
        $session=$this->staffSession($staff);
        $owner=User::factory()->create();
        $trip=$this->ride($owner);
        $path=route('staff.cancel-overdue',$trip);
        $data=['current_password'=>'sample-password','reason'=>'no_departure'];
        $this->actingAs($staff)->withSession($session)->postJson($path,$data)->assertStatus(409);
        $trip->update(['departure'=>today()->subDays(5)->toDateString()]);
        $this->actingAs($owner)->post(route('ra.signal',$trip))->assertRedirect();
        $this->postJson($path,$data)->assertForbidden();
        $this->actingAs($staff)->withSession($session)->postJson($path,$data)->assertStatus(409);
        $this->post('/admin/alerts/'.DB::table('ra_distress')->value('id'))->assertRedirect();
        $this->postJson($path,['current_password'=>'wrong']+$data)->assertUnprocessable();
        $this->post($path,$data)->assertRedirect();
        $this->assertNotNull($trip->fresh()->cancelled_at);
        $this->assertDatabaseHas('ra_staff_audit',['action'=>'cancel_overdue','target_id'=>$trip->id]);
    }
}
