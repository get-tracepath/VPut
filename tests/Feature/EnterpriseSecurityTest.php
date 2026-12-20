<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\RoadAI\Services\ApiQuota;
use App\RoadAI\Services\StaffTotp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EnterpriseSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_totp_rfc_vector_replay_and_rotation(): void
    {
        $this->assertSame('287082', StaffTotp::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
        $user = User::factory()->create();
        $secret = StaffTotp::enroll($user->id, false);
        $this->assertNotSame($secret, DB::table('ra_staff_totp')->where('user_id', $user->id)->value('secret'));
        $code = StaffTotp::code($secret, intdiv(now()->timestamp, 30));
        $version = StaffTotp::verify($user->id, $code);
        $this->assertNotNull($version);
        $this->assertNull(StaffTotp::verify($user->id, $code));
        $this->withSession(['staff_id' => $user->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp]);
        $this->assertTrue(StaffTotp::authorized($user->id));
        StaffTotp::enroll($user->id, true);
        $this->assertFalse(StaffTotp::authorized($user->id));
    }

    public function test_global_quota_and_protected_profile(): void
    {
        $user = User::factory()->create();
        $profile = Profile::create(['user_id' => $user->id, 'role' => 'admin']);
        $this->assertSame('user', $profile->fresh()->role);
        $this->assertTrue(ApiQuota::reserve('ai', 1));
        $this->assertFalse(ApiQuota::reserve('ai', 1));
        $this->assertTrue(ApiQuota::reserve('2gis', 1));
        ApiQuota::tokens('ai', 100);
        $this->assertDatabaseHas('ra_api_usage', ['service' => 'ai', 'requests' => 1, 'tokens' => 100]);
    }

    public function test_2gis_cache_reuses_response_without_spending_another_request(): void
    {
        config(['roadplaces.key' => 'fake-gis', 'roadplaces.daily' => 1, 'roadplaces.cache_seconds' => 60]);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['meta' => ['code' => 200], 'result' => ['items' => []]])]);
        $gis = app(\App\RoadAI\Services\TwoGis::class);
        $point = ['action' => 'search', 'q' => 'АЗС', 'lat' => 57.15, 'lon' => 65.53];
        $this->assertSame([], $gis->mapItems($point));
        $this->assertSame([], $gis->mapItems($point));
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertDatabaseHas('ra_api_usage', ['service' => '2gis', 'requests' => 1]);
    }

    public function test_trusted_proxy_configuration(): void
    {
        config(['trustedproxy.proxies' => ['10.0.0.2']]);
        $middleware = new \Illuminate\Http\Middleware\TrustProxies;
        foreach (['10.0.0.2' => true, '10.0.0.3' => false] as $remote => $trusted) {
            $request = \Illuminate\Http\Request::create('/', 'GET', [], [], [], [
                'REMOTE_ADDR' => $remote, 'HTTP_X_FORWARDED_FOR' => '203.0.113.1', 'HTTP_X_FORWARDED_PROTO' => 'https',
            ]);
            $middleware->handle($request, function ($r) use ($trusted, $remote) {
                $this->assertSame($trusted, $r->isSecure());
                $this->assertSame($trusted ? '203.0.113.1' : $remote, $r->ip());
            });
        }
    }

    public function test_old_car_photo_sanitizer_preview_and_apply(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        $file = \Illuminate\Http\UploadedFile::fake()->image('old.jpg', 10, 10);
        $old = $file->store('road-cars', 'local');
        $car = \App\Models\Car::create(['user_id' => User::factory()->create()->id, 'model' => 'Rio', 'fuel' => 'АИ-95', 'consumption' => 7, 'image_path' => $old]);
        $this->artisan('vput:sanitize-car-photos')->assertExitCode(0);
        $this->assertSame($old, $car->fresh()->image_path);
        $disk->assertExists($old);
        $this->artisan('vput:sanitize-car-photos', ['--apply' => true])->expectsConfirmation('Перекодировать старые фотографии и заменить оригиналы?', 'yes')->assertExitCode(0);
        $this->assertStringStartsWith('road-cars/sanitized/', $car->fresh()->image_path);
        $disk->assertExists($car->fresh()->image_path);
        $disk->assertMissing($old);
    }

    public function test_account_closure_requires_password_and_removes_login_identity(): void
    {
        $user = User::factory()->create(['password' => 'sample-password']);
        $this->actingAs($user)->get('/roadai/account')->assertOk();
        $this->deleteJson('/roadai/account', ['current_password' => 'wrong', 'confirm_delete' => 1])->assertUnprocessable();
        $this->delete('/roadai/account', ['current_password' => 'sample-password', 'confirm_delete' => 1])->assertRedirect(route('ra.home'));
        $this->assertGuest();
        $this->assertNotSame($user->email, $user->fresh()->email);
        $this->assertNotNull(Profile::findOrFail($user->id)->suspended_at);
        $this->assertDatabaseMissing('ra_identities', ['user_id' => $user->id]);
    }
}
