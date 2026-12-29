<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use Closure;
use Illuminate\Http\Client\Response;

/**
 * What a charged X read is charged as and how it settles: on the resources X
 * returned that the wallet has not paid for that UTC day, or on a count the
 * caller reads off the answer.
 */
final readonly class XReadSettlement
{
    /**
     * @param  (Closure(Response): int)|null  $returnedQuantity
     */
    private function __construct(public Operation $operation, public ?XBilledResourceType $resourceType, public ?Closure $returnedQuantity) {}

    public static function onResources(XBilledResourceType $type): self
    {
        return new self($type->readOperation(), $type, null);
    }

    /**
     * @param  Closure(Response): int  $returnedQuantity
     */
    public static function onReturnedQuantity(Operation $operation, Closure $returnedQuantity): self
    {
        return new self($operation, null, $returnedQuantity);
    }
}
