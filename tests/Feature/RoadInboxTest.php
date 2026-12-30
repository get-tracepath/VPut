<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\Trip;
use App\Models\User;
use App\RoadAI\Models\InboxItem;
use App\RoadAI\Services\PhoneCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoadInboxTest extends TestCase
{
    use RefreshDatabase;

    private function ride(): array
    {
        [$driver,$passenger,$other] = User::factory()->count(3)->afterCreating(fn ($user) => PhoneCode::bind($user->id, '+79990000'.str_pad($user->id, 3, '0', STR_PAD_LEFT)))->create();
        $data = [
            'points' => [['name' => 'Тюмень', 'lat' => 57.153, 'lon' => 65.534], ['name' => 'Екатеринбург', 'lat' => 56.838, 'lon' => 60.605]],
            'leave_time' => '11:23', 'pets' => 'Можно с животными', 'smoke' => 'Не курить', 'luggage' => 'Средний багаж', 'talk' => 'По настроению', 'music' => 'С музыкой', 'ac' => 'Есть кондиционер', 'seat' => 'Нет детского кресла', 'company' => 'Без предпочтений',
            'vehicle' => 'Lexus', 'fuel' => 'АИ-95', 'km' => 325, 'minutes' => 255, 'price' => 60.2, 'crew' => 2, 'days' => 2,
            'factor' => 1, 'consumption' => 9.8, 'nights' => 1, 'rooms' => 1, 'night' => 4500, 'food' => 700, 'toll' => 450, 'extra' => 0,
            'departure' => today()->addDay()->toDateString(),
        ];
        $this->actingAs($driver)->postJson('/roadai/trips', $data)->assertCreated();
        $url = '/roadai/trips/'.Trip::firstOrFail()->id;
        $this->post($url.'/publish', ['seats' => 2])->assertRedirect();
        $this->actingAs($passenger)->post($url.'/join')->assertRedirect();

        return [$driver, $passenger, $other, $url, Member::firstOrFail()->id];
    }

    public function test_account_overview_and_booking_filters_follow_membership(): void
    {
        [$driver, $passenger, $other, $url, $id] = $this->ride();
        $this->actingAs($driver)->get('/roadai/account')->assertOk()->assertSee('Ближайшая поездка')->assertSee('Ждут ответа: 1');
        $this->get('/roadai/people')->assertOk()->assertSee('Входящие')->assertSee('Исходящие')->assertSee('Ждут ответа');
        $this->actingAs($passenger)->get('/roadai/account')->assertOk()->assertDontSee('Ближайшая поездка');
        $this->actingAs($driver)->post($url.'/decide', ['member' => $id, 'status' => 'accepted'])->assertSessionHasNoErrors();
        $this->actingAs($passenger)->get('/roadai/account')->assertOk()->assertSee('Ближайшая поездка');
        $this->actingAs($other)->get('/roadai/account')->assertOk()->assertDontSee('Ближайшая поездка');
    }

    public function test_chat_tabs_search_and_private_preview(): void
    {
        [$driver, $passenger, $other, $url, $id] = $this->ride();
        $chat = '/roadai/chats/'.$id;
        $this->postJson($chat.'/messages', ['body' => 'Встречаемся у входа'])->assertCreated();
        $this->get('/roadai/chats?q='.urlencode($driver->name))->assertOk()->assertSee('Встречаемся у входа')->assertSee('Поиск по диалогам');
        $this->get('/roadai/chats?q=zzznomatch')->assertOk()->assertSee('Диалоги не найдены')->assertDontSee('Встречаемся у входа');
        $this->get($chat)->assertOk()->assertSee('Быстрые ответы')->assertDontSee('Входящие (я водитель)');
        $this->actingAs($other)->get('/roadai/chats?q='.urlencode($driver->name))->assertOk()->assertDontSee('Встречаемся у входа');
        $this->actingAs($driver)->get('/roadai/people')->assertOk()->assertSee('Принять')->assertSee('Отклонить')->assertDontSee('Напишите сообщение…');
        $this->actingAs($passenger)->get($url)->assertOk()->assertSee('Ориентировочное прибытие')->assertSee('Цена за место')->assertSee('Написать водителю');
    }

    public function test_unread_archive_and_read_receipts_follow_the_trip(): void
    {
        [$driver, $passenger, $other, $url, $id] = $this->ride();
        $chat = '/roadai/chats/'.$id;
        $this->postJson($chat.'/messages', ['body' => 'Увидимся завтра'])->assertCreated();
        $sent = InboxItem::where('kind', 'message')->firstOrFail();
        $this->getJson($chat.'/feed')->assertJsonPath('readThrough', null);
        $this->get('/roadai/chats?filter=unread')->assertOk()->assertDontSee('Увидимся завтра');
        $this->actingAs($other)->get('/roadai/chats?filter=unread')->assertOk()->assertDontSee('Увидимся завтра');
        $this->actingAs($driver)->get('/roadai/chats?filter=unread')->assertOk()->assertSee('Увидимся завтра');
        $this->withHeader('X-VPut-Sidebar', '1')->get('/roadai/chats?filter=unread')
            ->assertViewIs('roadai.parts.threads')->assertSee('Увидимся завтра')->assertDontSee('siteHeader');
        $this->flushHeaders();
        $this->get($chat.'?q='.urlencode('Тюмень').'&filter=unread')->assertOk()
            ->assertViewHas('dialogQuery', 'Тюмень')->assertViewHas('filter', 'unread');
        $this->postJson($chat.'/seen', ['through' => $sent->id])->assertNoContent();
        $this->get('/roadai/chats?filter=unread')->assertSee('Всё прочитано');
        $this->get('/roadai/chats?filter=archive')->assertOk()->assertDontSee('Увидимся завтра');
        $this->actingAs($passenger)->getJson($chat.'/feed?after='.$sent->id)
            ->assertJsonPath('readThrough', $sent->id)->assertJsonCount(0, 'messages');
        $this->post($url.'/withdraw', ['return_to' => 'requests'])->assertRedirect(route('ra.people', ['side' => 'out']));
        $this->get('/roadai/chats?filter=archive')->assertOk()->assertSee('Увидимся завтра');
        $this->actingAs($other)->get('/roadai/chats?filter=archive')->assertDontSee('Увидимся завтра');
        $this->getJson('/roadai/chats?filter=invalid')->assertUnprocessable();
    }

    public function test_waiting_requests_and_decision_return_to_the_same_workspace(): void
    {
        [$driver, $passenger, $other, $url, $id] = $this->ride();
        $this->actingAs($other)->post($url.'/join', ['passenger_note' => 'Нужен багажник'])->assertRedirect();
        $this->actingAs($driver)->get('/roadai/people?waiting=1')
            ->assertSee($passenger->name)->assertSee('Нужен багажник');
        $this->post($url.'/decide', ['member' => $id, 'status' => 'accepted', 'return_to' => 'requests', 'waiting' => 1])
            ->assertRedirect(route('ra.people', ['waiting' => 1]));
        $this->get('/roadai/people?waiting=1')->assertDontSee($passenger->name)->assertSee('Нужен багажник');
        $this->get('/roadai/people')->assertSee($passenger->name);
        $this->actingAs($passenger)->get('/roadai/people?side=out&waiting=1')->assertSee('Нет заявок без ответа');
        $this->get('/roadai/people?side=out')->assertSee('Вы в поездке')->assertDontSee('Нужен багажник');
    }

    public function test_guest_can_choose_a_direction_without_exposing_private_fares(): void
    {
        $this->get('/')->assertOk()->assertSee('Популярные направления')
            ->assertSee(route('ra.drivers', ['from'=>'Краснодар', 'to'=>'Сочи']))
            ->assertSee('Следующие направления')->assertDontSee('Сегодня:')
            ->assertDontSee('<<<<<<< HEAD', false)->assertDontSee('>>>>>>> origin/main', false);
    }

    public function test_popular_directions_show_available_trips(): void
    {
        $this->travelTo(today()->setTime(8, 0));
        [$driver, $passenger] = $this->ride();
        Trip::firstOrFail()->update(['departure' => today()->toDateString()]);
        $this->actingAs($passenger)->get('/')->assertOk()->assertSeeInOrder(['Популярные направления', 'Опубликованные поездки'])
            ->assertSee('Сегодня: 1')->assertSee('325 км');
        $this->actingAs($driver)->get('/')->assertOk()->assertDontSee('Сегодня: 1');
    }

    public function test_bell_and_request_events(): void
    {
        [$driver,$passenger,$other,$url,$id] = $this->ride();
        $this->post($url.'/join')->assertRedirect();
        $this->assertDatabaseCount('ra_inbox', 1);
        $alert = InboxItem::firstOrFail();
        $open = '/roadai/notifications/'.$alert->id.'/open';
        $this->actingAs($other)->post($open)->assertNotFound();
        $this->actingAs($driver)->get('/roadai/notifications')->assertOk()->assertSee('Новая заявка')->assertSee($passenger->name);
        $this->getJson('/roadai/inbox-counts')->assertJsonPath('alerts', 1);
        $this->post($open)->assertRedirect($url.'#member-'.$id);
        $this->getJson('/roadai/inbox-counts')->assertJsonPath('alerts', 0);
        $this->assertDatabaseHas('ra_members', ['id' => $id, 'status' => 'pending']);
        $this->post($url.'/decide', ['member' => $id, 'status' => 'accepted'])->assertRedirect();
        $this->actingAs($passenger)->get('/roadai/notifications?unread=1')->assertSee('Вас приняли');
        $this->post('/roadai/notifications/read', ['through' => InboxItem::max('id')])->assertRedirect();
        $this->getJson('/roadai/inbox-counts')->assertJsonPath('alerts', 0);
    }

    public function test_two_private_conversations_and_read_state(): void
    {
        [$driver,$passenger,$other,$url,$id] = $this->ride();
        $chat = '/roadai/chats/'.$id;
        $this->get('/roadai/chats')->assertOk()->assertSee($driver->name);
        $this->get($chat)->assertOk();
        $this->postJson($chat.'/messages', ['body' => '   '])->assertUnprocessable();
        $this->postJson($chat.'/messages', ['body' => 'У фонтана в 12?', 'user_id' => $other->id])->assertCreated();
        $this->assertNotSame('У фонтана в 12?', DB::table('ra_inbox')->where('kind', 'message')->value('body'));
        $this->actingAs($other)->post($url.'/join')->assertRedirect();
        $this->get($chat)->assertNotFound();
        $this->getJson($chat.'/feed')->assertNotFound();
        $this->postJson($chat.'/messages', ['body' => 'Привет'])->assertNotFound();
        $this->postJson($chat.'/seen', ['through' => 999])->assertNotFound();
        $this->actingAs($driver)->getJson('/roadai/inbox-counts')->assertJsonPath('messages', 1)->assertJsonPath('alerts', 2);
        $this->getJson($chat.'/feed')->assertJsonPath('messages.0.body', 'У фонтана в 12?')->assertJsonPath('messages.0.mine', false);
        $this->postJson($chat.'/seen', ['through' => InboxItem::max('id')])->assertNoContent();
        $this->getJson('/roadai/inbox-counts')->assertJsonPath('messages', 0)->assertJsonPath('alerts', 2);
        $this->postJson($chat.'/messages', ['body' => 'Да'])->assertCreated();
        $this->post($url.'/decide', ['member' => $id, 'status' => 'accepted'])->assertRedirect();
        $this->post($url.'/close')->assertRedirect();
        $this->actingAs($other)->get('/roadai/notifications')->assertSee('Набор завершён');
        $this->actingAs($passenger)->getJson($chat.'/feed')->assertJsonCount(2, 'messages')->assertJsonPath('write', true);
        $this->travel(2)->days();
        $this->postJson($chat.'/messages', ['body' => 'Ещё'])->assertStatus(409);
    }

    public function test_withdrawal_and_decline(): void
    {
        [$driver,$passenger,$other,$url,$id] = $this->ride();
        $chat = '/roadai/chats/'.$id;
        $this->postJson($chat.'/messages', ['body' => 'Тест'])->assertCreated();
        $this->post($url.'/withdraw')->assertRedirect();
        $this->getJson($chat.'/feed')->assertOk()->assertJsonPath('messages.0.body', 'Тест')->assertJsonPath('write', false);
        $this->assertDatabaseHas('ra_inbox', ['kind' => 'message', 'member_id' => $id]);
        $this->postJson($chat.'/messages', ['body' => 'После отмены'])->assertStatus(409);
        $this->actingAs($driver)->get('/roadai/notifications')->assertSee('Заявка отозвана');
        $this->actingAs($other)->post($url.'/join')->assertRedirect();
        $next = Member::where('user_id', $other->id)->firstOrFail()->id;
        $this->actingAs($driver)->post($url.'/decide', ['member' => $next, 'status' => 'declined'])->assertRedirect();
        $this->actingAs($other)->postJson('/roadai/chats/'.$next.'/messages', ['body' => 'test'])->assertStatus(409);
        $this->get('/roadai/notifications')->assertSee('Заявка отклонена');
    }
}
