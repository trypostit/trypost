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
     * @return array{id: string, type: string, adjustment_reason: string|null, operation: string|null, quantity: int, is_credit: bool, amount: string, balance_after: string, post_id: string|null, created_at: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'adjustment_reason' => $this->adjustmentReason()?->value,
            'operation' => $this->operation?->value,
            'quantity' => $this->quantity,
            'is_credit' => $this->amount_micros > 0,
            'amount' => Micros::format($this->amount_micros),
            'balance_after' => Micros::format($this->balance_after_micros),
            'post_id' => $this->linkablePostId($request),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    private function linkablePostId(Request $request): ?string
    {
        $post = $this->chargeable;

        if (! $post instanceof Post) {
            return null;
        }

        if ($post->workspace_id !== $request->user()->current_workspace_id) {
            return null;
        }

        if ($request->user()->cannot('view', $post)) {
            return null;
        }

        return $post->id;
    }
}
