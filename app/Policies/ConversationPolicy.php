<?php

namespace App\Policies;

use App\Models\User;
use App\RoadAI\Models\Conversation;
use Illuminate\Auth\Access\Response;

final class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): Response
    {
        return Conversation::visible($user->id)->whereKey($conversation->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function send(User $user, Conversation $conversation): Response
    {
        $allowed = $this->view($user, $conversation);
        if ($allowed->denied()) {
            return $allowed;
        }

        return $conversation->writable() ? Response::allow()
            : Response::denyWithStatus(409, 'Диалог доступен только для чтения.');
    }
}
