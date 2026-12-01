<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Webhook;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Uri;

/**
 * @mixin Webhook
 */
class WebhookResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'host' => Uri::of($this->endpoint)->host(),
            'events' => collect($this->events)->values()->all(),
            'status' => $this->status->value,
            'workspace_name' => $this->workspace?->name,
            'consecutive_failures' => (int) $this->consecutive_failures,
        ];
    }
}
