<?php

namespace App\RoadAI\Http;

use App\RoadAI\Models\Conversation;
use App\RoadAI\Models\Identity;
use Illuminate\Http\Request;

final class ChatSidebar
{
    /** Keep the same filters and results when opening a conversation or returning to the list. */
    public static function data(Request $request, ?Conversation $chat = null): array
    {
        $params = $request->validate([
            'side' => 'nullable|in:in,out',
            'filter' => 'nullable|in:all,unread,archive',
            'q' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
        ]);
        $side = $params['side'] ?? ($chat?->user_id == auth()->id() ? 'out' : 'in');
        $filter = $params['filter'] ?? 'all';
        $dialogQuery = trim($params['q'] ?? '');
        $threads = Conversation::sidebar($dialogQuery, $filter)
            ->withPath(route('ra.chats'))->appends(array_intersect_key($params, array_flip(['filter', 'q', 'side'])));
        $ids = $threads->getCollection()->map(fn ($thread) => $thread->peer()->id);
        if ($chat) {
            $ids->push($chat->peer()->id);
        }
        $photos = Identity::whereIn('user_id', $ids)->whereNotNull('photo')->pluck('photo', 'user_id');

        return compact('side', 'filter', 'dialogQuery', 'threads', 'photos', 'params');
    }
}
