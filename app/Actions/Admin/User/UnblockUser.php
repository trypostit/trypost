<?php

declare(strict_types=1);

namespace App\Actions\Admin\User;

use App\Actions\Admin\RecordAction;
use App\Enums\Admin\ActionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UnblockUser
{
    public function __construct(private readonly RecordAction $recordAction) {}

    public function execute(User $admin, User $user): void
    {
        DB::transaction(function () use ($admin, $user): void {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $user->isBlocked()) {
                return;
            }

            $user->forceFill([
                'blocked_at' => null,
                'blocked_reason' => null,
            ])->save();

            $this->recordAction->execute($admin, ActionType::UnblockUser, $user);
        });
    }
}
