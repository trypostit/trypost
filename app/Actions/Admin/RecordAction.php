<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Enums\Admin\ActionType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordAction
{
    public const string LOG = 'admin';

    /**
     * The admin is passed in, never read from the session: while
     * impersonating, the signed-in user is the impersonated one.
     *
     * @param  array<string, mixed>  $properties
     */
    public function execute(User $admin, ActionType $type, Model $subject, array $properties = []): void
    {
        activity(self::LOG)
            ->causedBy($admin)
            ->performedOn($subject)
            ->event($type->value)
            ->withProperties([
                ...$properties,
                'ip' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ])
            ->log($type->value);
    }
}
