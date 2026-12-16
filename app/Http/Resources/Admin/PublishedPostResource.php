<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\Post;
use Illuminate\Http\Request;

/**
 * @mixin Post
 */
class PublishedPostResource extends PostResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $deletedOnNetwork = $this->resource->isDeletedOnNetwork();

        return [
            ...parent::toArray($request),
            'published_at' => $this->published_at?->toIso8601String(),
            'deleted_on_network' => $deletedOnNetwork,
            'platform_url' => $deletedOnNetwork ? null : $this->platform_url,
        ];
    }
}
