<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\XBilledResourceType;
use App\Models\Wallet;
use App\Models\XBilledResource;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

final class XBilledResources
{
    /**
     * @param  list<string>  $ids
     * @return list<string>
     */
    public static function claimUnbilled(Wallet $wallet, XBilledResourceType $type, array $ids, CarbonInterface $readAt): array
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('X resources are claimed inside a transaction holding the wallet lock.');
        }

        $billedOn = $readAt->copy()->utc()->toDateString();

        $rows = collect($ids)->unique()->values()->map(fn (string $id): array => [
            'id' => (string) Str::uuid7(),
            'wallet_id' => $wallet->id,
            'resource_type' => $type->value,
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
