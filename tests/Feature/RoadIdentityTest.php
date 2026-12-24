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

    public function test_registration_and_login(): void
    {
        $password = bin2hex(random_bytes(12));
        $data = ['name' => 'Мария', 'surname' => 'Соколова', 'email' => 'maria@example.test', 'password' => $password, 'password_confirmation' => $password];
        $this->get('/roadai/login')->assertOk()->assertSee('Забыли пароль');
        config(['roadclub.sms' => 'smsru', 'roadclub.sms_key' => 'fake']);
        $data['phone'] = '+79991234567';
        Http::fake(function ($req) use (&$data) {
            preg_match('/[0-9]{6}/', $req['msg'], $matches);
            $data['otp'] = $matches[0];

            return Http::response(['sms' => ['79991234567' => ['status' => 'OK']]]);
        });
        $this->postJson('/roadai/sms', ['phone' => $data['phone']])->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post('/roadai/register', $data)->assertSessionHasErrorsIn('register','consent');
        $this->assertDatabaseCount('ra_consents', 0);
        $data['consent'] = 1;
        $this->post('/roadai/register', $data)->assertRedirect(route('ra.account', ['setup' => 1]));
        $this->assertSame('Мария Соколова', auth()->user()->name);
        $this->assertAuthenticated();
        $this->assertDatabaseHas('ra_consents', ['user_id'=>auth()->id(),'source'=>'register','version'=>'1.0']);
        $this->post('/roadai/logout')->assertRedirect();
        $this->post('/roadai/register', $data)->assertSessionHasErrorsIn('register', 'email');
        $this->get('/roadai/login')->assertSee('Эта почта уже зарегистрирована')->assertDontSee($password);
        $this->post('/roadai/login', ['email' => $data['email'], 'password' => 'wrong'])->assertSessionHasErrorsIn('login', 'email');
        $this->get('/roadai/login')->assertSee('Почта или пароль не подошли');
        $this->post('/roadai/login', $data)->assertRedirect(route('ra.account'));
        $this->get('/roadai/account')->assertOk();
    }

    public function test_existing_account_requires_explicit_consent_once(): void
    {
        $user = User::factory()->create(['password'=>Hash::make('sample-password')]);
        $this->post('/roadai/login', ['email'=>$user->email,'password'=>'sample-password'])->assertRedirect();
        $this->get('/roadai/account')->assertRedirect(route('ra.consent'));
        $this->postJson('/roadai/ai',['prompt'=>'Привет'])->assertForbidden();
        $this->postJson('/roadai/consent')->assertJsonValidationErrors('consent');
        $this->assertDatabaseCount('ra_consents',0);
        $this->post('/roadai/consent',['consent'=>1])->assertRedirect(route('ra.account'));
        $this->post('/roadai/consent',['consent'=>1])->assertRedirect();
        $this->assertDatabaseCount('ra_consents',1);
        $this->assertDatabaseHas('ra_consents',['user_id'=>$user->id,'source'=>'login']);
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

