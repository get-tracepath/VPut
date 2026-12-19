<?php

namespace App\RoadAI\Http;

use App\Models\Trip;
use App\RoadAI\Models\Conversation;
use App\RoadAI\Models\InboxItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ChatController
{
    private function conversation(int $thread): Conversation
    {
        $chat = Conversation::with(['trip.owner:id,name', 'user:id,name'])->findOrFail($thread);
        Gate::authorize('view', $chat);

        return $chat;
    }

    private function packet(InboxItem $message): array
    {
        return ['id' => $message->id, 'mine' => $message->sender_id == auth()->id(), 'body' => $message->body,
            'time' => $message->created_at->toIso8601String()];
    }

    public function show(Request $r, int $thread)
    {
        $chat = $this->conversation($thread);

        $side = $r->validate(['side' => 'nullable|in:in,out'])['side'] ?? ($chat->user_id == auth()->id() ? 'out' : 'in');

        return view('roadai.inbox.chat', \App\RoadAI\Services\RequestWorkspace::data($side) + ['chat' => $chat, 'threads' => Conversation::sidebar()->withQueryString()]);
    }

    public function feed(Request $r, int $thread)
    {
        $chat = $this->conversation($thread);
        $d = $r->validate(['after' => 'sometimes|integer|min:0|prohibits:before', 'before' => 'sometimes|integer|min:1']);
        $q = $chat->messages();
        if (isset($d['after'])) {
            $rows = $q->where('id', '>', $d['after'])->orderBy('id')->limit(51)->get();
        } else {
            if (isset($d['before'])) {
                $q->where('id', '<', $d['before']);
            }
            $rows = $q->orderByDesc('id')->limit(51)->get();
        }
        $items = $rows->take(50);
        if (! isset($d['after'])) {
            $items = $items->reverse();
        }

        return ['messages' => $items->values()->map(fn ($m) => $this->packet($m)),
            'more' => $rows->count() > 50, 'write' => $chat->writable()];
    }

    public function seen(Request $r, int $thread)
    {
        $chat = $this->conversation($thread);
        $d = $r->validate(['through' => 'required|integer|min:1']);
        $chat->messages()->mine()->whereNull('read_at')->where('id', '<=', $d['through'])->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function send(Request $r, int $thread)
    {
        $chat = $this->conversation($thread);
        $d = $r->validate(['body' => ['bail', 'required', 'string', 'max:2000', 'regex:/[^\p{Z}\p{C}]/u']],
            ['body.required' => 'Введите сообщение.', 'body.regex' => 'Введите текст сообщения.', 'body.max' => 'Не более 2000 символов.']);
        DB::transaction(function () use ($chat, $d) {
            $trip = Trip::lockForUpdate()->findOrFail($chat->trip_id);
            $current = Conversation::visible()->lockForUpdate()->findOrFail($chat->id);
            $current->setRelation('trip', $trip);
            Gate::authorize('send', $current);
            $current->messages()->create(['trip_id' => $trip->id, 'kind' => 'message', 'body' => $d['body'],
                'sender_id' => auth()->id(), 'user_id' => $current->user_id == auth()->id() ? $trip->user_id : $current->user_id]);
        });

        return response()->json(['sent' => true], 201);
    }
}
