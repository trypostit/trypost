<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Models\Wallet;
use App\Models\XBilledResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class XBilledResources
{
    public const string POST = 'post';

    public const string DM_EVENT = 'dm_event';

    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function claimUnbilled(Wallet $wallet, string $type, array $ids): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('X resources are claimed inside a transaction holding the wallet lock.');
        }

        $billedOn = now('UTC')->toDateString();

        $rows = collect($ids)->unique()->values()->map(fn (string $id): array => [
            'id' => (string) Str::uuid7(),
            'wallet_id' => $wallet->id,
            'resource_type' => $type,
            'resource_id' => $id,
            'billed_on' => $billedOn,
        ]);

        if ($rows->isEmpty()) {
            return [];
        }

        XBilledResource::query()->insertOrIgnore($rows->all());

        $inserted = XBilledResource::query()->whereKey($rows->pluck('id')->all())->pluck('resource_id');

        return $rows->pluck('resource_id')->intersect($inserted)->values()->all();
    }
}
