<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BlockUser
{
    public function __construct(private readonly RecordAction $recordAction) {}

    public function execute(User $admin, User $user, string $reason): void
    {
        DB::transaction(function () use ($admin, $user, $reason): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->isBlocked()) {
                return;
            }

            $user->forceFill([
                'blocked_at' => now(),
                'blocked_reason' => $reason,
            ])->save();

            $this->recordAction->execute($admin, ActionType::BlockUser, $user, ['reason' => $reason]);
        });
    }
}
