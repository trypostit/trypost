<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Post
 */
class FailedPostResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform?->value,
            'channel_name' => $this->display_name,
            'workspace_name' => $this->workspace?->name,
            'error_message' => $this->error_message,
            'failed_at' => $this->publication_updated_at?->toIso8601String(),
        ];
    }
}
