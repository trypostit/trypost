<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use App\Support\Auth\DatabaseSession;
use Illuminate\Support\Facades\DB;

class BlockUser
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

    /**
     * Database sessions are dropped now; with another session driver,
     * `LogoutBlockedUser` signs the user out on their next request.
     */
    public function execute(User $admin, User $user, string $reason): void
    {
        if ($user->isBlocked()) {
            return;
        }

        DB::transaction(function () use ($admin, $user, $reason): void {
            $user->forceFill([
                'blocked_at' => now(),
                'blocked_reason' => $reason,
            ])->save();

            DatabaseSession::deleteForUser($user);

            $this->recordAdminAction->execute($admin, AdminActionType::BlockUser, $user, ['reason' => $reason]);
        });
    }
}
