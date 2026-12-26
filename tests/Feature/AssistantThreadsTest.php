<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AssistantThreadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_chats_have_separate_history_and_clear_independently(): void
    {
        $this->actingAs(User::factory()->create());
        $other = ['thread' => 't'.str_repeat('a', 24), 'includeForecast' => false];
        $this->postJson('/roadai/ai', ['prompt' => 'Привет'])->assertOk();
        $this->postJson('/roadai/ai', $other + ['prompt' => 'Сочи → Москва'])->assertJsonCount(2, 'points');
        Http::assertNothingSent();
        $page = $this->get('/roadai/ai')->assertOk();
        $this->assertSame(['Сочи → Москва'], array_column($page->viewData('chats')[$other['thread']], 'question'));
        $this->postJson('/roadai/ai/clear', $other)->assertNoContent();
        $this->assertSame(['main'], array_keys($this->get('/roadai/ai')->viewData('chats')));
        $this->postJson('/roadai/ai', ['thread' => 'bad.key', 'prompt' => 'Привет'])->assertUnprocessable();
    }
}
