<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\RoadAI\Models\Identity;
use App\RoadAI\Services\Frontiers;
use App\RoadAI\Services\PhoneCode;
use App\RoadAI\Services\TripWeather;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RoadClubTest extends TestCase
{
    use RefreshDatabase;

    public function test_cabinet_avatar_is_independent_of_profile_fields()
    {
        $user = User::factory()->create(['name' => 'Иван Иванов']);
        $this->actingAs($user)->get('/roadai/account')->assertOk()
            ->assertSee('Изменить фотографию профиля')->assertSee('Уведомления и SOS')
            ->assertDontSee('Запросить проверку')->assertDontSee('Водительское удостоверение');
        Identity::mine()->update(['birthday' => '1990-01-01', 'gender' => 'Мужской']);
        Profile::whereKey($user->id)->update(['bio' => 'Люблю путешествия']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->post('/roadai/account/avatar', [])->assertSessionHasErrorsIn('avatar', 'picture');
        $file = \Illuminate\Http\UploadedFile::fake()->image('avatar.png', 80, 80);
        $this->post('/roadai/account/avatar', ['picture' => $file])->assertRedirect(route('ra.account').'#profile');
        $identity = Identity::mine();
        $path = $identity->photo;
        $this->assertNotNull($path);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($path);
        $this->assertSame('1990-01-01', $identity->birthday->format('Y-m-d'));
        $this->assertSame('Мужской', $identity->gender);
        $this->assertSame('Иван Иванов', $user->fresh()->name);
        $this->assertSame('Люблю путешествия', Profile::find($user->id)->bio);
        $this->post('/roadai/account/avatar', ['remove_photo' => 1])->assertRedirect();
        $this->assertNull(Identity::mine()->photo);
        \Illuminate\Support\Facades\Storage::disk('local')->assertMissing($path);
        $this->assertSame('Люблю путешествия', Profile::find($user->id)->bio);
    }

    public function test_registration_requires_otp()
    {
        $this->post('/roadai/register', ['personal_data' => 1, 'terms' => 1, 'email' => 'm@example.test', 'password' => 'secret-secret', 'password_confirmation' => 'secret-secret', 'name' => 'Иван', 'surname' => 'Иванов', 'phone' => '+79990001234'])->assertSessionHasErrorsIn('register', 'otp');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_otp_is_bound_and_consumed()
    {
        config(['roadclub.sms' => 'smsru', 'roadclub.sms_key' => 'fake']);
        Http::fake(function ($req) use (&$code) {
            preg_match('/[0-9]{6}/', $req['msg'], $m);
            $code = $m[0];

            return Http::response(['sms' => [$req['to'] => ['status' => 'OK']]]);
        });
        $phone = PhoneCode::normalize('8 (999) 000-12-34');
        $this->assertSame('+79990001234', $phone);
        PhoneCode::issue($phone);
        $this->assertFalse(PhoneCode::valid('+79990001231', $code));
        $this->assertFalse(PhoneCode::valid($phone, '000000'));
        $this->assertTrue(PhoneCode::valid($phone, $code));
        $this->assertFalse(PhoneCode::valid($phone, $code));
    }

    public function test_moderation_and_email()
    {
        [$a,$b] = User::factory()->count(2)->create();
        $url = URL::temporarySignedRoute('ra.confirm', now()->addMinutes(30), ['id' => $a->id, 'hash' => hash('sha256', $a->email)]);
        $this->actingAs($b)->get($url)->assertForbidden();
        $this->actingAs($a)->get($url)->assertRedirect();
        $this->assertSame($a->email, Identity::mine()->verified_email);
        $this->post('/roadai/account/document', ['kind' => 'license'])->assertSessionHasErrors('phone');
        Identity::mine()->forceFill(['verified_at' => now(), 'birthday' => '1990-01-01', 'photo' => 'example.jpg'])->save();
        $this->post('/roadai/account/document', ['kind' => 'license'])->assertRedirect();
        $this->post('/roadai/account/document', ['kind' => 'passport'])->assertSessionHasErrors('kind');
        $payload = ['kind' => 'license', 'id' => $a->id, 'decision' => 'approved'];
        $this->post('/roadai/moderation', $payload)->assertForbidden();
        $this->actingAs($b)->get('/roadai/traveller/'.$a->id)->assertOk();
        Profile::whereKey($b->id)->update(['role' => 'admin']);
        $secret = \App\RoadAI\Services\StaffTotp::enroll($b->id, false);
        $version = \App\RoadAI\Services\StaffTotp::verify($b->id, \App\RoadAI\Services\StaffTotp::code($secret, intdiv(now()->timestamp, 30)));
        $this->withSession(['staff_id' => $b->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp])->get('/roadai/admin')->assertOk()->assertSee('Оригинал сверен');
        $this->post('/roadai/moderation', ['kind' => 'passport'] + $payload)->assertSessionHasErrors('kind');
        $this->post('/roadai/moderation', $payload)->assertRedirect();
        $this->assertSame('approved', Identity::find($a->id)->license);
        $this->actingAs($a)->post('/roadai/account/edit', ['birthday' => '1992-03-01'])->assertRedirect();
        $this->assertSame('none', Identity::mine()->license);
    }

    public function test_route_returns_to_same_country()
    {
        $this->assertNotEmpty(Frontiers::check([[51.1, 14], [51.1, 16], [51.3, 14]]));
        $this->assertSame([], Frontiers::check([[57.15, 65.53], [56.83, 60.6]]));
        $this->assertNull(Frontiers::check([]));
    }

    public function test_weather_and_origin()
    {
        Http::fake(fn ($req) => Http::response(['current' => ['time' => time(), 'temperature_2m' => $req['latitude'] > 43.6 ? -7 : 6, 'weather_code' => 0]]));
        $w = new TripWeather;
        $ctx = $w->context(['lat' => 57.1412, 'lon' => 65.456], 'Москва', 'хочу в горы');
        $this->assertEquals(57.14, $ctx['origin']['lat']);
        $a = $w->enrich(['points' => [], 'answer' => 'Поездка'], $ctx);
        $this->assertStringContainsString('Сочи · +6', $a['answer']);
        $this->assertStringContainsString('Красная Поляна · -7', $a['answer']);
    }

    public function test_forecast_is_dated_and_explicit_start_overrides_geolocation()
    {
        Http::fake(fn () => Http::response([
            'current' => ['time' => time(), 'temperature_2m' => -5, 'weather_code' => 71],
            'utc_offset_seconds' => 18000,
            'daily' => ['time' => [strtotime('2026-12-22 19:00 UTC')], 'temperature_2m_min' => [-10], 'temperature_2m_max' => [-3], 'precipitation_probability_max' => [80], 'weather_code' => [71]],
        ]));
        $ctx = (new TripWeather)->context(['lat' => 57.14, 'lon' => 65.45], 'Тюмень', 'Хочу из Москвы в Казань на 3 дня', true);
        $this->assertSame('Москва', $ctx['origin']['name']);
        $this->assertSame('2026-12-23', $ctx['weather']['Казань']['forecast'][0]['date']);
        $this->assertEquals(-10, $ctx['weather']['Казань']['forecast'][0]['min_c']);
        $this->assertEquals(80, $ctx['weather']['Казань']['forecast'][0]['precipitation_probability']);
    }

    public function test_stale_weather()
    {
        Http::fake(['*' => Http::response(['current' => ['time' => time() - 86400, 'temperature_2m' => 16]])]);
        $this->assertNull((new TripWeather)->current(['lat' => 50, 'lon' => 10]));
    }

    public function test_private_contact_and_notification_options()
    {
        $u = User::factory()->create();
        $this->actingAs($u)->post('/roadai/account/settings', ['contact_name' => 'Марина', 'contact_number' => '+79990001200', 'events' => 1])->assertSessionHasNoErrors();
        $i = Identity::mine();
        $this->assertSame('Марина', $i->contact['name']);
        $this->assertStringNotContainsString('79990001200', $i->getRawOriginal('contact'));
        $this->assertFalse($i->reviews);
        $this->assertTrue($i->events);
        $this->actingAs(User::factory()->create())->get('/roadai/traveller/'.$u->id)->assertOk()->assertDontSee('79990001200');
    }

    public function test_sms_failure_does_not_authorize_registration()
    {
        config(['roadclub.sms' => 'smsru', 'roadclub.sms_key' => 'fake']);
        Http::fake(['*' => Http::response([], 503)]);
        $this->postJson('/roadai/sms', ['phone' => '+79990002222', 'personal_data' => 1])->assertUnprocessable();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_mountain_question_with_live_context_and_no_alice()
    {
        config(['roadai.yandex_ai_key' => null]);
        Http::fake(fn ($req) => Http::response(['current' => ['time' => time(), 'temperature_2m' => $req['latitude'] > 43.6 ? -7 : 6, 'weather_code' => 0]]));
        $this->actingAs(User::factory()->create())->postJson('/roadai/ai', ['weather' => true, 'lat' => 57.142, 'lon' => 65.452, 'prompt' => 'Хочу в горы'])->assertOk()->assertJsonPath('points.0.lat', 57.14)->assertJsonPath('points.1.name', 'Красная Поляна')->assertJsonPath('answer', fn ($s) => str_contains($s, 'Сочи теплее') && str_contains($s, '+6'));
    }
}
