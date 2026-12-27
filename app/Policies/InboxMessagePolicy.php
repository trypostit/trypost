<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\InboxMessage;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class InboxMessagePolicy
{
    public function reply(User $user, InboxMessage $message): Response|bool
    {
        return $this->act($user, $message);
    }

    public function resolve(User $user, InboxMessage $message): Response|bool
    {
        return $this->act($user, $message);
    }

    public function delete(User $user, InboxMessage $message): Response|bool
    {
        return $this->act($user, $message);
    }

    private function act(User $user, InboxMessage $message): Response|bool
    {
        $conversation = $message->conversation;
        $view = Gate::forUser($user)->inspect('view', $conversation);

        if ($view->denied()) {
            return $view;
        }

        return $user->canPublishDirectlyIn($conversation->workspace);
    }
}
