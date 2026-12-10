<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Models\Post;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WalletTransaction
 */
class WalletTransactionResource extends JsonResource
{
    /**
     * @return array{id: string, type: string, operation: string|null, quantity: int, amount: string, balance_after: string, post_id: string|null, created_at: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'operation' => $this->operation?->value,
            'quantity' => $this->quantity,
            'amount' => Micros::format($this->amount_micros),
            'balance_after' => Micros::format($this->balance_after_micros),
            'post_id' => $this->postId(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    private function postId(): ?string
    {
        if (! $this->chargeable instanceof Post) {
            return null;
        }

        return $this->chargeable->id;
    }
}
