<?php

declare(strict_types=1);

namespace App\Http\Resources\App\Billing;

use App\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workspace
 */
class ReviewedWorkspaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'channels' => ReviewedChannelResource::collection($this->socialAccounts)->resolve($request),
        ];
    }
}
