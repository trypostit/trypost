<?php

declare(strict_types=1);

namespace App\Enums\Admin;

enum ActionType: string
{
    case BlockUser = 'user.blocked';
    case UnblockUser = 'user.unblocked';
    case StartImpersonation = 'impersonation.started';
    case StopImpersonation = 'impersonation.stopped';
    case RetryPost = 'post.retried';
}
