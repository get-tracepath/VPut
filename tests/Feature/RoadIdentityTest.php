<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class RoadIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_independent_consents_before_account_creation(): void
    {
        Http::fake();
        $this->postJson('/roadai/sms', ['phone' => '+79991234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('personal_data');
        Http::assertNothingSent();
        $this->post('/roadai/register', [])->assertSessionHasErrorsIn('register', ['personal_data', 'terms']);
        $this->post('/roadai/register', ['personal_data' => '1', 'terms' => '0'])
            ->assertSessionHasErrorsIn('register', 'terms');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_public_documents_and_response_protection(): void
    {
        foreach (['/privacy', '/terms', '/cookies', '/consent'] as $url) {
            $this->get($url)->assertOk()->assertHeader('Cross-Origin-Resource-Policy', 'same-origin')
                ->assertHeader('X-Frame-Options', 'DENY')->assertSee('Владелец сервиса');
        }
        $this->get('/roadai/register')->assertSee('name="personal_data"', false)->assertSee('name="terms"', false);
        $this->get('/missing-document')->assertNotFound()->assertSee('Вы свернули не туда');
        $this->postJson('/roadai/sms', ['__proto__' => []])->assertUnprocessable()->assertJsonValidationErrors('query');
    }

    public function test_registration_and_login(): void
    {
        $password = bin2hex(random_bytes(12));
        $data = ['name' => 'Мария', 'surname' => 'Соколова', 'email' => 'maria@example.test', 'password' => $password, 'password_confirmation' => $password];
        $this->get('/roadai/login')->assertOk()->assertSee('Забыли пароль');
        config(['roadclub.sms' => 'smsru', 'roadclub.sms_key' => 'fake']);
        $data['phone'] = '+79991234567';
        $data['personal_data'] = $data['terms'] = '1';
        Http::fake(function ($req) use (&$data) {
            preg_match('/[0-9]{6}/', $req['msg'], $matches);
            $data['otp'] = $matches[0];

            return Http::response(['sms' => ['79991234567' => ['status' => 'OK']]]);
        });
        $this->postJson('/roadai/sms', ['phone' => $data['phone'], 'personal_data' => 1])->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/roadai/register', $data)->assertRedirect(route('ra.account', ['setup' => 1]));
        $this->assertSame('Мария Соколова', auth()->user()->name);
        $this->assertAuthenticated();
        $this->assertNotNull(auth()->user()->personal_data_consent_at);
        $this->assertNotNull(auth()->user()->terms_accepted_at);
        $this->assertSame(config('vput_legal.version'), auth()->user()->legal_version);
        $this->post('/roadai/logout')->assertRedirect();
        $this->post('/roadai/register', $data)->assertSessionHasErrorsIn('register', 'email');
        $this->get('/roadai/login')->assertSee('Эта почта уже зарегистрирована')->assertDontSee($password);
        $this->post('/roadai/login', ['email' => $data['email'], 'password' => 'wrong'])->assertSessionHasErrorsIn('login', 'email');
        $this->get('/roadai/login')->assertSee('Почта или пароль не подошли');
        $this->post('/roadai/login', $data)->assertRedirect(route('ra.account'));
        $this->get('/roadai/account')->assertOk();
    }

    public function test_reset_flow(): void
    {
        $user = User::factory()->create();
        config(['mail.default' => 'array', 'app.url' => 'http://localhost:8001']);
        $this->get('/roadai/forgot-password')->assertOk();
        $this->post('/roadai/forgot-password', ['email' => $user->email])->assertSessionHas('ok');
        $notice = session('ok');
        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('http://localhost:8001/roadai/reset-password/', $messages->first()->getOriginalMessage()->getTextBody());
        $this->post('/roadai/forgot-password', ['email' => 'nobody@example.test'])->assertSessionHas('ok', $notice);
        $token = Password::broker('users')->createToken($user);
        $this->get('/roadai/reset-password/'.$token)->assertOk()->assertSee('Новый пароль')->assertHeader('Referrer-Policy', 'no-referrer');
        $pw = bin2hex(random_bytes(15));
        $data = ['email' => $user->email, 'token' => $token, 'password' => $pw, 'password_confirmation' => $pw];
        $this->post('/roadai/reset-password', ['password_confirmation' => 'x'] + $data)->assertSessionHasErrorsIn('reset', 'password');
        $this->post('/roadai/reset-password', $data)->assertRedirect(route('ra.login'));
        $this->assertTrue(Hash::check($pw, $user->fresh()->password));
        $this->post('/roadai/reset-password', $data)->assertSessionHasErrorsIn('forgot', 'email');
    }
}
