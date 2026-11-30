<?php

declare(strict_types=1);

namespace App\Actions\ShareLink;

use App\Enums\ShareLink\Status;
use App\Models\ShareLink;
use Illuminate\Support\Facades\DB;

class RevokeShareLink
{
    public static function execute(ShareLink $link): ShareLink
    {
        return DB::transaction(function () use ($link): ShareLink {
            $locked = ShareLink::query()->lockForUpdate()->findOrFail($link->id);

            if ($locked->status() === Status::Active) {
                $locked->forceFill(['revoked_at' => now()])->save();
            }

            return $locked;
        });
    }
}
