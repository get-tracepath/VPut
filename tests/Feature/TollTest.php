<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\User;
use App\RoadAI\Services\LocalTolls;
use App\RoadAI\Services\StaffTotp;
use App\RoadAI\Services\TollMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TollTest extends TestCase
{
    use RefreshDatabase;

    private function path(): array
    {
        return DB::table('toll_points')->orderBy('id')->get()->map(fn ($p) => [(float) $p->lat, (float) $p->lon])->all();
    }

    private function quote(array $line, string $date = '2026-12-29 12:00', int $category = 1, string $payment = 'cash'): array
    {
        return app(LocalTolls::class)->quote(['line' => $line, 'minutes' => 44, 'provider' => 'OSRM'], CarbonImmutable::parse($date, 'Europe/Moscow'), $category, $payment);
    }

    public function test_direction_through_fare_holiday_and_transponder(): void
    {
        $path = $this->path();
        $this->assertSame(1008, DB::table('toll_tariffs')->count());
        $this->assertSame(1130, $this->quote($path)['rub']);
        $this->assertSame(1500, $this->quote($path, '2026-12-30 12:00')['rub']);
        $this->assertSame(1260, $this->quote(array_reverse($path), '2026-12-30 12:00')['rub']);
        $this->assertSame(1500, $this->quote($path, '2027-01-03 00:30')['rub']);
        $leg = array_slice($path, 0, 2);
        $this->assertSame(55, $this->quote($leg, '2027-01-03 01:00', 1, 'm11')['rub']);
        $this->assertSame(540, $this->quote($leg, '2027-01-11 06:00')['rub']);
        $this->assertSame(1020, $this->quote($leg, '2026-12-29 12:00', 3)['rub']);
        $this->assertNull($this->quote($leg, '2027-01-03 12:00', 1, 'ev')['rub']);
        $this->assertNull($this->quote($leg, '2028-01-03 12:00')['rub']);
        $this->assertNull($this->quote([$leg[0], $leg[0]])['rub']);
        $this->assertTrue($this->quote([...$path, [59, 32]])['partial']);
    }

    public function test_monitor_blocks_changed_schedule(): void
    {
        Http::fake(['m11-neva.ru/*' => Http::response('<a href="/new.pdf"><h2>Действующие тарифы</h2></a>')]);
        $this->assertSame('changed', app(TollMonitor::class)->check());
        $this->assertNull($this->quote($this->path())['rub']);
    }

    public function test_admin_gate_and_manual_section(): void
    {
        $this->actingAs($user = User::factory()->create());
        $this->get('/roadai/account')->assertOk();
        $this->get('/admin/tolls')->assertForbidden();
        $this->post('/admin/tolls', [])->assertForbidden();
        Profile::whereKey($user->id)->update(['role' => 'admin']);
        $secret = StaffTotp::enroll($user->id, false);
        $version = StaffTotp::verify($user->id, StaffTotp::code($secret, intdiv(now()->timestamp, 30)));
        $this->withSession(['staff_id' => $user->id, 'staff_version' => $version, 'staff_2fa_at' => now()->timestamp])->get('/admin/tolls')->assertOk()->assertSee('Платные дороги');
        $pair = ['road' => DB::table('toll_roads')->where('status', 'manual')->value('id'), 'origin' => 'A', 'destination' => 'B'];
        $this->post('/admin/tolls', $pair + ['action' => 'section', 'lat1' => 51, 'lon1' => 39, 'lat2' => 51.01, 'lon2' => 39])->assertRedirect(route('staff.tolls', ['road' => $pair['road']]))->assertSessionHasNoErrors();
        $rate = $pair + ['action' => 'rate', 'starts' => '2026-01-01', 'ends' => '2027-12-31', 'category' => 1, 'payment' => 'cash', 'prices' => [50, 100, 150, 200, 250]];
        $this->postJson('/admin/tolls', ['prices' => [-1, 0, 0, 0, 0]] + $rate)->assertUnprocessable();
        $this->postJson('/admin/tolls', $rate)->assertRedirect(route('staff.tolls', ['road' => $pair['road']]))->assertSessionHasNoErrors();
        $this->assertSame(100, $this->quote([[51, 39], [51.01, 39]])['rub']);
        $this->assertNull($this->quote([[51.01, 39], [51, 39]])['rub']);
    }
}
