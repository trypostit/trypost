<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

enum AdjustmentReason: string
{
    case CardRefund = 'card_refund';
    case RefundCanceled = 'refund_canceled';
    case Chargeback = 'chargeback';
}
