<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Activity\RecordAdminAction;
use App\Enums\Activity\AdminActionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class UnblockUser
{
    public function __construct(private readonly RecordAdminAction $recordAdminAction) {}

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

            $this->recordAdminAction->execute($admin, AdminActionType::UnblockUser, $user);
        });
    }
}
